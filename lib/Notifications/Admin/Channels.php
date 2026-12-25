<?php
/**
 * Notification delivery channels screen.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Admin;

defined('ABSPATH') || exit;

use PublishPress\Notifications\Workflow\Step\Channel\Endpoint_Client;
use PublishPress\Notifications\Workflow\Step\Channel\Microsoft_Teams;
use PublishPress\Notifications\Workflow\Step\Channel\Webhook;

/**
 * Channels catalogue, configuration, and test-delivery controller.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 */
class Channels
{
    const PAGE_SLUG = 'publishpress-notifications-channels';

    const OPTION_NAME = 'publishpress_notifications_channel_settings';

    const SETTINGS_GROUP = 'publishpress_notifications_channels';

    const TEST_ACTION = 'publishpress_notifications_test_channel';

    const TEST_NONCE = 'publishpress_notifications_test_channel';

    const WEBHOOK_SECRET_CONSTANT = 'PUBLISHPRESS_NOTIFICATIONS_WEBHOOK_SECRET';

    const WEBHOOK_SECRET_ENVIRONMENT_VARIABLE = 'PUBLISHPRESS_NOTIFICATIONS_WEBHOOK_SECRET';

    /**
     * @var string
     */
    private $pageHook = '';

    /**
     * Register the screen and its assets.
     */
    public function init()
    {
        add_action('admin_menu', [$this, 'register_menu'], 12);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_post_' . static::TEST_ACTION, [$this, 'test_channel']);
    }

    /**
     * Register the endpoint settings shared by the two Free channels.
     */
    public function register_settings()
    {
        $this->ensure_settings_option_is_not_autoloaded();

        register_setting(
            static::SETTINGS_GROUP,
            static::OPTION_NAME,
            [
                'type' => 'array',
                'sanitize_callback' => [__CLASS__, 'sanitize_settings'],
                'default' => [],
            ]
        );
    }

    /**
     * Keep channel endpoint settings out of WordPress's autoloaded options.
     */
    private function ensure_settings_option_is_not_autoloaded()
    {
        global $wpdb;

        $optionValue = get_option(static::OPTION_NAME, null);
        if (null === $optionValue) {
            add_option(static::OPTION_NAME, [], '', false);
            return;
        }

        $autoload = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the option autoload flag to migrate it when needed.
            $wpdb->prepare(
                "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table name; option value is prepared.
                static::OPTION_NAME
            )
        );
        if (in_array($autoload, ['no', 'off', 'auto-off'], true)) {
            return;
        }

        if (function_exists('wp_set_option_autoload')) {
            wp_set_option_autoload(static::OPTION_NAME, false);
            return;
        }

        // WordPress 5.5 compatibility: this setting is written by options.php,
        // whose update_option() call does not expose a per-option autoload flag.
        $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WordPress 5.5 compatibility; option caches are cleared immediately below.
            $wpdb->options,
            ['autoload' => 'no'],
            ['option_name' => static::OPTION_NAME],
            ['%s'],
            ['%s']
        );
        wp_cache_delete(static::OPTION_NAME, 'options');
        wp_cache_delete('alloptions', 'options');
    }

    /**
     * Get the signing secret using deployment configuration before the saved value.
     *
     * Secret values are returned only to the delivery code and are never displayed.
     *
     * @return string
     */
    public static function get_webhook_signing_secret()
    {
        $secrets = static::get_webhook_signing_secrets();
        return isset($secrets[0]) ? $secrets[0] : '';
    }

    /**
     * Return active and rotation signing secrets without exposing them to views.
     *
     * @return array<int, string>
     */
    public static function get_webhook_signing_secrets()
    {
        $settings = static::get_channel_settings('webhook');
        $savedCurrent = isset($settings['secret']) ? (string) $settings['secret'] : '';
        $savedPrevious = isset($settings['previous_secret']) ? (string) $settings['previous_secret'] : '';
        $current = $savedCurrent;

        if (defined(static::WEBHOOK_SECRET_CONSTANT)) {
            $current = Endpoint_Client::limit_text(constant(static::WEBHOOK_SECRET_CONSTANT), 256);
        } else {
            $environmentSecret = getenv(static::WEBHOOK_SECRET_ENVIRONMENT_VARIABLE);
            if (false !== $environmentSecret) {
                $current = Endpoint_Client::limit_text($environmentSecret, 256);
            }
        }

        $secrets = [];
        foreach ([$current, $savedPrevious] as $secret) {
            $secret = Endpoint_Client::limit_text($secret, 256);
            if ('' !== $secret && ! in_array($secret, $secrets, true)) {
                $secrets[] = $secret;
            }
        }

        return $secrets;
    }

    /**
     * Sanitize one submitted channel while preserving the other channel.
     *
     * @param mixed $input Submitted settings.
     *
     * @return array<string, array<string, string>>
     *
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     * @SuppressWarnings(PHPMD.NPathComplexity)
     */
    public static function sanitize_settings($input)
    {
        $input = is_array($input) ? $input : [];
        $stored = get_option(static::OPTION_NAME, []);
        $stored = is_array($stored) ? $stored : [];
        $channel = isset($input['channel']) && is_scalar($input['channel'])
            ? sanitize_key(wp_unslash((string) $input['channel']))
            : '';

        if (! in_array($channel, static::configurable_channels(), true)) {
            return $stored;
        }

        $existing = isset($stored[$channel]) && is_array($stored[$channel])
            ? $stored[$channel]
            : [];
        $endpoint = Endpoint_Client::sanitize_url(
            isset($input['endpoint_url']) && is_scalar($input['endpoint_url'])
                ? wp_unslash((string) $input['endpoint_url'])
                : ''
        );
        $rawEndpoint = isset($input['endpoint_url']) && is_scalar($input['endpoint_url'])
            ? trim(wp_unslash((string) $input['endpoint_url']))
            : '';

        if (
            isset($input['endpoint_url'])
            && '' !== $rawEndpoint
            && '' === $endpoint
        ) {
            add_settings_error(
                static::OPTION_NAME,
                'publishpress_notifications_invalid_endpoint',
                __('Enter a valid HTTPS endpoint URL.', 'publishpress')
            );
        }

        $settings = ['endpoint_url' => $endpoint];
        if ('webhook' === $channel) {
            $settings['secret'] = isset($existing['secret']) ? (string) $existing['secret'] : '';
            $settings['previous_secret'] = isset($existing['previous_secret'])
                ? (string) $existing['previous_secret']
                : '';

            if (! empty($input['clear_secret'])) {
                $settings['secret'] = '';
            } elseif (
                isset($input['secret'])
                && is_scalar($input['secret'])
                && '' !== trim((string) $input['secret'])
            ) {
                $settings['secret'] = Endpoint_Client::limit_text(
                    sanitize_text_field(wp_unslash((string) $input['secret'])),
                    256
                );
            }

            if (! empty($input['clear_previous_secret'])) {
                $settings['previous_secret'] = '';
            } elseif (
                isset($input['previous_secret'])
                && is_scalar($input['previous_secret'])
                && '' !== trim((string) $input['previous_secret'])
            ) {
                $settings['previous_secret'] = Endpoint_Client::limit_text(
                    sanitize_text_field(wp_unslash((string) $input['previous_secret'])),
                    256
                );
            }

            $settings['headers'] = isset($existing['headers']) && is_array($existing['headers'])
                ? $existing['headers']
                : [];
            if (! empty($input['clear_headers'])) {
                $settings['headers'] = [];
            } elseif (
                isset($input['headers'])
                && is_scalar($input['headers'])
                && '' !== trim((string) $input['headers'])
            ) {
                $settings['headers'] = static::sanitize_custom_headers(
                    wp_unslash((string) $input['headers'])
                );
            }

            $settings['accepted_status_codes'] = static::sanitize_status_codes(
                isset($input['accepted_status_codes']) && is_scalar($input['accepted_status_codes'])
                    ? wp_unslash((string) $input['accepted_status_codes'])
                    : ''
            );
            $settings['require_json_response'] = ! empty($input['require_json_response']) ? '1' : '0';
            $maxRetries = array_key_exists('max_retries', $input)
                ? (is_scalar($input['max_retries']) ? wp_unslash((string) $input['max_retries']) : '')
                : (isset($existing['max_retries']) && is_scalar($existing['max_retries'])
                    ? (string) $existing['max_retries']
                    : '');
            $settings['max_retries'] = static::sanitize_bounded_number(
                $maxRetries,
                0,
                10
            );
            $retryDelay = array_key_exists('retry_delay_seconds', $input)
                ? (is_scalar($input['retry_delay_seconds']) ? wp_unslash((string) $input['retry_delay_seconds']) : '')
                : (isset($existing['retry_delay_seconds']) && is_scalar($existing['retry_delay_seconds'])
                    ? (string) $existing['retry_delay_seconds']
                    : '');
            $settings['retry_delay_seconds'] = static::sanitize_bounded_number(
                $retryDelay,
                1,
                86400
            );
        }

        $stored[$channel] = $settings;

        return $stored;
    }

    /**
     * Return one channel's saved settings.
     *
     * @param string $channel Channel name.
     *
     * @return array<string, string>
     */
    public static function get_channel_settings($channel)
    {
        $allSettings = get_option(static::OPTION_NAME, []);
        $allSettings = is_array($allSettings) ? $allSettings : [];
        $channel = sanitize_key($channel);

        return isset($allSettings[$channel]) && is_array($allSettings[$channel])
            ? $allSettings[$channel]
            : [];
    }

    /**
     * Sanitize newline-separated custom HTTP headers.
     *
     * Sensitive values are stored for delivery, but the settings screen never
     * renders their contents.
     *
     * @param string $headers Submitted header lines.
     * @return array<string, string>
     */
    private static function sanitize_custom_headers($headers)
    {
        $reserved = [
            'accept',
            'content-length',
            'content-type',
            'host',
            'idempotency-key',
            'x-publishpress-channel',
            'x-publishpress-signature',
            'x-publishpress-signature-previous',
        ];
        $safe = [];
        $totalBytes = 0;
        foreach (array_slice(preg_split('/\r\n|\r|\n/', $headers), 0, 50) as $line) {
            $separator = strpos($line, ':');
            if (false === $separator) {
                continue;
            }
            $name = trim(substr($line, 0, $separator));
            $value = trim(substr($line, $separator + 1));
            if (
                '' === $name
                || ! preg_match('/^[A-Za-z0-9!#$%&\'*+.^_|~-]+$/', $name)
                || in_array(strtolower($name), $reserved, true)
                || '' === $value
            ) {
                continue;
            }
            $value = Endpoint_Client::limit_text(
                sanitize_text_field($value),
                2048
            );
            $headerBytes = strlen($name) + strlen($value) + 4;
            if ($totalBytes + $headerBytes > 16384) {
                break;
            }
            $safe[$name] = $value;
            $totalBytes += $headerBytes;
        }

        return $safe;
    }

    /**
     * Sanitize optional exact accepted HTTP status codes.
     *
     * @param string $value Comma-separated status codes.
     * @return array<int, int>
     */
    private static function sanitize_status_codes($value)
    {
        $codes = [];
        foreach (array_slice(preg_split('/[\s,]+/', trim($value)), 0, 20) as $code) {
            if (ctype_digit($code)) {
                $code = absint($code);
                if ($code >= 200 && $code < 300) {
                    $codes[] = $code;
                }
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * Sanitize an optional integer setting while retaining blank as “default”.
     *
     * @param string $value Submitted value.
     * @param int    $minimum Minimum accepted value.
     * @param int    $maximum Maximum accepted value.
     * @return string
     */
    private static function sanitize_bounded_number($value, $minimum, $maximum)
    {
        if ('' === trim($value) || ! ctype_digit(trim($value))) {
            return '';
        }

        return (string) max($minimum, min($maximum, absint($value)));
    }

    /**
     * URL for the Channels catalogue or one configuration screen.
     *
     * @param string $channel Optional channel name.
     *
     * @return string
     */
    public static function url($channel = '')
    {
        $args = [];

        if (in_array($channel, static::configurable_channels(), true)) {
            $args['channel'] = $channel;
        }

        return Navigation::url(static::PAGE_SLUG, $args);
    }

    /**
     * Add Channels to the Notifications menu.
     */
    public function register_menu()
    {
        $this->pageHook = Navigation::add_page(
            __('Notification Channels', 'publishpress'),
            __('Channels', 'publishpress'),
            $this->get_capability(),
            static::PAGE_SLUG,
            [$this, 'render_page']
        );
    }

    /**
     * Load the screen-specific stylesheet only on Channels.
     *
     * @param string $hookSuffix Current admin hook.
     */
    public function enqueue_assets($hookSuffix)
    {
        if ($hookSuffix !== $this->pageHook) {
            return;
        }

        wp_enqueue_style(
            'publishpress-notifications-channels',
            PUBLISHPRESS_URL . 'assets/css/admin-channels.css',
            ['pp-admin-css'],
            PUBLISHPRESS_VERSION
        );
    }

    /**
     * Render active and available notification channels.
     *
     * @SuppressWarnings(PHPMD.UnusedLocalVariable)
     */
    public function render_page()
    {
        if (! current_user_can($this->get_capability())) {
            wp_die(
                esc_html__('You do not have permission to view notification channels.', 'publishpress'),
                '',
                ['response' => 403]
            );
        }

        $selectedChannel = isset($_GET['channel']) && is_scalar($_GET['channel']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen selection.
            ? sanitize_key(wp_unslash((string) $_GET['channel'])) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen selection.
            : '';
        if (! in_array($selectedChannel, static::configurable_channels(), true)) {
            $selectedChannel = '';
        }

        $channels = $this->get_channels();
        $channelSettings = '' !== $selectedChannel
            ? static::get_channel_settings($selectedChannel)
            : [];
        $testNotice = $this->get_test_notice($selectedChannel);

        include PUBLISHPRESS_VIEWS_PATH . '/channels.html.php';
    }

    /**
     * Send a test payload using saved channel settings.
     *
     * @SuppressWarnings(PHPMD.ExitExpression)
     */
    public function test_channel()
    {
        if (! current_user_can($this->get_capability())) {
            wp_die(
                esc_html__('You do not have permission to test notification channels.', 'publishpress'),
                '',
                ['response' => 403]
            );
        }

        check_admin_referer(static::TEST_NONCE);

        $channel = isset($_POST['channel']) && is_scalar($_POST['channel'])
            ? sanitize_key(wp_unslash((string) $_POST['channel']))
            : '';
        $instance = $this->get_channel_instance($channel);
        $status = 'error';
        $errorCode = 'unknown';

        if ($instance) {
            $result = $instance->send_test();
            if (! is_wp_error($result)) {
                $status = 'success';
                $errorCode = '';
            } else {
                $errorCode = sanitize_key($result->get_error_code());
            }
        }

        $redirectArgs = [
            'test_status' => $status,
        ];
        if ('' !== $errorCode) {
            $redirectArgs['test_error'] = $errorCode;
        }

        wp_safe_redirect(add_query_arg($redirectArgs, static::url($channel)));
        exit;
    }

    /**
     * Build the channel catalogue and merge extension-provided channels.
     *
     * @return array<int, array<string, mixed>>
     */
    public function get_channels()
    {
        $registered = $this->get_registered_channels();
        $catalogue = $this->get_default_catalogue();

        /**
         * Filter the channels shown on the Channels screen.
         *
         * Extensions may add catalogue entries or attach a settings URL to a
         * registered channel.
         *
         * @param array<string, array<string, mixed>> $catalogue  Screen entries.
         * @param array<string, array<string, string>> $registered Runtime channels.
         */
        $catalogue = (array) apply_filters(
            'publishpress_notifications_channels_catalogue',
            $catalogue,
            $registered
        );

        return $this->normalize_catalogue(
            $this->merge_registered_channels($catalogue, $registered),
            $registered
        );
    }

    /**
     * Read the legacy runtime channel registry.
     *
     * @return array<string, array<string, string>>
     */
    private function get_registered_channels()
    {
        $registered = [];

        foreach ((array) apply_filters('psppno_filter_channels', []) as $channel) {
            if (! is_object($channel) || empty($channel->name)) {
                continue;
            }

            $name = sanitize_key($channel->name);
            if ('' === $name) {
                continue;
            }

            $registered[$name] = [
                'name' => $name,
                'label' => ! empty($channel->label)
                    ? sanitize_text_field($channel->label)
                    : ucfirst($name),
                'icon_url' => ! empty($channel->icon) ? esc_url_raw($channel->icon) : '',
                'configured' => ! isset($channel->configured) || (bool) $channel->configured,
            ];
        }

        return $registered;
    }

    /**
     * Return the channels Free knows about without loading add-on code.
     *
     * @return array<string, array<string, string>>
     */
    private function get_default_catalogue()
    {
        return [
            'email' => [
                'name' => 'email',
                'label' => __('Email', 'publishpress'),
                'description' => __(
                    'Deliver messages through WordPress email, with notification-specific sender, reply-to, CC, BCC, and format settings.',
                    'publishpress'
                ),
                'dashicon' => 'dashicons-email-alt',
                'settings_url' => Settings_Tabs::url(Settings_Tabs::NOTIFICATIONS),
            ],
            'slack' => [
                'name' => 'slack',
                'label' => __('Slack', 'publishpress'),
                'description' => __(
                    'Send notification messages to Slack when a compatible channel integration is installed and configured.',
                    'publishpress'
                ),
                'dashicon' => 'dashicons-format-chat',
                'settings_url' => '',
            ],
            'microsoft_teams' => [
                'name' => 'microsoft_teams',
                'label' => __('Microsoft Teams', 'publishpress'),
                'description' => __(
                    'Send notifications to a Microsoft Teams chat or channel through Microsoft Teams Workflows.',
                    'publishpress'
                ),
                'dashicon' => 'dashicons-groups',
                'settings_url' => static::url('microsoft_teams'),
            ],
            'webhook' => [
                'name' => 'webhook',
                'label' => __('Webhooks', 'publishpress'),
                'description' => __(
                    'Send optionally signed JSON payloads to external services and automation platforms.',
                    'publishpress'
                ),
                'dashicon' => 'dashicons-admin-links',
                'settings_url' => static::url('webhook'),
            ],
        ];
    }

    /**
     * Add installed integration channels and their runtime metadata.
     *
     * @param array<string, array<string, mixed>> $catalogue  Catalogue entries.
     * @param array<string, array<string, string>> $registered Runtime channels.
     *
     * @return array<string, array<string, mixed>>
     */
    private function merge_registered_channels($catalogue, $registered)
    {
        foreach ($registered as $name => $channel) {
            if (! isset($catalogue[$name])) {
                $catalogue[$name] = [
                    'name' => $name,
                    'label' => $channel['label'],
                    'description' => __(
                        'This channel is registered by an installed integration.',
                        'publishpress'
                    ),
                    'dashicon' => 'dashicons-share',
                    'settings_url' => '',
                ];
            }

            $catalogue[$name]['label'] = $channel['label'];
            $catalogue[$name]['icon_url'] = $channel['icon_url'];
        }

        return $catalogue;
    }

    /**
     * Sanitize catalogue data before it reaches the view.
     *
     * @param array<string, array<string, mixed>> $catalogue  Catalogue entries.
     * @param array<string, array<string, string>> $registered Runtime channels.
     *
     * @return array<int, array<string, mixed>>
     */
    private function normalize_catalogue($catalogue, $registered)
    {
        $channels = [];
        foreach ($catalogue as $catalogueName => $channel) {
            if (! is_array($channel)) {
                continue;
            }

            $normalized = $this->normalize_channel($catalogueName, $channel, $registered);
            if (! empty($normalized)) {
                $channels[] = $normalized;
            }
        }

        return $channels;
    }

    /**
     * Sanitize one channel entry.
     *
     * @param string                                $catalogueName Catalogue key.
     * @param array<string, mixed>                  $channel       Raw channel data.
     * @param array<string, array<string, string>>  $registered    Runtime channels.
     *
     * @return array<string, mixed>
     */
    private function normalize_channel($catalogueName, $channel, $registered)
    {
        $name = isset($channel['name'])
            ? sanitize_key($channel['name'])
            : sanitize_key($catalogueName);
        if ('' === $name) {
            return [];
        }

        return [
            'name' => $name,
            'label' => isset($channel['label'])
                ? sanitize_text_field($channel['label'])
                : ucfirst($name),
            'description' => isset($channel['description'])
                ? sanitize_text_field($channel['description'])
                : '',
            'dashicon' => isset($channel['dashicon'])
                ? sanitize_html_class($channel['dashicon'])
                : 'dashicons-share',
            'icon_url' => isset($channel['icon_url'])
                ? esc_url_raw($channel['icon_url'])
                : '',
            'settings_url' => isset($channel['settings_url'])
                ? esc_url_raw($channel['settings_url'])
                : '',
            'active' => isset($registered[$name]),
            'configured' => isset($registered[$name])
                && ! empty($registered[$name]['configured']),
        ];
    }

    /**
     * Configurable channels included in the Free plugin.
     *
     * @return array<int, string>
     */
    private static function configurable_channels()
    {
        return ['microsoft_teams', 'webhook'];
    }

    /**
     * Create the selected endpoint channel.
     *
     * @param string $channel Channel name.
     *
     * @return Microsoft_Teams|Webhook|null
     */
    private function get_channel_instance($channel)
    {
        if ('microsoft_teams' === $channel) {
            return new Microsoft_Teams();
        }

        if ('webhook' === $channel) {
            return new Webhook();
        }

        return null;
    }

    /**
     * Build a safe result notice from the test-delivery query flags.
     *
     * @param string $selectedChannel Selected channel.
     *
     * @return array<string, string>
     */
    private function get_test_notice($selectedChannel)
    {
        if (
            '' === $selectedChannel
            || ! isset($_GET['test_status']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Result from a nonce-protected action, used only for a notice.
            || ! is_scalar($_GET['test_status']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Result from a nonce-protected action, used only for a notice.
        ) {
            return [];
        }

        $status = sanitize_key(wp_unslash((string) $_GET['test_status'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice state.
        if ('success' === $status) {
            return [
                'class' => 'notice notice-success',
                'message' => __('Test notification delivered successfully.', 'publishpress'),
            ];
        }

        return [
            'class' => 'notice notice-error',
            'message' => __(
                'The test notification could not be delivered. Check the saved endpoint and try again.',
                'publishpress'
            ),
        ];
    }

    /**
     * Capability required for the Channels screen.
     *
     * @return string
     */
    private function get_capability()
    {
        return apply_filters(
            'publishpress_notifications_channels_capability',
            'manage_options'
        );
    }
}
