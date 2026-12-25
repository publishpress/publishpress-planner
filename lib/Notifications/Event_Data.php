<?php
/**
 * Normalizes registered event data for shortcodes, previews, and logs.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications;

defined('ABSPATH') || exit;

class Event_Data
{
    /**
     * Return one display-safe field from registered event arguments.
     *
     * @param array<string, mixed> $eventArgs Event arguments.
     * @param string               $group Object group.
     * @param string               $field Requested field.
     *
     * @return string
     */
    public static function get_field($eventArgs, $group, $field)
    {
        $params = isset($eventArgs['params']) && is_array($eventArgs['params'])
            ? $eventArgs['params']
            : [];
        $group = sanitize_key($group);
        $field = sanitize_key($field);

        if ('event' === $group && 'name' === $field) {
            if (empty($eventArgs['event'])) {
                return '';
            }

            return (string) apply_filters(
                'publishpress_notifications_event_label',
                $eventArgs['event'],
                $eventArgs['event']
            );
        }

        $map = self::get_field_map();
        $key = isset($map[$group][$field]) ? $map[$group][$field] : '';
        if ($key && array_key_exists($key, $params)) {
            return self::normalize($params[$key]);
        }

        $prefixedKey = $group . '_' . $field;
        if (array_key_exists($prefixedKey, $params)) {
            return self::normalize($params[$prefixedKey]);
        }
        if (array_key_exists($field, $params)) {
            return self::normalize($params[$field]);
        }

        return self::get_runtime_field($params, $group, $field);
    }

    /**
     * Return a label, type, ID, and edit URL for notification logs.
     *
     * @param array<string, mixed> $eventArgs Event arguments.
     * @param int                  $postId Logged post ID.
     *
     * @return array<string, mixed>
     */
    public static function get_summary($eventArgs, $postId = 0)
    {
        $post = $postId ? get_post($postId) : null;
        if ($post instanceof \WP_Post) {
            $postType = get_post_type_object($post->post_type);

            return [
                'label' => $post->post_title
                    ? $post->post_title
                    : sprintf(
                        /* translators: %d: Content ID. */
                        __('Content #%d', 'publishpress'),
                        $post->ID
                    ),
                'type' => $postType ? $postType->labels->singular_name : $post->post_type,
                'id' => (int) $post->ID,
                'url' => get_edit_post_link($post->ID, ''),
            ];
        }

        $params = isset($eventArgs['params']) && is_array($eventArgs['params'])
            ? $eventArgs['params']
            : [];
        $objectType = isset($params['object_type'])
            ? sanitize_key($params['object_type'])
            : __('System event', 'publishpress');
        $objectId = isset($params['object_id']) ? absint($params['object_id']) : 0;
        $label = isset($params['object_label']) && is_scalar($params['object_label'])
            ? (string) $params['object_label']
            : '';

        if ('' === $label) {
            $label = isset($eventArgs['event'])
                ? apply_filters(
                    'publishpress_notifications_event_label',
                    $eventArgs['event'],
                    $eventArgs['event']
                )
                : __('System event', 'publishpress');
        }

        return [
            'label' => $label,
            'type' => self::get_object_type_label($objectType),
            'id' => $objectId,
            'url' => self::get_object_edit_url($objectType, $objectId, $params),
        ];
    }

    /**
     * Return parameter mappings for each shortcode family.
     *
     * @return array<string, array<string, string>>
     */
    private static function get_field_map()
    {
        return [
            'event' => [
                'object_id' => 'object_id',
                'object_type' => 'object_type',
                'object_label' => 'object_label',
                'old_status' => 'old_status',
                'new_status' => 'new_status',
                'datetime' => 'event_datetime',
            ],
            'media' => [
                'id' => 'media_id',
                'title' => 'media_title',
                'filename' => 'media_filename',
                'url' => 'media_url',
                'mime_type' => 'media_mime_type',
                'file_size' => 'media_file_size',
                'width' => 'media_width',
                'height' => 'media_height',
                'caption' => 'media_caption',
                'description' => 'media_description',
                'alt_text' => 'media_alt_text',
                'edit_link' => 'media_edit_link',
            ],
            'term' => [
                'id' => 'term_id',
                'name' => 'term_name',
                'slug' => 'term_slug',
                'taxonomy' => 'taxonomy',
                'taxonomy_label' => 'taxonomy_label',
                'description' => 'term_description',
                'parent_id' => 'term_parent_id',
                'permalink' => 'term_permalink',
                'edit_link' => 'term_edit_link',
            ],
            'site' => [
                'id' => 'site_id',
                'name' => 'site_name',
                'url' => 'site_url',
                'domain' => 'site_domain',
                'path' => 'site_path',
                'network_id' => 'network_id',
                'role' => 'site_role',
            ],
            'user' => [
                'id' => 'affected_user_id',
                'login' => 'affected_user_login',
                'email' => 'affected_user_email',
                'display_name' => 'affected_user_display_name',
                'roles' => 'affected_user_roles',
                'old_roles' => 'old_roles',
                'new_role' => 'new_role',
                'attempted_login' => 'attempted_login',
                'ip_address' => 'ip_address',
                'failure_codes' => 'failure_codes',
                'password_event' => 'password_event',
                'datetime' => 'event_datetime',
            ],
            'update' => [
                'component_type' => 'update_component_type',
                'name' => 'update_name',
                'slug' => 'update_slug',
                'file' => 'update_file',
                'old_version' => 'update_old_version',
                'new_version' => 'update_new_version',
                'action' => 'update_action',
                'datetime' => 'event_datetime',
            ],
            'order' => [
                'id' => 'order_id',
                'number' => 'order_number',
                'status' => 'order_status',
                'old_status' => 'old_status',
                'new_status' => 'new_status',
                'total' => 'order_total',
                'currency' => 'order_currency',
                'customer_id' => 'customer_id',
                'transaction_id' => 'transaction_id',
                'refund_id' => 'refund_id',
                'refund_amount' => 'refund_amount',
                'refund_reason' => 'refund_reason',
                'note' => 'order_note',
            ],
            'cart_subscription' => [
                'id' => 'cart_subscription_id',
                'gateway_id' => 'cart_subscription_gateway_id',
                'status' => 'cart_subscription_status',
                'amount' => 'cart_subscription_amount',
                'currency' => 'cart_subscription_currency',
                'payment_method' => 'cart_subscription_payment_method',
                'product_id' => 'cart_subscription_product_id',
                'product_name' => 'cart_subscription_product_name',
                'customer_name' => 'cart_subscription_customer_name',
                'customer_email' => 'cart_subscription_customer_email',
                'next_bill_date' => 'cart_subscription_next_bill_date',
                'end_date' => 'cart_subscription_end_date',
                'cancel_date' => 'cart_subscription_cancel_date',
                'edit_link' => 'cart_subscription_edit_link',
            ],
            'customer' => [
                'id' => 'customer_id',
                'first_name' => 'customer_first_name',
                'last_name' => 'customer_last_name',
                'email' => 'customer_email',
                'display_name' => 'affected_user_display_name',
                'login' => 'affected_user_login',
            ],
            'product' => [
                'id' => 'product_id',
                'name' => 'product_name',
                'sku' => 'product_sku',
                'type' => 'product_type',
                'status' => 'product_status',
                'stock_quantity' => 'stock_quantity',
                'stock_status' => 'stock_status',
                'backorder_quantity' => 'backorder_quantity',
                'order_id' => 'order_id',
            ],
            'coupon' => [
                'id' => 'coupon_id',
                'code' => 'coupon_code',
                'amount' => 'coupon_amount',
                'discount_type' => 'coupon_discount_type',
            ],
            'review' => [
                'id' => 'review_id',
                'rating' => 'review_rating',
                'status' => 'review_status',
            ],
        ];
    }

    /**
     * Resolve fields that are best read from the current object.
     *
     * @param array<string, mixed> $params Event parameters.
     * @param string               $group Object group.
     * @param string               $field Requested field.
     *
     * @return string
     */
    private static function get_runtime_field($params, $group, $field)
    {
        if ('media' === $group) {
            return self::get_media_field($params, $field);
        }
        if ('term' === $group) {
            return self::get_term_field($params, $field);
        }
        if ('user' === $group || 'customer' === $group) {
            return self::get_user_field($params, $group, $field);
        }
        if ('order' === $group) {
            return self::get_order_field($params, $field);
        }
        if ('product' === $group) {
            return self::get_product_field($params, $field);
        }
        if ('coupon' === $group) {
            return self::get_coupon_field($params, $field);
        }
        if ('review' === $group) {
            return self::get_review_field($params, $field);
        }

        return '';
    }

    /**
     * @param array<string, mixed> $params Event parameters.
     * @param string               $field Requested field.
     *
     * @return string
     */
    private static function get_media_field($params, $field)
    {
        $attachmentId = isset($params['media_id'])
            ? absint($params['media_id'])
            : (isset($params['post_id']) ? absint($params['post_id']) : 0);
        $post = $attachmentId ? get_post($attachmentId) : null;
        if (! $post instanceof \WP_Post) {
            return '';
        }

        $metadata = wp_get_attachment_metadata($attachmentId);
        $filePath = get_attached_file($attachmentId);
        $values = [
            'title' => $post->post_title,
            'filename' => $filePath ? wp_basename($filePath) : '',
            'url' => wp_get_attachment_url($attachmentId),
            'mime_type' => $post->post_mime_type,
            'caption' => $post->post_excerpt,
            'description' => $post->post_content,
            'alt_text' => get_post_meta($attachmentId, '_wp_attachment_image_alt', true),
            'file_size' => $filePath && file_exists($filePath)
                ? size_format(filesize($filePath))
                : '',
            'width' => is_array($metadata) && isset($metadata['width'])
                ? $metadata['width']
                : '',
            'height' => is_array($metadata) && isset($metadata['height'])
                ? $metadata['height']
                : '',
            'edit_link' => get_edit_post_link($attachmentId, ''),
        ];

        return isset($values[$field]) ? self::normalize($values[$field]) : '';
    }

    /**
     * @param array<string, mixed> $params Event parameters.
     * @param string               $field Requested field.
     *
     * @return string
     */
    private static function get_term_field($params, $field)
    {
        $termId = isset($params['term_id']) ? absint($params['term_id']) : 0;
        $taxonomy = isset($params['taxonomy']) ? sanitize_key($params['taxonomy']) : '';
        $term = $termId ? get_term($termId, $taxonomy) : null;
        if (! $term instanceof \WP_Term) {
            return '';
        }

        $termLink = get_term_link($term);
        $values = [
            'description' => $term->description,
            'parent_id' => $term->parent,
            'permalink' => is_wp_error($termLink) ? '' : $termLink,
            'edit_link' => get_edit_term_link($termId, $taxonomy),
        ];

        return isset($values[$field]) ? self::normalize($values[$field]) : '';
    }

    /**
     * @param array<string, mixed> $params Event parameters.
     * @param string               $group Object group.
     * @param string               $field Requested field.
     *
     * @return string
     */
    private static function get_user_field($params, $group, $field)
    {
        $idKey = 'customer' === $group ? 'customer_id' : 'affected_user_id';
        $userId = isset($params[$idKey]) ? absint($params[$idKey]) : 0;
        $user = $userId ? get_userdata($userId) : null;
        if (! $user instanceof \WP_User) {
            return '';
        }

        $values = [
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'url' => $user->user_url,
            'edit_link' => get_edit_user_link($userId),
        ];

        return isset($values[$field]) ? self::normalize($values[$field]) : '';
    }

    /**
     * @param array<string, mixed> $params Event parameters.
     * @param string               $field Requested field.
     *
     * @return string
     */
    private static function get_order_field($params, $field)
    {
        if (! function_exists('wc_get_order')) {
            return '';
        }

        $orderId = isset($params['order_id']) ? absint($params['order_id']) : 0;
        $order = $orderId ? wc_get_order($orderId) : false;
        if (! $order) {
            return '';
        }

        $values = [
            'payment_method' => $order->get_payment_method_title(),
            'billing_name' => $order->get_formatted_billing_full_name(),
            'billing_email' => $order->get_billing_email(),
            'billing_phone' => $order->get_billing_phone(),
            'item_count' => $order->get_item_count(),
            'view_url' => $order->get_view_order_url(),
            'edit_link' => is_callable([$order, 'get_edit_order_url'])
                ? $order->get_edit_order_url()
                : admin_url('post.php?post=' . $orderId . '&action=edit'),
        ];

        return isset($values[$field]) ? self::normalize($values[$field]) : '';
    }

    /**
     * @param array<string, mixed> $params Event parameters.
     * @param string               $field Requested field.
     *
     * @return string
     */
    private static function get_product_field($params, $field)
    {
        if (! function_exists('wc_get_product')) {
            return '';
        }

        $productId = isset($params['product_id']) ? absint($params['product_id']) : 0;
        $product = $productId ? wc_get_product($productId) : false;
        if (! $product) {
            return '';
        }

        $values = [
            'price' => $product->get_price(),
            'regular_price' => $product->get_regular_price(),
            'sale_price' => $product->get_sale_price(),
            'permalink' => $product->get_permalink(),
            'edit_link' => get_edit_post_link($productId, ''),
        ];

        return isset($values[$field]) ? self::normalize($values[$field]) : '';
    }

    /**
     * @param array<string, mixed> $params Event parameters.
     * @param string               $field Requested field.
     *
     * @return string
     */
    private static function get_coupon_field($params, $field)
    {
        if (! class_exists('WC_Coupon')) {
            return '';
        }

        $couponId = isset($params['coupon_id']) ? absint($params['coupon_id']) : 0;
        try {
            $coupon = $couponId ? new \WC_Coupon($couponId) : null;
        } catch (\Exception $exception) {
            $coupon = null;
        }
        if (! $coupon || ! $coupon->get_id()) {
            return '';
        }

        $expiry = $coupon->get_date_expires();
        $values = [
            'description' => $coupon->get_description(),
            'usage_count' => $coupon->get_usage_count(),
            'usage_limit' => $coupon->get_usage_limit(),
            'expiry_date' => $expiry ? $expiry->date_i18n(get_option('date_format')) : '',
            'edit_link' => get_edit_post_link($couponId, ''),
        ];

        return isset($values[$field]) ? self::normalize($values[$field]) : '';
    }

    /**
     * @param array<string, mixed> $params Event parameters.
     * @param string               $field Requested field.
     *
     * @return string
     */
    private static function get_review_field($params, $field)
    {
        $reviewId = isset($params['review_id']) ? absint($params['review_id']) : 0;
        $comment = $reviewId ? get_comment($reviewId) : null;
        if (! $comment instanceof \WP_Comment) {
            return '';
        }

        $values = [
            'content' => $comment->comment_content,
            'author' => $comment->comment_author,
            'author_email' => $comment->comment_author_email,
            'date' => get_comment_date('', $comment),
            'permalink' => get_comment_link($comment),
            'edit_link' => admin_url('comment.php?action=editcomment&c=' . $reviewId),
        ];

        return isset($values[$field]) ? self::normalize($values[$field]) : '';
    }

    /**
     * Return a human-readable object type.
     *
     * @param string $objectType Object type.
     *
     * @return string
     */
    private static function get_object_type_label($objectType)
    {
        $labels = [
            'media' => __('Media', 'publishpress'),
            'term' => __('Term', 'publishpress'),
            'site' => __('Network site', 'publishpress'),
            'user' => __('User', 'publishpress'),
            'system_update' => __('System update', 'publishpress'),
            'order' => __('Order', 'publishpress'),
            'cart_subscription' => __(
                'PublishPress Cart subscription',
                'publishpress'
            ),
            'customer' => __('WooCommerce customer', 'publishpress'),
            'product' => __('WooCommerce product', 'publishpress'),
            'coupon' => __('WooCommerce coupon', 'publishpress'),
            'review' => __('WooCommerce review', 'publishpress'),
        ];

        return isset($labels[$objectType])
            ? $labels[$objectType]
            : ucwords(str_replace('_', ' ', $objectType));
    }

    /**
     * Return an administrative URL for an event object.
     *
     * @param string               $objectType Object type.
     * @param int                  $objectId Object ID.
     * @param array<string, mixed> $params Event parameters.
     *
     * @return string
     */
    private static function get_object_edit_url($objectType, $objectId, $params)
    {
        if (! $objectId) {
            return '';
        }
        if ('site' === $objectType && is_multisite()) {
            return network_admin_url('site-info.php?id=' . $objectId);
        }
        if (in_array($objectType, ['user', 'customer'], true)) {
            return get_edit_user_link($objectId);
        }
        if ('term' === $objectType && ! empty($params['taxonomy'])) {
            return get_edit_term_link($objectId, sanitize_key($params['taxonomy']));
        }
        if ('order' === $objectType && function_exists('wc_get_order')) {
            $order = wc_get_order($objectId);
            if ($order && is_callable([$order, 'get_edit_order_url'])) {
                return $order->get_edit_order_url();
            }
        }
        if (
            'order' === $objectType
            && ! empty($params['order_edit_link'])
            && is_scalar($params['order_edit_link'])
        ) {
            return (string) $params['order_edit_link'];
        }
        if (
            'cart_subscription' === $objectType
            && ! empty($params['cart_subscription_edit_link'])
            && is_scalar($params['cart_subscription_edit_link'])
        ) {
            return (string) $params['cart_subscription_edit_link'];
        }
        if (
            in_array(
                $objectType,
                ['media', 'order', 'cart_subscription', 'product', 'coupon'],
                true
            )
        ) {
            return get_edit_post_link($objectId, '');
        }
        if ('review' === $objectType) {
            return admin_url('comment.php?action=editcomment&c=' . $objectId);
        }

        return '';
    }

    /**
     * Normalize a shortcode value to text.
     *
     * @param mixed $value Value.
     *
     * @return string
     */
    private static function normalize($value)
    {
        if (is_bool($value)) {
            return $value ? __('Yes', 'publishpress') : '';
        }
        if (is_scalar($value)) {
            return (string) $value;
        }
        if (is_array($value)) {
            return implode(', ', array_map([__CLASS__, 'normalize'], $value));
        }

        return '';
    }
}
