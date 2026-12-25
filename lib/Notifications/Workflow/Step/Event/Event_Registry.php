<?php
/**
 * Registry for core, Multisite, and integration notification events.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Workflow\Step\Event;

defined('ABSPATH') || exit;

use PublishPress\Notifications\Integrations\PublishPress_Cart;

class Event_Registry
{
    /**
     * Return events available in the current WordPress environment.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_definitions()
    {
        $definitions = self::get_core_definitions();

        if (is_multisite()) {
            $definitions = array_merge($definitions, self::get_multisite_definitions());
        }

        if (self::is_woocommerce_active()) {
            $definitions = array_merge($definitions, self::get_woocommerce_definitions());
        }

        if (self::is_publishpress_cart_active()) {
            $definitions = array_merge(
                $definitions,
                self::get_publishpress_cart_definitions()
            );
        }

        /**
         * Filters the dynamically registered notification events.
         *
         * Each definition requires meta_key, label, scope, object_type, and
         * requires_content values.
         *
         * @param array<string, array<string, mixed>> $definitions Event definitions.
         */
        return (array) apply_filters(
            'publishpress_notifications_registered_event_definitions',
            $definitions
        );
    }

    /**
     * Return one available event definition.
     *
     * @param string $event Event name.
     *
     * @return array<string, mixed>|null
     */
    public static function get_definition($event)
    {
        $event = sanitize_key($event);
        $definitions = self::get_definitions();

        return isset($definitions[$event]) ? $definitions[$event] : null;
    }

    /**
     * Whether an event can run without selecting sample content.
     *
     * @param string $event Event name.
     *
     * @return bool
     */
    public static function requires_content($event)
    {
        $definition = self::get_definition($event);

        return null === $definition || ! empty($definition['requires_content']);
    }

    /**
     * Return event definitions that are always available.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function get_core_definitions()
    {
        return [
            'user_registered' => self::definition(
                '_psppno_evtuserregistered',
                __('User is registered', 'publishpress'),
                'system',
                'user',
                false
            ),
            'user_role_changed' => self::definition(
                '_psppno_evtuserrolechanged',
                __('User role changes', 'publishpress'),
                'system',
                'user',
                false
            ),
            'user_login_failed' => self::definition(
                '_psppno_evtuserloginfailed',
                __('User login fails', 'publishpress'),
                'system',
                'user',
                false
            ),
            'user_password_reset_requested' => self::definition(
                '_psppno_evtuserpasswordrequest',
                __('Password reset is requested', 'publishpress'),
                'system',
                'user',
                false
            ),
            'user_password_changed' => self::definition(
                '_psppno_evtuserpasswordchanged',
                __('User password changes', 'publishpress'),
                'system',
                'user',
                false
            ),
            'user_meta_change' => self::definition(
                '_psppno_evtusermetachange',
                __('User custom field changes', 'publishpress'),
                'system',
                'user',
                false
            ),
            'media_uploaded' => self::definition(
                '_psppno_evtmediauploaded',
                __('Media file is uploaded', 'publishpress'),
                'content',
                'media',
                true
            ),
            'media_updated' => self::definition(
                '_psppno_evtmediaupdated',
                __('Media file is updated', 'publishpress'),
                'content',
                'media',
                true
            ),
            'media_trashed' => self::definition(
                '_psppno_evtmediatrashed',
                __('Media file is moved to Trash', 'publishpress'),
                'system',
                'media',
                false
            ),
            'media_deleted' => self::definition(
                '_psppno_evtmediadeleted',
                __('Media file is permanently deleted', 'publishpress'),
                'system',
                'media',
                false
            ),
            'category_created' => self::definition(
                '_psppno_evtcategorycreated',
                __('Category is created', 'publishpress'),
                'system',
                'term',
                false
            ),
            'category_updated' => self::definition(
                '_psppno_evtcategoryupdated',
                __('Category is updated', 'publishpress'),
                'system',
                'term',
                false
            ),
            'category_deleted' => self::definition(
                '_psppno_evtcategorydeleted',
                __('Category is deleted', 'publishpress'),
                'system',
                'term',
                false
            ),
            'tag_created' => self::definition(
                '_psppno_evttagcreated',
                __('Tag is created', 'publishpress'),
                'system',
                'term',
                false
            ),
            'tag_updated' => self::definition(
                '_psppno_evttagupdated',
                __('Tag is updated', 'publishpress'),
                'system',
                'term',
                false
            ),
            'tag_deleted' => self::definition(
                '_psppno_evttagdeleted',
                __('Tag is deleted', 'publishpress'),
                'system',
                'term',
                false
            ),
            'term_created' => self::definition(
                '_psppno_evttermcreated',
                __('Custom taxonomy term is created', 'publishpress'),
                'system',
                'term',
                false
            ),
            'term_updated' => self::definition(
                '_psppno_evttermupdated',
                __('Custom taxonomy term is updated', 'publishpress'),
                'system',
                'term',
                false
            ),
            'term_deleted' => self::definition(
                '_psppno_evttermdeleted',
                __('Custom taxonomy term is deleted', 'publishpress'),
                'system',
                'term',
                false
            ),
            'plugin_updated' => self::definition(
                '_psppno_evtpluginupdated',
                __('Plugin is updated', 'publishpress'),
                'system',
                'system_update',
                false
            ),
            'theme_updated' => self::definition(
                '_psppno_evtthemeupdated',
                __('Theme is updated', 'publishpress'),
                'system',
                'system_update',
                false
            ),
            'wordpress_core_updated' => self::definition(
                '_psppno_evtcoreupdated',
                __('WordPress core is updated', 'publishpress'),
                'system',
                'system_update',
                false
            ),
        ];
    }

    /**
     * Return events that only exist on Multisite networks.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function get_multisite_definitions()
    {
        return [
            'network_site_created' => self::definition(
                '_psppno_evtnetsitecreated',
                __('Network site is created', 'publishpress'),
                'system',
                'site',
                false
            ),
            'network_site_deleted' => self::definition(
                '_psppno_evtnetsitedeleted',
                __('Network site is deleted', 'publishpress'),
                'system',
                'site',
                false
            ),
            'network_user_created' => self::definition(
                '_psppno_evtnetusercreated',
                __('Network user is created', 'publishpress'),
                'system',
                'user',
                false
            ),
            'network_user_added_to_site' => self::definition(
                '_psppno_evtnetuseradded',
                __('User is added to a network site', 'publishpress'),
                'system',
                'user',
                false
            ),
            'network_user_removed_from_site' => self::definition(
                '_psppno_evtnetuserremoved',
                __('User is removed from a network site', 'publishpress'),
                'system',
                'user',
                false
            ),
        ];
    }

    /**
     * Return key WooCommerce lifecycle events.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function get_woocommerce_definitions()
    {
        return [
            'woocommerce_order_created' => self::definition(
                '_psppno_evtwcordercreated',
                __('WooCommerce order is created', 'publishpress'),
                'system',
                'order',
                false
            ),
            'woocommerce_order_status_changed' => self::definition(
                '_psppno_evtwcorderstatus',
                __('WooCommerce order status changes', 'publishpress'),
                'system',
                'order',
                false
            ),
            'woocommerce_payment_completed' => self::definition(
                '_psppno_evtwcpayment',
                __('WooCommerce payment is completed', 'publishpress'),
                'system',
                'order',
                false
            ),
            'woocommerce_order_refunded' => self::definition(
                '_psppno_evtwcrefund',
                __('WooCommerce order is refunded', 'publishpress'),
                'system',
                'order',
                false
            ),
            'woocommerce_order_note_added' => self::definition(
                '_psppno_evtwcordernote',
                __('WooCommerce order note is added', 'publishpress'),
                'system',
                'order',
                false
            ),
            'woocommerce_order_deleted' => self::definition(
                '_psppno_evtwcorderdeleted',
                __('WooCommerce order is deleted or trashed', 'publishpress'),
                'system',
                'order',
                false
            ),
            'woocommerce_customer_created' => self::definition(
                '_psppno_evtwccustomercreated',
                __('WooCommerce customer is created', 'publishpress'),
                'system',
                'customer',
                false
            ),
            'woocommerce_customer_updated' => self::definition(
                '_psppno_evtwccustomerupdated',
                __('WooCommerce customer is updated', 'publishpress'),
                'system',
                'customer',
                false
            ),
            'woocommerce_customer_deleted' => self::definition(
                '_psppno_evtwccustomerdeleted',
                __('WooCommerce customer is deleted', 'publishpress'),
                'system',
                'customer',
                false
            ),
            'woocommerce_product_created' => self::definition(
                '_psppno_evtwcproductcreated',
                __('WooCommerce product is created', 'publishpress'),
                'content',
                'product',
                true
            ),
            'woocommerce_product_updated' => self::definition(
                '_psppno_evtwcproductupdated',
                __('WooCommerce product is updated', 'publishpress'),
                'content',
                'product',
                true
            ),
            'woocommerce_product_deleted' => self::definition(
                '_psppno_evtwcproductdeleted',
                __('WooCommerce product is deleted', 'publishpress'),
                'system',
                'product',
                false
            ),
            'woocommerce_low_stock' => self::definition(
                '_psppno_evtwclowstock',
                __('WooCommerce product reaches low stock', 'publishpress'),
                'content',
                'product',
                true
            ),
            'woocommerce_out_of_stock' => self::definition(
                '_psppno_evtwcoutofstock',
                __('WooCommerce product reaches out of stock', 'publishpress'),
                'content',
                'product',
                true
            ),
            'woocommerce_product_backordered' => self::definition(
                '_psppno_evtwcbackordered',
                __('WooCommerce product is backordered', 'publishpress'),
                'content',
                'product',
                true
            ),
            'woocommerce_coupon_created' => self::definition(
                '_psppno_evtwccouponcreated',
                __('WooCommerce coupon is created', 'publishpress'),
                'content',
                'coupon',
                true
            ),
            'woocommerce_coupon_updated' => self::definition(
                '_psppno_evtwccouponupdated',
                __('WooCommerce coupon is updated', 'publishpress'),
                'content',
                'coupon',
                true
            ),
            'woocommerce_coupon_deleted' => self::definition(
                '_psppno_evtwccoupondeleted',
                __('WooCommerce coupon is deleted', 'publishpress'),
                'system',
                'coupon',
                false
            ),
            'woocommerce_review_added' => self::definition(
                '_psppno_evtwcreviewadded',
                __('WooCommerce product review is published', 'publishpress'),
                'content',
                'review',
                true
            ),
            'woocommerce_review_awaiting_moderation' => self::definition(
                '_psppno_evtwcreviewpending',
                __('WooCommerce product review awaits moderation', 'publishpress'),
                'content',
                'review',
                true
            ),
            'woocommerce_review_approved' => self::definition(
                '_psppno_evtwcreviewapproved',
                __('WooCommerce product review is approved', 'publishpress'),
                'content',
                'review',
                true
            ),
        ];
    }

    /**
     * Return PublishPress Cart order, subscription, and renewal events.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function get_publishpress_cart_definitions()
    {
        return [
            'publishpress_cart_order_created' => self::definition(
                '_publishpress_notifications_evtppcartordercreated',
                __('PublishPress Cart order is created', 'publishpress'),
                'system',
                'order',
                false
            ),
            'publishpress_cart_order_pending' => self::definition(
                '_publishpress_notifications_evtppcartorderpending',
                __('PublishPress Cart order is pending', 'publishpress'),
                'system',
                'order',
                false
            ),
            'publishpress_cart_order_paid' => self::definition(
                '_publishpress_notifications_evtppcartorderpaid',
                __('PublishPress Cart order is paid', 'publishpress'),
                'system',
                'order',
                false
            ),
            'publishpress_cart_order_completed' => self::definition(
                '_publishpress_notifications_evtppcartordercomplete',
                __('PublishPress Cart order is completed', 'publishpress'),
                'system',
                'order',
                false
            ),
            'publishpress_cart_order_failed' => self::definition(
                '_publishpress_notifications_evtppcartorderfailed',
                __('PublishPress Cart order fails', 'publishpress'),
                'system',
                'order',
                false
            ),
            'publishpress_cart_order_canceled' => self::definition(
                '_publishpress_notifications_evtppcartordercanceled',
                __('PublishPress Cart order is canceled', 'publishpress'),
                'system',
                'order',
                false
            ),
            'publishpress_cart_order_refunded' => self::definition(
                '_publishpress_notifications_evtppcartorderrefunded',
                __('PublishPress Cart order is refunded', 'publishpress'),
                'system',
                'order',
                false
            ),
            'publishpress_cart_subscription_trialing' => self::definition(
                '_publishpress_notifications_evtppcartsubtrial',
                __('PublishPress Cart subscription starts a trial', 'publishpress'),
                'system',
                'cart_subscription',
                false
            ),
            'publishpress_cart_subscription_active' => self::definition(
                '_publishpress_notifications_evtppcartsubactive',
                __('PublishPress Cart subscription becomes active', 'publishpress'),
                'system',
                'cart_subscription',
                false
            ),
            'publishpress_cart_subscription_paused' => self::definition(
                '_publishpress_notifications_evtppcartsubpaused',
                __('PublishPress Cart subscription is paused', 'publishpress'),
                'system',
                'cart_subscription',
                false
            ),
            'publishpress_cart_subscription_past_due' => self::definition(
                '_publishpress_notifications_evtppcartsubpastdue',
                __('PublishPress Cart subscription becomes past due', 'publishpress'),
                'system',
                'cart_subscription',
                false
            ),
            'publishpress_cart_subscription_cancellation_scheduled' => self::definition(
                '_publishpress_notifications_evtppcartsubcancelpending',
                __('PublishPress Cart subscription cancellation is scheduled', 'publishpress'),
                'system',
                'cart_subscription',
                false
            ),
            'publishpress_cart_subscription_canceled' => self::definition(
                '_publishpress_notifications_evtppcartsubcanceled',
                __('PublishPress Cart subscription is canceled', 'publishpress'),
                'system',
                'cart_subscription',
                false
            ),
            'publishpress_cart_subscription_completed' => self::definition(
                '_publishpress_notifications_evtppcartsubcomplete',
                __('PublishPress Cart subscription is completed', 'publishpress'),
                'system',
                'cart_subscription',
                false
            ),
            'publishpress_cart_renewal_payment' => self::definition(
                '_publishpress_notifications_evtppcartrenewalpaid',
                __('PublishPress Cart renewal payment succeeds', 'publishpress'),
                'system',
                'order',
                false
            ),
            'publishpress_cart_renewal_failed' => self::definition(
                '_publishpress_notifications_evtppcartrenewalfailed',
                __('PublishPress Cart renewal payment fails', 'publishpress'),
                'system',
                'order',
                false
            ),
            'publishpress_cart_renewal_uncollectible' => self::definition(
                '_publishpress_notifications_evtppcartrenewaluncollectible',
                __('PublishPress Cart renewal payment is uncollectible', 'publishpress'),
                'system',
                'order',
                false
            ),
        ];
    }

    /**
     * Build a normalized event definition.
     *
     * @param string $metaKey Event selection metadata key.
     * @param string $label Human-readable event label.
     * @param string $scope Content or system scope.
     * @param string $objectType Object type used by shortcodes and logs.
     * @param bool   $requiresContent Whether preview needs a WP_Post.
     *
     * @return array<string, mixed>
     */
    private static function definition($metaKey, $label, $scope, $objectType, $requiresContent)
    {
        return [
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Not a query: the event definition's own meta_key field.
            'meta_key' => $metaKey,
            'label' => $label,
            'scope' => $scope,
            'object_type' => $objectType,
            'requires_content' => (bool) $requiresContent,
        ];
    }

    /**
     * Whether WooCommerce is active enough to provide its CRUD APIs.
     *
     * @return bool
     */
    public static function is_woocommerce_active()
    {
        return defined('WC_VERSION')
            || class_exists('WooCommerce')
            || function_exists('wc_get_order');
    }

    /**
     * Whether PublishPress Cart is active enough to expose its event hooks.
     *
     * @return bool
     */
    public static function is_publishpress_cart_active()
    {
        return PublishPress_Cart::is_active();
    }
}
