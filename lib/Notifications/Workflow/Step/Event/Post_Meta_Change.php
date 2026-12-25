<?php
/**
 * Trigger notifications when post metadata changes.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Workflow\Step\Event;

defined('ABSPATH') || exit;

use PublishPress\Notifications\Workflow\Step\Custom_Field_Comparator;
use PublishPress\Notifications\Workflow\Step\Event\Filter\Custom_Field_Change;

class Post_Meta_Change extends Base
{
    const META_KEY_SELECTED = '_psppno_evtpostmetachange';

    const META_VALUE_SELECTED = 'post_meta_change';

    const EVENT_NAME = 'post_meta_change';

    /**
     * Register the event.
     */
    public function __construct()
    {
        $this->name = static::EVENT_NAME;
        if (static::class === self::class) {
            $this->label = __('When a custom field changes', 'publishpress');
        }

        parent::__construct();

        add_filter('psppno_events_metakeys', [$this, 'filter_events_metakeys']);
        add_filter('publishpress_notifications_workflow_events', [$this, 'filter_workflow_actions']);
        add_filter('publishpress_notifications_event_label', [$this, 'filter_event_label'], 10, 2);
        add_filter(
            'publishpress_notifications_action_params_for_log',
            [$this, 'filter_action_params_for_log'],
            10,
            2
        );
        add_filter(
            'publishpress_notifications_should_run_workflow',
            [$this, 'filter_should_run_workflow'],
            10,
            3
        );
    }

    /**
     * Add this event's selection and filters to workflow lookup.
     *
     * @param array $queryArgs Workflow query arguments.
     * @param array $eventArgs Event arguments.
     *
     * @return array
     */
    public function filter_running_workflow_query_args($queryArgs, $eventArgs)
    {
        if ($this->should_ignore_event_on_query($eventArgs)) {
            return $queryArgs;
        }

        if (static::EVENT_NAME !== $eventArgs['event']) {
            return $queryArgs;
        }

        $queryArgs['meta_query'][] = [
            'key' => static::META_KEY_SELECTED,
            'value' => 1,
            'type' => 'BOOL',
            'compare' => '=',
        ];

        foreach ($this->get_filters() as $filter) {
            $queryArgs = $filter->get_run_workflow_query_args($queryArgs, $eventArgs);
        }

        unset($queryArgs['needs_event_filter']);

        return $queryArgs;
    }

    /**
     * Add the custom-field settings to this event.
     *
     * @param array $filters Existing filters.
     *
     * @return array
     */
    protected function get_filters($filters = [])
    {
        if (! empty($this->cache_filters)) {
            return $this->cache_filters;
        }

        $filterClass = $this->get_custom_field_filter_class();
        $filters[] = new $filterClass($this->attr_prefix . '_' . $this->name);

        return parent::get_filters($filters);
    }

    /**
     * Return the filter class that stores this event's field settings.
     *
     * @return string
     */
    protected function get_custom_field_filter_class()
    {
        return Custom_Field_Change::class;
    }

    /**
     * Register the event name.
     *
     * @param array $actions Existing event names.
     *
     * @return array
     */
    public function filter_workflow_actions($actions)
    {
        $actions = is_array($actions) ? $actions : [];
        $actions[] = static::EVENT_NAME;

        return $actions;
    }

    /**
     * Return the event's human-readable label.
     *
     * @param string $label Existing label.
     * @param string $event Event name.
     *
     * @return string
     */
    public function filter_event_label($label, $event)
    {
        return static::EVENT_NAME === $event ? $this->label : $label;
    }

    /**
     * Evaluate the configured new-value condition for a workflow.
     *
     * @param bool     $shouldRun Whether the workflow should run.
     * @param \WP_Post $workflowPost Workflow post.
     * @param array    $eventArgs Event arguments.
     *
     * @return bool
     */
    public function filter_should_run_workflow($shouldRun, $workflowPost, $eventArgs)
    {
        if (! $shouldRun || static::EVENT_NAME !== $eventArgs['event']) {
            return $shouldRun;
        }

        $params = isset($eventArgs['params']) ? (array) $eventArgs['params'] : [];
        $filterClass = $this->get_custom_field_filter_class();
        $configuredField = get_post_meta(
            $workflowPost->ID,
            constant($filterClass . '::META_KEY_FIELD'),
            true
        );
        $configuredField = is_scalar($configuredField)
            ? (string) $configuredField
            : '';
        $changeTypes = [];
        foreach (
            (array) get_post_meta(
                $workflowPost->ID,
                constant($filterClass . '::META_KEY_CHANGE_TYPE')
            )
            as $changeType
        ) {
            if (is_scalar($changeType)) {
                $changeTypes[] = sanitize_key((string) $changeType);
            }
        }
        $eventField = isset($params['meta_key']) && is_scalar($params['meta_key'])
            ? (string) $params['meta_key']
            : '';
        $eventChangeType = isset($params['meta_change_type'])
            && is_scalar($params['meta_change_type'])
            ? sanitize_key((string) $params['meta_change_type'])
            : '';

        if (
            '' === $configuredField
            || '' === $eventField
            || '' === $eventChangeType
            || $configuredField !== $eventField
            || ! in_array($eventChangeType, $changeTypes, true)
        ) {
            return false;
        }

        $operator = get_post_meta(
            $workflowPost->ID,
            constant($filterClass . '::META_KEY_OPERATOR'),
            true
        );
        $expected = get_post_meta(
            $workflowPost->ID,
            constant($filterClass . '::META_KEY_VALUE'),
            true
        );

        return Custom_Field_Comparator::matches(
            isset($params['meta_new_value']) ? $params['meta_new_value'] : '',
            $operator,
            $expected
        );
    }

    /**
     * Show custom-field details in notification logs.
     *
     * @param string $paramsString Existing details.
     * @param object $log Notification log model.
     *
     * @return string
     */
    public function filter_action_params_for_log($paramsString, $log)
    {
        if (
            ! is_object($log)
            || ! isset($log->event)
            || static::EVENT_NAME !== $log->event
            || ! isset($log->eventArgs)
            || ! is_array($log->eventArgs)
            || empty($log->eventArgs['params'])
        ) {
            return $paramsString;
        }

        $params = (array) $log->eventArgs['params'];
        $field = isset($params['meta_key']) && is_scalar($params['meta_key'])
            ? (string) $params['meta_key']
            : '';
        $changeType = isset($params['meta_change_type'])
            && is_scalar($params['meta_change_type'])
            ? sanitize_key((string) $params['meta_change_type'])
            : '';
        $oldValue = isset($params['meta_old_value'])
            ? Custom_Field_Comparator::normalize_value($params['meta_old_value'])
            : '';
        $newValue = isset($params['meta_new_value'])
            ? Custom_Field_Comparator::normalize_value($params['meta_new_value'])
            : '';

        return sprintf(
            '<div>%1$s</div><div>%2$s</div><div>%3$s</div><div>%4$s</div>',
            esc_html(
                sprintf(
                    /* translators: %s: custom field name. */
                    __('Custom field: %s', 'publishpress'),
                    $field
                )
            ),
            esc_html(
                sprintf(
                    /* translators: %s: added, updated, or deleted. */
                    __('Change: %s', 'publishpress'),
                    $changeType
                )
            ),
            esc_html(
                sprintf(
                    /* translators: %s: previous custom field value. */
                    __('Previous value: %s', 'publishpress'),
                    substr($oldValue, 0, 200)
                )
            ),
            esc_html(
                sprintf(
                    /* translators: %s: new custom field value. */
                    __('New value: %s', 'publishpress'),
                    substr($newValue, 0, 200)
                )
            )
        );
    }
}
