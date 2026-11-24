<?php
/**
 * @package     PublishPress\Notifications
 * @author      PublishPress <help@publishpress.com>
 * @copyright   Copyright (c) 2022 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       1.0.0
 */

namespace PublishPress\Notifications\Workflow\Step\Event_Content\Filter;

use PublishPress\Notifications\Workflow\Step\Event\Filter\Filter_Interface;
use PublishPress\Notifications\Workflow\Step\Event_Content\Category as Step_Category;

class Category extends Base implements Filter_Interface
{
    const META_KEY_CATEGORY = '_psppno_whencategory';

    /**
     * Function to render and returnt the HTML markup for the
     * Field in the form.
     *
     * @return string
     */
    public function render()
    {
        $this->get_service('view')->display(
            'workflow_filter_multiple_select',
            [
                'name'    => esc_attr("publishpress_notif[{$this->step_name}_filters][category]"),
                'id'      => esc_attr("publishpress_notif_{$this->step_name}_filters_category"),
                'options' => $this->get_options(),
                'labels'  => [
                    'label' => esc_html__('Categories', 'publishpress'),
                ],
            ]
        );
    }

    /**
     * Returns a list of post types in the options format
     *
     * @return array
     */
    protected function get_options()
    {
        $categories = get_categories(
            [
                'orderby'      => 'name',
                'order'        => 'ASC',
                'hide_empty'   => false,
                'hierarchical' => true,
            ]
        );

        $metadata = (array)$this->get_metadata(static::META_KEY_CATEGORY);

        $categories_by_id = [];
        foreach ($categories as $category) {
            $categories_by_id[$category->term_id] = $category;
        }

        $options = [];
        foreach ($categories as $category) {
            $options[] = [
                'value'    => esc_attr($category->slug),
                'label'    => esc_html($this->get_term_path($category, $categories_by_id)),
                'selected' => in_array($category->slug, $metadata),
            ];
        }

        usort($options, static function ($a, $b) {
            return strnatcasecmp($a['label'], $b['label']);
        });
        return $options;
    }

    /**
     * Function to save the metadata from the metabox
     *
     * @param int $id
     * @param WP_Post $post
     */
    public function save_metabox_data($id, $post)
    {
        if (!isset($_POST['publishpress_notif_metabox_events_nonce'])
            || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['publishpress_notif_metabox_events_nonce'])), 'publishpress_notif_save_metabox')) {
            return;
        }
        return $this->save_values($id, $post, wp_unslash($_POST), true);
    }

    /** Persist unslashed native workflow values independently of a browser form. */
    public function save_values($id, $post, array $data, $fromForm = false)
    {

        $filters = isset($data['publishpress_notif']["{$this->step_name}_filters"])
            && is_array($data['publishpress_notif']["{$this->step_name}_filters"])
            ? $data['publishpress_notif']["{$this->step_name}_filters"]
            : [];

        if (!isset($filters['category'])) {
            $values = [];
        } else {
            $values = array_map(
                'sanitize_key',
                (array)$filters['category']
            );
        }

        $this->update_metadata_array($id, static::META_KEY_CATEGORY, $values);

    }

    /**
     * Filters and returns the arguments for the query which locates
     * workflows that should be executed.
     *
     * @param array $query_args
     * @param array $event_args
     *
     * @return array
     */
    public function get_run_workflow_query_args($query_args, $event_args)
    {
        // If post is not set, we ignore.
        if (!isset($event_args['params']['post_id']) || !is_numeric($event_args['params']['post_id'])) {
            return parent::get_run_workflow_query_args($query_args, $event_args);
        }

        $categories   = wp_get_post_terms($event_args['params']['post_id'], 'category');
        $category_ids = [];

        if (!empty($categories)) {
            foreach ($categories as $category) {
                $category_ids[] = $category->slug;
            }
        }
        $category_ids = implode(',', $category_ids);

        $query_args['meta_query'][] = [
            'relation' => 'OR',
            // The filter is disabled
            [
                'key'     => Step_Category::META_KEY_SELECTED,
                'value'   => '0',
                'compare' => '=',
            ],
            // The filter is disabled
            [
                'key'     => Step_Category::META_KEY_SELECTED,
                'value'   => '',
                'compare' => '=',
            ],
            // The filter is disabled
            [
                'key'     => Step_Category::META_KEY_SELECTED,
                'value'   => '',
                'compare' => 'IS NULL',
            ],
            // The filter wasn't set yet
            [
                'key'     => Step_Category::META_KEY_SELECTED,
                'value'   => '',
                'compare' => 'NOT EXISTS',
            ],
            // The filter validates the value
            [
                'key'     => static::META_KEY_CATEGORY,
                'value'   => $category_ids,
                'compare' => 'IN',
            ],
        ];

        return parent::get_run_workflow_query_args($query_args, $event_args);
    }
}
