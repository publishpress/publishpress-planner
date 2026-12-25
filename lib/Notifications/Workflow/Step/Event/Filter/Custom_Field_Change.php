<?php
/**
 * Custom-field-change event controls.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Workflow\Step\Event\Filter;

defined('ABSPATH') || exit;

use PublishPress\Notifications\Workflow\Step\Custom_Field_Comparator;

class Custom_Field_Change extends Base implements Filter_Interface
{
    const META_KEY_FIELD = '_psppno_custom_field_key';

    const META_KEY_CHANGE_TYPE = '_psppno_custom_field_change_type';

    const META_KEY_OPERATOR = '_psppno_custom_field_operator';

    const META_KEY_VALUE = '_psppno_custom_field_value';

    /**
     * Render the custom-field-change controls.
     */
    public function render()
    {
        $changeTypes = (array) $this->get_metadata(static::META_KEY_CHANGE_TYPE);
        if (empty($changeTypes)) {
            $changeTypes = ['added', 'updated'];
        }
        $field = $this->get_metadata(static::META_KEY_FIELD, true);
        $value = $this->get_metadata(static::META_KEY_VALUE, true);

        $operator = Custom_Field_Comparator::sanitize_operator(
            $this->get_metadata(static::META_KEY_OPERATOR, true)
        );
        $baseName = "publishpress_notif[{$this->step_name}_filters][custom_field]";
        $baseId = "publishpress_notif_{$this->step_name}_filters_custom_field";

        $html = $this->get_service('view')->render(
            'workflow_filter_custom_field_change',
            [
                'name' => $baseName,
                'id' => $baseId,
                'field' => is_scalar($field) ? (string) $field : '',
                'change_types' => $changeTypes,
                'operator' => $operator,
                'value' => Custom_Field_Comparator::normalize_value($value),
                'operators' => Custom_Field_Comparator::get_operators(),
                'requires_value' => Custom_Field_Comparator::requires_value($operator),
            ]
        );

        echo wp_kses($html, $this->get_allowed_field_html());
    }

    /**
     * Save the event's custom-field settings.
     *
     * @param int      $id Workflow post ID.
     * @param \WP_Post $post Workflow post.
     */
    public function save_metabox_data($id, $post)
    {
        if (! current_user_can('edit_post', $id)) {
            return;
        }

        $settings = $this->get_submitted_settings();
        $field = isset($settings['key']) && is_scalar($settings['key'])
            ? substr(sanitize_text_field($settings['key']), 0, 191)
            : '';
        $changeTypes = [];
        foreach (
            isset($settings['change_types']) ? (array) $settings['change_types'] : []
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
        $changeTypes = array_values(array_unique($changeTypes));
        $operator = Custom_Field_Comparator::sanitize_operator(
            isset($settings['operator']) ? $settings['operator'] : 'any'
        );
        $value = isset($settings['value']) && is_scalar($settings['value'])
            ? substr(sanitize_textarea_field($settings['value']), 0, 1000)
            : '';

        update_post_meta($id, static::META_KEY_FIELD, $field);
        $this->update_metadata_array($id, static::META_KEY_CHANGE_TYPE, $changeTypes);
        update_post_meta($id, static::META_KEY_OPERATOR, $operator);
        update_post_meta($id, static::META_KEY_VALUE, $value);
    }

    /**
     * Limit workflow candidates to the changed field and change type.
     *
     * @param array $queryArgs Workflow query arguments.
     * @param array $eventArgs Event arguments.
     *
     * @return array
     */
    public function get_run_workflow_query_args($queryArgs, $eventArgs)
    {
        $params = isset($eventArgs['params']) && is_array($eventArgs['params'])
            ? $eventArgs['params']
            : [];
        $field = isset($params['meta_key']) && is_scalar($params['meta_key'])
            ? (string) $params['meta_key']
            : '';
        $changeType = isset($params['meta_change_type'])
            && is_scalar($params['meta_change_type'])
            ? sanitize_key((string) $params['meta_change_type'])
            : '';

        if ('' === $field || '' === $changeType) {
            return $queryArgs;
        }

        $queryArgs['meta_query'][] = [
            'key' => static::META_KEY_FIELD,
            'value' => $field,
            'compare' => '=',
        ];
        $queryArgs['meta_query'][] = [
            'key' => static::META_KEY_CHANGE_TYPE,
            'value' => $changeType,
            'compare' => '=',
        ];

        return parent::get_run_workflow_query_args($queryArgs, $eventArgs);
    }

    /**
     * Return sanitized submitted settings for this filter.
     *
     * @return array
     */
    private function get_submitted_settings()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in PP_Improved_Notifications::save_meta_boxes() before publishpress_notif_save_workflow_metadata fires.
        if (
            ! isset($_POST['publishpress_notif'])
            || ! is_array($_POST['publishpress_notif'])
        ) {
            return [];
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed only; save_metabox_data() sanitises each field it keeps.
        $submitted = wp_unslash($_POST['publishpress_notif']);
        $filterKey = "{$this->step_name}_filters";

        return isset($submitted[$filterKey]['custom_field'])
            && is_array($submitted[$filterKey]['custom_field'])
            ? $submitted[$filterKey]['custom_field']
            : [];
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }
}
