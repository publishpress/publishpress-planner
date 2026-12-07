<?php
/**
 * @package     PublishPress\Notifications
 * @author      PublishPress <help@publishpress.com>
 * @copyright   Copyright (c) 2026 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       4.9.1
 */

namespace PublishPress\Notifications\Workflow;

defined('ABSPATH') || exit;

// Direct queries are limited to the workflow post type, its meta, and notification-log comment rows.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Permanently deletes Notification workflows created in a date range.
 *
 * This targets the psppnotif_workflow post type only. Notification Log
 * entries are comments of type "notification" and are left in place.
 */
class ClearByDate
{
    const BATCH_SIZE = 100;

    const TIME_BUDGET_SECONDS = 20;

    const LOG_COMMENT_TYPE = 'notification';

    /**
     * @param string $start Y-m-d, inclusive, site-local post_date.
     * @param string $end   Y-m-d, inclusive, site-local post_date.
     *
     * @return array{deleted:int,remaining:int}|\WP_Error
     */
    public static function clear($start, $end)
    {
        $start = self::normalizeDate($start);
        $end = self::normalizeDate($end);

        if ($start === null || $end === null || $start > $end) {
            return new \WP_Error(
                'invalid-date-range',
                __('Enter a start date and an end date. The end date must be the same day or later.', 'publishpress')
            );
        }

        $deleted = 0;
        $started = microtime(true);

        do {
            $ids = self::idsInRange($start, $end, self::BATCH_SIZE);
            if (! $ids) {
                break;
            }

            $batchDeleted = 0;
            foreach ($ids as $id) {
                if (self::deleteWorkflow($id)) {
                    $batchDeleted++;
                    $deleted++;
                }
            }

            if ($batchDeleted === 0) {
                break;
            }
        } while ((microtime(true) - $started) < self::TIME_BUDGET_SECONDS);

        return [
            'deleted' => $deleted,
            'remaining' => self::countInRange($start, $end),
        ];
    }

    /**
     * @param string $value
     *
     * @return string|null
     */
    public static function normalizeDate($value)
    {
        $value = is_string($value) ? $value : '';
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = \DateTimeImmutable::getLastErrors();
        if (
            ! $date
            || ($errors && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0))
            || $date->format('Y-m-d') !== $value
        ) {
            return null;
        }

        return $value;
    }

    /**
     * @param string $start
     * @param string $end
     * @param int    $limit
     *
     * @return int[]
     */
    private static function idsInRange($start, $end, $limit)
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_date >= %s AND post_date <= %s ORDER BY ID ASC LIMIT %d",
                PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
                $start . ' 00:00:00',
                $end . ' 23:59:59',
                $limit
            )
        );

        return array_map('intval', $ids ? $ids : []);
    }

    /**
     * @param string $start
     * @param string $end
     *
     * @return int
     */
    private static function countInRange($start, $end)
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $count = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = %s AND post_date >= %s AND post_date <= %s",
                PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
                $start . ' 00:00:00',
                $end . ' 23:59:59'
            )
        );

        return (int) $count;
    }

    /**
     * @param int $id
     *
     * @return bool
     */
    private static function deleteWorkflow($id)
    {
        $post = get_post($id);
        if (! $post || $post->post_type !== PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW) {
            return false;
        }

        self::detachNotificationLog($id);
        self::deleteChannelUserMeta($id);
        wp_delete_post($id, true);

        $post = get_post($id);
        if ($post instanceof \WP_Post && $post->post_type === PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW) {
            self::forceDeleteWorkflowRow($id);
            clean_post_cache($id);
            $post = get_post($id);
        }

        return ! ($post instanceof \WP_Post);
    }

    /**
     * Notification Log rows are comments. If one is attached to this workflow,
     * keep the comment and only drop the post relationship.
     *
     * @param int $postId
     */
    private static function detachNotificationLog($postId)
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $commentIds = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_post_ID = %d AND comment_type = %s",
                $postId,
                self::LOG_COMMENT_TYPE
            )
        );

        if (! $commentIds) {
            return;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$wpdb->comments} SET comment_post_ID = 0 WHERE comment_post_ID = %d AND comment_type = %s",
                $postId,
                self::LOG_COMMENT_TYPE
            )
        );

        foreach ($commentIds as $commentId) {
            clean_comment_cache((int) $commentId);
        }
    }

    /**
     * @param int $postId
     */
    private static function deleteChannelUserMeta($postId)
    {
        global $wpdb;

        $key = 'psppno_workflow_channel_' . (int) $postId;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $userIds = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s",
                $key
            )
        );

        foreach ($userIds ? $userIds : [] as $userId) {
            delete_user_meta((int) $userId, $key);
        }
    }

    /**
     * @param int $id
     */
    private static function forceDeleteWorkflowRow($id)
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $revisionIds = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent = %d",
                $id
            )
        );

        $objectIds = array_merge([(int) $id], array_map('intval', $revisionIds ? $revisionIds : []));
        $placeholders = implode(',', array_fill(0, count($objectIds), '%d'));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->postmeta} WHERE post_id IN ({$placeholders})",
                ...$objectIds
            )
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->term_relationships} WHERE object_id IN ({$placeholders})",
                ...$objectIds
            )
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent = %d",
                $id
            )
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->posts} WHERE ID = %d AND post_type = %s",
                $id,
                PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW
            )
        );

        foreach ($objectIds as $objectId) {
            clean_post_cache($objectId);
        }
    }
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
