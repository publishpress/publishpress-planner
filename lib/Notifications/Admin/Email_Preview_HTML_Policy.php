<?php
/**
 * HTML policy for rendered notification previews in the admin.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Admin;

defined('ABSPATH') || exit;

/**
 * Allow common email formatting while removing executable and unrelated markup.
 */
class Email_Preview_HTML_Policy
{
    /**
     * Return the tags and attributes allowed in rendered email previews.
     *
     * Inline styles are passed through WordPress KSES CSS sanitization.
     *
     * @return array
     */
    public static function allowed_html()
    {
        $textAttributes = [
            'class' => true,
            'dir' => true,
            'lang' => true,
            'style' => true,
        ];
        $cellAttributes = [
            'align' => true,
            'bgcolor' => true,
            'colspan' => true,
            'height' => true,
            'rowspan' => true,
            'valign' => true,
            'width' => true,
        ];

        return [
            'a' => [
                'href' => true,
                'title' => true,
                'target' => true,
                'rel' => true,
            ],
            'abbr' => ['title' => true],
            'b' => [],
            'blockquote' => array_merge($textAttributes, ['cite' => true]),
            'br' => [],
            'caption' => $textAttributes,
            'center' => $textAttributes,
            'cite' => [],
            'code' => [],
            'del' => array_merge($textAttributes, ['datetime' => true]),
            'div' => $textAttributes,
            'em' => [],
            'h1' => $textAttributes,
            'h2' => $textAttributes,
            'h3' => $textAttributes,
            'h4' => $textAttributes,
            'h5' => $textAttributes,
            'h6' => $textAttributes,
            'hr' => ['align' => true, 'size' => true, 'width' => true],
            'i' => [],
            'img' => [
                'alt' => true,
                'class' => true,
                'height' => true,
                'src' => true,
                'style' => true,
                'title' => true,
                'width' => true,
            ],
            'li' => $textAttributes,
            'ol' => array_merge($textAttributes, ['start' => true, 'type' => true]),
            'p' => $textAttributes,
            'pre' => $textAttributes,
            's' => [],
            'small' => [],
            'span' => $textAttributes,
            'strong' => [],
            'sub' => [],
            'sup' => [],
            'table' => array_merge(
                $textAttributes,
                [
                    'align' => true,
                    'bgcolor' => true,
                    'border' => true,
                    'cellpadding' => true,
                    'cellspacing' => true,
                    'height' => true,
                    'role' => true,
                    'width' => true,
                ]
            ),
            'tbody' => $textAttributes,
            'td' => array_merge($textAttributes, $cellAttributes),
            'tfoot' => $textAttributes,
            'th' => array_merge($textAttributes, $cellAttributes),
            'thead' => $textAttributes,
            'tr' => array_merge($textAttributes, ['align' => true, 'bgcolor' => true, 'valign' => true]),
            'u' => [],
            'ul' => $textAttributes,
        ];
    }
}
