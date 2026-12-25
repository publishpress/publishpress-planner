<?php
/**
 * Scheduled digest, reminder, and escalation delivery.
 *
 * @package PublishPress\Notifications
 * @since 1.0.15
 */

namespace PublishPress\Notifications\Scheduling;

defined('ABSPATH') || exit;

use PublishPress\Notifications\Traits\Dependency_Injector;
use PublishPress\Notifications\Workflow\Workflow;
use WP_Post;

class Delivery_Scheduler
{
    use Dependency_Injector;

    const QUEUE_POST_TYPE = 'psppnotif_digest';

    const EVENT_DIGEST = 'notification_digest';

    const EVENT_REMINDER = 'notification_reminder';

    const EVENT_ESCALATION = 'notification_escalation';

    const META_DIGEST_FREQUENCY = '_psppno_digest_frequency';

    const META_DIGEST_SUBJECT = '_psppno_digest_subject';

    const META_DIGEST_UNIQUE_CONTENT = '_psppno_digest_unique_content';

    const META_REMINDER_ENABLED = '_psppno_reminder_enabled';

    const META_REMINDER_DELAY = '_psppno_reminder_delay';

    const META_REMINDER_UNIT = '_psppno_reminder_unit';

    const META_REMINDER_REPEATS = '_psppno_reminder_repeats';

    const META_ESCALATION_ENABLED = '_psppno_escalation_enabled';

    const META_ESCALATION_DELAY = '_psppno_escalation_delay';

    const META_ESCALATION_UNIT = '_psppno_escalation_unit';

    const META_ESCALATION_ROLES = '_psppno_escalation_roles';

    const META_ESCALATION_EMAILS = '_psppno_escalation_emails';

    const META_REQUIRE_TRIGGER_STATUS = '_psppno_followup_require_trigger_status';

    const META_QUEUE_TOKEN = '_psppno_digest_token';

    const META_QUEUE_RECEIVER = '_psppno_digest_receiver';

    const META_QUEUE_CHANNEL = '_psppno_digest_channel';

    const META_QUEUE_CONTENT = '_psppno_digest_content';

    const META_QUEUE_ITEM_KEY = '_psppno_digest_item_key';

    const CRON_HOOK = 'publishpress_notifications_send_notification';

    const AJAX_SEND_NOW_ACTION = 'publishpress_notifications_send_digest_now';

    const AJAX_NONCE_ACTION = 'publishpress_notifications_digest_delivery';

    const MAX_DELAY = 999;

    const MAX_REPEATS = 10;

    const MAX_DIGEST_ITEMS = 500;

    /**
     * Register delivery controls and runtime scheduling.
     */
    public function init()
    {
        add_action('init', [$this, 'register_queue_post_type'], 9);
        add_action(
            'add_meta_boxes_' . PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
            [$this, 'add_delivery_metabox'],
            20
        );
        add_action(
            'publishpress_notif_save_workflow_metadata',
            [$this, 'save_delivery_settings'],
            20,
            2
        );
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action(
            'wp_ajax_' . static::AJAX_SEND_NOW_ACTION,
            [$this, 'ajax_send_queued_digests']
        );
        add_action('before_delete_post', [$this, 'cleanup_workflow_queue']);

        add_action(
            'publishpress_notifications_running_for_post',
            [$this, 'handle_workflow_run'],
            6
        );
        add_filter(
            'publishpress_notifications_schedule_notification',
            [$this, 'filter_schedule_notification'],
            10,
            2
        );
        add_filter(
            'publishpress_notifications_should_send_notification',
            [$this, 'filter_should_send_notification'],
            10,
            2
        );
        add_filter(
            'publishpress_notif_run_workflow_receivers',
            [$this, 'filter_delivery_receivers'],
            900,
            3
        );
        add_filter(
            'publishpress_notif_run_workflow_content',
            [$this, 'filter_delivery_content'],
            1000,
            3
        );
        add_action(
            'publishpress_notifications_async_notification_sent',
            [$this, 'handle_scheduled_delivery_complete'],
            20
        );

        add_filter(
            'publishpress_notifications_workflow_events',
            [$this, 'filter_workflow_events']
        );
        add_filter(
            'publishpress_notifications_event_label',
            [$this, 'filter_event_label'],
            10,
            2
        );
        add_filter(
            'publishpress_notifications_action_params_for_log',
            [$this, 'filter_action_params_for_log'],
            20,
            2
        );
        add_filter(
            'publishpress_notifications_receiver_group_label',
            [$this, 'filter_receiver_group_label']
        );
    }

    /**
     * Register an internal queue post type. Each post is one digest item.
     */
    public function register_queue_post_type()
    {
        if (post_type_exists(static::QUEUE_POST_TYPE)) {
            return;
        }

        register_post_type(
            static::QUEUE_POST_TYPE,
            [
                'label' => __('Notification digest queue', 'publishpress'),
                'public' => false,
                'publicly_queryable' => false,
                'show_ui' => false,
                'show_in_menu' => false,
                'show_in_rest' => false,
                'exclude_from_search' => true,
                'rewrite' => false,
                'query_var' => false,
                'supports' => ['title'],
            ]
        );
    }

    /**
     * Add delivery controls to the Notification editor.
     */
    public function add_delivery_metabox()
    {
        add_meta_box(
            'publishpress_notif_delivery_schedule_div',
            __('Digests, reminders and escalation', 'publishpress'),
            [$this, 'render_delivery_metabox'],
            PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
            'advanced',
            'default'
        );
    }

    /**
     * Render the delivery settings.
     *
     * @param WP_Post $post Workflow post.
     */
    public function render_delivery_metabox($post)
    {
        if (! $post instanceof WP_Post) {
            return;
        }

        $context = static::get_delivery_settings($post->ID);
        $context['field_name'] = 'publishpress_notif[delivery_schedule]';
        $context['roles'] = get_editable_roles();
        $context['workflow_id'] = $post->ID;
        $context['queue_summary'] = $this->get_workflow_queue_summary($post->ID);
        $context['queue_summary_text'] = $this->format_queue_summary(
            $context['queue_summary']
        );

        $view = PUBLISHPRESS_VIEWS_PATH
            . '/workflow_delivery_schedule.html.php';
        if (is_readable($view)) {
            include $view;
        }
    }

    /**
     * Save delivery settings after the main workflow nonce is verified.
     *
     * @param int     $postId Workflow post ID.
     * @param WP_Post $post Workflow post.
     */
    public function save_delivery_settings($postId, $post)
    {
        if (
            ! $post instanceof WP_Post
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $post->post_type
            || ! current_user_can('edit_post', $postId)
        ) {
            return;
        }

        $raw = [];
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in PP_Improved_Notifications::save_meta_boxes() before publishpress_notif_save_workflow_metadata fires.
        if (
            isset($_POST['publishpress_notif'])
            && is_array($_POST['publishpress_notif'])
            && isset($_POST['publishpress_notif']['delivery_schedule'])
            && is_array($_POST['publishpress_notif']['delivery_schedule'])
        ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed only; each schedule setting is sanitised below.
            $raw = wp_unslash($_POST['publishpress_notif']['delivery_schedule']);
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $frequency = isset($raw['digest_frequency'])
            ? sanitize_key($raw['digest_frequency'])
            : 'none';
        if (! in_array($frequency, static::get_digest_frequencies(), true)) {
            $frequency = 'none';
        }

        $subject = isset($raw['digest_subject'])
            ? sanitize_text_field($raw['digest_subject'])
            : '';
        $subject = static::limit_text($subject, 250);
        $uniqueContent = ! empty($raw['digest_unique_content']);

        $reminderEnabled = ! empty($raw['reminder_enabled']);
        $reminderDelay = static::normalize_delay(
            isset($raw['reminder_delay']) ? $raw['reminder_delay'] : 1
        );
        $reminderUnit = static::normalize_unit(
            isset($raw['reminder_unit']) ? $raw['reminder_unit'] : 'days'
        );
        $reminderRepeats = isset($raw['reminder_repeats'])
            ? absint($raw['reminder_repeats'])
            : 1;
        $reminderRepeats = max(
            1,
            min(static::MAX_REPEATS, $reminderRepeats)
        );

        $escalationEnabled = ! empty($raw['escalation_enabled']);
        $escalationDelay = static::normalize_delay(
            isset($raw['escalation_delay']) ? $raw['escalation_delay'] : 2
        );
        $escalationUnit = static::normalize_unit(
            isset($raw['escalation_unit']) ? $raw['escalation_unit'] : 'days'
        );

        $editableRoles = get_editable_roles();
        $roles = isset($raw['escalation_roles'])
            ? array_map('sanitize_key', (array) $raw['escalation_roles'])
            : [];
        $roles = array_values(
            array_unique(
                array_filter(
                    $roles,
                    static function ($role) use ($editableRoles) {
                        return isset($editableRoles[$role]);
                    }
                )
            )
        );
        $emails = static::sanitize_email_list(
            isset($raw['escalation_emails'])
                ? $raw['escalation_emails']
                : ''
        );
        $requireTriggerStatus = ! empty($raw['require_trigger_status']);

        update_post_meta($postId, static::META_DIGEST_FREQUENCY, $frequency);
        update_post_meta($postId, static::META_DIGEST_SUBJECT, $subject);
        update_post_meta(
            $postId,
            static::META_DIGEST_UNIQUE_CONTENT,
            $uniqueContent ? '1' : '0'
        );
        update_post_meta(
            $postId,
            static::META_REMINDER_ENABLED,
            $reminderEnabled ? '1' : '0'
        );
        update_post_meta($postId, static::META_REMINDER_DELAY, $reminderDelay);
        update_post_meta($postId, static::META_REMINDER_UNIT, $reminderUnit);
        update_post_meta($postId, static::META_REMINDER_REPEATS, $reminderRepeats);
        update_post_meta(
            $postId,
            static::META_ESCALATION_ENABLED,
            $escalationEnabled ? '1' : '0'
        );
        update_post_meta($postId, static::META_ESCALATION_DELAY, $escalationDelay);
        update_post_meta($postId, static::META_ESCALATION_UNIT, $escalationUnit);
        update_post_meta($postId, static::META_ESCALATION_ROLES, $roles);
        update_post_meta($postId, static::META_ESCALATION_EMAILS, $emails);
        update_post_meta(
            $postId,
            static::META_REQUIRE_TRIGGER_STATUS,
            $requireTriggerStatus ? '1' : '0'
        );
    }

    /**
     * Load progressive-disclosure assets only on the Notification editor.
     *
     * @param string $hookSuffix Current admin hook.
     */
    public function enqueue_admin_assets($hookSuffix)
    {
        if (! in_array($hookSuffix, ['post.php', 'post-new.php'], true)) {
            return;
        }

        $screen = get_current_screen();
        if (! $screen || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $screen->post_type) {
            return;
        }

        wp_enqueue_style(
            'publishpress-notifications-delivery-schedule',
            PUBLISHPRESS_URL . 'assets/css/admin-delivery-schedule.css',
            [],
            PUBLISHPRESS_VERSION
        );
        wp_enqueue_script(
            'publishpress-notifications-delivery-schedule',
            PUBLISHPRESS_URL . 'assets/js/admin-delivery-schedule.js',
            ['jquery'],
            PUBLISHPRESS_VERSION,
            true
        );
        wp_localize_script(
            'publishpress-notifications-delivery-schedule',
            'publishpressNotificationsDeliverySchedule',
            [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce(static::AJAX_NONCE_ACTION),
                'action' => static::AJAX_SEND_NOW_ACTION,
                'messages' => [
                    'confirm' => __(
                        'Send every queued digest for this notification now? Emails will go to the actual recipients.',
                        'publishpress'
                    ),
                    'working' => __('Sending queued digests…', 'publishpress'),
                    'error' => __(
                        'The queued digests could not be sent.',
                        'publishpress'
                    ),
                ],
            ]
        );
    }

    /**
     * Send this workflow's currently queued digest deliveries.
     */
    public function ajax_send_queued_digests()
    {
        check_ajax_referer(static::AJAX_NONCE_ACTION, 'nonce');

        $workflowId = isset($_POST['workflow_id'])
            ? absint(wp_unslash($_POST['workflow_id']))
            : 0;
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
                [
                    'message' => __(
                        'You do not have permission to send this notification’s digests.',
                        'publishpress'
                    ),
                ],
                403
            );
        }

        $result = $this->send_queued_digests_now($workflowId);
        if (is_wp_error($result)) {
            wp_send_json_error(
                ['message' => $result->get_error_message()],
                400
            );
        }

        $message = sprintf(
            /* translators: %d: number of recipient-specific digest deliveries sent. */
            _n(
                '%d queued digest was sent.',
                '%d queued digests were sent.',
                $result['processed'],
                'publishpress'
            ),
            $result['processed']
        );
        if ($result['failed'] > 0) {
            $message .= ' ' . sprintf(
                /* translators: %d: number of digest deliveries that could not be started. */
                _n(
                    '%d delivery could not be started and remains scheduled.',
                    '%d deliveries could not be started and remain scheduled.',
                    $result['failed'],
                    'publishpress'
                ),
                $result['failed']
            );
        }

        wp_send_json_success(
            [
                'message' => $message,
                'summary' => $this->format_queue_summary($result['remaining']),
                'hasQueuedDeliveries' => $result['remaining']['delivery_count'] > 0,
            ]
        );
    }

    /**
     * Queue a digest or schedule post-delivery follow-ups.
     *
     * @param Workflow $workflow Running workflow.
     */
    public function handle_workflow_run($workflow)
    {
        if (
            ! $workflow instanceof Workflow
            || ! $workflow->workflow_post instanceof WP_Post
            || $this->get_delivery_context($workflow->event_args)
        ) {
            return;
        }

        $settings = static::get_delivery_settings($workflow->workflow_post->ID);
        if ('none' !== $settings['digest_frequency']) {
            $this->queue_digest($workflow, $settings);
            return;
        }

        if (! empty($settings['reminder_enabled'])) {
            $this->schedule_followup(
                $workflow->workflow_post->ID,
                $workflow->event_args,
                static::EVENT_REMINDER,
                1,
                $settings
            );
        }

        if (
            ! empty($settings['escalation_enabled'])
            && (! empty($settings['escalation_roles'])
                || ! empty($settings['escalation_emails']))
        ) {
            $this->schedule_followup(
                $workflow->workflow_post->ID,
                $workflow->event_args,
                static::EVENT_ESCALATION,
                1,
                $settings
            );
        }
    }

    /**
     * Suppress the normal immediate cron item when digest delivery is active.
     *
     * @param bool     $schedule Whether to schedule.
     * @param Workflow $workflow Running workflow.
     *
     * @return bool
     */
    public function filter_schedule_notification($schedule, $workflow)
    {
        if (
            ! $schedule
            || ! $workflow instanceof Workflow
            || ! $workflow->workflow_post instanceof WP_Post
            || $this->get_delivery_context($workflow->event_args)
        ) {
            return $schedule;
        }

        $settings = static::get_delivery_settings($workflow->workflow_post->ID);

        return 'none' === $settings['digest_frequency'];
    }

    /**
     * Cancel stale follow-ups and orphaned digest events.
     *
     * @param bool     $shouldSend Current decision.
     * @param Workflow $workflow Scheduled workflow.
     *
     * @return bool
     */
    public function filter_should_send_notification($shouldSend, $workflow)
    {
        if (! $shouldSend || ! $workflow instanceof Workflow) {
            return $shouldSend;
        }

        $context = $this->get_delivery_context($workflow->event_args);
        if (! $context) {
            return $shouldSend;
        }

        if (
            ! $workflow->workflow_post instanceof WP_Post
            || 'publish' !== $workflow->workflow_post->post_status
        ) {
            return false;
        }

        if ('digest' === $context['type']) {
            $settings = static::get_delivery_settings($workflow->workflow_post->ID);
            if ('none' === $settings['digest_frequency']) {
                return false;
            }

            $count = count($this->get_digest_item_ids($context['queue_token']));
            if ($count < 1) {
                return false;
            }

            $workflow->event_args['params']['digest_item_count'] = $count;
            return true;
        }

        $settings = static::get_delivery_settings($workflow->workflow_post->ID);
        if (
            ('reminder' === $context['type'] && empty($settings['reminder_enabled']))
            || ('escalation' === $context['type'] && empty($settings['escalation_enabled']))
        ) {
            return false;
        }

        if (empty($settings['require_trigger_status'])) {
            return true;
        }

        $postId = isset($context['post_id']) ? absint($context['post_id']) : 0;
        $triggerStatus = isset($context['trigger_status'])
            ? sanitize_key($context['trigger_status'])
            : '';
        if ($postId < 1 || '' === $triggerStatus) {
            return true;
        }

        return $triggerStatus === get_post_status($postId);
    }

    /**
     * Replace receivers for digest and escalation deliveries.
     *
     * Runs after ordinary positive receiver controls and before exclusions.
     *
     * @param array   $receivers Existing receivers.
     * @param WP_Post $workflow Workflow post.
     * @param array   $eventArgs Event arguments.
     *
     * @return array
     */
    public function filter_delivery_receivers($receivers, $workflow, $eventArgs)
    {
        $context = $this->get_delivery_context($eventArgs);
        if (! $context) {
            return $receivers;
        }

        if ('digest' === $context['type']) {
            $itemIds = $this->get_digest_item_ids($context['queue_token'], 1);
            if (empty($itemIds)) {
                return [];
            }

            $receiver = get_post_meta(
                $itemIds[0],
                static::META_QUEUE_RECEIVER,
                true
            );

            return is_array($receiver) ? [$receiver] : [];
        }

        if ('escalation' !== $context['type']) {
            return $receivers;
        }

        $settings = static::get_delivery_settings($workflow->ID);
        $escalationReceivers = [];
        if (! empty($settings['escalation_roles'])) {
            $users = get_users(
                [
                    'role__in' => $settings['escalation_roles'],
                    'fields' => 'ID',
                ]
            );

            foreach ((array) $users as $userId) {
                $escalationReceivers[] = [
                    'receiver' => absint($userId),
                    'group' => 'escalation',
                ];
            }
        }

        foreach ($settings['escalation_emails'] as $email) {
            $escalationReceivers[] = [
                'receiver' => $email,
                'channel' => 'email',
                'group' => 'escalation',
            ];
        }

        return $escalationReceivers;
    }

    /**
     * Build digest summaries and identify follow-up subjects.
     *
     * @param array   $content Current content.
     * @param WP_Post $workflow Workflow post.
     * @param array   $eventArgs Event arguments.
     *
     * @return array
     */
    public function filter_delivery_content($content, $workflow, $eventArgs)
    {
        $context = $this->get_delivery_context($eventArgs);
        if (! $context) {
            return $content;
        }

        if ('digest' === $context['type']) {
            return $this->get_digest_content($workflow, $context['queue_token']);
        }

        if ('reminder' === $context['type']) {
            $index = isset($context['index']) ? absint($context['index']) : 1;
            $total = isset($context['total']) ? absint($context['total']) : 1;
            $content['subject'] = sprintf(
                /* translators: 1: reminder number, 2: total reminders, 3: original subject. */
                __('Reminder %1$d of %2$d: %3$s', 'publishpress'),
                $index,
                $total,
                $content['subject']
            );
        }

        if ('escalation' === $context['type']) {
            $content['subject'] = sprintf(
                /* translators: %s: original notification subject. */
                __('Escalation: %s', 'publishpress'),
                $content['subject']
            );
        }

        return $content;
    }

    /**
     * Clean digest items and schedule the next repeated reminder.
     *
     * @param array $params Scheduled notification parameters.
     */
    public function handle_scheduled_delivery_complete($params)
    {
        if (
            empty($params['event_args'])
            || ! is_array($params['event_args'])
        ) {
            return;
        }

        $context = $this->get_delivery_context($params['event_args']);
        if (! $context) {
            return;
        }

        if ('digest' === $context['type']) {
            $this->delete_digest_items($context['queue_token']);
            return;
        }

        if (
            'reminder' !== $context['type']
            || ! empty($params['cancelled'])
            || empty($params['workflow_id'])
        ) {
            return;
        }

        $settings = static::get_delivery_settings(absint($params['workflow_id']));
        $index = isset($context['index']) ? absint($context['index']) : 1;
        if (
            empty($settings['reminder_enabled'])
            || $index >= $settings['reminder_repeats']
        ) {
            return;
        }

        $this->schedule_followup(
            absint($params['workflow_id']),
            $params['event_args'],
            static::EVENT_REMINDER,
            $index + 1,
            $settings
        );
    }

    /**
     * Add delivery events to the Notifications Log filter.
     *
     * @param array $events Existing event names.
     *
     * @return array
     */
    public function filter_workflow_events($events)
    {
        $events[] = static::EVENT_DIGEST;
        $events[] = static::EVENT_REMINDER;
        $events[] = static::EVENT_ESCALATION;

        return array_values(array_unique($events));
    }

    /**
     * Return readable delivery event labels.
     *
     * @param string $label Current label.
     * @param string $event Event name.
     *
     * @return string
     */
    public function filter_event_label($label, $event)
    {
        $labels = [
            static::EVENT_DIGEST => __('Notification digest', 'publishpress'),
            static::EVENT_REMINDER => __('Notification reminder', 'publishpress'),
            static::EVENT_ESCALATION => __('Notification escalation', 'publishpress'),
        ];

        return isset($labels[$event]) ? $labels[$event] : $label;
    }

    /**
     * Add delivery details beneath the log event.
     *
     * @param string $paramsString Existing details.
     * @param object $log Notification log model.
     *
     * @return string
     */
    public function filter_action_params_for_log($paramsString, $log)
    {
        if (
            empty($log->eventArgs)
            || ! is_array($log->eventArgs)
        ) {
            return $paramsString;
        }

        $context = $this->get_delivery_context($log->eventArgs);
        if (! $context) {
            return $paramsString;
        }

        if ('digest' === $context['type']) {
            $count = isset($log->eventArgs['params']['digest_item_count'])
                ? absint($log->eventArgs['params']['digest_item_count'])
                : count($this->get_digest_item_ids($context['queue_token']));

            return esc_html(
                sprintf(
                    /* translators: %d: number of notifications in a digest. */
                    _n('%d queued notification', '%d queued notifications', $count, 'publishpress'),
                    $count
                )
            );
        }

        if ('reminder' === $context['type']) {
            return esc_html(
                sprintf(
                    /* translators: 1: reminder number, 2: total reminders. */
                    __('Reminder %1$d of %2$d', 'publishpress'),
                    absint($context['index']),
                    absint($context['total'])
                )
            );
        }

        if ('escalation' === $context['type']) {
            return esc_html(
                sprintf(
                    /* translators: 1: delay number, 2: delay unit. */
                    __('Escalated after %1$d %2$s', 'publishpress'),
                    absint($context['delay']),
                    sanitize_key($context['unit'])
                )
            );
        }

        return $paramsString;
    }

    /**
     * Label the synthetic escalation receiver group.
     *
     * @param string $groupName Receiver group name.
     *
     * @return string
     */
    public function filter_receiver_group_label($groupName)
    {
        return 'escalation' === $groupName
            ? __('Escalation recipients', 'publishpress')
            : $groupName;
    }

    /**
     * Read normalized delivery settings.
     *
     * @param int $workflowId Workflow post ID.
     *
     * @return array
     */
    public static function get_delivery_settings($workflowId)
    {
        $frequency = sanitize_key(
            (string) get_post_meta(
                $workflowId,
                static::META_DIGEST_FREQUENCY,
                true
            )
        );
        if (! in_array($frequency, static::get_digest_frequencies(), true)) {
            $frequency = 'none';
        }

        $roles = get_post_meta($workflowId, static::META_ESCALATION_ROLES, true);
        $emails = get_post_meta($workflowId, static::META_ESCALATION_EMAILS, true);
        $requireTriggerStatus = metadata_exists(
            'post',
            $workflowId,
            static::META_REQUIRE_TRIGGER_STATUS
        )
            ? '1' === (string) get_post_meta(
                $workflowId,
                static::META_REQUIRE_TRIGGER_STATUS,
                true
            )
            : true;

        return [
            'digest_frequency' => $frequency,
            'digest_subject' => (string) get_post_meta(
                $workflowId,
                static::META_DIGEST_SUBJECT,
                true
            ),
            'digest_unique_content' => '1' === (string) get_post_meta(
                $workflowId,
                static::META_DIGEST_UNIQUE_CONTENT,
                true
            ),
            'reminder_enabled' => '1' === (string) get_post_meta(
                $workflowId,
                static::META_REMINDER_ENABLED,
                true
            ),
            'reminder_delay' => static::normalize_delay(
                get_post_meta($workflowId, static::META_REMINDER_DELAY, true)
                    ?: 1
            ),
            'reminder_unit' => static::normalize_unit(
                get_post_meta($workflowId, static::META_REMINDER_UNIT, true)
                    ?: 'days'
            ),
            'reminder_repeats' => max(
                1,
                min(
                    static::MAX_REPEATS,
                    absint(
                        get_post_meta(
                            $workflowId,
                            static::META_REMINDER_REPEATS,
                            true
                        )
                            ?: 1
                    )
                )
            ),
            'escalation_enabled' => '1' === (string) get_post_meta(
                $workflowId,
                static::META_ESCALATION_ENABLED,
                true
            ),
            'escalation_delay' => static::normalize_delay(
                get_post_meta($workflowId, static::META_ESCALATION_DELAY, true)
                    ?: 2
            ),
            'escalation_unit' => static::normalize_unit(
                get_post_meta($workflowId, static::META_ESCALATION_UNIT, true)
                    ?: 'days'
            ),
            'escalation_roles' => array_values(
                array_unique(
                    array_filter(
                        array_map('sanitize_key', is_array($roles) ? $roles : [])
                    )
                )
            ),
            'escalation_emails' => static::sanitize_email_list(
                is_array($emails) ? $emails : ''
            ),
            'require_trigger_status' => $requireTriggerStatus,
        ];
    }

    /**
     * Remove all queued digest items.
     */
    public static function delete_all_digest_items()
    {
        $itemIds = get_posts(
            [
                'post_type' => static::QUEUE_POST_TYPE,
                'post_status' => 'any',
                'posts_per_page' => -1,
                'fields' => 'ids',
                'no_found_rows' => true,
                'orderby' => 'none',
            ]
        );

        foreach ($itemIds as $itemId) {
            wp_delete_post($itemId, true);
        }
    }

    /**
     * Return queue counts and the next scheduled digest for one workflow.
     *
     * @param int $workflowId Workflow post ID.
     *
     * @return array
     */
    public function get_workflow_queue_summary($workflowId)
    {
        $query = new \WP_Query(
            [
                'post_type' => static::QUEUE_POST_TYPE,
                'post_status' => 'publish',
                'post_parent' => absint($workflowId),
                'posts_per_page' => 1,
                'fields' => 'ids',
                'no_found_rows' => false,
                'orderby' => 'none',
            ]
        );
        $events = $this->get_scheduled_digest_events($workflowId);

        return [
            'item_count' => absint($query->found_posts),
            'delivery_count' => count($events),
            'next_timestamp' => ! empty($events)
                ? absint($events[0]['timestamp'])
                : 0,
        ];
    }

    /**
     * Process a bounded batch of queued digests immediately.
     *
     * @param int $workflowId Workflow post ID.
     *
     * @return array|\WP_Error
     */
    public function send_queued_digests_now($workflowId)
    {
        $workflow = get_post($workflowId);
        if (
            ! $workflow instanceof WP_Post
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $workflow->post_type
        ) {
            return new \WP_Error(
                'publishpress_notifications_invalid_digest_workflow',
                __('The notification does not exist.', 'publishpress')
            );
        }

        $events = $this->get_scheduled_digest_events($workflowId);
        if (empty($events)) {
            return new \WP_Error(
                'publishpress_notifications_no_queued_digests',
                __(
                    'There are no scheduled digests waiting for this notification.',
                    'publishpress'
                )
            );
        }

        /**
         * Filters the number of recipient digests processed by one manual run.
         *
         * @param int $limit Maximum recipient-specific digest deliveries.
         * @param int $workflowId Workflow post ID.
         */
        $limit = (int) apply_filters(
            'publishpress_notifications_manual_digest_limit',
            20,
            absint($workflowId)
        );
        $limit = max(1, min(100, $limit));
        $processed = 0;
        $failed = 0;

        foreach (array_slice($events, 0, $limit) as $event) {
            $unscheduled = wp_unschedule_event(
                $event['timestamp'],
                static::CRON_HOOK,
                $event['args']
            );
            if (false === $unscheduled || is_wp_error($unscheduled)) {
                ++$failed;
                continue;
            }

            try {
                do_action_ref_array(
                    'publishpress_notifications_send_notification',
                    array_values($event['args'])
                );
                ++$processed;
            } catch (\Throwable $exception) {
                ++$failed;
                wp_schedule_single_event(
                    max(time() + MINUTE_IN_SECONDS, $event['timestamp']),
                    static::CRON_HOOK,
                    $event['args']
                );
            }
        }

        return [
            'processed' => $processed,
            'failed' => $failed,
            'remaining' => $this->get_workflow_queue_summary($workflowId),
        ];
    }

    /**
     * Find scheduled recipient digests for a workflow.
     *
     * @param int $workflowId Workflow post ID.
     *
     * @return array
     */
    private function get_scheduled_digest_events($workflowId)
    {
        $scheduled = [];
        $cron = _get_cron_array();
        if (empty($cron) || ! is_array($cron)) {
            return $scheduled;
        }

        foreach ($cron as $timestamp => $hooks) {
            if (empty($hooks[static::CRON_HOOK])) {
                continue;
            }

            foreach ($hooks[static::CRON_HOOK] as $event) {
                $args = isset($event['args']) && is_array($event['args'])
                    ? $event['args']
                    : [];
                $data = isset($args[0]) && is_array($args[0])
                    ? $args[0]
                    : [];
                if (
                    absint(isset($data['workflow_id']) ? $data['workflow_id'] : 0)
                    !== absint($workflowId)
                    || empty($data['event_args'])
                ) {
                    continue;
                }

                $context = $this->get_delivery_context($data['event_args']);
                if (! $context || 'digest' !== $context['type']) {
                    continue;
                }

                $scheduled[] = [
                    'timestamp' => absint($timestamp),
                    'args' => $args,
                ];
            }
        }

        usort(
            $scheduled,
            static function ($first, $second) {
                return $first['timestamp'] <=> $second['timestamp'];
            }
        );

        return $scheduled;
    }

    /**
     * Format a queue summary for the workflow editor.
     *
     * @param array $summary Queue counts and next timestamp.
     *
     * @return string
     */
    private function format_queue_summary($summary)
    {
        $itemCount = absint(isset($summary['item_count']) ? $summary['item_count'] : 0);
        $deliveryCount = absint(
            isset($summary['delivery_count']) ? $summary['delivery_count'] : 0
        );
        if ($itemCount < 1) {
            return __('No messages are currently waiting for this digest.', 'publishpress');
        }

        $items = sprintf(
            /* translators: %d: number of queued notification messages. */
            _n(
                '%d queued message',
                '%d queued messages',
                $itemCount,
                'publishpress'
            ),
            $itemCount
        );
        if ($deliveryCount < 1) {
            return sprintf(
                /* translators: %s: number of queued notification messages. */
                __('%s waiting, but no digest delivery is scheduled.', 'publishpress'),
                $items
            );
        }

        $deliveries = sprintf(
            /* translators: %d: number of recipient-specific digest deliveries. */
            _n(
                '%d recipient digest',
                '%d recipient digests',
                $deliveryCount,
                'publishpress'
            ),
            $deliveryCount
        );
        $text = sprintf(
            /* translators: 1: queued message count, 2: recipient digest count. */
            __('%1$s across %2$s.', 'publishpress'),
            $items,
            $deliveries
        );
        $nextTimestamp = absint(
            isset($summary['next_timestamp']) ? $summary['next_timestamp'] : 0
        );
        if ($nextTimestamp > 0) {
            $text .= ' ' . sprintf(
                /* translators: %s: next digest date and time in the site timezone. */
                __('Next delivery: %s.', 'publishpress'),
                wp_date(
                    get_option('date_format') . ' ' . get_option('time_format'),
                    $nextTimestamp,
                    wp_timezone()
                )
            );
        }

        return $text;
    }

    /**
     * Remove queued digest items when their workflow is permanently deleted.
     *
     * @param int $postId Deleted post ID.
     */
    public function cleanup_workflow_queue($postId)
    {
        if (PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== get_post_type($postId)) {
            return;
        }

        $itemIds = get_posts(
            [
                'post_type' => static::QUEUE_POST_TYPE,
                'post_status' => 'any',
                'posts_per_page' => -1,
                'fields' => 'ids',
                'no_found_rows' => true,
                'orderby' => 'none',
                'post_parent' => absint($postId),
            ]
        );

        foreach ($itemIds as $itemId) {
            wp_delete_post($itemId, true);
        }
    }

    /**
     * Queue rendered messages by destination and schedule their digest.
     *
     * @param Workflow $workflow Running workflow.
     * @param array    $settings Delivery settings.
     */
    private function queue_digest($workflow, $settings)
    {
        $receivers = $workflow->get_receivers_by_channel();
        if (empty($receivers)) {
            return;
        }

        $contentTemplate = $workflow->get_content();
        $timestamp = $this->get_digest_timestamp($settings['digest_frequency']);
        $itemKey = ! empty($settings['digest_unique_content'])
            ? $this->get_digest_item_key($workflow->event_args)
            : '';
        $rendered = false;

        foreach ($receivers as $channel => $channelReceivers) {
            foreach ($channelReceivers as $receiver) {
                if (! is_array($receiver) || ! isset($receiver['receiver'])) {
                    continue;
                }

                $receiver = $this->normalize_receiver($receiver, $channel);
                if (! $receiver) {
                    continue;
                }

                $content = $workflow->do_shortcodes_in_content(
                    $contentTemplate,
                    $receiver['receiver'],
                    $channel
                );
                $rendered = true;
                $token = $this->get_digest_token(
                    $workflow->workflow_post->ID,
                    $timestamp,
                    $channel,
                    $receiver['receiver']
                );
                $existingItems = $this->get_digest_item_ids($token);
                $queuedContent = [
                    'subject' => sanitize_text_field($content['subject']),
                    'body' => wp_kses_post($content['body']),
                ];
                $existingItemId = '' !== $itemKey
                    ? $this->find_digest_item_by_key($token, $itemKey)
                    : 0;
                if ($existingItemId > 0) {
                    wp_update_post(
                        [
                            'ID' => $existingItemId,
                            'post_title' => static::limit_text(
                                wp_strip_all_tags($content['subject']),
                                200
                            ),
                        ]
                    );
                    update_post_meta(
                        $existingItemId,
                        static::META_QUEUE_CONTENT,
                        $queuedContent
                    );
                    continue;
                }

                if (count($existingItems) >= static::MAX_DIGEST_ITEMS) {
                    continue;
                }

                $itemId = wp_insert_post(
                    [
                        'post_type' => static::QUEUE_POST_TYPE,
                        'post_status' => 'publish',
                        'post_parent' => $workflow->workflow_post->ID,
                        'post_author' => isset($workflow->event_args['user_id'])
                            ? absint($workflow->event_args['user_id'])
                            : 0,
                        'post_title' => static::limit_text(
                            wp_strip_all_tags($content['subject']),
                            200
                        ),
                    ],
                    true
                );
                if (is_wp_error($itemId)) {
                    continue;
                }

                update_post_meta($itemId, static::META_QUEUE_TOKEN, $token);
                update_post_meta($itemId, static::META_QUEUE_RECEIVER, $receiver);
                update_post_meta($itemId, static::META_QUEUE_CHANNEL, $channel);
                if ('' !== $itemKey) {
                    update_post_meta(
                        $itemId,
                        static::META_QUEUE_ITEM_KEY,
                        $itemKey
                    );
                }
                update_post_meta(
                    $itemId,
                    static::META_QUEUE_CONTENT,
                    $queuedContent
                );

                if (empty($existingItems)) {
                    $eventArgs = $this->build_digest_event_args(
                        $workflow->event_args,
                        $token,
                        $settings['digest_frequency'],
                        $timestamp
                    );
                    if (! $this->schedule_at(
                        $workflow->workflow_post->ID,
                        $eventArgs,
                        $timestamp
                    )) {
                        wp_delete_post($itemId, true);
                    }
                }
            }
        }

        if ($rendered) {
            $workflow->unregister_shortcodes();
        }
    }

    /**
     * Schedule a reminder or escalation using the standard cron adapter.
     *
     * @param int    $workflowId Workflow post ID.
     * @param array  $sourceEventArgs Original or prior reminder arguments.
     * @param string $event Delivery event name.
     * @param int    $index Reminder occurrence.
     * @param array  $settings Delivery settings.
     *
     * @return bool
     */
    private function schedule_followup(
        $workflowId,
        $sourceEventArgs,
        $event,
        $index,
        $settings
    ) {
        $isReminder = static::EVENT_REMINDER === $event;
        $delay = $isReminder
            ? $settings['reminder_delay']
            : $settings['escalation_delay'];
        $unit = $isReminder
            ? $settings['reminder_unit']
            : $settings['escalation_unit'];
        $context = $this->get_delivery_context($sourceEventArgs);
        $params = isset($sourceEventArgs['params']) && is_array($sourceEventArgs['params'])
            ? $sourceEventArgs['params']
            : [];
        $postId = isset($params['post_id'])
            ? absint($params['post_id'])
            : (isset($context['post_id']) ? absint($context['post_id']) : 0);
        $triggerStatus = isset($context['trigger_status'])
            ? sanitize_key($context['trigger_status'])
            : ($postId > 0 ? sanitize_key((string) get_post_status($postId)) : '');
        $originalEvent = isset($context['original_event'])
            ? sanitize_key($context['original_event'])
            : (isset($sourceEventArgs['event'])
                ? sanitize_key($sourceEventArgs['event'])
                : '');

        $eventArgs = $sourceEventArgs;
        $eventArgs['event'] = $event;
        $eventArgs['params'] = $params;
        $eventArgs['params']['original_event'] = $originalEvent;
        if ($isReminder) {
            $eventArgs['params']['reminder_index'] = $index;
            $eventArgs['params']['reminder_total'] = $settings['reminder_repeats'];
        }
        $eventArgs['delivery_context'] = [
            'type' => $isReminder ? 'reminder' : 'escalation',
            'original_event' => $originalEvent,
            'post_id' => $postId,
            'trigger_status' => $triggerStatus,
            'delay' => $delay,
            'unit' => $unit,
            'index' => $index,
            'total' => $isReminder ? $settings['reminder_repeats'] : 1,
        ];

        return $this->schedule_at(
            $workflowId,
            $eventArgs,
            time() + $this->delay_to_seconds($delay, $unit)
        );
    }

    /**
     * Build event arguments for a recipient-specific digest.
     *
     * @param array  $sourceEventArgs Original event arguments.
     * @param string $token Queue token.
     * @param string $frequency Digest frequency.
     * @param int    $timestamp Scheduled time.
     *
     * @return array
     */
    private function build_digest_event_args(
        $sourceEventArgs,
        $token,
        $frequency,
        $timestamp
    ) {
        $eventArgs = $sourceEventArgs;
        $originalEvent = isset($sourceEventArgs['event'])
            ? sanitize_key($sourceEventArgs['event'])
            : '';
        $eventArgs['event'] = static::EVENT_DIGEST;
        $eventArgs['params'] = isset($sourceEventArgs['params'])
            && is_array($sourceEventArgs['params'])
                ? $sourceEventArgs['params']
                : [];
        $eventArgs['params']['original_event'] = $originalEvent;
        $eventArgs['params']['digest_frequency'] = $frequency;
        $eventArgs['delivery_context'] = [
            'type' => 'digest',
            'original_event' => $originalEvent,
            'queue_token' => $token,
            'frequency' => $frequency,
            'timestamp' => $timestamp,
        ];

        return $eventArgs;
    }

    /**
     * Use an adapter that supports exact-time scheduling.
     *
     * @param int   $workflowId Workflow post ID.
     * @param array $eventArgs Event arguments.
     * @param int   $timestamp Unix timestamp.
     *
     * @return bool
     */
    private function schedule_at($workflowId, $eventArgs, $timestamp)
    {
        $scheduler = $this->get_service('notification_scheduler');
        if (! method_exists($scheduler, 'scheduleNotificationAt')) {
            return false;
        }

        return (bool) $scheduler->scheduleNotificationAt(
            $workflowId,
            $eventArgs,
            $timestamp
        );
    }

    /**
     * Return a digest's queued item IDs.
     *
     * @param string $token Queue token.
     * @param int    $limit Maximum items.
     *
     * @return array
     */
    private function get_digest_item_ids($token, $limit = -1)
    {
        if (! is_string($token) || '' === $token) {
            return [];
        }

        return get_posts(
            [
                'post_type' => static::QUEUE_POST_TYPE,
                'post_status' => 'publish',
                'posts_per_page' => $limit,
                'fields' => 'ids',
                'no_found_rows' => true,
                'orderby' => 'ID',
                'order' => 'ASC',
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- The digest queue is keyed by its token meta; queue posts are short-lived.
                'meta_key' => static::META_QUEUE_TOKEN,
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- See above: lookup by digest token.
                'meta_value' => sanitize_key($token),
            ]
        );
    }

    /**
     * Find a queued item with the same content identity.
     *
     * @param string $token Digest queue token.
     * @param string $itemKey Content identity key.
     *
     * @return int
     */
    private function find_digest_item_by_key($token, $itemKey)
    {
        $itemKey = sanitize_key($itemKey);
        $itemIds = $this->get_digest_item_ids($token);
        if ($itemIds) {
            update_meta_cache('post', $itemIds);
        }
        foreach ($itemIds as $itemId) {
            $storedKey = sanitize_key(
                (string) get_metadata(
                    'post',
                    $itemId,
                    static::META_QUEUE_ITEM_KEY,
                    true
                )
            );
            if ('' !== $storedKey && hash_equals($storedKey, $itemKey)) {
                return absint($itemId);
            }
        }

        return 0;
    }

    /**
     * Return a stable identity for repeat updates to one content item.
     *
     * @param array $eventArgs Notification event arguments.
     *
     * @return string
     */
    private function get_digest_item_key($eventArgs)
    {
        $params = isset($eventArgs['params']) && is_array($eventArgs['params'])
            ? $eventArgs['params']
            : [];
        $postId = isset($params['post_id']) ? absint($params['post_id']) : 0;
        $identity = $postId > 0 ? 'post:' . $postId : '';

        /**
         * Filters the identity used to collapse repeated digest items.
         *
         * Return an empty string to keep every event as a separate item.
         *
         * @param string $identity Default content identity.
         * @param array  $eventArgs Notification event arguments.
         */
        $identity = apply_filters(
            'publishpress_notifications_digest_item_identity',
            $identity,
            $eventArgs
        );

        if (! is_scalar($identity) || '' === trim((string) $identity)) {
            return '';
        }

        return hash('sha256', (string) $identity);
    }

    /**
     * Delete all items for one digest.
     *
     * @param string $token Queue token.
     */
    private function delete_digest_items($token)
    {
        foreach ($this->get_digest_item_ids($token) as $itemId) {
            wp_delete_post($itemId, true);
        }
    }

    /**
     * Aggregate queued content for one recipient.
     *
     * @param WP_Post $workflow Workflow post.
     * @param string  $token Queue token.
     *
     * @return array
     */
    private function get_digest_content($workflow, $token)
    {
        $items = [];
        $itemIds = $this->get_digest_item_ids($token);
        if ($itemIds) {
            update_meta_cache('post', $itemIds);
        }
        foreach ($itemIds as $itemId) {
            $content = get_metadata(
                'post',
                $itemId,
                static::META_QUEUE_CONTENT,
                true
            );
            if (is_array($content)) {
                $items[] = $content;
            }
        }

        $count = count($items);
        $body = '<p><strong>' . esc_html(
            sprintf(
                /* translators: %d: number of notifications in a digest. */
                _n(
                    '%d notification is included in this digest.',
                    '%d notifications are included in this digest.',
                    $count,
                    'publishpress'
                ),
                $count
            )
        ) . '</strong></p>';

        foreach ($items as $item) {
            $body .= '<div class="publishpress-notification-digest-item">';
            if (! empty($item['subject'])) {
                $body .= '<h2>' . esc_html($item['subject']) . '</h2>';
            }
            $body .= wp_kses_post(isset($item['body']) ? $item['body'] : '');
            $body .= '</div>';
        }

        return [
            'subject' => $this->get_digest_subject($workflow, $count),
            'body' => $body,
        ];
    }

    /**
     * Resolve the configured digest subject placeholders.
     *
     * @param WP_Post $workflow Workflow post.
     * @param int     $count Number of messages in the digest.
     *
     * @return string
     */
    private function get_digest_subject($workflow, $count = 0)
    {
        $settings = static::get_delivery_settings($workflow->ID);
        $subject = trim($settings['digest_subject']);
        if ('' === $subject) {
            $subject = __('[{site_name}] {notification} digest', 'publishpress');
        }

        return str_replace(
            ['{site_name}', '{notification}', '{count}'],
            [
                sanitize_text_field(get_bloginfo('name')),
                sanitize_text_field($workflow->post_title),
                absint($count),
            ],
            $subject
        );
    }

    /**
     * Calculate the next digest boundary in the site timezone.
     *
     * @param string $frequency Digest frequency.
     *
     * @return int
     */
    private function get_digest_timestamp($frequency)
    {
        $now = current_datetime();

        switch ($frequency) {
            case 'daily':
                $next = $now->modify('tomorrow')->setTime(0, 0, 0);
                break;

            case 'weekly':
                $next = $now->modify('next monday')->setTime(0, 0, 0);
                break;

            case 'monthly':
                $next = $now->modify('first day of next month')->setTime(0, 0, 0);
                break;

            case 'hourly':
            default:
                $next = $now->modify('+1 hour');
                $next = $next->setTime((int) $next->format('G'), 0, 0);
                break;
        }

        /**
         * Filters the next digest timestamp.
         *
         * @param int    $timestamp Unix timestamp.
         * @param string $frequency Digest frequency.
         */
        return absint(
            apply_filters(
                'publishpress_notifications_digest_timestamp',
                $next->getTimestamp(),
                $frequency
            )
        );
    }

    /**
     * Return a stable queue token for a destination and time bucket.
     *
     * @param int    $workflowId Workflow post ID.
     * @param int    $timestamp Digest timestamp.
     * @param string $channel Channel name.
     * @param mixed  $receiver Receiver identifier.
     *
     * @return string
     */
    private function get_digest_token($workflowId, $timestamp, $channel, $receiver)
    {
        if (is_object($receiver)) {
            $receiver = isset($receiver->ID)
                ? absint($receiver->ID)
                : (isset($receiver->id) ? absint($receiver->id) : '');
        }

        if ('email' === $channel && is_numeric($receiver)) {
            $user = get_userdata(absint($receiver));
            $receiver = $user ? $user->user_email : $receiver;
        }

        return hash(
            'sha256',
            maybe_serialize(
                [
                    absint($workflowId),
                    absint($timestamp),
                    sanitize_key($channel),
                    is_scalar($receiver) ? strtolower((string) $receiver) : $receiver,
                ]
            )
        );
    }

    /**
     * Normalize queued receiver data to serializable primitives.
     *
     * @param array  $receiver Receiver data.
     * @param string $channel Channel name.
     *
     * @return array|false
     */
    private function normalize_receiver($receiver, $channel)
    {
        $value = $receiver['receiver'];
        if (is_object($value)) {
            if (isset($value->ID)) {
                $value = absint($value->ID);
            } elseif (isset($value->id)) {
                $value = absint($value->id);
            } else {
                return false;
            }
        }

        if (! is_scalar($value) || '' === (string) $value) {
            return false;
        }

        $normalized = [
            'receiver' => is_numeric($value) ? absint($value) : (string) $value,
            'group' => isset($receiver['group'])
                ? sanitize_key($receiver['group'])
                : 'digest',
        ];
        if (isset($receiver['subgroup'])) {
            $normalized['subgroup'] = sanitize_text_field($receiver['subgroup']);
        }
        if (! is_numeric($value)) {
            $normalized['channel'] = sanitize_key($channel);
        }

        return $normalized;
    }

    /**
     * Read a validated delivery context.
     *
     * @param array $eventArgs Event arguments.
     *
     * @return array|false
     */
    private function get_delivery_context($eventArgs)
    {
        if (
            ! is_array($eventArgs)
            || empty($eventArgs['delivery_context'])
            || ! is_array($eventArgs['delivery_context'])
            || empty($eventArgs['delivery_context']['type'])
        ) {
            return false;
        }

        $context = $eventArgs['delivery_context'];
        $context['type'] = sanitize_key($context['type']);
        if (! in_array($context['type'], ['digest', 'reminder', 'escalation'], true)) {
            return false;
        }

        if ('digest' === $context['type']) {
            if (empty($context['queue_token'])) {
                return false;
            }
            $context['queue_token'] = sanitize_key($context['queue_token']);
        }

        return $context;
    }

    /**
     * Convert a delay to seconds.
     *
     * @param int    $delay Delay number.
     * @param string $unit Delay unit.
     *
     * @return int
     */
    private function delay_to_seconds($delay, $unit)
    {
        $multipliers = [
            'minutes' => MINUTE_IN_SECONDS,
            'hours' => HOUR_IN_SECONDS,
            'days' => DAY_IN_SECONDS,
            'weeks' => WEEK_IN_SECONDS,
        ];

        return static::normalize_delay($delay) * $multipliers[static::normalize_unit($unit)];
    }

    /**
     * Normalize a delay number.
     *
     * @param mixed $delay Delay value.
     *
     * @return int
     */
    private static function normalize_delay($delay)
    {
        return max(1, min(static::MAX_DELAY, absint($delay)));
    }

    /**
     * Normalize a delay unit.
     *
     * @param mixed $unit Unit value.
     *
     * @return string
     */
    private static function normalize_unit($unit)
    {
        $unit = sanitize_key($unit);

        return in_array($unit, ['minutes', 'hours', 'days', 'weeks'], true)
            ? $unit
            : 'days';
    }

    /**
     * Return accepted digest frequency keys.
     *
     * @return array
     */
    private static function get_digest_frequencies()
    {
        return ['none', 'hourly', 'daily', 'weekly', 'monthly'];
    }

    /**
     * Sanitize newline-, comma-, or array-separated addresses.
     *
     * @param mixed $value Raw addresses.
     *
     * @return array
     */
    private static function sanitize_email_list($value)
    {
        $values = is_array($value)
            ? $value
            : preg_split('/[\r\n,;]+/', (string) $value);
        $emails = [];

        foreach ((array) $values as $email) {
            $email = sanitize_email(trim((string) $email));
            if (is_email($email)) {
                $emails[strtolower($email)] = $email;
            }
        }

        return array_values($emails);
    }

    /**
     * Limit text without requiring mbstring.
     *
     * @param string $value Text value.
     * @param int    $length Maximum characters.
     *
     * @return string
     */
    private static function limit_text($value, $length)
    {
        return function_exists('mb_substr')
            ? mb_substr((string) $value, 0, $length)
            : substr((string) $value, 0, $length);
    }
}
