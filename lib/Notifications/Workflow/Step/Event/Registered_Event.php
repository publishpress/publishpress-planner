<?php
/**
 * Workflow step for an event supplied by Event_Registry.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Workflow\Step\Event;

defined('ABSPATH') || exit;

use PublishPress\Notifications\Workflow\Step\Event_Content\System;

class Registered_Event extends Base
{
    /**
     * @var array<string, mixed>
     */
    private $definition = [];

    /**
     * @var string
     */
    private $meta_key = '';

    /**
     * @param string               $event Event name.
     * @param array<string, mixed> $definition Event definition.
     */
    public function __construct($event, $definition)
    {
        $this->name = sanitize_key($event);
        $this->definition = $definition;
        $this->meta_key = isset($definition['meta_key'])
            ? sanitize_key($definition['meta_key'])
            : '';
        $this->label = isset($definition['label'])
            ? (string) $definition['label']
            : $this->name;

        parent::__construct();

        add_filter('psppno_events_metakeys', [$this, 'filter_events_metakeys']);
        add_filter('publishpress_notifications_workflow_events', [$this, 'filter_workflow_actions']);
        add_filter('publishpress_notifications_event_label', [$this, 'filter_event_label'], 10, 2);
    }

    /**
     * Add dynamic selection data to the workflow metabox.
     *
     * @param array<string, mixed> $templateContext Template data.
     *
     * @return array<string, mixed>
     */
    public function filter_workflow_metabox_context($templateContext)
    {
        $templateContext['name'] = esc_attr(
            "publishpress_notif[{$this->attr_prefix}][]"
        );
        $templateContext['id'] = esc_attr(
            "publishpress_notif_{$this->attr_prefix}_{$this->name}"
        );
        $templateContext['event_filters'] = $this->get_filters();
        $templateContext['event_scope'] = isset($this->definition['scope'])
            ? sanitize_key($this->definition['scope'])
            : 'content';
        $templateContext['meta'] = [
            'selected' => (bool) $this->get_metadata($this->meta_key, true),
        ];

        return $templateContext;
    }

    /**
     * Save this event's dynamic selection metadata.
     *
     * @param int      $id Workflow post ID.
     * @param \WP_Post $post Workflow post.
     */
    public function save_metabox_data($id, $post)
    {
        if (! current_user_can('edit_post', $id)) {
            return;
        }

        $selectedEvents = [];
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in PP_Improved_Notifications::save_meta_boxes() before publishpress_notif_save_workflow_metadata fires.
        if (
            isset($_POST['publishpress_notif'])
            && is_array($_POST['publishpress_notif'])
        ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed only; the event keys are sanitised with sanitize_key below.
            $submitted = wp_unslash($_POST['publishpress_notif']);
            if (
                isset($submitted[$this->attr_prefix])
                && is_array($submitted[$this->attr_prefix])
            ) {
                $selectedEvents = array_map(
                    'sanitize_key',
                    $submitted[$this->attr_prefix]
                );
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        update_post_meta(
            $id,
            $this->meta_key,
            in_array($this->name, $selectedEvents, true)
        );
    }

    /**
     * Limit the workflow query to this event and its required scope.
     *
     * @param array<string, mixed> $queryArgs Workflow query arguments.
     * @param array<string, mixed> $eventArgs Event arguments.
     *
     * @return array<string, mixed>
     */
    public function filter_running_workflow_query_args($queryArgs, $eventArgs)
    {
        if (
            $this->should_ignore_event_on_query($eventArgs)
            || empty($eventArgs['event'])
            || $this->name !== $eventArgs['event']
        ) {
            return $queryArgs;
        }

        $queryArgs['meta_query'][] = [
            'key' => $this->meta_key,
            'value' => 1,
            'type' => 'BOOL',
            'compare' => '=',
        ];

        if (
            isset($this->definition['scope'])
            && 'system' === $this->definition['scope']
        ) {
            $queryArgs['meta_query'][] = [
                'key' => System::META_KEY_SELECTED,
                'value' => 1,
                'type' => 'BOOL',
                'compare' => '=',
            ];
        }

        if (isset($queryArgs['needs_event_filter'])) {
            unset($queryArgs['needs_event_filter']);
        }

        return $queryArgs;
    }

    /**
     * Add the event metadata key to workflow list columns.
     *
     * @param array<string, string> $metaKeys Event metadata keys.
     *
     * @return array<string, string>
     */
    public function filter_events_metakeys($metaKeys)
    {
        $metaKeys[$this->meta_key] = $this->label;

        return $metaKeys;
    }

    /**
     * Add the event to the available workflow action names.
     *
     * @param array<int, string> $actions Event names.
     *
     * @return array<int, string>
     */
    public function filter_workflow_actions($actions)
    {
        $actions = is_array($actions) ? $actions : [];
        $actions[] = $this->name;

        return $actions;
    }

    /**
     * Replace the raw event slug with a readable label.
     *
     * @param string $label Existing label.
     * @param string $event Event name.
     *
     * @return string
     */
    public function filter_event_label($label, $event)
    {
        return $this->name === $event ? $this->label : $label;
    }
}
