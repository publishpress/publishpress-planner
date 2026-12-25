<?php
/**
 * @package     PublishPress\Notifications
 * @author      PublishPress <help@publishpress.com>
 * @copyright   Copyright (c) 2026 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       1.0.8
 */

namespace PublishPress\Notifications\Workflow\Step\Event;

defined('ABSPATH') || exit;

class Comment_Awaiting_Moderation extends Comment_Base
{
    const META_KEY_SELECTED = '_psppno_evtcommentmoderation';

    const META_VALUE_SELECTED = 'comment_awaiting_moderation';

    const EVENT_NAME = 'comment_awaiting_moderation';

    /**
     * Register the event.
     */
    public function __construct()
    {
        $this->name = static::EVENT_NAME;
        $this->label = __('When a comment is awaiting moderation', 'publishpress');

        parent::__construct();
    }
}
