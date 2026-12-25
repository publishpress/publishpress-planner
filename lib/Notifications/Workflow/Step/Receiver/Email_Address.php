<?php
/**
 * @package     PublishPress\Notifications
 * @author      PublishPress <help@publishpress.com>
 * @copyright   Copyright (c) 2026 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       1.0.9
 */

namespace PublishPress\Notifications\Workflow\Step\Receiver;

defined('ABSPATH') || exit;

use PublishPress\Notifications\Workflow\Step\Channel\Email as Email_Channel;

class Email_Address extends Simple_Checkbox implements Receiver_Interface
{
    const META_KEY = '_psppno_toemail';

    const META_LIST_KEY = '_psppno_toemaillist';

    const META_VALUE = 'email_address';

    /**
     * Register the direct email-address receiver.
     */
    public function __construct()
    {
        $this->name = 'email_address';
        $this->label = __('Email addresses', 'publishpress');
        $this->option_name = 'receiver_email_address_checkbox';

        parent::__construct();

        $this->view_name = 'workflow_receiver_email_field';
    }

    /**
     * Save validated direct recipient addresses.
     *
     * @param int      $id Workflow post ID.
     * @param \WP_Post $post Workflow post.
     *
     * @return void
     */
    public function save_metabox_data($id, $post)
    {
        if (! current_user_can('edit_post', $id)) {
            return;
        }

        parent::save_metabox_data($id, $post);

        $rawAddresses = '';
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in PP_Improved_Notifications::save_meta_boxes() before publishpress_notif_save_workflow_metadata fires.
        if (
            isset($_POST['publishpress_notif'])
            && is_array($_POST['publishpress_notif'])
            && isset($_POST['publishpress_notif']['receiver_email_address'])
        ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed only; Email_Channel::sanitize_email_list() sanitises the list below.
            $rawAddresses = wp_unslash($_POST['publishpress_notif']['receiver_email_address']);
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $addresses = Email_Channel::sanitize_email_list($rawAddresses);
        delete_post_meta($id, static::META_LIST_KEY);

        foreach ($addresses as $address) {
            add_post_meta($id, static::META_LIST_KEY, $address);
        }
    }

    /**
     * Add saved addresses to the receiver field.
     *
     * @param array $templateContext Template context.
     *
     * @return array
     */
    public function filter_workflow_metabox_context($templateContext)
    {
        $templateContext['name'] = 'publishpress_notif[receiver_email_address_checkbox]';
        $templateContext['id'] = 'publishpress_notif_email_address';
        $templateContext['value'] = static::META_VALUE;
        $templateContext['input_name'] = 'publishpress_notif[receiver_email_address]';
        $templateContext['input_id'] = 'publishpress_notif_email_address_list';
        $templateContext['addresses'] = implode(
            "\n",
            (array) $this->get_metadata(static::META_LIST_KEY)
        );

        return parent::filter_workflow_metabox_context($templateContext);
    }

    /**
     * Add direct email addresses to matching workflows.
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

        $addresses = Email_Channel::sanitize_email_list(
            get_post_meta($workflow->ID, static::META_LIST_KEY)
        );

        foreach ($addresses as $address) {
            $receivers[] = [
                'receiver' => $address,
                'channel' => 'email',
                'group' => static::META_VALUE,
            ];
        }

        /**
         * Filters receivers after direct email addresses are added.
         *
         * @param array    $receivers Workflow receivers.
         * @param \WP_Post $workflow Workflow post.
         * @param array    $args Event arguments.
         */
        return apply_filters(
            'publishpress_notifications_workflow_receiver_email_addresses',
            $receivers,
            $workflow,
            $args
        );
    }

    /**
     * Add direct addresses to the receiver list column.
     *
     * @param array $values Existing column values.
     * @param int   $postId Workflow post ID.
     *
     * @return array
     */
    public function filter_receivers_column_value($values, $postId)
    {
        if (! $this->is_selected($postId)) {
            return $values;
        }

        $count = count(get_post_meta($postId, static::META_LIST_KEY));
        if ($count > 0) {
            $values[] = sprintf(
                /* translators: %d: number of email addresses. */
                _n('%d Email Address', '%d Email Addresses', $count, 'publishpress'),
                $count
            );
        }

        return $values;
    }
}
