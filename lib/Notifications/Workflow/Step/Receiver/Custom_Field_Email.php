<?php
/**
 * Email recipients loaded from an event object's custom field.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Workflow\Step\Receiver;

defined('ABSPATH') || exit;

use PublishPress\Notifications\Custom_Field_Value;
use PublishPress\Notifications\Workflow\Step\Channel\Email as Email_Channel;

class Custom_Field_Email extends Simple_Checkbox implements Receiver_Interface
{
    const META_KEY = '_psppno_tocustomfieldemail';

    const META_KEY_SOURCE = '_psppno_tocustomfieldemailsource';

    const META_KEY_FIELD = '_psppno_tocustomfieldemailkey';

    const META_VALUE = 'custom_field_email';

    /**
     * Register the custom-field email receiver.
     */
    public function __construct()
    {
        $this->name = 'custom_field_email';
        $this->label = __(
            'Email addresses from a custom field',
            'publishpress'
        );
        $this->option_name = 'receiver_custom_field_email_checkbox';

        parent::__construct();

        $this->view_name = 'workflow_receiver_custom_field_email';
    }

    /**
     * Save the metadata source and key.
     *
     * @param int      $id Workflow post ID.
     * @param \WP_Post $post Workflow post.
     */
    public function save_metabox_data($id, $post)
    {
        $nonce = isset($_POST['publishpress_notif_metabox_events_nonce'])
            ? sanitize_text_field(
                wp_unslash($_POST['publishpress_notif_metabox_events_nonce'])
            )
            : '';
        if (
            ! current_user_can('edit_post', $id)
            || ! wp_verify_nonce($nonce, 'publishpress_notif_save_metabox')
        ) {
            return;
        }

        parent::save_metabox_data($id, $post);

        $source = 'post';
        $field = '';
        $notificationData = isset($_POST['publishpress_notif']) && is_array($_POST['publishpress_notif'])
            ? wp_unslash($_POST['publishpress_notif']) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nested fields are allow-listed and sanitized below.
            : [];
        if (isset($notificationData['receiver_custom_field_email'])
            && is_array($notificationData['receiver_custom_field_email'])) {
            $receiverField = $notificationData['receiver_custom_field_email'];
            if (
                isset($receiverField['source'])
                && is_scalar($receiverField['source'])
            ) {
                $source = sanitize_key($receiverField['source']);
            }
            if (
                isset($receiverField['key'])
                && is_scalar($receiverField['key'])
            ) {
                $field = substr(
                    sanitize_text_field($receiverField['key']),
                    0,
                    191
                );
            }
        }

        if (! in_array($source, ['post', 'user', 'term', 'actor'], true)) {
            $source = 'post';
        }

        update_post_meta($id, static::META_KEY_SOURCE, $source);
        update_post_meta($id, static::META_KEY_FIELD, $field);
    }

    /**
     * Add the saved source and key to the receiver UI.
     *
     * @param array $templateContext Receiver context.
     *
     * @return array
     */
    public function filter_workflow_metabox_context($templateContext)
    {
        $templateContext['name'] =
            'publishpress_notif[receiver_custom_field_email_checkbox]';
        $templateContext['id'] = 'publishpress_notif_custom_field_email';
        $templateContext['value'] = static::META_VALUE;
        $templateContext['settings_name'] =
            'publishpress_notif[receiver_custom_field_email]';
        $templateContext['source'] = get_post_meta(
            get_the_ID(),
            static::META_KEY_SOURCE,
            true
        );
        $templateContext['source'] = in_array(
            $templateContext['source'],
            ['post', 'user', 'term', 'actor'],
            true
        ) ? $templateContext['source'] : 'post';
        $templateContext['field'] = get_post_meta(
            get_the_ID(),
            static::META_KEY_FIELD,
            true
        );

        return parent::filter_workflow_metabox_context($templateContext);
    }

    /**
     * Add valid addresses found in the configured custom field.
     *
     * @param array    $receivers Existing receivers.
     * @param \WP_Post $workflow Workflow post.
     * @param array    $args Event arguments.
     *
     * @return array
     */
    public function filter_workflow_receivers($receivers, $workflow, $args)
    {
        if (! $this->is_selected($workflow->ID)) {
            return $receivers;
        }

        $source = get_post_meta($workflow->ID, static::META_KEY_SOURCE, true);
        $field = get_post_meta($workflow->ID, static::META_KEY_FIELD, true);
        $source = in_array($source, ['post', 'user', 'term', 'actor'], true)
            ? $source
            : 'post';
        $field = is_scalar($field) ? (string) $field : '';

        if ('' === $field) {
            return $receivers;
        }

        $value = Custom_Field_Value::get($source, $field, (array) $args);
        $addresses = static::extract_email_addresses($value);
        foreach ($addresses as $address) {
            $receivers[] = [
                'receiver' => $address,
                'channel' => 'email',
                'group' => static::META_VALUE,
                'subgroup' => sprintf(
                    /* translators: %s: custom field key. */
                    __('custom field: %s', 'publishpress'),
                    $field
                ),
            ];
        }

        /**
         * Filters custom-field email recipients.
         *
         * @param array    $receivers Workflow receivers.
         * @param \WP_Post $workflow Workflow post.
         * @param array    $args Event arguments.
         * @param string   $field Metadata key.
         * @param string   $source Metadata object type.
         */
        return apply_filters(
            'publishpress_notifications_workflow_receiver_custom_field_email',
            $receivers,
            $workflow,
            $args,
            $field,
            $source
        );
    }

    /**
     * Describe this receiver in the Notifications list.
     *
     * @param array $values Existing receiver labels.
     * @param int   $postId Workflow post ID.
     *
     * @return array
     */
    public function filter_receivers_column_value($values, $postId)
    {
        if (! $this->is_selected($postId)) {
            return $values;
        }

        $field = get_post_meta($postId, static::META_KEY_FIELD, true);
        $values[] = $field
            ? sprintf(
                /* translators: %s: custom field key. */
                __('Custom Field: %s', 'publishpress'),
                $field
            )
            : __('Custom Field Email', 'publishpress');

        return $values;
    }

    /**
     * Extract and validate email addresses from scalar or nested field values.
     *
     * @param mixed $value Raw metadata value.
     *
     * @return array<int, string>
     */
    public static function extract_email_addresses($value)
    {
        $parts = [];
        if (is_array($value)) {
            array_walk_recursive(
                $value,
                function ($item) use (&$parts) {
                    if (is_scalar($item)) {
                        $parts[] = (string) $item;
                    }
                }
            );
        } elseif (is_scalar($value)) {
            $parts[] = (string) $value;
        }

        return Email_Channel::sanitize_email_list(implode("\n", $parts));
    }
}
