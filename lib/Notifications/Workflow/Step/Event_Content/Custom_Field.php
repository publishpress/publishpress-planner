<?php
/**
 * Restrict workflows using the current value of a post custom field.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Workflow\Step\Event_Content;

defined('ABSPATH') || exit;

use PublishPress\Notifications\Workflow\Step\Custom_Field_Comparator;
use PublishPress\Notifications\Workflow\Step\Event_Content\Filter\Custom_Field as Custom_Field_Filter;

class Custom_Field extends Base
{
    const META_KEY_SELECTED = '_psppno_evtcontcustomfield';

    const META_VALUE_SELECTED = 'custom_field';

    /**
     * Register the content condition.
     */
    public function __construct()
    {
        $this->name = static::META_VALUE_SELECTED;
        $this->label = __(
            'Content with a matching custom field',
            'publishpress'
        );

        parent::__construct();

        add_filter(
            'publishpress_notifications_should_run_workflow',
            [$this, 'filter_should_run_workflow'],
            20,
            3
        );
    }

    /**
     * Load the custom-field condition controls.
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

        $filters[] = new Custom_Field_Filter($this->attr_prefix . '_' . $this->name);

        return parent::get_filters($filters);
    }

    /**
     * Evaluate the condition against the event's content.
     *
     * @param bool     $shouldRun Whether the workflow should run.
     * @param \WP_Post $workflowPost Workflow post.
     * @param array    $eventArgs Event arguments.
     *
     * @return bool
     */
    public function filter_should_run_workflow($shouldRun, $workflowPost, $eventArgs)
    {
        if (
            ! $shouldRun
            || ! get_post_meta($workflowPost->ID, static::META_KEY_SELECTED, true)
        ) {
            return $shouldRun;
        }

        $postId = isset($eventArgs['params']['post_id'])
            ? absint($eventArgs['params']['post_id'])
            : 0;
        $field = get_post_meta(
            $workflowPost->ID,
            Custom_Field_Filter::META_KEY_FIELD,
            true
        );
        $field = is_scalar($field) ? (string) $field : '';

        if ($postId < 1 || '' === $field) {
            return false;
        }

        $operator = get_post_meta(
            $workflowPost->ID,
            Custom_Field_Filter::META_KEY_OPERATOR,
            true
        );
        $expected = get_post_meta(
            $workflowPost->ID,
            Custom_Field_Filter::META_KEY_VALUE,
            true
        );

        if ('any' === Custom_Field_Comparator::sanitize_operator($operator)) {
            return metadata_exists('post', $postId, $field);
        }

        return Custom_Field_Comparator::matches(
            get_post_meta($postId, $field, true),
            $operator,
            $expected
        );
    }
}
