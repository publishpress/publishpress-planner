<?php
/**
 * Searchable workflow event selector.
 *
 * JavaScript populates this from the canonical event checkboxes. The select has
 * no name, so saved workflow metadata remains unchanged.
 *
 * @package PublishPress\Notifications
 */

defined('ABSPATH') || exit;
?>
<label for="publishpress-notifications-event-selector" class="screen-reader-text">
    <?php esc_html_e('When to notify?', 'publishpress'); ?>
</label>
<select
    id="publishpress-notifications-event-selector"
    class="publishpress-notifications-event-selector"
    multiple="multiple"
    hidden
    aria-label="<?php esc_attr_e('When to notify?', 'publishpress'); ?>"
    data-placeholder="<?php esc_attr_e('Search and select events', 'publishpress'); ?>"
></select>
