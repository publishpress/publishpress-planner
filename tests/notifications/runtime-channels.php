<?php
/**
 * WordPress runtime coverage for the Channels screen.
 *
 * Run with:
 * wp eval-file wp-content/plugins/publishpress/tests/notifications/runtime-channels.php
 */

if (! defined('ABSPATH')) {
    exit(1);
}

function psppno_runtime_channels_assert($condition, $message)
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

wp_set_current_user(1);

$previousChannelSettings = get_option(
    PublishPress\Notifications\Admin\Channels::OPTION_NAME,
    null
);
register_shutdown_function(
    function () use ($previousChannelSettings) {
        if (null === $previousChannelSettings) {
            delete_option(PublishPress\Notifications\Admin\Channels::OPTION_NAME);
            return;
        }

        update_option(
            PublishPress\Notifications\Admin\Channels::OPTION_NAME,
            $previousChannelSettings
        );
    }
);
delete_option(PublishPress\Notifications\Admin\Channels::OPTION_NAME);

$screen = new PublishPress\Notifications\Admin\Channels();
$channels = $screen->get_channels();
$byName = [];

foreach ($channels as $channel) {
    $byName[$channel['name']] = $channel;
}

psppno_runtime_channels_assert(
    isset($byName['email']) && true === $byName['email']['active'],
    'The built-in Email channel is not active.'
);
psppno_runtime_channels_assert(
    isset($byName['slack']) && false === $byName['slack']['active'],
    'Slack should remain unavailable until an integration registers it.'
);
psppno_runtime_channels_assert(
    isset($byName['microsoft_teams'], $byName['webhook'])
        && true === $byName['microsoft_teams']['active']
        && true === $byName['webhook']['active']
        && false === $byName['microsoft_teams']['configured']
        && false === $byName['webhook']['configured'],
    'The endpoint channels are not registered in their unconfigured state.'
);

$capturedRequest = [];
$interceptRequest = function ($response, $args, $url) use (&$capturedRequest) {
    $capturedRequest = ['url' => $url, 'args' => $args];

    return [
        'headers' => [],
        'body' => '',
        'response' => ['code' => 202, 'message' => 'Accepted'],
        'cookies' => [],
        'filename' => null,
    ];
};
add_filter('pre_http_request', $interceptRequest, 10, 3);

$clientResult = (new PublishPress\Notifications\Workflow\Step\Channel\Endpoint_Client())->send(
    'webhook',
    'https://example.com/publishpress-runtime-hook',
    ['message' => 'Runtime test'],
    'runtime-secret'
);

remove_filter('pre_http_request', $interceptRequest, 10);

psppno_runtime_channels_assert(true === $clientResult, 'The intercepted webhook request failed.');
psppno_runtime_channels_assert(
    'https://example.com/publishpress-runtime-hook' === $capturedRequest['url']
        && 'webhook' === $capturedRequest['args']['headers']['X-PublishPress-Channel']
        && 0 === strpos(
            $capturedRequest['args']['headers']['X-PublishPress-Signature'],
            'sha256='
        ),
    'The webhook request did not use the expected endpoint and signed headers.'
);

add_filter(
    'psppno_filter_channels',
    function ($registered) {
        $registered[] = (object) [
            'name' => 'runtime_test',
            'label' => 'Runtime Test Channel',
            'icon' => '',
        ];

        return $registered;
    },
    999
);

$channels = $screen->get_channels();
$runtimeChannel = null;
foreach ($channels as $channel) {
    if ('runtime_test' === $channel['name']) {
        $runtimeChannel = $channel;
        break;
    }
}

psppno_runtime_channels_assert(
    is_array($runtimeChannel)
        && true === $runtimeChannel['active']
        && 'Runtime Test Channel' === $runtimeChannel['label'],
    'An extension-registered channel was not displayed as active.'
);

ob_start();
$screen->render_page();
$html = ob_get_clean();
psppno_runtime_channels_assert(
    false !== strpos($html, 'class="publishpress-admin pressshack-admin-wrapper wrap channels"')
        && false !== strpos($html, 'Email')
        && false !== strpos($html, 'Slack')
        && false !== strpos($html, 'Runtime Test Channel'),
    'The Channels screen did not render its catalogue inside PublishPress chrome.'
);

update_option(
    PublishPress\Notifications\Admin\Channels::OPTION_NAME,
    [
        'microsoft_teams' => [
            'endpoint_url' => 'https://example.com/teams-workflow',
        ],
    ]
);
$_GET['channel'] = 'microsoft_teams';
ob_start();
$screen->render_page();
$settingsHtml = ob_get_clean();
unset($_GET['channel']);

psppno_runtime_channels_assert(
    false !== strpos($settingsHtml, 'Configure Microsoft Teams')
        && false !== strpos($settingsHtml, 'https://example.com/teams-workflow')
        && false !== strpos($settingsHtml, 'Send test notification'),
    'The Microsoft Teams configuration and test-delivery controls did not render.'
);

echo "Channels screen runtime tests passed.\n";
