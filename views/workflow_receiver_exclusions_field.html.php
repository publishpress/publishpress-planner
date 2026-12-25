<?php
defined('ABSPATH') || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included inside a method (View::render() or its caller), so its variables are local, not globals.
$hasExclusions = ! empty($context['selected_users'])
    || ! empty($context['selected_roles'])
    || '' !== trim($context['selected_emails']);
?>
<div class="ppnotif-recipient-exclusions">
    <label
        for="publishpress-notifications-exclusions-toggle"
        class="publishpress-notifications-exclusions-toggle-label"
    >
        <input
            type="checkbox"
            id="publishpress-notifications-exclusions-toggle"
            aria-controls="publishpress-notifications-exclusions-panel"
            <?php checked($hasExclusions); ?>
        >
        <?php esc_html_e('Exclude some users, roles, or emails', 'publishpress'); ?>
    </label>

    <div
        id="publishpress-notifications-exclusions-panel"
        class="publishpress-filter-checkbox-list"
    >
        <p class="description">
            <?php
            esc_html_e(
                'These users, roles, and addresses are removed from every recipient group above.',
                'publishpress'
            );
            ?>
        </p>
        <label for="publishpress_notif_excluded_users">
            <?php esc_html_e('Users to exclude', 'publishpress'); ?>
        </label>
        <select
                multiple="multiple"
                name="<?php echo esc_attr($context['user_input_name']); ?>"
                id="publishpress_notif_excluded_users"
                class="publishpress_notif_excluded_user_list">
            <?php foreach ($context['users'] as $user) : ?>
                <option
                        value="<?php echo esc_attr($user->ID); ?>"
                        <?php selected(in_array((int) $user->ID, $context['selected_users'], true)); ?>>
                    <?php
                    echo esc_html(
                        sprintf(
                            '%1$s — %2$s',
                            $user->display_name,
                            $user->user_email
                        )
                    );
                    ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="publishpress_notif_excluded_roles">
            <?php esc_html_e('Roles to exclude', 'publishpress'); ?>
        </label>
        <select
                multiple="multiple"
                name="<?php echo esc_attr($context['role_input_name']); ?>"
                id="publishpress_notif_excluded_roles"
                class="publishpress_notif_excluded_role_list">
            <?php foreach ($context['roles'] as $roleSlug => $roleData) : ?>
                <option
                        value="<?php echo esc_attr($roleSlug); ?>"
                        <?php selected(in_array($roleSlug, $context['selected_roles'], true)); ?>>
                    <?php echo esc_html(translate_user_role($roleData['name'])); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="publishpress_notif_excluded_emails">
            <?php esc_html_e('Email addresses to exclude', 'publishpress'); ?>
        </label>
        <textarea
                name="<?php echo esc_attr($context['email_input_name']); ?>"
                id="publishpress_notif_excluded_emails"
                rows="3"
                maxlength="5000"
                placeholder="<?php esc_attr_e('One email address per line', 'publishpress'); ?>"><?php
            echo esc_textarea($context['selected_emails']);
            ?></textarea>
    </div>
</div>
