<?php
/**
 * Registered-user notification preferences and WordPress privacy integration.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Subscriptions;

defined('ABSPATH') || exit;

class Manager
{
    const META_WORKFLOW_ENABLED = '_psppno_user_subscriptions_enabled';

    const META_EMAIL_UNSUBSCRIBE_ENABLED = '_psppno_email_unsubscribe_enabled';

    const EMAIL_UNSUBSCRIBE_ACTION = 'psppno_email_unsubscribe';

    const EMAIL_UNSUBSCRIBE_LINK_LIFETIME = 2592000;

    const USER_META_PREFERENCES = '_psppno_subscription_preferences_';

    const USER_META_DEFAULT = '_psppno_subscription_default_';

    const USER_META_UPDATED = '_psppno_subscription_updated_at_';

    const USER_META_TIMEZONE = '_psppno_notification_timezone_';

    const WORKFLOW_NONCE_ACTION = 'psppno_save_subscription_workflow';

    const WORKFLOW_NONCE_NAME = 'psppno_subscription_workflow_nonce';

    const PROFILE_NONCE_ACTION = 'psppno_save_subscription_preferences';

    const PROFILE_NONCE_NAME = 'psppno_subscription_preferences_nonce';

    /**
     * Register subscription controls, delivery filtering, and privacy tools.
     *
     * @return void
     */
    public function init()
    {
        add_action('init', [$this, 'register_shortcodes'], 20);
        add_action(
            'add_meta_boxes_' . PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
            [$this, 'add_workflow_metabox'],
            20
        );
        add_action(
            'publishpress_notif_save_workflow_metadata',
            [$this, 'save_workflow_settings'],
            50,
            2
        );

        add_action('show_user_profile', [$this, 'render_user_profile']);
        add_action('edit_user_profile', [$this, 'render_user_profile']);
        add_action('personal_options_update', [$this, 'save_user_profile']);
        add_action('edit_user_profile_update', [$this, 'save_user_profile']);
        add_action('template_redirect', [$this, 'process_frontend_submission']);
        add_action('admin_post_' . static::EMAIL_UNSUBSCRIBE_ACTION, [$this, 'handle_email_unsubscribe']);
        add_action('admin_post_nopriv_' . static::EMAIL_UNSUBSCRIBE_ACTION, [$this, 'handle_email_unsubscribe']);

        add_action('admin_init', [$this, 'register_settings'], 20);
        add_action('admin_init', [$this, 'add_privacy_policy_content'], 30);
        add_filter(
            'publishpress_validate_module_settings',
            [$this, 'validate_settings'],
            20,
            2
        );
        add_filter(
            'publishpress_notif_run_workflow_receivers',
            [$this, 'filter_workflow_receivers'],
            950,
            3
        );
        add_filter(
            'wp_privacy_personal_data_exporters',
            [$this, 'register_privacy_exporter']
        );
        add_filter(
            'wp_privacy_personal_data_erasers',
            [$this, 'register_privacy_eraser']
        );
    }

    /**
     * Register public shortcodes for preference forms and email links.
     *
     * @return void
     */
    public function register_shortcodes()
    {
        add_shortcode(
            'psppno_user_subscriptions',
            [$this, 'shortcode_user_subscriptions']
        );
        add_shortcode(
            'psppno_subscription_page',
            [$this, 'shortcode_subscription_page']
        );
    }

    /**
     * Add the per-notification subscription control.
     *
     * @return void
     */
    public function add_workflow_metabox()
    {
        add_meta_box(
            'psppno-user-subscriptions',
            __('Notification recipient preferences', 'publishpress'),
            [$this, 'render_workflow_metabox'],
            PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
            'side',
            'default'
        );
    }

    /**
     * Render the per-notification subscription control.
     *
     * @param \WP_Post $post Notification workflow.
     *
     * @return void
     */
    public function render_workflow_metabox($post)
    {
        $enabled = '1' === get_post_meta(
            $post->ID,
            static::META_WORKFLOW_ENABLED,
            true
        );
        $emailUnsubscribeEnabled = '1' === get_post_meta(
            $post->ID,
            static::META_EMAIL_UNSUBSCRIBE_ENABLED,
            true
        );

        wp_nonce_field(
            static::WORKFLOW_NONCE_ACTION,
            static::WORKFLOW_NONCE_NAME
        );
        ?>
        <p>
            <label>
                <input
                    type="checkbox"
                    name="publishpress_notif[user_subscriptions_enabled]"
                    value="1"
                    <?php checked($enabled); ?>
                />
                <?php
                esc_html_e(
                    'Allow registered users to choose whether they receive this notification.',
                    'publishpress'
                );
                ?>
            </label>
        </p>
        <p class="description">
            <?php
            esc_html_e(
                'When enabled, saved user preferences are applied after recipient rules. Existing notifications are unchanged until this option is enabled.',
                'publishpress'
            );
            ?>
        </p>
        <p>
            <label>
                <input
                    type="checkbox"
                    name="publishpress_notif[email_unsubscribe_enabled]"
                    value="1"
                    <?php checked($emailUnsubscribeEnabled); ?>
                />
                <?php
                esc_html_e(
                    'Allow email recipients to unsubscribe from this notification.',
                    'publishpress'
                );
                ?>
            </label>
        </p>
        <p class="description">
            <?php
            esc_html_e(
                'Unsubscribe links apply only to the recipient and this workflow. Site Administrator notifications are not affected.',
                'publishpress'
            );
            ?>
        </p>
        <?php
    }

    /**
     * Save the per-notification subscription setting.
     *
     * @param int      $postId Notification workflow ID.
     * @param \WP_Post $post Notification workflow.
     *
     * @return void
     */
    public function save_workflow_settings($postId, $post)
    {
        if (
            ! $post instanceof \WP_Post
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $post->post_type
            || ! current_user_can('edit_post', $postId)
            || ! isset($_POST[static::WORKFLOW_NONCE_NAME])
            || ! wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash($_POST[static::WORKFLOW_NONCE_NAME])
                ),
                static::WORKFLOW_NONCE_ACTION
            )
        ) {
            return;
        }

        $enabled = isset(
            $_POST['publishpress_notif']['user_subscriptions_enabled']
        ) && '1' === sanitize_key(
            wp_unslash(
                $_POST['publishpress_notif']['user_subscriptions_enabled']
            )
        );

        update_post_meta(
            $postId,
            static::META_WORKFLOW_ENABLED,
            $enabled ? '1' : '0'
        );

        $emailUnsubscribeEnabled = isset(
            $_POST['publishpress_notif']['email_unsubscribe_enabled']
        ) && '1' === sanitize_key(
            wp_unslash($_POST['publishpress_notif']['email_unsubscribe_enabled'])
        );

        update_post_meta(
            $postId,
            static::META_EMAIL_UNSUBSCRIBE_ENABLED,
            $emailUnsubscribeEnabled ? '1' : '0'
        );
    }

    /**
     * Register subscription settings on the Notifications settings screen.
     *
     * @return void
     */
    public function register_settings()
    {
        if (
            ! function_exists('PublishPress')
            || ! isset(PublishPress()->modules->notifications)
        ) {
            return;
        }

        $module = PublishPress()->modules->notifications;
        $section = $module->options_group_name . '_subscriptions';

        add_settings_section(
            $section,
            __('User subscriptions', 'publishpress'),
            [$this, 'render_settings_description'],
            $module->options_group_name
        );
        add_settings_field(
            'subscription_default',
            __('Default preference', 'publishpress'),
            [$this, 'render_default_setting'],
            $module->options_group_name,
            $section,
            ['label_for' => 'psppno-subscription-default']
        );
        add_settings_field(
            'subscription_page_id',
            __('Front-end preferences page', 'publishpress'),
            [$this, 'render_page_setting'],
            $module->options_group_name,
            $section,
            ['label_for' => 'psppno-subscription-page-id']
        );
    }

    /**
     * Explain the user subscription settings.
     *
     * @return void
     */
    public function render_settings_description()
    {
        echo '<p>';
        esc_html_e(
            'These settings apply only to notifications where “Allow registered users” is enabled.',
            'publishpress'
        );
        echo '</p>';
    }

    /**
     * Render the site-wide default preference setting.
     *
     * @return void
     */
    public function render_default_setting()
    {
        $options = $this->get_module_options();
        $value = isset($options->subscription_default)
            ? sanitize_key($options->subscription_default)
            : 'opt_out';
        ?>
        <select
            name="publishpress_notifications_options[subscription_default]"
            id="psppno-subscription-default"
        >
            <option value="opt_out" <?php selected($value, 'opt_out'); ?>>
                <?php
                esc_html_e(
                    'Opted out (recommended)',
                    'publishpress'
                );
                ?>
            </option>
            <option value="opt_in" <?php selected($value, 'opt_in'); ?>>
                <?php esc_html_e('Opted in', 'publishpress'); ?>
            </option>
        </select>
        <p class="description">
            <?php
            esc_html_e(
                'Used when a user has not saved a choice for a notification. Saved choices are never overwritten when this setting changes.',
                'publishpress'
            );
            ?>
        </p>
        <?php
    }

    /**
     * Render the optional front-end preference page setting.
     *
     * @return void
     */
    public function render_page_setting()
    {
        $options = $this->get_module_options();
        $pageId = isset($options->subscription_page_id)
            ? absint($options->subscription_page_id)
            : 0;

        $pages = get_pages(
            [
                'post_status' => 'publish',
                'sort_column' => 'post_title',
                'sort_order' => 'ASC',
            ]
        );
        ?>
        <select
            name="publishpress_notifications_options[subscription_page_id]"
            id="psppno-subscription-page-id"
        >
            <option value="0">
                <?php
                esc_html_e(
                    'Use the WordPress profile screen',
                    'publishpress'
                );
                ?>
            </option>
            <?php foreach ($pages as $page) : ?>
                <option
                    value="<?php echo esc_attr($page->ID); ?>"
                    <?php selected($pageId, $page->ID); ?>
                >
                    <?php echo esc_html($page->post_title); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="description">
            <?php
            printf(
                wp_kses(
                    /* translators: 1: front-end form shortcode, 2: email link shortcode. */
                    __(
                        'Add the %1$s shortcode to this page. Use %2$s in notification emails to link users to their preferences.',
                        'publishpress'
                    ),
                    ['code' => []]
                ),
                '<code>[psppno_user_subscriptions]</code>',
                '<code>[psppno_subscription_page]</code>'
            );
            ?>
        </p>
        <?php
    }

    /**
     * Sanitize subscription settings saved with the Notifications module.
     *
     * @param array  $newOptions Submitted module settings.
     * @param string $moduleName Module name.
     *
     * @return array
     */
    public function validate_settings($newOptions, $moduleName)
    {
        if ('notifications' !== $moduleName) {
            return $newOptions;
        }

        $newOptions = is_array($newOptions) ? $newOptions : [];

        if (
            ! array_key_exists('subscription_default', $newOptions)
            && ! array_key_exists('subscription_page_id', $newOptions)
        ) {
            return $newOptions;
        }

        $default = isset($newOptions['subscription_default'])
            ? sanitize_key($newOptions['subscription_default'])
            : 'opt_out';
        $newOptions['subscription_default'] = in_array(
            $default,
            ['opt_in', 'opt_out'],
            true
        ) ? $default : 'opt_out';
        $newOptions['subscription_page_id'] = isset(
            $newOptions['subscription_page_id']
        ) ? absint($newOptions['subscription_page_id']) : 0;

        if (
            $newOptions['subscription_page_id'] > 0
            && 'page' !== get_post_type($newOptions['subscription_page_id'])
        ) {
            $newOptions['subscription_page_id'] = 0;
        }

        return $newOptions;
    }

    /**
     * Show preferences on a registered user's profile.
     *
     * @param \WP_User $user Profile user.
     *
     * @return void
     */
    public function render_user_profile($user)
    {
        if (
            ! $user instanceof \WP_User
            || (
                get_current_user_id() !== (int) $user->ID
                && ! current_user_can('edit_user', $user->ID)
            )
        ) {
            return;
        }

        echo '<h2 id="psppno-notification-subscriptions">';
        esc_html_e('Notification subscriptions', 'publishpress');
        echo '</h2>';
        echo '<p>';
        esc_html_e(
            'Choose which optional notification emails this account receives.',
            'publishpress'
        );
        echo '</p>';

        wp_nonce_field(
            static::PROFILE_NONCE_ACTION,
            static::PROFILE_NONCE_NAME
        );
        echo '<input type="hidden" name="psppno_subscription_form_present" value="1" />';
        echo $this->get_preferences_fields($user->ID, true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /**
     * Save preferences from a WordPress user profile.
     *
     * @param int $userId Profile user ID.
     *
     * @return void
     */
    public function save_user_profile($userId)
    {
        if (
            empty($_POST['psppno_subscription_form_present'])
            || ! current_user_can('edit_user', $userId)
            || ! isset($_POST[static::PROFILE_NONCE_NAME])
            || ! wp_verify_nonce(
                sanitize_text_field(
                    wp_unslash($_POST[static::PROFILE_NONCE_NAME])
                ),
                static::PROFILE_NONCE_ACTION
            )
        ) {
            return;
        }

        $selected = isset($_POST['psppno_subscription_preferences'])
            && is_array($_POST['psppno_subscription_preferences'])
            ? array_map(
                'absint',
                wp_unslash($_POST['psppno_subscription_preferences'])
            )
            : [];
        $default = isset($_POST['psppno_subscription_user_default'])
            ? sanitize_key(
                wp_unslash($_POST['psppno_subscription_user_default'])
            )
            : 'site_default';
        $source = get_current_user_id() === (int) $userId
            ? 'profile'
            : 'administrator';

        $this->save_preferences($userId, $selected, $default, $source);
        $this->save_notification_timezone($userId);
    }

    /**
     * Process a logged-in user's front-end preferences form.
     *
     * @return void
     */
    public function process_frontend_submission()
    {
        if (
            empty($_POST['psppno_subscription_action'])
            || 'update' !== sanitize_key(
                wp_unslash($_POST['psppno_subscription_action'])
            )
        ) {
            return;
        }

        if (! is_user_logged_in()) {
            wp_die(
                esc_html__(
                    'You must be logged in to update notification preferences.',
                    'publishpress'
                ),
                '',
                ['response' => 403]
            );
        }

        check_admin_referer(
            static::PROFILE_NONCE_ACTION,
            static::PROFILE_NONCE_NAME
        );

        $selected = isset($_POST['psppno_subscription_preferences'])
            && is_array($_POST['psppno_subscription_preferences'])
            ? array_map(
                'absint',
                wp_unslash($_POST['psppno_subscription_preferences'])
            )
            : [];
        $default = isset($_POST['psppno_subscription_user_default'])
            ? sanitize_key(
                wp_unslash($_POST['psppno_subscription_user_default'])
            )
            : 'site_default';

        $this->save_preferences(
            get_current_user_id(),
            $selected,
            $default,
            'front_end'
        );
        $this->save_notification_timezone(get_current_user_id());

        $redirect = wp_get_referer();
        if (! $redirect) {
            $redirect = home_url('/');
        }
        $redirect = remove_query_arg('psppno-subscriptions', $redirect);
        $redirect = add_query_arg(
            'psppno-subscriptions',
            'updated',
            $redirect
        );

        wp_safe_redirect($redirect);
        exit;
    }

    /**
     * Render the logged-in user's front-end preferences form.
     *
     * @param array|string $attributes Shortcode attributes.
     *
     * @return string
     */
    public function shortcode_user_subscriptions($attributes = [])
    {
        if (! is_user_logged_in()) {
            $message = __(
                'You must be logged in to manage notification preferences.',
                'publishpress'
            );

            return '<p class="psppno-subscriptions-login-required">'
                . esc_html(
                    apply_filters(
                        'publishpress_notifications_subscriptions_login_message',
                        $message
                    )
                )
                . '</p>';
        }

        $attributes = shortcode_atts(
            [
                'submit_label' => __(
                    'Save notification preferences',
                    'publishpress'
                ),
            ],
            is_array($attributes) ? $attributes : [],
            'psppno_user_subscriptions'
        );
        $notice = '';
        $status = '';
        // This presentation-only status does not change state.
        if (isset($_GET['psppno-subscriptions'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $status = sanitize_key(
                wp_unslash($_GET['psppno-subscriptions']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            );
        }

        if ('updated' === $status) {
            $notice = '<div class="psppno-subscriptions-notice" role="status">'
                . esc_html__(
                    'Your notification preferences were saved.',
                    'publishpress'
                )
                . '</div>';
        }

        ob_start();
        echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        ?>
        <form class="psppno-subscriptions-form" method="post">
            <?php
            wp_nonce_field(
                static::PROFILE_NONCE_ACTION,
                static::PROFILE_NONCE_NAME
            );
            ?>
            <input type="hidden" name="psppno_subscription_action" value="update" />
            <?php
            echo $this->get_preferences_fields( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                get_current_user_id(),
                false
            );
            ?>
            <p>
                <button type="submit">
                    <?php echo esc_html($attributes['submit_label']); ?>
                </button>
            </p>
        </form>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Render a link to the configured preference page or WordPress profile.
     *
     * @param array|string $attributes Shortcode attributes.
     *
     * @return string
     */
    public function shortcode_subscription_page($attributes = [])
    {
        $attributes = shortcode_atts(
            [
                'label' => __(
                    'Manage notification preferences',
                    'publishpress'
                ),
                'url' => '',
            ],
            is_array($attributes) ? $attributes : [],
            'psppno_subscription_page'
        );
        $url = is_scalar($attributes['url'])
            ? esc_url_raw((string) $attributes['url'])
            : '';

        if ('' === $url) {
            $url = $this->get_preferences_url();
        }

        return sprintf(
            '<a class="psppno-subscription-page-link" href="%s">%s</a>',
            esc_url($url),
            esc_html($attributes['label'])
        );
    }

    /**
     * Save explicit choices for every currently manageable workflow.
     *
     * @param int          $userId User ID.
     * @param array<mixed> $selectedWorkflowIds Checked workflow IDs.
     * @param string       $defaultPreference Personal default.
     * @param string       $source Submission source.
     *
     * @return bool
     */
    public function save_preferences(
        $userId,
        $selectedWorkflowIds,
        $defaultPreference,
        $source
    ) {
        $userId = absint($userId);
        if (! $userId || ! get_userdata($userId)) {
            return false;
        }

        $selectedWorkflowIds = array_values(
            array_unique(
                array_filter(
                    array_map('absint', (array) $selectedWorkflowIds)
                )
            )
        );
        $selectedLookup = array_fill_keys($selectedWorkflowIds, true);
        $timestamp = gmdate('c');
        $source = sanitize_key($source);
        $preferences = [];

        foreach ($this->get_manageable_workflows($userId) as $workflow) {
            $preferences[(int) $workflow->ID] = [
                'status' => isset($selectedLookup[$workflow->ID])
                    ? 'subscribed'
                    : 'unsubscribed',
                'updated_at' => $timestamp,
                'source' => $source,
            ];
        }

        $defaultPreference = $this->normalize_user_default(
            $defaultPreference
        );
        $preferencesKey = $this->get_user_meta_key(
            static::USER_META_PREFERENCES
        );
        $defaultKey = $this->get_user_meta_key(static::USER_META_DEFAULT);
        $updatedKey = $this->get_user_meta_key(static::USER_META_UPDATED);

        if (empty($preferences)) {
            delete_user_meta($userId, $preferencesKey);
        } else {
            update_user_meta($userId, $preferencesKey, $preferences);
        }

        update_user_meta($userId, $defaultKey, $defaultPreference);
        update_user_meta($userId, $updatedKey, $timestamp);

        /**
         * Fires after a user saves notification subscription choices.
         *
         * @param int   $userId User ID.
         * @param array $preferences Explicit workflow choices.
         * @param string $defaultPreference Personal default.
         * @param string $source Submission source.
         */
        do_action(
            'publishpress_notifications_subscription_preferences_saved',
            $userId,
            $preferences,
            $defaultPreference,
            $source
        );

        return true;
    }

    /**
     * Determine whether a registered user accepts a notification.
     *
     * @param int $userId User ID.
     * @param int $workflowId Notification workflow ID.
     *
     * @return bool
     */
    public function is_user_subscribed($userId, $workflowId)
    {
        $userId = absint($userId);
        $workflowId = absint($workflowId);

        if (
            ! $userId
            || ! $workflowId
            || '1' !== get_post_meta(
                $workflowId,
                static::META_WORKFLOW_ENABLED,
                true
            )
        ) {
            return true;
        }

        $preferences = $this->get_user_preferences($userId);
        if (isset($preferences[$workflowId])) {
            $status = is_array($preferences[$workflowId])
                && isset($preferences[$workflowId]['status'])
                ? sanitize_key($preferences[$workflowId]['status'])
                : $preferences[$workflowId];

            if (in_array($status, ['1', 1, true, 'subscribed'], true)) {
                return true;
            }
            if (in_array($status, ['0', 0, false, 'unsubscribed'], true)) {
                return false;
            }
        }

        $userDefault = $this->get_user_default($userId);
        if ('subscribed' === $userDefault) {
            $subscribed = true;
        } elseif ('unsubscribed' === $userDefault) {
            $subscribed = false;
        } else {
            $subscribed = 'opt_in' === $this->get_site_default();
        }

        /**
         * Filters the effective preference for a registered recipient.
         *
         * @param bool $subscribed Effective subscription state.
         * @param int  $userId User ID.
         * @param int  $workflowId Notification workflow ID.
         */
        return (bool) apply_filters(
            'publishpress_notifications_user_is_subscribed',
            $subscribed,
            $userId,
            $workflowId
        );
    }

    /**
     * Remove opted-out registered users from a workflow's receivers.
     *
     * Priority 950 applies current choices after digest or escalation
     * receivers are restored and before workflow exclusions run.
     *
     * @param array    $receivers Resolved receivers.
     * @param \WP_Post $workflow Notification workflow.
     * @param array    $args Event arguments.
     *
     * @return array
     */
    public function filter_workflow_receivers($receivers, $workflow, $args)
    {
        if (! $workflow instanceof \WP_Post) {
            return $receivers;
        }

        $registeredSubscriptionsEnabled = '1' === get_post_meta(
            $workflow->ID,
            static::META_WORKFLOW_ENABLED,
            true
        );
        $emailUnsubscribeEnabled = '1' === get_post_meta(
            $workflow->ID,
            static::META_EMAIL_UNSUBSCRIBE_ENABLED,
            true
        );
        if (! $registeredSubscriptionsEnabled && ! $emailUnsubscribeEnabled) {
            return $receivers;
        }

        $receivers = array_filter(
            (array) $receivers,
            function ($receiverData) use ($workflow, $registeredSubscriptionsEnabled, $emailUnsubscribeEnabled) {
                if (
                    ! is_array($receiverData)
                    || ! isset($receiverData['receiver'])
                ) {
                    return true;
                }

                if (static::is_required_admin_receiver($receiverData)) {
                    return true;
                }

                if ($emailUnsubscribeEnabled) {
                    $email = $this->get_receiver_email_address($receiverData['receiver']);
                    if (
                        is_email($email)
                        && static::is_email_unsubscribed($workflow->ID, $email)
                    ) {
                        return false;
                    }
                }

                $userId = $this->get_receiver_user_id(
                    $receiverData['receiver']
                );

                return ! $registeredSubscriptionsEnabled
                    || $userId < 1
                    || $this->is_user_subscribed($userId, $workflow->ID);
            }
        );

        /**
         * Filters receivers after registered-user preferences are applied.
         *
         * @param array    $receivers Remaining receivers.
         * @param \WP_Post $workflow Notification workflow.
         * @param array    $args Event arguments.
         */
        return apply_filters(
            'publishpress_notifications_receivers_after_subscriptions',
            array_values($receivers),
            $workflow,
            $args
        );
    }

    /**
     * Whether this workflow permits recipient-specific email unsubscribes.
     *
     * @param int $workflowId Workflow ID.
     * @return bool
     */
    public static function email_unsubscribe_enabled($workflowId)
    {
        $workflowId = absint($workflowId);

        return $workflowId > 0
            && PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW === get_post_type($workflowId)
            && '1' === get_post_meta(
                $workflowId,
                static::META_EMAIL_UNSUBSCRIBE_ENABLED,
                true
            );
    }

    /**
     * Check whether receiver metadata represents the required Site Administrator target.
     *
     * @param mixed $receiverData Workflow receiver data.
     * @return bool
     */
    public static function is_required_admin_receiver($receiverData)
    {
        return is_array($receiverData)
            && isset($receiverData['group'])
            && is_scalar($receiverData['group'])
            && 'site_admin' === sanitize_key((string) $receiverData['group']);
    }

    /**
     * Build a signed, expiring unsubscribe URL without putting an email address in it.
     *
     * @param int    $workflowId Workflow ID.
     * @param string $email Recipient email address.
     * @param array  $receiverData Workflow receiver metadata.
     * @return string
     */
    public static function get_email_unsubscribe_url($workflowId, $email, $receiverData = [])
    {
        $workflowId = absint($workflowId);
        $email = static::normalize_email_address($email);
        if (
            ! static::email_unsubscribe_enabled($workflowId)
            || static::is_required_admin_receiver($receiverData)
            || ! is_email($email)
        ) {
            return '';
        }

        $recipientHash = static::get_email_recipient_hash($workflowId, $email);
        $expires = time() + static::get_unsubscribe_link_lifetime();
        $signature = static::sign_unsubscribe_link($workflowId, $recipientHash, $expires);

        return add_query_arg(
            [
                'action' => static::EMAIL_UNSUBSCRIBE_ACTION,
                'workflow_id' => $workflowId,
                'recipient' => $recipientHash,
                'expires' => $expires,
                'signature' => $signature,
            ],
            admin_url('admin-post.php', 'https')
        );
    }

    /**
     * Check whether the recipient has unsubscribed from this workflow.
     *
     * @param int    $workflowId Workflow ID.
     * @param string $email Recipient email address.
     * @return bool
     */
    public static function is_email_unsubscribed($workflowId, $email)
    {
        $workflowId = absint($workflowId);
        $email = static::normalize_email_address($email);
        if (
            ! static::email_unsubscribe_enabled($workflowId)
            || ! is_email($email)
        ) {
            return false;
        }

        $recipientHash = static::get_email_recipient_hash($workflowId, $email);

        return false !== get_option(
            static::get_unsubscribe_option_name($workflowId, $recipientHash),
            false
        );
    }

    /**
     * Apply a signed unsubscribe request without revealing the address or workflow content.
     *
     * @return void
     */
    public function handle_email_unsubscribe()
    {
        $parameters = [];
        foreach (['workflow_id', 'recipient', 'expires', 'signature'] as $key) {
            if (
                ! isset($_GET[$key]) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This public action is authorized by its signed, expiring HMAC token; recipients do not need a logged-in session.
                || ! is_scalar($_GET[$key]) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This public action is authorized by its signed, expiring HMAC token; recipients do not need a logged-in session.
            ) {
                $this->render_unsubscribe_result(false);
            }
            $parameters[$key] = sanitize_text_field(
                wp_unslash($_GET[$key]) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The signed, expiring HMAC token authorizes this public action without requiring a user session.
            );
        }

        $workflowId = absint($parameters['workflow_id']);
        $recipientHash = strtolower($parameters['recipient']);
        $expires = ctype_digit($parameters['expires']) ? (int) $parameters['expires'] : 0;
        $signature = strtolower($parameters['signature']);
        $valid = $workflowId > 0
            && 1 === preg_match('/^[a-f0-9]{64}$/', $recipientHash)
            && 1 === preg_match('/^[a-f0-9]{64}$/', $signature)
            && $expires >= time()
            && static::email_unsubscribe_enabled($workflowId);

        if ($valid) {
            $expectedSignature = static::sign_unsubscribe_link(
                $workflowId,
                $recipientHash,
                $expires
            );
            $valid = hash_equals($expectedSignature, $signature);
        }

        if (! $valid) {
            $this->render_unsubscribe_result(false);
        }

        add_option(
            static::get_unsubscribe_option_name($workflowId, $recipientHash),
            time(),
            '',
            false
        );
        $this->render_unsubscribe_result(true);
    }

    /**
     * Render a minimal result page that contains no account or content details.
     *
     * @param bool $success Whether the signed request was accepted.
     * @return void
     */
    private function render_unsubscribe_result($success)
    {
        $title = $success
            ? __('Email preferences updated', 'publishpress')
            : __('Unsubscribe link unavailable', 'publishpress');
        $message = $success
            ? __('You have been unsubscribed from this notification.', 'publishpress')
            : __('This unsubscribe link is invalid or has expired.', 'publishpress');

        wp_die(
            '<p>' . esc_html($message) . '</p>',
            esc_html($title),
            ['response' => $success ? 200 : 400]
        );
    }

    /**
     * Normalize an email address before hashing or comparing it.
     *
     * @param mixed $email Recipient address.
     * @return string
     */
    private static function normalize_email_address($email)
    {
        if (! is_scalar($email)) {
            return '';
        }

        $email = trim((string) $email);
        $separatorPosition = strrpos($email, '/');
        if (false !== $separatorPosition) {
            $email = substr($email, $separatorPosition + 1);
        }

        return strtolower(sanitize_email($email));
    }

    /**
     * Return a keyed, site-specific identifier for an email recipient.
     *
     * @param int    $workflowId Workflow ID.
     * @param string $email Normalized email.
     * @return string
     */
    private static function get_email_recipient_hash($workflowId, $email)
    {
        $key = wp_salt('auth') . ':' . absint(get_current_blog_id());

        return hash_hmac(
            'sha256',
            absint($workflowId) . ':' . static::normalize_email_address($email),
            $key
        );
    }

    /**
     * Create the unique non-autoloaded option name for one workflow and email hash.
     *
     * @param int    $workflowId Workflow ID.
     * @param string $recipientHash Keyed recipient hash.
     * @return string
     */
    private static function get_unsubscribe_option_name($workflowId, $recipientHash)
    {
        return 'psppno_email_unsub_' . absint(get_current_blog_id()) . '_'
            . absint($workflowId) . '_' . $recipientHash;
    }

    /**
     * Sign the workflow, recipient, expiry, and current site context.
     *
     * @param int    $workflowId Workflow ID.
     * @param string $recipientHash Keyed recipient hash.
     * @param int    $expires Unix expiry time.
     * @return string
     */
    private static function sign_unsubscribe_link($workflowId, $recipientHash, $expires)
    {
        $payload = implode(
            '|',
            [
                absint(get_current_blog_id()),
                absint($workflowId),
                $recipientHash,
                absint($expires),
            ]
        );

        return hash_hmac('sha256', $payload, wp_salt('auth'));
    }

    /**
     * Return the configured token lifetime, bounded to one hour through one year.
     *
     * @return int
     */
    private static function get_unsubscribe_link_lifetime()
    {
        $lifetime = (int) apply_filters(
            'publishpress_notifications_email_unsubscribe_link_lifetime',
            static::EMAIL_UNSUBSCRIBE_LINK_LIFETIME
        );

        return max(HOUR_IN_SECONDS, min(YEAR_IN_SECONDS, $lifetime));
    }

    /**
     * Resolve an email address from any supported workflow receiver value.
     *
     * @param mixed $receiver Receiver identifier or address.
     * @return string
     */
    private function get_receiver_email_address($receiver)
    {
        if (is_numeric($receiver)) {
            $user = get_userdata(absint($receiver));
            return $user instanceof \WP_User
                ? static::normalize_email_address($user->user_email)
                : '';
        }

        if (is_object($receiver)) {
            if (isset($receiver->user_email)) {
                return static::normalize_email_address($receiver->user_email);
            }
            if (isset($receiver->email)) {
                return static::normalize_email_address($receiver->email);
            }
        }

        return static::normalize_email_address($receiver);
    }

    /**
     * Add this plugin's WordPress personal-data exporter.
     *
     * @param array $exporters Registered exporters.
     *
     * @return array
     */
    public function register_privacy_exporter($exporters)
    {
        $exporters['publishpress-notifications-subscriptions'] = [
            'exporter_friendly_name' => __(
                'PublishPress Planner notification subscriptions',
                'publishpress'
            ),
            'callback' => [$this, 'export_personal_data'],
        ];

        return $exporters;
    }

    /**
     * Add this plugin's WordPress personal-data eraser.
     *
     * @param array $erasers Registered erasers.
     *
     * @return array
     */
    public function register_privacy_eraser($erasers)
    {
        $erasers['publishpress-notifications-subscriptions'] = [
            'eraser_friendly_name' => __(
                'PublishPress Planner notification subscriptions',
                'publishpress'
            ),
            'callback' => [$this, 'erase_personal_data'],
        ];

        return $erasers;
    }

    /**
     * Export workflow preferences and legacy per-content follows.
     *
     * @param string $emailAddress Requested email address.
     * @param int    $page Export page.
     *
     * @return array
     */
    public function export_personal_data($emailAddress, $page = 1)
    {
        $user = get_user_by('email', $emailAddress);
        $page = max(1, absint($page));
        $data = [];

        if (! $user) {
            return ['data' => [], 'done' => true];
        }

        if (1 === $page) {
            $this->append_preference_export_data($data, $user);
        }

        $perPage = 100;
        $postIds = get_posts(
            [
                'post_type' => 'any',
                'post_status' => 'any',
                'posts_per_page' => $perPage,
                'paged' => $page,
                'orderby' => 'ID',
                'order' => 'ASC',
                'fields' => 'ids',
                'no_found_rows' => true,
                'tax_query' => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The registered taxonomy is the canonical indexed subscription relationship.
                    [
                        'taxonomy' => 'pp_notify_user',
                        'field' => 'slug',
                        'terms' => sanitize_title($user->user_login),
                    ],
                ],
            ]
        );

        foreach ((array) $postIds as $postId) {
            $postType = get_post_type_object(get_post_type($postId));
            $data[] = [
                'group_id' => 'publishpress-notifications-content-subscriptions',
                'group_label' => __(
                    'PublishPress Planner content subscriptions',
                    'publishpress'
                ),
                'item_id' => 'content-subscription-' . absint($postId),
                'data' => [
                    [
                        'name' => __(
                            'Content',
                            'publishpress'
                        ),
                        'value' => get_the_title($postId),
                    ],
                    [
                        'name' => __(
                            'Content type',
                            'publishpress'
                        ),
                        'value' => $postType
                            ? $postType->labels->singular_name
                            : get_post_type($postId),
                    ],
                    [
                        'name' => __('Edit URL', 'publishpress'),
                        'value' => get_edit_post_link($postId, 'raw'),
                    ],
                ],
            ];
        }

        return [
            'data' => $data,
            'done' => count($postIds) < $perPage,
        ];
    }

    /**
     * Erase workflow preferences and legacy per-content follows.
     *
     * @param string $emailAddress Requested email address.
     * @param int    $page Erasure page.
     *
     * @return array
     */
    public function erase_personal_data($emailAddress, $page = 1)
    {
        $user = get_user_by('email', $emailAddress);
        $removed = false;
        $retained = false;
        $messages = [];

        if (! $user) {
            return [
                'items_removed' => false,
                'items_retained' => false,
                'messages' => [],
                'done' => true,
            ];
        }

        foreach (
            [
                static::USER_META_PREFERENCES,
                static::USER_META_DEFAULT,
                static::USER_META_UPDATED,
                static::USER_META_TIMEZONE,
            ] as $metaPrefix
        ) {
            $metaKey = $this->get_user_meta_key($metaPrefix);
            if (metadata_exists('user', $user->ID, $metaKey)) {
                delete_user_meta($user->ID, $metaKey);
                $removed = true;
            }
        }

        $term = get_term_by(
            'name',
            $user->user_login,
            'pp_notify_user'
        );
        if ($term) {
            $result = wp_delete_term($term->term_id, 'pp_notify_user');
            if (is_wp_error($result)) {
                $retained = true;
                $messages[] = __(
                    'A per-content notification subscription could not be removed.',
                    'publishpress'
                );
            } else {
                $removed = true;
            }
        }

        return [
            'items_removed' => $removed,
            'items_retained' => $retained,
            'messages' => $messages,
            'done' => true,
        ];
    }

    /**
     * Add suggested text to the WordPress Privacy Policy Guide.
     *
     * @return void
     */
    public function add_privacy_policy_content()
    {
        if (! function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        $content = '<p>'
            . esc_html__(
                'PublishPress Planner can store notification opt-in and opt-out choices for registered users, including the date and source of the latest preference update. If a recipient selects a personal time zone, it is stored to schedule workflow messages during their local business hours. When email recipients are allowed to unsubscribe, the plugin stores a site-specific keyed hash of the recipient address and the workflow so that future messages for that combination can be stopped without retaining the address in the unsubscribe record. It can also store per-content Following relationships. Registered-user preferences and Following relationships are available to the WordPress personal-data export and erasure tools. Site owners should describe the notifications they send, their lawful basis, and their retention practices in their privacy policy.',
                'publishpress'
            )
            . '</p>';

        wp_add_privacy_policy_content(
            __('PublishPress Planner', 'publishpress'),
            wp_kses_post(wpautop($content, false))
        );
    }

    /**
     * Return the configured front-end preference URL or the user profile URL.
     *
     * @return string
     */
    public function get_preferences_url()
    {
        $options = $this->get_module_options();
        $pageId = isset($options->subscription_page_id)
            ? absint($options->subscription_page_id)
            : 0;

        if ($pageId > 0 && 'publish' === get_post_status($pageId)) {
            $url = get_permalink($pageId);
            if ($url) {
                return $url;
            }
        }

        return admin_url(
            'profile.php#psppno-notification-subscriptions'
        );
    }

    /**
     * Return published workflows that expose user preferences.
     *
     * @param int $userId User whose choices are being displayed.
     *
     * @return array<int, \WP_Post>
     */
    public function get_manageable_workflows($userId = 0)
    {
        $workflows = get_posts(
            [
                'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'orderby' => 'title',
                'order' => 'ASC',
                'no_found_rows' => true,
                'suppress_filters' => false,
                'meta_query' => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Workflow metadata is the canonical subscription opt-in switch.
                    [
                        'key' => static::META_WORKFLOW_ENABLED,
                        'value' => '1',
                    ],
                ],
            ]
        );

        /**
         * Filters notifications shown on a user's preference form.
         *
         * @param array $workflows Published subscribable workflows.
         * @param int   $userId User ID.
         */
        return (array) apply_filters(
            'publishpress_notifications_manageable_subscription_workflows',
            $workflows,
            absint($userId)
        );
    }

    /**
     * Build profile or front-end preference fields.
     *
     * @param int  $userId User ID.
     * @param bool $profileTable Whether to use WordPress profile table markup.
     *
     * @return string
     */
    private function get_preferences_fields($userId, $profileTable)
    {
        $workflows = $this->get_manageable_workflows($userId);
        $preferences = $this->get_user_preferences($userId);
        $userDefault = $this->get_user_default($userId);
        $siteDefault = 'opt_in' === $this->get_site_default()
            ? __('opted in', 'publishpress')
            : __('opted out', 'publishpress');
        $timezone = $this->get_notification_timezone($userId);
        $tableClass = $profileTable
            ? 'form-table'
            : 'psppno-subscriptions-table';

        ob_start();
        ?>
        <table class="<?php echo esc_attr($tableClass); ?>">
            <tbody>
                <tr>
                    <th scope="row">
                        <label for="psppno-notification-timezone">
                            <?php esc_html_e('Time zone for notification delivery', 'publishpress'); ?>
                        </label>
                    </th>
                    <td>
                        <select name="psppno_notification_timezone" id="psppno-notification-timezone">
                            <option value="" <?php selected($timezone, ''); ?>><?php esc_html_e('Use the site time zone', 'publishpress'); ?></option>
                            <?php foreach (timezone_identifiers_list() as $timezoneIdentifier) : ?>
                                <option value="<?php echo esc_attr($timezoneIdentifier); ?>" <?php selected($timezone, $timezoneIdentifier); ?>><?php echo esc_html(str_replace('_', ' ', $timezoneIdentifier)); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description"><?php esc_html_e('Used when a workflow is set to deliver during business hours. Leave the site time zone selected to use the WordPress site setting.', 'publishpress'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="psppno-subscription-user-default">
                        <?php
                        esc_html_e(
                            'New notifications',
                            'publishpress'
                        );
                        ?>
                        </label>
                    </th>
                    <td>
                        <select
                            name="psppno_subscription_user_default"
                            id="psppno-subscription-user-default"
                        >
                            <option
                                value="site_default"
                                <?php selected($userDefault, 'site_default'); ?>
                            >
                                <?php
                                printf(
                                    /* translators: %s: current site-wide default. */
                                    esc_html__(
                                        'Use site default (%s)',
                                        'publishpress'
                                    ),
                                    esc_html($siteDefault)
                                );
                                ?>
                            </option>
                            <option
                                value="subscribed"
                                <?php selected($userDefault, 'subscribed'); ?>
                            >
                                <?php
                                esc_html_e(
                                    'Subscribe by default',
                                    'publishpress'
                                );
                                ?>
                            </option>
                            <option
                                value="unsubscribed"
                                <?php selected($userDefault, 'unsubscribed'); ?>
                            >
                                <?php
                                esc_html_e(
                                    'Unsubscribe by default',
                                    'publishpress'
                                );
                                ?>
                            </option>
                        </select>
                        <p class="description">
                            <?php
                            esc_html_e(
                                'This is used for subscribable notifications created after these choices are saved.',
                                'publishpress'
                            );
                            ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <?php
                        esc_html_e(
                            'Available notifications',
                            'publishpress'
                        );
                        ?>
                    </th>
                    <td>
                        <?php if (empty($workflows)) : ?>
                            <p>
                                <?php
                                esc_html_e(
                                    'No notifications are currently available for user-managed subscriptions.',
                                    'publishpress'
                                );
                                ?>
                            </p>
                        <?php else : ?>
                            <fieldset>
                                <legend class="screen-reader-text">
                                    <?php
                                    esc_html_e(
                                        'Available notifications',
                                        'publishpress'
                                    );
                                    ?>
                                </legend>
                                <?php foreach ($workflows as $workflow) : ?>
                                    <?php
                                    $isSubscribed = $this->get_displayed_state(
                                        $userId,
                                        $workflow->ID,
                                        $preferences
                                    );
                                    ?>
                                    <label
                                        for="psppno-subscription-<?php echo esc_attr($workflow->ID); ?>"
                                    >
                                        <input
                                            type="checkbox"
                                            id="psppno-subscription-<?php echo esc_attr($workflow->ID); ?>"
                                            name="psppno_subscription_preferences[]"
                                            value="<?php echo esc_attr($workflow->ID); ?>"
                                            <?php checked($isSubscribed); ?>
                                        />
                                        <?php echo esc_html(get_the_title($workflow)); ?>
                                    </label>
                                    <br />
                                <?php endforeach; ?>
                            </fieldset>
                        <?php endif; ?>
                    </td>
                </tr>
            </tbody>
        </table>
        <p class="description">
            <?php
            esc_html_e(
                'Saving this form records the selected opt-in and opt-out choices and the time they were updated.',
                'publishpress'
            );
            ?>
        </p>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Resolve the checked state used on a preference form.
     *
     * @param int   $userId User ID.
     * @param int   $workflowId Workflow ID.
     * @param array $preferences Stored preferences.
     *
     * @return bool
     */
    private function get_displayed_state($userId, $workflowId, $preferences)
    {
        if (isset($preferences[$workflowId])) {
            $preference = $preferences[$workflowId];
            $status = is_array($preference) && isset($preference['status'])
                ? $preference['status']
                : $preference;

            return in_array(
                $status,
                ['1', 1, true, 'subscribed'],
                true
            );
        }

        return $this->is_user_subscribed($userId, $workflowId);
    }

    /**
     * Return stored choices for the current site.
     *
     * @param int $userId User ID.
     *
     * @return array
     */
    private function get_user_preferences($userId)
    {
        $preferences = get_user_meta(
            $userId,
            $this->get_user_meta_key(static::USER_META_PREFERENCES),
            true
        );

        return is_array($preferences) ? $preferences : [];
    }

    /**
     * Return a user's personal default.
     *
     * @param int $userId User ID.
     *
     * @return string
     */
    private function get_user_default($userId)
    {
        return $this->normalize_user_default(
            get_user_meta(
                $userId,
                $this->get_user_meta_key(static::USER_META_DEFAULT),
                true
            )
        );
    }

    /**
     * Sanitize a personal default.
     *
     * @param mixed $value Submitted value.
     *
     * @return string
     */
    private function normalize_user_default($value)
    {
        $value = sanitize_key($value);

        return in_array(
            $value,
            ['site_default', 'subscribed', 'unsubscribed'],
            true
        ) ? $value : 'site_default';
    }

    /**
     * Return the site-wide default setting.
     *
     * @return string
     */
    private function get_site_default()
    {
        $options = $this->get_module_options();
        $value = isset($options->subscription_default)
            ? sanitize_key($options->subscription_default)
            : 'opt_out';

        return in_array($value, ['opt_in', 'opt_out'], true)
            ? $value
            : 'opt_out';
    }

    /**
     * Return current Notifications module options.
     *
     * @return object
     */
    private function get_module_options()
    {
        if (
            function_exists('PublishPress')
            && isset(PublishPress()->modules->notifications->options)
        ) {
            return PublishPress()->modules->notifications->options;
        }

        $options = get_option(
            'publishpress_notifications_options',
            new \stdClass()
        );

        return is_array($options) ? (object) $options : $options;
    }

    /**
     * Build a site-specific user-meta key for Multisite-safe preferences.
     *
     * @param string $prefix Meta-key prefix.
     *
     * @return string
     */
    private function get_user_meta_key($prefix)
    {
        return $prefix . absint(get_current_blog_id());
    }

    /**
     * Return a validated personal delivery time zone, or the site default.
     *
     * @param int $userId User ID.
     * @return string
     */
    private function get_notification_timezone($userId)
    {
        $timezone = get_user_meta(
            absint($userId),
            $this->get_user_meta_key(static::USER_META_TIMEZONE),
            true
        );

        return is_string($timezone) && in_array($timezone, timezone_identifiers_list(), true)
            ? $timezone
            : '';
    }

    /**
     * Save a validated personal delivery time zone from a preferences form.
     *
     * @param int $userId User ID.
     * @return void
     */
    private function save_notification_timezone($userId)
    {
        // This helper is called only after the profile or front-end nonce is verified.
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        if (
            ! isset($_POST['psppno_notification_timezone'])
            || ! is_scalar($_POST['psppno_notification_timezone'])
        ) {
            return;
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        // The containing profile or front-end form verifies the shared nonce.
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        $timezone = sanitize_text_field(wp_unslash($_POST['psppno_notification_timezone']));
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        $metaKey = $this->get_user_meta_key(static::USER_META_TIMEZONE);

        if ('' === $timezone) {
            delete_user_meta(absint($userId), $metaKey);
        } elseif (in_array($timezone, timezone_identifiers_list(), true)) {
            update_user_meta(absint($userId), $metaKey, $timezone);
        }
    }

    /**
     * Resolve a registered user from receiver data or a matching direct email.
     *
     * @param mixed $receiver Receiver value.
     *
     * @return int
     */
    private function get_receiver_user_id($receiver)
    {
        if (is_numeric($receiver)) {
            return absint($receiver);
        }

        if (is_object($receiver)) {
            if (isset($receiver->ID)) {
                return absint($receiver->ID);
            }
            if (isset($receiver->id)) {
                return absint($receiver->id);
            }
        }

        if (is_scalar($receiver)) {
            $email = sanitize_email((string) $receiver);
            if (is_email($email)) {
                return absint(email_exists($email));
            }
        }

        return 0;
    }

    /**
     * Add stored preference details to a personal-data export.
     *
     * @param array    $data Export items.
     * @param \WP_User $user User account.
     *
     * @return void
     */
    private function append_preference_export_data(&$data, $user)
    {
        $preferences = $this->get_user_preferences($user->ID);
        $defaultKey = $this->get_user_meta_key(static::USER_META_DEFAULT);
        $updatedKey = $this->get_user_meta_key(static::USER_META_UPDATED);
        $timezoneKey = $this->get_user_meta_key(static::USER_META_TIMEZONE);

        if (
            empty($preferences)
            && ! metadata_exists('user', $user->ID, $defaultKey)
            && ! metadata_exists('user', $user->ID, $updatedKey)
            && ! metadata_exists('user', $user->ID, $timezoneKey)
        ) {
            return;
        }

        $itemData = [
            [
                'name' => __(
                    'Default for new notifications',
                    'publishpress'
                ),
                'value' => $this->get_user_default($user->ID),
            ],
        ];
        $updatedAt = get_user_meta($user->ID, $updatedKey, true);
        if ($updatedAt) {
            $itemData[] = [
                'name' => __(
                    'Preferences last updated',
                    'publishpress'
                ),
                'value' => sanitize_text_field($updatedAt),
            ];
        }
        $timezone = $this->get_notification_timezone($user->ID);
        if ('' !== $timezone) {
            $itemData[] = [
                'name' => __('Notification delivery time zone', 'publishpress'),
                'value' => $timezone,
            ];
        }

        foreach ($preferences as $workflowId => $preference) {
            $status = is_array($preference) && isset($preference['status'])
                ? sanitize_key($preference['status'])
                : sanitize_key($preference);
            $workflowTitle = get_the_title(absint($workflowId));
            if ('' === $workflowTitle) {
                $workflowTitle = sprintf(
                    /* translators: %d: notification workflow ID. */
                    __('Notification #%d', 'publishpress'),
                    absint($workflowId)
                );
            }
            $itemData[] = [
                'name' => $workflowTitle,
                'value' => 'subscribed' === $status
                    ? __('Subscribed', 'publishpress')
                    : __('Unsubscribed', 'publishpress'),
            ];

            if (is_array($preference) && ! empty($preference['updated_at'])) {
                $itemData[] = [
                    'name' => sprintf(
                        /* translators: %s: notification workflow title. */
                        __('%s preference updated', 'publishpress'),
                        $workflowTitle
                    ),
                    'value' => sanitize_text_field(
                        $preference['updated_at']
                    ),
                ];
            }
            if (is_array($preference) && ! empty($preference['source'])) {
                $itemData[] = [
                    'name' => sprintf(
                        /* translators: %s: notification workflow title. */
                        __('%s preference source', 'publishpress'),
                        $workflowTitle
                    ),
                    'value' => sanitize_key($preference['source']),
                ];
            }
        }

        $data[] = [
            'group_id' => 'publishpress-notifications-subscriptions',
            'group_label' => __(
                'PublishPress Planner notification subscriptions',
                'publishpress'
            ),
            'item_id' => 'subscription-preferences-'
                . absint(get_current_blog_id()),
            'data' => $itemData,
        ];
    }
}
