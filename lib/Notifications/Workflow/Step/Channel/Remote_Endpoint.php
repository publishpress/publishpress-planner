<?php
/**
 * Shared delivery behavior for site-wide endpoint channels.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Workflow\Step\Channel;

defined('ABSPATH') || exit;

use PublishPress\Notifications\Admin\Channels;
use WP_Error;

abstract class Remote_Endpoint extends Base implements Channel_Interface
{
    /**
     * Site-wide endpoint channels are not personal profile choices.
     *
     * @var bool
     */
    protected $supports_user_profile = false;

    /**
     * Whether this channel has a valid endpoint.
     *
     * @return bool
     */
    public function is_configured()
    {
        $settings = Channels::get_channel_settings($this->name);

        return '' !== Endpoint_Client::sanitize_url(
            isset($settings['endpoint_url']) ? $settings['endpoint_url'] : ''
        );
    }

    /**
     * Deliver one message for a workflow event.
     *
     * Broadcast endpoints deliberately ignore the individual receiver in their
     * signature. A workflow with ten matching recipients must post once, not ten
     * times, to the same Teams room or webhook URL.
     *
     * @param object $workflow Workflow object.
     * @param array  $receiverData First matching receiver, retained for logs.
     * @param array|string $content Rendered notification content.
     * @param string $channel Channel name.
     * @param bool   $async Whether this is asynchronous delivery.
     *
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     * @SuppressWarnings(PHPMD.NPathComplexity)
     */
    public function action_send_notification($workflow, $receiverData, $content, $channel, $async)
    {
        if (is_string($content)) {
            $content = maybe_unserialize($content);
        }

        if (! is_array($content)) {
            $content = [];
        }

        $settings = Channels::get_channel_settings($this->name);
        $endpoint = isset($settings['endpoint_url']) ? $settings['endpoint_url'] : '';
        $workflowId = isset($workflow->workflow_post->ID) ? (int) $workflow->workflow_post->ID : 0;
        $eventArgs = isset($workflow->event_args) && is_array($workflow->event_args)
            ? $workflow->event_args
            : [];
        $retryContext = isset($eventArgs['publishpress_notifications_retry'])
            && is_array($eventArgs['publishpress_notifications_retry'])
                ? $eventArgs['publishpress_notifications_retry']
                : [];
        $idempotencyKey = isset($retryContext['idempotency_key'])
            && is_scalar($retryContext['idempotency_key'])
                ? sanitize_text_field((string) $retryContext['idempotency_key'])
                : '';
        if ('' === $idempotencyKey) {
            $idempotencyKey = wp_generate_uuid4();
            $retryContext['idempotency_key'] = $idempotencyKey;
            $eventArgs['publishpress_notifications_retry'] = $retryContext;
            $workflow->event_args = $eventArgs;
        }
        $workflow->idempotency_key = $idempotencyKey;
        $signatureArgs = $eventArgs;
        if (isset($signatureArgs['publishpress_notifications_retry']['idempotency_key'])) {
            unset($signatureArgs['publishpress_notifications_retry']['idempotency_key']);
            if (empty($signatureArgs['publishpress_notifications_retry'])) {
                unset($signatureArgs['publishpress_notifications_retry']);
            }
        }
        $signature = $this->get_notification_signature(
            $signatureArgs,
            $channel . ':' . $workflowId . ':' . $endpoint
        );
        $controller = $this->get_service('workflows_controller');

        if ($controller->is_notification_signature_registered($signature)) {
            return;
        }

        $subject = isset($content['subject'])
            ? html_entity_decode(wp_strip_all_tags((string) $content['subject']))
            : '';
        $body = isset($content['body']) ? wp_kses_post((string) $content['body']) : '';
        $payload = $this->build_payload($workflow, $subject, $body, false);
        $options = $this->get_request_options($settings, $idempotencyKey);
        $secret = 'webhook' === $this->name ? Channels::get_webhook_signing_secret() : '';
        $deliveryResult = (new Endpoint_Client())->send($this->name, $endpoint, $payload, $secret, $options);
        do_action(
            'publishpress_notif_notification_sending',
            $workflow,
            $channel,
            $receiverData,
            $subject,
            $body,
            $deliveryResult,
            $async
        );

        if (true === $deliveryResult) {
            $controller->register_notification_signature($signature);
        }
    }

    /**
     * Send a representative test message with the saved configuration.
     *
     * @return true|WP_Error
     */
    public function send_test()
    {
        $settings = Channels::get_channel_settings($this->name);
        $endpoint = isset($settings['endpoint_url']) ? $settings['endpoint_url'] : '';
        $secret = 'webhook' === $this->name ? Channels::get_webhook_signing_secret() : '';
        $workflow = (object) [
            'workflow_post' => (object) [
                'ID' => 0,
                'post_title' => __('Test notification', 'publishpress'),
            ],
            'event_args' => ['event' => 'test_delivery'],
        ];
        $idempotencyKey = wp_generate_uuid4();
        $workflow->idempotency_key = $idempotencyKey;
        $payload = $this->build_payload(
            $workflow,
            __('PublishPress Planner notification test', 'publishpress'),
            __(
                'Your Microsoft Teams or Webhook channel is configured correctly.',
                'publishpress'
            ),
            true
        );

        return (new Endpoint_Client())->send(
            $this->name,
            $endpoint,
            $payload,
            $secret,
            $this->get_request_options($settings, $idempotencyKey)
        );
    }

    /**
     * Build transport options for the generic webhook.
     *
     * @param array  $settings Saved channel settings.
     * @param string $idempotencyKey Stable delivery identifier.
     * @return array<string, mixed>
     */
    private function get_request_options($settings, $idempotencyKey)
    {
        if ('webhook' !== $this->name) {
            return [];
        }

        $options = [
            'signing_secrets' => Channels::get_webhook_signing_secrets(),
            'headers' => isset($settings['headers']) && is_array($settings['headers'])
                ? $settings['headers']
                : [],
            'accepted_status_codes' => isset($settings['accepted_status_codes'])
                && is_array($settings['accepted_status_codes'])
                    ? $settings['accepted_status_codes']
                    : [],
            'require_json_response' => ! empty($settings['require_json_response']),
            'idempotency_key' => $idempotencyKey,
        ];
        foreach (['max_retries', 'retry_delay_seconds'] as $key) {
            if (
                isset($settings[$key])
                && is_scalar($settings[$key])
                && ctype_digit((string) $settings[$key])
            ) {
                $options[$key] = absint($settings[$key]);
            }
        }

        return $options;
    }

    /**
     * Build the channel-specific request payload.
     *
     * @param object $workflow Workflow object.
     * @param string $subject Rendered subject.
     * @param string $body Rendered body.
     * @param bool   $test Whether this is a test delivery.
     *
     * @return array
     */
    abstract protected function build_payload($workflow, $subject, $body, $test);

    /**
     * Build the common versioned webhook envelope.
     *
     * @param object $workflow Workflow object.
     * @param string $subject Rendered subject.
     * @param string $body Rendered body.
     * @param bool   $test Whether this is a test delivery.
     *
     * @return array
     */
    protected function build_common_payload($workflow, $subject, $body, $test)
    {
        $workflowPost = isset($workflow->workflow_post) ? $workflow->workflow_post : null;
        $eventArgs = isset($workflow->event_args) && is_array($workflow->event_args)
            ? $workflow->event_args
            : [];

        return [
            'schema_version' => 1,
            'delivery_id' => ! empty($workflow->idempotency_key)
                ? sanitize_text_field($workflow->idempotency_key)
                : wp_generate_uuid4(),
            'test' => (bool) $test,
            'channel' => $this->name,
            'event' => isset($eventArgs['event']) ? sanitize_key($eventArgs['event']) : '',
            'sent_at' => gmdate('c'),
            'site' => [
                'name' => sanitize_text_field(get_bloginfo('name')),
                'url' => esc_url_raw(home_url('/')),
            ],
            'notification' => [
                'id' => isset($workflowPost->ID) ? (int) $workflowPost->ID : 0,
                'title' => isset($workflowPost->post_title)
                    ? sanitize_text_field($workflowPost->post_title)
                    : '',
                'subject' => Endpoint_Client::limit_text($subject, 1000),
                'body' => $body,
                'body_text' => wp_strip_all_tags($body),
            ],
            'context' => $this->get_context_ids($eventArgs),
        ];
    }

    /**
     * Include only stable numeric object identifiers from event arguments.
     *
     * Raw event data may contain objects, personal data, or extension-specific
     * secrets and must not be forwarded wholesale.
     *
     * @param array $eventArgs Workflow event arguments.
     *
     * @return array<string, int>
     */
    private function get_context_ids($eventArgs)
    {
        $context = [];
        $sources = [$eventArgs];
        if (isset($eventArgs['params']) && is_array($eventArgs['params'])) {
            $sources[] = $eventArgs['params'];
        }

        foreach (['post_id', 'comment_id', 'user_id', 'term_id', 'order_id', 'site_id', 'blog_id'] as $key) {
            foreach ($sources as $source) {
                if (isset($source[$key]) && is_numeric($source[$key])) {
                    $context[$key] = (int) $source[$key];
                    break;
                }
            }
        }

        return $context;
    }
}
