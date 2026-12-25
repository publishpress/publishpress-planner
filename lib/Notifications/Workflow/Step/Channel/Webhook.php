<?php
/**
 * Generic JSON webhook notification channel.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Workflow\Step\Channel;

defined('ABSPATH') || exit;

class Webhook extends Remote_Endpoint
{
    public function __construct()
    {
        $this->name = 'webhook';
        $this->label = __('Webhook', 'publishpress');
        $this->icon = '';

        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    protected function build_payload($workflow, $subject, $body, $test)
    {
        $payload = $this->build_common_payload($workflow, $subject, $body, $test);

        /**
         * Filter the JSON payload sent by the generic Webhook channel.
         *
         * Do not add secrets or unbounded WordPress objects to this payload.
         *
         * @param array  $payload Versioned payload.
         * @param object $workflow Workflow object.
         * @param bool   $test Whether this is a test delivery.
         */
        return (array) apply_filters(
            'publishpress_notifications_webhook_payload',
            $payload,
            $workflow,
            $test
        );
    }
}
