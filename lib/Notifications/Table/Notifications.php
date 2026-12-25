<?php
/**
 * @package     PublishPress\Notifications
 * @author      PublishPress <help@publishpress.com>
 * @copyright   Copyright (c) 2022 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       1.0.0
 */

namespace PublishPress\Notifications\Table;

defined('ABSPATH') || exit;

use WP_Query;

class Notifications extends Base
{
    /**
     * Constructor, we override the parent to pass our own arguments
     * We usually focus on three parameters: singular and plural labels, as well as whether the class supports AJAX.
     */
    public function __construct()
    {
        parent::__construct(
            [
                'singular' => 'pp_notification_list_notification',
                'plural'   => 'pp_notification_list_notifications',
                'ajax'     => false,
            ]
        );
    }

    /**
     * Add extra markup in the toolbars before or after the list
     *
     * @param string $which , helps you decide if you add the markup after (bottom) or before (top) the list
     */
    public function extra_tablenav($which)
    {
        // Intentionally empty. Kept for WP_List_Table API compatibility.
    }

    /**
     * Handles the post date column output.
     *
     * @param WP_Post $post The current WP_Post object.
     * @global string $mode List table view mode.
     *
     */
    public function column_post_date($post)
    {
        global $mode;

        if ('0000-00-00 00:00:00' === $post->post_date) {
            $t_time    = $h_time = __('Undefined', 'publishpress');
            $time_diff = 0;
        } else {
            $t_time = get_the_time(__('Y/m/d g:i:s a', 'publishpress'));
            $m_time = $post->post_date;
            $time   = get_post_time('G', true, $post);

            $time_diff = time() - $time;

            if ($time_diff > 0 && $time_diff < DAY_IN_SECONDS) {
                $h_time = sprintf(
                    /* translators: %s: human-readable time difference. */
                    __('%s ago', 'publishpress'),
                    human_time_diff($time)
                );
            } else {
                $h_time = mysql2date(__('Y/m/d', 'publishpress'), $m_time);
            }
        }

        /** This filter is documented in wp-admin/includes/class-wp-posts-list-table.php */
        echo '<abbr title="' . esc_attr($t_time) . '">' . esc_html($h_time) . '</abbr>';
    }

    /**
     * Prepare the table with different parameters, pagination, columns and table elements
     */
    public function prepare_items()
    {
        global $wpdb;

        $this->_column_headers = [
            $this->get_columns(),
            $this->get_hidden_columns(),
            $this->get_sortable_columns(),
        ];

        /* -- Ordering parameters -- */
        // Parameters that are going to be used to order the result
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list sorting parameter.
        $orderby = !empty($_GET["orderby"]) ? $wpdb->_real_escape(sanitize_key(wp_unslash($_GET["orderby"]))) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list sorting parameter.
        $order   = !empty($_GET["order"]) ? $wpdb->_real_escape(sanitize_key(wp_unslash($_GET["order"]))) : 'DESC';

        $paged = 1;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination parameter.
        if (isset($_GET['paged']) && is_scalar($_GET['paged'])) {
            $paged = max(1, absint(wp_unslash($_GET['paged']))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination parameter.
        }

        $posts_per_page = 10;

        $user_id = get_current_user_id();

        $args = [
            'post_type'      => PUBLISHPRESS_NOTIF_POST_TYPE_MESSAGE,
            'posts_per_page' => $posts_per_page,
            'order'          => $order,
            'orderby'        => $orderby,
            'paged'          => $paged,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the list must be limited to the current user's notifications, stored only in post meta.
            'meta_query'     => [
                // Filters the notifications for the current user
                [
                    'key'     => '_psppno_targetuserid',
                    'value'   => $user_id,
                    'type'    => 'numeric',
                    'compare' => '=',
                ],
            ],
        ];

        $query = new WP_Query($args);

        /* -- Pagination parameters -- */
        $totalitems = (int) $query->found_posts;
        $totalpages = max(1, (int) ceil($totalitems / $posts_per_page));

        /* -- Register the pagination -- */
        $this->set_pagination_args(
            [
                'total_items' => $totalitems,
                'total_pages' => $totalpages,
                'per_page'    => $posts_per_page,
            ]
        );

        /* -- Fetch the items -- */
        $this->items = $query->posts;
    }

    /**
     * Define the columns that are going to be used in the table
     *
     * @return array $columns, the array of columns to use with the table
     */
    public function get_columns()
    {
        return [
            'cb'           => 'cb',
            'post_title'   => __('Title', 'publishpress'),
            'post_content' => __('Message', 'publishpress'),
            'post_date'    => __('Date', 'publishpress'),
            'ID'           => __('ID', 'publishpress'),
        ];
    }

    /**
     * Decide which columns to hide
     *
     * @return array $hidden, the array of columns that will be hidden
     */
    public function get_hidden_columns()
    {
        return [
            'ID',
        ];
    }

    /**
     * Decide which columns to activate the sorting functionality on
     *
     * @return array $sortable, the array of columns that can be sorted by the user
     */
    public function get_sortable_columns()
    {
        return [
            'ID'         => ['ID', true],
            'post_title' => ['post_title', true],
            'post_date'  => ['post_date', true],
        ];
    }

    /**
     * Method to return the content of the columns
     *
     * @param WP_Post $item
     * @param string $column_name
     *
     * @return string
     */
    public function column_default($item, $column_name)
    {
        switch ($column_name) {
            case 'ID':
            case 'post_title':
            case 'post_content':
            case 'post_date':
                return $item->$column_name;
            default:
                return '';
        }
    }

    /**
     * Handles the checkbox column output.
     *
     * @param object $post The current post object.
     */
    public function column_cb($post)
    {
        ?>
        <label class="screen-reader-text"
               for="cb-select-<?php echo esc_attr($post->ID); ?>"><?php printf(
                /* translators: %s: the item title. */
                esc_html__('Select %s', 'publishpress'),
                esc_html($post->post_title)
            ); ?></label>
        <input type="checkbox" name="linkcheck[]" id="cb-select-<?php echo esc_attr($post->ID); ?>"
               value="<?php echo esc_attr($post->ID); ?>"/>
        <?php
    }


    /**
     * Message to be displayed when there are no items
     */
    public function no_items()
    {
        esc_html_e('You don\'t have any notifications', 'publishpress');
    }
}
