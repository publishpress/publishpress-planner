<?php
/**
 * Guided workflow templates for common notification scenarios.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Admin;

use PublishPress\Notifications\Workflow\Step\Event\Comment_Added;
use PublishPress\Notifications\Workflow\Step\Event\Comment_Awaiting_Moderation;
use PublishPress\Notifications\Workflow\Step\Event\Event_Registry;
use PublishPress\Notifications\Workflow\Step\Event\Post_StatusTransition;
use PublishPress\Notifications\Workflow\Step\Event\Post_Update;

\defined('ABSPATH') || exit;

class Workflow_Templates
{
    const PAGE_SLUG = 'publishpress-notifications-workflow-templates';

    const CREATE_ACTION = 'publishpress_notifications_create_template_workflow';


    const META_DEFAULT_CHANNEL = '_psppno_workflow_default_channel';

    const CHANNEL_NONCE_ACTION = 'psppno_save_workflow_default_channel';

    const CHANNEL_NONCE_NAME = 'psppno_workflow_default_channel_nonce';

    /**
     * Register the template chooser and draft creation handler.
     *
     * @return void
     */
    public function init()
    {
        add_action('admin_menu', [$this, 'register_menu'], 31);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_post_' . static::CREATE_ACTION, [$this, 'handle_create']);
        add_action('admin_notices', [$this, 'render_notice']);
        add_action(
            'add_meta_boxes_' . PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
            [$this, 'add_channel_metabox']
        );
        add_action(
            'publishpress_notif_save_workflow_metadata',
            [$this, 'save_channel_metabox'],
            45,
            2
        );
        add_filter('psppno_default_channel', [$this, 'filter_default_channel'], 10, 2);
    }

    /**
     * Load styles for the recipe library only.
     *
     * @param string $hookSuffix Current admin screen hook.
     * @return void
     */
    public function enqueue_assets($hookSuffix)
    {
        $suffix = '_page_' . static::PAGE_SLUG;
        if (substr((string) $hookSuffix, -strlen($suffix)) !== $suffix) {
            return;
        }

        wp_enqueue_style(
            'publishpress-notifications-workflow-templates',
            PUBLISHPRESS_URL . 'assets/css/admin-workflow-templates.css',
            [],
            PUBLISHPRESS_VERSION
        );
        wp_enqueue_style(
            'publishpress-select2',
            PUBLISHPRESS_URL . 'common/libs/select2/css/select2-full.min.css',
            [],
            PUBLISHPRESS_VERSION
        );
        wp_enqueue_style(
            'publishpress-notifications-role-multiselect',
            PUBLISHPRESS_URL . 'assets/css/admin-role-multiselect.css',
            ['publishpress-select2'],
            PUBLISHPRESS_VERSION
        );
        wp_enqueue_script(
            'publishpress-select2',
            PUBLISHPRESS_URL . 'common/libs/select2/js/select2-full.min.js',
            ['jquery'],
            PUBLISHPRESS_VERSION,
            true
        );
        wp_enqueue_script(
            'publishpress-notifications-workflow-templates',
            PUBLISHPRESS_URL . 'assets/js/admin-workflow-templates.js',
            ['jquery', 'publishpress-select2'],
            PUBLISHPRESS_VERSION,
            true
        );
        wp_localize_script(
            'publishpress-notifications-workflow-templates',
            'workflowTemplatesData',
            [
                'rolesPlaceholder' => __('Search and select roles', 'publishpress'),
            ]
        );
    }

    /**
     * Add the workflow template library under Notifications.
     *
     * @return void
     */
    public function register_menu()
    {
        Navigation::add_page(
            __('Workflow Templates', 'publishpress'),
            __('Templates', 'publishpress'),
            'edit_pp_notif_workflows',
            static::PAGE_SLUG,
            [$this, 'render_page']
        );
    }

    /**
     * Render either the recipe library or the guided configuration form.
     *
     * @return void
     */
    public function render_page()
    {
        $this->require_workflow_capability();

        // Read-only recipe selection; this request does not change workflow data.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $templateId = isset($_GET['template']) && is_scalar($_GET['template'])
            ? sanitize_key(wp_unslash($_GET['template']))
            : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $templates = static::get_templates();
        $template = isset($templates[$templateId]) ? $templates[$templateId] : null;

        include PUBLISHPRESS_VIEWS_PATH . '/workflow_templates.html.php';
    }

    /**
     * Create a configured workflow as a draft and open it in the standard editor.
     *
     * @return void
     */
    public function handle_create()
    {
        $this->require_workflow_capability();
        check_admin_referer(static::CREATE_ACTION);

        // The creation handler is shared by the recipe library and first-run wizard.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The action nonce was verified above.
        $isSetupWizard = isset($_POST['setup_wizard'])
            && is_scalar($_POST['setup_wizard'])
            && '1' === sanitize_text_field(wp_unslash($_POST['setup_wizard']));

        $templateId = isset($_POST['template']) && is_scalar($_POST['template'])
            ? sanitize_key(wp_unslash($_POST['template']))
            : '';
        $templates = static::get_templates();
        if (! isset($templates[$templateId])) {
            $this->redirect_to_templates('invalid_template', '', $isSetupWizard);
        }

        $template = $templates[$templateId];
        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- The action nonce is checked above and every field is allow-listed and sanitized below.
        $notification = isset($_POST['notification']) && is_array($_POST['notification'])
            ? wp_unslash($_POST['notification'])
            : [];
        // phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing
        $title = isset($notification['title']) && is_scalar($notification['title'])
            ? sanitize_text_field($notification['title'])
            : '';
        $subject = isset($notification['subject']) && is_scalar($notification['subject'])
            ? sanitize_text_field($notification['subject'])
            : '';
        $body = isset($notification['body']) && is_string($notification['body'])
            ? wp_kses_post($notification['body'])
            : '';

        $recipientChoices = static::sanitize_key_list(
            isset($notification['recipients']) ? $notification['recipients'] : []
        );
        $recipientChoices = array_values(
            array_intersect($recipientChoices, $template['recipients'])
        );
        $roles = static::sanitize_key_list(
            isset($notification['roles']) ? $notification['roles'] : []
        );
        $roles = array_values(array_intersect($roles, array_keys(get_editable_roles())));
        if (in_array('role', $recipientChoices, true) && empty($roles)) {
            $this->redirect_to_templates('choose_role', $templateId, $isSetupWizard);
        }

        if (empty($recipientChoices)) {
            $this->redirect_to_templates('choose_recipient', $templateId, $isSetupWizard);
        }

        $availablePostTypes = static::get_post_types();
        $postTypes = static::sanitize_key_list(
            isset($notification['post_types']) ? $notification['post_types'] : []
        );
        $postTypes = array_values(array_intersect($postTypes, array_keys($availablePostTypes)));

        $channel = isset($notification['channel']) && is_scalar($notification['channel'])
            ? sanitize_key((string) $notification['channel'])
            : 'email';
        $channels = static::get_channels();
        if (! isset($channels[$channel])) {
            $channel = 'email';
        }

        $statusFrom = isset($notification['status_from']) && is_scalar($notification['status_from'])
            ? sanitize_key($notification['status_from'])
            : '';
        $statusTo = isset($notification['status_to']) && is_scalar($notification['status_to'])
            ? sanitize_key($notification['status_to'])
            : '';
        if ('editorial_status' === $templateId) {
            $statuses = static::get_status_slugs();
            if (! in_array($statusFrom, $statuses, true) || ! in_array($statusTo, $statuses, true)) {
                $this->redirect_to_templates('choose_status', $templateId, $isSetupWizard);
            }
        }

        $title = '' !== $title ? $title : $template['title'];
        $subject = '' !== $subject ? $subject : $template['subject'];
        $body = '' !== $body ? $body : $template['body'];
        $postId = wp_insert_post(
            wp_slash(
                [
                    'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
                    'post_status' => 'draft',
                    'post_title' => $title,
                    'post_author' => get_current_user_id(),
                    'comment_status' => 'closed',
                    'ping_status' => 'closed',
                ]
            ),
            true
        );

        if (is_wp_error($postId)) {
            $this->redirect_to_templates('create_failed', $templateId, $isSetupWizard);
        }

        foreach ($template['events'] as $eventMetaKey) {
            update_post_meta($postId, $eventMetaKey, true);
        }

        if ('system' === $template['scope']) {
            update_post_meta($postId, '_psppno_evtcontsystem', true);
        } elseif (! empty($postTypes)) {
            update_post_meta($postId, '_psppno_evtcontposttype', true);
            static::replace_meta_values($postId, '_psppno_posttype', $postTypes);
        }

        static::save_recipients($postId, $recipientChoices, $roles);
        update_post_meta($postId, '_psppno_contsubject', wp_slash($subject));
        update_post_meta($postId, '_psppno_contbody', wp_slash($body));
        update_post_meta($postId, static::META_DEFAULT_CHANNEL, $channel);

        if ('editorial_status' === $templateId) {
            static::replace_meta_values($postId, '_psppno_poststatfrom', [$statusFrom]);
            static::replace_meta_values($postId, '_psppno_poststatto', [$statusTo]);
        }

        $editUrl = add_query_arg(
            [
                'post' => absint($postId),
                'action' => 'edit',
                'ppnotif_template_created' => 1,
            ],
            admin_url('post.php')
        );
        wp_safe_redirect($editUrl);
        exit;
    }

    /**
     * Show feedback after creating a draft or handling an invalid form.
     *
     * @return void
     */
    public function render_notice()
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        // Redirect parameters only control display of a static admin notice.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $isTemplatePage = isset($_GET['page']) && is_scalar($_GET['page'])
            && static::PAGE_SLUG === sanitize_key(wp_unslash($_GET['page']));
        if (
            ! $screen
            || (
                (! isset($screen->post_type) || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $screen->post_type)
                && ! $isTemplatePage
            )
        ) {
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
            return;
        }

        // These redirect parameters only choose static admin notice text.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $created = isset($_GET['ppnotif_template_created']);
        $setup = isset($_GET['ppnotif_setup']);
        $notice = isset($_GET['ppnotif_template_notice']) && is_scalar($_GET['ppnotif_template_notice'])
            ? sanitize_key(wp_unslash($_GET['ppnotif_template_notice']))
            : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $messages = [
            'choose_role' => __('Choose at least one role, or remove the role recipient.', 'publishpress'),
            'choose_recipient' => __('Choose at least one recipient for this workflow.', 'publishpress'),
            'choose_status' => __('Choose a valid previous and new status.', 'publishpress'),
            'invalid_template' => __('That workflow template is unavailable. Choose another recipe.', 'publishpress'),
            'create_failed' => __('The workflow draft could not be created. Please try again.', 'publishpress'),
        ];

        if ($created) {
            $type = 'success';
            $message = __('Your workflow draft is ready. Review the event, recipients, conditions, and message before publishing.', 'publishpress');
        } elseif ($setup) {
            $type = 'success';
            $message = __('Choose a workflow recipe to create your first reviewable draft.', 'publishpress');
        } elseif (isset($messages[$notice])) {
            $type = 'error';
            $message = $messages[$notice];
        } else {
            return;
        }

        printf(
            '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
            esc_attr($type),
            esc_html($message)
        );
    }

    /**
     * Register the default delivery channel setting on workflow editors.
     *
     * @return void
     */
    public function add_channel_metabox()
    {
        add_meta_box(
            'psppno-workflow-default-channel',
            __('Default recipient channel', 'publishpress'),
            [$this, 'render_channel_metabox'],
            PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
            'side',
            'default'
        );
    }

    /**
     * Render the per-workflow default channel control.
     *
     * @param \WP_Post $post Current workflow.
     * @return void
     */
    public function render_channel_metabox($post)
    {
        $selected = get_post_meta($post->ID, static::META_DEFAULT_CHANNEL, true);
        $selected = '' !== $selected ? sanitize_key($selected) : 'email';
        wp_nonce_field(static::CHANNEL_NONCE_ACTION, static::CHANNEL_NONCE_NAME);
        ?>
        <p>
            <label for="psppno-workflow-default-channel-select">
                <?php esc_html_e('Use this channel for recipients without a personal channel preference.', 'publishpress'); ?>
            </label>
        </p>
        <select id="psppno-workflow-default-channel-select" name="psppno_workflow_default_channel">
            <?php foreach (static::get_channels() as $channel => $label) : ?>
                <option value="<?php echo esc_attr($channel); ?>" <?php selected($selected, $channel); ?>>
                    <?php echo esc_html($label); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="description">
            <?php esc_html_e('Personal channel preferences take precedence. Site Administrator and direct email recipients continue to use email.', 'publishpress'); ?>
        </p>
        <?php
    }

    /**
     * Save a workflow's default recipient channel.
     *
     * @param int      $postId Workflow ID.
     * @param \WP_Post $post Workflow post.
     * @return void
     */
    public function save_channel_metabox($postId, $post)
    {
        if (
            ! $post instanceof \WP_Post
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $post->post_type
            || ! current_user_can('edit_post', $postId)
            // phpcs:disable WordPress.Security.NonceVerification.Missing -- A dedicated nonce is verified before metadata is updated.
            || ! isset($_POST[static::CHANNEL_NONCE_NAME])
            || ! is_scalar($_POST[static::CHANNEL_NONCE_NAME])
            || ! wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST[static::CHANNEL_NONCE_NAME])),
                static::CHANNEL_NONCE_ACTION
            )
            // phpcs:enable WordPress.Security.NonceVerification.Missing
        ) {
            return;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- The dedicated nonce was verified in the guard above.
        $channel = isset($_POST['psppno_workflow_default_channel'])
            && is_scalar($_POST['psppno_workflow_default_channel'])
            ? sanitize_key(wp_unslash($_POST['psppno_workflow_default_channel']))
            : 'email';
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        $channels = static::get_channels();
        if (! isset($channels[$channel])) {
            $channel = 'email';
        }

        update_post_meta($postId, static::META_DEFAULT_CHANNEL, $channel);
    }

    /**
     * Apply a workflow-specific channel only when a recipient has no personal choice.
     *
     * @param string $channel Existing default channel.
     * @param int    $workflowId Workflow ID.
     * @return string
     */
    public function filter_default_channel($channel, $workflowId = 0)
    {
        $workflowId = absint($workflowId);
        if (
            $workflowId < 1
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== get_post_type($workflowId)
        ) {
            return $channel;
        }

        $workflowChannel = sanitize_key(
            get_post_meta($workflowId, static::META_DEFAULT_CHANNEL, true)
        );
        $channels = static::get_channels();

        return isset($channels[$workflowChannel]) ? $workflowChannel : $channel;
    }

    /**
     * Common workflow recipes. Optional integrations appear only when registered.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_templates()
    {
        $templates = [
            'editorial_status' => [
                'title' => __('Editorial review: content moves to a new status', 'publishpress'),
                'description' => __('Start a review handoff when a post changes status. Choose the transition and recipients in the next step.', 'publishpress'),
                'events' => [Post_StatusTransition::META_KEY_SELECTED],
                'scope' => 'post',
                'recipients' => ['site_admin', 'author', 'role'],
                'status_transition' => true,
                'subject' => __('Review needed: [psppno_post title]', 'publishpress'),
                'body' => __("The content \"[psppno_post title]\" changed status and may need review.\n\nView it here: [psppno_post permalink]", 'publishpress'),
            ],
            'content_updated' => [
                'title' => __('Editorial updates: content is updated', 'publishpress'),
                'description' => __('Notify selected people when content is updated. You can narrow it to specific post types before creating the draft.', 'publishpress'),
                'events' => [Post_Update::META_KEY_SELECTED],
                'scope' => 'post',
                'recipients' => ['site_admin', 'author', 'role'],
                'subject' => __('Content updated: [psppno_post title]', 'publishpress'),
                'body' => __("The content \"[psppno_post title]\" was updated.\n\nView it here: [psppno_post permalink]", 'publishpress'),
            ],
            'comment_published' => [
                'title' => __('Comments: a new comment is published', 'publishpress'),
                'description' => __('Notify an administrator, the content author, or the commenter when a new comment is published.', 'publishpress'),
                'events' => [Comment_Added::META_KEY_SELECTED],
                'scope' => 'post',
                'recipients' => ['site_admin', 'author', 'comment_author', 'role'],
                'subject' => __('New comment on [psppno_post title]', 'publishpress'),
                'body' => __("A new comment was published on \"[psppno_post title]\".\n\nView the content here: [psppno_post permalink]", 'publishpress'),
            ],
            'comment_moderation' => [
                'title' => __('Comments: a comment is awaiting moderation', 'publishpress'),
                'description' => __('Start with an administrator notification for comments that need approval.', 'publishpress'),
                'events' => [Comment_Awaiting_Moderation::META_KEY_SELECTED],
                'scope' => 'post',
                'recipients' => ['site_admin', 'author', 'comment_author', 'role'],
                'subject' => __('Comment awaiting moderation on [psppno_post title]', 'publishpress'),
                'body' => __("A comment on \"[psppno_post title]\" is awaiting moderation.\n\nReview the content here: [psppno_post permalink]", 'publishpress'),
            ],
        ];

        $definitions = Event_Registry::get_definitions();
        if (isset($definitions['user_registered'])) {
            $templates['new_user'] = static::registered_event_template(
                __('User events: a new account is registered', 'publishpress'),
                __('Notify selected administrators or roles when a user registers.', 'publishpress'),
                $definitions['user_registered'],
                'user_registered',
                __('New user registered on [psppno_site name]', 'publishpress'),
                __('A new user account has been registered on [psppno_site name].', 'publishpress')
            );
        }

        if (isset($definitions['woocommerce_order_status_changed'])) {
            $templates['woocommerce_order'] = static::registered_event_template(
                __('WooCommerce: an order changes status', 'publishpress'),
                __('Create an internal alert for order status changes. This recipe appears when WooCommerce is active.', 'publishpress'),
                $definitions['woocommerce_order_status_changed'],
                'woocommerce_order_status_changed',
                __('Order status changed on [psppno_site name]', 'publishpress'),
                __('A WooCommerce order changed status. Review the order in your store dashboard.', 'publishpress')
            );
        }

        $updateEvents = [];
        foreach (['plugin_updated', 'theme_updated', 'wordpress_core_updated'] as $event) {
            if (isset($definitions[$event]['meta_key'])) {
                $updateEvents[] = $definitions[$event]['meta_key'];
            }
        }
        if (! empty($updateEvents)) {
            $templates['site_updates'] = [
                'title' => __('Site updates: WordPress, a plugin, or a theme is updated', 'publishpress'),
                'description' => __('Create an internal alert for WordPress core, plugin, or theme updates.', 'publishpress'),
                'events' => $updateEvents,
                'scope' => 'system',
                'recipients' => ['site_admin', 'role'],
                'subject' => __('A site update was installed on [psppno_site name]', 'publishpress'),
                'body' => __('A WordPress or plugin update was installed on [psppno_site name].', 'publishpress'),
            ];
        }

        /**
         * Filters the available guided workflow recipes.
         *
         * @param array<string, array<string, mixed>> $templates Template definitions.
         */
        return (array) apply_filters(
            'publishpress_notifications_workflow_templates',
            $templates
        );
    }

    /**
     * Create a recipe for an event supplied by Event_Registry.
     *
     * @param string               $title Template title.
     * @param string               $description User-facing template description.
     * @param array<string, mixed> $definition Event definition.
     * @param string               $event Event registry key.
     * @param string               $subject Default email subject.
     * @param string               $body Default email body.
     * @return array<string, mixed>
     */
    private static function registered_event_template($title, $description, $definition, $event, $subject, $body)
    {
        $scope = isset($definition['scope']) ? sanitize_key($definition['scope']) : 'system';

        return [
            'title' => $title,
            'description' => $description,
            'events' => [sanitize_key($definition['meta_key'])],
            'scope' => 'system' === $scope ? 'system' : 'post',
            'recipients' => 'content' === $scope
                ? ['site_admin', 'author', 'role']
                : ['site_admin', 'role'],
            'subject' => $subject,
            'body' => $body,
            'event' => $event,
        ];
    }

    /**
     * Store selected recipients in the format used by workflow receiver steps.
     *
     * @param int                  $postId Workflow ID.
     * @param array<int, string>   $recipients Selected receiver types.
     * @param array<int, string>   $roles Selected role slugs.
     * @return void
     */
    private static function save_recipients($postId, $recipients, $roles)
    {
        $receiverMeta = [
            'site_admin' => '_psppno_tositeadmin',
            'author' => '_psppno_toauthor',
            'comment_author' => '_psppno_tocommentauthor',
            'role' => '_psppno_torole',
        ];
        foreach ($receiverMeta as $receiver => $metaKey) {
            update_post_meta($postId, $metaKey, in_array($receiver, $recipients, true));
        }

        static::replace_meta_values(
            $postId,
            '_psppno_torolelist',
            in_array('role', $recipients, true) ? $roles : []
        );
    }

    /**
     * Replace repeatable metadata using WordPress's standard multi-value format.
     *
     * @param int                $postId Workflow ID.
     * @param string             $metaKey Metadata key.
     * @param array<int, string> $values Values to save.
     * @return void
     */
    private static function replace_meta_values($postId, $metaKey, $values)
    {
        delete_post_meta($postId, $metaKey);
        foreach (array_unique($values) as $value) {
            add_post_meta($postId, $metaKey, $value, false);
        }
    }

    /**
     * Sanitize a submitted list of key-like values without coercing arrays to strings.
     *
     * @param mixed $values Submitted list.
     * @return array<int, string>
     */
    private static function sanitize_key_list($values)
    {
        if (! is_array($values)) {
            return [];
        }

        $keys = [];
        foreach ($values as $value) {
            if (is_scalar($value)) {
                $keys[] = sanitize_key((string) $value);
            }
        }

        return array_values(array_unique(array_filter($keys)));
    }

    /**
     * Return content types available to workflows.
     *
     * @return array<string, string>
     */
    public static function get_post_types()
    {
        if (
            function_exists('PublishPress')
            && isset(PublishPress()->improved_notifications)
        ) {
            return PublishPress()->improved_notifications->get_all_post_types();
        }

        return [];
    }

    /**
     * Return workflow status slugs that may be used in a transition.
     *
     * @return array<int, string>
     */
    public static function get_status_slugs()
    {
        $statuses = array_keys(get_post_stati([], 'objects'));
        $statuses = array_merge($statuses, ['new', 'auto-draft', 'trash']);

        return array_values(array_unique(array_map('sanitize_key', $statuses)));
    }

    /**
     * Return role labels available for this administrator.
     *
     * @return array<string, string>
     */
    public static function get_roles()
    {
        $roles = [];
        foreach (get_editable_roles() as $slug => $role) {
            $roles[$slug] = isset($role['name']) ? translate_user_role($role['name']) : $slug;
        }

        return $roles;
    }

    /**
     * Return channels currently available to workflow recipients.
     *
     * @return array<string, string>
     */
    public static function get_channels()
    {
        $channels = apply_filters('psppno_filter_channels', []);
        $available = [];
        foreach ((array) $channels as $channel) {
            if (
                ! is_object($channel)
                || empty($channel->name)
                || (isset($channel->configured) && ! $channel->configured)
            ) {
                continue;
            }

            $name = sanitize_key($channel->name);
            if ('' !== $name) {
                $available[$name] = isset($channel->label)
                    ? sanitize_text_field($channel->label)
                    : $name;
            }
        }

        if (! isset($available['email'])) {
            $available['email'] = __('Email', 'publishpress');
        }

        return $available;
    }

    /**
     * Require workflow editing access before rendering or mutating workflow data.
     *
     * @return void
     */
    private function require_workflow_capability()
    {
        if (! current_user_can('edit_pp_notif_workflows')) {
            wp_die(
                esc_html__('You are not allowed to create notification workflows.', 'publishpress'),
                '',
                ['response' => 403]
            );
        }
    }

    /**
     * Return to the template chooser or setup wizard with a safe status code.
     *
     * @param string $notice Notice identifier.
     * @param string $templateId Template to reselect.
     * @param bool   $isSetupWizard Whether the request came from the first-run wizard.
     * @return void
     */
    private function redirect_to_templates($notice, $templateId = '', $isSetupWizard = false)
    {
        if ($isSetupWizard) {
            $url = add_query_arg(
                [
                    'page' => Workflow_Setup_Wizard::PAGE_SLUG,
                    'stage' => '' !== $templateId ? 'configure' : 'recipes',
                    'wizard_notice' => sanitize_key($notice),
                ],
                admin_url('admin.php')
            );
            if ('' !== $templateId) {
                $url = add_query_arg('template', sanitize_key($templateId), $url);
            }
            wp_safe_redirect($url);
            exit;
        }

        $args = [
            'page' => static::PAGE_SLUG,
            'ppnotif_template_notice' => sanitize_key($notice),
        ];
        if ('' !== $templateId) {
            $args['template'] = sanitize_key($templateId);
        }

        wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
        exit;
    }
}
