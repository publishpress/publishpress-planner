<?php
/**
 * PublishPress Cart event data helpers.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Integrations;

defined('ABSPATH') || exit;

final class PublishPress_Cart
{
    const EVENT_PREFIX = 'publishpress_cart_';

    /**
     * Whether PublishPress Cart is available in this request.
     *
     * @return bool
     */
    public static function is_active()
    {
        $active = defined('PPCART_VERSION')
            || class_exists('PPCart_Order')
            || function_exists('ppcart_live_post_type');

        /**
         * Filters whether the PublishPress Cart notification integration is active.
         *
         * @param bool $active Whether PublishPress Cart is available.
         */
        return (bool) apply_filters(
            'publishpress_notifications_is_publishpress_cart_active',
            $active
        );
    }

    /**
     * Whether an event belongs to the PublishPress Cart integration.
     *
     * @param string $event Event name.
     *
     * @return bool
     */
    public static function is_event($event)
    {
        return 0 === strpos((string) $event, self::EVENT_PREFIX);
    }

    /**
     * Map a Cart status transition to a registered notification event.
     *
     * @param string $status Status emitted by Cart.
     * @param string $eventType Cart event type: order, subscription, or renewal.
     *
     * @return string
     */
    public static function event_for_status($status, $eventType)
    {
        $status = sanitize_key((string) $status);
        $eventType = sanitize_key((string) $eventType);

        $maps = [
            'order' => [
                'pending' => 'publishpress_cart_order_pending',
                'pending-payment' => 'publishpress_cart_order_pending',
                'paid' => 'publishpress_cart_order_paid',
                'completed' => 'publishpress_cart_order_completed',
                'failed' => 'publishpress_cart_order_failed',
                'canceled' => 'publishpress_cart_order_canceled',
                'cancelled' => 'publishpress_cart_order_canceled',
                'refunded' => 'publishpress_cart_order_refunded',
            ],
            'subscription' => [
                'trialing' => 'publishpress_cart_subscription_trialing',
                'active' => 'publishpress_cart_subscription_active',
                'paused' => 'publishpress_cart_subscription_paused',
                'past_due' => 'publishpress_cart_subscription_past_due',
                'canceled' => 'publishpress_cart_subscription_canceled',
                'cancelled' => 'publishpress_cart_subscription_canceled',
                'completed' => 'publishpress_cart_subscription_completed',
            ],
            'renewal' => [
                'renewal' => 'publishpress_cart_renewal_payment',
                'paid' => 'publishpress_cart_renewal_payment',
                'failed' => 'publishpress_cart_renewal_failed',
                'uncollectible' => 'publishpress_cart_renewal_uncollectible',
            ],
        ];

        return isset($maps[$eventType][$status]) ? $maps[$eventType][$status] : '';
    }

    /**
     * Build a safe, whitelisted event payload from a Cart order.
     *
     * @param mixed                $order Order object, data array, or ID.
     * @param array<string, mixed> $extra Additional event fields.
     *
     * @return array<string, mixed>
     */
    public static function order_params($order, $extra = [])
    {
        $data = self::record_data($order, 'PPCart_Order');
        $orderId = absint(self::value($data, ['ID', 'id'], 0));
        $firstName = self::value($data, ['first_name', 'firstname']);
        $lastName = self::value($data, ['last_name', 'lastname']);
        $billingName = self::value($data, ['customer_name']);
        if ('' === (string) $billingName) {
            $billingName = trim((string) $firstName . ' ' . (string) $lastName);
        }

        $number = self::value($data, ['invoice_number'], $orderId);
        $status = self::value($data, ['status', 'payment_status']);
        $items = self::value($data, ['order_summary_items', 'items'], []);
        $params = [
            'object_id' => $orderId,
            'object_type' => 'order',
            'object_label' => sprintf(
                /* translators: %s: PublishPress Cart order number. */
                __('Order #%s', 'publishpress'),
                $number
            ),
            'event_datetime' => current_time('mysql'),
            'order_id' => $orderId,
            'order_number' => $number,
            'order_status' => $status,
            'order_total' => self::value($data, ['amount', 'invoice_total']),
            'order_currency' => self::value($data, ['currency']),
            'customer_id' => absint(self::value($data, ['user_account', 'customer_id'], 0)),
            'customer_first_name' => $firstName,
            'customer_last_name' => $lastName,
            'customer_email' => self::value($data, ['email']),
            'affected_user_display_name' => $billingName,
            'order_payment_method' => self::value($data, ['pay_method']),
            'order_billing_name' => $billingName,
            'order_billing_email' => self::value($data, ['email']),
            'order_billing_phone' => self::value($data, ['phone']),
            'order_item_count' => (is_array($items) || $items instanceof \Countable)
                ? count($items)
                : 0,
            'transaction_id' => self::value($data, ['transaction_id']),
            'product_id' => absint(self::value($data, ['product_id'], 0)),
            'product_name' => self::value($data, ['product_name', 'item_name']),
            'order_edit_link' => $orderId ? get_edit_post_link($orderId, '') : '',
        ];

        $refund = self::last_refund(self::value($data, ['refund_log'], []));
        if (! empty($refund)) {
            $params['refund_id'] = self::value($refund, ['refundID', 'id']);
            $params['refund_amount'] = self::value($refund, ['amount']);
            $params['refund_date'] = self::value($refund, ['date']);
            $params['refund_reason'] = self::value($refund, ['reason']);
        }

        return array_merge($params, is_array($extra) ? $extra : []);
    }

    /**
     * Build a safe, whitelisted event payload from a Cart subscription.
     *
     * @param mixed                $subscription Subscription object, data array, or ID.
     * @param array<string, mixed> $extra Additional event fields.
     *
     * @return array<string, mixed>
     */
    public static function subscription_params($subscription, $extra = [])
    {
        $data = self::record_data($subscription, 'PPCart_Subscription');
        $subscriptionId = absint(self::value($data, ['ID', 'id'], 0));
        $firstName = self::value($data, ['first_name', 'firstname']);
        $lastName = self::value($data, ['last_name', 'lastname']);
        $customerName = self::value($data, ['customer_name']);
        if ('' === (string) $customerName) {
            $customerName = trim((string) $firstName . ' ' . (string) $lastName);
        }

        $params = [
            'object_id' => $subscriptionId,
            'object_type' => 'cart_subscription',
            'object_label' => sprintf(
                /* translators: %d: PublishPress Cart subscription ID. */
                __('Subscription #%d', 'publishpress'),
                $subscriptionId
            ),
            'event_datetime' => current_time('mysql'),
            'cart_subscription_id' => $subscriptionId,
            'cart_subscription_gateway_id' => self::value($data, ['subscription_id']),
            'cart_subscription_status' => self::value($data, ['status', 'sub_status']),
            'cart_subscription_amount' => self::value($data, ['sub_amount', 'amount']),
            'cart_subscription_currency' => self::value($data, ['currency']),
            'cart_subscription_payment_method' => self::value($data, ['pay_method']),
            'cart_subscription_product_id' => absint(self::value($data, ['product_id'], 0)),
            'cart_subscription_product_name' => self::value($data, ['product_name', 'item_name']),
            'cart_subscription_customer_name' => $customerName,
            'cart_subscription_customer_email' => self::value($data, ['email']),
            'cart_subscription_next_bill_date' => self::value($data, ['sub_next_bill_date']),
            'cart_subscription_end_date' => self::value($data, ['sub_end_date']),
            'cart_subscription_cancel_date' => self::value($data, ['cancel_date', 'cancel_at']),
            'cart_subscription_edit_link' => $subscriptionId
                ? get_edit_post_link($subscriptionId, '')
                : '',
            'customer_id' => absint(self::value($data, ['user_account', 'customer_id'], 0)),
            'customer_first_name' => $firstName,
            'customer_last_name' => $lastName,
            'customer_email' => self::value($data, ['email']),
            'affected_user_display_name' => $customerName,
            'product_id' => absint(self::value($data, ['product_id'], 0)),
            'product_name' => self::value($data, ['product_name', 'item_name']),
        ];

        return array_merge($params, is_array($extra) ? $extra : []);
    }

    /**
     * Return preview data for the latest Cart record of one type.
     *
     * @param string $type order or subscription.
     *
     * @return array<string, mixed>
     */
    public static function latest_record_params($type)
    {
        $type = 'subscription' === $type ? 'subscription' : 'order';
        $postType = function_exists('ppcart_live_post_type')
            ? ppcart_live_post_type($type)
            : 'ppcart_' . $type;
        $ids = get_posts(
            [
                'post_type' => $postType,
                'post_status' => 'any',
                'posts_per_page' => 1,
                'orderby' => 'date',
                'order' => 'DESC',
                'fields' => 'ids',
            ]
        );
        $recordId = ! empty($ids) ? absint(reset($ids)) : 0;
        if (! $recordId) {
            return [];
        }

        return 'subscription' === $type
            ? self::subscription_params($recordId)
            : self::order_params($recordId);
    }

    /**
     * Normalize a Cart record without calling get_data(), which may have side effects.
     *
     * @param mixed  $record Record object, data array, or ID.
     * @param string $className Cart model class.
     *
     * @return array<string, mixed>
     */
    private static function record_data($record, $className)
    {
        if (is_numeric($record) && class_exists($className)) {
            $record = new $className(absint($record));
        }

        if (is_object($record)) {
            return get_object_vars($record);
        }

        return is_array($record) ? $record : [];
    }

    /**
     * Return the first available value from a record.
     *
     * @param array<string, mixed> $data Record data.
     * @param array<int, string>   $keys Candidate keys.
     * @param mixed                $default Default value.
     *
     * @return mixed
     */
    private static function value($data, $keys, $default = '')
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $data) && null !== $data[$key]) {
                return $data[$key];
            }
        }

        return $default;
    }

    /**
     * Return the latest recorded refund.
     *
     * @param mixed $refundLog Refund history.
     *
     * @return array<string, mixed>
     */
    private static function last_refund($refundLog)
    {
        if (! is_array($refundLog) || empty($refundLog)) {
            return [];
        }

        $refund = end($refundLog);

        return is_array($refund) ? $refund : [];
    }
}
