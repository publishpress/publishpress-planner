<?php
/**
 * Defer notification recipients until their configured working hours.
 *
 * @package PublishPress\AsyncNotifications
 */

namespace PublishPress\AsyncNotifications;

defined('ABSPATH') || exit;

use DateTimeImmutable;
use DateTimeZone;
use PublishPress\Notifications\Admin\Workflow_Business_Hours;
use PublishPress\Notifications\Subscriptions\Manager;

class BusinessHoursDelivery
{
    const EVENT_ARGS_KEY = 'publishpress_notifications_business_hours';

    /**
     * Register the per-recipient queue filter.
     *
     * @return void
     */
    public function init()
    {
        add_filter(
            'publishpress_notifications_delivery_receivers',
            [$this, 'defer_outside_working_hours'],
            20,
            3
        );
    }

    /**
     * Keep eligible recipients in the current batch and queue the others.
     *
     * @param array  $receivers Recipients grouped by delivery channel.
     * @param object $workflow Workflow being processed.
     * @param bool   $async Whether the delivery is asynchronous.
     * @return array
     */
    public function defer_outside_working_hours($receivers, $workflow, $async)
    {
        if (
            ! $async
            || ! is_array($receivers)
            || ! isset($workflow->workflow_post->ID)
        ) {
            return $receivers;
        }

        $workflowId = absint($workflow->workflow_post->ID);
        if (
            '1' !== get_post_meta($workflowId, Workflow_Business_Hours::META_ENABLED, true)
            || '1' === get_post_meta($workflowId, Workflow_Business_Hours::META_URGENT, true)
        ) {
            return $receivers;
        }

        $settings = $this->get_settings($workflowId);
        $eventArgs = isset($workflow->event_args) && is_array($workflow->event_args)
            ? $workflow->event_args
            : [];
        $context = isset($eventArgs[static::EVENT_ARGS_KEY]) && is_array($eventArgs[static::EVENT_ARGS_KEY])
            ? $eventArgs[static::EVENT_ARGS_KEY]
            : [];
        $hasTargetRestriction = array_key_exists('targets', $context);
        $targetList = $hasTargetRestriction && is_array($context['targets'])
            ? array_fill_keys($this->sanitize_targets($context['targets']), true)
            : [];
        $now = time();
        $ready = [];

        foreach ($receivers as $channel => $channelReceivers) {
            foreach ((array) $channelReceivers as $receiver) {
                $target = DeliveryRetry::get_delivery_key($channel, $receiver);
                if ('' === $target || ($hasTargetRestriction && ! isset($targetList[$target]))) {
                    continue;
                }

                $timezone = $this->get_recipient_timezone($receiver);
                if ($this->is_within_working_hours($now, $timezone, $settings)) {
                    $ready[$channel][] = $receiver;
                    continue;
                }

                $timestamp = $this->get_next_working_timestamp($now, $timezone, $settings);
                if (! $timestamp) {
                    // Fail open if there is no valid future schedule, avoiding a lost notification.
                    $ready[$channel][] = $receiver;
                    continue;
                }

                $scheduledArgs = $eventArgs;
                $scheduledArgs[static::EVENT_ARGS_KEY] = ['targets' => [$target]];
                $scheduledData = [
                    'workflow_id' => $workflowId,
                    'event_args' => $scheduledArgs,
                ];
                $scheduled = (new WPCronAdapter())->scheduleNotificationAt(
                    $workflowId,
                    $scheduledArgs,
                    $timestamp
                );

                if (
                    ! $scheduled
                    && ! wp_next_scheduled(
                        WPCronAdapter::SEND_NOTIFICATION_HOOK,
                        [$scheduledData]
                    )
                ) {
                    // Keep delivery reliable if the queue refuses the deferred event.
                    $ready[$channel][] = $receiver;
                }
            }
        }

        return $ready;
    }

    /**
     * Read and normalize schedule fields from the workflow.
     *
     * @param int $workflowId Workflow ID.
     * @return array<string, mixed>
     */
    private function get_settings($workflowId)
    {
        $days = get_post_meta($workflowId, Workflow_Business_Hours::META_DAYS, true);
        $safeDays = [];
        if (is_array($days)) {
            foreach ($days as $day) {
                if (! is_scalar($day)) {
                    continue;
                }
                $day = absint($day);
                if ($day >= 1 && $day <= 7) {
                    $safeDays[] = $day;
                }
            }
        }
        $days = array_values(array_unique($safeDays));

        $start = get_post_meta($workflowId, Workflow_Business_Hours::META_START, true);
        $end = get_post_meta($workflowId, Workflow_Business_Hours::META_END, true);
        $holidays = get_post_meta($workflowId, Workflow_Business_Hours::META_HOLIDAYS, true);
        $holidayLookup = [];
        foreach (is_array($holidays) ? $holidays : [] as $holiday) {
            if (is_string($holiday) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $holiday)) {
                $holidayLookup[$holiday] = true;
            }
        }

        return [
            'days' => empty($days) ? [1, 2, 3, 4, 5] : $days,
            'start' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $start) ? $start : '09:00',
            'end' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $end) ? $end : '17:00',
            'holidays' => $holidayLookup,
        ];
    }

    /**
     * Resolve a recipient's selected time zone with the site zone as fallback.
     *
     * @param array $receiver Receiver data.
     * @return DateTimeZone
     */
    private function get_recipient_timezone($receiver)
    {
        $recipient = isset($receiver['receiver']) ? $receiver['receiver'] : null;
        if (is_object($recipient) && isset($recipient->ID)) {
            $recipient = $recipient->ID;
        }

        if (is_numeric($recipient) && absint($recipient) > 0) {
            $key = Manager::USER_META_TIMEZONE . absint(get_current_blog_id());
            $timezone = get_user_meta(absint($recipient), $key, true);
            if (is_string($timezone) && in_array($timezone, timezone_identifiers_list(), true)) {
                return new DateTimeZone($timezone);
            }
        }

        if (function_exists('wp_timezone')) {
            return wp_timezone();
        }

        $siteTimezone = get_option('timezone_string');
        return new DateTimeZone(is_string($siteTimezone) && '' !== $siteTimezone ? $siteTimezone : 'UTC');
    }

    /**
     * Determine whether a local timestamp falls inside the configured window.
     *
     * @param int          $timestamp Unix timestamp.
     * @param DateTimeZone $timezone Recipient's time zone.
     * @param array        $settings Schedule settings.
     * @return bool
     */
    private function is_within_working_hours($timestamp, $timezone, $settings)
    {
        $local = (new DateTimeImmutable('@' . absint($timestamp)))->setTimezone($timezone);
        $date = $local->format('Y-m-d');
        $minute = ((int) $local->format('G') * 60) + (int) $local->format('i');
        $start = $this->time_to_minutes($settings['start']);
        $end = $this->time_to_minutes($settings['end']);
        $weekday = (int) $local->format('N');

        if ($start < $end) {
            return in_array($weekday, $settings['days'], true)
                && ! isset($settings['holidays'][$date])
                && $minute >= $start
                && $minute < $end;
        }

        if ($minute >= $start) {
            return in_array($weekday, $settings['days'], true)
                && ! isset($settings['holidays'][$date]);
        }

        if ($minute < $end) {
            $previous = $local->modify('-1 day');
            $previousDate = $previous->format('Y-m-d');
            return in_array((int) $previous->format('N'), $settings['days'], true)
                && ! isset($settings['holidays'][$previousDate])
                && ! isset($settings['holidays'][$date]);
        }

        return false;
    }

    /**
     * Find the next selected working-day opening, bounded to one year.
     *
     * @param int          $timestamp Current Unix timestamp.
     * @param DateTimeZone $timezone Recipient's time zone.
     * @param array        $settings Schedule settings.
     * @return int
     */
    private function get_next_working_timestamp($timestamp, $timezone, $settings)
    {
        $now = (new DateTimeImmutable('@' . absint($timestamp)))->setTimezone($timezone);
        $midnight = $now->setTime(0, 0);
        $start = $this->time_to_minutes($settings['start']);
        $hour = (int) floor($start / 60);
        $minute = $start % 60;

        for ($offset = 0; $offset <= 370; $offset++) {
            $date = $midnight->modify('+' . $offset . ' days');
            $dateString = $date->format('Y-m-d');
            if (
                ! in_array((int) $date->format('N'), $settings['days'], true)
                || isset($settings['holidays'][$dateString])
            ) {
                continue;
            }

            $candidate = $date->setTime($hour, $minute);
            if ($candidate->getTimestamp() > $timestamp) {
                return $candidate->getTimestamp();
            }
        }

        return 0;
    }

    /**
     * Convert a validated 24-hour time to minutes after midnight.
     *
     * @param string $time Time in HH:MM format.
     * @return int
     */
    private function time_to_minutes($time)
    {
        $parts = array_map('absint', explode(':', $time));
        return isset($parts[1]) ? ($parts[0] * 60) + $parts[1] : 0;
    }

    /**
     * Normalize queued recipient target hashes.
     *
     * @param array $targets Stored target list.
     * @return array<int, string>
     */
    private function sanitize_targets($targets)
    {
        $safe = [];
        foreach ($targets as $target) {
            if (is_string($target) && preg_match('/^[a-f0-9]{64}$/', $target)) {
                $safe[] = $target;
            }
        }

        return array_values(array_unique($safe));
    }
}
