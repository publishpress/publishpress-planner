<?php
/**
 * Notification delivery channels screen.
 *
 * @package PublishPress\Notifications
 *
 * @var array<int, array<string, mixed>> $channels Channel catalogue.
 * @var string $selectedChannel Selected configurable channel.
 * @var array<string, string> $channelSettings Saved channel settings.
 * @var array<string, string> $testNotice Optional test result notice.
 */

defined('ABSPATH') || exit;

$psppnoSettings = PublishPress()->settings;
$psppnoModule = (object) [
    'title' => __('Channels', 'publishpress'),
    'slug' => 'channels',
];
$psppnoSettings->print_default_header($psppnoModule);
?>

<div class="publishpress-notifications-channels">
    <?php settings_errors(PublishPress\Notifications\Admin\Channels::OPTION_NAME); ?>

    <?php if (! empty($testNotice)) : ?>
        <div class="<?php echo esc_attr($testNotice['class']); ?>" role="status">
            <p><?php echo esc_html($testNotice['message']); ?></p>
        </div>
    <?php endif; ?>

    <?php if ('' !== $selectedChannel) : ?>
        <?php
        $psppnoIsTeams = 'microsoft_teams' === $selectedChannel;
        $psppnoChannelLabel = $psppnoIsTeams
            ? __('Microsoft Teams', 'publishpress')
            : __('Webhook', 'publishpress');
        $psppnoEndpoint = isset($channelSettings['endpoint_url'])
            ? $channelSettings['endpoint_url']
            : '';
        $psppnoSecretSaved = ! empty($channelSettings['secret']);
        $psppnoPreviousSecretSaved = ! empty($channelSettings['previous_secret']);
        $psppnoHeadersSaved = ! empty($channelSettings['headers']) && is_array($channelSettings['headers']);
        $psppnoAcceptedStatuses = isset($channelSettings['accepted_status_codes'])
            && is_array($channelSettings['accepted_status_codes'])
                ? implode(', ', array_map('absint', $channelSettings['accepted_status_codes']))
                : '';
        $psppnoAdvancedSettingsConfigured = $psppnoPreviousSecretSaved
            || $psppnoHeadersSaved
            || '' !== $psppnoAcceptedStatuses
            || ! empty($channelSettings['require_json_response'])
            || (isset($channelSettings['max_retries']) && '' !== $channelSettings['max_retries'])
            || (isset($channelSettings['retry_delay_seconds']) && '' !== $channelSettings['retry_delay_seconds']);
        ?>

        <p>
            <a href="<?php echo esc_url(PublishPress\Notifications\Admin\Channels::url()); ?>">
                &larr; <?php esc_html_e('Back to Channels', 'publishpress'); ?>
            </a>
        </p>

        <div class="publishpress-notifications-channel-settings">
            <h2>
                <?php
                echo esc_html(
                    sprintf(
                        /* translators: %s: notification channel name. */
                        __('Configure %s', 'publishpress'),
                        $psppnoChannelLabel
                    )
                );
                ?>
            </h2>

            <?php if ($psppnoIsTeams) : ?>
                <p>
                    <?php
                    esc_html_e(
                        'Create a Microsoft Teams Workflow using the “When a Teams webhook request is received” trigger, then paste its webhook URL below.',
                        'publishpress'
                    );
                    ?>
                </p>
            <?php else : ?>
                <p>
                    <?php
                    esc_html_e(
                    'Enter the HTTPS URL that should receive notifications. Most integrations only need the endpoint and an optional signing secret. Additional delivery options are available below.',
                        'publishpress'
                    );
                    ?>
                </p>
            <?php endif; ?>

            <form action="options.php" method="post">
                <?php settings_fields(PublishPress\Notifications\Admin\Channels::SETTINGS_GROUP); ?>
                <input
                    type="hidden"
                    name="<?php echo esc_attr(PublishPress\Notifications\Admin\Channels::OPTION_NAME); ?>[channel]"
                    value="<?php echo esc_attr($selectedChannel); ?>"
                >

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row">
                            <label for="publishpress-notifications-channel-endpoint">
                                <?php esc_html_e('Endpoint URL', 'publishpress'); ?>
                            </label>
                        </th>
                        <td>
                            <input
                                type="url"
                                id="publishpress-notifications-channel-endpoint"
                                class="large-text code"
                                name="<?php echo esc_attr(PublishPress\Notifications\Admin\Channels::OPTION_NAME); ?>[endpoint_url]"
                                value="<?php echo esc_attr($psppnoEndpoint); ?>"
                                maxlength="2048"
                                placeholder="https://"
                                autocomplete="off"
                            >
                            <p class="description">
                                <?php
                                echo esc_html(
                                    $psppnoIsTeams
                                        ? __('The webhook URL generated by Microsoft Teams Workflows.', 'publishpress')
                                        : __('The HTTPS URL that will receive notification payloads.', 'publishpress')
                                );
                                ?>
                            </p>
                        </td>
                    </tr>

                    <?php if (! $psppnoIsTeams) : ?>
                        <tr>
                            <th scope="row">
                                <label for="publishpress-notifications-webhook-secret">
                                    <?php esc_html_e('Signing secret', 'publishpress'); ?>
                                </label>
                            </th>
                            <td>
                                <input
                                    type="password"
                                    id="publishpress-notifications-webhook-secret"
                                    class="regular-text"
                                    name="<?php echo esc_attr(PublishPress\Notifications\Admin\Channels::OPTION_NAME); ?>[secret]"
                                    value=""
                                    maxlength="256"
                                    placeholder="<?php
                                    echo esc_attr(
                                        $psppnoSecretSaved
                                            ? __('Secret saved — enter a value to replace it', 'publishpress')
                                            : __('Optional', 'publishpress')
                                    );
                                    ?>"
                                    autocomplete="new-password"
                                >
                                <p class="description">
                                    <?php
                                    esc_html_e(
                                        'Requests include an X-PublishPress-Signature header containing an HMAC-SHA256 signature. A deployment-provided PUBLISHPRESS_NOTIFICATIONS_WEBHOOK_SECRET takes precedence over this value.',
                                        'publishpress'
                                    );
                                    ?>
                                </p>

                                <?php if ($psppnoSecretSaved) : ?>
                                    <label>
                                        <input
                                            type="checkbox"
                                            name="<?php echo esc_attr(PublishPress\Notifications\Admin\Channels::OPTION_NAME); ?>[clear_secret]"
                                            value="1"
                                        >
                                        <?php esc_html_e('Remove the saved signing secret', 'publishpress'); ?>
                                    </label>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </table>

                <?php if (! $psppnoIsTeams) : ?>
                    <details
                        class="publishpress-notifications-webhook-advanced"
                        <?php echo $psppnoAdvancedSettingsConfigured ? 'open' : ''; ?>
                    >
                        <summary><?php esc_html_e('Advanced delivery settings (optional)', 'publishpress'); ?></summary>
                        <p class="description">
                            <?php esc_html_e('Use these options only if your webhook service requires them. Saved secrets and header values are never displayed.', 'publishpress'); ?>
                        </p>

                        <table class="form-table" role="presentation">
                            <tr>
                                <th scope="row">
                                    <label for="publishpress-notifications-webhook-previous-secret">
                                        <?php esc_html_e('Previous signing secret', 'publishpress'); ?>
                                    </label>
                                </th>
                                <td>
                                    <input
                                        type="password"
                                        id="publishpress-notifications-webhook-previous-secret"
                                        class="regular-text"
                                        name="<?php echo esc_attr(PublishPress\Notifications\Admin\Channels::OPTION_NAME); ?>[previous_secret]"
                                        value=""
                                        maxlength="256"
                                        placeholder="<?php echo esc_attr($psppnoPreviousSecretSaved ? __('Saved — enter a value to replace it', 'publishpress') : __('Only used while rotating a secret', 'publishpress')); ?>"
                                        autocomplete="new-password"
                                    >
                                    <p class="description">
                                        <?php esc_html_e('During rotation, put the old secret here and the new secret in Signing secret above. Requests use both until you remove the previous secret.', 'publishpress'); ?>
                                    </p>
                                    <?php if ($psppnoPreviousSecretSaved) : ?>
                                        <label>
                                            <input
                                                type="checkbox"
                                                name="<?php echo esc_attr(PublishPress\Notifications\Admin\Channels::OPTION_NAME); ?>[clear_previous_secret]"
                                                value="1"
                                            >
                                            <?php esc_html_e('Remove the previous signing secret', 'publishpress'); ?>
                                        </label>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="publishpress-notifications-webhook-headers">
                                        <?php esc_html_e('Custom request headers', 'publishpress'); ?>
                                    </label>
                                </th>
                                <td>
                                    <textarea
                                        id="publishpress-notifications-webhook-headers"
                                        class="large-text code"
                                        rows="3"
                                        name="<?php echo esc_attr(PublishPress\Notifications\Admin\Channels::OPTION_NAME); ?>[headers]"
                                        placeholder="<?php echo esc_attr($psppnoHeadersSaved ? __('Saved — enter the complete set to replace them', 'publishpress') : __('For example: X-Client-ID: example', 'publishpress')); ?>"
                                        autocomplete="off"
                                    ></textarea>
                                    <p class="description"><?php esc_html_e('Enter one header per line as Name: value. Leave blank to keep saved headers.', 'publishpress'); ?></p>
                                    <?php if ($psppnoHeadersSaved) : ?>
                                        <label>
                                            <input
                                                type="checkbox"
                                                name="<?php echo esc_attr(PublishPress\Notifications\Admin\Channels::OPTION_NAME); ?>[clear_headers]"
                                                value="1"
                                            >
                                            <?php esc_html_e('Remove all saved custom headers', 'publishpress'); ?>
                                        </label>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e('Response validation', 'publishpress'); ?></th>
                                <td>
                                    <label for="publishpress-notifications-webhook-status-codes">
                                        <?php esc_html_e('Accepted HTTP status codes', 'publishpress'); ?>
                                    </label>
                                    <input
                                        type="text"
                                        id="publishpress-notifications-webhook-status-codes"
                                        class="regular-text"
                                        name="<?php echo esc_attr(PublishPress\Notifications\Admin\Channels::OPTION_NAME); ?>[accepted_status_codes]"
                                        value="<?php echo esc_attr($psppnoAcceptedStatuses); ?>"
                                        placeholder="Any 2xx response"
                                    >
                                    <p class="description"><?php esc_html_e('Optional comma-separated successful codes such as 200, 202, 204. Leave blank to accept any 2xx response.', 'publishpress'); ?></p>
                                    <label class="publishpress-notifications-webhook-json-validation">
                                        <input
                                            type="checkbox"
                                            name="<?php echo esc_attr(PublishPress\Notifications\Admin\Channels::OPTION_NAME); ?>[require_json_response]"
                                            value="1"
                                            <?php checked(! empty($channelSettings['require_json_response'])); ?>
                                        >
                                        <?php esc_html_e('Require a valid JSON response body', 'publishpress'); ?>
                                    </label>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e('Retry policy', 'publishpress'); ?></th>
                                <td>
                                    <div class="publishpress-notifications-webhook-retry-setting">
                                        <label for="publishpress-notifications-webhook-max-retries">
                                            <?php esc_html_e('Maximum retries', 'publishpress'); ?>
                                        </label>
                                        <input
                                            type="number"
                                            id="publishpress-notifications-webhook-max-retries"
                                            name="<?php echo esc_attr(PublishPress\Notifications\Admin\Channels::OPTION_NAME); ?>[max_retries]"
                                            min="0"
                                            max="10"
                                            value="<?php echo esc_attr(isset($channelSettings['max_retries']) ? $channelSettings['max_retries'] : ''); ?>"
                                            placeholder="3"
                                        >
                                        <p class="description"><?php esc_html_e('Leave blank to use the default of 3 retries. Set 0 to disable retries for this endpoint.', 'publishpress'); ?></p>
                                    </div>
                                    <div class="publishpress-notifications-webhook-retry-setting">
                                        <label for="publishpress-notifications-webhook-retry-delay">
                                            <?php esc_html_e('Initial retry delay (seconds)', 'publishpress'); ?>
                                        </label>
                                        <input
                                            type="number"
                                            id="publishpress-notifications-webhook-retry-delay"
                                            name="<?php echo esc_attr(PublishPress\Notifications\Admin\Channels::OPTION_NAME); ?>[retry_delay_seconds]"
                                            min="1"
                                            max="86400"
                                            value="<?php echo esc_attr(isset($channelSettings['retry_delay_seconds']) ? $channelSettings['retry_delay_seconds'] : ''); ?>"
                                            placeholder="60"
                                        >
                                        <p class="description"><?php esc_html_e('Leave blank to use the default schedule: 60 seconds, then 5 minutes, then 15 minutes. A custom delay doubles after each attempt.', 'publishpress'); ?></p>
                                    </div>
                                </td>
                            </tr>
                        </table>
                    </details>
                <?php endif; ?>

                <?php submit_button(__('Save settings', 'publishpress')); ?>
            </form>

            <hr>

            <h3><?php esc_html_e('Test delivery', 'publishpress'); ?></h3>
            <p>
                <?php
                esc_html_e(
                    'Save the endpoint first, then send a representative test notification.',
                    'publishpress'
                );
                ?>
            </p>
            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <input
                    type="hidden"
                    name="action"
                    value="<?php echo esc_attr(PublishPress\Notifications\Admin\Channels::TEST_ACTION); ?>"
                >
                <input type="hidden" name="channel" value="<?php echo esc_attr($selectedChannel); ?>">
                <?php wp_nonce_field(PublishPress\Notifications\Admin\Channels::TEST_NONCE); ?>
                <?php
                submit_button(
                    __('Send test notification', 'publishpress'),
                    'secondary',
                    'submit',
                    false,
                    ['disabled' => '' === $psppnoEndpoint]
                );
                ?>
            </form>
        </div>
    <?php else : ?>
    <p class="publishpress-notifications-channels-intro">
        <?php
        esc_html_e(
            'Channels are the services PublishPress Planner can use to deliver messages. Active channels are available in notification workflows.',
            'publishpress'
        );
        ?>
    </p>

    <div class="publishpress-notifications-channel-grid">
        <?php foreach ($channels as $psppnoChannel) : ?>
            <article class="publishpress-notifications-channel-card">
                <div class="publishpress-notifications-channel-card-header">
                    <span class="publishpress-notifications-channel-icon" aria-hidden="true">
                        <?php if (! empty($psppnoChannel['icon_url'])) : ?>
                            <img
                                src="<?php echo esc_url($psppnoChannel['icon_url']); ?>"
                                alt=""
                                width="32"
                                height="32"
                            >
                        <?php else : ?>
                            <span class="<?php echo esc_attr('dashicons ' . $psppnoChannel['dashicon']); ?>"></span>
                        <?php endif; ?>
                    </span>
                    <div>
                        <h2><?php echo esc_html($psppnoChannel['label']); ?></h2>
                        <span
                            class="<?php
                            echo esc_attr(
                                'publishpress-notifications-channel-status '
                                . (
                                    ! $psppnoChannel['active']
                                        ? 'is-unavailable'
                                        : ($psppnoChannel['configured'] ? 'is-active' : 'needs-configuration')
                                )
                            );
                            ?>"
                        >
                            <?php
                            echo esc_html(
                                ! $psppnoChannel['active']
                                    ? __('Not available', 'publishpress')
                                    : (
                                        $psppnoChannel['configured']
                                            ? __('Active', 'publishpress')
                                            : __('Needs configuration', 'publishpress')
                                    )
                            );
                            ?>
                        </span>
                    </div>
                </div>

                <p><?php echo esc_html($psppnoChannel['description']); ?></p>

                <?php if (! empty($psppnoChannel['settings_url'])) : ?>
                    <p class="publishpress-notifications-channel-card-actions">
                        <a class="button button-secondary" href="<?php echo esc_url($psppnoChannel['settings_url']); ?>">
                            <?php esc_html_e('Configure', 'publishpress'); ?>
                        </a>
                    </p>
                <?php elseif (! $psppnoChannel['active']) : ?>
                    <p class="description">
                        <?php
                        esc_html_e(
                            'Install a compatible integration to activate this channel.',
                            'publishpress'
                        );
                        ?>
                    </p>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>

    <p class="description">
        <?php
        esc_html_e(
            'Developers can add channels with the notification channel APIs.',
            'publishpress'
        );
        ?>
    </p>
    <?php endif; ?>
</div>

<?php $psppnoSettings->print_default_footer($psppnoModule); ?>
