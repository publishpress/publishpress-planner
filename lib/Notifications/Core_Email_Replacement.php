<?php
/**
 * Replaces supported WordPress core emails with published notification workflows.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications;

defined('ABSPATH') || exit;

use WP_Post;

class Core_Email_Replacement
{
    const META_KEY_TYPE = '_psppno_core_email_replacement';

    /**
     * Replacement workflows that matched the event during this request.
     *
     * @var array<string, bool>
     */
    private $triggeredReplacements = [];

    /**
     * Whether the default password-change admin callback was removed.
     *
     * @var bool
     */
    private $passwordAdminCallbackRemoved = false;

    /**
     * Register editor, save, and core-email suppression hooks.
     */
    public function init()
    {
        add_filter(
            'publishpress_notifications_workflow_email_settings',
            [$this, 'add_editor_context'],
            20,
            2
        );
        add_action(
            'publishpress_notif_save_workflow_metadata',
            [$this, 'save_workflow_setting'],
            20,
            2
        );
        add_filter(
            'publishpress_notifications_should_run_workflow',
            [$this, 'track_matching_workflow'],
            PHP_INT_MAX,
            3
        );
        add_action('admin_enqueue_scripts', [$this, 'enqueue_editor_data'], 20);

        add_filter(
            'wp_send_new_user_notification_to_admin',
            [$this, 'filter_new_user_admin_email'],
            20,
            2
        );
        add_filter(
            'send_password_change_email',
            [$this, 'filter_password_change_email'],
            20,
            3
        );
        add_action(
            'after_password_reset',
            [$this, 'disable_password_change_admin_email'],
            5,
            2
        );
        add_action(
            'after_password_reset',
            [$this, 'restore_password_change_admin_email'],
            PHP_INT_MAX,
            2
        );
        add_filter('notify_moderator', [$this, 'filter_comment_moderator_email'], 20, 2);
        add_filter('notify_post_author', [$this, 'filter_comment_author_email'], 20, 2);
        add_filter(
            'auto_plugin_update_send_email',
            [$this, 'filter_plugin_update_email'],
            20,
            2
        );
        add_filter(
            'auto_theme_update_send_email',
            [$this, 'filter_theme_update_email'],
            20,
            2
        );
        add_filter(
            'auto_core_update_send_email',
            [$this, 'filter_core_update_email'],
            20,
            4
        );
    }

    /**
     * Return supported core emails, their required workflow events, and presets.
     *
     * Password-reset and initial password-setup emails are deliberately absent:
     * their one-time keys must never be copied into workflow metadata, logs, or
     * asynchronous queue arguments.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_definitions()
    {
        global $wp_version;

        $siteName = wp_specialchars_decode(
            (string) get_option('blogname'),
            ENT_QUOTES
        );
        if ('' === $siteName) {
            $siteName = wp_parse_url(home_url('/'), PHP_URL_HOST);
        }
        $siteNameText = sanitize_text_field((string) $siteName);
        $siteNameHtml = esc_html($siteNameText);
        $definitions = [
            'new_user_admin' => [
                'label' => __('New user registration: administrator', 'publishpress'),
                'event_meta_keys' => ['_psppno_evtuserregistered'],
                'event_labels' => [__('User is registered', 'publishpress')],
                'subject' => sprintf(
                    /* translators: %s: Site title. */
                    __('[%s] New User Registration', 'publishpress'),
                    $siteNameText
                ),
                'body' => sprintf(
                    /* translators: %s: Site title. */
                    __(
                        '<p>New user registration on your site %s:</p><p>Username: [psppno_user login]<br>Email: [psppno_user email]</p>',
                        'publishpress'
                    ),
                    $siteNameHtml
                ),
            ],
            'password_changed_user' => [
                'label' => __('Password changed: user', 'publishpress'),
                'event_meta_keys' => ['_psppno_evtuserpasswordchanged'],
                'event_labels' => [__('User password changes', 'publishpress')],
                'subject' => sprintf(
                    /* translators: %s: Site title. */
                    __('[%s] Password Changed', 'publishpress'),
                    $siteNameText
                ),
                'body' => sprintf(
                    /* translators: 1: Username, 2: Site title, 3: Site administrator email. */
                    __(
                        '<p>Hi %1$s,</p><p>This notice confirms that your password was changed on %2$s.</p><p>If you did not make this change, contact the site administrator at %3$s.</p>',
                        'publishpress'
                    ),
                    '[psppno_user login]',
                    $siteNameHtml,
                    esc_html(sanitize_email(get_option('admin_email')))
                ),
            ],
            'password_changed_admin' => [
                'label' => __('Password changed: administrator', 'publishpress'),
                'event_meta_keys' => ['_psppno_evtuserpasswordchanged'],
                'event_labels' => [__('User password changes', 'publishpress')],
                'subject' => sprintf(
                    /* translators: %s: Site title. */
                    __('[%s] Password Changed', 'publishpress'),
                    $siteNameText
                ),
                'body' => sprintf(
                    '<p>%s</p>',
                    __(
                        'Password changed for user: [psppno_user login]',
                        'publishpress'
                    )
                ),
            ],
            'comment_moderation' => [
                'label' => __('Comment awaiting moderation: administrator', 'publishpress'),
                'event_meta_keys' => ['_psppno_evtcommentmoderation'],
                'event_labels' => [
                    __('When a comment is awaiting moderation', 'publishpress'),
                ],
                'subject' => sprintf(
                    /* translators: %s: Site title. */
                    __('[%s] Please moderate: "[psppno_post title]"', 'publishpress'),
                    $siteNameText
                ),
                'body' => __(
                        '<p>A new comment on "[psppno_post title]" is waiting for your approval.</p><p>Author: [psppno_comment author]<br>Email: [psppno_comment author_email]<br>IP address: [psppno_comment author_ip]</p><blockquote>[psppno_comment content]</blockquote><p>Moderate this comment: [psppno_comment edit_link]</p>',
                    'publishpress'
                ),
            ],
            'comment_author' => [
                'label' => __('Published comment: post author', 'publishpress'),
                'event_meta_keys' => [
                    '_psppno_evtcommentadded',
                    '_psppno_evtcommentapproved',
                ],
                'event_labels' => [
                    __('When a new comment is published', 'publishpress'),
                    __('When a comment is approved', 'publishpress'),
                ],
                'subject' => sprintf(
                    /* translators: %s: Site title. */
                    __('[%s] Comment: "[psppno_post title]"', 'publishpress'),
                    $siteNameText
                ),
                'body' => __(
                    '<p>A new comment on "[psppno_post title]" was published.</p><p>Author: [psppno_comment author]<br>Email: [psppno_comment author_email]</p><blockquote>[psppno_comment content]</blockquote><p>View this comment: [psppno_comment permalink]</p>',
                    'publishpress'
                ),
            ],
            'plugin_update_success' => [
                'label' => __('Successful automatic plugin update', 'publishpress'),
                'event_meta_keys' => ['_psppno_evtpluginupdated'],
                'event_labels' => [__('Plugin is updated', 'publishpress')],
                'subject' => sprintf(
                    /* translators: %s: Site title. */
                    __('[%s] Plugin Updated', 'publishpress'),
                    $siteNameText
                ),
                'body' => sprintf(
                    '<p>%s</p>',
                    __(
                        '[psppno_update name] was updated from version [psppno_update old_version] to [psppno_update new_version].',
                        'publishpress'
                    )
                ),
            ],
            'theme_update_success' => [
                'label' => __('Successful automatic theme update', 'publishpress'),
                'event_meta_keys' => ['_psppno_evtthemeupdated'],
                'event_labels' => [__('Theme is updated', 'publishpress')],
                'subject' => sprintf(
                    /* translators: %s: Site title. */
                    __('[%s] Theme Updated', 'publishpress'),
                    $siteNameText
                ),
                'body' => sprintf(
                    '<p>%s</p>',
                    __(
                        '[psppno_update name] was updated from version [psppno_update old_version] to [psppno_update new_version].',
                        'publishpress'
                    )
                ),
            ],
            'core_update_success' => [
                'label' => __('Successful automatic WordPress core update', 'publishpress'),
                'event_meta_keys' => ['_psppno_evtcoreupdated'],
                'event_labels' => [__('WordPress core is updated', 'publishpress')],
                'subject' => sprintf(
                    /* translators: %s: Site title. */
                    __('[%s] WordPress Updated', 'publishpress'),
                    $siteNameText
                ),
                'body' => sprintf(
                    '<p>%s</p>',
                    __(
                        'WordPress was updated from version [psppno_update old_version] to [psppno_update new_version].',
                        'publishpress'
                    )
                ),
            ],
        ];

        // Core cannot directly suppress this email before WordPress 6.1.
        if (
            is_string($wp_version)
            && version_compare($wp_version, '6.1', '<')
        ) {
            unset($definitions['new_user_admin']);
        }

        /**
         * Filters the supported WordPress core-email replacements.
         *
         * Every definition requires a label, event_meta_keys, subject, and body.
         *
         * @param array<string, array<string, mixed>> $definitions Definitions.
         */
        return (array) apply_filters(
            'publishpress_notifications_core_email_replacement_definitions',
            $definitions
        );
    }

    /**
     * Add replacement data to the Email settings view.
     *
     * @param array $settings Existing Email settings.
     * @param int   $workflowId Workflow ID.
     *
     * @return array
     */
    public function add_editor_context($settings, $workflowId)
    {
        $settings['core_email_type'] = static::get_workflow_type($workflowId);
        $settings['core_email_definitions'] = static::get_definitions();
        $settings['core_email_field_name'] = 'publishpress_notif[core_email_replacement]';

        return $settings;
    }

    /**
     * Save the selected core email.
     *
     * The workflow metabox validates its nonce before this action runs.
     *
     * @param int     $workflowId Workflow ID.
     * @param WP_Post $workflow Workflow post.
     */
    public function save_workflow_setting($workflowId, $workflow)
    {
        if (
            ! $workflow instanceof WP_Post
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $workflow->post_type
            || ! current_user_can('edit_post', $workflowId)
        ) {
            return;
        }

        $type = '';
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- The parent workflow metabox verifies its nonce before this action runs.
        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The submitted type is unslashed and sanitized below.
        if (
            isset($_POST['publishpress_notif'])
            && is_array($_POST['publishpress_notif'])
            && isset($_POST['publishpress_notif']['core_email_replacement'])
            && is_array($_POST['publishpress_notif']['core_email_replacement'])
        ) {
            $submitted = wp_unslash(
                $_POST['publishpress_notif']['core_email_replacement']
            );
            $type = isset($submitted['type'])
                ? sanitize_key($submitted['type'])
                : '';
        }
        // phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $definitions = static::get_definitions();
        if ('' === $type || ! isset($definitions[$type])) {
            delete_post_meta($workflowId, static::META_KEY_TYPE);
        } else {
            update_post_meta($workflowId, static::META_KEY_TYPE, $type);
        }

    }

    /**
     * Localize editable WordPress-style presets on the workflow editor.
     *
     * @param string $hookSuffix Current admin hook.
     */
    public function enqueue_editor_data($hookSuffix)
    {
        if (! in_array($hookSuffix, ['post.php', 'post-new.php'], true)) {
            return;
        }

        $screen = get_current_screen();
        if (! $screen || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $screen->post_type) {
            return;
        }

        $templates = [];
        foreach (static::get_definitions() as $type => $definition) {
            $templates[$type] = [
                'subject' => isset($definition['subject'])
                    ? (string) $definition['subject']
                    : '',
                'body' => isset($definition['body'])
                    ? (string) $definition['body']
                    : '',
                'eventLabels' => isset($definition['event_labels'])
                    ? array_values((array) $definition['event_labels'])
                    : [],
            ];
        }

        wp_localize_script(
            'publishpress-notifications-email-settings',
            'ppNotifCoreEmailReplacement',
            [
                'templates' => $templates,
                'confirmOverwrite' => __(
                    'Replace the current Subject and Body with the WordPress-style preset?',
                    'publishpress'
                ),
                /* translators: %s: Required workflow event label. */
                'requiredEvents' => __(
                    'Required event: %s',
                    'publishpress'
                ),
            ]
        );
    }

    /**
     * Return the selected replacement type for a workflow.
     *
     * @param int $workflowId Workflow ID.
     *
     * @return string
     */
    public static function get_workflow_type($workflowId)
    {
        $type = sanitize_key(
            (string) get_post_meta($workflowId, static::META_KEY_TYPE, true)
        );
        $definitions = static::get_definitions();

        return isset($definitions[$type]) ? $type : '';
    }

    /**
     * Record a replacement only after the workflow query and conditions match.
     *
     * This prevents a published workflow for one post type, taxonomy, or other
     * condition from suppressing a core email when that workflow did not run.
     *
     * @param bool    $shouldRun Whether the workflow should run.
     * @param WP_Post $workflow Workflow post.
     * @param array   $params Trigger event arguments.
     *
     * @return bool
     */
    public function track_matching_workflow($shouldRun, $workflow, $params)
    {
        if (
            ! $shouldRun
            || ! $workflow instanceof WP_Post
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $workflow->post_type
            || ! is_array($params)
            || empty($params['event_key'])
        ) {
            return $shouldRun;
        }

        $type = static::get_workflow_type($workflow->ID);
        $definitions = static::get_definitions();
        if (
            '' === $type
            || empty($definitions[$type]['event_meta_keys'])
            || ! in_array(
                sanitize_key($params['event_key']),
                array_map('sanitize_key', (array) $definitions[$type]['event_meta_keys']),
                true
            )
        ) {
            return $shouldRun;
        }

        $this->triggeredReplacements[$type] = true;

        /**
         * Fires after a matching workflow takes ownership of a core email.
         *
         * @param string  $type Replacement type.
         * @param WP_Post $workflow Workflow post.
         * @param array   $params Trigger event arguments.
         */
        do_action(
            'publishpress_notifications_core_email_replacement_triggered',
            $type,
            $workflow,
            $params
        );

        return $shouldRun;
    }

    /**
     * @param bool     $send Whether WordPress would send the email.
     * @param \WP_User $user Registered user.
     *
     * @return bool
     */
    public function filter_new_user_admin_email($send, $user)
    {
        return $this->allow_core_email($send, 'new_user_admin');
    }

    /**
     * @param bool  $send Whether WordPress would send the email.
     * @param array $user Original user data.
     * @param array $userdata Updated user data.
     *
     * @return bool
     */
    public function filter_password_change_email($send, $user, $userdata)
    {
        return $this->allow_core_email($send, 'password_changed_user');
    }

    /**
     * Remove WordPress's later password-change admin callback for this reset.
     *
     * @param \WP_User $user User whose password was reset.
     * @param string   $newPassword New password, deliberately unused.
     */
    public function disable_password_change_admin_email($user, $newPassword = '')
    {
        if (empty($this->triggeredReplacements['password_changed_admin'])) {
            return;
        }

        if (has_action('after_password_reset', 'wp_password_change_notification')) {
            remove_action('after_password_reset', 'wp_password_change_notification');
            $this->passwordAdminCallbackRemoved = true;
        }
    }

    /**
     * Restore WordPress's callback after the current reset action completes.
     *
     * @param \WP_User $user User whose password was reset.
     * @param string   $newPassword New password, deliberately unused.
     */
    public function restore_password_change_admin_email($user, $newPassword = '')
    {
        if (! $this->passwordAdminCallbackRemoved) {
            return;
        }

        add_action('after_password_reset', 'wp_password_change_notification', 10, 1);
        $this->passwordAdminCallbackRemoved = false;
    }

    /**
     * @param bool $send Whether WordPress would send the email.
     * @param int  $commentId Comment ID.
     *
     * @return bool
     */
    public function filter_comment_moderator_email($send, $commentId)
    {
        return $this->allow_core_email($send, 'comment_moderation');
    }

    /**
     * @param bool $send Whether WordPress would send the email.
     * @param int  $commentId Comment ID.
     *
     * @return bool
     */
    public function filter_comment_author_email($send, $commentId)
    {
        return $this->allow_core_email($send, 'comment_author');
    }

    /**
     * Disable only a successful automatic-plugin-update email.
     *
     * Failure and mixed-result emails stay enabled because the matching
     * workflow event represents completed successful updates only.
     *
     * @param bool  $send Whether WordPress would send the email.
     * @param array $updateResults Plugin update results.
     *
     * @return bool
     */
    public function filter_plugin_update_email($send, $updateResults)
    {
        if (! $this->all_updates_succeeded($updateResults)) {
            return $send;
        }

        return $this->allow_core_email($send, 'plugin_update_success');
    }

    /**
     * @param bool  $send Whether WordPress would send the email.
     * @param array $updateResults Theme update results.
     *
     * @return bool
     */
    public function filter_theme_update_email($send, $updateResults)
    {
        if (! $this->all_updates_succeeded($updateResults)) {
            return $send;
        }

        return $this->allow_core_email($send, 'theme_update_success');
    }

    /**
     * @param bool   $send Whether WordPress would send the email.
     * @param string $type Success, failure, or critical.
     * @param object $coreUpdate Core update offer.
     * @param mixed  $result Update result.
     *
     * @return bool
     */
    public function filter_core_update_email($send, $type, $coreUpdate, $result)
    {
        if ('success' !== $type) {
            return $send;
        }

        return $this->allow_core_email($send, 'core_update_success');
    }

    /**
     * Preserve an existing opt-out and suppress only when replacement is active.
     *
     * @param bool   $send Current send decision.
     * @param string $type Replacement type.
     *
     * @return bool
     */
    private function allow_core_email($send, $type)
    {
        if (! $send) {
            return false;
        }

        return empty($this->triggeredReplacements[sanitize_key($type)]);
    }

    /**
     * Return true only when every attempted automatic update succeeded.
     *
     * @param array $updateResults Update result objects.
     *
     * @return bool
     */
    private function all_updates_succeeded($updateResults)
    {
        if (empty($updateResults) || ! is_array($updateResults)) {
            return false;
        }

        foreach ($updateResults as $updateResult) {
            if (! is_object($updateResult) || ! isset($updateResult->result)) {
                return false;
            }
            if (true !== $updateResult->result) {
                return false;
            }
        }

        return true;
    }
}
