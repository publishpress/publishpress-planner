<?php
/**
 * @package     PublishPress\Notifications
 * @author      PublishPress <help@publishpress.com>
 * @copyright   Copyright (c) 2022 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       1.0.0
 */

namespace PublishPress\Notifications\Workflow\Step\Channel;

defined('ABSPATH') || exit;

use Exception;
use PublishPress\Notifications\Subscriptions\Manager as SubscriptionManager;
use PublishPress\Notifications\Workflow\Workflow;
use WP_Error;
use WP_Post;

class Email extends Base implements Channel_Interface
{
    const META_KEY_EMAIL = '_psppno_chnemail';

    const META_KEY_CUSTOM_SETTINGS = '_psppno_email_custom_settings';

    const META_KEY_FORMAT = '_psppno_email_format';

    const META_KEY_FROM_NAME = '_psppno_email_from_name';

    const META_KEY_FROM_EMAIL = '_psppno_email_from_email';

    const META_KEY_REPLY_TO_NAME = '_psppno_email_reply_to_name';

    const META_KEY_REPLY_TO_EMAIL = '_psppno_email_reply_to_email';

    const META_KEY_CC = '_psppno_email_cc';

    const META_KEY_BCC = '_psppno_email_bcc';

    const MAX_NAME_LENGTH = 200;

    const MAX_EMAIL_LENGTH = 254;

    const MAX_EMAIL_LIST_LENGTH = 5000;

    const MAX_COPY_RECIPIENTS = 100;

    const FORMAT_HTML = 'html';

    const FORMAT_PLAIN_TEXT = 'plain_text';

    private $emailFailures = [];

    private $copyHeadersApplied = [];

    /**
     * The constructor
     *
     * @throws Exception
     */
    public function __construct()
    {
        $this->name  = 'email';
        $this->label = __('Email', 'publishpress');
        $this->icon  = PUBLISHPRESS_URL . 'modules/improved-notifications/assets/img/icon-email.png';

        add_filter('publishpress_notif_error_log', [$this, 'filterErrorLog'], 10, 5);
        add_action('wp_mail_failed', [$this, 'emailFailed']);

        add_filter('publishpress_notifications_channel_icon_class', [$this, 'filterChannelIconClass']);
        add_filter('publishpress_notifications_receiver_address', [$this, 'filterReceiverAddress'], 10, 2);
        add_filter('publishpress_notifications_log_receiver_text', [$this, 'filterLogReceiverText'], 10, 2);

        parent::__construct();

        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
    }

    /**
     * Render notification-specific email settings.
     *
     * @param string $html Existing channel section markup.
     *
     * @return string
     */
    public function render_metabox_section($html)
    {
        global $post;

        if (! $post instanceof WP_Post) {
            return $html;
        }

        $context = static::get_workflow_email_settings($post->ID);
        $context['field_name'] = 'publishpress_notif[email_settings]';

        $html .= $this->get_service('view')->render('workflow_email_settings', $context);

        return $html;
    }

    /**
     * Load email-settings assets only on the Notification editor.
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
            'publishpress-notifications-email-settings',
            PUBLISHPRESS_URL . 'assets/css/admin-email-settings.css',
            [],
            PUBLISHPRESS_VERSION
        );
        wp_enqueue_script(
            'publishpress-notifications-email-settings',
            PUBLISHPRESS_URL . 'assets/js/admin-email-settings.js',
            ['jquery'],
            PUBLISHPRESS_VERSION,
            true
        );
    }

    /**
     * Save notification-specific email settings.
     *
     * The parent workflow metabox verifies the request nonce before this
     * method is called.
     *
     * @param int     $id Workflow post ID.
     * @param WP_Post $workflow Workflow post.
     */
    public function save_metabox_data($id, $workflow)
    {
        if (
            ! $workflow instanceof WP_Post
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $workflow->post_type
            || ! current_user_can('edit_post', $id)
        ) {
            return;
        }

        $settings = [];
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in PP_Improved_Notifications::save_meta_boxes() before publishpress_notif_save_workflow_metadata fires.
        if (
            isset($_POST['publishpress_notif'])
            && is_array($_POST['publishpress_notif'])
            && isset($_POST['publishpress_notif']['email_settings'])
            && is_array($_POST['publishpress_notif']['email_settings'])
        ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed only; each setting is sanitised below.
            $settings = wp_unslash($_POST['publishpress_notif']['email_settings']);
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $enabled = ! empty($settings['enabled']);
        update_post_meta($id, static::META_KEY_CUSTOM_SETTINGS, $enabled ? '1' : '0');

        if (! $enabled) {
            foreach (static::get_email_settings_meta_keys() as $metaKey) {
                delete_post_meta($id, $metaKey);
            }

            return;
        }

        $format = isset($settings['format'])
            ? static::normalize_email_format(sanitize_key($settings['format']))
            : static::FORMAT_HTML;
        $fromName = isset($settings['from_name'])
            ? static::limit_text(sanitize_text_field($settings['from_name']), static::MAX_NAME_LENGTH)
            : '';
        $fromEmail = isset($settings['from_email'])
            ? static::sanitize_email_or_shortcode($settings['from_email'])
            : '';
        $replyToName = isset($settings['reply_to_name'])
            ? static::limit_text(sanitize_text_field($settings['reply_to_name']), static::MAX_NAME_LENGTH)
            : '';
        $replyToEmail = isset($settings['reply_to_email'])
            ? static::sanitize_email_or_shortcode($settings['reply_to_email'])
            : '';
        $cc = static::sanitize_email_list(isset($settings['cc']) ? $settings['cc'] : '');
        $bcc = static::sanitize_email_list(isset($settings['bcc']) ? $settings['bcc'] : '');

        update_post_meta($id, static::META_KEY_FORMAT, $format);
        update_post_meta($id, static::META_KEY_FROM_NAME, $fromName);
        update_post_meta($id, static::META_KEY_FROM_EMAIL, $fromEmail);
        update_post_meta($id, static::META_KEY_REPLY_TO_NAME, $replyToName);
        update_post_meta($id, static::META_KEY_REPLY_TO_EMAIL, $replyToEmail);
        update_post_meta($id, static::META_KEY_CC, $cc);
        update_post_meta($id, static::META_KEY_BCC, $bcc);
    }

    /**
     * Check if this channel is selected and triggers the notification.
     *
     * @param Workflow $workflow
     * @param array $receiverData
     * @param array $content
     * @param string $channel
     * @param bool $async
     *
     * @throws Exception
     */
    public function action_send_notification($workflow, $receiverData, $content, $channel, $async)
    {
        if (empty($receiverData['receiver'])) {
            return;
        }

        // Make sure we unserialize the content when it comes from async notifications.
        if (is_string($content)) {
            $content = maybe_unserialize($content);
        }

        if (! is_array($content)) {
            do_action(
                'publishpress_notif_notification_sending',
                $workflow,
                $channel,
                $receiverData,
                '',
                '',
                new WP_Error(
                    'publishpress_notifications_invalid_email_content',
                    __('The email content is invalid.', 'publishpress'),
                    ['retryable' => false]
                ),
                $async
            );
            return;
        }

        $receiverSignature = wp_json_encode($receiverData['receiver']);
        if (false === $receiverSignature) {
            $receiverSignature = '';
        }

        $signature  = $this->get_notification_signature(
            $content,
            $channel . ':' . $receiverSignature
        );
        $controller = $this->get_service('workflows_controller');

        // Check if the notification was already sent
        if ($controller->is_notification_signature_registered($signature)) {
            return;
        }

        // Send the emails
        $emailAddress = $this->get_receiver_email($receiverData['receiver']);
        if (! is_email($emailAddress)) {
            do_action(
                'publishpress_notif_notification_sending',
                $workflow,
                $channel,
                $receiverData,
                isset($content['subject']) ? $content['subject'] : '',
                isset($content['body']) ? $content['body'] : '',
                new WP_Error(
                    'publishpress_notifications_invalid_email_receiver',
                    __('The recipient email address is invalid.', 'publishpress'),
                    ['retryable' => false]
                ),
                $async
            );
            return;
        }

        $action       = 'transition_post_status' === $workflow->event_args['event'] ? 'status-change' : 'comment';

        $content = static::prepare_email_content(
            $content,
            static::get_workflow_email_format($workflow->workflow_post->ID)
        );
        $subject = $content['subject'];
        $body = $content['body'];
        $includeCopyHeaders = $this->should_include_copy_headers($workflow);
        $messageHeaders = static::get_workflow_email_headers(
            $workflow->workflow_post->ID,
            $includeCopyHeaders
        );
        $messageHeaders = apply_filters(
            'publishpress_notifications_workflow_email_headers',
            $messageHeaders,
            $workflow,
            $receiverData,
            $async
        );

        // Copy recipients have not individually opted into these workflow emails.
        // Only add recipient-specific unsubscribe controls when there are no copies.
        $unsubscribeUrl = $includeCopyHeaders
            ? ''
            : SubscriptionManager::get_email_unsubscribe_url(
                $workflow->workflow_post->ID,
                $emailAddress,
                $receiverData
            );
        if ('' !== $unsubscribeUrl) {
            if (static::FORMAT_PLAIN_TEXT === static::get_workflow_email_format($workflow->workflow_post->ID)) {
                $body .= "\n\n" . sprintf(
                    /* translators: %s: email unsubscribe URL. */
                    __('Unsubscribe from this notification: %s', 'publishpress'),
                    $unsubscribeUrl
                );
            } else {
                $body .= '<p><a href="' . esc_url($unsubscribeUrl) . '">'
                    . esc_html__('Unsubscribe from this notification', 'publishpress')
                    . '</a></p>';
            }

            $messageHeaders[] = 'List-Unsubscribe: <' . esc_url_raw($unsubscribeUrl) . '>';
            $messageHeaders[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
        }

        $attachments = [];
        if ($action === 'comment'
            && isset($workflow->event_args['event'])
            && $workflow->event_args['event'] === 'editorial_comment'
        ) {
            $comment_files = get_comment_meta($workflow->event_args['params']['comment_id'], '_pp_editorial_comment_files', true);
            if (!empty($comment_files)) {
                $comment_files = explode(" ", $comment_files);
                $comment_files = array_filter($comment_files);
                foreach ($comment_files as $comment_file_id) {
                    $media_file = wp_get_attachment_url($comment_file_id);
                    if (!is_wp_error($media_file) && !empty($media_file)) {
                        $attachments[] = $media_file;
                    }
                }
            }
        }

        // Call the legacy notification module
        // Split the name and email, if set.
        $separatorPos = strpos($emailAddress, '/');
        if ($separatorPos > 0) {
            $emailAddress = substr($emailAddress, $separatorPos + 1, strlen($emailAddress));
        }

        $deliveryResult = $this->get_service('publishpress')->notifications->send_email(
            $action,
            $workflow->event_args,
            $subject,
            $body,
            $messageHeaders,
            $emailAddress,
            $attachments
        );

        /**
         * @param Workflow $workflow
         * @param string $channel
         * @param array $receiverData
         * @param string $subject
         * @param string $body
         * @param bool $deliveryResult
         * @param bool $async
         */
        $receiverDeliveryResult = isset($deliveryResult[$emailAddress])
            ? $deliveryResult[$emailAddress]
            : new WP_Error(
                'publishpress_notifications_missing_email_result',
                __('The email provider did not return a delivery result.', 'publishpress'),
                ['retryable' => true]
            );

        do_action(
            'publishpress_notif_notification_sending',
            $workflow,
            $channel,
            $receiverData,
            $subject,
            $body,
            $receiverDeliveryResult,
            $async
        );

        if (true === $receiverDeliveryResult) {
            $controller->register_notification_signature($signature);
        }
    }

    /**
     * Apply the same final formatting used for production email delivery.
     *
     * Preview and test delivery call this method so their output cannot drift
     * from the live email channel.
     *
     * @param array  $content Notification subject and body.
     * @param string $format Email format.
     *
     * @return array
     */
    public static function prepare_email_content($content, $format = self::FORMAT_HTML)
    {
        $subject = isset($content['subject']) ? html_entity_decode($content['subject']) : '';
        $body = isset($content['body']) ? $content['body'] : '';

        if (static::FORMAT_PLAIN_TEXT !== $format) {
            $body = wpautop($body);
        }

        $body = apply_filters('publishpress_notifications_the_content', $body);
        $body = str_replace(']]>', ']]&gt;', $body);

        // Fix double http:// or https:// in URLs (e.g., href="http://http://example.com").
        $body = preg_replace('#(https?://)+(https?://)#i', '$2', $body);

        if (static::FORMAT_PLAIN_TEXT === $format) {
            $body = preg_replace('#<\s*br\s*/?\s*>#i', "\n", $body);
            $body = preg_replace(
                '#</\s*(p|div|h[1-6]|li|tr|blockquote)\s*>#i',
                "\n",
                $body
            );
            $body = wp_strip_all_tags($body);
            $charset = get_bloginfo('charset');
            $body = html_entity_decode($body, ENT_QUOTES, $charset ?: 'UTF-8');
            $body = preg_replace("/[ \t]+\n/", "\n", $body);
            $body = preg_replace("/\n{3,}/", "\n\n", $body);
        }

        return [
            'subject' => $subject,
            'body' => $body,
        ];
    }

    /**
     * Return saved email settings for a workflow.
     *
     * @param int $workflowId Workflow post ID.
     *
     * @return array
     */
    public static function get_workflow_email_settings($workflowId)
    {
        $cc = get_post_meta($workflowId, static::META_KEY_CC, true);
        $bcc = get_post_meta($workflowId, static::META_KEY_BCC, true);

        $settings = [
            'enabled' => '1' === (string) get_post_meta(
                $workflowId,
                static::META_KEY_CUSTOM_SETTINGS,
                true
            ),
            'format' => static::normalize_email_format(
                get_post_meta($workflowId, static::META_KEY_FORMAT, true)
            ),
            'from_name' => (string) get_post_meta($workflowId, static::META_KEY_FROM_NAME, true),
            'from_email' => (string) get_post_meta($workflowId, static::META_KEY_FROM_EMAIL, true),
            'reply_to_name' => (string) get_post_meta(
                $workflowId,
                static::META_KEY_REPLY_TO_NAME,
                true
            ),
            'reply_to_email' => (string) get_post_meta(
                $workflowId,
                static::META_KEY_REPLY_TO_EMAIL,
                true
            ),
            'cc' => is_array($cc) ? array_values($cc) : static::sanitize_email_list($cc),
            'bcc' => is_array($bcc) ? array_values($bcc) : static::sanitize_email_list($bcc),
        ];

        /**
         * Filters notification-specific email settings.
         *
         * @param array $settings Workflow email settings.
         * @param int   $workflowId Workflow post ID.
         */
        return apply_filters(
            'publishpress_notifications_workflow_email_settings',
            $settings,
            $workflowId
        );
    }

    /**
     * Build safe wp_mail() headers for a workflow.
     *
     * @param int  $workflowId Workflow post ID.
     * @param bool $includeCopies Whether CC and BCC recipients should be included.
     *
     * @return array
     */
    public static function get_workflow_email_headers($workflowId, $includeCopies = true)
    {
        $settings = static::get_workflow_email_settings($workflowId);
        if (empty($settings['enabled'])) {
            return [];
        }

        $defaultSender = static::get_default_sender();
        $fromName = static::limit_text(
            sanitize_text_field(static::render_header_shortcodes($settings['from_name'])),
            static::MAX_NAME_LENGTH
        );
        $fromEmail = sanitize_email(
            static::render_header_shortcodes($settings['from_email'])
        );

        if ('' === $fromName) {
            $fromName = $defaultSender['name'];
        }
        if (! is_email($fromEmail)) {
            $fromEmail = $defaultSender['email'];
        }

        $format = isset($settings['format'])
            ? static::normalize_email_format($settings['format'])
            : static::FORMAT_HTML;
        $headers = [];
        $headers[] = static::FORMAT_PLAIN_TEXT === $format
            ? 'Content-Type: text/plain; charset=UTF-8'
            : 'Content-Type: text/html; charset=UTF-8';

        if (is_email($fromEmail)) {
            $headers[] = 'From: ' . static::format_email_address($fromName, $fromEmail);
        }

        $replyToEmail = sanitize_email(
            static::render_header_shortcodes($settings['reply_to_email'])
        );
        if (is_email($replyToEmail)) {
            $replyToName = static::limit_text(
                sanitize_text_field(
                    static::render_header_shortcodes($settings['reply_to_name'])
                ),
                static::MAX_NAME_LENGTH
            );
            $headers[] = 'Reply-To: ' . static::format_email_address(
                $replyToName,
                $replyToEmail
            );
        }

        if ($includeCopies) {
            $cc = static::sanitize_email_list($settings['cc']);
            $bcc = static::sanitize_email_list($settings['bcc']);

            if (! empty($cc)) {
                $headers[] = 'Cc: ' . implode(', ', $cc);
            }
            if (! empty($bcc)) {
                $headers[] = 'Bcc: ' . implode(', ', $bcc);
            }
        }

        return $headers;
    }

    /**
     * Preserve a custom-field shortcode in an email setting until delivery.
     *
     * @param mixed $value Email address or shortcode template.
     *
     * @return string
     */
    private static function sanitize_email_or_shortcode($value)
    {
        $value = static::limit_text(
            sanitize_text_field((string) $value),
            static::MAX_EMAIL_LENGTH
        );

        if (false !== strpos($value, '[psppno_custom_field')) {
            return $value;
        }

        return sanitize_email($value);
    }

    /**
     * Render supported shortcodes when the delivery workflow registered them.
     *
     * @param mixed $value Header setting.
     *
     * @return string
     */
    private static function render_header_shortcodes($value)
    {
        $value = is_scalar($value) ? (string) $value : '';
        if (
            false === strpos($value, '[psppno_custom_field')
            || ! shortcode_exists('psppno_custom_field')
        ) {
            return $value;
        }

        return do_shortcode($value);
    }

    /**
     * Return display-ready values from an email-header array.
     *
     * @param array|string $headers Email headers.
     *
     * @return array
     */
    public static function summarize_email_headers($headers)
    {
        if (is_string($headers)) {
            $headers = preg_split('/\r\n|\r|\n/', $headers);
        }

        $summary = [
            'content_type' => '',
            'from' => '',
            'reply_to' => '',
            'cc' => '',
            'bcc' => '',
        ];

        foreach ((array) $headers as $header) {
            if (! is_string($header) || false === strpos($header, ':')) {
                continue;
            }

            list($name, $value) = array_map('trim', explode(':', $header, 2));
            $key = strtolower(str_replace('-', '_', $name));
            if (! array_key_exists($key, $summary) || '' === $value) {
                continue;
            }

            $summary[$key] = '' === $summary[$key]
                ? $value
                : $summary[$key] . ', ' . $value;
        }

        return $summary;
    }

    /**
     * Sanitize a comma, semicolon, or line-separated list of addresses.
     *
     * @param mixed $value Raw email list.
     *
     * @return array
     */
    public static function sanitize_email_list($value)
    {
        if (is_array($value)) {
            $value = implode("\n", $value);
        }

        $value = static::limit_text(
            sanitize_textarea_field((string) $value),
            static::MAX_EMAIL_LIST_LENGTH
        );
        $addresses = preg_split('/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
        $sanitized = [];

        foreach ((array) $addresses as $address) {
            $email = static::limit_text(sanitize_email($address), static::MAX_EMAIL_LENGTH);
            if (is_email($email)) {
                $sanitized[$email] = $email;
            }

            if (count($sanitized) >= static::MAX_COPY_RECIPIENTS) {
                break;
            }
        }

        return array_values($sanitized);
    }

    /**
     * Limit a sanitized string without breaking multibyte characters.
     *
     * @param string $value Sanitized value.
     * @param int    $length Maximum number of characters.
     *
     * @return string
     */
    private static function limit_text($value, $length)
    {
        if (function_exists('mb_substr')) {
            return mb_substr((string) $value, 0, $length);
        }

        return substr((string) $value, 0, $length);
    }

    /**
     * Return all custom email setting metadata keys.
     *
     * @return array
     */
    private static function get_email_settings_meta_keys()
    {
        return [
            static::META_KEY_FORMAT,
            static::META_KEY_FROM_NAME,
            static::META_KEY_FROM_EMAIL,
            static::META_KEY_REPLY_TO_NAME,
            static::META_KEY_REPLY_TO_EMAIL,
            static::META_KEY_CC,
            static::META_KEY_BCC,
        ];
    }

    /**
     * Return the selected format, defaulting to the existing HTML behavior.
     *
     * @param int $workflowId Workflow post ID.
     *
     * @return string
     */
    public static function get_workflow_email_format($workflowId)
    {
        $settings = static::get_workflow_email_settings($workflowId);

        return ! empty($settings['enabled'])
            ? static::normalize_email_format($settings['format'])
            : static::FORMAT_HTML;
    }

    /**
     * Normalize a saved email format.
     *
     * @param mixed $format Saved format.
     *
     * @return string
     */
    private static function normalize_email_format($format)
    {
        return static::FORMAT_PLAIN_TEXT === $format
            ? static::FORMAT_PLAIN_TEXT
            : static::FORMAT_HTML;
    }

    /**
     * Return the site-wide sender used by the existing email channel.
     *
     * @return array
     */
    private static function get_default_sender()
    {
        $sender = [
            'name' => sanitize_text_field(get_bloginfo('name')),
            'email' => sanitize_email(get_option('admin_email')),
        ];

        global $publishpress;
        if (
            isset($publishpress->notifications)
            && method_exists($publishpress->notifications, 'get_email_from')
        ) {
            $configuredSender = $publishpress->notifications->get_email_from();
            if (is_array($configuredSender)) {
                if (! empty($configuredSender['name'])) {
                    $sender['name'] = static::limit_text(
                        sanitize_text_field($configuredSender['name']),
                        static::MAX_NAME_LENGTH
                    );
                }
                if (
                    ! empty($configuredSender['email'])
                    && is_email($configuredSender['email'])
                ) {
                    $sender['email'] = sanitize_email($configuredSender['email']);
                }
            }
        }

        return $sender;
    }

    /**
     * Safely format a mailbox for an email header.
     *
     * @param string $name Display name.
     * @param string $email Email address.
     *
     * @return string
     */
    private static function format_email_address($name, $email)
    {
        $name = trim(str_replace(['<', '>'], '', (string) $name));

        return '' !== $name
            ? sprintf('%s <%s>', $name, $email)
            : $email;
    }

    /**
     * Include configured copy recipients only on the first primary email.
     *
     * @param Workflow $workflow Workflow being delivered.
     *
     * @return bool
     */
    private function should_include_copy_headers($workflow)
    {
        if (
            ! empty($workflow->event_args['delivery_context']['type'])
            && 'digest' === $workflow->event_args['delivery_context']['type']
        ) {
            return false;
        }

        $settings = static::get_workflow_email_settings($workflow->workflow_post->ID);
        if (empty($settings['enabled']) || (empty($settings['cc']) && empty($settings['bcc']))) {
            return false;
        }

        $key = $workflow->workflow_post->ID . ':' . md5(maybe_serialize($workflow->event_args));
        if (isset($this->copyHeadersApplied[$key])) {
            return false;
        }

        $this->copyHeadersApplied[$key] = true;

        return true;
    }

    /**
     * Returns a list of the receivers' emails
     *
     * @param array $receiver
     *
     * @return string
     */
    protected function get_receiver_email($receiver)
    {
        if (!empty($receiver)) {
            // Check if we have the user ID or an email address
            if (is_numeric($receiver)) {
                $data = $this->get_user_data($receiver);
                $receiver = $data instanceof \WP_User
                    ? $data->user_email
                    : '';
            }
        }

        return sanitize_email($receiver);
    }

    /**
     * Filter the receivers organizing it by channel. Each channel get the list of receivers
     * and return
     *
     * @param array $receivers
     * @param WP_Post $workflow_post
     * @param array $event_args
     *
     * @return array
     */
    public function filter_receivers($receivers, $workflow_post, $event_args)
    {
        return $receivers;
    }

    /**
     * @param WP_Error $error
     */
    public function emailFailed($error)
    {
        if (isset($error->error_data['wp_mail_failed'])) {
            $emailData  = $error->error_data['wp_mail_failed'];
            $recipients = $emailData['to'];

            foreach ($recipients as $email) {
                if (is_object($email) && method_exists($email, 'getEmail')) {
                    $email = $email->getEmail();
                } elseif (is_object($email) && isset($email->email)) {
                    $email = $email->email;
                } elseif (is_array($email) && isset($email['email'])) {
                    $email = $email['email'];
                }

                $hash = $this->getEmailErrorHash($email, $emailData['subject'], $emailData['message']);

                $this->emailFailures[$hash] = $error->get_error_message();
            }
        }
    }

    /**
     * @param $receiver
     * @param $subject
     * @param $body
     *
     * @return string
     */
    private function getEmailErrorHash($receiver, $subject, $body)
    {
        $receiver = is_array($receiver) ? json_encode($receiver) : (string) $receiver;
        $subject  = is_array($subject) ? json_encode($subject) : (string) $subject;
        $body     = is_array($body) ? json_encode($body) : (string) $body;

        return md5(sprintf('%s:%s:%s', $receiver, $subject, $body));
    }

    /**
     * @param $result
     * @param $receiver
     * @param $subject
     * @param $body
     *
     * @return string
     */
    public function filterErrorLog($error, $result, $receiver, $subject, $body)
    {
        $hash = $this->getEmailErrorHash($receiver, $subject, $body);

        if (isset($this->emailFailures[$hash])) {
            $error = $this->emailFailures[$hash];
        }

        return $error;
    }

    public function filterChannelIconClass($channel)
    {
        if ($channel === 'email') {
            return 'dashicons dashicons-email';
        }

        return $channel;
    }

    public function filterReceiverAddress($receiverAddress, $channel)
    {
        if ('email' === $channel) {
            $receiverAddress = $this->get_receiver_email($receiverAddress);
        }

        return $receiverAddress;
    }

    public function filterLogReceiverText($receiverText, $receiverData)
    {
        if (!isset($receiverData['channel']) || $receiverData['channel'] !== $this->name || !isset($receiverData['receiver'])) {
            return $receiverText;
        }

        if (is_numeric($receiverData['receiver'])) {
            $user = get_user_by('ID', $receiverData['receiver']);

            if (!is_object($user)) {
                return $receiverText;
            }

            $receiverText = esc_html($user->user_nicename);
            $receiverText .= sprintf(
                '<span class="user-details muted">(user_id:%d, email:%s)</span>',
                (int) $user->ID,
                esc_html($user->user_email)
            );
        }

        return $receiverText;
    }
}
