<?php
/**
 * Content scope for events not attached to a WordPress post.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Workflow\Step\Event_Content;

defined('ABSPATH') || exit;

class System extends Base
{
    const META_KEY_SELECTED = '_psppno_evtcontsystem';

    const META_VALUE_SELECTED = 'system';

    public function __construct()
    {
        $this->name = 'system';
        $this->label = __(
            'No content — site, network, or WooCommerce event',
            'publishpress'
        );

        parent::__construct();
    }
}
