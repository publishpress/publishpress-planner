<?php
/**
 * First-run workflow setup wizard.
 *
 * @package PublishPress\Notifications
 * @var string $stage Current wizard stage.
 * @var string $templateId Selected recipe ID.
 * @var array<string, mixed>|null $template Selected recipe.
 * @var array<string, array<string, mixed>> $templates Available recipes.
 * @var string $pageUrl Wizard URL.
 * @var string $workflowsUrl Workflow list URL.
 * @var string $newWorkflowUrl New workflow editor URL.
 * @var array<string, string> $roles Available recipient roles.
 * @var array<string, string> $postTypes Supported content types.
 * @var array<string, string> $channels Available channels.
 * @var array<string, string> $statusOptions Available content statuses.
 * @var string $notice Notice key.
 */

defined('ABSPATH') || exit;

$noticeMessages = [
    'choose_role' => __('Choose at least one role, or remove the role recipient.', 'publishpress'),
    'choose_recipient' => __('Choose at least one recipient for this workflow.', 'publishpress'),
    'choose_status' => __('Choose a valid previous and new status.', 'publishpress'),
    'invalid_template' => __('That workflow recipe is unavailable. Choose another one.', 'publishpress'),
    'create_failed' => __('The workflow draft could not be created. Please try again.', 'publishpress'),
];
$isConfigure = 'configure' === $stage && is_array($template);
$stepLabels = [
    __('Choose a recipe', 'publishpress'),
    __('Choose recipients', 'publishpress'),
    __('Write the message', 'publishpress'),
    __('Review and create', 'publishpress'),
];

PublishPress()->settings->print_default_header(
    (object) [
        'title' => __('Set up your first notification', 'publishpress'),
        'slug' => PublishPress\Notifications\Admin\Workflow_Setup_Wizard::PAGE_SLUG,
    ]
);
?>
<div class="ppnotif-setup-wizard">
    <?php if (! empty($noticeMessages[$notice])) : ?>
        <div class="notice notice-error inline"><p><?php echo esc_html($noticeMessages[$notice]); ?></p></div>
    <?php endif; ?>

    <?php if ('start' === $stage) : ?>
        <div class="ppnotif-setup-wizard__welcome">
            <p class="ppnotif-setup-wizard__eyebrow"><?php esc_html_e('GETTING STARTED', 'publishpress'); ?></p>
            <h1><?php esc_html_e('Let’s set up your first notification', 'publishpress'); ?></h1>
            <p class="ppnotif-setup-wizard__lead"><?php esc_html_e('A workflow tells Notifications what should happen, who should hear about it, and what message to send. Choose how you want to begin.', 'publishpress'); ?></p>
        </div>

        <div class="ppnotif-setup-wizard__start-options">
            <article class="ppnotif-setup-wizard__option ppnotif-setup-wizard__option--primary">
                <h2><?php esc_html_e('Create a workflow from a recipe', 'publishpress'); ?></h2>
                <p><?php esc_html_e('Choose a common notification, customize its recipients and message, then review the draft before it can send anything.', 'publishpress'); ?></p>
                <a class="button button-primary button-hero" href="<?php echo esc_url(add_query_arg('stage', 'recipes', $pageUrl)); ?>"><?php esc_html_e('Start with a recipe', 'publishpress'); ?></a>
            </article>
            <article class="ppnotif-setup-wizard__option">
                <h2><?php esc_html_e('Create a workflow from scratch', 'publishpress'); ?></h2>
                <p><?php esc_html_e('Open the workflow editor and choose the event, recipients, and message yourself.', 'publishpress'); ?></p>
                <a class="button button-secondary" href="<?php echo esc_url($newWorkflowUrl); ?>"><?php esc_html_e('Open the workflow editor', 'publishpress'); ?></a>
            </article>
            <article class="ppnotif-setup-wizard__option">
                <h2><?php esc_html_e('I already have a workflow', 'publishpress'); ?></h2>
                <p><?php esc_html_e('Go to your workflows to review, edit, or publish an existing notification.', 'publishpress'); ?></p>
                <a class="button button-secondary" href="<?php echo esc_url($workflowsUrl); ?>"><?php esc_html_e('View workflows', 'publishpress'); ?></a>
            </article>
        </div>
        <p class="ppnotif-setup-wizard__skip"><a href="<?php echo esc_url($workflowsUrl); ?>"><?php esc_html_e('Skip setup for now', 'publishpress'); ?></a></p>

    <?php elseif ('recipes' === $stage) : ?>
        <ol class="ppnotif-setup-wizard__progress" aria-label="<?php esc_attr_e('Setup progress', 'publishpress'); ?>">
            <?php foreach ($stepLabels as $index => $label) : ?>
                <li class="<?php echo 0 === $index ? 'is-current' : ''; ?>"><span><?php echo esc_html((string) ($index + 1)); ?></span><?php echo esc_html($label); ?></li>
            <?php endforeach; ?>
        </ol>
        <div class="ppnotif-setup-wizard__heading">
            <p class="ppnotif-setup-wizard__eyebrow"><?php esc_html_e('STEP 1 OF 4', 'publishpress'); ?></p>
            <h1><?php esc_html_e('What would you like to be notified about?', 'publishpress'); ?></h1>
            <p><?php esc_html_e('Choose a recipe to get a safe draft with a suggested event and message. You can adjust the details next.', 'publishpress'); ?></p>
        </div>
        <div class="ppnotif-setup-wizard__recipe-grid">
            <?php foreach ($templates as $key => $recipe) : ?>
                <article class="ppnotif-setup-wizard__recipe">
                    <h2><?php echo esc_html($recipe['title']); ?></h2>
                    <p><?php echo esc_html($recipe['description']); ?></p>
                    <a class="button button-primary" href="<?php echo esc_url(add_query_arg(['stage' => 'configure', 'template' => sanitize_key($key)], $pageUrl)); ?>"><?php esc_html_e('Choose this recipe', 'publishpress'); ?></a>
                </article>
            <?php endforeach; ?>
        </div>
        <p><a href="<?php echo esc_url($pageUrl); ?>">&larr; <?php esc_html_e('Back to setup choices', 'publishpress'); ?></a></p>

    <?php elseif ($isConfigure) : ?>
        <ol class="ppnotif-setup-wizard__progress" aria-label="<?php esc_attr_e('Setup progress', 'publishpress'); ?>">
            <?php foreach ($stepLabels as $index => $label) : ?>
                <li class="<?php echo $index < 3 ? 'is-current' : ''; ?>" data-wizard-progress="<?php echo esc_attr((string) $index); ?>"><span><?php echo esc_html((string) ($index + 1)); ?></span><?php echo esc_html($label); ?></li>
            <?php endforeach; ?>
        </ol>

        <form class="ppnotif-setup-wizard__form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-wizard-form>
            <input type="hidden" name="action" value="<?php echo esc_attr(PublishPress\Notifications\Admin\Workflow_Templates::CREATE_ACTION); ?>">
            <input type="hidden" name="template" value="<?php echo esc_attr($templateId); ?>">
            <input type="hidden" name="setup_wizard" value="1">
            <?php wp_nonce_field(PublishPress\Notifications\Admin\Workflow_Templates::CREATE_ACTION); ?>
            <div class="ppnotif-setup-wizard__form-error" data-wizard-error role="alert" hidden></div>

            <section class="ppnotif-setup-wizard__panel" data-wizard-panel="0">
                <p class="ppnotif-setup-wizard__eyebrow"><?php esc_html_e('STEP 2 OF 4', 'publishpress'); ?></p>
                <h1><?php esc_html_e('Choose who should receive it', 'publishpress'); ?></h1>
                <p class="description"><?php echo esc_html($template['description']); ?></p>
                <div class="ppnotif-setup-wizard__field">
                    <label for="ppnotif-wizard-title"><?php esc_html_e('Workflow name', 'publishpress'); ?></label>
                    <input class="regular-text" id="ppnotif-wizard-title" name="notification[title]" type="text" maxlength="200" value="<?php echo esc_attr($template['title']); ?>" required>
                </div>
                <fieldset class="ppnotif-setup-wizard__recipients">
                    <legend><?php esc_html_e('Who should receive the notification?', 'publishpress'); ?></legend>
                    <?php
                    $recipientLabels = [
                        'site_admin' => __('Site Administrator', 'publishpress'),
                        'author' => __('Author of the content', 'publishpress'),
                        'comment_author' => __('Author of the triggering comment', 'publishpress'),
                        'role' => __('Users in selected roles', 'publishpress'),
                    ];
                    foreach ($template['recipients'] as $recipient) :
                    ?>
                        <label class="ppnotif-setup-wizard__check"><input type="checkbox" name="notification[recipients][]" value="<?php echo esc_attr($recipient); ?>" <?php if ('role' === $recipient) : ?>id="ppnotif-wizard-role-recipient" aria-controls="ppnotif-wizard-roles-field"<?php endif; ?> <?php checked('site_admin' === $recipient); ?>> <?php echo esc_html(isset($recipientLabels[$recipient]) ? $recipientLabels[$recipient] : $recipient); ?></label>
                    <?php endforeach; ?>
                    <?php if (in_array('role', $template['recipients'], true)) : ?>
                        <div id="ppnotif-wizard-roles-field" class="ppnotif-setup-wizard__roles" hidden>
                            <label for="ppnotif-wizard-roles"><?php esc_html_e('Roles', 'publishpress'); ?></label>
                            <select id="ppnotif-wizard-roles" class="ppnotif-role-multiselect" name="notification[roles][]" multiple>
                                <?php foreach ($roles as $roleSlug => $label) : ?>
                                    <option value="<?php echo esc_attr($roleSlug); ?>"><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php esc_html_e('Select one or more roles.', 'publishpress'); ?></p>
                        </div>
                    <?php endif; ?>
                </fieldset>

                <?php if ('post' === $template['scope']) : ?>
                    <fieldset class="ppnotif-setup-wizard__filters">
                        <legend><?php esc_html_e('Limit which content types can trigger it', 'publishpress'); ?></legend>
                        <p class="description"><?php esc_html_e('Leave these unchecked to use the event’s normal content scope.', 'publishpress'); ?></p>
                        <?php foreach ($postTypes as $postType => $label) : ?>
                            <label class="ppnotif-setup-wizard__check"><input type="checkbox" name="notification[post_types][]" value="<?php echo esc_attr($postType); ?>" <?php checked('post' === $postType); ?>> <?php echo esc_html($label); ?></label>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endif; ?>

                <?php if (! empty($template['status_transition'])) : ?>
                    <fieldset class="ppnotif-setup-wizard__filters">
                        <legend><?php esc_html_e('Which status change should trigger it?', 'publishpress'); ?></legend>
                        <label for="ppnotif-wizard-status-from"><?php esc_html_e('From', 'publishpress'); ?></label>
                        <select id="ppnotif-wizard-status-from" name="notification[status_from]">
                            <?php foreach ($statusOptions as $statusSlug => $label) : ?>
                                <option value="<?php echo esc_attr($statusSlug); ?>" <?php selected('draft' === $statusSlug); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label for="ppnotif-wizard-status-to"><?php esc_html_e('To', 'publishpress'); ?></label>
                        <select id="ppnotif-wizard-status-to" name="notification[status_to]">
                            <?php foreach ($statusOptions as $statusSlug => $label) : ?>
                                <option value="<?php echo esc_attr($statusSlug); ?>" <?php selected('pending' === $statusSlug); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </fieldset>
                <?php endif; ?>
                <div class="ppnotif-setup-wizard__actions">
                    <a class="button button-secondary" href="<?php echo esc_url(add_query_arg('stage', 'recipes', $pageUrl)); ?>"><?php esc_html_e('Back', 'publishpress'); ?></a>
                    <button type="button" class="button button-primary" data-wizard-next><?php esc_html_e('Continue', 'publishpress'); ?></button>
                </div>
            </section>

            <section class="ppnotif-setup-wizard__panel" data-wizard-panel="1">
                <p class="ppnotif-setup-wizard__eyebrow"><?php esc_html_e('STEP 3 OF 4', 'publishpress'); ?></p>
                <h1><?php esc_html_e('Write the notification', 'publishpress'); ?></h1>
                <div class="ppnotif-setup-wizard__field">
                    <label for="ppnotif-wizard-subject"><?php esc_html_e('Email subject', 'publishpress'); ?></label>
                    <input class="large-text" id="ppnotif-wizard-subject" name="notification[subject]" type="text" maxlength="500" value="<?php echo esc_attr($template['subject']); ?>" required>
                </div>
                <div class="ppnotif-setup-wizard__field">
                    <label for="ppnotif-wizard-body"><?php esc_html_e('Message', 'publishpress'); ?></label>
                    <textarea class="large-text" id="ppnotif-wizard-body" name="notification[body]" rows="8" required><?php echo esc_textarea($template['body']); ?></textarea>
                    <p class="description"><?php esc_html_e('Shortcodes such as [psppno_post title] are replaced with event details when the message is sent.', 'publishpress'); ?></p>
                </div>
                <div class="ppnotif-setup-wizard__field">
                    <label for="ppnotif-wizard-channel"><?php esc_html_e('Default delivery channel', 'publishpress'); ?></label>
                    <select id="ppnotif-wizard-channel" name="notification[channel]">
                        <?php foreach ($channels as $channel => $label) : ?>
                            <option value="<?php echo esc_attr($channel); ?>" <?php selected('email' === $channel); ?>><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description"><?php esc_html_e('A recipient’s saved channel preference takes precedence. Site Administrator and direct email recipients always use email.', 'publishpress'); ?></p>
                </div>
                <div class="ppnotif-setup-wizard__actions">
                    <button type="button" class="button button-secondary" data-wizard-back><?php esc_html_e('Back', 'publishpress'); ?></button>
                    <button type="button" class="button button-primary" data-wizard-next><?php esc_html_e('Review workflow', 'publishpress'); ?></button>
                </div>
            </section>

            <section class="ppnotif-setup-wizard__panel" data-wizard-panel="2">
                <p class="ppnotif-setup-wizard__eyebrow"><?php esc_html_e('STEP 4 OF 4', 'publishpress'); ?></p>
                <h1><?php esc_html_e('Review your workflow draft', 'publishpress'); ?></h1>
                <p><?php esc_html_e('Creating this draft will not send notifications. You’ll review the event and other settings in the workflow editor before publishing it.', 'publishpress'); ?></p>
                <dl class="ppnotif-setup-wizard__summary">
                    <div><dt><?php esc_html_e('Workflow', 'publishpress'); ?></dt><dd data-review-title></dd></div>
                    <div><dt><?php esc_html_e('Recipe', 'publishpress'); ?></dt><dd><?php echo esc_html($template['title']); ?></dd></div>
                    <div><dt><?php esc_html_e('Recipients', 'publishpress'); ?></dt><dd data-review-recipients></dd></div>
                    <div><dt><?php esc_html_e('Subject', 'publishpress'); ?></dt><dd data-review-subject></dd></div>
                    <div><dt><?php esc_html_e('Default channel', 'publishpress'); ?></dt><dd data-review-channel></dd></div>
                </dl>
                <div class="notice notice-warning inline"><p><?php esc_html_e('After creation, the editor lets you check the trigger, preview the message, and publish the workflow when you are ready.', 'publishpress'); ?></p></div>
                <div class="ppnotif-setup-wizard__actions">
                    <button type="button" class="button button-secondary" data-wizard-back><?php esc_html_e('Back', 'publishpress'); ?></button>
                    <?php submit_button(__('Create draft and review', 'publishpress'), 'primary', 'submit', false); ?>
                </div>
            </section>
        </form>
    <?php endif; ?>
</div>
<?php PublishPress()->settings->print_default_footer(null); ?>
