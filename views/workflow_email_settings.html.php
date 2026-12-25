<?php
defined('ABSPATH') || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included inside a method (View::render() or its caller), so its variables are local, not globals.
?>
<div class="ppnotif-email-settings">
    <h3 class="psppno_workflow_metabox_section_header">
        <?php esc_html_e('Email settings', 'publishpress'); ?>
    </h3>

    <div class="ppnotif-core-email-replacement">
        <p>
            <label for="ppnotif-core-email-type">
                <?php esc_html_e('Replace a WordPress email', 'publishpress'); ?>
            </label>
            <select
                    name="<?php echo esc_attr($context['core_email_field_name']); ?>[type]"
                    id="ppnotif-core-email-type">
                <option value="">
                    <?php esc_html_e('Do not replace a WordPress email', 'publishpress'); ?>
                </option>
                <?php foreach ((array) $context['core_email_definitions'] as $emailType => $definition) : ?>
                    <option
                            value="<?php echo esc_attr($emailType); ?>"
                            <?php selected($emailType, $context['core_email_type']); ?>>
                        <?php echo esc_html($definition['label']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </p>

        <p class="description">
            <?php
            esc_html_e(
                'When this notification is published and its matching event is selected, WordPress stops sending that original email. Drafts and mismatched notifications never disable email.',
                'publishpress'
            );
            ?>
            <span id="ppnotif-core-email-required-events"></span>
        </p>

        <p class="hide-if-no-js">
            <button
                    type="button"
                    class="button"
                    id="ppnotif-load-core-email-template">
                <?php esc_html_e('Load WordPress default content', 'publishpress'); ?>
            </button>
            <span class="description">
                <?php
                esc_html_e(
                    'Copies an editable WordPress-style Subject and Body into this notification.',
                    'publishpress'
                );
                ?>
            </span>
        </p>

        <p class="description ppnotif-core-email-replacement__security-note">
            <?php
            esc_html_e(
                'Password-reset and initial password-setup emails are excluded so one-time security keys are never stored in notification logs or queues.',
                'publishpress'
            );
            ?>
        </p>
    </div>

    <p>
        <label for="ppnotif-email-settings-enabled">
            <input
                    type="checkbox"
                    name="<?php echo esc_attr($context['field_name']); ?>[enabled]"
                    id="ppnotif-email-settings-enabled"
                    value="1"
                    <?php checked(! empty($context['enabled'])); ?> />
            <strong>
                <?php
                esc_html_e(
                    'Customize email delivery for this notification',
                    'publishpress'
                );
                ?>
            </strong>
        </label>
    </p>

    <p class="description">
        <?php
        esc_html_e(
            'Choose a format and optionally override the site-wide sender or add reply and copy recipients.',
            'publishpress'
        );
        ?>
    </p>

    <div class="ppnotif-email-settings__fields">
        <p class="ppnotif-email-settings__format">
            <label for="ppnotif-email-format">
                <?php esc_html_e('Email format', 'publishpress'); ?>
            </label>
            <select
                    name="<?php echo esc_attr($context['field_name']); ?>[format]"
                    id="ppnotif-email-format">
                <option
                        value="html"
                        <?php selected('html', $context['format']); ?>>
                    <?php esc_html_e('HTML', 'publishpress'); ?>
                </option>
                <option
                        value="plain_text"
                        <?php selected('plain_text', $context['format']); ?>>
                    <?php esc_html_e('Plain text', 'publishpress'); ?>
                </option>
            </select>
            <span class="description">
                <?php
                esc_html_e(
                    'Plain text removes HTML formatting from the delivered message.',
                    'publishpress'
                );
                ?>
            </span>
        </p>

        <div class="ppnotif-email-settings__pair">
            <p>
                <label for="ppnotif-email-from-name">
                    <?php esc_html_e('From name', 'publishpress'); ?>
                </label>
                <input
                        type="text"
                        name="<?php echo esc_attr($context['field_name']); ?>[from_name]"
                        id="ppnotif-email-from-name"
                        value="<?php echo esc_attr($context['from_name']); ?>"
                        maxlength="200"
                        autocomplete="off" />
                <span class="description">
                    <?php
                    esc_html_e(
                        'Custom-field shortcodes are supported.',
                        'publishpress'
                    );
                    ?>
                </span>
            </p>
            <p>
                <label for="ppnotif-email-from-email">
                    <?php esc_html_e('From email', 'publishpress'); ?>
                </label>
                <input
                        type="text"
                        name="<?php echo esc_attr($context['field_name']); ?>[from_email]"
                        id="ppnotif-email-from-email"
                        value="<?php echo esc_attr($context['from_email']); ?>"
                        maxlength="254"
                        autocomplete="off" />
                <span class="description">
                    <?php
                    esc_html_e(
                        'Enter an email address or a custom-field shortcode that returns one.',
                        'publishpress'
                    );
                    ?>
                </span>
            </p>
        </div>

        <div class="ppnotif-email-settings__pair">
            <p>
                <label for="ppnotif-email-reply-to-name">
                    <?php esc_html_e('Reply-To name', 'publishpress'); ?>
                </label>
                <input
                        type="text"
                        name="<?php echo esc_attr($context['field_name']); ?>[reply_to_name]"
                        id="ppnotif-email-reply-to-name"
                        value="<?php echo esc_attr($context['reply_to_name']); ?>"
                        maxlength="200"
                        autocomplete="off" />
                <span class="description">
                    <?php
                    esc_html_e(
                        'Custom-field shortcodes are supported.',
                        'publishpress'
                    );
                    ?>
                </span>
            </p>
            <p>
                <label for="ppnotif-email-reply-to-email">
                    <?php esc_html_e('Reply-To email', 'publishpress'); ?>
                </label>
                <input
                        type="text"
                        name="<?php echo esc_attr($context['field_name']); ?>[reply_to_email]"
                        id="ppnotif-email-reply-to-email"
                        value="<?php echo esc_attr($context['reply_to_email']); ?>"
                        maxlength="254"
                        autocomplete="off" />
                <span class="description">
                    <?php
                    esc_html_e(
                        'Enter an email address or a custom-field shortcode that returns one.',
                        'publishpress'
                    );
                    ?>
                </span>
            </p>
        </div>

        <div class="ppnotif-email-settings__pair ppnotif-email-settings__copies">
            <p>
                <label for="ppnotif-email-cc">
                    <?php esc_html_e('CC', 'publishpress'); ?>
                </label>
                <textarea
                        name="<?php echo esc_attr($context['field_name']); ?>[cc]"
                        id="ppnotif-email-cc"
                        rows="3"
                        maxlength="5000"
                        placeholder="<?php esc_attr_e('One email address per line', 'publishpress'); ?>"><?php
                    echo esc_textarea(implode("\n", $context['cc']));
                    ?></textarea>
                <span class="description">
                    <?php
                    esc_html_e(
                        'Visible copy recipients. They receive one copy per notification run.',
                        'publishpress'
                    );
                    ?>
                </span>
            </p>
            <p>
                <label for="ppnotif-email-bcc">
                    <?php esc_html_e('BCC', 'publishpress'); ?>
                </label>
                <textarea
                        name="<?php echo esc_attr($context['field_name']); ?>[bcc]"
                        id="ppnotif-email-bcc"
                        rows="3"
                        maxlength="5000"
                        placeholder="<?php esc_attr_e('One email address per line', 'publishpress'); ?>"><?php
                    echo esc_textarea(implode("\n", $context['bcc']));
                    ?></textarea>
                <span class="description">
                    <?php
                    esc_html_e(
                        'Hidden copy recipients. Test emails never include CC or BCC recipients.',
                        'publishpress'
                    );
                    ?>
                </span>
            </p>
        </div>
    </div>
</div>
