<?php
/**
 * Real notification preview and test delivery.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Admin;

defined('ABSPATH') || exit;

use Exception;
use PublishPress\Notifications\Integrations\PublishPress_Cart;
use PublishPress\Notifications\Workflow\Step\Channel\Email;
use PublishPress\Notifications\Workflow\Step\Event\Comment_Added;
use PublishPress\Notifications\Workflow\Step\Event\Comment_Approved;
use PublishPress\Notifications\Workflow\Step\Event\Comment_Awaiting_Moderation;
use PublishPress\Notifications\Workflow\Step\Event\Comment_Reply;
use PublishPress\Notifications\Workflow\Step\Event\Filter\Custom_Field_Change;
use PublishPress\Notifications\Workflow\Step\Event\Filter\User_Custom_Field_Change;
use PublishPress\Notifications\Workflow\Step\Event\Note_Added;
use PublishPress\Notifications\Workflow\Step\Event\Post_Meta_Change;
use PublishPress\Notifications\Workflow\Step\Event\User_Meta_Change;
use PublishPress\Notifications\Workflow\Step\Event\Event_Registry;
use PublishPress\Notifications\Workflow\Step\Event_Content\Custom_Field as Content_Custom_Field;
use PublishPress\Notifications\Workflow\Step\Event_Content\Filter\Custom_Field as Content_Custom_Field_Filter;
use PublishPress\Notifications\Workflow\Step\Custom_Field_Comparator;
use PublishPress\Notifications\Workflow\Workflow;
use WP_Post;
use WP_User;

class Preview_Test_Delivery
{
    const AJAX_NONCE_ACTION = 'publishpress_notifications_preview_test';

    const PREVIEW_ACTION = 'publishpress_notifications_preview';

    const TEST_ACTION = 'publishpress_notifications_send_test';

    /**
     * Register admin hooks.
     */
    public function init()
    {
        add_action(
            'add_meta_boxes_' . PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
            [$this, 'add_meta_box'],
            20
        );
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_ajax_' . static::PREVIEW_ACTION, [$this, 'ajax_preview']);
        add_action('wp_ajax_' . static::TEST_ACTION, [$this, 'ajax_send_test']);
    }

    /**
     * Add the preview and test metabox.
     */
    public function add_meta_box()
    {
        add_meta_box(
            'publishpress_notifications_preview_test',
            __('Preview and Test', 'publishpress'),
            [$this, 'render_meta_box'],
            PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
            'advanced',
            'default'
        );
    }

    /**
     * Load assets only on the notification editor.
     *
     * @param string $hookSuffix Current admin hook.
     */
    public function enqueue_assets($hookSuffix)
    {
        if (! in_array($hookSuffix, ['post.php', 'post-new.php'], true)) {
            return;
        }

        $screen = get_current_screen();
        if (! $screen || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $screen->post_type) {
            return;
        }

        wp_enqueue_style(
            'publishpress-notifications-preview-test',
            PUBLISHPRESS_URL . 'assets/css/admin-preview-test.css',
            [],
            PUBLISHPRESS_VERSION
        );
        wp_enqueue_script(
            'publishpress-notifications-preview-test',
            PUBLISHPRESS_URL . 'assets/js/admin-preview-test.js',
            ['jquery'],
            PUBLISHPRESS_VERSION,
            true
        );
        wp_localize_script(
            'publishpress-notifications-preview-test',
            'publishpressNotificationsPreviewTest',
            [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce(static::AJAX_NONCE_ACTION),
                'actions' => [
                    'preview' => static::PREVIEW_ACTION,
                    'test' => static::TEST_ACTION,
                ],
                'messages' => [
                    'working' => __('Rendering the notification…', 'publishpress'),
                    'error' => __('The notification could not be rendered.', 'publishpress'),
                    'noSubject' => __('(No subject)', 'publishpress'),
                    'notSet' => __('Not set', 'publishpress'),
                ],
            ]
        );
    }

    /**
     * Render the metabox.
     *
     * @param WP_Post $workflowPost Workflow being edited.
     */
    public function render_meta_box($workflowPost)
    {
        $currentUser = wp_get_current_user();
        $events = $this->get_available_events($workflowPost->ID);
        $samplePosts = $this->get_sample_posts($workflowPost->ID);
        $sampleUsers = $this->get_sample_users($currentUser);
        $eventRequiresContent = [];
        foreach (array_keys($events) as $event) {
            $eventRequiresContent[$event] = Event_Registry::requires_content($event);
        }
        $hasSystemEvent = in_array(false, $eventRequiresContent, true);
        $hasContent = '' !== (string) get_post_meta(
            $workflowPost->ID,
            '_psppno_contbody',
            true
        );

        $context = [
            'workflow_id' => $workflowPost->ID,
            'events' => $events,
            'event_requires_content' => $eventRequiresContent,
            'posts' => $samplePosts,
            'users' => $sampleUsers,
            'current_user_id' => $currentUser->ID,
            'test_email' => $currentUser->user_email,
            'can_run' => ! empty($events)
                && (! empty($samplePosts) || $hasSystemEvent)
                && ! empty($sampleUsers)
                && $hasContent,
        ];

        include PUBLISHPRESS_VIEWS_PATH . '/workflow_preview_test.html.php';
    }

    /**
     * Return events enabled for this workflow.
     *
     * @param int $workflowId Workflow post ID.
     *
     * @return array
     */
    private function get_available_events($workflowId)
    {
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- 'meta_key' is a key of this event map, not a query argument.
        $eventDefinitions = [
            Comment_Added::EVENT_NAME => [
                'meta_key' => Comment_Added::META_KEY_SELECTED,
                'label' => __('New comment published', 'publishpress'),
            ],
            Comment_Awaiting_Moderation::EVENT_NAME => [
                'meta_key' => Comment_Awaiting_Moderation::META_KEY_SELECTED,
                'label' => __('Comment awaiting moderation', 'publishpress'),
            ],
            Comment_Approved::EVENT_NAME => [
                'meta_key' => Comment_Approved::META_KEY_SELECTED,
                'label' => __('Comment approved', 'publishpress'),
            ],
            Comment_Reply::EVENT_NAME => [
                'meta_key' => Comment_Reply::META_KEY_SELECTED,
                'label' => __('Comment reply published', 'publishpress'),
            ],
            Note_Added::EVENT_NAME => [
                'meta_key' => Note_Added::META_KEY_SELECTED,
                'label' => __('Note added', 'publishpress'),
            ],
            Post_Meta_Change::EVENT_NAME => [
                'meta_key' => Post_Meta_Change::META_KEY_SELECTED,
                'label' => __('Custom field changed', 'publishpress'),
            ],
            'transition_post_status' => [
                'meta_key' => '_psppno_evtpostsave',
                'label' => __('Content moved to a new status', 'publishpress'),
            ],
            'post_update' => [
                'meta_key' => '_psppno_evtpostupdate',
                'label' => __('Content updated', 'publishpress'),
            ],
            'taxonomy_update' => [
                'meta_key' => '_psppno_evttaxonomyupdate',
                'label' => __('Content taxonomy updated', 'publishpress'),
            ],
            'editorial_comment' => [
                'meta_key' => '_psppno_evtedcomment',
                'label' => __('Editorial comment added', 'publishpress'),
            ],
        ];

        foreach (Event_Registry::get_definitions() as $event => $definition) {
            $eventDefinitions[$event] = [
                'meta_key' => $definition['meta_key'],
                'label' => $definition['label'],
            ];
        }
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key

        $workflowMeta = get_post_meta($workflowId);
        $events = [];
        foreach ($eventDefinitions as $event => $definition) {
            if (! empty($workflowMeta[$definition['meta_key']][0])) {
                $events[$event] = $definition['label'];
            }
        }

        return $events;
    }

    /**
     * Return recent content matching the workflow's saved post-type filters.
     *
     * @param int $workflowId Workflow post ID.
     *
     * @return array
     */
    private function get_sample_posts($workflowId)
    {
        $postTypes = [];
        if (get_post_meta($workflowId, '_psppno_evtcontposttype', true)) {
            $postTypes = array_filter(
                array_map('sanitize_key', (array) get_post_meta($workflowId, '_psppno_posttype'))
            );
        }

        if (empty($postTypes)) {
            global $publishpress;

            if (
                isset($publishpress->improved_notifications)
                && method_exists($publishpress->improved_notifications, 'get_all_post_types')
            ) {
                $postTypes = array_keys(
                    $publishpress->improved_notifications->get_all_post_types()
                );
            }
        }

        $postTypes = array_values(
            array_filter(
                array_unique($postTypes),
                function ($postType) {
                    return PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $postType
                        && post_type_exists($postType);
                }
            )
        );

        if (empty($postTypes)) {
            return [];
        }

        $limit = (int) apply_filters('publishpress_notifications_preview_content_limit', 100);
        $limit = max(1, min(500, $limit));

        $queryArgs = [
            'post_type' => $postTypes,
            'post_status' => 'any',
            'posts_per_page' => $limit,
            'orderby' => 'modified',
            'order' => 'DESC',
            'perm' => 'readable',
            'no_found_rows' => true,
            'suppress_filters' => false,
        ];

        $taxQuery = $this->get_sample_posts_tax_query($workflowId);
        if (! empty($taxQuery)) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- limits the preview picker to the workflow's taxonomy filter; the query is capped by posts_per_page and no_found_rows.
            $queryArgs['tax_query'] = $taxQuery;
        }

        /**
         * Filters the content query used by the notification preview picker.
         *
         * @param array $queryArgs  WP_Query arguments.
         * @param int   $workflowId Notification workflow ID.
         */
        $queryArgs = apply_filters(
            'publishpress_notifications_preview_content_query_args',
            $queryArgs,
            $workflowId
        );

        $posts = get_posts($queryArgs);

        if (! get_post_meta($workflowId, Content_Custom_Field::META_KEY_SELECTED, true)) {
            return $posts;
        }

        $field = get_post_meta(
            $workflowId,
            Content_Custom_Field_Filter::META_KEY_FIELD,
            true
        );
        $field = is_scalar($field) ? (string) $field : '';
        $operator = Custom_Field_Comparator::sanitize_operator(
            get_post_meta(
                $workflowId,
                Content_Custom_Field_Filter::META_KEY_OPERATOR,
                true
            )
        );
        $expected = get_post_meta(
            $workflowId,
            Content_Custom_Field_Filter::META_KEY_VALUE,
            true
        );

        if ('' === $field) {
            return [];
        }

        return array_values(
            array_filter(
                $posts,
                function ($post) use ($field, $operator, $expected) {
                    if ('any' === $operator) {
                        return metadata_exists('post', $post->ID, $field);
                    }

                    return Custom_Field_Comparator::matches(
                        get_post_meta($post->ID, $field, true),
                        $operator,
                        $expected
                    );
                }
            )
        );
    }

    /**
     * Build taxonomy clauses that mirror the workflow's saved content filters.
     *
     * @param int $workflowId Workflow post ID.
     *
     * @return array
     */
    private function get_sample_posts_tax_query($workflowId)
    {
        $taxQuery = ['relation' => 'AND'];

        if (get_post_meta($workflowId, '_psppno_evtcontcategory', true)) {
            $categories = array_filter(
                array_map('sanitize_title', (array) get_post_meta($workflowId, '_psppno_whencategory'))
            );
            if (! empty($categories)) {
                $taxQuery[] = [
                    'taxonomy' => 'category',
                    'field' => 'slug',
                    'terms' => $categories,
                    'operator' => 'IN',
                ];
            }
        }

        if (get_post_meta($workflowId, '_psppno_evtconttaxonomy', true)) {
            $termIds = array_filter(
                array_map('absint', (array) get_post_meta($workflowId, '_psppno_whenterm'))
            );
            if (! empty($termIds)) {
                $terms = get_terms(
                    [
                        'include' => $termIds,
                        'hide_empty' => false,
                    ]
                );

                if (! is_wp_error($terms) && ! empty($terms)) {
                    $termsByTaxonomy = [];
                    foreach ($terms as $term) {
                        $termsByTaxonomy[$term->taxonomy][] = (int) $term->term_id;
                    }

                    $termQuery = ['relation' => 'OR'];
                    foreach ($termsByTaxonomy as $taxonomy => $taxonomyTermIds) {
                        $termQuery[] = [
                            'taxonomy' => $taxonomy,
                            'field' => 'term_id',
                            'terms' => $taxonomyTermIds,
                            'operator' => 'IN',
                        ];
                    }
                    $taxQuery[] = $termQuery;
                }
            }
        }

        return count($taxQuery) > 1 ? $taxQuery : [];
    }

    /**
     * Return users available as the preview recipient context.
     *
     * @param WP_User $currentUser Current administrator.
     *
     * @return array
     */
    private function get_sample_users($currentUser)
    {
        $limit = (int) apply_filters('publishpress_notifications_preview_user_limit', 100);
        $limit = max(1, min(500, $limit));

        $users = get_users(
            [
                'number' => $limit,
                'orderby' => 'display_name',
                'order' => 'ASC',
                'fields' => ['ID', 'display_name', 'user_email'],
            ]
        );

        $indexedUsers = [];
        foreach ($users as $user) {
            if (! empty($user->user_email)) {
                $indexedUsers[$user->ID] = $user;
            }
        }

        if ($currentUser->exists() && ! empty($currentUser->user_email)) {
            $indexedUsers[$currentUser->ID] = $currentUser;
        }

        uasort(
            $indexedUsers,
            function ($firstUser, $secondUser) {
                return strcasecmp($firstUser->display_name, $secondUser->display_name);
            }
        );

        return $indexedUsers;
    }

    /**
     * Render a preview response.
     */
    public function ajax_preview()
    {
        try {
            $request = $this->get_validated_request();
            $rendered = $this->render_notification(
                $request['workflow'],
                $request['sample_post'],
                $request['receiver'],
                $request['event']
            );
            $eventArgs = $this->build_event_args(
                $request['workflow']->ID,
                $request['sample_post'],
                $request['event']
            );
            $headerSummary = Email::summarize_email_headers(
                $this->get_email_headers(
                    $request['workflow']->ID,
                    $eventArgs,
                    $request['event'],
                    true
                )
            );
            $response = $this->prepare_response(
                $rendered,
                $request['receiver'],
                $request['event_label'],
                __('Preview rendered from the saved notification.', 'publishpress'),
                $headerSummary
            );
        } catch (\Throwable $exception) {
            $this->send_generic_ajax_error('preview', $exception);
        }

        wp_send_json_success($response);
    }

    /**
     * Send the rendered notification to the current user's email address.
     */
    public function ajax_send_test()
    {
        try {
            $request = $this->get_validated_request();
            $rendered = $this->render_notification(
                $request['workflow'],
                $request['sample_post'],
                $request['receiver'],
                $request['event']
            );
            $currentUser = wp_get_current_user();
            if (! $currentUser->exists() || ! is_email($currentUser->user_email)) {
                wp_send_json_error(
                    ['message' => __('Your account does not have a valid email address.', 'publishpress')],
                    400
                );
            }

            $eventArgs = $this->build_event_args(
                $request['workflow']->ID,
                $request['sample_post'],
                $request['event']
            );
            $headers = $this->get_email_headers(
                $request['workflow']->ID,
                $eventArgs,
                $request['event'],
                true
            );
            $configuredHeaderSummary = Email::summarize_email_headers($headers);
            $headers = array_values(
                array_filter(
                    $headers,
                    function ($header) {
                        if (! is_string($header)) {
                            return true;
                        }

                        $normalizedHeader = strtolower(ltrim($header));

                        return 0 !== strpos($normalizedHeader, 'cc:')
                            && 0 !== strpos($normalizedHeader, 'bcc:');
                    }
                )
            );

            global $publishpress;
            $sent = $publishpress->notifications->send_single_email(
                $currentUser->user_email,
                $rendered['subject'],
                $rendered['body'],
                $headers
            );

            if (! $sent) {
                wp_send_json_error(
                    [
                        'message' => __(
                            'WordPress could not hand the test email to the configured mail system.',
                            'publishpress'
                        ),
                    ],
                    500
                );
            }

            do_action(
                'publishpress_notifications_test_email_sent',
                $request['workflow']->ID,
                $request['sample_post'] instanceof WP_Post
                    ? $request['sample_post']->ID
                    : 0,
                $request['receiver']->ID,
                $currentUser->user_email
            );

            $copiesConfigured = '' !== $configuredHeaderSummary['cc']
                || '' !== $configuredHeaderSummary['bcc'];
            $successMessage = $copiesConfigured
                ? sprintf(
                    /* translators: %s: current user's email address. */
                    __(
                        'Test email sent to %s. CC and BCC recipients were omitted from the test.',
                        'publishpress'
                    ),
                    $currentUser->user_email
                )
                : sprintf(
                    /* translators: %s: current user's email address. */
                    __('Test email sent to %s.', 'publishpress'),
                    $currentUser->user_email
                );

            $response = $this->prepare_response(
                $rendered,
                $request['receiver'],
                $request['event_label'],
                $successMessage,
                $configuredHeaderSummary
            );
        } catch (\Throwable $exception) {
            $this->send_generic_ajax_error('test', $exception);
        }

        wp_send_json_success($response);
    }

    /**
     * Return a generic AJAX error while logging diagnostics only in debug mode.
     *
     * @param string    $action    Failed action identifier.
     * @param \Throwable $exception Failure details for the debug log.
     */
    private function send_generic_ajax_error($action, $exception)
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Diagnostics are logged only when WP_DEBUG is enabled.
            error_log(
                sprintf(
                    '[PublishPress Planner] %s failed (%s): %s',
                    sanitize_key($action),
                    get_class($exception),
                    sanitize_text_field($exception->getMessage())
                )
            );
        }

        $message = 'preview' === $action
            ? __('The notification preview could not be generated. Please check the workflow and try again.', 'publishpress')
            : __('The test notification could not be sent. Please check the workflow and try again.', 'publishpress');

        wp_send_json_error(['message' => $message], 500);
    }

    /**
     * Build the effective headers used for preview or test delivery.
     *
     * @param int    $workflowId Workflow post ID.
     * @param array  $eventArgs Event arguments.
     * @param string $event Event key.
     * @param bool   $includeCopies Whether CC and BCC should be included.
     *
     * @return array
     */
    private function get_email_headers($workflowId, $eventArgs, $event, $includeCopies)
    {
        $action = 'transition_post_status' === $event ? 'status-change' : 'comment';
        $workflow = Workflow::load_by_id($workflowId);
        $workflow->event_args = $eventArgs;
        $shortcodesRegistered = false;

        try {
            $workflow->do_shortcodes_in_content(
                ['subject' => '', 'body' => ''],
                get_current_user_id(),
                'email'
            );
            $shortcodesRegistered = true;
            $headers = Email::get_workflow_email_headers(
                $workflowId,
                $includeCopies
            );
        } finally {
            if ($shortcodesRegistered) {
                $workflow->unregister_shortcodes();
            }
        }

        return apply_filters(
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Planner-compatible public hook kept for backward compatibility.
            'pp_notification_send_email_message_headers',
            $headers,
            $action,
            $eventArgs
        );
    }

    /**
     * Validate and normalize the AJAX request.
     *
     * @return array
     */
    private function get_validated_request()
    {
        check_ajax_referer(static::AJAX_NONCE_ACTION, 'nonce');

        $workflowId = isset($_POST['workflow_id'])
            ? absint(wp_unslash($_POST['workflow_id']))
            : 0;
        $samplePostId = isset($_POST['sample_post_id'])
            ? absint(wp_unslash($_POST['sample_post_id']))
            : 0;
        $receiverId = isset($_POST['receiver_user_id'])
            ? absint(wp_unslash($_POST['receiver_user_id']))
            : 0;
        $event = isset($_POST['event'])
            ? substr(sanitize_key(wp_unslash($_POST['event'])), 0, 64)
            : '';

        $workflow = get_post($workflowId);
        if (
            ! $workflow instanceof WP_Post
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $workflow->post_type
        ) {
            wp_send_json_error(
                ['message' => __('The notification does not exist.', 'publishpress')],
                404
            );
        }

        if (! current_user_can('edit_post', $workflowId)) {
            wp_send_json_error(
                ['message' => __('You do not have permission to test this notification.', 'publishpress')],
                403
            );
        }

        $receiver = get_user_by('ID', $receiverId);
        if (! $receiver instanceof WP_User) {
            wp_send_json_error(
                ['message' => __('Select a valid sample recipient.', 'publishpress')],
                400
            );
        }

        if (
            get_current_user_id() !== $receiver->ID
            && ! current_user_can('list_users')
        ) {
            wp_send_json_error(
                ['message' => __('You do not have permission to preview another user.', 'publishpress')],
                403
            );
        }

        $events = $this->get_available_events($workflowId);
        if (! isset($events[$event])) {
            wp_send_json_error(
                ['message' => __('Select an event enabled for this notification.', 'publishpress')],
                400
            );
        }

        $samplePost = null;
        if (Event_Registry::requires_content($event)) {
            $samplePost = get_post($samplePostId);
            if (
                ! $samplePost instanceof WP_Post
                || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW === $samplePost->post_type
            ) {
                wp_send_json_error(
                    ['message' => __('Select a valid content item.', 'publishpress')],
                    400
                );
            }

            if (! current_user_can('read_post', $samplePostId)) {
                wp_send_json_error(
                    ['message' => __('You do not have permission to preview the selected content.', 'publishpress')],
                    403
                );
            }

            $availablePostIds = wp_list_pluck($this->get_sample_posts($workflowId), 'ID');
            if (! in_array($samplePostId, array_map('absint', $availablePostIds), true)) {
                wp_send_json_error(
                    [
                        'message' => __(
                            'The selected content does not match the saved notification filters.',
                            'publishpress'
                        ),
                    ],
                    400
                );
            }
        }

        return [
            'workflow' => $workflow,
            'sample_post' => $samplePost,
            'receiver' => $receiver,
            'event' => $event,
            'event_label' => $events[$event],
        ];
    }

    /**
     * Render the saved workflow using real content and recipient data.
     *
     * @param WP_Post $workflowPost Workflow post.
     * @param WP_Post|null $samplePost Sample content.
     * @param WP_User $receiver Sample recipient.
     * @param string  $event Event key.
     *
     * @return array
     *
     * @throws Exception When the workflow content cannot be rendered.
     */
    private function render_notification($workflowPost, $samplePost, $receiver, $event)
    {
        $workflow = Workflow::load_by_id($workflowPost->ID);
        $workflow->event_args = $this->build_event_args(
            $workflowPost->ID,
            $samplePost,
            $event
        );

        $contentTemplate = $workflow->get_content();
        if (empty($contentTemplate['body'])) {
            throw new Exception(
                esc_html__('Save a message body before previewing this notification.', 'publishpress')
            );
        }

        $shortcodesRegistered = false;
        try {
            $content = $workflow->do_shortcodes_in_content(
                $contentTemplate,
                $receiver->ID,
                'email'
            );
            $shortcodesRegistered = true;

            return Email::prepare_email_content(
                $content,
                Email::get_workflow_email_format($workflowPost->ID)
            );
        } finally {
            if ($shortcodesRegistered) {
                $workflow->unregister_shortcodes();
            }
        }
    }

    /**
     * Build realistic event arguments for the selected sample content.
     *
     * @param int     $workflowId Workflow post ID.
     * @param WP_Post|null $samplePost Sample post.
     * @param string  $event Selected event.
     *
     * @return array
     */
    private function build_event_args($workflowId, $samplePost, $event)
    {
        $params = [];
        if ($samplePost instanceof WP_Post) {
            $params = [
                'post_id' => (int) $samplePost->ID,
                'old_status' => $samplePost->post_status,
                'new_status' => $samplePost->post_status,
            ];
        }

        $registeredDefinition = Event_Registry::get_definition($event);
        if (null !== $registeredDefinition) {
            $params = array_merge(
                $params,
                $this->build_registered_preview_params(
                    $event,
                    $registeredDefinition,
                    $samplePost
                )
            );
        }

        if (Post_Meta_Change::EVENT_NAME === $event) {
            $field = get_post_meta(
                $workflowId,
                Custom_Field_Change::META_KEY_FIELD,
                true
            );
            $field = is_scalar($field) ? (string) $field : '';
            $changeTypes = [];
            foreach (
                (array) get_post_meta(
                    $workflowId,
                    Custom_Field_Change::META_KEY_CHANGE_TYPE
                )
                as $changeType
            ) {
                if (! is_scalar($changeType)) {
                    continue;
                }

                $changeType = sanitize_key((string) $changeType);
                if (in_array($changeType, ['added', 'updated', 'deleted'], true)) {
                    $changeTypes[] = $changeType;
                }
            }
            $changeType = ! empty($changeTypes) ? reset($changeTypes) : 'updated';
            $currentValue = '' !== $field
                ? get_post_meta($samplePost->ID, $field, true)
                : '';

            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Preview event payload key, not a database query.
            $params['meta_key'] = $field;
            $params['meta_change_type'] = $changeType;
            $params['meta_old_value'] = 'added' === $changeType ? '' : $currentValue;
            $params['meta_new_value'] = 'deleted' === $changeType ? '' : $currentValue;
        } elseif (User_Meta_Change::EVENT_NAME === $event) {
            $field = get_post_meta(
                $workflowId,
                User_Custom_Field_Change::META_KEY_FIELD,
                true
            );
            $field = is_scalar($field) ? (string) $field : '';
            $changeTypes = [];
            foreach (
                (array) get_post_meta(
                    $workflowId,
                    User_Custom_Field_Change::META_KEY_CHANGE_TYPE
                )
                as $changeType
            ) {
                if (! is_scalar($changeType)) {
                    continue;
                }

                $changeType = sanitize_key((string) $changeType);
                if (in_array($changeType, ['added', 'updated', 'deleted'], true)) {
                    $changeTypes[] = $changeType;
                }
            }
            $changeType = ! empty($changeTypes) ? reset($changeTypes) : 'updated';
            $affectedUserId = isset($params['affected_user_id'])
                ? absint($params['affected_user_id'])
                : get_current_user_id();
            $currentValue = '' !== $field
                ? get_user_meta($affectedUserId, $field, true)
                : '';

            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Preview event payload key, not a database query.
            $params['meta_key'] = $field;
            $params['meta_change_type'] = $changeType;
            $params['meta_old_value'] = 'added' === $changeType ? '' : $currentValue;
            $params['meta_new_value'] = 'deleted' === $changeType ? '' : $currentValue;
        } elseif ('transition_post_status' === $event && $samplePost instanceof WP_Post) {
            $oldStatuses = get_post_meta($workflowId, '_psppno_poststatfrom');
            $newStatuses = get_post_meta($workflowId, '_psppno_poststatto');

            if (! empty($oldStatuses)) {
                $params['old_status'] = reset($oldStatuses);
            }
            if (! empty($newStatuses)) {
                $params['new_status'] = reset($newStatuses);
            }
        } elseif ('taxonomy_update' === $event && $samplePost instanceof WP_Post) {
            $taxonomies = get_post_meta($workflowId, '_psppno_taxonomiesfrom');
            if (empty($taxonomies)) {
                $taxonomies = get_object_taxonomies($samplePost->post_type);
            }

            $taxonomy = ! empty($taxonomies) ? reset($taxonomies) : '';
            $params['taxonomy'] = sanitize_key($taxonomy);
            $params['terms'] = [];

            if ($params['taxonomy'] && taxonomy_exists($params['taxonomy'])) {
                $termIds = wp_get_object_terms(
                    $samplePost->ID,
                    $params['taxonomy'],
                    ['fields' => 'ids']
                );
                if (! is_wp_error($termIds)) {
                    $params['terms'] = array_map('absint', $termIds);
                }
            }
        } elseif (in_array(
            $event,
            [
                Comment_Added::EVENT_NAME,
                Comment_Awaiting_Moderation::EVENT_NAME,
                Comment_Approved::EVENT_NAME,
                Comment_Reply::EVENT_NAME,
                Note_Added::EVENT_NAME,
            ],
            true
        ) && $samplePost instanceof WP_Post) {
            $comment = $this->get_sample_comment($samplePost->ID, $event);
            $params['comment_id'] = $comment ? (int) $comment->comment_ID : 0;
            $params['comment_parent_id'] = $comment ? (int) $comment->comment_parent : 0;
            $params['comment_status'] = $comment ? wp_get_comment_status($comment) : '';
            $params['comment_type'] = Note_Added::EVENT_NAME === $event
                ? 'note'
                : 'comment';

            if (Note_Added::EVENT_NAME === $event) {
                $params['note_id'] = $params['comment_id'];
                $params['note_parent_id'] = $params['comment_parent_id'];
            }

            if (Comment_Approved::EVENT_NAME === $event) {
                $params['comment_old_status'] = 'unapproved';
                $params['comment_new_status'] = 'approved';
            }
        } elseif ('editorial_comment' === $event && $samplePost instanceof WP_Post) {
            $comments = get_comments(
                [
                    'post_id' => $samplePost->ID,
                    'status' => 'editorial-comment',
                    'number' => 1,
                    'orderby' => 'comment_date_gmt',
                    'order' => 'DESC',
                ]
            );
            $params['comment_id'] = ! empty($comments)
                ? (int) $comments[0]->comment_ID
                : 0;
        }

        return [
            'event' => $event,
            'user_id' => get_current_user_id(),
            'params' => $params,
        ];
    }

    /**
     * Build representative data for a registered event preview.
     *
     * @param string               $event Event name.
     * @param array<string, mixed> $definition Event definition.
     * @param WP_Post|null         $samplePost Optional post-backed object.
     *
     * @return array<string, mixed>
     */
    private function build_registered_preview_params($event, $definition, $samplePost)
    {
        $objectType = isset($definition['object_type'])
            ? sanitize_key($definition['object_type'])
            : 'event';
        $params = [
            'object_type' => $objectType,
            'object_id' => $samplePost instanceof WP_Post ? (int) $samplePost->ID : 0,
            'object_label' => $samplePost instanceof WP_Post
                ? ($samplePost->post_title ?: sprintf(
                    /* translators: %d: Content ID. */
                    __('Content #%d', 'publishpress'),
                    $samplePost->ID
                ))
                : $definition['label'],
            'event_datetime' => current_time('mysql'),
        ];

        if ('media' === $objectType) {
            $attachment = $samplePost;
            if (! $attachment instanceof WP_Post || 'attachment' !== $attachment->post_type) {
                $attachments = get_posts(
                    [
                        'post_type' => 'attachment',
                        'post_status' => ['inherit', 'private', 'publish', 'draft', 'trash'],
                        'posts_per_page' => 1,
                        'orderby' => 'date',
                        'order' => 'DESC',
                    ]
                );
                $attachment = ! empty($attachments) ? reset($attachments) : null;
            }

            if ($attachment instanceof WP_Post) {
                $attachmentId = (int) $attachment->ID;
                $metadata = wp_get_attachment_metadata($attachmentId);
                $filePath = get_attached_file($attachmentId);
                $params = array_merge(
                    $params,
                    [
                        'object_id' => $attachmentId,
                        'object_label' => $attachment->post_title
                            ?: sprintf(
                                /* translators: %d: Attachment ID. */
                                __('Media #%d', 'publishpress'),
                                $attachmentId
                            ),
                        'media_id' => $attachmentId,
                        'media_title' => $attachment->post_title,
                        'media_filename' => $filePath ? wp_basename($filePath) : '',
                        'media_url' => wp_get_attachment_url($attachmentId),
                        'media_mime_type' => $attachment->post_mime_type,
                        'media_file_size' => $filePath && file_exists($filePath)
                            ? size_format(filesize($filePath))
                            : '',
                        'media_width' => is_array($metadata) && isset($metadata['width'])
                            ? absint($metadata['width'])
                            : '',
                        'media_height' => is_array($metadata) && isset($metadata['height'])
                            ? absint($metadata['height'])
                            : '',
                        'media_caption' => $attachment->post_excerpt,
                        'media_description' => $attachment->post_content,
                        'media_alt_text' => get_post_meta(
                            $attachmentId,
                            '_wp_attachment_image_alt',
                            true
                        ),
                        'media_edit_link' => get_edit_post_link($attachmentId, ''),
                    ]
                );
                if (! empty($definition['requires_content'])) {
                    $params['post_id'] = $attachmentId;
                }
            }
        } elseif ('term' === $objectType) {
            $terms = get_terms(
                [
                    'hide_empty' => false,
                    'number' => 1,
                    'orderby' => 'term_id',
                    'order' => 'DESC',
                ]
            );
            if (! is_wp_error($terms) && ! empty($terms)) {
                $term = reset($terms);
                $taxonomyObject = get_taxonomy($term->taxonomy);
                $params = array_merge(
                    $params,
                    [
                        'object_id' => (int) $term->term_id,
                        'object_label' => $term->name,
                        'term_id' => (int) $term->term_id,
                        'term_name' => $term->name,
                        'term_slug' => $term->slug,
                        'taxonomy' => $term->taxonomy,
                        'taxonomy_label' => $taxonomyObject
                            ? $taxonomyObject->labels->singular_name
                            : $term->taxonomy,
                        'term_description' => $term->description,
                        'term_parent_id' => (int) $term->parent,
                        'term_permalink' => is_wp_error(get_term_link($term))
                            ? ''
                            : get_term_link($term),
                        'term_edit_link' => get_edit_term_link(
                            $term->term_id,
                            $term->taxonomy
                        ),
                    ]
                );
            }
        } elseif ('site' === $objectType && is_multisite()) {
            $site = get_site();
            if ($site instanceof \WP_Site) {
                $params = array_merge(
                    $params,
                    [
                        'object_id' => (int) $site->blog_id,
                        'object_label' => get_bloginfo('name'),
                        'site_id' => (int) $site->blog_id,
                        'site_name' => get_bloginfo('name'),
                        'site_url' => get_site_url($site->blog_id),
                        'site_domain' => $site->domain,
                        'site_path' => $site->path,
                        'network_id' => (int) $site->site_id,
                    ]
                );
            }
        } elseif (in_array($objectType, ['user', 'customer'], true)) {
            $user = wp_get_current_user();
            $params = array_merge(
                $params,
                [
                    'object_id' => (int) $user->ID,
                    'object_label' => $user->display_name,
                    'affected_user_id' => (int) $user->ID,
                    'affected_user_login' => $user->user_login,
                    'affected_user_email' => $user->user_email,
                    'affected_user_display_name' => $user->display_name,
                    'affected_user_roles' => array_values((array) $user->roles),
                ]
            );
            if ('user_role_changed' === $event) {
                $params['old_roles'] = ['subscriber'];
                $params['new_role'] = ! empty($user->roles)
                    ? reset($user->roles)
                    : 'subscriber';
            } elseif ('user_login_failed' === $event) {
                $params['attempted_login'] = $user->user_login;
                $params['ip_address'] = '127.0.0.1';
                $params['failure_codes'] = ['incorrect_password'];
            } elseif ('user_password_reset_requested' === $event) {
                $params['password_event'] = 'reset_requested';
            } elseif ('user_password_changed' === $event) {
                $params['password_event'] = 'reset';
            }
            if ('customer' === $objectType) {
                $params['customer_id'] = (int) $user->ID;
                $params['customer_first_name'] = $user->first_name;
                $params['customer_last_name'] = $user->last_name;
                $params['customer_email'] = $user->user_email;
            }
        } elseif ('system_update' === $objectType) {
            global $wp_version;

            if ('plugin_updated' === $event) {
                if (! function_exists('get_plugins')) {
                    require_once ABSPATH . 'wp-admin/includes/plugin.php';
                }
                $plugins = get_plugins();
                $pluginFile = ! empty($plugins) ? key($plugins) : '';
                $plugin = $pluginFile && isset($plugins[$pluginFile])
                    ? $plugins[$pluginFile]
                    : [];
                $params['object_label'] = ! empty($plugin['Name'])
                    ? $plugin['Name']
                    : __('Sample plugin', 'publishpress');
                $params['update_component_type'] = 'plugin';
                $params['update_name'] = $params['object_label'];
                $params['update_slug'] = $pluginFile
                    ? sanitize_key(dirname($pluginFile))
                    : 'sample-plugin';
                $params['update_file'] = $pluginFile;
                $params['update_old_version'] = __('Previous version', 'publishpress');
                $params['update_new_version'] = ! empty($plugin['Version'])
                    ? $plugin['Version']
                    : __('Current version', 'publishpress');
            } elseif ('theme_updated' === $event) {
                $theme = wp_get_theme();
                $params['object_label'] = $theme->get('Name');
                $params['update_component_type'] = 'theme';
                $params['update_name'] = $theme->get('Name');
                $params['update_slug'] = $theme->get_stylesheet();
                $params['update_file'] = '';
                $params['update_old_version'] = __('Previous version', 'publishpress');
                $params['update_new_version'] = $theme->get('Version');
            } else {
                $params['object_label'] = __('WordPress core', 'publishpress');
                $params['update_component_type'] = 'core';
                $params['update_name'] = __('WordPress core', 'publishpress');
                $params['update_slug'] = 'wordpress';
                $params['update_file'] = '';
                $params['update_old_version'] = __('Previous version', 'publishpress');
                $params['update_new_version'] = $wp_version;
            }
            $params['update_action'] = 'updated';
        } elseif (PublishPress_Cart::is_event($event)) {
            $recordType = 'cart_subscription' === $objectType
                ? 'subscription'
                : 'order';
            $cartParams = PublishPress_Cart::latest_record_params($recordType);
            if (! empty($cartParams)) {
                $params = array_merge($params, $cartParams);
            }
        } elseif ('order' === $objectType && function_exists('wc_get_orders')) {
            $orders = wc_get_orders(
                [
                    'limit' => 1,
                    'orderby' => 'date',
                    'order' => 'DESC',
                ]
            );
            if (! empty($orders)) {
                $order = reset($orders);
                $params = array_merge(
                    $params,
                    [
                        'object_id' => (int) $order->get_id(),
                        'object_label' => sprintf(
                            /* translators: %s: Order number. */
                            __('Order #%s', 'publishpress'),
                            $order->get_order_number()
                        ),
                        'order_id' => (int) $order->get_id(),
                        'order_number' => $order->get_order_number(),
                        'order_status' => $order->get_status(),
                        'order_total' => $order->get_total(),
                        'order_currency' => $order->get_currency(),
                        'customer_id' => $order->get_customer_id(),
                    ]
                );
            }
        } elseif ('product' === $objectType && $samplePost instanceof WP_Post) {
            $params['product_id'] = (int) $samplePost->ID;
            if (function_exists('wc_get_product')) {
                $product = wc_get_product($samplePost->ID);
                if ($product) {
                    $params['product_name'] = $product->get_name();
                    $params['product_sku'] = $product->get_sku();
                    $params['product_type'] = $product->get_type();
                    $params['product_status'] = $product->get_status();
                    $params['stock_quantity'] = $product->get_stock_quantity();
                    $params['stock_status'] = $product->get_stock_status();
                }
            }
        } elseif ('coupon' === $objectType && $samplePost instanceof WP_Post) {
            $params['coupon_id'] = (int) $samplePost->ID;
            if (class_exists('WC_Coupon')) {
                $coupon = new \WC_Coupon($samplePost->ID);
                $params['coupon_code'] = $coupon->get_code();
                $params['coupon_amount'] = $coupon->get_amount();
                $params['coupon_discount_type'] = $coupon->get_discount_type();
            }
        } elseif ('review' === $objectType && $samplePost instanceof WP_Post) {
            $comments = get_comments(
                [
                    'post_id' => $samplePost->ID,
                    'number' => 1,
                    'orderby' => 'comment_date_gmt',
                    'order' => 'DESC',
                ]
            );
            if (! empty($comments)) {
                $comment = reset($comments);
                $params['object_id'] = (int) $comment->comment_ID;
                $params['object_label'] = sprintf(
                    /* translators: %s: Review author name. */
                    __('Review by %s', 'publishpress'),
                    $comment->comment_author
                );
                $params['comment_id'] = (int) $comment->comment_ID;
                $params['review_id'] = (int) $comment->comment_ID;
                $params['review_rating'] = (int) get_comment_meta(
                    $comment->comment_ID,
                    'rating',
                    true
                );
                $params['review_status'] = wp_get_comment_status($comment);
            }
        }

        if ('woocommerce_order_status_changed' === $event) {
            $params['old_status'] = isset($params['order_status'])
                ? $params['order_status']
                : 'pending';
            $params['new_status'] = 'processing';
        }

        return $params;
    }

    /**
     * Return a comment that represents the selected preview event.
     *
     * @param int    $postId Parent post ID.
     * @param string $event Selected event.
     *
     * @return \WP_Comment|null
     */
    private function get_sample_comment($postId, $event)
    {
        $queryArgs = [
            'post_id' => absint($postId),
            'status' => Comment_Awaiting_Moderation::EVENT_NAME === $event
                ? 'hold'
                : 'approve',
            'type' => Note_Added::EVENT_NAME === $event
                ? 'note'
                : 'comment',
            'number' => Comment_Reply::EVENT_NAME === $event ? 20 : 1,
            'orderby' => 'comment_date_gmt',
            'order' => 'DESC',
        ];

        if (Note_Added::EVENT_NAME === $event) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Preview-only query excludes internal Note status markers.
            $queryArgs['meta_query'] = [
                [
                    'key' => '_wp_note_status',
                    'compare' => 'NOT EXISTS',
                ],
            ];
        }

        $comments = get_comments($queryArgs);

        foreach ((array) $comments as $comment) {
            if (
                Comment_Reply::EVENT_NAME !== $event
                || (int) $comment->comment_parent > 0
            ) {
                return $comment;
            }
        }

        return null;
    }

    /**
     * Prepare safe JSON data for the isolated preview iframe.
     *
     * @param array   $rendered Rendered email.
     * @param WP_User $receiver Sample recipient.
     * @param string  $eventLabel Event label.
     * @param string  $message Status message.
     * @param array   $headers Effective email header summary.
     *
     * @return array
     */
    private function prepare_response($rendered, $receiver, $eventLabel, $message, $headers = [])
    {
        $headers = array_merge(
            [
                'content_type' => '',
                'from' => '',
                'reply_to' => '',
                'cc' => '',
                'bcc' => '',
            ],
            $headers
        );
        $isPlainText = false !== stripos($headers['content_type'], 'text/plain');
        $body = isset($rendered['body']) ? $rendered['body'] : '';

        return [
            'subject' => isset($rendered['subject']) ? wp_strip_all_tags($rendered['subject']) : '',
            'body' => $isPlainText
                ? nl2br(esc_html($body))
                : wp_kses($body, Email_Preview_HTML_Policy::allowed_html()),
            'recipient' => sprintf(
                '%s <%s>',
                $receiver->display_name,
                $receiver->user_email
            ),
            'event' => $eventLabel,
            'format' => $isPlainText
                ? __('Plain text', 'publishpress')
                : __('HTML', 'publishpress'),
            'from' => sanitize_text_field($headers['from']),
            'replyTo' => sanitize_text_field($headers['reply_to']),
            'cc' => sanitize_text_field($headers['cc']),
            'bcc' => sanitize_text_field($headers['bcc']),
            'message' => $message,
        ];
    }
}
