<?php
/**
 * Microsoft Teams Workflows notification channel.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Workflow\Step\Channel;

defined('ABSPATH') || exit;

class Microsoft_Teams extends Remote_Endpoint
{
    /**
     * Keep the plain-text payload below Teams' 28 KB request limit, including
     * the JSON envelope and up to four bytes per UTF-8 character.
     */
    const MAX_MESSAGE_LENGTH = 7000;

    public function __construct()
    {
        $this->name = 'microsoft_teams';
        $this->label = __('Microsoft Teams', 'publishpress');
        $this->icon = '';

        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    protected function build_payload($workflow, $subject, $body, $test)
    {
        $message = trim($subject . "\n\n" . wp_strip_all_tags($body));
        $payload = [
            'text' => Endpoint_Client::limit_text($message, static::MAX_MESSAGE_LENGTH),
        ];

        /**
         * Filter the payload sent to a Microsoft Teams webhook Workflow.
         *
         * @param array  $payload Teams payload.
         * @param object $workflow Workflow object.
         * @param bool   $test Whether this is a test delivery.
         */
        return (array) apply_filters(
            'publishpress_notifications_microsoft_teams_payload',
            $payload,
            $workflow,
            $test
        );
    }
}
