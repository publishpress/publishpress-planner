<?php defined('ABSPATH') || exit; ?>
<div>
    <div>
        <label for="<?php echo esc_attr($context['input_id']); ?>subject">
            <?php echo esc_html($context['labels']['subject']); ?>
        </label>
        <input
                type="text"
                name="<?php echo esc_attr($context['input_name']); ?>[subject]"
                id="<?php echo esc_attr($context['input_id']); ?>subject"
                value="<?php echo esc_attr($context['subject']); ?>"/>
    </div>

    <div>
        <div class="ppnotif-shortcode-field-heading">
            <label for="<?php echo esc_attr($context['input_id']); ?>">
                <?php echo esc_html($context['labels']['body']); ?>
            </label>
        </div>
        <div class="ppnotif-shortcode-editor-button-row hide-if-no-js">
            <button
                type="button"
                class="button ppnotif-open-shortcode-browser"
                data-ppnotif-open-shortcode-browser
                data-ppnotif-shortcode-editor-button
                data-ppnotif-shortcode-target="<?php echo esc_attr($context['input_id']); ?>"
                data-ppnotif-shortcode-target-label="<?php echo esc_attr($context['labels']['body']); ?>"
                aria-haspopup="dialog"
                aria-controls="ppnotif-shortcode-browser"
            >
                <span class="dashicons dashicons-editor-code" aria-hidden="true"></span>
                <?php echo esc_html($context['labels']['browse_shortcodes']); ?>
            </button>
        </div>
        <?php
        wp_editor(
            $context['body'],
            $context['input_id'],
            [
                'textarea_name' => $context['input_name'] . '[body]',
                'media_buttons' => false,
            ]
        );
        ?>
    </div>
</div>
