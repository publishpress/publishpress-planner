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

abstract class Comment_Author_Base extends Simple_Checkbox implements Receiver_Interface
{
    /**
     * Add a registered or guest comment author to the receiver list.
     *
     * @param array       $receivers Existing receivers.
     * @param \WP_Comment $comment Comment whose author should receive the notification.
     * @param string      $group Receiver group.
     *
     * @return array
     */
    protected function add_comment_author_receiver($receivers, $comment, $group)
    {
        if (! $comment instanceof \WP_Comment) {
            return $receivers;
        }

        $userId = absint($comment->user_id);
        if ($userId > 0 && get_user_by('ID', $userId)) {
            $receivers[] = [
                'receiver' => $userId,
                'group' => $group,
            ];

            return $receivers;
        }

        $email = sanitize_email($comment->comment_author_email);
        if (is_email($email)) {
            $receivers[] = [
                'receiver' => $email,
                'channel' => 'email',
                'group' => $group,
                'name' => sanitize_text_field($comment->comment_author),
            ];
        }

        return $receivers;
    }
}
