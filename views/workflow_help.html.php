<?php defined('ABSPATH') || exit; ?>
<p><?php echo esc_html($context['labels']['validation_help']); ?></p>
<p><?php echo esc_html($context['labels']['pre_text']); ?></p>
<button
    type="button"
    class="button button-secondary ppnotif-open-shortcode-browser ppnotif-shortcode-help-button"
    data-ppnotif-open-shortcode-browser
    data-ppnotif-shortcode-target="publishpress_notification_content_main_"
    data-ppnotif-shortcode-target-label="<?php echo esc_attr($context['labels']['body']); ?>"
>
    <span class="dashicons dashicons-editor-code" aria-hidden="true"></span>
    <?php echo esc_html($context['labels']['browse_shortcodes']); ?>
</button>
<p class="description"><?php echo esc_html($context['labels']['browser_help']); ?></p>

<hr>
<a href="https://publishpress.com/docs/the-notification-workflows/" aria-label="<?php esc_attr_e('Read more about notification workflows', 'publishpress'); ?>"><?php echo esc_html($context['labels']['read_more']); ?></a>
