<?php
/**
 * User custom-field-change event controls.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Workflow\Step\Event\Filter;

defined('ABSPATH') || exit;

class User_Custom_Field_Change extends Custom_Field_Change
{
    const META_KEY_FIELD = '_psppno_user_custom_field_key';

    const META_KEY_CHANGE_TYPE = '_psppno_user_custom_field_change_type';

    const META_KEY_OPERATOR = '_psppno_user_custom_field_operator';

    const META_KEY_VALUE = '_psppno_user_custom_field_value';
}
