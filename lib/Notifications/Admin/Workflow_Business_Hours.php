<?php
/**
 * Workflow business-hours delivery settings.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Admin;

\defined('ABSPATH') || exit;

class Workflow_Business_Hours
{
    const META_ENABLED = '_psppno_business_hours_enabled';
    const META_DAYS = '_psppno_business_hours_days';
    const META_START = '_psppno_business_hours_start';
    const META_END = '_psppno_business_hours_end';
    const META_HOLIDAYS = '_psppno_business_hours_holidays';
    const META_URGENT = '_psppno_business_hours_urgent';
    const NONCE_ACTION = 'psppno_save_business_hours';
    const NONCE_NAME = 'psppno_business_hours_nonce';

    /**
     * Register the workflow settings panel and save handler.
     *
     * @return void
     */
    public function init()
    {
        add_action(
            'add_meta_boxes_' . PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
            [$this, 'add_meta_box']
        );
        add_action(
            'save_post_' . PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
            [$this, 'save_settings'],
            20,
            2
        );
    }

    /**
     * Register the business-hours workflow panel.
     *
     * @return void
     */
    public function add_meta_box()
    {
        add_meta_box(
            'psppno-workflow-business-hours',
            __('Business hours', 'publishpress'),
            [$this, 'render_meta_box'],
            PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
            'side',
            'default'
        );
    }

    /**
     * Render delivery schedule settings.
     *
     * @param \WP_Post $post Current workflow.
     * @return void
     */
    public function render_meta_box($post)
    {
        $enabled = '1' === get_post_meta($post->ID, static::META_ENABLED, true);
        $urgent = '1' === get_post_meta($post->ID, static::META_URGENT, true);
        $days = get_post_meta($post->ID, static::META_DAYS, true);
        $days = is_array($days) ? $days : [1, 2, 3, 4, 5];
        $start = get_post_meta($post->ID, static::META_START, true);
        $end = get_post_meta($post->ID, static::META_END, true);
        $holidays = get_post_meta($post->ID, static::META_HOLIDAYS, true);
        $holidays = is_array($holidays) ? implode("\n", $holidays) : '';
        $weekdayLabels = [
            1 => __('Monday', 'publishpress'),
            2 => __('Tuesday', 'publishpress'),
            3 => __('Wednesday', 'publishpress'),
            4 => __('Thursday', 'publishpress'),
            5 => __('Friday', 'publishpress'),
            6 => __('Saturday', 'publishpress'),
            7 => __('Sunday', 'publishpress'),
        ];

        $start = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $start) ? $start : '09:00';
        $end = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $end) ? $end : '17:00';

        wp_nonce_field(static::NONCE_ACTION, static::NONCE_NAME);
        ?>
        <input type="hidden" name="psppno_business_hours[enabled]" value="0" />
        <p>
            <label>
                <input type="checkbox" name="psppno_business_hours[enabled]" value="1" <?php checked($enabled); ?> />
                <?php esc_html_e('Defer delivery outside working hours', 'publishpress'); ?>
            </label>
        </p>
        <p class="description">
            <?php esc_html_e('Registered recipients use the time zone in their Notifications profile preference. Other recipients use the site time zone.', 'publishpress'); ?>
        </p>
        <p><strong><?php esc_html_e('Working days', 'publishpress'); ?></strong></p>
        <?php foreach ($weekdayLabels as $day => $label) : ?>
            <label style="display:inline-block;margin:0 8px 6px 0">
                <input type="checkbox" name="psppno_business_hours[days][]" value="<?php echo esc_attr((string) $day); ?>" <?php checked(in_array($day, array_map('absint', $days), true)); ?> />
                <?php echo esc_html($label); ?>
            </label>
        <?php endforeach; ?>
        <p>
            <label for="psppno-business-hours-start"><?php esc_html_e('From', 'publishpress'); ?></label>
            <input id="psppno-business-hours-start" type="time" name="psppno_business_hours[start]" value="<?php echo esc_attr($start); ?>" />
            <label for="psppno-business-hours-end"><?php esc_html_e('to', 'publishpress'); ?></label>
            <input id="psppno-business-hours-end" type="time" name="psppno_business_hours[end]" value="<?php echo esc_attr($end); ?>" />
        </p>
        <p class="description">
            <?php esc_html_e('Overnight hours are supported. For example, 22:00 to 02:00 runs from the selected day into the next morning.', 'publishpress'); ?>
        </p>
        <p>
            <label for="psppno-business-hours-holidays"><strong><?php esc_html_e('Holidays', 'publishpress'); ?></strong></label>
            <textarea id="psppno-business-hours-holidays" name="psppno_business_hours[holidays]" rows="4" class="widefat" placeholder="YYYY-MM-DD"><?php echo esc_textarea($holidays); ?></textarea>
        </p>
        <p class="description">
            <?php esc_html_e('Enter holiday dates using YYYY-MM-DD. Separate dates with commas or put each date on a new line. Deliveries are held until the next selected working day.', 'publishpress'); ?>
        </p>
        <hr />
        <p>
            <label>
                <input type="checkbox" name="psppno_business_hours[urgent]" value="1" <?php checked($urgent); ?> />
                <?php esc_html_e('Treat this workflow as urgent and send immediately', 'publishpress'); ?>
            </label>
        </p>
        <p class="description"><?php esc_html_e('Urgent workflows bypass the working-hours schedule.', 'publishpress'); ?></p>
        <?php
    }

    /**
     * Save validated workflow schedule settings.
     *
     * @param int      $postId Workflow ID.
     * @param \WP_Post $post Workflow post.
     * @return void
     */
    public function save_settings($postId, $post)
    {
        if (
            ! $post instanceof \WP_Post
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $post->post_type
            || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
            || wp_is_post_revision($postId)
            || ! current_user_can('edit_post', $postId)
            // phpcs:disable WordPress.Security.NonceVerification.Missing -- A dedicated nonce is verified before reading the settings.
            || ! isset($_POST[static::NONCE_NAME])
            || ! is_scalar($_POST[static::NONCE_NAME])
            || ! wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST[static::NONCE_NAME])),
                static::NONCE_ACTION
            )
            || ! isset($_POST['psppno_business_hours'])
            || ! is_array($_POST['psppno_business_hours'])
        ) {
            // phpcs:enable WordPress.Security.NonceVerification.Missing
            return;
        }

        // The nonce is verified above; each field below is allow-listed and normalized.
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $input = wp_unslash($_POST['psppno_business_hours']);
        // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $input = is_array($input) ? $input : [];
        $days = [];
        if (isset($input['days']) && is_array($input['days'])) {
            foreach ($input['days'] as $day) {
                if (! is_scalar($day)) {
                    continue;
                }
                $day = absint($day);
                if ($day >= 1 && $day <= 7) {
                    $days[] = $day;
                }
            }
            $days = array_values(array_unique($days));
        }
        if (empty($days)) {
            $days = [1, 2, 3, 4, 5];
        }
        sort($days);

        $start = isset($input['start']) && is_scalar($input['start'])
            ? sanitize_text_field($input['start'])
            : '09:00';
        $end = isset($input['end']) && is_scalar($input['end'])
            ? sanitize_text_field($input['end'])
            : '17:00';
        if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start)) {
            $start = '09:00';
        }
        if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $end) || $end === $start) {
            $end = '17:00' !== $start ? '17:00' : '18:00';
        }

        $holidayInput = isset($input['holidays']) && is_scalar($input['holidays'])
            ? sanitize_textarea_field($input['holidays'])
            : '';
        $holidays = [];
        foreach (array_slice(preg_split('/[\r\n,]+/', $holidayInput), 0, 366) as $date) {
            $date = trim($date);
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));
            if ($parsed && $parsed->format('Y-m-d') === $date) {
                $holidays[] = $date;
            }
        }

        $enabled = isset($input['enabled']) && is_scalar($input['enabled']) && '1' === (string) $input['enabled'];
        $urgent = isset($input['urgent']) && is_scalar($input['urgent']) && '1' === (string) $input['urgent'];
        update_post_meta($postId, static::META_ENABLED, $enabled ? '1' : '0');
        update_post_meta($postId, static::META_DAYS, $days);
        update_post_meta($postId, static::META_START, $start);
        update_post_meta($postId, static::META_END, $end);
        update_post_meta($postId, static::META_HOLIDAYS, array_values(array_unique($holidays)));
        update_post_meta($postId, static::META_URGENT, $urgent ? '1' : '0');
    }
}
