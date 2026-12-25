<?php
defined('ABSPATH') || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included inside a method (View::render() or its caller), so its variables are local, not globals.
?>

<div class="ppnotif-preview-test" data-workflow-id="<?php echo absint($context['workflow_id']); ?>">
    <p>
        <?php
        esc_html_e(
            'Render the saved notification with a real content item and recipient. Save any changes before previewing.',
            'publishpress'
        );
        ?>
    </p>

    <?php if (! $context['can_run']) : ?>
        <div class="notice notice-info inline">
            <p>
                <?php
                esc_html_e(
                    'Save the notification with an event, message body, and matching content before using preview and test delivery.',
                    'publishpress'
                );
                ?>
            </p>
        </div>
    <?php endif; ?>

    <div class="ppnotif-preview-test__controls">
        <p>
            <label for="ppnotif-preview-event">
                <strong><?php esc_html_e('Event', 'publishpress'); ?></strong>
            </label>
            <select id="ppnotif-preview-event" <?php disabled(! $context['can_run']); ?>>
                <?php foreach ($context['events'] as $event => $label) : ?>
                    <option
                            value="<?php echo esc_attr($event); ?>"
                            data-requires-content="<?php
                            echo ! empty($context['event_requires_content'][$event]) ? '1' : '0';
                            ?>">
                        <?php echo esc_html($label); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </p>

        <p data-ppnotif-preview-content-control>
            <label for="ppnotif-preview-post">
                <strong><?php esc_html_e('Sample content', 'publishpress'); ?></strong>
            </label>
            <select id="ppnotif-preview-post" <?php disabled(! $context['can_run']); ?>>
                <?php foreach ($context['posts'] as $samplePost) : ?>
                    <option value="<?php echo absint($samplePost->ID); ?>">
                        <?php
                        echo esc_html(
                            sprintf(
                                '%s — %s (#%d)',
                                $samplePost->post_title ?: __('(no title)', 'publishpress'),
                                get_post_type_object($samplePost->post_type)->labels->singular_name,
                                $samplePost->ID
                            )
                        );
                        ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </p>

        <p>
            <label for="ppnotif-preview-recipient">
                <strong><?php esc_html_e('Sample recipient', 'publishpress'); ?></strong>
            </label>
            <select id="ppnotif-preview-recipient" <?php disabled(! $context['can_run']); ?>>
                <?php foreach ($context['users'] as $sampleUser) : ?>
                    <option
                            value="<?php echo absint($sampleUser->ID); ?>"
                            <?php selected($context['current_user_id'], $sampleUser->ID); ?>>
                        <?php
                        echo esc_html(
                            sprintf(
                                '%s <%s>',
                                $sampleUser->display_name,
                                $sampleUser->user_email
                            )
                        );
                        ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </p>
    </div>

    <p class="ppnotif-preview-test__actions">
        <button
                type="button"
                class="button"
                id="ppnotif-preview-button"
                <?php disabled(! $context['can_run']); ?>>
            <?php esc_html_e('Preview Notification', 'publishpress'); ?>
        </button>
        <button
                type="button"
                class="button button-primary"
                id="ppnotif-test-button"
                <?php disabled(! $context['can_run']); ?>>
            <?php esc_html_e('Send Test Email', 'publishpress'); ?>
        </button>
        <span class="spinner" aria-hidden="true"></span>
    </p>

    <p class="description">
        <?php
        echo esc_html(
            sprintf(
                /* translators: %s: current user's email address. */
                __('Test emails are always sent to your account: %s', 'publishpress'),
                $context['test_email']
            )
        );
        ?>
    </p>

    <div
            class="ppnotif-preview-test__notice"
            id="ppnotif-preview-notice"
            role="status"
            aria-live="polite"></div>

    <section class="ppnotif-preview-test__result" id="ppnotif-preview-result" hidden>
        <dl>
            <div>
                <dt><?php esc_html_e('Event', 'publishpress'); ?></dt>
                <dd id="ppnotif-preview-result-event"></dd>
            </div>
            <div>
                <dt><?php esc_html_e('Rendered for', 'publishpress'); ?></dt>
                <dd id="ppnotif-preview-result-recipient"></dd>
            </div>
            <div>
                <dt><?php esc_html_e('Subject', 'publishpress'); ?></dt>
                <dd id="ppnotif-preview-result-subject"></dd>
            </div>
            <div>
                <dt><?php esc_html_e('Format', 'publishpress'); ?></dt>
                <dd id="ppnotif-preview-result-format"></dd>
            </div>
            <div>
                <dt><?php esc_html_e('From', 'publishpress'); ?></dt>
                <dd id="ppnotif-preview-result-from"></dd>
            </div>
            <div>
                <dt><?php esc_html_e('Reply-To', 'publishpress'); ?></dt>
                <dd id="ppnotif-preview-result-reply-to"></dd>
            </div>
            <div>
                <dt><?php esc_html_e('CC', 'publishpress'); ?></dt>
                <dd id="ppnotif-preview-result-cc"></dd>
            </div>
            <div>
                <dt><?php esc_html_e('BCC', 'publishpress'); ?></dt>
                <dd id="ppnotif-preview-result-bcc"></dd>
            </div>
        </dl>
        <iframe
                id="ppnotif-preview-body"
                title="<?php esc_attr_e('Rendered notification body', 'publishpress'); ?>"
                sandbox=""
                referrerpolicy="no-referrer"></iframe>
    </section>
</div>
