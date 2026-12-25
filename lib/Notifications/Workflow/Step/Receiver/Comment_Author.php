<?php
/**
 * @package     PublishPress\Notifications
 * @author      PublishPress <help@publishpress.com>
 * @copyright   Copyright (c) 2026 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       1.0.9
 */

namespace PublishPress\Notifications\Workflow\Step\Receiver;

defined('ABSPATH') || exit;

class Comment_Author extends Comment_Author_Base
{
    const META_KEY = '_psppno_tocommentauthor';

    const META_VALUE = 'comment_author';

    /**
     * Register the triggering comment-author receiver.
     */
    public function __construct()
    {
        $this->name = 'comment_author';
        $this->label = __(
            'Author of the triggering comment (comment events)',
            'publishpress'
        );
        $this->option_name = 'receiver_comment_author';

        parent::__construct();
    }

    /**
     * Add the triggering comment author to matching workflows.
     *
     * @param array    $receivers Existing receivers.
     * @param \WP_Post $workflow Workflow post.
     * @param array    $args Event arguments.
     *
     * @return array
     */
    public function filter_workflow_receivers($receivers, $workflow, $args)
    {
        if (
            ! $this->is_selected($workflow->ID)
            || empty($args['params']['comment_id'])
        ) {
            return $receivers;
        }

        $comment = get_comment(absint($args['params']['comment_id']));
        $receivers = $this->add_comment_author_receiver(
            $receivers,
            $comment,
            static::META_VALUE
        );

        /**
         * Filters receivers after the triggering comment author is added.
         *
         * @param array             $receivers Workflow receivers.
         * @param \WP_Comment|false $comment Triggering comment.
         * @param \WP_Post          $workflow Workflow post.
         * @param array             $args Event arguments.
         */
        return apply_filters(
            'publishpress_notifications_workflow_receiver_comment_author',
            $receivers,
            $comment,
            $workflow,
            $args
        );
    }

    /**
     * Add the receiver to the workflow list column.
     *
     * @param array $values Existing values.
     * @param int   $postId Workflow post ID.
     *
     * @return array
     */
    public function filter_receivers_column_value($values, $postId)
    {
        if ($this->is_selected($postId)) {
            $values[] = __('Comment Author', 'publishpress');
        }

        return $values;
    }
}
