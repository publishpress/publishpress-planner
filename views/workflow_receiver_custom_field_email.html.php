<?php defined('ABSPATH') || exit; ?>
<?php include __DIR__ . '/workflow_receiver_checkbox_field.html.php'; ?>

<div
        id="publishpress_notif_custom_field_email_filter"
        <?php if (! $context['meta']['selected']) : ?>style="display:none;"<?php endif; ?>
        class="<?php echo esc_attr($context['id']); ?>_filters publishpress-filter-checkbox-list ppnotif-recipient-custom-field">
    <p>
        <label for="publishpress_notif_custom_field_email_source">
            <?php esc_html_e('Get addresses from', 'publishpress'); ?>
        </label>
        <select
                name="<?php echo esc_attr($context['settings_name']); ?>[source]"
                id="publishpress_notif_custom_field_email_source">
            <option value="post" <?php selected($context['source'], 'post'); ?>>
                <?php esc_html_e('Triggering content', 'publishpress'); ?>
            </option>
            <option value="user" <?php selected($context['source'], 'user'); ?>>
                <?php esc_html_e('Affected user', 'publishpress'); ?>
            </option>
            <option value="term" <?php selected($context['source'], 'term'); ?>>
                <?php esc_html_e('Affected category, tag, or term', 'publishpress'); ?>
            </option>
            <option value="actor" <?php selected($context['source'], 'actor'); ?>>
                <?php esc_html_e('User who triggered the event', 'publishpress'); ?>
            </option>
        </select>
    </p>
    <p>
        <label for="publishpress_notif_custom_field_email_key">
            <?php esc_html_e('Custom field name', 'publishpress'); ?>
        </label>
        <input
                type="text"
                name="<?php echo esc_attr($context['settings_name']); ?>[key]"
                id="publishpress_notif_custom_field_email_key"
                value="<?php echo esc_attr($context['field']); ?>"
                maxlength="191"
                autocomplete="off" />
        <span class="description">
            <?php
            esc_html_e(
                'The field may contain one address or a comma, semicolon, or line-separated list.',
                'publishpress'
            );
            ?>
        </span>
    </p>
</div>
