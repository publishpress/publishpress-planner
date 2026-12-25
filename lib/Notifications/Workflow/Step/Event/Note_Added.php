<?php
/**
 * @package     PublishPress\Notifications
 * @author      PublishPress <help@publishpress.com>
 * @copyright   Copyright (c) 2026 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       1.0.28
 */

namespace PublishPress\Notifications\Workflow\Step\Event;

defined('ABSPATH') || exit;

class Note_Added extends Comment_Base
{
    const META_KEY_SELECTED = '_psppno_evtnoteadded';

    const META_VALUE_SELECTED = 'note_added';

    const EVENT_NAME = 'note_added';

    /**
     * Register the event.
     */
    public function __construct()
    {
        $this->name = static::EVENT_NAME;
        $this->label = __('When a note is added', 'publishpress');

        parent::__construct();
    }
}
