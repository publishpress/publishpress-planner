<?php
/**
 * Retention and privacy controls for notification delivery logs.
 *
 * @package PublishPress\NotificationsLog
 */

namespace PublishPress\NotificationsLog;

use PublishPress\Notifications\Admin\Navigation;

defined('ABSPATH') || exit;

class LogPrivacy
{
    const OPTION = 'publishpress_notifications_log_privacy';

    const CAPABILITY_VIEW_CONTENT = 'view_notifications_log_content';

    const CAPABILITIES_OPTION = 'publishpress_notifications_log_capabilities_granted';

    const CRON_HOOK = 'publishpress_notifications_purge_logs';

    const CURSOR_OPTION = 'publishpress_notifications_log_purge_cursor';

    const BATCH_SIZE = 100;

    const REDACTED = '[redacted]';

    /**
     * Register retention and settings handlers.
     */
    public function init()
    {
        add_action(self::CRON_HOOK, [$this, 'purge_batch']);
        add_action('delete_user', [$this, 'redact_deleted_user_logs'], 10, 3);
        // Runs once. Not limited to wp-admin, so the log also opens on the first REST or MCP request after an update.
        add_action('init', [$this, 'grant_default_capabilities'], 20);
        add_action('admin_init', [$this, 'ensure_schedule']);
        add_action('admin_init', [$this, 'process_settings']);
    }

    /**
     * Register the daily purge schedule once.
     */
    public function ensure_schedule()
    {
        if (! wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', self::CRON_HOOK);
        }
    }

    /**
     * Migrate prior log readers and grant administrator-only access to full message content.
     */
    public function grant_default_capabilities()
    {
        // Run once, so a site can take these capabilities away from a role afterwards.
        if (get_option(self::CAPABILITIES_OPTION)) {
            return;
        }

        update_option(self::CAPABILITIES_OPTION, '1');

        LogCapabilities::grant_default_capabilities();

        $administrator = get_role('administrator');
        if (
            $administrator
            && method_exists($administrator, 'add_cap')
            && ! $administrator->has_cap(self::CAPABILITY_VIEW_CONTENT)
        ) {
            $administrator->add_cap(self::CAPABILITY_VIEW_CONTENT);
        }

        // The current user's capabilities were read before the roles changed.
        wp_get_current_user()->get_role_caps();
    }

    /**
     * Default log privacy settings.
     *
     * @return array<string, mixed>
     */
    public static function settings()
    {
        $saved = get_option(self::OPTION, []);
        $saved = is_array($saved) ? $saved : [];

        return array_merge(
            [
                'retention_days' => 90,
                'redact_subject' => false,
                'redact_body' => false,
                'redact_recipient' => false,
            ],
            $saved
        );
    }

    /**
     * Save settings posted from the Notifications Log screen.
     */
    public function process_settings()
    {
        if (
            ! isset($_POST['publishpress_notifications_log_privacy_submit'])
            || ! current_user_can('manage_options')
        ) {
            return;
        }

        check_admin_referer('publishpress_notifications_log_privacy');

        $retention = isset($_POST['publishpress_notifications_log_privacy']['retention_days'])
            ? sanitize_key(
                sanitize_text_field(
                    wp_unslash($_POST['publishpress_notifications_log_privacy']['retention_days'])
                )
            )
            : '90';
        $redactSubject = isset($_POST['publishpress_notifications_log_privacy']['redact_subject'])
            && '1' === sanitize_text_field(
                wp_unslash($_POST['publishpress_notifications_log_privacy']['redact_subject'])
            );
        $redactBody = isset($_POST['publishpress_notifications_log_privacy']['redact_body'])
            && '1' === sanitize_text_field(
                wp_unslash($_POST['publishpress_notifications_log_privacy']['redact_body'])
            );
        $redactRecipient = isset($_POST['publishpress_notifications_log_privacy']['redact_recipient'])
            && '1' === sanitize_text_field(
                wp_unslash($_POST['publishpress_notifications_log_privacy']['redact_recipient'])
            );
        $allowedRetention = ['30', '90', '180', '365', '0'];

        update_option(
            self::OPTION,
            [
                'retention_days' => in_array($retention, $allowedRetention, true) ? (int) $retention : 90,
                'redact_subject' => $redactSubject,
                'redact_body' => $redactBody,
                'redact_recipient' => $redactRecipient,
            ],
            false
        );

        wp_safe_redirect(add_query_arg('privacy_saved', '1', Navigation::log_url()));
        exit;
    }

    /**
     * Apply storage redaction to a delivery log payload.
     *
     * @param array $data Log data.
     *
     * @return array
     */
    public static function redact_log_data($data)
    {
        $settings = self::settings();

        if (! empty($settings['redact_subject']) || ! empty($settings['redact_body'])) {
            $content = NotificationsLogModel::decode_content(isset($data['content']) ? $data['content'] : null);
            if (is_array($content)) {
                if (! empty($settings['redact_subject']) && isset($content['subject'])) {
                    $content['subject'] = self::REDACTED;
                }
                if (! empty($settings['redact_body']) && isset($content['body'])) {
                    $content['body'] = self::REDACTED;
                }
                $data['content'] = maybe_serialize($content);
            }
        }

        if (! empty($settings['redact_recipient'])) {
            $data['receiver'] = self::REDACTED;
            $data['receiver_group'] = __('Recipient', 'publishpress');
            $data['receiver_subgroup'] = null;
        }

        return $data;
    }

    /**
     * Hide details in the log preview while their privacy settings are enabled.
     *
     * @param mixed $content Saved or rendered message content.
     * @return mixed
     */
    public static function redact_content_for_display($content)
    {
        $content = NotificationsLogModel::decode_content($content);
        if (! is_array($content)) {
            return $content;
        }

        $settings = self::settings();
        if (! empty($settings['redact_subject']) && array_key_exists('subject', $content)) {
            $content['subject'] = self::REDACTED;
        }
        if (! empty($settings['redact_body']) && array_key_exists('body', $content)) {
            $content['body'] = self::REDACTED;
        }

        return $content;
    }

    /**
     * Whether the current user may see saved message bodies.
     *
     * @return bool
     */
    public static function current_user_can_view_content()
    {
        return current_user_can(self::CAPABILITY_VIEW_CONTENT);
    }

    /**
     * Whether a saved message has any subject or body content left to preview.
     *
     * @param mixed $content Saved delivery content.
     *
     * @return bool
     */
    public static function message_content_has_viewable_details($content)
    {
        $content = NotificationsLogModel::decode_content($content);

        if (! is_array($content)) {
            return false;
        }

        foreach (['subject', 'body'] as $part) {
            if (
                isset($content[$part])
                && is_scalar($content[$part])
                && '' !== (string) $content[$part]
                && self::REDACTED !== (string) $content[$part]
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether any saved part of a message has been redacted.
     *
     * @param mixed $content Saved delivery content.
     *
     * @return bool
     */
    public static function message_content_has_redaction($content)
    {
        $content = NotificationsLogModel::decode_content($content);

        return is_array($content)
            && (
                (isset($content['subject']) && self::REDACTED === $content['subject'])
                || (isset($content['body']) && self::REDACTED === $content['body'])
            );
    }

    /**
     * Render the retention and redaction controls.
     */
    public static function render_settings()
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $settings = self::settings();
        ?>
        <section class="publishpress-notifications-log-privacy">
            <h2><?php esc_html_e('Log retention and privacy', 'publishpress'); ?></h2>
            <?php if (isset($_GET['privacy_saved'])) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- informational success notice only ?>
                <div class="notice notice-success inline"><p><?php esc_html_e('Log privacy settings saved.', 'publishpress'); ?></p></div>
            <?php endif; ?>
            <form method="post" action="">
                <?php wp_nonce_field('publishpress_notifications_log_privacy'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="publishpress-notifications-log-retention"><?php esc_html_e('Keep logs for', 'publishpress'); ?></label></th>
                        <td>
                            <select id="publishpress-notifications-log-retention" name="publishpress_notifications_log_privacy[retention_days]">
                                <?php foreach ([30, 90, 180, 365, 0] as $days) : ?>
                                    <option value="<?php echo esc_attr((string) $days); ?>" <?php selected((int) $settings['retention_days'], $days); ?>><?php echo esc_html(0 === $days ? __('Never purge automatically', 'publishpress') : sprintf(_n('%d day', '%d days', $days, 'publishpress'), $days)); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php esc_html_e('Entries older than this are removed automatically in small batches. Notifications that are still waiting to be sent are kept.', 'publishpress'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Hide details in saved logs', 'publishpress'); ?></th>
                        <td>
                            <div class="publishpress-notifications-log-privacy__options">
                                <label><input type="checkbox" name="publishpress_notifications_log_privacy[redact_subject]" value="1" <?php checked(! empty($settings['redact_subject'])); ?> /> <?php esc_html_e('Hide notification subjects', 'publishpress'); ?></label>
                                <label><input type="checkbox" name="publishpress_notifications_log_privacy[redact_body]" value="1" <?php checked(! empty($settings['redact_body'])); ?> /> <?php esc_html_e('Hide message content', 'publishpress'); ?></label>
                                <label><input type="checkbox" name="publishpress_notifications_log_privacy[redact_recipient]" value="1" <?php checked(! empty($settings['redact_recipient'])); ?> /> <?php esc_html_e('Hide recipient details', 'publishpress'); ?></label>
                            </div>
                            <p class="description"><?php esc_html_e('While enabled, these choices hide matching details in log rows and message previews. Details in new entries are also removed when saved. Turning a choice off can reveal details from older entries if they were retained when those entries were created. Failed notifications cannot be retried while recipient details are hidden.', 'publishpress'); ?></p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(__('Save log privacy settings', 'publishpress'), 'secondary', 'publishpress_notifications_log_privacy_submit'); ?>
            </form>
            <div class="publishpress-notifications-log-privacy__help">
                <p class="description"><?php esc_html_e('Only administrators can open saved message content by default. A site administrator can grant this permission to another role.', 'publishpress'); ?></p>
                <p class="description"><?php esc_html_e('When a WordPress user is deleted, their personal details are removed from related log entries. Deleting a post also removes its related entries.', 'publishpress'); ?></p>
            </div>
        </section>
        <?php
    }

    /**
     * Delete one bounded batch of expired logs, preserving pending jobs.
     */
    public function purge_batch()
    {
        $settings = self::settings();
        $days = absint($settings['retention_days']);
        if (0 === $days) {
            return;
        }

        $cursor = absint(get_option(self::CURSOR_OPTION, 0));
        $cutoff = gmdate('Y-m-d H:i:s', time() - ($days * DAY_IN_SECONDS));
        global $wpdb;
        $ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT comment_ID FROM {$wpdb->comments}
                WHERE comment_type = %s AND comment_date_gmt <= %s AND comment_ID > %d
                ORDER BY comment_ID ASC LIMIT %d",
                NotificationsLogModel::COMMENT_TYPE,
                $cutoff,
                $cursor,
                self::BATCH_SIZE
            )
        );

        $lastId = $cursor;
        foreach ((array) $ids as $id) {
            $lastId = max($lastId, absint($id));
            $comment = get_comment($id);
            if (! $comment instanceof \WP_Comment) {
                continue;
            }
            $log = new NotificationsLogModel($comment);

            if ('scheduled' === $log->status && false !== $log->getCronTask()) {
                continue;
            }

            $log->delete();
        }

        if (count((array) $ids) < self::BATCH_SIZE) {
            delete_option(self::CURSOR_OPTION);
            return;
        }

        update_option(self::CURSOR_OPTION, $lastId, false);
    }

    /**
     * Remove user identifiers and message content from logs when a user is deleted.
     *
     * @param int           $userId User ID being deleted.
     * @param int|null      $reassign Reassignment user ID.
     * @param \WP_User|null $user User being deleted.
     */
    public function redact_deleted_user_logs($userId, $reassign = null, $user = null)
    {
        global $wpdb;

        $userId = absint($userId);
        if (! $userId) {
            return;
        }

        $email = $user instanceof \WP_User ? sanitize_email($user->user_email) : '';
        $ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT DISTINCT c.comment_ID
                FROM {$wpdb->comments} AS c
                INNER JOIN {$wpdb->commentmeta} AS cm ON cm.comment_id = c.comment_ID
                WHERE c.comment_type = %s
                AND ((cm.meta_key = %s AND cm.meta_value = %s)
                OR (cm.meta_key = %s AND cm.meta_value = %s)
                OR (%s <> '' AND cm.meta_key = %s AND cm.meta_value = %s))",
                NotificationsLogModel::COMMENT_TYPE,
                NotificationsLogModel::META_NOTIF_RECEIVER,
                (string) $userId,
                NotificationsLogModel::META_NOTIF_USER_ID,
                (string) $userId,
                $email,
                NotificationsLogModel::META_NOTIF_RECEIVER,
                $email
            )
        );

        foreach ((array) $ids as $commentId) {
            $commentId = absint($commentId);
            update_comment_meta($commentId, NotificationsLogModel::META_NOTIF_RECEIVER, self::REDACTED);
            update_comment_meta($commentId, NotificationsLogModel::META_NOTIF_USER_ID, 0);

            $eventArgs = get_comment_meta($commentId, NotificationsLogModel::META_NOTIF_EVENT_ARGS, true);
            if (is_array($eventArgs) && isset($eventArgs['user_id']) && (int) $eventArgs['user_id'] === $userId) {
                $eventArgs['user_id'] = 0;
                update_comment_meta($commentId, NotificationsLogModel::META_NOTIF_EVENT_ARGS, $eventArgs);
            }

            $comment = get_comment($commentId);
            if ($comment instanceof \WP_Comment) {
                $content = NotificationsLogModel::decode_content($comment->comment_content);
                if (is_array($content)) {
                    if (isset($content['subject'])) {
                        $content['subject'] = self::REDACTED;
                    }
                    if (isset($content['body'])) {
                        $content['body'] = self::REDACTED;
                    }
                    wp_update_comment(
                        [
                            'comment_ID' => $commentId,
                            'comment_content' => maybe_serialize($content),
                        ]
                    );
                }
            }
        }
    }
}
