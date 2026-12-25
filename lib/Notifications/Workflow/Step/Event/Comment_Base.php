<?php
/**
 * @package     PublishPress\Notifications
 * @author      PublishPress <help@publishpress.com>
 * @copyright   Copyright (c) 2026 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       1.0.8
 */

namespace PublishPress\Notifications\Workflow\Step\Event;

defined('ABSPATH') || exit;

class Comment_Base extends Base
{
    const EVENT_NAME = 'standard_comment';

    /**
     * Register the common workflow and log filters for comment events.
     */
    public function __construct()
    {
        parent::__construct();

        add_filter('psppno_events_metakeys', [$this, 'filter_events_metakeys']);
        add_filter('publishpress_notifications_workflow_events', [$this, 'filter_workflow_actions']);
        add_filter(
            'publishpress_notifications_action_params_for_log',
            [$this, 'filter_action_params_for_log'],
            10,
            2
        );
        add_filter(
            'publishpress_notifications_event_label',
            [$this, 'filter_event_label'],
            10,
            2
        );
    }

    /**
     * Add this event to the workflow query.
     *
     * @param array $queryArgs Workflow query arguments.
     * @param array $eventArgs Trigger event arguments.
     *
     * @return array
     */
    public function filter_running_workflow_query_args($queryArgs, $eventArgs)
    {
        if ($this->should_ignore_event_on_query($eventArgs)) {
            return $queryArgs;
        }

        if (static::EVENT_NAME !== $eventArgs['event']) {
            return $queryArgs;
        }

        $queryArgs['meta_query'][] = [
            'key' => static::META_KEY_SELECTED,
            'value' => 1,
            'type' => 'BOOL',
            'compare' => '=',
        ];

        foreach ($this->get_filters() as $filter) {
            $queryArgs = $filter->get_run_workflow_query_args($queryArgs, $eventArgs);
        }

        unset($queryArgs['needs_event_filter']);

        return $queryArgs;
    }

    /**
     * Add this event to the list recognized by the workflow engine.
     *
     * @param array $actions Event names.
     *
     * @return array
     */
    public function filter_workflow_actions($actions)
    {
        if (! is_array($actions)) {
            $actions = [];
        }

        $actions[] = static::EVENT_NAME;

        return $actions;
    }

    /**
     * Show the triggering comment in notification logs.
     *
     * @param string $paramsString Existing log detail.
     * @param object $log Log model.
     *
     * @return string
     */
    public function filter_action_params_for_log($paramsString, $log)
    {
        if (static::EVENT_NAME !== $log->event) {
            return $paramsString;
        }

        $commentId = absint($log->commentId);
        $comment = get_comment($commentId);
        if (! $comment instanceof \WP_Comment) {
            $objectLabel = Note_Added::EVENT_NAME === static::EVENT_NAME
                ? __('Note', 'publishpress')
                : __('Comment', 'publishpress');

            return sprintf(
                /* translators: 1: object label, 2: object ID. */
                __('%1$s ID: %2$d', 'publishpress'),
                $objectLabel,
                $commentId
            );
        }

        $isNote = 'note' === (string) $comment->comment_type;
        $commentText = trim(wp_strip_all_tags($comment->comment_content));
        if (function_exists('mb_strimwidth')) {
            $commentText = mb_strimwidth($commentText, 0, 60, '…');
        } else {
            $commentText = substr($commentText, 0, 60);
        }

        if ('' === $commentText) {
            $commentText = $isNote
                ? __('View note', 'publishpress')
                : __('View comment', 'publishpress');
        }

        $editLink = $isNote
            ? get_edit_post_link($comment->comment_post_ID, 'url')
            : get_edit_comment_link($commentId);
        $linkedComment = sprintf(
            '<a target="_blank" rel="noopener noreferrer" href="%1$s">%2$s <span class="screen-reader-text">%3$s</span></a>',
            esc_url($editLink),
            esc_html($commentText),
            esc_html__('(opens in a new tab)', 'publishpress')
        );
        $author = '' !== trim($comment->comment_author)
            ? $comment->comment_author
            : __('Anonymous', 'publishpress');

        if ($isNote) {
            return sprintf(
                /* translators: 1: note author, 2: linked note excerpt, 3: note ID. */
                __('Note by %1$s: %2$s (%3$d)', 'publishpress'),
                esc_html($author),
                $linkedComment,
                $commentId
            );
        }

        return sprintf(
            /* translators: 1: comment author, 2: linked comment excerpt, 3: comment ID. */
            __('Comment by %1$s: %2$s (%3$d)', 'publishpress'),
            esc_html($author),
            $linkedComment,
            $commentId
        );
    }

    /**
     * Replace the raw event name with its editor label.
     *
     * @param string $label Existing label.
     * @param string $event Event name.
     *
     * @return string
     */
    public function filter_event_label($label, $event)
    {
        if (static::EVENT_NAME === $event) {
            $label = $this->label;
        }

        return $label;
    }
}
