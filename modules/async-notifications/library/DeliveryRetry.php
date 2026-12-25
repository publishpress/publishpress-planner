<?php
/**
 * Retry state and recipient targeting for asynchronous deliveries.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\AsyncNotifications;

defined('ABSPATH') || exit;

use WP_Error;

class DeliveryRetry
{
    const CONTEXT_KEY = 'publishpress_notifications_retry';

    const DEFAULT_MAX_RETRIES = 3;

    const DEFAULT_BACKOFF_SECONDS = [60, 300, 900];

    /**
     * @var bool
     */
    private $collecting = false;

    /**
     * @var array<string, array<string, mixed>>
     */
    private $failures = [];

    /**
     * Start collecting delivery outcomes for one cron job.
     */
    public function begin()
    {
        $this->failures = [];
        $this->collecting = true;
    }

    /**
     * Stop collecting delivery outcomes.
     */
    public function end()
    {
        $this->collecting = false;
    }

    /**
     * Record one channel delivery outcome.
     *
     * @param object         $workflow Workflow being delivered.
     * @param string         $channel Channel identifier.
     * @param array          $receiver Receiver data.
     * @param string         $subject Rendered subject.
     * @param string         $body Rendered body.
     * @param bool|WP_Error  $deliveryResult Delivery outcome.
     * @param bool           $async Whether delivery is asynchronous.
     */
    public function record($workflow, $channel, $receiver, $subject, $body, $deliveryResult, $async)
    {
        if (! $this->collecting || ! $async || true === $deliveryResult) {
            return;
        }

        $key = static::get_delivery_key($channel, $receiver);
        if ('' === $key) {
            return;
        }

        $retryable = true;
        $errorData = [];
        if (is_wp_error($deliveryResult) && method_exists($deliveryResult, 'get_error_data')) {
            $errorData = $deliveryResult->get_error_data();
            if (is_array($errorData) && array_key_exists('retryable', $errorData)) {
                $retryable = (bool) $errorData['retryable'];
            }
        }

        /**
         * Filters whether a failed delivery can be retried automatically.
         *
         * @param bool          $retryable Whether the failure is retryable.
         * @param mixed         $deliveryResult Channel delivery result.
         * @param string        $channel Channel identifier.
         * @param array         $receiver Receiver data.
         * @param object        $workflow Workflow being delivered.
         */
        $retryable = (bool) apply_filters(
            'publishpress_notifications_delivery_result_retryable',
            $retryable,
            $deliveryResult,
            $channel,
            $receiver,
            $workflow
        );

        $this->failures[$key] = [
            'key' => $key,
            'channel' => sanitize_key($channel),
            'receiver' => static::normalize_receiver(isset($receiver['receiver']) ? $receiver['receiver'] : null),
            'retryable' => $retryable,
            'error' => static::get_error_message($deliveryResult),
        ];
        foreach (['max_retries', 'retry_delay_seconds'] as $policyKey) {
            if (
                is_array($errorData)
                && isset($errorData[$policyKey])
                && is_scalar($errorData[$policyKey])
                && ctype_digit((string) $errorData[$policyKey])
            ) {
                $this->failures[$key][$policyKey] = absint($errorData[$policyKey]);
            }
        }
    }

    /**
     * Record an exception which interrupted the asynchronous job.
     *
     * The whole workflow is retried because the failing recipient may not be known.
     *
     * @param \Throwable $exception Delivery exception.
     */
    public function record_exception($exception)
    {
        if (! $this->collecting) {
            return;
        }

        $this->failures['workflow'] = [
            'key' => '',
            'channel' => '',
            'receiver' => '',
            'retryable' => true,
            'error' => __('The delivery process was interrupted.', 'publishpress'),
        ];

        /**
         * Fires when a delivery callback throws an exception.
         *
         * @param \Throwable $exception Delivery exception.
         */
        do_action('publishpress_notifications_delivery_exception', $exception);
    }

    /**
     * Build the next retry job or return the failures that are final.
     *
     * @param array $eventArgs Current workflow event arguments.
     *
     * @return array{event_args: array|null, delay: int, retry: array, final: array}
     */
    public function prepare($eventArgs)
    {
        $eventArgs = is_array($eventArgs) ? $eventArgs : [];
        $context = static::get_context($eventArgs);
        $attempt = isset($context['attempt']) ? absint($context['attempt']) : 0;
        $retryable = [];
        $final = [];

        $maxRetries = max(
            0,
            absint(
                apply_filters(
                    'publishpress_notifications_max_delivery_retries',
                    static::DEFAULT_MAX_RETRIES,
                    $eventArgs
                )
            )
        );

        foreach ($this->failures as $failure) {
            if (! empty($failure['retryable'])) {
                $failureMaxRetries = isset($failure['max_retries'])
                    ? max(0, min(10, absint($failure['max_retries'])))
                    : $maxRetries;
                if ($attempt < $failureMaxRetries) {
                    $retryable[] = $failure;
                } else {
                    $final[] = $failure;
                }
            } else {
                $final[] = $failure;
            }
        }

        if (empty($retryable)) {
            return [
                'event_args' => null,
                'delay' => 0,
                'retry' => [],
                'final' => $final,
            ];
        }

        $nextAttempt = $attempt + 1;
        $targets = array_values(
            array_filter(
                array_map(
                    static function ($failure) {
                        return isset($failure['key']) ? $failure['key'] : '';
                    },
                    $retryable
                )
            )
        );

        $nextContext = [
            'attempt' => $nextAttempt,
            'targets' => $targets,
        ];
        if (isset($context['idempotency_key']) && is_scalar($context['idempotency_key'])) {
            $nextContext['idempotency_key'] = sanitize_text_field((string) $context['idempotency_key']);
        }
        $eventArgs[static::CONTEXT_KEY] = $nextContext;
        $defaultDelay = static::get_backoff_seconds($nextAttempt, $eventArgs);
        $delay = 0;
        foreach ($retryable as $failure) {
            if (! isset($failure['retry_delay_seconds'])) {
                $delay = max($delay, $defaultDelay);
                continue;
            }
            $baseDelay = max(1, min(86400, absint($failure['retry_delay_seconds'])));
            $multiplier = pow(2, min(10, max(0, $nextAttempt - 1)));
            $delay = max($delay, min(86400, (int) ($baseDelay * $multiplier)));
        }
        $delay = max(1, $delay);

        return [
            'event_args' => $eventArgs,
            'delay' => $delay,
            'retry' => $retryable,
            'final' => $final,
        ];
    }

    /**
     * Keep only recipients selected by a retry job.
     *
     * @param array  $receivers Receivers grouped by channel.
     * @param object $workflow Workflow being delivered.
     * @param bool   $async Whether delivery is asynchronous.
     *
     * @return array
     */
    public function filter_receivers($receivers, $workflow, $async)
    {
        if (! $async || ! is_array($receivers) || ! isset($workflow->event_args)) {
            return $receivers;
        }

        $context = static::get_context($workflow->event_args);
        $targets = isset($context['targets']) && is_array($context['targets'])
            ? array_filter(array_map('sanitize_text_field', $context['targets']))
            : [];

        if (empty($targets)) {
            return $receivers;
        }

        $targets = array_fill_keys($targets, true);
        $filtered = [];

        foreach ($receivers as $channel => $channelReceivers) {
            foreach ((array) $channelReceivers as $receiver) {
                $key = static::get_delivery_key($channel, $receiver);
                if (isset($targets[$key])) {
                    $filtered[$channel][] = $receiver;
                }
            }
        }

        return $filtered;
    }

    /**
     * Add a recipient target to event arguments for a manual replay.
     *
     * @param array  $eventArgs Workflow event arguments.
     * @param string $channel Channel identifier.
     * @param mixed  $receiver Receiver value.
     *
     * @return array
     */
    public static function prepare_manual_replay($eventArgs, $channel, $receiver)
    {
        $eventArgs = is_array($eventArgs) ? $eventArgs : [];
        unset($eventArgs[static::CONTEXT_KEY]);

        $key = static::get_delivery_key($channel, ['receiver' => $receiver]);
        if ('' !== $key) {
            $eventArgs[static::CONTEXT_KEY] = [
                'attempt' => 0,
                'targets' => [$key],
                'manual' => true,
            ];
        }

        return $eventArgs;
    }

    /**
     * Return a stable key for a channel and receiver.
     *
     * @param string $channel Channel identifier.
     * @param array  $receiver Receiver data.
     *
     * @return string
     */
    public static function get_delivery_key($channel, $receiver)
    {
        if (! is_array($receiver) || ! array_key_exists('receiver', $receiver)) {
            return '';
        }

        $value = static::normalize_receiver($receiver['receiver']);
        if ('' === $value) {
            return '';
        }

        return hash('sha256', sanitize_key($channel) . '|' . maybe_serialize($value));
    }

    /**
     * Read validated retry context from event arguments.
     *
     * @param mixed $eventArgs Event arguments.
     *
     * @return array
     */
    private static function get_context($eventArgs)
    {
        return is_array($eventArgs)
            && isset($eventArgs[static::CONTEXT_KEY])
            && is_array($eventArgs[static::CONTEXT_KEY])
                ? $eventArgs[static::CONTEXT_KEY]
                : [];
    }

    /**
     * Calculate exponential-style retry backoff.
     *
     * @param int   $attempt Retry attempt number, starting at one.
     * @param array $eventArgs Event arguments for the retry.
     *
     * @return int
     */
    private static function get_backoff_seconds($attempt, $eventArgs)
    {
        $index = max(0, $attempt - 1);
        $default = isset(static::DEFAULT_BACKOFF_SECONDS[$index])
            ? static::DEFAULT_BACKOFF_SECONDS[$index]
            : static::DEFAULT_BACKOFF_SECONDS[count(static::DEFAULT_BACKOFF_SECONDS) - 1];

        return max(
            1,
            absint(
                apply_filters(
                    'publishpress_notifications_retry_backoff_seconds',
                    $default,
                    $attempt,
                    $eventArgs
                )
            )
        );
    }

    /**
     * Normalize receivers before persisting them in retry metadata.
     *
     * @param mixed $receiver Receiver value.
     *
     * @return int|string
     */
    private static function normalize_receiver($receiver)
    {
        if (is_object($receiver)) {
            if (isset($receiver->ID)) {
                $receiver = absint($receiver->ID);
            } elseif (isset($receiver->id)) {
                $receiver = absint($receiver->id);
            } else {
                return '';
            }
        }

        if (! is_scalar($receiver) || '' === trim((string) $receiver)) {
            return '';
        }

        return is_numeric($receiver) ? absint($receiver) : (string) $receiver;
    }

    /**
     * Return a safe failure message for hooks and diagnostics.
     *
     * @param mixed $deliveryResult Delivery result.
     *
     * @return string
     */
    private static function get_error_message($deliveryResult)
    {
        if (is_wp_error($deliveryResult)) {
            return sanitize_text_field($deliveryResult->get_error_message());
        }

        if (is_scalar($deliveryResult) && '' !== trim((string) $deliveryResult)) {
            return sanitize_text_field((string) $deliveryResult);
        }

        return __('The notification could not be delivered.', 'publishpress');
    }
}
