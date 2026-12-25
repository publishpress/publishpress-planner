<?php
/**
 * @package     PublishPress\Notifications
 * @author      PublishPress <help@publishpress.com>
 * @copyright   Copyright (c) 2022 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       1.0.0
 */

namespace PublishPress\Notifications\Traits;

defined('ABSPATH') || exit;

trait Metadata
{
    /**
     * Returns the metadata of the current post.
     *
     * @param string $meta_key
     * @param bool $single
     *
     * @return mixed
     */
    public function get_metadata($meta_key, $single = false)
    {
        global $post;

        $post_id = 0;

        // The edit URL identifies the workflow being edited even if another
        // admin callback has changed the global $post before this field renders.
        $requested_post_id = filter_input(INPUT_GET, 'post', FILTER_VALIDATE_INT);
        if (false !== $requested_post_id && null !== $requested_post_id) {
            $requested_post_id = absint($requested_post_id);
            if (
                $requested_post_id
                && defined('PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW')
                && PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW === get_post_type($requested_post_id)
            ) {
                $post_id = $requested_post_id;
            }
        }

        if (
            ! $post_id
            && $post instanceof \WP_Post
            && defined('PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW')
            && PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW === $post->post_type
        ) {
            $post_id = $post->ID;
        }

        if (! $post_id) {
            $current_post_id = get_the_ID();
            if (
                $current_post_id
                && defined('PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW')
                && PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW === get_post_type($current_post_id)
            ) {
                $post_id = $current_post_id;
            }
        }

        if (! $post_id) {
            return $single ? '' : [];
        }

        return get_post_meta($post_id, $meta_key, $single);
    }

    /**
     * Updates the metadata for the current post using an array as input.
     *
     * @param int $post_id
     * @param string $meta_key
     * @param array $meta_value
     * @param bool $all_if_empty
     */
    public function update_metadata_array($post_id, $meta_key, $meta_value = [])
    {
        // Cleanup the metadata
        $this->delete_metadata($meta_key, '', $post_id);

        if (!empty($meta_value)) {
            foreach ($meta_value as $value) {
                add_post_meta($post_id, $meta_key, $value);
            }
        }
    }

    /**
     * Deletes the metadata for the current post. If not single, set the value.
     *
     * @param string $meta_key
     * @param mixed $meta_value
     *
     * @return mixed
     */
    public function delete_metadata($meta_key, $meta_value = '', $id = null)
    {
        global $post;

        if (empty($id)) {
            $id = $post->ID;
        }

        return delete_post_meta($id, $meta_key, $meta_value);
    }
}
