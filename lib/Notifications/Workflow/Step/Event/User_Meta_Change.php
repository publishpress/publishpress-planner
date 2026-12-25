<?php
/**
 * Trigger notifications when user metadata changes.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Workflow\Step\Event;

defined('ABSPATH') || exit;

use PublishPress\Notifications\Workflow\Step\Event\Filter\User_Custom_Field_Change;
use PublishPress\Notifications\Workflow\Step\Event_Content\System;

class User_Meta_Change extends Post_Meta_Change
{
    const META_KEY_SELECTED = '_psppno_evtusermetachange';

    const META_VALUE_SELECTED = 'user_meta_change';

    const EVENT_NAME = 'user_meta_change';

    /**
     * Register the user custom-field event.
     */
    public function __construct()
    {
        $this->label = __(
            'When a user custom field changes',
            'publishpress'
        );

        parent::__construct();
    }

    /**
     * Mark this event as a system event in the workflow editor.
     *
     * @param array $templateContext Event field context.
     *
     * @return array
     */
    public function filter_workflow_metabox_context($templateContext)
    {
        $templateContext = parent::filter_workflow_metabox_context($templateContext);
        $templateContext['event_scope'] = 'system';

        return $templateContext;
    }

    /**
     * Require the System content scope for a user metadata event.
     *
     * @param array $queryArgs Workflow query arguments.
     * @param array $eventArgs Event arguments.
     *
     * @return array
     */
    public function filter_running_workflow_query_args($queryArgs, $eventArgs)
    {
        $queryArgs = parent::filter_running_workflow_query_args(
            $queryArgs,
            $eventArgs
        );

        if (
            ! empty($eventArgs['event'])
            && static::EVENT_NAME === $eventArgs['event']
            && empty($queryArgs['needs_event_filter'])
        ) {
            $queryArgs['meta_query'][] = [
                'key' => System::META_KEY_SELECTED,
                'value' => 1,
                'type' => 'BOOL',
                'compare' => '=',
            ];
        }

        return $queryArgs;
    }

    /**
     * Use separate workflow metadata for user custom fields.
     *
     * @return string
     */
    protected function get_custom_field_filter_class()
    {
        return User_Custom_Field_Change::class;
    }
}
