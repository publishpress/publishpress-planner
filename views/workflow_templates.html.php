<?php
/**
 * Workflow template library and guided setup form.
 *
 * @package PublishPress\Notifications
 * @var array<string, array<string, mixed>> $templates Available recipes.
 * @var array<string, mixed>|null $template Selected recipe.
 * @var string $templateId Selected recipe ID.
 */

defined('ABSPATH') || exit;

$pageUrl = PublishPress\Notifications\Admin\Navigation::url(
    PublishPress\Notifications\Admin\Workflow_Templates::PAGE_SLUG
);
$postTypes = PublishPress\Notifications\Admin\Workflow_Templates::get_post_types();
$roles = PublishPress\Notifications\Admin\Workflow_Templates::get_roles();
$channels = PublishPress\Notifications\Admin\Workflow_Templates::get_channels();
$statusObjects = get_post_stati([], 'objects');
$statusOptions = [
    'new' => __('New', 'publishpress'),
    'auto-draft' => __('Auto-draft', 'publishpress'),
];
foreach ($statusObjects as $statusSlug => $statusObject) {
    $statusOptions[$statusSlug] = $statusObject->label;
}
$statusOptions['trash'] = __('Trashed', 'publishpress');

PublishPress()->settings->print_default_header(
    (object) [
        'title' => __('Workflow Templates', 'publishpress'),
        'slug' => PublishPress\Notifications\Admin\Workflow_Templates::PAGE_SLUG,
    ]
);
?>

<div class="publishpress-notifications-workflow-templates">
    <?php if (! $template) : ?>
        <p><?php esc_html_e('Start with a recipe for a common notification, then tailor it to your site.', 'publishpress'); ?></p>
        <div class="notice notice-info inline">
            <p><?php esc_html_e('Every recipe creates a draft. It will not send notifications until you review it and publish it.', 'publishpress'); ?></p>
        </div>
        <div class="publishpress-notifications-template-grid">
            <?php foreach ($templates as $templateKey => $recipe) : ?>
                <article class="card">
                    <h2><?php echo esc_html($recipe['title']); ?></h2>
                    <p><?php echo esc_html($recipe['description']); ?></p>
                    <p>
                        <a class="button button-secondary" href="<?php echo esc_url(add_query_arg('template', sanitize_key($templateKey), $pageUrl)); ?>">
                            <?php esc_html_e('Set up this workflow', 'publishpress'); ?>
                        </a>
                    </p>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else : ?>
        <p><a href="<?php echo esc_url($pageUrl); ?>">&larr; <?php esc_html_e('All templates', 'publishpress'); ?></a></p>
        <h2><?php echo esc_html($template['title']); ?></h2>
        <p><?php echo esc_html($template['description']); ?></p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="<?php echo esc_attr(PublishPress\Notifications\Admin\Workflow_Templates::CREATE_ACTION); ?>">
            <input type="hidden" name="template" value="<?php echo esc_attr($templateId); ?>">
            <?php wp_nonce_field(PublishPress\Notifications\Admin\Workflow_Templates::CREATE_ACTION); ?>

            <h3><?php esc_html_e('1. Name your workflow', 'publishpress'); ?></h3>
            <table class="form-table" role="presentation"><tbody>
                <tr>
                    <th scope="row"><label for="ppnotif-template-title"><?php esc_html_e('Workflow name', 'publishpress'); ?></label></th>
                    <td><input class="regular-text" id="ppnotif-template-title" name="notification[title]" type="text" maxlength="200" value="<?php echo esc_attr($template['title']); ?>" required></td>
                </tr>
            </tbody></table>

            <h3><?php esc_html_e('2. Choose recipients and content filters', 'publishpress'); ?></h3>
            <fieldset>
                <legend><?php esc_html_e('Who should receive it?', 'publishpress'); ?></legend>
                <?php foreach ($template['recipients'] as $recipient) : ?>
                    <?php
                    $recipientLabels = [
                        'site_admin' => __('Site Administrator', 'publishpress'),
                        'author' => __('Author of the content', 'publishpress'),
                        'comment_author' => __('Author of the triggering comment', 'publishpress'),
                        'role' => __('Users in selected roles', 'publishpress'),
                    ];
                    ?>
                    <p><label>
                        <input
                            type="checkbox"
                            name="notification[recipients][]"
                            value="<?php echo esc_attr($recipient); ?>"
                            <?php if ('role' === $recipient) : ?>
                                id="ppnotif-template-recipient-role"
                                aria-controls="ppnotif-template-roles-field"
                            <?php endif; ?>
                            <?php checked('site_admin' === $recipient); ?>
                        >
                        <?php echo esc_html(isset($recipientLabels[$recipient]) ? $recipientLabels[$recipient] : $recipient); ?>
                    </label></p>
                <?php endforeach; ?>
                <?php if (in_array('role', $template['recipients'], true)) : ?>
                    <div id="ppnotif-template-roles-field" class="publishpress-notifications-template-roles-field">
                        <label for="ppnotif-template-roles"><?php esc_html_e('Roles', 'publishpress'); ?></label>
                        <select id="ppnotif-template-roles" class="ppnotif-role-multiselect" name="notification[roles][]" multiple size="4">
                            <?php foreach ($roles as $roleSlug => $label) : ?>
                                <option value="<?php echo esc_attr($roleSlug); ?>"><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description"><?php esc_html_e('Choose at least one role if you select “Users in selected roles.”', 'publishpress'); ?></p>
                    </div>
                <?php endif; ?>
            </fieldset>

            <?php if ('post' === $template['scope']) : ?>
                <fieldset>
                    <legend><?php esc_html_e('Limit the content types', 'publishpress'); ?></legend>
                    <p class="description"><?php esc_html_e('Leave all boxes unchecked to use the event’s normal content scope. You can add more conditions in the workflow editor.', 'publishpress'); ?></p>
                    <?php foreach ($postTypes as $postType => $label) : ?>
                        <label style="display:inline-block;margin:0 1.5em .5em 0">
                            <input type="checkbox" name="notification[post_types][]" value="<?php echo esc_attr($postType); ?>" <?php checked('post' === $postType); ?>>
                            <?php echo esc_html($label); ?>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
            <?php endif; ?>

            <?php if (! empty($template['status_transition'])) : ?>
                <fieldset>
                    <legend><?php esc_html_e('Which status change should trigger it?', 'publishpress'); ?></legend>
                    <label for="ppnotif-status-from"><?php esc_html_e('From', 'publishpress'); ?></label>
                    <select id="ppnotif-status-from" name="notification[status_from]" required>
                        <?php foreach ($statusOptions as $statusSlug => $label) : ?>
                            <option value="<?php echo esc_attr($statusSlug); ?>" <?php selected('draft' === $statusSlug); ?>><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label for="ppnotif-status-to"><?php esc_html_e('To', 'publishpress'); ?></label>
                    <select id="ppnotif-status-to" name="notification[status_to]" required>
                        <?php foreach ($statusOptions as $statusSlug => $label) : ?>
                            <option value="<?php echo esc_attr($statusSlug); ?>" <?php selected('pending' === $statusSlug); ?>><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </fieldset>
            <?php endif; ?>

            <h3><?php esc_html_e('3. Write the notification', 'publishpress'); ?></h3>
            <table class="form-table" role="presentation"><tbody>
                <tr>
                    <th scope="row"><label for="ppnotif-template-subject"><?php esc_html_e('Email subject', 'publishpress'); ?></label></th>
                    <td><input class="large-text" id="ppnotif-template-subject" name="notification[subject]" type="text" maxlength="500" value="<?php echo esc_attr($template['subject']); ?>" required></td>
                </tr>
                <tr>
                    <th scope="row"><label for="ppnotif-template-body"><?php esc_html_e('Message', 'publishpress'); ?></label></th>
                    <td><textarea class="large-text" id="ppnotif-template-body" name="notification[body]" rows="8" required><?php echo esc_textarea($template['body']); ?></textarea>
                        <p class="description"><?php esc_html_e('Shortcodes such as [psppno_post title] are replaced with event details when the message is sent.', 'publishpress'); ?></p>
                    </td>
                </tr>
            </tbody></table>

            <h3><?php esc_html_e('4. Delivery channel', 'publishpress'); ?></h3>
            <label for="ppnotif-template-channel"><?php esc_html_e('Default channel for recipients without a personal preference', 'publishpress'); ?></label>
            <select id="ppnotif-template-channel" name="notification[channel]">
                <?php foreach ($channels as $channel => $label) : ?>
                    <option value="<?php echo esc_attr($channel); ?>" <?php selected('email' === $channel); ?>><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </select>
            <p class="description"><?php esc_html_e('A recipient’s saved channel preference takes precedence. Site Administrator and direct email recipients always use email. You can change this default in the workflow editor.', 'publishpress'); ?></p>

            <div class="notice notice-warning inline"><p><?php esc_html_e('This creates a draft only. Review the event, recipient choices, and conditions in the editor before publishing.', 'publishpress'); ?></p></div>
            <?php submit_button(__('Create draft and review', 'publishpress')); ?>
        </form>
    <?php endif; ?>
</div>

<?php PublishPress()->settings->print_default_footer(null); ?>
