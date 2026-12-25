<?php
/**
 * Notification shortcode catalog.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications;

defined('ABSPATH') || exit;

class Shortcode_Catalog
{
    /**
     * Return the shortcodes grouped for the notification editor.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_groups()
    {
        $groups = [
            'event' => [
                'label' => __('Triggering Event', 'publishpress'),
                'description' => __(
                    'General information about the event and object that triggered the notification.',
                    'publishpress'
                ),
                'shortcode' => 'psppno_event',
                'fields' => self::get_fields('event'),
            ],
            'media' => [
                'label' => __('Media', 'publishpress'),
                'description' => __(
                    'Information about an uploaded, updated, trashed, or deleted media file.',
                    'publishpress'
                ),
                'shortcode' => 'psppno_media',
                'fields' => self::get_fields('media'),
            ],
            'term' => [
                'label' => __('Category, Tag, or Term', 'publishpress'),
                'description' => __(
                    'Information about a created, updated, or deleted category, tag, or custom taxonomy term.',
                    'publishpress'
                ),
                'shortcode' => 'psppno_term',
                'fields' => self::get_fields('term'),
            ],
            'user' => [
                'label' => __('User Account', 'publishpress'),
                'description' => __(
                    'Registration, role, login, and password-event information for the affected user.',
                    'publishpress'
                ),
                'shortcode' => 'psppno_user',
                'fields' => self::get_fields('user'),
            ],
            'update' => [
                'label' => __('System Update', 'publishpress'),
                'description' => __(
                    'Information about a completed WordPress core, plugin, or theme update.',
                    'publishpress'
                ),
                'shortcode' => 'psppno_update',
                'fields' => self::get_fields('update'),
            ],
            'content' => [
                'label' => __('Content', 'publishpress'),
                'description' => __(
                    'Information about the content that triggered the notification.',
                    'publishpress'
                ),
                'shortcode' => 'psppno_post',
                'fields' => self::get_fields('post'),
            ],
            'actor' => [
                'label' => __('User making changes or comments', 'publishpress'),
                'description' => __(
                    'Information about the user who triggered the notification.',
                    'publishpress'
                ),
                'shortcode' => 'psppno_actor',
                'fields' => self::get_fields('actor'),
            ],
            'workflow' => [
                'label' => __('Notification', 'publishpress'),
                'description' => __(
                    'Information about this notification workflow.',
                    'publishpress'
                ),
                'shortcode' => 'psppno_workflow',
                'fields' => self::get_fields('workflow'),
            ],
            'subscription' => [
                'label' => __(
                    'Subscription Preferences',
                    'publishpress'
                ),
                'description' => __(
                    'Link a registered recipient to the configured notification preferences page.',
                    'publishpress'
                ),
                'shortcode' => 'psppno_subscription_page',
                'fields' => [],
            ],
            'comment' => [
                'label' => __('Standard Comment', 'publishpress'),
                'description' => __(
                    'Information about the standard WordPress comment that triggered the notification.',
                    'publishpress'
                ),
                'shortcode' => 'psppno_comment',
                'fields' => self::get_fields('comment'),
            ],
            'note' => [
                'label' => __('WordPress Note', 'publishpress'),
                'description' => __(
                    'Information about the WordPress Note that triggered the notification.',
                    'publishpress'
                ),
                'shortcode' => 'psppno_note',
                'fields' => self::get_fields('note'),
            ],
            'edcomment' => [
                'label' => __('Editorial Comment', 'publishpress'),
                'description' => __(
                    'Information about the latest PublishPress editorial comment.',
                    'publishpress'
                ),
                'shortcode' => 'psppno_edcomment',
                'fields' => self::get_fields('edcomment'),
            ],
            'meta_change' => [
                'label' => __('Custom Field Change', 'publishpress'),
                'description' => __(
                    'Information about the custom field change that triggered the notification.',
                    'publishpress'
                ),
                'shortcode' => 'psppno_meta',
                'fields' => self::get_fields('meta_change'),
            ],
            'custom_fields' => [
                'label' => __('Custom Fields', 'publishpress'),
                'description' => __(
                    'Values stored in content, user, term, actor, or recipient custom fields. Replace field_key with the exact metadata key, and allow that key in the Notifications settings.',
                    'publishpress'
                ),
                'shortcode' => 'psppno_custom_field',
                'fields' => [],
            ],
            'receiver' => [
                'label' => __('Receiver', 'publishpress'),
                'description' => __(
                    'Information about the person receiving the notification.',
                    'publishpress'
                ),
                'shortcode' => 'psppno_receiver',
                'fields' => self::get_fields('receiver'),
            ],
        ];

        if (is_multisite()) {
            $groups['site'] = [
                'label' => __('Multisite: Site', 'publishpress'),
                'description' => __(
                    'Information about a network site affected by a Multisite event.',
                    'publishpress'
                ),
                'shortcode' => 'psppno_site',
                'fields' => self::get_fields('site'),
            ];
        }

        $hasEventRegistry = class_exists(
            'PublishPress\\Notifications\\Workflow\\Step\\Event\\Event_Registry'
        );
        $hasWooCommerce = $hasEventRegistry
            && Workflow\Step\Event\Event_Registry::is_woocommerce_active();
        $hasPublishPressCart = $hasEventRegistry
            && Workflow\Step\Event\Event_Registry::is_publishpress_cart_active();

        if ($hasWooCommerce || $hasPublishPressCart) {
            $orderLabel = __('Order', 'publishpress');
            if ($hasWooCommerce && ! $hasPublishPressCart) {
                $orderLabel = __('WooCommerce: Order', 'publishpress');
            } elseif ($hasPublishPressCart && ! $hasWooCommerce) {
                $orderLabel = __('PublishPress Cart: Order', 'publishpress');
            }
            $groups['order'] = self::get_woocommerce_group(
                $orderLabel,
                __('Order, payment, refund, and order-note data.', 'publishpress'),
                'psppno_order',
                'order'
            );
            $customerLabel = $hasPublishPressCart && ! $hasWooCommerce
                ? __('PublishPress Cart: Customer', 'publishpress')
                : __('Customer', 'publishpress');
            $groups['customer'] = self::get_woocommerce_group(
                $customerLabel,
                __('Information about the customer affected by an event.', 'publishpress'),
                'psppno_customer',
                'customer'
            );
            $productLabel = $hasPublishPressCart && ! $hasWooCommerce
                ? __('PublishPress Cart: Product', 'publishpress')
                : __('Product', 'publishpress');
            $groups['product'] = self::get_woocommerce_group(
                $productLabel,
                __('Product, price, and stock information.', 'publishpress'),
                'psppno_product',
                'product'
            );
        }

        if ($hasWooCommerce) {
            $groups['coupon'] = self::get_woocommerce_group(
                __('WooCommerce: Coupon', 'publishpress'),
                __('Coupon code, discount, usage, and expiry information.', 'publishpress'),
                'psppno_coupon',
                'coupon'
            );
            $groups['review'] = self::get_woocommerce_group(
                __('WooCommerce: Review', 'publishpress'),
                __('Product review content, rating, author, and status.', 'publishpress'),
                'psppno_review',
                'review'
            );
        }

        if ($hasPublishPressCart) {
            $groups['cart_subscription'] = self::get_woocommerce_group(
                __('PublishPress Cart: Subscription', 'publishpress'),
                __('Subscription status, customer, product, billing, and cancellation data.', 'publishpress'),
                'publishpress_notifications_cart_subscription',
                'cart_subscription'
            );
        }

        foreach ($groups as $groupKey => &$group) {
            $items = [];

            foreach ((array) $group['fields'] as $field) {
                $field = sanitize_text_field((string) $field);
                if ('' === $field || ('edcomment' === $groupKey && 'number' === $field)) {
                    continue;
                }

                $items[] = [
                    'label' => self::get_field_label($field),
                    'field' => $field,
                    'code' => sprintf('[%s %s]', $group['shortcode'], $field),
                ];
            }

            if ('content' === $groupKey) {
                $items[] = [
                    'label' => __('Custom field', 'publishpress'),
                    'field' => 'meta:meta_key',
                    'code' => '[psppno_post meta:meta_key]',
                ];
                $items[] = [
                    'label' => __('Date custom field', 'publishpress'),
                    'field' => 'meta-date:meta_key',
                    'code' => '[psppno_post meta-date:meta_key]',
                ];
                $items[] = [
                    'label' => __('Related content field', 'publishpress'),
                    'field' => 'meta-relationship:meta_key.title',
                    'code' => '[psppno_post meta-relationship:meta_key.title]',
                ];
            }

            if ('custom_fields' === $groupKey) {
                $items = [
                    [
                        'label' => __('Content custom field', 'publishpress'),
                        'field' => 'post:field_key',
                        'code' => '[psppno_custom_field key="field_key"]',
                    ],
                    [
                        'label' => __('User custom field', 'publishpress'),
                        'field' => 'user:field_key',
                        'code' => '[psppno_custom_field key="field_key" object="user"]',
                    ],
                    [
                        'label' => __('Term custom field', 'publishpress'),
                        'field' => 'term:field_key',
                        'code' => '[psppno_custom_field key="field_key" object="term"]',
                    ],
                    [
                        'label' => __('Recipient custom field', 'publishpress'),
                        'field' => 'receiver:field_key',
                        'code' => '[psppno_custom_field key="field_key" object="receiver"]',
                    ],
                    [
                        'label' => __('Checkbox or multi-select field', 'publishpress'),
                        'field' => 'post:field_key:array',
                        'code' => '[psppno_custom_field key="field_key" type="array" separator=", "]',
                    ],
                    [
                        'label' => __('Formatted date field', 'publishpress'),
                        'field' => 'post:field_key:date',
                        'code' => '[psppno_custom_field key="field_key" type="date" format="F j, Y"]',
                    ],
                    [
                        'label' => __('Attachment or image URL', 'publishpress'),
                        'field' => 'post:field_key:attachment',
                        'code' => '[psppno_custom_field key="field_key" type="attachment" format="url"]',
                    ],
                    [
                        'label' => __('Related content title', 'publishpress'),
                        'field' => 'post:field_key:relationship',
                        'code' => '[psppno_custom_field key="field_key" type="post" format="title"]',
                    ],
                    [
                        'label' => __('Related term name', 'publishpress'),
                        'field' => 'post:field_key:taxonomy',
                        'code' => '[psppno_custom_field key="field_key" type="term" format="name"]',
                    ],
                ];
            }

            if ('subscription' === $groupKey) {
                $items = [
                    [
                        'label' => __(
                            'Manage notification preferences link',
                            'publishpress'
                        ),
                        'field' => 'manage',
                        'code' => '[psppno_subscription_page]',
                    ],
                ];
            }

            if ('edcomment' === $groupKey) {
                $items[] = [
                    'label' => __('Multiple editorial comments', 'publishpress'),
                    'field' => 'number',
                    'code' => '[psppno_edcomment content number="3"]',
                ];
            }

            $group['items'] = $items;
            unset($group['fields']);
        }
        unset($group);

        /**
         * Filter the groups and items displayed in the shortcode browser.
         *
         * @param array<string, array<string, mixed>> $groups Shortcode groups.
         */
        return apply_filters('publishpress_notifications_shortcode_browser_groups', $groups);
    }

    /**
     * Return the available fields for a shortcode group.
     *
     * @param string $group Shortcode group key.
     *
     * @return array<int, string>
     */
    public static function get_fields($group)
    {
        $definitions = [
            'event' => [
                'filter' => 'publishpress_notifications_shortcode_event_fields',
                'fields' => [
                    'name',
                    'object_id',
                    'object_type',
                    'object_label',
                    'old_status',
                    'new_status',
                    'datetime',
                ],
            ],
            'media' => [
                'filter' => 'publishpress_notifications_shortcode_media_fields',
                'fields' => [
                    'id',
                    'title',
                    'filename',
                    'url',
                    'mime_type',
                    'file_size',
                    'width',
                    'height',
                    'caption',
                    'description',
                    'alt_text',
                    'edit_link',
                ],
            ],
            'term' => [
                'filter' => 'publishpress_notifications_shortcode_term_fields',
                'fields' => [
                    'id',
                    'name',
                    'slug',
                    'taxonomy',
                    'taxonomy_label',
                    'description',
                    'parent_id',
                    'permalink',
                    'edit_link',
                ],
            ],
            'site' => [
                'filter' => 'publishpress_notifications_shortcode_site_fields',
                'fields' => [
                    'id',
                    'name',
                    'url',
                    'domain',
                    'path',
                    'network_id',
                    'role',
                ],
            ],
            'user' => [
                'filter' => 'publishpress_notifications_shortcode_event_user_fields',
                'fields' => [
                    'id',
                    'login',
                    'display_name',
                    'first_name',
                    'last_name',
                    'email',
                    'url',
                    'edit_link',
                    'roles',
                    'old_roles',
                    'new_role',
                    'attempted_login',
                    'ip_address',
                    'failure_codes',
                    'password_event',
                    'datetime',
                ],
            ],
            'update' => [
                'filter' => 'publishpress_notifications_shortcode_update_fields',
                'fields' => [
                    'component_type',
                    'name',
                    'slug',
                    'file',
                    'old_version',
                    'new_version',
                    'action',
                    'datetime',
                ],
            ],
            'order' => [
                'filter' => 'publishpress_notifications_shortcode_order_fields',
                'fields' => [
                    'id',
                    'number',
                    'status',
                    'old_status',
                    'new_status',
                    'total',
                    'currency',
                    'customer_id',
                    'payment_method',
                    'billing_name',
                    'billing_email',
                    'billing_phone',
                    'item_count',
                    'transaction_id',
                    'refund_id',
                    'refund_amount',
                    'refund_reason',
                    'note',
                    'view_url',
                    'edit_link',
                ],
            ],
            'cart_subscription' => [
                'filter' => 'publishpress_notifications_shortcode_cart_subscription_fields',
                'fields' => [
                    'id',
                    'gateway_id',
                    'status',
                    'amount',
                    'currency',
                    'payment_method',
                    'product_id',
                    'product_name',
                    'customer_name',
                    'customer_email',
                    'next_bill_date',
                    'end_date',
                    'cancel_date',
                    'edit_link',
                ],
            ],
            'customer' => [
                'filter' => 'publishpress_notifications_shortcode_customer_fields',
                'fields' => [
                    'id',
                    'display_name',
                    'login',
                    'first_name',
                    'last_name',
                    'email',
                    'edit_link',
                ],
            ],
            'product' => [
                'filter' => 'publishpress_notifications_shortcode_product_fields',
                'fields' => [
                    'id',
                    'name',
                    'sku',
                    'type',
                    'status',
                    'price',
                    'regular_price',
                    'sale_price',
                    'stock_quantity',
                    'stock_status',
                    'backorder_quantity',
                    'order_id',
                    'permalink',
                    'edit_link',
                ],
            ],
            'coupon' => [
                'filter' => 'publishpress_notifications_shortcode_coupon_fields',
                'fields' => [
                    'id',
                    'code',
                    'amount',
                    'discount_type',
                    'description',
                    'usage_count',
                    'usage_limit',
                    'expiry_date',
                    'edit_link',
                ],
            ],
            'review' => [
                'filter' => 'publishpress_notifications_shortcode_review_fields',
                'fields' => [
                    'id',
                    'content',
                    'rating',
                    'status',
                    'author',
                    'author_email',
                    'date',
                    'permalink',
                    'edit_link',
                ],
            ],
            'post' => [
                'filter' => 'publishpress_notifications_shortcode_post_fields',
                'fields' => [
                    'id',
                    'title',
                    'permalink',
                    'date',
                    'time',
                    'old_status',
                    'new_status',
                    'content',
                    'excerpt',
                    'post_type',
                    'edit_link',
                    'author_display_name',
                    'author_email',
                    'author_login',
                ],
            ],
            'actor' => [
                'filter' => 'publishpress_notifications_shortcode_actor_fields',
                'fields' => [
                    'id',
                    'login',
                    'url',
                    'display_name',
                    'first_name',
                    'last_name',
                    'email',
                ],
            ],
            'workflow' => [
                'filter' => 'publishpress_notifications_shortcode_workflow_fields',
                'fields' => [
                    'id',
                    'title',
                ],
            ],
            'comment' => [
                'filter' => 'publishpress_notifications_shortcode_comment_fields',
                'fields' => [
                    'id',
                    'content',
                    'author',
                    'author_email',
                    'author_url',
                    'author_ip',
                    'date',
                    'status',
                    'type',
                    'parent_id',
                    'parent_author',
                    'parent_author_email',
                    'parent_content',
                    'permalink',
                    'edit_link',
                ],
            ],
            'note' => [
                'filter' => 'publishpress_notifications_shortcode_note_fields',
                'fields' => [
                    'id',
                    'content',
                    'author',
                    'author_email',
                    'author_url',
                    'author_ip',
                    'date',
                    'status',
                    'type',
                    'parent_id',
                    'parent_author',
                    'parent_author_email',
                    'parent_content',
                    'permalink',
                    'edit_link',
                ],
            ],
            'edcomment' => [
                'filter' => 'publishpress_notifications_shortcode_edcomments_fields',
                'fields' => [
                    'id',
                    'content',
                    'author',
                    'author_email',
                    'author_url',
                    'author_ip',
                    'date',
                    'number',
                ],
            ],
            'meta_change' => [
                'filter' => 'publishpress_notifications_shortcode_meta_change_fields',
                'fields' => [
                    'key',
                    'old_value',
                    'new_value',
                    'change_type',
                ],
            ],
            'receiver' => [
                'filter' => 'publishpress_notifications_shortcode_receiver_fields',
                'fields' => [
                    'name',
                    'email',
                    'first_name',
                    'last_name',
                    'login',
                    'nickname',
                ],
            ],
        ];

        if (! isset($definitions[$group])) {
            return [];
        }

        return (array) apply_filters(
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Every name comes from the definitions above and starts with publishpress_notifications_.
            $definitions[$group]['filter'],
            $definitions[$group]['fields']
        );
    }

    /**
     * Return a human-readable field label.
     *
     * @param string $field Shortcode field.
     *
     * @return string
     */
    private static function get_field_label($field)
    {
        $labels = [
            'id' => __('ID', 'publishpress'),
            'title' => __('Title', 'publishpress'),
            'permalink' => __('Permalink', 'publishpress'),
            'date' => __('Date', 'publishpress'),
            'time' => __('Time', 'publishpress'),
            'old_status' => __('Previous status', 'publishpress'),
            'new_status' => __('New status', 'publishpress'),
            'datetime' => __('Event date and time', 'publishpress'),
            'content' => __('Content', 'publishpress'),
            'excerpt' => __('Excerpt', 'publishpress'),
            'post_type' => __('Content type', 'publishpress'),
            'edit_link' => __('Edit link', 'publishpress'),
            'author_display_name' => __('Author display name', 'publishpress'),
            'author_email' => __('Author email', 'publishpress'),
            'author_login' => __('Author username', 'publishpress'),
            'login' => __('Username', 'publishpress'),
            'url' => __('Website', 'publishpress'),
            'display_name' => __('Display name', 'publishpress'),
            'first_name' => __('First name', 'publishpress'),
            'last_name' => __('Last name', 'publishpress'),
            'email' => __('Email', 'publishpress'),
            'name' => __('Name', 'publishpress'),
            'nickname' => __('Nickname', 'publishpress'),
            'author' => __('Comment author', 'publishpress'),
            'author_url' => __('Comment author website', 'publishpress'),
            'author_ip' => __('Comment author IP address', 'publishpress'),
            'status' => __('Comment status', 'publishpress'),
            'type' => __('Comment type', 'publishpress'),
            'parent_id' => __('Parent comment ID', 'publishpress'),
            'parent_author' => __('Parent comment author', 'publishpress'),
            'parent_author_email' => __('Parent comment author email', 'publishpress'),
            'parent_content' => __('Parent comment content', 'publishpress'),
            'key' => __('Custom field name', 'publishpress'),
            'old_value' => __('Previous custom field value', 'publishpress'),
            'new_value' => __('New custom field value', 'publishpress'),
            'change_type' => __('Custom field change type', 'publishpress'),
            'object_id' => __('Object ID', 'publishpress'),
            'object_type' => __('Object type', 'publishpress'),
            'object_label' => __('Object label', 'publishpress'),
            'filename' => __('Filename', 'publishpress'),
            'mime_type' => __('MIME type', 'publishpress'),
            'file_size' => __('File size', 'publishpress'),
            'width' => __('Width', 'publishpress'),
            'height' => __('Height', 'publishpress'),
            'caption' => __('Caption', 'publishpress'),
            'description' => __('Description', 'publishpress'),
            'alt_text' => __('Alternative text', 'publishpress'),
            'slug' => __('Slug', 'publishpress'),
            'taxonomy' => __('Taxonomy', 'publishpress'),
            'taxonomy_label' => __('Taxonomy label', 'publishpress'),
            'domain' => __('Domain', 'publishpress'),
            'path' => __('Path', 'publishpress'),
            'network_id' => __('Network ID', 'publishpress'),
            'role' => __('Role', 'publishpress'),
            'roles' => __('Current roles', 'publishpress'),
            'old_roles' => __('Previous roles', 'publishpress'),
            'new_role' => __('New role', 'publishpress'),
            'attempted_login' => __('Attempted username or email', 'publishpress'),
            'ip_address' => __('IP address', 'publishpress'),
            'failure_codes' => __('Failure codes', 'publishpress'),
            'password_event' => __('Password change source', 'publishpress'),
            'component_type' => __('Component type', 'publishpress'),
            'file' => __('Plugin file', 'publishpress'),
            'old_version' => __('Previous version', 'publishpress'),
            'new_version' => __('New version', 'publishpress'),
            'action' => __('Action', 'publishpress'),
            'number' => __('Number', 'publishpress'),
            'total' => __('Total', 'publishpress'),
            'currency' => __('Currency', 'publishpress'),
            'customer_id' => __('Customer ID', 'publishpress'),
            'payment_method' => __('Payment method', 'publishpress'),
            'billing_name' => __('Billing name', 'publishpress'),
            'billing_email' => __('Billing email', 'publishpress'),
            'billing_phone' => __('Billing phone', 'publishpress'),
            'item_count' => __('Item count', 'publishpress'),
            'transaction_id' => __('Transaction ID', 'publishpress'),
            'gateway_id' => __('Gateway subscription ID', 'publishpress'),
            'product_id' => __('Product ID', 'publishpress'),
            'product_name' => __('Product name', 'publishpress'),
            'customer_name' => __('Customer name', 'publishpress'),
            'customer_email' => __('Customer email', 'publishpress'),
            'next_bill_date' => __('Next billing date', 'publishpress'),
            'end_date' => __('End date', 'publishpress'),
            'cancel_date' => __('Cancellation date', 'publishpress'),
            'refund_id' => __('Refund ID', 'publishpress'),
            'refund_amount' => __('Refund amount', 'publishpress'),
            'refund_reason' => __('Refund reason', 'publishpress'),
            'note' => __('Order note', 'publishpress'),
            'view_url' => __('Customer view URL', 'publishpress'),
            'sku' => __('SKU', 'publishpress'),
            'price' => __('Price', 'publishpress'),
            'regular_price' => __('Regular price', 'publishpress'),
            'sale_price' => __('Sale price', 'publishpress'),
            'stock_quantity' => __('Stock quantity', 'publishpress'),
            'stock_status' => __('Stock status', 'publishpress'),
            'backorder_quantity' => __('Backorder quantity', 'publishpress'),
            'order_id' => __('Order ID', 'publishpress'),
            'code' => __('Code', 'publishpress'),
            'amount' => __('Amount', 'publishpress'),
            'discount_type' => __('Discount type', 'publishpress'),
            'usage_count' => __('Usage count', 'publishpress'),
            'usage_limit' => __('Usage limit', 'publishpress'),
            'expiry_date' => __('Expiry date', 'publishpress'),
            'rating' => __('Rating', 'publishpress'),
        ];

        if (isset($labels[$field])) {
            return $labels[$field];
        }

        return ucwords(str_replace(['_', '-'], ' ', $field));
    }

    /**
     * Build a WooCommerce shortcode group.
     *
     * @param string $label Group label.
     * @param string $description Group description.
     * @param string $shortcode Shortcode name.
     * @param string $fieldGroup Field definition group.
     *
     * @return array<string, mixed>
     */
    private static function get_woocommerce_group(
        $label,
        $description,
        $shortcode,
        $fieldGroup
    ) {
        return [
            'label' => $label,
            'description' => $description,
            'shortcode' => $shortcode,
            'fields' => self::get_fields($fieldGroup),
        ];
    }
}
