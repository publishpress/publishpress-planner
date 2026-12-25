<?php
defined('ABSPATH') || exit;
?>

<?php
PublishPress()->settings->print_default_header(
    (object) [
        'title' => __('Notification Import / Export', 'publishpress'),
        'slug' => 'workflow-import-export',
    ]
);
?>

    <p>
        <?php
        esc_html_e(
            'Move notification workflows between sites with a versioned JSON file.',
            'publishpress'
        );
        ?>
    </p>

    <div class="card">
        <h2><?php esc_html_e('Export notifications', 'publishpress'); ?></h2>
        <p>
            <?php
            esc_html_e(
                'Download every notification you can edit. You can also export one notification from its row action on the Notifications screen.',
                'publishpress'
            );
            ?>
        </p>
        <p class="description">
            <?php
            esc_html_e(
                'The JSON file can contain recipient email addresses and message content. Store it securely.',
                'publishpress'
            );
            ?>
        </p>
        <form action="<?php echo esc_url($context['action_url']); ?>" method="post">
            <input type="hidden" name="action" value="<?php echo esc_attr($context['export_action']); ?>">
            <?php wp_nonce_field($context['export_action']); ?>
            <?php
            submit_button(
                __('Export All Notifications', 'publishpress'),
                'secondary',
                'submit',
                false
            );
            ?>
        </form>
    </div>

    <div class="card">
        <h2><?php esc_html_e('Import notifications', 'publishpress'); ?></h2>
        <p>
            <?php
            esc_html_e(
                'Upload a notifications JSON export or paste its contents below.',
                'publishpress'
            );
            ?>
        </p>
        <div class="notice notice-info inline">
            <p>
                <?php
                esc_html_e(
                    'Imported notifications are always created as drafts. Review their events, recipients, and email settings before publishing.',
                    'publishpress'
                );
                ?>
            </p>
        </div>
        <form
                action="<?php echo esc_url($context['action_url']); ?>"
                method="post"
                enctype="multipart/form-data">
            <input type="hidden" name="action" value="<?php echo esc_attr($context['import_action']); ?>">
            <?php wp_nonce_field($context['import_action']); ?>

            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row">
                            <label for="ppnotif-json-file">
                                <?php esc_html_e('JSON file', 'publishpress'); ?>
                            </label>
                        </th>
                        <td>
                            <input
                                    type="file"
                                    id="ppnotif-json-file"
                                    name="ppnotif_json_file"
                                    accept=".json,application/json">
                            <p class="description">
                                <?php
                                echo esc_html(
                                    sprintf(
                                        /* translators: %s: maximum upload size. */
                                        __('Maximum file size: %s', 'publishpress'),
                                        $context['max_upload_size']
                                    )
                                );
                                ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="ppnotif-json-text">
                                <?php esc_html_e('Or paste JSON', 'publishpress'); ?>
                            </label>
                        </th>
                        <td>
                            <textarea
                                    id="ppnotif-json-text"
                                    name="ppnotif_json_text"
                                    class="large-text code"
                                    rows="12"
                                    spellcheck="false"></textarea>
                        </td>
                    </tr>
                </tbody>
            </table>

            <?php submit_button(__('Import as Drafts', 'publishpress')); ?>
        </form>
    </div>
<?php PublishPress()->settings->print_default_footer(null); ?>
