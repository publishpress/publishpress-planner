<?php
defined('ABSPATH') || exit;

/**
 * @package PublishPress
 * @author  PublishPress
 *
 * Copyright (c) 2022 PublishPress
 *
 * ------------------------------------------------------------------------------
 * Based on Edit Flow
 * Author: Daniel Bachhuber, Scott Bressler, Mohammad Jangda, Automattic, and
 * others
 * Copyright (c) 2009-2016 Mohammad Jangda, Daniel Bachhuber, et al.
 * ------------------------------------------------------------------------------
 *
 * This file is part of PublishPress
 *
 * PublishPress is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * PublishPress is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with PublishPress.  If not, see <http://www.gnu.org/licenses/>.
 */

use PublishPress\Notifications\Helper;
use PublishPress\Notifications\Traits\Dependency_Injector;
use PublishPress\Notifications\Traits\PublishPress_Module;
use PublishPress\Notifications\Workflow\Step\Action\Notification as Notification;
use PublishPress\Notifications\Workflow\Step\Content\Main as Content_Main;
use PublishPress\Notifications\Workflow\Step\Event\Comment_Added;
use PublishPress\Notifications\Workflow\Step\Event\Comment_Approved;
use PublishPress\Notifications\Workflow\Step\Event\Comment_Awaiting_Moderation;
use PublishPress\Notifications\Workflow\Step\Event\Comment_Reply;
use PublishPress\Notifications\Workflow\Step\Event\Editorial_Comment as Event_Editorial_Comment;
use PublishPress\Notifications\Workflow\Step\Event\Filter\Post_Status as Filter_Post_Status;
use PublishPress\Notifications\Workflow\Step\Event\Note_Added;
use PublishPress\Notifications\Workflow\Step\Event\Post_Meta_Change;
use PublishPress\Notifications\Workflow\Step\Event\Post_StatusTransition;
use PublishPress\Notifications\Workflow\Step\Event\Post_TaxonomyUpdate;
use PublishPress\Notifications\Workflow\Step\Event\Post_Update;
use PublishPress\Notifications\Workflow\Step\Event_Content\Filter\Post_Type as Post_Type_Filter;
use PublishPress\Notifications\Workflow\Step\Event_Content\Post_Type;
use PublishPress\Notifications\Workflow\Step\Receiver\Site_Admin as Receiver_Site_Admin;

if (! class_exists('PP_Improved_Notifications')) {
    /**
     * class Notifications
     */
    #[\AllowDynamicProperties]
    class PP_Improved_Notifications extends PP_Module
    {
        use Dependency_Injector, PublishPress_Module;

        const SETTINGS_SLUG = 'pp-improved-notifications-settings';

        const META_KEY_IS_DEFAULT_WORKFLOW = '_psppno_is_default_workflow';

        public $module_name = 'improved-notifications';

        /**
         * Instance for the module
         *
         * @var stdClass
         */
        public $module;

        /**
         * List of workflows
         *
         * @var array
         */
        protected $workflows;

        /**
         * List of published workflows
         *
         * @var array
         */
        protected $published_workflows;

        /**
         * Default workflows which are currently stored
         *
         * @var array
         */
        protected $stored_defaults;

        /**
         * Comment events already dispatched during the current request.
         *
         * @var array
         */
        private $triggered_standard_comment_events = [];

        /**
         * Note events already dispatched during the current request.
         *
         * @var array
         */
        private $triggered_note_events = [];

        /**
         * Original values captured before post metadata updates.
         *
         * @var array
         */
        private $pending_post_meta_updates = [];

        /**
         * Original values captured before post metadata deletions.
         *
         * @var array
         */
        private $pending_post_meta_deletions = [];

        /**
         * Custom-field events already dispatched during the current request.
         *
         * @var array
         */
        private $triggered_custom_field_events = [];

        /**
         * Construct the Notifications class
         */
        public function __construct()
        {
            global $publishpress;

            $this->viewsPath = dirname(dirname(dirname(__FILE__))) . '/views';

            $this->module_url = $this->get_module_url(__FILE__);

            // Register the module with PublishPress
            $args = [
                'title' => __('Advanced Notifications', 'publishpress'),
                'short_description' => false,
                'extended_description' => false,
                'module_url' => $this->module_url,
                'icon_class' => 'dashicons dashicons-feedback',
                'slug' => 'improved-notifications',
                'default_options' => [
                    'enabled' => 'on',
                    'post_types' => ['post'],
                    'default_channels' => apply_filters('psppno_filter_default_notification_channel', 'email'),
                    'duplicated_notification_threshold' => Notification::DEFAULT_DUPLICATED_NOTIFICATION_THRESHOLD_IN_MINUTES,
                    'workflow_revisions_enabled' => 'off',
                ],
                'notification_options' => true,
                'autoload' => false,
                'skip_settings' => true,
            ];

            // Apply a filter to the default options
            $args['default_options'] = apply_filters('publishpress_notif_default_options', $args['default_options']);
            $this->module = $publishpress->register_module(
                PublishPress\Legacy\Util::sanitize_module_name($this->module_name),
                $args
            );

            parent::__construct();
        }

        /**
         * Initialize the module. Conditionally loads if the module is enabled
         */
        public function init()
        {
            if (is_admin()) {
                add_action('admin_enqueue_scripts', [$this, 'add_admin_scripts']);

                add_action('admin_init', [$this, 'register_settings']);

                // Workflow form
                add_filter('get_sample_permalink_html', [$this, 'filter_get_sample_permalink_html_workflow'], 9, 5);
                add_filter('post_row_actions', [$this, 'filter_row_actions'], 10, 2);
                add_action(
                    'add_meta_boxes_' . PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
                    [$this, 'action_meta_boxes_workflow']
                );

                // Add fields to the user's profile screen to select notification channels
                add_action('show_user_profile', [$this, 'user_profile_fields']);
                add_action('edit_user_profile', [$this, 'user_profile_fields']);
                // Add action to save data from the user's profile screen
                add_action('personal_options_update', [$this, 'save_user_profile_fields']);
                add_action('edit_user_profile_update', [$this, 'save_user_profile_fields']);
                // Load CSS
                add_action('admin_print_styles', [$this, 'add_admin_styles']);

                // Inject the PublishPress footer
                add_filter('admin_footer_text', [$this, 'update_footer_admin']);
            }

            add_action('save_post', [$this, 'save_meta_boxes'], 10, 2);

            // Cancel the PublishPress and PublishPress Slack Notifications, since they will be sent by the cron task.
            add_filter('publishpress_slack_enable_notifications', [$this, 'filter_slack_enable_notifications']);
            remove_all_actions('pp_send_notification_status_update');
            remove_all_actions('pp_send_notification_comment');


            // Add action to intercept transition between post status - post save
            add_action('wp_after_insert_post', [$this, 'action_transition_post_status'], 999, 4);
            add_action('wp_after_insert_post', [$this, 'action_update_post'], 995, 4);

            // Add action to intercep new editorial comments
            add_action('pp_post_insert_editorial_comment', [$this, 'action_editorial_comment'], 999, 3);

            add_action(
                'wp_insert_comment',
                [$this, 'action_standard_comment_inserted'],
                999,
                2
            );
            add_action(
                'transition_comment_status',
                [$this, 'action_standard_comment_status_changed'],
                999,
                3
            );
            add_action(
                'rest_after_insert_comment',
                [$this, 'action_note_inserted_via_rest'],
                20,
                3
            );

            add_filter(
                'update_post_metadata',
                [$this, 'capture_post_meta_before_update'],
                999,
                5
            );
            add_filter(
                'delete_post_metadata',
                [$this, 'capture_post_meta_before_delete'],
                999,
                5
            );
            add_action('added_post_meta', [$this, 'action_post_meta_added'], 10, 4);
            add_action('updated_post_meta', [$this, 'action_post_meta_updated'], 10, 4);
            add_action('deleted_post_meta', [$this, 'action_post_meta_deleted'], 10, 4);

            // Add action to intercep taxonomy term update
            add_action('set_object_terms', [$this, 'action_post_taxonomy_update'], 999, 4);


            add_filter(
                'pp_notification_send_email_message_headers',
                [$this, 'filter_send_email_message_headers'],
                10,
                3
            );

            add_action('pp_init', [$this, 'action_after_init']);

            add_filter('psppno_default_channel', [$this, 'filter_default_channel'], 10, 2);
            // Preventing sending async notification if event args is invalid
            add_filter('publishpress_notifications_stop_sync_notifications', [$this, 'should_stop_notification'], 10,2);
            // Prevent notification schedule if even args is not array
            add_filter('publishpress_notifications_schedule_notification', [$this, 'should_schedule_notification'], 10,2);
        }

        /**
         * Return all post types that can be used by notification workflows.
         *
         * Attachments are deliberately included so media upload and update
         * events can use the existing post-type and taxonomy filter pipeline.
         *
         * @param object|null $module Module instance.
         *
         * @return array<string, string>
         */
        public function get_all_post_types($module = null)
        {
            $postTypes = parent::get_all_post_types($module);
            $postTypes['attachment'] = __('Media', 'publishpress');

            return $postTypes;
        }

        /**
         * Preventing sending async notification if event args is invalid
         * @param bool $stop
         * @param array $workflow
         * 
         * @return bool
         */
        public function should_stop_notification($stop, $workflow) {
            if (!is_object($workflow) || empty($workflow->event_args) || !is_array($workflow->event_args)) {
                $stop = true;
                return $stop;
            }
            
            return $stop;
        }
        
        /**
         * Prevent notification schedule if even args is not array
         * @param bool $schedule
         * @param array $workflow
         * 
         * @return bool
         */
        public function should_schedule_notification($schedule, $workflow) {
            if (!is_object($workflow) || empty($workflow->event_args) || !is_array($workflow->event_args)) {
                $schedule = false;
                return $schedule;
            }
            
            return $schedule;
        }

        /**
         * Methods called after all modules where loaded and initialized,
         * to make sure all hooks are set before we start some specific features.
         */
        public function action_after_init()
        {
            // Instantiate the controller of workflow's
            $workflows_controller = $this->get_service('workflows_controller');
            $workflows_controller->load_workflow_steps();

            do_action('publishpress_workflow_steps_loaded');
        }

        /**
         * Register settings for notifications so we can partially use the Settings API
         * (We use the Settings API for form generation, but not saving )
         *
         * @since 1.18.1-beta.1
         */
        public function register_settings()
        {
            add_settings_section(
                $this->module->options_group_name . '_general',
                false,
                '__return_false',
                $this->module->options_group_name
            );

            add_settings_field(
                'duplicate_notification_threshold',
                __('Duplicated notification threshold:', 'publishpress'),
                [$this, 'settings_duplicated_notification_threshold_option'],
                $this->module->options_group_name,
                $this->module->options_group_name . '_general'
            );

            add_settings_field(
                'workflow_revisions_enabled',
                __('Workflow history:', 'publishpress'),
                [$this, 'settings_workflow_revisions_option'],
                $this->module->options_group_name,
                $this->module->options_group_name . '_general',
                ['class' => 'publishpress-notifications-workflow-revisions-setting']
            );

            add_settings_field(
                'default_channels',
                __('Default notification channels:', 'publishpress'),
                [$this, 'settings_default_channels_option'],
                $this->module->options_group_name,
                $this->module->options_group_name . '_general'
            );
        }

        /**
         * Settings page for notifications
         *
         * @since 1.18.1-beta.1
         */
        public function print_configure_view()
        {
            settings_fields($this->module->options_group_name);
            do_settings_sections($this->module->options_group_name);
        }

        public function get_default_workflow_storage() {
            global $wpdb;

            $query_args = [
                'post_type' => 'psppnotif_workflow',
                'meta_query' => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- workflows are a small, plugin-owned post type and their settings are stored as post meta
                    [
                        'key' => '_psppno_is_default_workflow',
                        'value' => '1',
                    ]
                ],
            ];

            $stored_defaults = [];

            $query = new \WP_Query($query_args);

            foreach ($query->posts as $row) {
                if ('trash' != $row->post_status) {
                    $stored_defaults[$row->post_name] = $row->ID;
                }
            }

            return $stored_defaults;
        }

        protected function notification_workflow_exists($workflow_name, $args = []) {
            if (!empty($args['force_refresh']) || !isset($this->stored_defaults)) {
                $this->stored_defaults = $this->get_default_workflow_storage();
            }

            if (empty($this->stored_defaults) || !is_array($this->stored_defaults)) {
                return false;
            }

            $exists = false;

            foreach ($this->stored_defaults as $post_name => $post_id) {
                if ($post_name == $workflow_name) {
                    $exists = true;
                    break;

                } else {
                    if (!empty($args['check_default_workflow_name'])) {
                        $default_workflow_name = get_metadata('post', $post_id, '_psp_default_workflow_name', true);
                    } else {
                        $default_workflow_name = '';
                    }

                    if ($default_workflow_name && is_string($default_workflow_name)) {
                        if ($args['check_default_workflow_name'] == $default_workflow_name) {
                            $exists = true;
                            break;
                        }

                    // Match based on substring only if we don't have default name stored to postmeta
                    } elseif (0 === strpos($post_name, $workflow_name)) {
                        $exists = true;
                        break;
                    }
                }
            }

            return $exists;
        }

        /**
         * Create default notification workflows based on current notification settings
         */
        public function create_default_workflow_post_update()
        {
            if ($this->notification_workflow_exists('existing-post-is-updated')) {
                return;
            }

            $view = $this->get_service('view');

            // Post Save
            $workflow = [
                'post_status' => 'publish',
                'post_title' => __('Existing Post is updated', 'publishpress'),
                'post_type' => 'psppnotif_workflow',
                'meta_input' => [
                    static::META_KEY_IS_DEFAULT_WORKFLOW => '1',
                    Post_Update::META_KEY_SELECTED => '1',
                    Content_Main::META_KEY_SUBJECT => '&quot;[psppno_post title]&quot; was updated',
                    Content_Main::META_KEY_BODY => $view->render('workflow_default_content_post_update'),
                    Receiver_Site_Admin::META_KEY => 1,
                    Post_Type_Filter::META_KEY_POST_TYPE => 'post',
                    Post_Type::META_KEY_SELECTED => 1,
                ],
            ];

            $post_id = wp_insert_post($workflow);

            if (is_int($post_id) && ! empty($post_id)) {
                // Get post statuses
                $statuses = $this->get_post_statuses();
                // Add each status to the "From" and "To" filter
                foreach ($statuses as $status) {
                    add_post_meta($post_id, Filter_Post_Status::META_KEY_POST_STATUS_FROM, $status->slug, false);
                    add_post_meta($post_id, Filter_Post_Status::META_KEY_POST_STATUS_TO, $status->slug, false);
                }
            }
        }

        /**
         * Create default notification workflows based on current notification settings
         */
        public function create_default_workflow_new_draft_created()
        {
            if ($this->notification_workflow_exists('new-post-is-created-in-draft-status')) {
                return;
            }

            $view = $this->get_service('view');

            $statuses = [
                (object)[
                'slug' => 'auto-draft',
                ]
            ];

            // Post Save
            $workflow = [
                'post_status' => 'publish',
                'post_title' => __('New Post is created in Draft status', 'publishpress'),
                'post_type' => 'psppnotif_workflow',
                'meta_input' => [
                    static::META_KEY_IS_DEFAULT_WORKFLOW => '1',
                    Post_StatusTransition::META_KEY_SELECTED => '1',
                    Filter_Post_Status::META_KEY_POST_STATUS_TO => 'draft',
                    Content_Main::META_KEY_SUBJECT => '&quot;[psppno_post title]&quot; created in draft',
                    Content_Main::META_KEY_BODY => $view->render('workflow_default_content_new_draft_created'),
                    Receiver_Site_Admin::META_KEY => 1,
                    Post_Type_Filter::META_KEY_POST_TYPE => 'post',
                    Post_Type::META_KEY_SELECTED => 1,
                ],
            ];

            $post_id = wp_insert_post($workflow);

            if (is_int($post_id) && ! empty($post_id)) {
                // Add each status to the "From" filter, except the "publish" state
                foreach ($statuses as $status) {
                    add_post_meta($post_id, Filter_Post_Status::META_KEY_POST_STATUS_FROM, $status->slug, false);
                }
            }
        }

        /**
         * Create default notification workflows based on current notification settings
         */
        public function create_default_workflow_post_published()
        {
            if ($this->notification_workflow_exists('new-post-is-published')) {
                return;
            }

            $view = $this->get_service('view');

            // Get post statuses
            $statuses = $this->get_post_statuses();
            // Remove the published state
            foreach ($statuses as $index => $status) {
                if ($status->slug === 'publish') {
                    unset($statuses[$index]);
                }
            }
            $statuses[] = (object)[
                'slug' => 'new',
            ];
            $statuses[] = (object)[
                'slug' => 'auto-draft',
            ];

            // Post Published
            $workflow = [
                'post_status' => 'publish',
                'post_title' => __('New Post is Published', 'publishpress'),
                'post_type' => 'psppnotif_workflow',
                'meta_input' => [
                    static::META_KEY_IS_DEFAULT_WORKFLOW => '1',
                    Post_StatusTransition::META_KEY_SELECTED => '1',
                    Filter_Post_Status::META_KEY_POST_STATUS_TO => 'publish',
                    Content_Main::META_KEY_SUBJECT => '&quot;[psppno_post title]&quot; was published',
                    Content_Main::META_KEY_BODY => $view->render('workflow_default_content_post_published'),
                    Receiver_Site_Admin::META_KEY => 1,
                    Post_Type_Filter::META_KEY_POST_TYPE => 'post',
                    Post_Type::META_KEY_SELECTED => 1,
                ],
            ];
            

            $post_id = wp_insert_post($workflow);

            if (is_int($post_id) && ! empty($post_id)) {
                // Add each status to the "From" filter, except the "publish" state
                foreach ($statuses as $status) {
                    add_post_meta($post_id, Filter_Post_Status::META_KEY_POST_STATUS_FROM, $status->slug, false);
                }
            }
        }

        /**
         * Create default notification workflow for the editorial comments
         */
        public function create_default_workflow_editorial_comment()
        {
            if ($this->notification_workflow_exists('notify-on-editorial-comments')) {
                return;
            }
            
            $view = $this->get_service('view');

            // Post Save
            $workflow = [
                'post_status' => 'publish',
                'post_title' => __('Notify on editorial comments', 'publishpress'),
                'post_type' => 'psppnotif_workflow',
                'meta_input' => [
                    static::META_KEY_IS_DEFAULT_WORKFLOW => '1',
                    Event_Editorial_Comment::META_KEY_SELECTED => '1',
                    Content_Main::META_KEY_SUBJECT => 'New editorial comment to &quot;[psppno_post title]&quot;',
                    Content_Main::META_KEY_BODY => $view->render('workflow_default_content_editorial_comment'),
                    Receiver_Site_Admin::META_KEY => 1,
                    Post_Type_Filter::META_KEY_POST_TYPE => 'post',
                    Post_Type::META_KEY_SELECTED => 1,
                ],
            ];

            $post_id = wp_insert_post($workflow);

            if (is_int($post_id) && ! empty($post_id)) {
                // Get post statuses
                $statuses = $this->get_post_statuses();
                // Add each status to the "From" filter, except the "publish" state
                foreach ($statuses as $status) {
                    add_post_meta($post_id, Filter_Post_Status::META_KEY_POST_STATUS_FROM, $status->slug, false);
                    add_post_meta($post_id, Filter_Post_Status::META_KEY_POST_STATUS_TO, $status->slug, false);
                }
            }
        }

        /**
         * If any duplicate default notification workflows were erroneously created, move them to the trash.
         * 
         * This is called on version update from 4.7.1 or earlier due to the potential for duplication which was corrected in version 4.7.2
         */
        private function handle_duplicate_default_workflows() {
            global $wpdb;

            $trash_post_ids = [];

            $default_workflows = ['existing-post-is-updated', 'new-post-is-created-in-draft-status', 'new-post-is-published', 'notify-on-editorial-comments'];

            $name_conditions = [];
            $query_values = ['psppnotif_workflow'];
            foreach ($default_workflows as $default_workflow_name) {
                $name_conditions[] = '(post_name = %s OR post_name LIKE %s)';
                $query_values[] = $default_workflow_name;
                $query_values[] = $wpdb->esc_like($default_workflow_name) . '-%';
            }

            $name_sql = implode(' OR ', $name_conditions);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $posts = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT ID, post_name FROM $wpdb->posts WHERE post_type = %s AND post_status = 'publish' AND ($name_sql) ORDER BY ID ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table and condition fragments are fixed; values use placeholders.
                    $query_values
                )
            );

            $kept_workflows = [];
            foreach ($posts as $row) {
                foreach ($default_workflows as $default_workflow_name) {
                    if ($row->post_name !== $default_workflow_name
                        && 0 !== strpos($row->post_name, $default_workflow_name . '-')) {
                        continue;
                    }

                    $suffix = substr($row->post_name, strlen($default_workflow_name));
                    if ('' !== $suffix && 1 !== preg_match('/^-[0-9]+$/', $suffix)) {
                        continue;
                    }

                    if (isset($kept_workflows[$default_workflow_name])) {
                        $trash_post_ids[] = $row->ID;
                    } else {
                        $kept_workflows[$default_workflow_name] = $row->ID;
                    }
                    break;
                }
            }

            if ($trash_post_ids) {
                $ids = array_map('intval', $trash_post_ids);

                // Bulk status change of this plugin's own workflows; the post cache is cleaned below.
                $wpdb->query($wpdb->prepare("UPDATE {$wpdb->posts} SET post_status = 'trash' WHERE post_type = %s AND ID IN (" . implode(',', array_fill(0, count($ids), '%d')) . ')', array_merge(['psppnotif_workflow'], $ids))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One placeholder is generated for each ID.

                foreach ($trash_post_ids as $post_id) {
                    clean_post_cache($post_id);
                }
            }
        }

        public function filterSupportedModulesPostTypesArgs($args, $module)
        {
            if (isset($module->slug) && $module->slug === 'notifications') {
                $args = [];
            }

            return $args;
        }

        public function settings_duplicated_notification_threshold_option()
        {
            $value = Helper::getDuplicatedNotificationThreshold();

            echo '<input
                    id="' . esc_attr($this->module->slug) . '_duplicated_notification_threshold"
                    type="number"
                    min="1"
                    step="1"
                    name="' . esc_attr($this->module->options_group_name) . '[duplicated_notification_threshold]"
                    value="' . esc_attr($value) . '"/> ' . esc_html__('minutes', 'publishpress');
            ?>
            <div style="max-width: 300px;">
                <p><?php
                    esc_html_e(
                        'This will prevent too many notifications being sent for the same or similar events. Set this to a higher number if you are receiving duplicate emails.',
                        'publishpress'
                    ); ?>
                </p>
            </div>
            <?php
        }

        /**
         *
         */
        public function settings_default_channels_option()
        {
            $channels = $this->get_default_channel_choices();
            $default_channel = apply_filters('psppno_filter_default_notification_channel', 'email');
            $workflows = $this->get_default_channel_workflows();
            $channels_options = isset($this->module->options->channel_options) ? (array)$this->module->options->channel_options : [];
            $selected_channels = isset($this->module->options->default_channels) ? (array)$this->module->options->default_channels : [];

            foreach ($workflows as $workflow) {
                if (! isset($selected_channels[$workflow->ID])) {
                    $selected_channels[$workflow->ID] = $default_channel;
                }
            }

            $context = [
                'labels' => [
                    'title' => esc_html__('Editorial Notifications', 'publishpress'),
                    'description' => esc_html__(
                        'Choose the channels where each workflow will send notifications to:',
                        'publishpress'
                    ),
                    'mute' => esc_html__('Muted', 'publishpress'),
                    'workflows' => esc_html__('Workflows', 'publishpress'),
                    'channels' => esc_html__('Channels', 'publishpress'),
                ],
                'workflows' => $workflows,
                'channels' => $channels,
                'selected_channels' => $selected_channels,
                'channels_options' => $channels_options,
            ];

            $this->get_service('view')->display('settings_notification_channels', $context);
        }

        /**
         * Returns the filtered notification channels offered by the settings form.
         */
        public function get_default_channel_choices(): array
        {
            $channels = (array) apply_filters('psppno_filter_channels_user_profile', []);

            // Site-wide channels, such as webhooks, belong here even though they are not
            // offered as a personal choice on a user's profile.
            foreach ((array) apply_filters('psppno_filter_channels', []) as $channel) {
                if (! empty($channel->site_wide_only)) {
                    $channels[] = $channel;
                }
            }

            return $channels;
        }

        /**
         * Returns the workflows listed by the default channel settings form.
         */
        public function get_default_channel_workflows(): array
        {
            if (!post_type_exists(PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW)) {
                return [];
            }

            return array_filter($this->query_published_workflows(), static function ($workflow) {
                return current_user_can('read_post', $workflow->ID) && current_user_can('edit_post', $workflow->ID);
            });
        }

        /**
         * Render the workflow revision-history setting.
         */
        public function settings_workflow_revisions_option()
        {
            $enabled = isset($this->module->options->workflow_revisions_enabled)
                && 'on' === $this->module->options->workflow_revisions_enabled;
            ?>
            <label for="publishpress-notifications-workflow-revisions-enabled">
                <input
                    type="checkbox"
                    id="publishpress-notifications-workflow-revisions-enabled"
                    name="<?php echo esc_attr($this->module->options_group_name); ?>[workflow_revisions_enabled]"
                    value="on"
                    <?php checked($enabled); ?>
                >
                <?php esc_html_e('Save workflow history', 'publishpress'); ?>
            </label>
            <div style="max-width: 300px;">
                <p><?php esc_html_e('Save up to 50 versions of each workflow. Compare changes and restore an earlier setup.', 'publishpress'); ?></p>
                <p><?php esc_html_e('Turn this off to stop saving new versions. Versions already saved remain available.', 'publishpress'); ?></p>
            </div>
            <?php
        }

        /**
         * Returns true if we found any default workflow
         *
         * @return Bool
         */
        protected function has_default_workflows()
        {
            $query_args = [
                'post_type' => 'psppnotif_workflow',
                'meta_query' => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- workflows are a small, plugin-owned post type and their settings are stored as post meta
                    [
                        'key' => static::META_KEY_IS_DEFAULT_WORKFLOW,
                        'value' => '1',
                    ],
                ],
            ];

            $query = new WP_Query($query_args);

            if (! $query->have_posts()) {
                return false;
            }

            // Ignore PublishPress Revisions Pro / Statuses Pro default Notification Workflows, which previously used meta_key '_psppno_is_default_workflow'
            $revisions_defaults = [
                'new-revision-created',
                'revision-is-submitted',
                'revision-is-scheduled',
                'revision-is-published',
                'revision-is-applied',
                'scheduled-revision-is-published',
                'revision-status-changed',
                'post-status-change',
                'post-declined',
                'revision-deferred-or-rejected',
            ];

            $any_planner_defaults = false;

            foreach ($query->posts as $k => $post) {
                foreach ($revisions_defaults as $default_post_name) {
                    if (0 === strpos($post->post_name, $default_post_name)) {
                        continue 2;
                    }
                }

                $any_planner_defaults = true;
                break;
            }

            return $any_planner_defaults;
        }

        /**
         * Load default editorial fields the first time the module is loaded
         *
         * @since 0.7
         */
        public function install()
        {
            if (false === $this->has_default_workflows()) {
                $this->create_default_workflow_post_update();
                $this->create_default_workflow_new_draft_created();
                $this->create_default_workflow_post_published();
            }
        }

        /**
         * Upgrade our data in case we need to
         *
         * @since 0.7
         */
        public function upgrade($previous_version)
        {
            if (version_compare($previous_version, '4.7.2-beta4', '<') && !defined('PUBLISHPRESS_NO_DUPLICATE_WORKFLOW_HANDLING')) {
                $this->handle_duplicate_default_workflows();
            }

            if (version_compare($previous_version, '1.8.1', '<=')) {
                // Upgrade settings _psppno_touser/_psppno_togroup to _psppno_touserlist/_psppno_togrouplist
                $workflows = $this->get_workflows();

                if (! empty($workflows)) {
                    foreach ($workflows as $workflow) {
                        // Get the user list
                        $meta = get_metadata('post', $workflow->ID, '_psppno_touser', false);
                        if (! empty($meta)) {
                            delete_post_meta($workflow->ID, '_psppno_touserlist');

                            foreach ($meta as $data) {
                                add_post_meta($workflow->ID, '_psppno_touserlist', $data);
                            }

                            delete_post_meta($workflow->ID, '_psppno_touser');
                            add_post_meta($workflow->ID, '_psppno_touser', 1);
                        }

                        // Get the user group list
                        $meta = get_metadata('post', $workflow->ID, '_psppno_togroup', false);
                        if (! empty($meta)) {
                            delete_post_meta($workflow->ID, '_psppno_togrouplist');

                            foreach ($meta as $data) {
                                add_post_meta($workflow->ID, '_psppno_togrouplist', $data);
                            }

                            delete_post_meta($workflow->ID, '_psppno_togroup');
                            add_post_meta($workflow->ID, '_psppno_togroup', 1);
                        }
                    }
                }
            }

            if (version_compare($previous_version, '1.10', '<=')) {
                $this->migrate_legacy_metadata_for_role();
            }

            if (version_compare($previous_version, '4.3.1', '<=')) {
                $this->create_default_workflow_post_update();
                $this->create_default_workflow_new_draft_created();
            }
        }

        protected function migrate_legacy_metadata_for_role()
        {
            global $wpdb;

            $wpdb->update(
                $wpdb->postmeta,
                ['meta_key' => '_psppno_torole'],
                ['meta_key' => '_psppno_togroup'],
                ['%s'],
                ['%s']
            );

            $wpdb->update(
                $wpdb->postmeta,
                ['meta_key' => '_psppno_torolelist'],
                ['meta_key' => '_psppno_togrouplist'],
                ['%s'],
                ['%s']
            );
        }


        /**
         * Filters the enable_notifications on the Slack add-on to block it.
         *
         * @param bool $enable_notifications
         *
         * @return bool
         */
        public function filter_slack_enable_notifications($enable_notifications)
        {
            return false;
        }

        /**
         * Action called on transitioning a post. Used to trigger the
         * controller of workflows to filter and execute them.
         *
         * @param int $postId
         * @param WP_Post $post
         * @param bool $update
         * @param null|WP_Post $postBefore
         * @return void
         */
        public function action_transition_post_status($postId, $post, $update, $postBefore)
        {
            if (! $this->is_supported_post_type($post->post_type) || !apply_filters('publishpress_notifications_do_transition_post_status', true, $post)) {
                return;
            }

            // Ignores auto-save
            if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
                return;
            }

            $oldStatus = 'new';
            if (is_object($postBefore)) {
                $oldStatus = apply_filters('publishpress_notifications_status', $postBefore->post_status, $postBefore);
            }

            $newStatus = apply_filters('publishpress_notifications_status', $post->post_status, $post);

            // Ignores if it is saved with the same status, avoiding multiple notifications on some situations.
            if ($oldStatus === $newStatus) {
                return;
            }

            // Go ahead and do the action to run workflows
            $params = [
                'event' => Post_StatusTransition::EVENT_NAME,
                'event_key' => Post_StatusTransition::META_KEY_SELECTED,
                'user_id' => get_current_user_id(),
                'params' => [
                    'post_id' => (int)$postId,
                    'new_status' => $newStatus,
                    'old_status' => $oldStatus,
                ],
            ];

            do_action('publishpress_notifications_trigger_workflows', $params);
        }

        /**
         * Action called on updating a post. Used to trigger the
         * controller of workflows to filter and execute them.
         *
         * @param int $postId
         * @param WP_Post $post
         * @param bool $update
         * @param null|WP_Post $postBefore
         * @return void
         *
         * @throws Exception
         */
        public function action_update_post($postId, $post, $update, $postBefore)
        {
            if (! $this->is_supported_post_type($post->post_type)) {
                return;
            }

            // Ignores auto-save
            if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
                return;
            }

            // Opening the editor creates an auto-draft without a content update.
            if ('auto-draft' === $post->post_status) {
                return;
            }

            // Ignores trashed posts, we have the status transition event.
            if ('trash' === $post->post_status) {
                return;
            }

            $oldStatus = 'new';
            if (is_object($postBefore)) {
                $oldStatus = apply_filters('publishpress_notifications_status', $postBefore->post_status, $postBefore);
            }

            $newStatus = apply_filters('publishpress_notifications_status', $post->post_status, $post);

            // Go ahead and do the action to run workflows
            $params = [
                'event' => Post_Update::EVENT_NAME,
                'event_key' => Post_Update::META_KEY_SELECTED,
                'user_id' => get_current_user_id(),
                'params' => [
                    'post_id' => (int)$postId,
                    'new_status' => $newStatus,
                    'old_status' => $oldStatus,
                ],
            ];

            do_action('publishpress_notifications_trigger_workflows', $params);
        }

        /**
         * Capture the current field value before WordPress updates it.
         *
         * @param mixed  $check Short-circuit value from earlier filters.
         * @param int    $postId Post ID.
         * @param string $metaKey Metadata key.
         * @param mixed  $metaValue New value.
         * @param mixed  $previousValue Value used to limit matching rows.
         *
         * @return mixed
         */
        public function capture_post_meta_before_update(
            $check,
            $postId,
            $metaKey,
            $metaValue,
            $previousValue
        ) {
            if (null !== $check || ! $this->can_track_custom_field_change($postId, $metaKey)) {
                return $check;
            }

            $this->pending_post_meta_updates[
                $this->get_custom_field_cache_key($postId, $metaKey)
            ] = get_post_meta($postId, $metaKey, true);

            return $check;
        }

        /**
         * Capture the current field value before WordPress deletes it.
         *
         * @param mixed  $check Short-circuit value from earlier filters.
         * @param int    $postId Post ID.
         * @param string $metaKey Metadata key.
         * @param mixed  $metaValue Specific value being deleted.
         * @param bool   $deleteAll Whether matching metadata on all posts is deleted.
         *
         * @return mixed
         */
        public function capture_post_meta_before_delete(
            $check,
            $postId,
            $metaKey,
            $metaValue,
            $deleteAll
        ) {
            if (null !== $check || ! $this->can_track_custom_field_change($postId, $metaKey)) {
                return $check;
            }

            $values = get_post_meta($postId, $metaKey, false);
            $oldValue = 1 === count($values) ? reset($values) : $values;
            $this->pending_post_meta_deletions[
                $this->get_custom_field_cache_key($postId, $metaKey)
            ] = $oldValue;

            return $check;
        }

        /**
         * Trigger workflows when a custom field is added.
         *
         * @param int    $metaId Metadata row ID.
         * @param int    $postId Post ID.
         * @param string $metaKey Metadata key.
         * @param mixed  $metaValue Added value.
         */
        public function action_post_meta_added($metaId, $postId, $metaKey, $metaValue)
        {
            $this->trigger_custom_field_workflow(
                $postId,
                $metaKey,
                'added',
                '',
                $metaValue
            );
        }

        /**
         * Trigger workflows when a custom field is updated.
         *
         * @param int    $metaId Metadata row ID.
         * @param int    $postId Post ID.
         * @param string $metaKey Metadata key.
         * @param mixed  $metaValue New value.
         */
        public function action_post_meta_updated($metaId, $postId, $metaKey, $metaValue)
        {
            $cacheKey = $this->get_custom_field_cache_key($postId, $metaKey);
            $oldValue = array_key_exists($cacheKey, $this->pending_post_meta_updates)
                ? $this->pending_post_meta_updates[$cacheKey]
                : '';
            unset($this->pending_post_meta_updates[$cacheKey]);

            $this->trigger_custom_field_workflow(
                $postId,
                $metaKey,
                'updated',
                $oldValue,
                $metaValue
            );
        }

        /**
         * Trigger workflows when a custom field is deleted.
         *
         * @param array  $metaIds Deleted metadata row IDs.
         * @param int    $postId Post ID.
         * @param string $metaKey Metadata key.
         * @param mixed  $metaValue Value supplied to the delete operation.
         */
        public function action_post_meta_deleted($metaIds, $postId, $metaKey, $metaValue)
        {
            $cacheKey = $this->get_custom_field_cache_key($postId, $metaKey);
            $oldValue = array_key_exists($cacheKey, $this->pending_post_meta_deletions)
                ? $this->pending_post_meta_deletions[$cacheKey]
                : $metaValue;
            unset($this->pending_post_meta_deletions[$cacheKey]);

            $this->trigger_custom_field_workflow(
                $postId,
                $metaKey,
                'deleted',
                $oldValue,
                ''
            );
        }

        /**
         * Dispatch a custom-field event to matching workflows.
         *
         * @param int    $postId Post ID.
         * @param string $metaKey Metadata key.
         * @param string $changeType Added, updated, or deleted.
         * @param mixed  $oldValue Previous value.
         * @param mixed  $newValue New value.
         */
        private function trigger_custom_field_workflow(
            $postId,
            $metaKey,
            $changeType,
            $oldValue,
            $newValue
        ) {
            if (! $this->can_track_custom_field_change($postId, $metaKey)) {
                return;
            }

            $post = get_post($postId);
            $signature = md5(
                absint($postId)
                . '|' . (string) $metaKey
                . '|' . sanitize_key($changeType)
                . '|' . maybe_serialize($oldValue)
                . '|' . maybe_serialize($newValue)
            );
            if (isset($this->triggered_custom_field_events[$signature])) {
                return;
            }

            /**
             * Filter whether a post custom-field change should run workflows.
             *
             * @param bool     $shouldTrigger Whether workflows should run.
             * @param \WP_Post $post Parent post.
             * @param string   $metaKey Metadata key.
             * @param string   $changeType Added, updated, or deleted.
             * @param mixed    $oldValue Previous value.
             * @param mixed    $newValue New value.
             */
            if (! apply_filters(
                'publishpress_notifications_do_post_meta_change',
                true,
                $post,
                $metaKey,
                $changeType,
                $oldValue,
                $newValue
            )) {
                return;
            }

            $this->triggered_custom_field_events[$signature] = true;
            do_action(
                'publishpress_notifications_trigger_workflows',
                [
                    'event' => Post_Meta_Change::EVENT_NAME,
                    'event_key' => Post_Meta_Change::META_KEY_SELECTED,
                    'user_id' => get_current_user_id(),
                    'params' => [
                        'post_id' => (int) $post->ID,
                        'meta_key' => (string) $metaKey, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- event parameter, not a query argument
                        'meta_change_type' => sanitize_key($changeType),
                        'meta_old_value' => $oldValue,
                        'meta_new_value' => $newValue,
                    ],
                ]
            );
        }

        /**
         * Check whether a post metadata change is eligible for workflows.
         *
         * @param int    $postId Post ID.
         * @param string $metaKey Metadata key.
         *
         * @return bool
         */
        private function can_track_custom_field_change($postId, $metaKey)
        {
            $postId = absint($postId);
            $metaKey = is_scalar($metaKey) ? (string) $metaKey : '';

            if ($postId < 1 || '' === $metaKey) {
                return false;
            }

            if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
                return false;
            }

            if (wp_is_post_revision($postId) || wp_is_post_autosave($postId)) {
                return false;
            }

            $post = get_post($postId);

            return $post instanceof WP_Post
                && PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $post->post_type
                && $this->is_supported_post_type($post->post_type);
        }

        /**
         * Build a request-local cache key for an object and metadata key.
         *
         * @param int    $postId Post ID.
         * @param string $metaKey Metadata key.
         *
         * @return string
         */
        private function get_custom_field_cache_key($postId, $metaKey)
        {
            return absint($postId) . ':' . md5((string) $metaKey);
        }

        /**
         * Action called on taxonomy term update. Used to trigger the
         * controller of workflows to filter and execute them.
         *
         * @param int $object_id
         * @param array $terms An array of object term IDs or slugs.
         * @param array $tt_ids An array of term taxonomy IDs.
         * @param string $taxonomy Taxonomy slug.
         * @return void
         *
         * @throws Exception
         */
        public function action_post_taxonomy_update($object_id, $terms, $tt_ids, $taxonomy)
        {
            // Go ahead and do the action to run workflows
            $post = get_post($object_id);

            if (!is_object($post) || !isset($post->post_type) || ! $this->is_supported_post_type($post->post_type)) {
                return;
            }

            $params = [
                'event' => Post_TaxonomyUpdate::EVENT_NAME,
                'event_key' => Post_TaxonomyUpdate::META_KEY_SELECTED,
                'user_id' => get_current_user_id(),
                'params' => [
                    'post_id'   => (int)$post->ID,
                    'terms'     => $terms,
                    'taxonomy'  => $taxonomy,
                ],
            ];

            do_action('publishpress_notifications_trigger_workflows', $params);
        }

        /**
         * Action called on editorial comments. Used to trigger the
         * controller of workflows to filter and execute them.
         *
         * @param WP_Comment $comment
         *
         * @throws Exception
         */
        public function action_editorial_comment($comment)
        {
            // Go ahead and do the action to run workflows
            $post = get_post($comment->comment_post_ID);

            if (! $this->is_supported_post_type($post->post_type)) {
                return;
            }

            $params = [
                'event' => 'editorial_comment',
                'event_key' => '_psppno_evtedcomment',
                'user_id' => get_current_user_id(),
                'params' => [
                    'post_id' => (int)$post->ID,
                    'comment_id' => (int)$comment->comment_ID,
                ],
            ];

            do_action('publishpress_notifications_trigger_workflows', $params);
        }

        /**
         * Trigger workflows after a standard comment is inserted.
         *
         * Approved comments trigger the added event and, when applicable, the
         * reply event. Unapproved comments trigger the moderation event.
         *
         * @param int        $commentId Comment ID.
         * @param WP_Comment $comment Comment object.
         *
         * @return void
         */
        public function action_standard_comment_inserted($commentId, $comment)
        {
            if (
                ! $this->is_standard_comment($comment)
                || absint($commentId) !== (int) $comment->comment_ID
            ) {
                return;
            }

            $commentApproved = $comment->comment_approved;
            if ($this->is_comment_approved($commentApproved)) {
                $this->trigger_standard_comment_workflow(
                    Comment_Added::EVENT_NAME,
                    Comment_Added::META_KEY_SELECTED,
                    $comment,
                    (int) $comment->user_id
                );

                if ((int) $comment->comment_parent > 0) {
                    $this->trigger_standard_comment_workflow(
                        Comment_Reply::EVENT_NAME,
                        Comment_Reply::META_KEY_SELECTED,
                        $comment,
                        (int) $comment->user_id
                    );
                }
            } elseif ($this->is_comment_pending($commentApproved)) {
                $this->trigger_standard_comment_workflow(
                    Comment_Awaiting_Moderation::EVENT_NAME,
                    Comment_Awaiting_Moderation::META_KEY_SELECTED,
                    $comment,
                    (int) $comment->user_id
                );
            }
        }

        /**
         * Trigger workflows when a standard comment becomes approved.
         *
         * @param string     $newStatus New comment status.
         * @param string     $oldStatus Previous comment status.
         * @param WP_Comment $comment Comment object.
         *
         * @return void
         */
        public function action_standard_comment_status_changed($newStatus, $oldStatus, $comment)
        {
            if (
                ! $this->is_standard_comment($comment)
                || ! $this->is_comment_approved($newStatus)
                || $this->is_comment_approved($oldStatus)
            ) {
                return;
            }

            $actorId = get_current_user_id();
            $this->trigger_standard_comment_workflow(
                Comment_Approved::EVENT_NAME,
                Comment_Approved::META_KEY_SELECTED,
                $comment,
                $actorId,
                $oldStatus,
                $newStatus
            );
            $this->trigger_standard_comment_workflow(
                Comment_Added::EVENT_NAME,
                Comment_Added::META_KEY_SELECTED,
                $comment,
                $actorId,
                $oldStatus,
                $newStatus
            );

            if ((int) $comment->comment_parent > 0) {
                $this->trigger_standard_comment_workflow(
                    Comment_Reply::EVENT_NAME,
                    Comment_Reply::META_KEY_SELECTED,
                    $comment,
                    $actorId,
                    $oldStatus,
                    $newStatus
                );
            }
        }

        /**
         * Trigger workflows after WordPress adds a Note through the REST API.
         *
         * Note resolution and reopen records use the same comment type but are
         * status markers rather than new Notes, so they are deliberately
         * excluded.
         *
         * @param WP_Comment      $comment Note comment object.
         * @param WP_REST_Request $request REST request that created the Note.
         * @param bool            $creating Whether the Note was just created.
         *
         * @return void
         */
        public function action_note_inserted_via_rest($comment, $request, $creating)
        {
            if (
                ! $creating
                || ! $comment instanceof WP_Comment
                || 'note' !== (string) $comment->comment_type
            ) {
                return;
            }

            $noteStatus = get_comment_meta(
                $comment->comment_ID,
                '_wp_note_status',
                true
            );
            if (in_array($noteStatus, ['resolved', 'reopen'], true)) {
                return;
            }

            $dispatchKey = Note_Added::EVENT_NAME . ':' . absint(
                $comment->comment_ID
            );
            if (isset($this->triggered_note_events[$dispatchKey])) {
                return;
            }

            $post = get_post($comment->comment_post_ID);
            if (
                ! $post instanceof WP_Post
                || ! $this->is_supported_post_type($post->post_type)
            ) {
                return;
            }

            /**
             * Filters whether a WordPress Note event should run workflows.
             *
             * @param bool            $shouldTrigger Whether workflows should run.
             * @param WP_Comment      $comment Note comment object.
             * @param WP_Post         $post Parent post.
             * @param WP_REST_Request $request REST request that created the Note.
             */
            if (! apply_filters(
                'publishpress_notifications_do_note_event',
                true,
                $comment,
                $post,
                $request
            )) {
                return;
            }

            $this->triggered_note_events[$dispatchKey] = true;
            $actorId = (int) $comment->user_id;
            if ($actorId < 1) {
                $actorId = get_current_user_id();
            }

            do_action(
                'publishpress_notifications_trigger_workflows',
                [
                    'event' => Note_Added::EVENT_NAME,
                    'event_key' => Note_Added::META_KEY_SELECTED,
                    'user_id' => absint($actorId),
                    'params' => [
                        'post_id' => (int) $post->ID,
                        'comment_id' => (int) $comment->comment_ID,
                        'comment_parent_id' => (int) $comment->comment_parent,
                        'comment_status' => wp_get_comment_status($comment),
                        'comment_type' => 'note',
                        'note_id' => (int) $comment->comment_ID,
                        'note_parent_id' => (int) $comment->comment_parent,
                    ],
                ]
            );
        }

        /**
         * Dispatch one comment event to matching notification workflows.
         *
         * @param string          $event Event name.
         * @param string          $eventKey Workflow event metadata key.
         * @param WP_Comment      $comment Triggering comment.
         * @param int             $actorId User responsible for the event.
         * @param string|null     $oldStatus Previous comment status.
         * @param string|null     $newStatus New comment status.
         *
         * @return void
         * @throws Exception
         */
        private function trigger_standard_comment_workflow(
            $event,
            $eventKey,
            $comment,
            $actorId,
            $oldStatus = null,
            $newStatus = null
        ) {
            $dispatchKey = sanitize_key($event) . ':' . absint($comment->comment_ID);
            if (isset($this->triggered_standard_comment_events[$dispatchKey])) {
                return;
            }

            $post = get_post($comment->comment_post_ID);
            if (
                ! $post instanceof WP_Post
                || ! $this->is_supported_post_type($post->post_type)
            ) {
                return;
            }

            /**
             * Filters whether a standard comment event should run workflows.
             *
             * @param bool       $shouldTrigger Whether workflows should run.
             * @param string     $event Event name.
             * @param WP_Comment $comment Comment object.
             * @param WP_Post    $post Parent post.
             */
            if (! apply_filters(
                'publishpress_notifications_do_standard_comment_event',
                true,
                $event,
                $comment,
                $post
            )) {
                return;
            }

            $this->triggered_standard_comment_events[$dispatchKey] = true;
            $params = [
                'event' => sanitize_key($event),
                'event_key' => sanitize_key($eventKey),
                'user_id' => absint($actorId),
                'params' => [
                    'post_id' => (int) $post->ID,
                    'comment_id' => (int) $comment->comment_ID,
                    'comment_parent_id' => (int) $comment->comment_parent,
                    'comment_status' => wp_get_comment_status($comment),
                    'comment_type' => 'comment',
                ],
            ];

            if (null !== $oldStatus) {
                $params['params']['comment_old_status'] = sanitize_key($oldStatus);
            }
            if (null !== $newStatus) {
                $params['params']['comment_new_status'] = sanitize_key($newStatus);
            }

            do_action('publishpress_notifications_trigger_workflows', $params);
        }

        /**
         * Check that a comment is a regular WordPress comment.
         *
         * Editorial comments, notification logs, pingbacks, and trackbacks are
         * deliberately excluded.
         *
         * @param mixed $comment Potential comment object.
         *
         * @return bool
         */
        private function is_standard_comment($comment)
        {
            return $comment instanceof WP_Comment
                && in_array((string) $comment->comment_type, ['', 'comment'], true);
        }

        /**
         * Normalize WordPress's approved comment values.
         *
         * @param int|string $status Comment status.
         *
         * @return bool
         */
        private function is_comment_approved($status)
        {
            return in_array((string) $status, ['1', 'approved'], true);
        }

        /**
         * Normalize WordPress's pending comment values.
         *
         * @param int|string $status Comment status.
         *
         * @return bool
         */
        private function is_comment_pending($status)
        {
            return in_array((string) $status, ['0', 'hold', 'unapproved'], true);
        }

        /**
         * @param $post_type
         *
         * @return bool
         * @throws Exception
         */
        private function is_supported_post_type($post_type)
        {
            $publishpress = $this->get_service('publishpress');

            $supportedPostTypes = $publishpress->improved_notifications->get_all_post_types();

            return array_key_exists($post_type, $supportedPostTypes);
        }

        /**
         * Enqueue the searchable event selector assets.
         */
        private function enqueue_event_selector_assets()
        {
            wp_enqueue_script(
                'publishpress-select2',
                PUBLISHPRESS_URL . 'common/libs/select2/js/select2-full.min.js',
                ['jquery'],
                PUBLISHPRESS_VERSION,
                false
            );
            wp_enqueue_style(
                'publishpress-select2',
                PUBLISHPRESS_URL . 'common/libs/select2/css/select2-full.min.css',
                [],
                PUBLISHPRESS_VERSION
            );
        }

        /**
         * Enqueue scripts and stylesheets for the admin pages.
         *
         * @param string $hook_suffix
         */
        public function add_admin_scripts($hook_suffix)
        {
            if (in_array($hook_suffix, ['profile.php', 'user-edit.php'])) {
                wp_enqueue_script(
                    'psppno-user-profile-notifications',
                    plugin_dir_url(__FILE__) . 'assets/js/user_profile.js',
                    [],
                    PUBLISHPRESS_VERSION,
                    false
                );
            }

            if (in_array($hook_suffix, ['post.php', 'post-new.php'])) {
                if (PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW === get_post_type()) {
                    wp_enqueue_script(
                        'psppno-multiple-select',
                        plugin_dir_url(__FILE__) . 'assets/js/multiple-select.js',
                        ['jquery'],
                        PUBLISHPRESS_VERSION,
                        false
                    );
                    $this->enqueue_event_selector_assets();
                    wp_enqueue_script(
                        'psppno-workflow-form',
                        plugin_dir_url(__FILE__) . 'assets/js/workflow_form.js',
                        ['jquery', 'publishpress-select2', 'psppno-multiple-select'],
                        PUBLISHPRESS_VERSION,
                        false
                    );

                    wp_localize_script(
                        'psppno-workflow-form',
                        'workflowFormData',
                        [
                            'messages' => [
                                'selectAllIn_event' => 'Select at least one event.',
                                'selectEventsPlaceholder' => __(
                                    'Search and select events',
                                    'publishpress'
                                ),
                                'selectAllIn_event_content' => 'Select at least a filter for the content.',
                                'selectContentScope' => __(
                                    'Select a content filter for content-based events.',
                                    'publishpress'
                                ),
                                'selectSystemScope' => __(
                                    'Select the No content option for site, network, or WooCommerce events.',
                                    'publishpress'
                                ),
                                'selectAPreviousStatus' => 'Select at least one previous status.',
                                'selectANewStatus' => 'Select at least one new status.',
                                'selectPostType' => 'Select at least one post type.',
                                'selectCategory' => 'Select at least one category.',
                                'selectTaxonomy' => 'Select at least one taxonomy.',
                                'enterCustomFieldName' => __(
                                    'Enter a custom field name.',
                                    'publishpress'
                                ),
                                'selectCustomFieldChange' => __(
                                    'Select at least one custom field change type.',
                                    'publishpress'
                                ),
                                'enterCustomFieldValue' => __(
                                    'Enter a custom field comparison value.',
                                    'publishpress'
                                ),
                                'selectAReceiver' => 'Select at least one receiver.',
                                'selectAUser' => 'Select at least one user.',
                                'selectARole' => 'Select at least one role.',
                                'selectAnEmailAddress' => __(
                                    'Enter at least one valid recipient email address.',
                                    'publishpress'
                                ),
                                'enterCustomFieldEmailKey' => __(
                                    'Enter the custom field that contains recipient email addresses.',
                                    'publishpress'
                                ),
                                'setASubject' => 'Type a subject for the notification.',
                                'setABody' => 'Type a body text for the notification.',
                                'listSearchPlaceholder' => __('Search', 'publishpress'),
                                'listSearchLabel' => __('Search the list', 'publishpress'),
                                'sectionHasErrors' => __('(has errors)', 'publishpress'),
                            ],
                        ]
                    );
                }
            }

        }

        /**
         * Filters the permalink output in the form, to disable it for the
         * workflow form.
         */
        public function filter_get_sample_permalink_html_workflow($return, $post_id, $new_title, $new_slug, $post)
        {
            if (PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW === $post->post_type) {
                $return = '';
            }

            return $return;
        }

        public function filter_row_actions($actions, $post)
        {
            if (PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW === $post->post_type) {
                unset($actions['view']);
            }

            return $actions;
        }

        public function action_meta_boxes_workflow()
        {
            add_meta_box(
                'publishpress_notif_workflow_div',
                __('Workflow Settings', 'publishpress'),
                [$this, 'publishpress_notif_workflow_metabox'],
                null,
                'advanced',
                'high',
                ['__block_editor_compatible_meta_box' => true]
            );

            add_meta_box(
                'publishpress_notif_workflow_options_div',
                __('Options', 'publishpress'),
                [$this, 'publishpress_notif_workflow_options_metabox'],
                null,
                'side',
                'high',
                ['__block_editor_compatible_meta_box' => true]
            );

            add_meta_box(
                'publishpress_notif_workflow_help_div',
                __('Help', 'publishpress'),
                [$this, 'publishpress_notif_workflow_help_metabox'],
                null,
                'side',
                'low',
                ['__block_editor_compatible_meta_box' => true]
            );
        }

        public function publishpress_notif_workflow_metabox($workflowPost = null)
        {
            // Adds the nonce field
            wp_nonce_field('publishpress_notif_save_metabox', 'publishpress_notif_metabox_events_nonce');

            $view = $this->get_service('view');

            $main_context = [];

            // Renders the event section
            $eventSelector = $view->render('workflow_event_selector', []);
            $eventFields = apply_filters('publishpress_notif_render_metabox_section_event', '');
            $context = [
                'id' => 'event',
                'header' => __('When to notify?', 'publishpress'),
                'html' => $eventSelector . $eventFields,
                'class' => 'pure-u-1-3 pure-u-sm-1 pure-u-md-1 pure-u-lg-1-3',
            ];

            $main_context['section_event'] = $view->render('workflow_metabox_section', $context);

            // Renders the event content filter section
            $context = [
                'id' => 'event_content',
                'header' => __('For which content?', 'publishpress'),
                'html' => apply_filters('publishpress_notif_render_metabox_section_event_content', ''),
                'class' => 'pure-u-1-3 pure-u-sm-1 pure-u-md-1-2 pure-u-lg-1-3',
            ];

            $main_context['section_event_content'] = $view->render('workflow_metabox_section', $context);

            // Renders the receiver section
            $context = [
                'id' => 'receiver',
                'header' => __('Who to notify?', 'publishpress'),
                'html' => apply_filters('publishpress_notif_render_metabox_section_receiver', ''),
                'class' => 'pure-u-1-3 pure-u-sm-1 pure-u-md-1-2 pure-u-lg-1-3',
            ];

            $main_context['section_receiver'] = $view->render('workflow_metabox_section', $context);

            // Renders the content section
            $context = [
                'id' => 'content',
                'header' => __('What to say?', 'publishpress'),
                'html' => apply_filters('publishpress_notif_render_metabox_section_content', ''),
                'class' => 'pure-u-1',
            ];

            $main_context['section_content'] = $view->render('workflow_metabox_section', $context);

            // Renders the channel section
            $context = [
                'id' => 'channel',
                'html' => apply_filters('publishpress_notif_render_metabox_section_channel', ''),
            ];

            $main_context['section_channel'] = $view->render('workflow_metabox_section', $context);

            $view->display('workflow_metabox', $main_context, $this->viewsPath);
        }

        public function publishpress_notif_workflow_options_metabox()
        {
            $post = get_post();

            $view = $this->get_service('view');

            $context = [
                'options' => apply_filters('publishpress_notif_workflow_options', [], $post, $view),
            ];

            $view->display('workflow_metabox_options', $context);
        }

        /**
         * Markup allowed when echoing this module's rendered admin views: the post
         * allow-list plus the form controls, data-* and ARIA attributes the workflow
         * editor, the settings tab and the user profile fields are built from.
         *
         * @return array
         */
        public static function get_view_allowed_html()
        {
            static $allowed = null;

            if (null !== $allowed) {
                return $allowed;
            }

            $global_attributes = [
                'id' => true,
                'class' => true,
                'style' => true,
                'title' => true,
                'hidden' => true,
                'role' => true,
                'tabindex' => true,
                'data-*' => true,
                'aria-controls' => true,
                'aria-current' => true,
                'aria-describedby' => true,
                'aria-disabled' => true,
                'aria-expanded' => true,
                'aria-haspopup' => true,
                'aria-hidden' => true,
                'aria-invalid' => true,
                'aria-label' => true,
                'aria-labelledby' => true,
                'aria-live' => true,
                'aria-modal' => true,
                'aria-pressed' => true,
                'aria-required' => true,
                'aria-selected' => true,
            ];

            $form_controls = [
                'form' => ['action', 'method', 'name', 'enctype', 'novalidate', 'target', 'autocomplete'],
                'input' => [
                    'type', 'name', 'value', 'checked', 'disabled', 'readonly', 'required', 'placeholder',
                    'min', 'max', 'step', 'size', 'maxlength', 'minlength', 'pattern', 'multiple',
                    'autocomplete', 'autofocus', 'list', 'form', 'accept',
                ],
                'select' => ['name', 'multiple', 'disabled', 'required', 'size', 'autocomplete', 'form'],
                'option' => ['value', 'selected', 'disabled', 'label'],
                'optgroup' => ['label', 'disabled'],
                'textarea' => [
                    'name', 'rows', 'cols', 'disabled', 'readonly', 'required', 'placeholder', 'maxlength',
                    'autocomplete', 'wrap', 'form',
                ],
                'button' => ['type', 'name', 'value', 'disabled', 'form'],
                'label' => ['for', 'form'],
                'fieldset' => ['disabled', 'name', 'form'],
                'legend' => [],
                'datalist' => [],
                'output' => ['for', 'name', 'form'],
            ];

            $allowed = wp_kses_allowed_html('post');

            foreach ($form_controls as $tag => $attributes) {
                $allowed[$tag] = array_merge(
                    isset($allowed[$tag]) ? $allowed[$tag] : [],
                    array_fill_keys($attributes, true)
                );
            }

            foreach ($allowed as $tag => $attributes) {
                $allowed[$tag] = array_merge($global_attributes, is_array($attributes) ? $attributes : []);
            }

            return $allowed;
        }

        /**
         * Add the metabox for the help text
         */
        public function publishpress_notif_workflow_help_metabox()
        {
            $context = [
                'labels' => [
                    'validation_help' => __(
                        'Select at least one option for each section.',
                        'publishpress'
                    ),
                    'pre_text' => esc_html__(
                        'Add dynamic information to the Subject or Body using the searchable shortcode browser.',
                        'publishpress'
                    ),
                    'browse_shortcodes' => esc_html__(
                        'Browse shortcodes',
                        'publishpress'
                    ),
                    'browser_help' => esc_html__(
                        'Search by name or field, then insert a shortcode without leaving the notification editor.',
                        'publishpress'
                    ),
                    'body' => esc_html__('Body', 'publishpress'),
                    'read_more' => esc_html__(
                        'Read the notification workflows documentation',
                        'publishpress'
                    ),
                ],
            ];

            $this->get_service('view')->display('workflow_help', $context);
        }

        /**
         * If it detects a notification workflow is being saved, triggers an
         * action for the workflow steps to be able to save their specific
         * metadata from the metaboxes.
         *
         * @param int $id Unique ID for the post being saved
         * @param WP_Post $post Post object
         *
         * @return int|null
         */
        public function save_meta_boxes($id, $post)
        {
            $id = absint($id);

            if (
                ! $id
                || ! $post instanceof \WP_Post
                || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $post->post_type
                || (int) $post->ID !== $id
                || wp_is_post_autosave($id)
                || wp_is_post_revision($id)
                || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
            ) {
                return $id;
            }

            // Authentication checks. Make sure the data came from the metabox.
            if (
                ! isset($_POST['publishpress_notif_metabox_events_nonce'])
                || ! wp_verify_nonce(
                    sanitize_text_field(wp_unslash($_POST['publishpress_notif_metabox_events_nonce'])),
                    'publishpress_notif_save_metabox'
                )
            ) {
                return $id;
            }

            if (! current_user_can('edit_post', $id)) {
                return $id;
            }

            // Do the action so each workflow step class can save its metabox data.
            do_action('publishpress_notif_save_workflow_metadata', $id, $post);

            return $id;
        }

        private function isWPVIPEnvironment()
        {
            return function_exists('vip_powered_wpcom');
        }

        /**
         * Returns a list of published workflows.
         *
         * @return array
         */
        protected function get_published_workflows()
        {
            if (empty($this->published_workflows)) {
                $this->published_workflows = $this->query_published_workflows();
            }

            return $this->published_workflows;
        }

        private function query_published_workflows(): array
        {
            $query = new WP_Query([
                'posts_per_page' => $this->isWPVIPEnvironment() ? 100 : -1,
                'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
                'post_status' => 'publish',
                'no_found_rows' => true,
                'cache_results' => true,
                'meta_query' => [],
            ]);

            return $query->posts;
        }

        /**
         * Returns a list of workflows.
         *
         * @param array $meta_query
         *
         * @return array
         */
        public function get_workflows($meta_query = [])
        {
            $hash = md5(maybe_serialize($meta_query));

            // todo: Use WP Cache instead?
            if (! isset($this->workflows[$hash])) {
                $postsPerPage = $this->isWPVIPEnvironment() ? 100 : -1;

                // Build the query
                $query_args = [
                    'posts_per_page' => $postsPerPage,
                    'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
                    'no_found_rows' => true,
                    'cache_results' => true,
                    'meta_query' => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- workflows are a small, plugin-owned post type and their settings are stored as post meta
                ];

                $query = new WP_Query($query_args);

                $this->workflows[$hash] = $query->posts;

            }

            return $this->workflows[$hash];
        }

        /**
         * Add extra fields to the user profile for selecting where to receive notifications per workflow.
         *
         * @param WP_User $user
         */
        public function user_profile_fields($user)
        {
            // Check if the user has permission to see this field. If not, do nothing.
            if (! current_user_can('pp_set_notification_channel')) {
                return;
            }

            $view = $this->get_service('view');

            // Adds the nonce field
            wp_nonce_field('psppno_user_profile', 'psppno_user_profile_nonce');

            /**
             * Filters the list of notification channels to display in the
             * user profile.
             *
             * [
             *    'name': string
             *    'label': string
             *    'options': [
             *        'name'
             *        'html'
             *    ]
             * ]
             *
             * @param array
             */
            $channels = $this->get_user_profile_channels();

            $workflow_channels = $this->get_user_workflow_channels($user);
            $channels_options = $this->get_user_workflow_channel_options($user);

            $context = [
                'labels' => [
                    'title' => esc_html__('Editorial Notifications', 'publishpress'),
                    'description' => esc_html__(
                        'Choose the channels where each workflow will send notifications to:',
                        'publishpress'
                    ),
                    'mute' => esc_html__('Muted', 'publishpress'),
                    'workflows' => esc_html__('Workflows', 'publishpress'),
                    'channels' => esc_html__('Channels', 'publishpress'),
                ],
                'workflows' => $this->get_published_workflows(),
                'channels' => $channels,
                'workflow_channels' => $workflow_channels,
                'channels_options' => $channels_options,
            ];

            $this->get_service('view')->display('user_profile_notification_channels', $context);
        }

        /**
         * Return the channels registered for selection on user profiles.
         *
         * @return array
         */
        private function get_user_profile_channels()
        {
            $default_channels = [
                [
                    'name' => 'mute',
                    'label' => esc_html__('Muted', 'publishpress'),
                    'options' => [],
                    'icon' => PUBLISHPRESS_URL . 'modules/improved-notifications/assets/img/icon-mute.png',
                ],
            ];

            return (array) apply_filters('psppno_filter_channels_user_profile', $default_channels);
        }

        /**
         * Return the registered channel slugs that may be saved as profile preferences.
         *
         * @return array
         */
        private function get_user_profile_channel_names()
        {
            $names = [];

            foreach ($this->get_user_profile_channels() as $channel) {
                if (is_array($channel)) {
                    $name = isset($channel['name']) ? $channel['name'] : '';
                } elseif (is_object($channel)) {
                    $name = isset($channel->name) ? $channel->name : '';
                } else {
                    continue;
                }

                if (is_string($name) && '' !== $name && sanitize_key($name) === $name) {
                    $names[] = $name;
                }
            }

            return array_values(array_unique($names));
        }

        /**
         * Returns the list of channels for the workflows we find in the user's
         * meta data
         *
         * @param WP_User $user
         *
         * @return array
         */
        private function get_user_workflow_channels($user)
        {
            $workflows = $this->get_published_workflows();
            $channels = [];
            $userMeta = get_user_meta($user->ID);

            foreach ($workflows as $workflow) {
                $metaKey = 'psppno_workflow_channel_' . $workflow->ID;
                $channel = isset($userMeta[$metaKey][0]) ? $userMeta[$metaKey][0] : '';

                // If no channel is set yet, use the default one
                if (empty($channel)) {
                    /**
                     * Filters the default notification channel.
                     *
                     * @param string $default_channel
                     *
                     * @return string
                     */
                    $channel = $this->get_workflow_default_channel($workflow->ID);
                }

                $channels[$workflow->ID] = $channel;
            }

            return $channels;
        }

        private function get_workflow_default_channel($workflowId)
        {
            $channels = $this->module->options->default_channels;

            if (isset($channels[$workflowId])) {
                return $channels[$workflowId];
            }

            return apply_filters('psppno_filter_default_notification_channel', 'email');
        }

        /**
         * Validates changed channel rows and keeps previously saved rows omitted from input.
         *
         * @return array|WP_Error
         */
        public function validate_default_channels(array $new_options)
        {
            $stored_channels = $this->module->options->default_channels ?? null;
            if (!array_key_exists('default_channels', $new_options) || $new_options['default_channels'] === $stored_channels) {
                return $new_options;
            }
            if (!is_array($new_options['default_channels'])) {
                return new WP_Error('invalid_default_channels', __('Choose an available notification channel for each workflow.', 'publishpress'));
            }

            $stored_channels = is_array($stored_channels) || is_object($stored_channels) ? (array) $stored_channels : [];
            $allowed_channels = array_column($this->get_default_channel_choices(), 'name');
            $workflow_ids = array_fill_keys(wp_list_pluck($this->get_default_channel_workflows(), 'ID'), true);
            foreach ($new_options['default_channels'] as $workflow_id => $channel) {
                if (isset($stored_channels[$workflow_id]) && $channel === $stored_channels[$workflow_id]) {
                    continue;
                }
                if (!isset($workflow_ids[$workflow_id]) || !in_array($channel, $allowed_channels, true)) {
                    return new WP_Error('invalid_default_channels', __('Choose an available notification channel for each workflow.', 'publishpress'));
                }
                $stored_channels[$workflow_id] = $channel;
            }
            $new_options['default_channels'] = $stored_channels;

            return $new_options;
        }

        /**
         * Sanitize the notification settings submitted by the user.
         */
        public function settings_validate($new_options)
        {
            if (isset($new_options['channel_options']) && ! empty($new_options['channel_options'])) {
                foreach ($new_options['channel_options'] as &$item) {
                    $item = sanitize_text_field($item);
                }
            }

            if (isset($new_options['duplicated_notification_threshold'])) {
                $new_options['duplicated_notification_threshold'] = (int)$new_options['duplicated_notification_threshold'];
            } else {
                $new_options['duplicated_notification_threshold'] = Notification::DEFAULT_DUPLICATED_NOTIFICATION_THRESHOLD_IN_MINUTES;
            }

            $new_options['workflow_revisions_enabled'] = isset($new_options['workflow_revisions_enabled'])
                && is_scalar($new_options['workflow_revisions_enabled'])
                && 'on' === sanitize_key((string) $new_options['workflow_revisions_enabled'])
                    ? 'on'
                    : 'off';

            return $new_options;
        }

        /**
         * Returns the list of options for the channels in the workflows we find
         * in the user's meta data.
         *
         * @param WP_User $user
         *
         * @return array
         */
        private function get_user_workflow_channel_options($user)
        {
            $workflows = $this->get_published_workflows();
            $options = [];

            foreach ($workflows as $workflow) {
                /**
                 * Filters the options for the channel in the workflow
                 *
                 * @param array $options
                 * @param int $user_id
                 * @param int $workflow_id
                 *
                 * @return array
                 */
                $channels_options = apply_filters(
                    'psppno_filter_workflow_channel_options',
                    [],
                    $user->ID,
                    $workflow->ID
                );
                $options[$workflow->ID] = $channels_options;
            }

            return $options;
        }

        /**
         * Save typed, already authorized per-workflow channel preferences for a user.
         */
        public function saveNotificationPreferences($userId, array $preferences)
        {
            if (!current_user_can('edit_user', $userId) || !current_user_can('pp_set_notification_channel')) {
                return new WP_Error('planner_preferences_denied', __('You cannot change these notification preferences.', 'publishpress'));
            }
            foreach ($preferences as $row) {
                $key = 'psppno_workflow_channel_' . (int) $row['workflow_id'];
                update_user_meta($userId, $key, sanitize_key($row['channel']));
                if (get_user_meta($userId, $key, true) !== $row['channel']) {
                    return new WP_Error('planner_preferences_unconfirmed', __('Some channel changes could not be confirmed. Read preferences before retrying.', 'publishpress'));
                }
            }
            return apply_filters('publishpress_planner_save_notification_preferences', true, $userId, $preferences);
        }

        /**
         * Saves the data coming from the user profile
         *
         * @param int $user_id
         */
        public function save_user_profile_fields($user_id)
        {
            $user_id = absint($user_id);

            if (
                ! $user_id
                || ! current_user_can('edit_user', $user_id)
                || ! current_user_can('pp_set_notification_channel')
            ) {
                return false;
            }

            // Check the nonce field
            if (! (
                isset($_POST['psppno_user_profile_nonce'])
                && wp_verify_nonce(
                    sanitize_text_field(wp_unslash($_POST['psppno_user_profile_nonce'])),
                    'psppno_user_profile'
                )
            )) {
                return;
            }

            // Workflow channels are limited to published workflows and channels
            // currently registered on the user profile screen.
            if (
                isset($_POST['psppno_workflow_channel'])
                && is_array($_POST['psppno_workflow_channel'])
            ) {
                $submittedChannels = map_deep(
                    wp_unslash($_POST['psppno_workflow_channel']),
                    'sanitize_text_field'
                );
                $validWorkflows = [];

                foreach ($this->get_published_workflows() as $workflow) {
                    if ($workflow instanceof \WP_Post) {
                        $validWorkflows[$workflow->ID] = true;
                    }
                }

                $validChannels = $this->get_user_profile_channel_names();

                $preferences = [];

                foreach ($submittedChannels as $workflowId => $channel) {
                    $rawWorkflowId = (string) $workflowId;
                    $workflowId = absint($rawWorkflowId);
                    if (
                        ! $workflowId
                        || (string) $workflowId !== $rawWorkflowId
                        || ! isset($validWorkflows[$workflowId])
                        || ! is_string($channel)
                    ) {
                        continue;
                    }

                    $channel = sanitize_key($channel);
                    if (! in_array($channel, $validChannels, true)) {
                        continue;
                    }

                    $preferences[] = ['workflow_id' => $workflowId, 'channel' => $channel];
                }

                $this->saveNotificationPreferences($user_id, $preferences);
            }

            do_action('psppno_save_user_profile', $user_id);
        }

        /**
         * Add any necessary CSS to the WordPress admin
         *
         * @uses wp_enqueue_style()
         */
        public function add_admin_styles()
        {
            wp_enqueue_style('psppno-admin-css', $this->module_url . 'assets/css/admin.css', [], PUBLISHPRESS_VERSION);
            wp_enqueue_style('psppno-multiple-select', $this->module_url . 'assets/css/multiple-select.css', [], PUBLISHPRESS_VERSION);
            wp_enqueue_style('psppno-grid', $this->module_url . 'assets/css/grids-min.css', [], PUBLISHPRESS_VERSION);
            wp_enqueue_style(
                'psppno-grid-responsive',
                $this->module_url . 'assets/css/grids-responsive-min.css',
                [],
                PUBLISHPRESS_VERSION
            );
            wp_enqueue_style('psppno-user-profile', $this->module_url . 'assets/css/user_profile.css', [], PUBLISHPRESS_VERSION);
        }

        /**
         * Display the PublishPress footer on the custom post pages
         */
        public function update_footer_admin($footer)
        {
            global $current_screen;

            if (PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $current_screen->post_type) {
                return $footer;
            }

            // Plugin pages (Settings, Log) print their own footer; only the workflow
            // list and edit screens need it added here.
            if (! in_array($current_screen->base, ['edit', 'post'], true)) {
                return $footer;
            }

            $publishpress = $this->get_service('publishpress');

            $html = '<div class="pressshack-admin-wrapper">';
            $html .= $publishpress->settings->print_default_footer(
                $publishpress->modules->improved_notifications,
                false
            );
            // We do not close the div by purpose. The footer contains it.

            // Add the wordpress footer
            $html .= $footer;

            return $html;
        }

        /**
         * Filters the email message headers, to enable HTML emails
         *
         * @param array $message_headers
         * @param string $action
         * @param WP_Post $post
         *
         * @return array
         */
        public function filter_send_email_message_headers($message_headers, $action, $post)
        {
            if (is_string($message_headers) && ! empty($message_headers)) {
                $message_headers = [$message_headers];
            }

            if (! is_array($message_headers)) {
                $message_headers = [];
            }

            $hasContentType = false;
            $hasFrom = false;
            foreach ($message_headers as $header) {
                if (! is_string($header)) {
                    continue;
                }

                $normalizedHeader = strtolower(ltrim($header));
                if (0 === strpos($normalizedHeader, 'content-type:')) {
                    $hasContentType = true;
                } elseif (0 === strpos($normalizedHeader, 'from:')) {
                    $hasFrom = true;
                }
            }

            if (! $hasContentType) {
                $message_headers[] = 'Content-Type: text/html; charset=UTF-8';
            }

            if (! $hasFrom) {
                // Set the site-wide sender when the workflow does not override it.
                $publishpress = $this->get_service('publishpress');
                $email_from = $publishpress->notifications->get_email_from();
                $message_headers[] = sprintf(
                    'From: %s <%s>',
                    $email_from['name'],
                    $email_from['email']
                );
            }

            return $message_headers;
        }

        /**
         * @param $channel
         * @param $workflowId
         *
         * @return mixed
         */
        public function filter_default_channel($channel, $workflowId = 0)
        {
            if (! empty($workflowId)) {
                $channel = $this->get_workflow_default_channel($workflowId);
            }

            return $channel;
        }
    }
}
