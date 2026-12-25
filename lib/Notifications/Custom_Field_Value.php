<?php
/**
 * Resolve and format custom-field values for notification shortcodes.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications;

defined('ABSPATH') || exit;

class Custom_Field_Value
{
    /**
     * Return a custom-field value for an event object.
     *
     * @param string $objectType Post, user, term, receiver, or actor.
     * @param string $key Metadata key.
     * @param array  $eventArgs Workflow event arguments.
     * @param mixed  $receiver Current notification receiver.
     *
     * @return mixed
     */
    public static function get($objectType, $key, $eventArgs, $receiver = null)
    {
        $objectType = static::sanitize_object_type($objectType);
        $key = is_scalar($key) ? substr((string) $key, 0, 191) : '';
        $eventArgs = is_array($eventArgs) ? $eventArgs : [];
        $params = isset($eventArgs['params']) && is_array($eventArgs['params'])
            ? $eventArgs['params']
            : [];
        $objectId = static::get_object_id(
            $objectType,
            $eventArgs,
            $receiver
        );

        if ('' === $key || $objectId < 1) {
            return '';
        }

        $snapshotKey = $objectType . '_meta_snapshot';
        if ('receiver' === $objectType || 'actor' === $objectType) {
            $snapshotKey = 'user_meta_snapshot';
        }
        if (
            isset($params[$snapshotKey])
            && is_array($params[$snapshotKey])
            && array_key_exists($key, $params[$snapshotKey])
        ) {
            return static::collapse_metadata_values($params[$snapshotKey][$key]);
        }

        switch ($objectType) {
            case 'post':
                return get_post_meta($objectId, $key, true);

            case 'term':
                return get_term_meta($objectId, $key, true);

            case 'user':
            case 'receiver':
            case 'actor':
                return get_user_meta($objectId, $key, true);
        }

        return '';
    }

    /**
     * Return the object ID represented by the current event.
     *
     * @param string $objectType Post, user, term, receiver, or actor.
     * @param array  $eventArgs Workflow event arguments.
     * @param mixed  $receiver Current notification receiver.
     *
     * @return int
     */
    public static function get_object_id($objectType, $eventArgs, $receiver = null)
    {
        $objectType = static::sanitize_object_type($objectType);
        $eventArgs = is_array($eventArgs) ? $eventArgs : [];
        $params = isset($eventArgs['params']) && is_array($eventArgs['params'])
            ? $eventArgs['params']
            : [];

        if ('post' === $objectType) {
            return isset($params['post_id']) ? absint($params['post_id']) : 0;
        }

        if ('term' === $objectType) {
            if (isset($params['term_id'])) {
                return absint($params['term_id']);
            }

            return isset($params['object_type'])
                && 'term' === sanitize_key($params['object_type'])
                && isset($params['object_id'])
                ? absint($params['object_id'])
                : 0;
        }

        if ('actor' === $objectType) {
            return isset($eventArgs['user_id']) ? absint($eventArgs['user_id']) : 0;
        }

        if ('receiver' === $objectType) {
            if (is_object($receiver)) {
                if (isset($receiver->ID)) {
                    return absint($receiver->ID);
                }
                if (isset($receiver->id)) {
                    return absint($receiver->id);
                }
            }
            if (is_numeric($receiver)) {
                return absint($receiver);
            }
            if (is_scalar($receiver) && is_email((string) $receiver)) {
                $user = get_user_by('email', sanitize_email((string) $receiver));

                return $user instanceof \WP_User ? (int) $user->ID : 0;
            }

            return 0;
        }

        if (isset($params['affected_user_id'])) {
            return absint($params['affected_user_id']);
        }
        if (isset($params['customer_id'])) {
            return absint($params['customer_id']);
        }

        return isset($params['object_type'])
            && in_array(
                sanitize_key($params['object_type']),
                ['user', 'customer'],
                true
            )
            && isset($params['object_id'])
            ? absint($params['object_id'])
            : 0;
    }

    /**
     * Format a metadata value for an email subject or body.
     *
     * Supported types: text, array, url, attachment, timestamp, date, post,
     * user, term, boolean, and html.
     *
     * @param mixed  $value Raw metadata value.
     * @param string $type Value type.
     * @param string $format Optional output format.
     * @param string $separator Separator for multi-value fields.
     *
     * @return string
     */
    public static function format($value, $type = 'text', $format = '', $separator = ', ')
    {
        $value = maybe_unserialize($value);
        $type = sanitize_key($type);
        $format = is_scalar($format) ? substr((string) $format, 0, 100) : '';
        $separator = is_scalar($separator)
            ? substr(
                preg_replace(
                    '/[\x00-\x1F\x7F]/',
                    '',
                    preg_replace('/<[^>]*>/', '', (string) $separator)
                ),
                0,
                100
            )
            : ', ';

        if ('' === $separator) {
            $separator = ', ';
        }

        switch ($type) {
            case 'array':
            case 'checkbox':
            case 'radio':
                return static::format_array($value, $format, $separator);

            case 'url':
                return static::format_url($value, $format);

            case 'attachment':
            case 'image':
            case 'file':
                return static::format_related_values(
                    $value,
                    'attachment',
                    $format ?: 'url',
                    $separator
                );

            case 'timestamp':
                return static::format_date($value, $format, true);

            case 'date':
                return static::format_date($value, $format, false);

            case 'post':
            case 'relationship':
                return static::format_related_values(
                    $value,
                    'post',
                    $format ?: 'title',
                    $separator
                );

            case 'user':
                return static::format_related_values(
                    $value,
                    'user',
                    $format ?: 'display_name',
                    $separator
                );

            case 'term':
            case 'taxonomy':
                return static::format_related_values(
                    $value,
                    'term',
                    $format ?: 'name',
                    $separator
                );

            case 'boolean':
            case 'true_false':
                return static::is_truthy($value)
                    ? __('Yes', 'publishpress')
                    : __('No', 'publishpress');

            case 'html':
            case 'wysiwyg':
                return wp_kses_post(is_scalar($value) ? (string) $value : '');

            case 'text':
            default:
                if (is_array($value)) {
                    return static::format_array($value, '', $separator);
                }

                return is_scalar($value)
                    ? sanitize_textarea_field(wp_strip_all_tags((string) $value))
                    : '';
        }
    }

    /**
     * Normalize one metadata object type.
     *
     * @param string $objectType Requested type.
     *
     * @return string
     */
    private static function sanitize_object_type($objectType)
    {
        $objectType = sanitize_key($objectType);

        return in_array(
            $objectType,
            ['post', 'user', 'term', 'receiver', 'actor'],
            true
        ) ? $objectType : 'post';
    }

    /**
     * Convert WordPress's array-of-values snapshots to the single-value shape.
     *
     * @param mixed $value Snapshot value.
     *
     * @return mixed
     */
    private static function collapse_metadata_values($value)
    {
        if (is_array($value) && 1 === count($value)) {
            return maybe_unserialize(reset($value));
        }

        if (is_array($value)) {
            return array_map('maybe_unserialize', $value);
        }

        return maybe_unserialize($value);
    }

    /**
     * Format an array or array-like field.
     *
     * @param mixed  $value Raw value.
     * @param string $format Output format.
     * @param string $separator Item separator.
     *
     * @return string
     */
    private static function format_array($value, $format, $separator)
    {
        $values = is_array($value) ? $value : [$value];
        if ('json' === sanitize_key($format)) {
            return wp_json_encode($values);
        }

        $formatted = [];
        array_walk_recursive(
            $values,
            function ($item) use (&$formatted) {
                if (is_scalar($item)) {
                    $formatted[] = sanitize_textarea_field(
                        wp_strip_all_tags((string) $item)
                    );
                }
            }
        );

        return implode($separator, array_filter($formatted, 'strlen'));
    }

    /**
     * Format a URL or an optional HTML link.
     *
     * @param mixed  $value Raw URL.
     * @param string $format URL or link.
     *
     * @return string
     */
    private static function format_url($value, $format)
    {
        $url = is_scalar($value) ? esc_url((string) $value) : '';
        if ('' === $url || 'link' !== sanitize_key($format)) {
            return $url;
        }

        return sprintf(
            '<a href="%1$s">%2$s</a>',
            esc_url($url),
            esc_html($url)
        );
    }

    /**
     * Format a timestamp or date value using the site timezone.
     *
     * @param mixed  $value Raw date value.
     * @param string $format PHP date format.
     * @param bool   $isTimestamp Whether the value is a Unix timestamp.
     *
     * @return string
     */
    private static function format_date($value, $format, $isTimestamp)
    {
        if (! is_scalar($value) || '' === (string) $value) {
            return '';
        }

        if ($isTimestamp && is_numeric($value)) {
            $timestamp = (int) $value;
        } elseif (preg_match('/^\d{8}$/', (string) $value)) {
            $date = \DateTime::createFromFormat('!Ymd', (string) $value);
            $timestamp = $date ? $date->getTimestamp() : 0;
        } else {
            $timestamp = strtotime((string) $value);
        }

        if (! $timestamp) {
            return '';
        }

        $format = '' !== $format ? $format : get_option('date_format');

        return sanitize_text_field(date_i18n($format, $timestamp));
    }

    /**
     * Format related attachment, post, user, or term IDs.
     *
     * @param mixed  $value Raw ID or list of IDs.
     * @param string $objectType Related object type.
     * @param string $format Output field.
     * @param string $separator Item separator.
     *
     * @return string
     */
    private static function format_related_values($value, $objectType, $format, $separator)
    {
        if (is_array($value) && static::is_related_object_array($value)) {
            $values = [$value];
        } else {
            $values = is_array($value) ? $value : [$value];
        }
        $formatted = [];

        foreach ($values as $item) {
            if (is_array($item)) {
                if ('attachment' === $objectType && ! empty($item['url'])) {
                    $url = esc_url($item['url']);
                    if ('url' === $format) {
                        $formatted[] = $url;
                        continue;
                    }
                    if ('filename' === $format) {
                        $formatted[] = ! empty($item['filename'])
                            ? sanitize_file_name($item['filename'])
                            : sanitize_file_name(wp_basename($url));
                        continue;
                    }
                    if ('title' === $format) {
                        $formatted[] = ! empty($item['title'])
                            ? sanitize_text_field($item['title'])
                            : sanitize_file_name(wp_basename($url));
                        continue;
                    }
                    if ('link' === $format) {
                        $formatted[] = sprintf(
                            '<a href="%1$s">%2$s</a>',
                            $url,
                            esc_html(
                                ! empty($item['title'])
                                    ? $item['title']
                                    : wp_basename($url)
                            )
                        );
                        continue;
                    }
                }

                if (isset($item['ID'])) {
                    $item = $item['ID'];
                } elseif (isset($item['id'])) {
                    $item = $item['id'];
                } elseif (isset($item['term_id'])) {
                    $item = $item['term_id'];
                }
            }

            if (is_object($item)) {
                if (isset($item->ID)) {
                    $item = $item->ID;
                } elseif (isset($item->term_id)) {
                    $item = $item->term_id;
                }
            }

            $itemId = absint($item);
            if ($itemId < 1) {
                continue;
            }

            $result = static::format_related_value(
                $itemId,
                $objectType,
                sanitize_key($format)
            );
            if ('' !== $result) {
                $formatted[] = $result;
            }
        }

        return implode($separator, $formatted);
    }

    /**
     * Check for an associative ACF-style object value.
     *
     * @param array $value Potential related-object array.
     *
     * @return bool
     */
    private static function is_related_object_array($value)
    {
        return isset($value['ID'])
            || isset($value['id'])
            || isset($value['term_id'])
            || isset($value['url']);
    }

    /**
     * Format one related object.
     *
     * @param int    $objectId Related object ID.
     * @param string $objectType Attachment, post, user, or term.
     * @param string $format Output field.
     *
     * @return string
     */
    private static function format_related_value($objectId, $objectType, $format)
    {
        if ('attachment' === $objectType) {
            $url = wp_get_attachment_url($objectId);
            if ('id' === $format) {
                return (string) $objectId;
            }
            if ('title' === $format) {
                return sanitize_text_field(get_the_title($objectId));
            }
            if ('filename' === $format) {
                return $url ? sanitize_file_name(wp_basename($url)) : '';
            }
            if ('link' === $format && $url) {
                return sprintf(
                    '<a href="%1$s">%2$s</a>',
                    esc_url($url),
                    esc_html(get_the_title($objectId) ?: wp_basename($url))
                );
            }

            return $url ? esc_url($url) : '';
        }

        if ('post' === $objectType) {
            $post = get_post($objectId);
            if (! $post instanceof \WP_Post) {
                return '';
            }
            if ('id' === $format) {
                return (string) $objectId;
            }
            if (in_array($format, ['url', 'permalink'], true)) {
                return esc_url(get_permalink($objectId));
            }
            if ('link' === $format) {
                return sprintf(
                    '<a href="%1$s">%2$s</a>',
                    esc_url(get_permalink($objectId)),
                    esc_html(get_the_title($objectId))
                );
            }

            return sanitize_text_field(get_the_title($objectId));
        }

        if ('user' === $objectType) {
            $user = get_userdata($objectId);
            if (! $user instanceof \WP_User) {
                return '';
            }
            $map = [
                'id' => (string) $user->ID,
                'email' => $user->user_email,
                'login' => $user->user_login,
                'display_name' => $user->display_name,
                'name' => $user->display_name,
            ];

            return isset($map[$format])
                ? sanitize_text_field($map[$format])
                : sanitize_text_field($user->display_name);
        }

        $term = get_term($objectId);
        if (! $term instanceof \WP_Term || is_wp_error($term)) {
            return '';
        }
        if ('id' === $format) {
            return (string) $term->term_id;
        }
        if ('slug' === $format) {
            return sanitize_title($term->slug);
        }
        $termUrl = get_term_link($term);
        if (in_array($format, ['url', 'permalink'], true)) {
            return is_wp_error($termUrl) ? '' : esc_url($termUrl);
        }
        if ('link' === $format && ! is_wp_error($termUrl)) {
            return sprintf(
                '<a href="%1$s">%2$s</a>',
                esc_url($termUrl),
                esc_html($term->name)
            );
        }

        return sanitize_text_field($term->name);
    }

    /**
     * Interpret common custom-field boolean values.
     *
     * @param mixed $value Raw value.
     *
     * @return bool
     */
    private static function is_truthy($value)
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(
            strtolower((string) $value),
            ['1', 'true', 'yes', 'on'],
            true
        );
    }
}
