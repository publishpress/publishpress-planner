<?php
/**
 * @package     PublishPress\Notifications
 * @author      PublishPress <help@publishpress.com>
 * @copyright   Copyright (c) 2026 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       1.0.0
 */

namespace PublishPress\Notifications\Workflow\Step\Receiver;

class Revisor extends Simple_Checkbox implements Receiver_Interface
{
    const META_KEY = '_psppno_to_revisor';

    const META_VALUE = 'revisor';

    protected $option = 'receiver_revisor';

    /**
     * The revisor is the Revisions user who submitted the revision.
     *
     * @return bool
     */
    public static function is_available()
    {
        return defined('PUBLISHPRESS_REVISIONS_VERSION')
            || defined('PUBLISHPRESS_REVISIONS_PRO_VERSION')
            || function_exists('rvy_in_revision_workflow');
    }

    /**
     * The constructor
     */
    public function __construct()
    {
        $this->name        = 'revisor';
        $this->label       = __('The revisor of the revision', 'publishpress');
        $this->option_name = 'receiver_revisor';

        parent::__construct();
    }

    /**
     * Filters the list of receivers for the workflow. Returns the list of IDs.
     *
     * @param array $receivers
     * @param WP_Post $workflow
     * @param array $args
     *
     * @return array
     */
    public function filter_workflow_receivers($receivers, $workflow, $args)
    {
        if (!$this->is_selected($workflow->ID)) {
            return $receivers;
        }

        $revision = $this->revision_for_event($args);
        if (empty($revision) || empty($revision->post_author)) {
            return $receivers;
        }

        /**
         * @param int|string|array $post_author
         * @param int $workflow_id
         * @param array $args
         *
         * @return int|string|array
         */
        $revisors = apply_filters(
            'publishpress_notifications_receiver_revisor',
            [$revision->post_author],
            $workflow->ID,
            $args
        );

        if (!is_array($revisors)) {
            $revisors = [$revisors];
        }

        foreach ($revisors as $revisor) {
            if ($revisor === '' || $revisor === null) {
                continue;
            }

            $receiverData = [
                'receiver' => $revisor,
                'group'    => self::META_VALUE,
            ];

            if (!is_numeric($revisor) && substr_count($revisor, '@') > 0) {
                $receiverData['channel'] = 'email';
            }

            $receivers[] = $receiverData;
        }

        return $receivers;
    }

    /**
     * Add the respective value to the column in the workflow list
     *
     * @param array $values
     * @param int $post_id
     *
     * @return array
     */
    public function filter_receivers_column_value($values, $post_id)
    {
        if ($this->is_selected($post_id)) {
            $values[] = __('Revisor', 'publishpress');
        }

        return $values;
    }

    /**
     * Revision whose author submitted the change for this notification.
     *
     * Revisions Pro passes revision_id while post_id is the published post.
     * Without that argument, the notified post is the revisor when it is itself a revision.
     *
     * @param array $args
     *
     * @return object|null
     */
    private function revision_for_event($args)
    {
        $params = (isset($args['params']) && is_array($args['params'])) ? $args['params'] : [];

        if (!empty($params['revision_id'])) {
            $revision = get_post($params['revision_id']);
            if (!empty($revision) && !is_wp_error($revision)) {
                return $revision;
            }
        }

        if (empty($params['post_id']) || !function_exists('rvy_in_revision_workflow')) {
            return null;
        }

        $post = get_post($params['post_id']);
        if (empty($post) || is_wp_error($post) || !rvy_in_revision_workflow($post)) {
            return null;
        }

        return $post;
    }
}
