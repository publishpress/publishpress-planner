<?php
/**
 * Following admin screen.
 *
 * @package PublishPress\Notifications
 *
 * @var WP_Query $followingQuery Followed posts query.
 * @var string   $notice         Redirect notice.
 * @var string   $pageUrl        Current screen URL.
 */

defined('ABSPATH') || exit;
?>
<?php
PublishPress()->settings->print_default_header(
    (object) [
        'title' => __('Following', 'publishpress'),
        'slug' => 'following',
    ]
);
?>

    <?php if ('unfollowed' === $notice) : ?>
        <div class="notice notice-success is-dismissible">
            <p><?php echo esc_html__('You are no longer following that post.', 'publishpress'); ?></p>
        </div>
    <?php endif; ?>

    <p>
        <?php
        echo esc_html__(
            'Posts you follow appear here. Use Follow and Unfollow on content list screens to manage this list.',
            'publishpress'
        );
        ?>
    </p>

    <table class="wp-list-table widefat fixed striped table-view-list posts">
        <thead>
            <tr>
                <th scope="col" class="manage-column column-title column-primary">
                    <?php echo esc_html__('Title', 'publishpress'); ?>
                </th>
                <th scope="col" class="manage-column">
                    <?php echo esc_html__('Post type', 'publishpress'); ?>
                </th>
                <th scope="col" class="manage-column">
                    <?php echo esc_html__('Status', 'publishpress'); ?>
                </th>
                <th scope="col" class="manage-column">
                    <?php echo esc_html__('Author', 'publishpress'); ?>
                </th>
                <th scope="col" class="manage-column column-date">
                    <?php echo esc_html__('Last updated', 'publishpress'); ?>
                </th>
                <th scope="col" class="manage-column">
                    <?php echo esc_html__('Action', 'publishpress'); ?>
                </th>
            </tr>
        </thead>
        <tbody>
            <?php if ($followingQuery->have_posts()) : ?>
                <?php foreach ($followingQuery->posts as $psppnoFollowedPost) : ?>
                    <?php
                    $psppnoCanRead = current_user_can('read_post', $psppnoFollowedPost->ID);
                    $psppnoEditUrl = $psppnoCanRead ? get_edit_post_link($psppnoFollowedPost->ID) : '';
                    $psppnoViewUrl = $psppnoCanRead
                        ? get_permalink($psppnoFollowedPost)
                        : '';
                    $psppnoTitleUrl = $psppnoEditUrl ? $psppnoEditUrl : $psppnoViewUrl;
                    $psppnoPostTypeObject = $psppnoCanRead ? get_post_type_object($psppnoFollowedPost->post_type) : null;
                    $psppnoStatusObject = $psppnoCanRead ? get_post_status_object($psppnoFollowedPost->post_status) : null;
                    $psppnoTitle = $psppnoCanRead
                        ? get_the_title($psppnoFollowedPost)
                        : __('Content is no longer available to you.', 'publishpress');
                    if ($psppnoCanRead && '' === $psppnoTitle) {
                        $psppnoTitle = __('(no title)', 'publishpress');
                    }
                    $psppnoUnfollowUrl = wp_nonce_url(
                        add_query_arg(
                            [
                                'action' => \PublishPress\Notifications\Admin\Following::UNFOLLOW_ACTION,
                                'post_id' => $psppnoFollowedPost->ID,
                            ],
                            admin_url('admin-post.php')
                        ),
                        \PublishPress\Notifications\Admin\Following::UNFOLLOW_ACTION . '_' . $psppnoFollowedPost->ID
                    );
                    ?>
                    <tr>
                        <td class="title column-title has-row-actions column-primary" data-colname="<?php echo esc_attr__('Title', 'publishpress'); ?>">
                            <strong>
                                <?php if ($psppnoTitleUrl) : ?>
                                    <a href="<?php echo esc_url($psppnoTitleUrl); ?>">
                                        <?php echo esc_html($psppnoTitle); ?>
                                    </a>
                                <?php else : ?>
                                    <?php echo esc_html($psppnoTitle); ?>
                                <?php endif; ?>
                            </strong>
                            <button type="button" class="toggle-row">
                                <span class="screen-reader-text">
                                    <?php echo esc_html__('Show more details', 'publishpress'); ?>
                                </span>
                            </button>
                        </td>
                        <td data-colname="<?php echo esc_attr__('Post type', 'publishpress'); ?>">
                            <?php
                            echo esc_html(
                                ! $psppnoCanRead
                                    ? __('Unavailable', 'publishpress')
                                    : ($psppnoPostTypeObject
                                        ? $psppnoPostTypeObject->labels->singular_name
                                        : $psppnoFollowedPost->post_type)
                            );
                            ?>
                        </td>
                        <td data-colname="<?php echo esc_attr__('Status', 'publishpress'); ?>">
                            <?php
                            echo esc_html(
                                ! $psppnoCanRead
                                    ? __('Unavailable', 'publishpress')
                                    : ($psppnoStatusObject
                                        ? $psppnoStatusObject->label
                                        : $psppnoFollowedPost->post_status)
                            );
                            ?>
                        </td>
                        <td data-colname="<?php echo esc_attr__('Author', 'publishpress'); ?>">
                            <?php if ($psppnoCanRead) : ?>
                                <?php echo esc_html(get_the_author_meta('display_name', $psppnoFollowedPost->post_author)); ?>
                            <?php else : ?>
                                &mdash;
                            <?php endif; ?>
                        </td>
                        <td class="date column-date" data-colname="<?php echo esc_attr__('Last updated', 'publishpress'); ?>">
                            <?php if ($psppnoCanRead) : ?>
                                <?php echo esc_html(get_the_modified_date('', $psppnoFollowedPost)); ?>
                            <?php else : ?>
                                &mdash;
                            <?php endif; ?>
                        </td>
                        <td data-colname="<?php echo esc_attr__('Action', 'publishpress'); ?>">
                            <a href="<?php echo esc_url($psppnoUnfollowUrl); ?>">
                                <?php echo esc_html__('Unfollow', 'publishpress'); ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else : ?>
                <tr class="no-items">
                    <td class="colspanchange" colspan="6">
                        <?php echo esc_html__('You are not following any posts.', 'publishpress'); ?>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <?php if ($followingQuery->max_num_pages > 1) : ?>
        <?php
        $psppnoLargeNumber = 999999999;
        $psppnoPagination = paginate_links(
            [
                'base' => str_replace(
                    (string) $psppnoLargeNumber,
                    '%#%',
                    esc_url(add_query_arg('paged', $psppnoLargeNumber, $pageUrl))
                ),
                'format' => '',
                'current' => max(1, absint($followingQuery->get('paged'))),
                'total' => (int) $followingQuery->max_num_pages,
                'prev_text' => '<span class="screen-reader-text">'
                    . esc_html__('Previous page', 'publishpress')
                    . '</span><span aria-hidden="true">&laquo;</span>',
                'next_text' => '<span class="screen-reader-text">'
                    . esc_html__('Next page', 'publishpress')
                    . '</span><span aria-hidden="true">&raquo;</span>',
            ]
        );
        ?>
        <?php if ($psppnoPagination) : ?>
            <div class="tablenav bottom">
                <div class="tablenav-pages">
                    <?php echo wp_kses_post($psppnoPagination); ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
<?php PublishPress()->settings->print_default_footer(null); ?>
