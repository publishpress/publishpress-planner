<?php defined('ABSPATH') || exit; ?>
<?php include __DIR__ . '/workflow_receiver_checkbox_field.html.php'; ?>

<div
        id="publishpress_notif_email_address_list_filter"
        <?php if (! $context['meta']['selected']) : ?>style="display:none;"<?php endif; ?>
        class="<?php echo esc_attr($context['id']); ?>_filters publishpress-filter-checkbox-list ppnotif-recipient-email">
    <label for="<?php echo esc_attr($context['input_id']); ?>">
        <?php esc_html_e('Recipient email addresses', 'publishpress'); ?>
    </label>
    <textarea
            name="<?php echo esc_attr($context['input_name']); ?>"
            id="<?php echo esc_attr($context['input_id']); ?>"
            rows="4"
            maxlength="5000"
            placeholder="<?php esc_attr_e('One email address per line', 'publishpress'); ?>"><?php
        echo esc_textarea($context['addresses']);
        ?></textarea>
    <span class="description">
        <?php
        esc_html_e(
            'Send directly to people who do not need a WordPress user account.',
            'publishpress'
        );
        ?>
    </span>
</div>
