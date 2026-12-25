<?php
/**
 * @package     PublishPress\Notifications
 * @author      PublishPress <help@publishpress.com>
 * @copyright   Copyright (c) 2022 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       1.0.0
 */

namespace PublishPress\Notifications\Workflow;

defined('ABSPATH') || exit;

use WP_Query;

class WorkflowsController
{
    /**
     * Store the signatures of sent notifications, usually to avoid duplicated notifications
     * to the same channel.
     *
     * @var array
     */
    protected $sent_notification_signatures = [];

    private $configurationSteps = [];
    private $stepsLoaded = false;

    /**
     * The constructor
     */
    public function __construct()
    {
        add_action('publishpress_notifications_trigger_workflows', [$this, 'trigger_workflows']);
    }

    /**
     * Look for enabled workflows, filtering and running according to each settings.
     *
     * $params = [
     *     'event',
     *      'params' = [
     *          'post_id',
     *          'new_status',
     *          'old_status',
     *          'comment_id',
     *      ]
     * ]
     *
     * @param string $event
     * @param array $params
     */
    public function trigger_workflows($params)
    {
        try {
            $query = $this->get_workflows_filter_query($params);

            if (!empty($query->posts)) {
                foreach (apply_filters('publishpress_post_notification_trigger_workflows', $query->posts) as $workflowPost) {
                    // Run the workflow only if retrieved post has postmeta matching the current event. Note that each event has a different postmeta key.
                    $shouldRun = ! empty($params['event_key'])
                        && get_metadata('post', $workflowPost->ID, $params['event_key'], true);
                    $shouldRun = apply_filters(
                        'publishpress_notifications_should_run_workflow',
                        $shouldRun,
                        $workflowPost,
                        $params
                    );

                    if ($shouldRun) {
                        $workflow = new Workflow($workflowPost);
                        $workflow->run($params);
                    }
                }
            }
        } catch (\Exception $e) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Log a notification delivery failure for diagnostics.
            error_log(
                sprintf(
                    '[PublishPress Planner] Exception: %s, %s',
                    $e->getMessage(),
                    __METHOD__
                )
            );
        }
    }

    /**
     * Returns a list of published workflows which passed all filters.
     *
     * $args = [
     *     'post',
     *     'new_status',
     *     'old_status',
     * ]
     *
     * @param array $params
     *
     * @return WP_Query
     */
    public function get_workflows_filter_query($params)
    {
        global $wpdb;

        // Build the query
        $query_args = [
            'posts_per_page' => 100,
            'post_type'     => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
            'post_status'   => 'publish',
            'no_found_rows' => true,
            'cache_results' => true,
            'update_post_term_cache' => false,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Workflow settings live in post meta; the steps add their conditions here, on the small set of workflow posts.
            'meta_query'    => [],
            'needs_event_filter' => true,
        ];

        /**
         * Filters the arguments sent to the query to get workflows and
         * each step's filters.
         *
         * @param array $query_args
         * @param array $params
         */
        $query_args = apply_filters('publishpress_notifications_running_workflow_meta_query', $query_args, $params);

        if (empty($query_args['meta_query']) || isset($query_args['needs_event_filter'])) {
            return (object) ['posts' => []];
        }

        $wpdb->query('SET SESSION SQL_BIG_SELECTS=1'); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

        return (object) ['posts' => $this->query_all_workflow_posts($query_args)];
    }

    /**
     * Loads instantiating the classes for the workflow steps.
     */
    public function load_workflow_steps()
    {
        if ($this->stepsLoaded) { return; }
        $this->stepsLoaded = true;
        // Options
        $classes_options = [
            '\\PublishPress\\Notifications\\Workflow\\Option\\SkipUser',
        ];
        /**
         * Filters the list of classes to define workflow "options"
         *
         * @param array $classes The list of classes to be loaded
         */
        $classes_options = apply_filters('publishpress_notif_workflow_options_classes', $classes_options);

        // When
        $classes_event = [
            '\\PublishPress\\Notifications\\Workflow\\Step\\Event\\Comment_Added',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Event\\Comment_Awaiting_Moderation',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Event\\Comment_Approved',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Event\\Comment_Reply',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Event\\Note_Added',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Event\\Editorial_Comment',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Event\\Post_Meta_Change',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Event\\User_Meta_Change',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Event\\Post_Update',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Event\\Post_TaxonomyUpdate',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Event\\Post_StatusTransition',
        ];

        if (!$this->is_editorial_comments_feature_enabled()) {
            $classes_event = array_diff(
                $classes_event,
                ['\\PublishPress\\Notifications\\Workflow\\Step\\Event\\Editorial_Comment']
            );
        }

        /**
         * Filters the list of classes to define workflow "when" steps.
         *
         * @param array $classes The list of classes to be loaded
         */
        $classes_event = apply_filters('publishpress_notif_workflow_steps_event', $classes_event);

        // Which Content
        $classes_event_content = [
            '\\PublishPress\\Notifications\\Workflow\\Step\\Event_Content\\Post_Type',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Event_Content\\Category',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Event_Content\\Taxonomy',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Event_Content\\Custom_Field',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Event_Content\\System',
        ];
        /**
         * Filters the list of classes to define workflow "when - which content" steps.
         *
         * @param array $classes The list of classes to be loaded
         */
        $classes_event_content = apply_filters(
            'publishpress_notif_workflow_steps_event_content',
            $classes_event_content
        );

        // Who
        $classes_receiver = [
            '\\PublishPress\\Notifications\\Workflow\\Step\\Receiver\\Site_Admin',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Receiver\\Author',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Receiver\\Comment_Author',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Receiver\\Parent_Comment_Author',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Receiver\\RevisionAuthor',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Receiver\\User',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Receiver\\Role',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Receiver\\Group',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Receiver\\Follower',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Receiver\\Email_Address',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Receiver\\Custom_Field_Email',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Receiver\\Exclusions',
        ];

        if (!defined('PRESSPERMIT_VERSION')) {
            $classes_receiver = array_diff($classes_receiver, ['\\PublishPress\\Notifications\\Workflow\\Step\\Receiver\\Group']);
        }

        if (!defined('PUBLISHPRESS_REVISIONS_PRO_VERSION') || version_compare(PUBLISHPRESS_REVISIONS_PRO_VERSION, '3.6.3-rc3', '<')) {
            $classes_receiver = array_diff($classes_receiver, ['\\PublishPress\\Notifications\\Workflow\\Step\\Receiver\\RevisionAuthor']);
        }

        /**
         * Filters the list of classes to define workflow "who" steps.
         *
         * @param array $classes The list of classes to be loaded
         */
        $classes_receiver = apply_filters('publishpress_notif_workflow_steps_receiver', $classes_receiver);

        // Where
        $classes_channel = [
            '\\PublishPress\\Notifications\\Workflow\\Step\\Channel\\Email',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Channel\\Microsoft_Teams',
            '\\PublishPress\\Notifications\\Workflow\\Step\\Channel\\Webhook',
        ];
        /**
         * Filters the list of classes to define workflow "where" steps.
         *
         * @param array $classes The list of classes to be loaded
         */
        $classes_channel = apply_filters('publishpress_notif_workflow_steps_channel', $classes_channel);

        // What
        $classes_content = [
            '\\PublishPress\\Notifications\\Workflow\\Step\\Content\\Main',
        ];
        /**
         * Filters the list of classes to define workflow "what" steps.
         *
         * @param array $classes The list of classes to be loaded
         */
        $classes_content = apply_filters('publishpress_notif_workflow_steps_content', $classes_content);

        // Actions
        $classes_action = [
            '\\PublishPress\\Notifications\\Workflow\\Step\\Action\\Notification',
        ];
        /**
         * Filters the list of classes to define workflow "action" steps.
         *
         * @param array $classes The list of classes to be loaded
         */
        $classes_action = apply_filters('publishpress_notif_workflow_steps_action', $classes_action);


        $classes = array_merge(
            $classes_options,
            $classes_event,
            $classes_event_content,
            $classes_receiver,
            $classes_channel,
            $classes_content,
            $classes_action
        );

        // Instantiate each class
        foreach ($classes as $class) {
            if (class_exists($class)) {
                $this->configurationSteps[] = new $class;
            }
        }

        foreach (Step\Event\Event_Registry::get_definitions() as $event => $definition) {
            if (Step\Event\User_Meta_Change::EVENT_NAME === $event) {
                continue;
            }

            new Step\Event\Registered_Event($event, $definition);
        }
    }

    /**
     * Returns whether the Editorial Comments feature is enabled in PublishPress settings.
     *
     * @return bool
     */
    public function getConfigurationSteps(): array
    {
        return $this->configurationSteps;
    }

    private function is_editorial_comments_feature_enabled()
    {
        global $publishpress;

        if (!is_object($publishpress) || !method_exists($publishpress, 'get_module_by')) {
            return false;
        }

        $module = $publishpress->get_module_by('slug', 'editorial-comments');

        return isset($module->options->enabled) && 'on' === $module->options->enabled;
    }

    /**
     * @param $signature
     */
    public function register_notification_signature($signature)
    {
        $this->sent_notification_signatures[$signature] = true;
    }

    /**
     * @param $signature
     *
     * @return bool
     */
    public function is_notification_signature_registered($signature)
    {
        $found = array_key_exists($signature, $this->sent_notification_signatures);

        return $found;
    }

    public function get_filtered_workflows($args)
    {
        $workflows = [];

        // Build the query
        $query_args = [
            'posts_per_page' => 100,
            'post_type'     => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
            'post_status'   => 'publish',
            'no_found_rows' => true,
            'cache_results' => true,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Workflow settings live in post meta; the steps add their conditions here, on the small set of workflow posts.
            'meta_query'    => [],
        ];

        /**
         * Filters the arguments sent to the query to get workflows and
         * each step's filters.
         *
         * @param array $query_args
         * @param array $args
         */
        $query_args = apply_filters('publishpress_notifications_running_workflow_meta_query', $query_args, $args);

        $query = (object) ['posts' => $this->query_all_workflow_posts($query_args)];

        if (!empty($query->posts)) {
            foreach ($query->posts as $post) {
                $workflows[] = new Workflow($post);
            }
        }

        return $workflows;
    }

    /**
     * Query matching workflows in bounded pages while preserving all results.
     *
     * @param array $queryArgs WP_Query arguments.
     *
     * @return array
     */
    private function query_all_workflow_posts($queryArgs)
    {
        unset($queryArgs['nopaging']);
        $posts = [];
        $page = 1;
        $requestedPageSize = isset($queryArgs['posts_per_page'])
            ? (int) $queryArgs['posts_per_page']
            : 100;
        $pageSize = $requestedPageSize > 0 ? min(500, $requestedPageSize) : 100;
        $hasOffset = isset($queryArgs['offset']);
        $baseOffset = $hasOffset ? (int) $queryArgs['offset'] : 0;

        do {
            $queryArgs['posts_per_page'] = $pageSize;
            if ($hasOffset) {
                $queryArgs['offset'] = $baseOffset + (($page - 1) * $pageSize);
                unset($queryArgs['paged']);
            } else {
                $queryArgs['paged'] = $page;
            }

            $query = new WP_Query($queryArgs);
            $batch = is_array($query->posts) ? $query->posts : [];
            $posts = array_merge($posts, $batch);
            $page++;
        } while (count($batch) === $pageSize);

        return $posts;
    }
}
