<?php
/**
 * Safe outbound HTTP delivery for endpoint-based notification channels.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Workflow\Step\Channel;

defined('ABSPATH') || exit;

use WP_Error;

class Endpoint_Client
{
    const TIMEOUT_SECONDS = 10;

    const MAX_REDIRECTS = 3;

    const DEFAULT_WEBHOOK_MAX_PAYLOAD_BYTES = 262144;

    const MAX_WEBHOOK_PAYLOAD_BYTES = 10485760;

    /**
     * Send one JSON payload to a remote endpoint.
     *
     * @param string $channel Channel identifier.
     * @param string $url Endpoint URL.
     * @param array  $payload JSON payload.
     * @param string $secret Optional current HMAC secret.
     * @param array  $options Webhook request and retry options.
     *
     * @return true|WP_Error
     */
    public function send($channel, $url, $payload, $secret = '', $options = [])
    {
        $options = is_array($options) ? $options : [];
        $url = static::sanitize_url($url);
        if ('' === $url) {
            return new WP_Error(
                'publishpress_notifications_invalid_endpoint',
                __('The channel endpoint URL is invalid.', 'publishpress'),
                ['retryable' => false]
            );
        }

        $body = wp_json_encode($payload);
        if (false === $body) {
            return new WP_Error(
                'publishpress_notifications_invalid_payload',
                __('The notification payload could not be encoded.', 'publishpress'),
                ['retryable' => false]
            );
        }

        if ('webhook' === sanitize_key($channel)) {
            /**
             * Filter the maximum encoded webhook request size in bytes.
             *
             * Values are clamped between 1 byte and 10 MiB.
             *
             * @param int $maximumBytes Maximum body size.
             */
            $maximumBytes = (int) apply_filters(
                'publishpress_notifications_webhook_max_payload_bytes',
                static::DEFAULT_WEBHOOK_MAX_PAYLOAD_BYTES
            );
            $maximumBytes = max(1, min(static::MAX_WEBHOOK_PAYLOAD_BYTES, $maximumBytes));

            if (strlen($body) > $maximumBytes) {
                return new WP_Error(
                    'publishpress_notifications_payload_too_large',
                    __('The webhook payload exceeds the configured size limit.', 'publishpress'),
                    [
                        'retryable' => false,
                        'maximum_bytes' => $maximumBytes,
                    ]
                );
            }
        }

        $headers = [
            'Content-Type' => 'application/json; charset=utf-8',
            'Accept' => 'application/json',
            'X-PublishPress-Channel' => sanitize_key($channel),
        ];

        $signingSecrets = isset($options['signing_secrets']) && is_array($options['signing_secrets'])
            ? $options['signing_secrets']
            : [$secret];
        $signingSecrets = array_values(array_filter(array_map(
            static function ($value) {
                return static::limit_text($value, 256);
            },
            $signingSecrets
        )));
        if (! empty($signingSecrets[0])) {
            $headers['X-PublishPress-Signature'] = 'sha256=' . hash_hmac('sha256', $body, $signingSecrets[0]);
        }
        if (! empty($signingSecrets[1])) {
            $headers['X-PublishPress-Signature-Previous'] = 'sha256=' . hash_hmac('sha256', $body, $signingSecrets[1]);
        }

        if ('webhook' === sanitize_key($channel) && ! empty($options['idempotency_key'])) {
            $headers['Idempotency-Key'] = static::limit_text($options['idempotency_key'], 128);
        }

        if ('webhook' === sanitize_key($channel) && isset($options['headers']) && is_array($options['headers'])) {
            $customHeaderBytes = 0;
            foreach (array_slice($options['headers'], 0, 50, true) as $name => $value) {
                if (
                    ! is_string($name)
                    || ! is_scalar($value)
                    || ! preg_match('/^[A-Za-z0-9!#$%&\'*+.^_|~-]+$/', $name)
                    || static::is_reserved_header($name)
                ) {
                    continue;
                }
                $value = sanitize_text_field((string) $value);
                $headerBytes = strlen($name) + strlen($value) + 4;
                if (
                    '' !== $value
                    && strlen($value) <= 2048
                    && $customHeaderBytes + $headerBytes <= 16384
                ) {
                    $headers[$name] = $value;
                    $customHeaderBytes += $headerBytes;
                }
            }
        }

        try {
            $response = wp_safe_remote_post(
                $url,
                [
                    'timeout' => static::TIMEOUT_SECONDS,
                    'redirection' => static::MAX_REDIRECTS,
                    'headers' => $headers,
                    'body' => $body,
                    'data_format' => 'body',
                    'user-agent' => 'PublishPress Planner/' . PUBLISHPRESS_VERSION,
                ]
            );
        } catch (\Throwable $exception) {
            return new WP_Error(
                'publishpress_notifications_endpoint_exception',
                __('The channel endpoint request failed.', 'publishpress'),
                static::get_retry_data($options, 0, true)
            );
        }

        if (is_wp_error($response)) {
            return new WP_Error(
                'publishpress_notifications_endpoint_transport_error',
                __('The channel endpoint request failed.', 'publishpress'),
                static::get_retry_data($options, 0, true)
            );
        }

        $statusCode = (int) wp_remote_retrieve_response_code($response);
        $acceptedStatusCodes = isset($options['accepted_status_codes']) && is_array($options['accepted_status_codes'])
            ? array_filter(
                array_map('absint', $options['accepted_status_codes']),
                static function ($code) {
                    return $code >= 200 && $code < 300;
                }
            )
            : [];
        $accepted = empty($acceptedStatusCodes)
            ? ($statusCode >= 200 && $statusCode < 300)
            : in_array($statusCode, $acceptedStatusCodes, true);
        if (! $accepted) {
            return new WP_Error(
                'publishpress_notifications_endpoint_http_error',
                sprintf(
                    /* translators: %d: HTTP response status code. */
                    __('The channel endpoint returned HTTP %d.', 'publishpress'),
                    $statusCode
                ),
                static::get_retry_data($options, $statusCode)
            );
        }

        if (
            'webhook' === sanitize_key($channel)
            && ! empty($options['require_json_response'])
        ) {
            $responseBody = wp_remote_retrieve_body($response);
            json_decode((string) $responseBody);
            if (JSON_ERROR_NONE !== json_last_error()) {
                return new WP_Error(
                    'publishpress_notifications_endpoint_invalid_response',
                    __('The channel endpoint response did not contain valid JSON.', 'publishpress'),
                    static::get_retry_data($options, $statusCode, false)
                );
            }
        }

        return true;
    }

    /**
     * Build bounded retry metadata without exposing endpoint response content.
     *
     * @param array $options Request settings.
     * @param int   $statusCode HTTP status code.
     * @param bool  $retryable Whether the failure is eligible for retry.
     * @return array<string, mixed>
     */
    private static function get_retry_data($options, $statusCode, $retryable = null)
    {
        $data = [
            'status' => absint($statusCode),
            'retryable' => null === $retryable
                ? (408 === $statusCode || 425 === $statusCode || 429 === $statusCode || $statusCode >= 500 || 0 === $statusCode)
                : (bool) $retryable,
        ];
        foreach (['max_retries', 'retry_delay_seconds'] as $key) {
            if (isset($options[$key]) && is_scalar($options[$key]) && ctype_digit((string) $options[$key])) {
                $data[$key] = absint($options[$key]);
            }
        }

        return $data;
    }

    /**
     * Check headers controlled by the transport.
     *
     * @param string $name Header name.
     * @return bool
     */
    private static function is_reserved_header($name)
    {
        return in_array(
            strtolower($name),
            [
                'accept',
                'content-length',
                'content-type',
                'host',
                'idempotency-key',
                'x-publishpress-channel',
                'x-publishpress-signature',
                'x-publishpress-signature-previous',
            ],
            true
        );
    }

    /**
     * Sanitize and length-limit a secure endpoint URL.
     *
     * The request itself uses wp_safe_remote_post(), which rejects unsafe URLs
     * and protects against loopback/private-network SSRF destinations.
     *
     * @param mixed $url Raw URL.
     *
     * @return string HTTPS URL by default, or HTTP when explicitly enabled by filter.
     */
    public static function sanitize_url($url)
    {
        if (! is_scalar($url)) {
            return '';
        }

        $url = static::limit_text(trim((string) $url), 2048);
        $allowHttp = (bool) apply_filters('publishpress_notifications_allow_http_endpoints', false);
        $allowedSchemes = $allowHttp ? ['http', 'https'] : ['https'];
        $url = esc_url_raw($url, $allowedSchemes);
        $scheme = strtolower((string) wp_parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, $allowedSchemes, true) ? $url : '';
    }

    /**
     * Limit a scalar string without requiring the mbstring extension.
     *
     * @param mixed $value Raw value.
     * @param int   $length Maximum characters.
     *
     * @return string
     */
    public static function limit_text($value, $length)
    {
        if (! is_scalar($value)) {
            return '';
        }

        $value = (string) $value;

        return function_exists('mb_substr')
            ? mb_substr($value, 0, $length)
            : substr($value, 0, $length);
    }
}
