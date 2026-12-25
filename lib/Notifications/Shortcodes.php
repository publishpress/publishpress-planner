<?php
/**
 * @package     PublishPress\Notifications
 * @author      PublishPress <help@publishpress.com>
 * @copyright   Copyright (c) 2022 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       1.0.0
 */

namespace PublishPress\Notifications;

defined('ABSPATH') || exit;

use Exception;
use PublishPress\Notifications\Traits\Dependency_Injector;
use PublishPress\Notifications\Traits\PublishPress_Module;
use PublishPress\Notifications\Workflow\Step\Custom_Field_Comparator;
use WP_Post;

class Shortcodes
{
    use Dependency_Injector;
    use PublishPress_Module;

    /**
     * The post of the workflow.
     *
     * @var WP_Post
     */
    protected $workflow_post;

    /**
     * An array with arguments set by the action
     *
     * @var array
     */
    protected $event_args;

    /**
     * @var mixed
     */
    protected $cache_receiver;

    /**
     * Whether the user who last saved this workflow can list users.
     *
     * Null until the first shortcode render for the current workflow.
     *
     * @var bool|null
     */
    private $can_list_users = null;

    /**
     * Shortcodes constructor.
     */
    public function __construct()
    {
        add_action('publishpress_workflow_do_shortcode_in_content', [$this, 'setReceiverForShortcode'], 10, 2);
    }

    /**
     * Adds the shortcodes to replace text
     *
     * @param WP_Post $workflow_post
     * @param array $event_args
     */
    public function register($workflow_post, $event_args)
    {
        $this->set_properties($workflow_post, $event_args);

        add_shortcode('psppno_actor', [$this, 'handle_psppno_actor']);
        add_shortcode('psppno_post', [$this, 'handle_psppno_post']);
        add_shortcode('psppno_workflow', [$this, 'handle_psppno_workflow']);
        add_shortcode('psppno_comment', [$this, 'handle_psppno_comment']);
        add_shortcode('psppno_note', [$this, 'handle_psppno_note']);
        add_shortcode('psppno_edcomment', [$this, 'handle_psppno_edcomment']);
        add_shortcode('psppno_meta', [$this, 'handle_psppno_meta']);
        add_shortcode('psppno_receiver', [$this, 'handle_psppno_receiver']);
        add_shortcode('psppno_event', [$this, 'handle_psppno_event']);
        add_shortcode('psppno_media', [$this, 'handle_psppno_media']);
        add_shortcode('psppno_term', [$this, 'handle_psppno_term']);
        add_shortcode('psppno_site', [$this, 'handle_psppno_site']);
        add_shortcode('psppno_user', [$this, 'handle_psppno_user']);
        add_shortcode('psppno_update', [$this, 'handle_psppno_update']);
        add_shortcode('psppno_order', [$this, 'handle_psppno_order']);
        add_shortcode(
            'publishpress_notifications_cart_subscription',
            [$this, 'handle_psppno_cart_subscription']
        );
        add_shortcode('psppno_customer', [$this, 'handle_psppno_customer']);
        add_shortcode('psppno_product', [$this, 'handle_psppno_product']);
        add_shortcode('psppno_coupon', [$this, 'handle_psppno_coupon']);
        add_shortcode('psppno_review', [$this, 'handle_psppno_review']);
        add_shortcode('psppno_custom_field', [$this, 'handle_psppno_custom_field']);
    }

    /**
     * Return general data about the event that triggered a workflow.
     *
     * @param array|string $attrs Shortcode attributes.
     *
     * @return string
     */
    public function handle_psppno_event($attrs)
    {
        return $this->handle_registered_event_shortcode($attrs, 'event', 'object_label');
    }

    /**
     * @param array|string $attrs Shortcode attributes.
     *
     * @return string
     */
    public function handle_psppno_media($attrs)
    {
        return $this->handle_registered_event_shortcode($attrs, 'media', 'title');
    }

    /**
     * @param array|string $attrs Shortcode attributes.
     *
     * @return string
     */
    public function handle_psppno_term($attrs)
    {
        return $this->handle_registered_event_shortcode($attrs, 'term', 'name');
    }

    /**
     * @param array|string $attrs Shortcode attributes.
     *
     * @return string
     */
    public function handle_psppno_site($attrs)
    {
        return $this->handle_registered_event_shortcode($attrs, 'site', 'name');
    }

    /**
     * @param array|string $attrs Shortcode attributes.
     *
     * @return string
     */
    public function handle_psppno_user($attrs)
    {
        return $this->handle_registered_event_shortcode($attrs, 'user', 'display_name');
    }

    /**
     * @param array|string $attrs Shortcode attributes.
     *
     * @return string
     */
    public function handle_psppno_update($attrs)
    {
        return $this->handle_registered_event_shortcode($attrs, 'update', 'name');
    }

    /**
     * @param array|string $attrs Shortcode attributes.
     *
     * @return string
     */
    public function handle_psppno_order($attrs)
    {
        return $this->handle_registered_event_shortcode($attrs, 'order', 'number');
    }

    /**
     * @param array|string $attrs Shortcode attributes.
     *
     * @return string
     */
    public function handle_psppno_cart_subscription($attrs)
    {
        return $this->handle_registered_event_shortcode(
            $attrs,
            'cart_subscription',
            'product_name'
        );
    }

    /**
     * @param array|string $attrs Shortcode attributes.
     *
     * @return string
     */
    public function handle_psppno_customer($attrs)
    {
        return $this->handle_registered_event_shortcode($attrs, 'customer', 'display_name');
    }

    /**
     * @param array|string $attrs Shortcode attributes.
     *
     * @return string
     */
    public function handle_psppno_product($attrs)
    {
        return $this->handle_registered_event_shortcode($attrs, 'product', 'name');
    }

    /**
     * @param array|string $attrs Shortcode attributes.
     *
     * @return string
     */
    public function handle_psppno_coupon($attrs)
    {
        return $this->handle_registered_event_shortcode($attrs, 'coupon', 'code');
    }

    /**
     * @param array|string $attrs Shortcode attributes.
     *
     * @return string
     */
    public function handle_psppno_review($attrs)
    {
        return $this->handle_registered_event_shortcode($attrs, 'review', 'content');
    }

    /**
     * Return and format a custom field from the event object.
     *
     * Examples:
     * [psppno_custom_field key="project_status"]
     * [psppno_custom_field key="interests" object="user" type="array"]
     * [psppno_custom_field key="event_date" type="date" format="F j, Y"]
     *
     * @param array|string $attrs Shortcode attributes.
     *
     * @return string
     */
    public function handle_psppno_custom_field($attrs)
    {
        if (! is_array($attrs)) {
            $attrs = empty($attrs) ? [] : [$attrs];
        }

        $positionalKey = isset($attrs[0]) && is_scalar($attrs[0])
            ? (string) $attrs[0]
            : '';
        $attrs = shortcode_atts(
            [
                'key' => $positionalKey,
                'object' => 'post',
                'type' => 'text',
                'format' => '',
                'separator' => ', ',
            ],
            $attrs,
            'psppno_custom_field'
        );
        $key = is_scalar($attrs['key'])
            ? substr((string) $attrs['key'], 0, 191)
            : '';

        if ('' === $key || ! $this->is_shortcode_meta_key_allowed($key, $this->get_post())) {
            return '';
        }

        // A field that points to a user must not reveal more than the user shortcodes do.
        if (
            is_scalar($attrs['type'])
            && 'user' === sanitize_key((string) $attrs['type'])
            && is_scalar($attrs['format'])
            && $this->user_field_is_redacted(sanitize_key((string) $attrs['format']))
        ) {
            return '';
        }

        $value = Custom_Field_Value::get(
            $attrs['object'],
            $key,
            (array) $this->event_args,
            $this->cache_receiver
        );
        $output = Custom_Field_Value::format(
            $value,
            $attrs['type'],
            $attrs['format'],
            $attrs['separator']
        );

        /**
         * Filters formatted custom-field shortcode output.
         *
         * @param string $output Formatted output.
         * @param mixed  $value Raw metadata value.
         * @param array  $attrs Shortcode attributes.
         * @param array  $eventArgs Workflow event arguments.
         */
        return (string) apply_filters(
            'publishpress_notifications_shortcode_custom_field',
            $output,
            $value,
            $attrs,
            (array) $this->event_args
        );
    }

    /**
     * Render fields from a registered event object.
     *
     * @param array|string $attrs Shortcode attributes.
     * @param string       $group Event object group.
     * @param string       $defaultField Field used when no attribute is supplied.
     *
     * @return string
     */
    private function handle_registered_event_shortcode($attrs, $group, $defaultField)
    {
        if (! is_array($attrs)) {
            $attrs = empty($attrs) ? [] : [$attrs];
        }
        if (empty($attrs)) {
            $attrs[] = $defaultField;
        }

        $separator = isset($attrs['separator'])
            ? (string) $attrs['separator']
            : ', ';
        $values = [];

        foreach ($attrs as $index => $field) {
            if ('separator' === $index || ! is_scalar($field)) {
                continue;
            }

            if ($this->event_field_is_redacted($group, sanitize_key((string) $field))) {
                continue;
            }

            $value = Event_Data::get_field(
                (array) $this->event_args,
                $group,
                (string) $field
            );
            if ('' !== $value) {
                $values[] = $value;
            }
        }

        return implode($separator, $values);
    }

    /**
     * Return details about the custom-field change that triggered a workflow.
     *
     * Accepted attributes:
     *   - key
     *   - old_value
     *   - new_value
     *   - change_type
     *   - separator
     *
     * [psppno_meta key]
     * [psppno_meta old_value new_value separator=" → "]
     *
     * @param array|string $attrs Shortcode attributes.
     *
     * @return string
     */
    public function handle_psppno_meta($attrs)
    {
        if (! is_array($attrs)) {
            $attrs = empty($attrs) ? [] : [$attrs];
        }

        if (empty($attrs)) {
            $attrs[] = 'new_value';
        }

        $separator = isset($attrs['separator'])
            ? (string) $attrs['separator']
            : ', ';
        $params = isset($this->event_args['params'])
            ? (array) $this->event_args['params']
            : [];
        $fieldMap = [
            'key' => 'meta_key',
            'old_value' => 'meta_old_value',
            'new_value' => 'meta_new_value',
            'change_type' => 'meta_change_type',
        ];
        $values = [];

        foreach ($attrs as $index => $field) {
            if ('separator' === $index) {
                continue;
            }

            if (! is_scalar($field)) {
                continue;
            }

            $field = sanitize_key((string) $field);
            if (! isset($fieldMap[$field])) {
                continue;
            }

            $eventField = $fieldMap[$field];

            if (in_array($field, ['old_value', 'new_value'], true)) {
                $metaKey = isset($params['meta_key']) && is_scalar($params['meta_key'])
                    ? (string) $params['meta_key']
                    : '';

                if (! $this->is_shortcode_meta_key_allowed($metaKey, $this->get_post())) {
                    continue;
                }
            }

            $value = isset($params[$eventField]) ? $params[$eventField] : '';
            $values[] = apply_filters(
                'publishpress_notifications_shortcode_meta_data',
                Custom_Field_Comparator::normalize_value($value),
                $field,
                $params,
                $attrs
            );
        }

        return implode($separator, $values);
    }

    /**
     * Set the instance properties
     *
     * @param WP_Post $workflow_post
     * @param array $event_args
     */
    protected function set_properties($workflow_post, $event_args)
    {
        $this->workflow_post  = $workflow_post;
        $this->event_args     = $event_args;
        $this->can_list_users = null;
    }

    /**
     * Returns the user who triggered the workflow for notification.
     * You can specify which user's property should be printed:
     *
     * [psppno_actor display_name]
     *
     * @param array $attrs
     *
     * @return string
     */
    public function handle_psppno_actor($attrs)
    {
        $user = $this->get_actor();

        return $this->get_user_data($user, $attrs);
    }

    /**
     * Returns the current user, the actor of the action
     *
     * @return bool|WP_User
     */
    protected function get_actor()
    {
        return get_user_by('ID', $this->event_args['user_id']);
    }

    /**
     * Returns the user's info. You can specify which user's property should be
     * printed passing that on the $attrs.
     *
     * If more than one attribute is given, we returns all the data
     * separated by comma (default) or specified separator, in the order it was
     * received.
     *
     * If no attribute is provided, we use display_name as default.
     *
     * Accepted attributes:
     *   - id
     *   - login
     *   - url
     *   - display_name
     *   - first_name
     *   - last_name
     *   - email
     *   - separator
     *
     * @param WP_User $user
     * @param array $attrs
     *
     * @return string
     */
    protected function get_user_data($user, $attrs)
    {
        if (! is_object($user)) {
            return '';
        }

        if (!is_array($attrs)) {
            if (!empty($attrs)) {
                $attrs[] = $attrs;
            } else {
                $attrs = [];
            }
        }

        // No attributes? Set the default one.
        if (empty($attrs)) {
            $attrs[] = 'display_name';
        }

        // Set the separator
        if (!isset($attrs['separator'])) {
            $attrs['separator'] = ', ';
        }

        // Get the user's info
        $info = [];

        foreach ($attrs as $index => $field) {
            $data = $this->get_user_field($user, $field, $attrs);

            if (false !== $data) {
                $info[] = $data;
            }
        }

        return implode($attrs['separator'], $info);
    }

    private function get_user_field($user, $field, $attrs, $allow_email = false)
    {
        $result = false;

        if (empty($field)) {
            $field = 'name';
        }

        if ($this->user_field_is_redacted($field, $allow_email)) {
            return '';
        }

        switch ($field) {
            case 'id':
                $result = $user->ID;
                break;

            case 'login':
                $result = $user->user_login;
                break;

            case 'url':
                $result = $user->user_url;
                break;

            case 'name':
            case 'display_name':
                $result = $user->display_name;
                break;

            case 'first_name':
                $result = $user->first_name;
                break;

            case 'last_name':
                $result = $user->last_name;
                break;

            case 'email':
                $result = $user->user_email;
                break;

            case 'nickname':
                $result = $user->nickname;
                break;

            default:
                $custom = apply_filters(
                    'publishpress_notif_shortcode_user_data',
                    false,
                    $field,
                    $user,
                    $attrs
                );
                if ($custom) {
                    $result = $custom;
                }
                break;
        }

        return $result;
    }

    /**
     * User fields that stay blank unless the workflow's last editor can list users.
     *
     * @return string[]
     */
    private function get_sensitive_user_fields()
    {
        $fields = apply_filters(
            'publishpress_notif_shortcode_sensitive_user_fields',
            ['id', 'login', 'url', 'email', 'nickname']
        );

        if (!is_array($fields)) {
            return ['id', 'login', 'url', 'email', 'nickname'];
        }

        return $fields;
    }

    /**
     * @param string $field
     * @param bool   $allow_email Receiver email is already the message To.
     *
     * @return bool
     */
    private function user_field_is_redacted($field, $allow_email = false)
    {
        if ('name' === $field) {
            $field = 'display_name';
        }

        if ($allow_email && 'email' === $field) {
            return false;
        }

        if (!in_array($field, $this->get_sensitive_user_fields(), true)) {
            return false;
        }

        return !$this->workflow_editor_can_list_users();
    }

    /**
     * Whether an event shortcode would print private details of a person.
     *
     * @param string $group Event shortcode group.
     * @param string $field Requested field.
     *
     * @return bool
     */
    private function event_field_is_redacted($group, $field)
    {
        if (in_array($group, ['user', 'customer'], true)) {
            return in_array($field, ['ip_address', 'attempted_login'], true)
                ? ! $this->workflow_editor_can_list_users()
                : $this->user_field_is_redacted($field);
        }

        $privateFields = [
            'order' => ['billing_email', 'billing_phone'],
            'cart_subscription' => ['customer_email'],
            'review' => ['author_email'],
        ];

        return isset($privateFields[$group])
            && in_array($field, $privateFields[$group], true)
            && ! $this->workflow_editor_can_list_users();
    }

    /**
     * Send often runs from cron, so this checks the last editor, not the current user.
     *
     * @return bool
     */
    private function workflow_editor_can_list_users()
    {
        if (null !== $this->can_list_users) {
            return $this->can_list_users;
        }

        $this->can_list_users = false;

        if (empty($this->workflow_post) || empty($this->workflow_post->ID)) {
            return false;
        }

        $user_id = (int) get_post_meta($this->workflow_post->ID, '_edit_last', true);

        if ($user_id > 0 && user_can($user_id, 'list_users')) {
            $this->can_list_users = true;
        }

        return $this->can_list_users;
    }

    /**
     * Returns data from the receiver, if available.
     * Available attributes:
     *   - name (display_name - default)
     *   - email (always this recipient; it is already the To address)
     *   - first_name
     *   - last_name
     *   - login
     *   - nickname
     *   - id
     *   - url
     *
     * [psppno_receiver name]
     *
     * @param array $attrs
     *
     * @return string
     */
    public function handle_psppno_receiver($attrs)
    {
        $receiver = $this->cache_receiver;

        // Decide what field to display. Only the positional attribute is read.
        $field = 'name';

        if (!empty($attrs) && isset($attrs[0])) {
            $whitelist = [
                'name',
                'email',
                'first_name',
                'last_name',
                'login',
                'nickname',
                'id',
                'url',
            ];

            if (in_array($attrs[0], $whitelist, true)) {
                $field = $attrs[0];
            }
        }

        if (is_numeric($receiver)) {
            // Do we have an user?
            $user   = get_user_by('id', $receiver);
            $result = '';

            // Email stays: it is the address already used as To for this receiver.
            if ($this->user_field_is_redacted($field, 'email' === $field)) {
                $result = '';
            } else {
                switch ($field) {
                    case 'name':
                        $result = $user->display_name;
                        break;

                    case 'first_name':
                        $result = $user->first_name;
                        break;

                    case 'last_name':
                        $result = $user->last_name;
                        break;

                    case 'login':
                        $result = $user->user_login;
                        break;

                    case 'nickname':
                        $result = $user->nickname;
                        break;

                    case 'id':
                        $result = $user->ID;
                        break;

                    case 'url':
                        $result = $user->user_url;
                        break;

                    default:
                        $result = $user->user_email;
                        break;
                }

                if (empty($result)) {
                    $result = $user->display_name;
                }
            }
        } else {
            $result = $receiver;

            // Do we have an email address?
            if (strpos($receiver, '@') > 0) {
                // Do we have a name?
                $separatorPos = strpos($receiver, '/');
                if ($separatorPos > 0) {
                    if (in_array('name', $attrs)) {
                        $result = substr($receiver, 0, $separatorPos);
                    } else {
                        $result = substr($receiver, $separatorPos + 1, strlen($receiver));
                    }
                }
            }
        }

        return $result;
    }

    /**
     * Returns the info from the post related to the notification.
     * You can specify which post's property should be printed:
     *
     * [psppno_post title]
     *
     * If no attribute is provided, we use title as default.
     *
     * Accepted attributes:
     *   - id
     *   - title
     *   - url
     *
     * @param array $attrs
     *
     * @return string
     */
    public function handle_psppno_post($attrs)
    {
        $post = $this->get_post();

        return $this->get_post_data($post, $attrs);
    }

    /**
     * Returns the post related to the notification.
     *
     * @return WP_Post
     */
    protected function get_post()
    {
        $postId = isset($this->event_args['params']['post_id'])
            ? absint($this->event_args['params']['post_id'])
            : 0;

        return $postId ? get_post($postId) : null;
    }

    /**
     * Returns the post's info. You can specify which post's property should be
     * printed passing that on the $attrs.
     *
     * If more than one attribute is given, we returns all the data
     * separated by comma (default) or specified separator, in the order it was
     * received.
     *
     * If no attribute is provided, we use title as default.
     *
     * Accepted attributes:
     *   - id
     *   - title
     *   - permalink
     *   - date
     *   - time
     *   - old_status
     *   - new_status
     *   - separator
     *   - edit_link
     *
     * @param WP_Post $post
     * @param array $attrs
     *
     * @return string
     * @throws Exception
     *
     */
    protected function get_post_data($post, $attrs)
    {
        if (empty($post) || is_wp_error($post)) {
            return '';
        }

        // No attributes? Set the default one.
        if (empty($attrs)) {
            $attrs = ['title'];
        }

        // Set the separator
        if (!isset($attrs['separator'])) {
            $attrs['separator'] = ', ';
        }

        // Get the post's info
        $info = [];

        foreach ($attrs as $field) {
            $data = $this->get_post_field($post, $field, $attrs);

            if (false !== $data) {
                $info[] = $data;
            }
        }

        return implode($attrs['separator'], $info);
    }

    private function get_post_field($post, $field, $attrs)
    {
        $publishpress = $this->get_service('publishpress');

        $result = false;

        if (is_null($field)) {
            $field = 'title';
        }

        switch ($field) {
            case 'id':
                $result = $post->ID;
                break;

            case 'title':
                $result = $post->post_title;
                break;

            case 'post_type':
                $postType = get_post_type_object($post->post_type);

                if (!empty($postType) && !is_wp_error($postType)) {
                    $result = $postType->labels->singular_name;
                }
                break;

            case 'permalink':
                $result = get_permalink($post->ID);
                break;

            case 'date':
                $result = get_the_date('', $post);
                break;

            case 'time':
                $result = get_the_time('', $post);
                break;

            case 'old_status':
            case 'new_status':
                $status_name = apply_filters('publishpress_notifications_status', $this->event_args['params'][$field], $post);

                $status = $publishpress->getPostStatusBy(
                    'slug',
                    $status_name
                );

                if (empty($status) || 'WP_Error' === get_class($status)) {
                    break;
                }

                $result = $status->label;
                break;

            case 'content':
                $result = $post->post_content;
                break;

            case 'excerpt':
                $result = $post->post_excerpt;
                break;

            case 'edit_link':
                $admin_path = 'post.php?post=' . $post->ID . '&action=edit';
                $result     = htmlspecialchars_decode(admin_url($admin_path));
                break;

            case 'author_display_name':
            case 'author_email':
            case 'author_login':
                $author_data = get_userdata($post->post_author);

                $field_map = [
                    'author_display_name' => 'display_name',
                    'author_email'        => 'user_email',
                    'author_login'        => 'user_login',
                ];

                $gate_map = [
                    'author_display_name' => 'display_name',
                    'author_email'        => 'email',
                    'author_login'        => 'login',
                ];

                $user_field = $field_map[$field];
                $data       = $author_data->{$user_field};

                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Planner-compatible public hook kept for backward compatibility.
                $result = apply_filters('pp_get_author_data', $data, $field, $post);

                if ($this->user_field_is_redacted($gate_map[$field])) {
                    $result = '';
                }
                break;

            default:
                // Meta data attribute
                if (0 === strpos($field, 'meta')) {
                    $arr = explode(':', $field);
                    if (!empty($arr[1])) {
                        if (substr_count($arr[1], '.')) {
                            $meta_fragments = explode('.', $arr[1]);

                            $meta_name      = $meta_fragments[0];
                            $meta_sub_field = $meta_fragments[1];
                        } else {
                            $meta_name      = $arr[1];
                            $meta_sub_field = null;
                        }

                        if (!$this->is_shortcode_meta_key_allowed($meta_name, $post)) {
                            break;
                        }

                        $meta = get_post_meta($post->ID, $meta_name, true);
                        if ($meta && is_scalar($meta)) {
                            if ('meta-date' == $arr[0]) {
                                $result = date_i18n(get_option('date_format'), $meta);
                            } elseif ('meta-relationship' == $arr[0] || 'meta-post' == $arr[0]) {
                                $rel_post = get_post((int)$meta);

                                if (!empty($rel_post) && !is_wp_error($rel_post)) {
                                    $result = $this->get_post_field($rel_post, $meta_sub_field, $attrs);
                                }
                            } elseif ('meta-user' == $arr[0] || strpos($meta_name, '_pp_editorial_meta_user') === 0) {
                                $rel_user = get_user_by('ID', (int)$meta);

                                if (!empty($rel_user) && !is_wp_error($rel_user)) {
                                    $result = $this->get_user_field($rel_user, $meta_sub_field, $attrs);
                                }
                            } else {
                                $result = $meta;
                            }
                        } elseif (is_array($meta)) {
                            if (!empty($meta)) {
                                switch ($arr[0]) {
                                    case 'meta-post':
                                    case 'meta-relationship':
                                        if (is_null($meta_sub_field)) {
                                            $meta_sub_field = 'title';
                                        }

                                        $rel_result = [];

                                        foreach ($meta as $rel_post_ID) {
                                            $rel_post = get_post($rel_post_ID);

                                            if (!empty($rel_post) && !is_wp_error($rel_post)) {
                                                $rel_result[] = $this->get_post_field($rel_post, $meta_sub_field, $attrs);
                                            }
                                        }

                                        if (!empty($rel_result)) {
                                            $result = implode($attrs['separator'], $rel_result);
                                        }
                                        break;

                                    case 'meta-link':
                                        $result = sprintf(
                                            '<a href="%s" target="%s">%s</a>',
                                            $meta['url'],
                                            $meta['target'],
                                            $meta['title']
                                        );
                                        break;

                                    case 'meta-term':
                                        if (is_null($meta_sub_field)) {
                                            $meta_sub_field = 'name';
                                        }

                                        $rel_result = [];

                                        foreach ($meta as $rel_term_ID) {
                                            $rel_term = get_term($rel_term_ID);

                                            if (!empty($rel_term) && !is_wp_error($rel_term)) {
                                                $rel_result[] = $this->get_term_field($rel_term, $meta_sub_field, $attrs);
                                            }
                                        }

                                        if (!empty($rel_result)) {
                                            $result = implode($attrs['separator'], $rel_result);
                                        }
                                        break;

                                    case 'meta-user':
                                        if (is_null($meta_sub_field)) {
                                            $meta_sub_field = 'name';
                                        }

                                        $rel_result = [];

                                        foreach ($meta as $rel_user_ID) {
                                            $rel_user = get_user_by('ID', $rel_user_ID);

                                            if (!empty($rel_user) && !is_wp_error($rel_user)) {
                                                $rel_result[] = $this->get_user_field($rel_user, $meta_sub_field, $attrs);
                                            }
                                        }

                                        if (!empty($rel_result)) {
                                            $result = implode($attrs['separator'], $rel_result);
                                        }
                                        break;
                                }
                            }
                        }
                    }
                } else {
                    $custom = apply_filters(
                        'publishpress_notif_shortcode_post_data',
                        false,
                        $field,
                        $post,
                        $attrs
                    );
                    if ($custom) {
                        $result = $custom;
                    }
                }

                break;
        }

        return $result;
    }

    private function get_term_field($term, $field, $attrs)
    {
        $result = false;

        if (is_null($field)) {
            $field = 'name';
        }

        switch ($field) {
            case 'id':
                $result = $term->term_id;
                break;

            case 'name':
                $result = $term->name;
                break;

            case 'slug':
                $result = $term->slug;
                break;

            default:
                $custom = apply_filters(
                    'publishpress_notif_shortcode_term_data',
                    false,
                    $field,
                    $term,
                    $attrs
                );
                if ($custom) {
                    $result = $custom;
                }
        }

        return $result;
    }

    /**
     * Returns the info from the post related to the workflow.
     * You can specify which workflow's property should be printed:
     *
     * [psppno_workflow title]
     *
     * If no attribute is provided, we use title as default.
     *
     * Accepted attributes:
     *   - id
     *   - title
     *
     * @param array $attrs
     *
     * @return string
     */
    public function handle_psppno_workflow($attrs)
    {
        if (is_string($attrs)) {
            $attrs = [$attrs];
        }

        $post = $this->workflow_post;

        // No attributes? Set the default one.
        if (empty($attrs) || empty($attrs[0])) {
            $attrs[] = 'title';
        }

        // Set the separator
        if (!isset($attrs['separator'])) {
            $attrs['separator'] = ', ';
        }

        // Get the post's info
        $info = [];

        foreach ($attrs as $index => $item) {
            switch ($item) {
                case 'id':
                    $info[] = $post->ID;
                    break;

                case 'title':
                    $info[] = $post->post_title;
                    break;

                default:
                    break;
            }
        }

        return implode($attrs['separator'], $info);
    }

    /**
     * Return data from the standard comment that triggered the workflow.
     *
     * [psppno_comment content]
     *
     * @param array $attrs Requested comment fields.
     *
     * @return string
     */
    public function handle_psppno_comment($attrs)
    {
        if (empty($attrs)) {
            $attrs = ['content'];
        }

        if (! isset($attrs['separator'])) {
            $attrs['separator'] = ', ';
        }

        $commentId = isset($this->event_args['params']['comment_id'])
            ? absint($this->event_args['params']['comment_id'])
            : 0;
        $comment = get_comment($commentId);

        if (! $comment instanceof \WP_Comment) {
            return '';
        }

        return $this->parse_comment($comment, $attrs);
    }

    /**
     * Return data from the WordPress Note that triggered the workflow.
     *
     * [psppno_note content]
     *
     * @param array $attrs Requested Note fields.
     *
     * @return string
     */
    public function handle_psppno_note($attrs)
    {
        $commentId = isset($this->event_args['params']['comment_id'])
            ? absint($this->event_args['params']['comment_id'])
            : 0;
        $comment = get_comment($commentId);

        if (
            ! $comment instanceof \WP_Comment
            || 'note' !== (string) $comment->comment_type
        ) {
            return '';
        }

        return $this->handle_psppno_comment($attrs);
    }

    /**
     * Returns the info from the comment related to the workflow.
     * You can specify which comment's property should be printed:
     *
     * [psppno_comment content]
     *
     * If no attribute is provided, we use content as default.
     *
     * Accepted attributes:
     *   - id
     *   - content
     *   - author
     *   - author_email
     *   - author_url
     *   - author_ip
     *   - date
     *
     * @param array $attrs
     *
     * @return string
     */
    public function handle_psppno_edcomment($attrs)
    {
        // No attributes? Set the default one.
        if (empty($attrs)) {
            $attrs   = [];
            $attrs[] = 'content';
        }

        // Set the separator
        if (!isset($attrs['separator'])) {
            $attrs['separator'] = ', ';
        }

        // Set the number of comments to return
        if (!isset($attrs['number'])) {
            $attrs['number'] = 1;
        } else {
            $attrs['number'] = (int)$attrs['number'];
        }

        if (empty($attrs['number'])) {
            $attrs['number'] = 1;
        }

        $post = $this->get_post();

        if (!empty($post) && !is_wp_error($post)) {
            $comments = get_comments(
                [
                    'post_id' => $post->ID,
                    'status'  => 'editorial-comment',
                    'number'  => $attrs['number'],
                    'orderby' => 'comment_post_ID',
                    'order'   => 'DESC',
                ]
            );

            if (!empty($comments) && !is_wp_error($comments)) {
                $commentIds = [];

                foreach ($comments as $comment) {
                    $commentIds[] = $this->parse_comment($comment, $attrs);
                }

                $commentIds = array_reverse($commentIds);

                return implode('<br /><br />', $commentIds);
            }
        }

        return '';
    }

    private function parse_comment($comment, $attrs)
    {
        // Get the post's info
        $info = [];
        $parentComment = (int) $comment->comment_parent > 0
            ? get_comment($comment->comment_parent)
            : null;

        foreach ($attrs as $index => $item) {
            switch ($item) {
                case 'id':
                    $info[] = $comment->comment_ID;
                    break;

                case 'content':
                    $info[] = $comment->comment_content;
                    break;

                case 'author':
                    $info[] = $comment->comment_author;
                    break;

                case 'author_email':
                    $author_email = $comment->comment_author_email;

                    if ($this->user_field_is_redacted('email')) {
                        $author_email = '';
                    }

                    $info[] = $author_email;
                    break;

                case 'author_url':
                    $info[] = $comment->comment_author_url;
                    break;

                case 'author_ip':
                    if (isset($comment->comment_author_ip)) {
                        $author_ip = $comment->comment_author_ip;
                    } else {
                        $author_ip = $comment->comment_author_IP;
                    }

                    if (!$this->workflow_editor_can_list_users()) {
                        $author_ip = '';
                    }

                    $info[] = $author_ip;
                    break;

                case 'date':
                    $info[] = $comment->comment_date;
                    break;

                case 'status':
                    $info[] = wp_get_comment_status($comment);
                    break;

                case 'type':
                    $info[] = '' !== $comment->comment_type
                        ? $comment->comment_type
                        : 'comment';
                    break;

                case 'parent_id':
                    $info[] = (int) $comment->comment_parent;
                    break;

                case 'parent_author':
                    if ($parentComment instanceof \WP_Comment) {
                        $info[] = $parentComment->comment_author;
                    }
                    break;

                case 'parent_author_email':
                    if ($parentComment instanceof \WP_Comment && $this->workflow_editor_can_list_users()) {
                        $info[] = $parentComment->comment_author_email;
                    }
                    break;

                case 'parent_content':
                    if ($parentComment instanceof \WP_Comment) {
                        $info[] = $parentComment->comment_content;
                    }
                    break;

                case 'permalink':
                    $info[] = 'note' === (string) $comment->comment_type
                        ? admin_url(
                            'post.php?post='
                            . absint($comment->comment_post_ID)
                            . '&action=edit'
                        )
                        : get_comment_link($comment);
                    break;

                case 'edit_link':
                    $info[] = 'note' === (string) $comment->comment_type
                        ? admin_url(
                            'post.php?post='
                            . absint($comment->comment_post_ID)
                            . '&action=edit'
                        )
                        : get_edit_comment_link($comment->comment_ID);
                    break;

                default:
                    break;
            }
        }

        return implode($attrs['separator'], $info);
    }

    /**
     * @param string $content
     * @param mixed $receiver
     */
    public function setReceiverForShortcode($content, $receiver)
    {
        $this->cache_receiver = $receiver;
    }

    /**
     * Removes the shortcodes
     */
    public function unregister()
    {
        remove_shortcode('psppno_actor');
        remove_shortcode('psppno_post');
        remove_shortcode('psppno_workflow');
        remove_shortcode('psppno_comment');
        remove_shortcode('psppno_note');
        remove_shortcode('psppno_edcomment');
        remove_shortcode('psppno_meta');
        remove_shortcode('psppno_receiver');
        remove_shortcode('psppno_event');
        remove_shortcode('psppno_media');
        remove_shortcode('psppno_term');
        remove_shortcode('psppno_site');
        remove_shortcode('psppno_user');
        remove_shortcode('psppno_update');
        remove_shortcode('psppno_order');
        remove_shortcode('publishpress_notifications_cart_subscription');
        remove_shortcode('psppno_customer');
        remove_shortcode('psppno_product');
        remove_shortcode('psppno_coupon');
        remove_shortcode('psppno_review');
        remove_shortcode('psppno_custom_field');

        $this->cleanup();
    }

    /**
     * Cleanup the data
     */
    protected function cleanup()
    {
        $this->workflow_post  = null;
        $this->event_args     = null;
        $this->can_list_users = null;
    }

    /**
     * Editorial metadata prefix. Protected, but notifications are meant to print it.
     *
     * @return string
     */
    private function get_editorial_meta_prefix()
    {
        if (class_exists('PP_Editorial_Metadata')) {
            return \PP_Editorial_Metadata::metadata_postmeta_key;
        }

        return '_pp_editorial_meta';
    }

    /**
     * @param string $meta_key
     *
     * @return bool
     */
    private function is_editorial_meta_key($meta_key)
    {
        $prefix = $this->get_editorial_meta_prefix();

        if (!is_string($prefix) || '' === $prefix) {
            return false;
        }

        return $meta_key === $prefix || 0 === strpos($meta_key, $prefix . '_');
    }

    /**
     * meta:<key> is printed only when the key is allowlisted.
     *
     * Editorial metadata keys are allowed. Every other key must be named in the
     * Notifications setting or publishpress_notif_shortcode_meta_keys.
     *
     * @param string  $meta_key
     * @param WP_Post|null $post
     *
     * @return bool
     */
    private function is_shortcode_meta_key_allowed($meta_key, $post)
    {
        $meta_key = (string) $meta_key;

        if ('' === $meta_key) {
            return false;
        }

        if ($this->is_editorial_meta_key($meta_key)) {
            return true;
        }

        $allowed_keys = apply_filters(
            'publishpress_notif_shortcode_meta_keys',
            $this->configured_shortcode_meta_keys(),
            $post
        );

        if (!is_array($allowed_keys)) {
            return false;
        }

        return in_array($meta_key, $allowed_keys, true);
    }

    /**
     * Keys saved on the Notifications settings screen.
     *
     * @return string[]
     */
    private function configured_shortcode_meta_keys()
    {
        if (!class_exists('PP_Notifications')) {
            return [];
        }

        return self::sanitize_shortcode_meta_keys(\PP_Notifications::getOption('shortcode_meta_keys'));
    }

    /**
     * Keep exact key names. Drop blanks and wildcards.
     *
     * @param mixed $raw
     *
     * @return string[]
     */
    public static function sanitize_shortcode_meta_keys($raw)
    {
        if (is_array($raw)) {
            $parts = $raw;
        } else {
            $parts = preg_split('/[,\r\n]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY);
        }

        if (!is_array($parts)) {
            return [];
        }

        $keys = [];

        foreach ($parts as $part) {
            $key = trim((string) $part);

            if ('' === $key || false !== strpos($key, '*')) {
                continue;
            }

            if (!preg_match('/^[A-Za-z0-9_-]+$/', $key)) {
                continue;
            }

            $keys[] = $key;
        }

        return array_values(array_unique($keys));
    }
}
