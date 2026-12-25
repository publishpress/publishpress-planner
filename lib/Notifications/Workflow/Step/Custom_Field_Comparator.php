<?php
/**
 * Shared custom-field comparison helpers.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Workflow\Step;

defined('ABSPATH') || exit;

class Custom_Field_Comparator
{
    /**
     * Return supported comparison operators.
     *
     * @return array<string, string>
     */
    public static function get_operators()
    {
        return [
            'any' => __('Any value', 'publishpress'),
            'equals' => __('Equals', 'publishpress'),
            'not_equals' => __('Does not equal', 'publishpress'),
            'contains' => __('Contains', 'publishpress'),
            'not_contains' => __('Does not contain', 'publishpress'),
            'greater_than' => __('Is greater than', 'publishpress'),
            'greater_or_equal' => __('Is greater than or equal to', 'publishpress'),
            'less_than' => __('Is less than', 'publishpress'),
            'less_or_equal' => __('Is less than or equal to', 'publishpress'),
            'is_empty' => __('Is empty', 'publishpress'),
            'is_not_empty' => __('Is not empty', 'publishpress'),
        ];
    }

    /**
     * Sanitize an operator against the supported list.
     *
     * @param mixed $operator Potential operator.
     *
     * @return string
     */
    public static function sanitize_operator($operator)
    {
        $operator = is_scalar($operator)
            ? sanitize_key((string) $operator)
            : 'any';

        return array_key_exists($operator, self::get_operators())
            ? $operator
            : 'any';
    }

    /**
     * Check whether an operator requires a comparison value.
     *
     * @param string $operator Comparison operator.
     *
     * @return bool
     */
    public static function requires_value($operator)
    {
        return ! in_array(
            self::sanitize_operator($operator),
            ['any', 'is_empty', 'is_not_empty'],
            true
        );
    }

    /**
     * Compare a custom-field value with the configured condition.
     *
     * @param mixed  $actual Actual custom-field value.
     * @param string $operator Comparison operator.
     * @param mixed  $expected Expected value.
     *
     * @return bool
     */
    public static function matches($actual, $operator, $expected = '')
    {
        $operator = self::sanitize_operator($operator);
        $actual = self::normalize_value($actual);
        $expected = self::normalize_value($expected);

        if (self::requires_value($operator) && '' === $expected) {
            return false;
        }

        switch ($operator) {
            case 'any':
                return true;

            case 'equals':
                return $actual === $expected;

            case 'not_equals':
                return $actual !== $expected;

            case 'contains':
                return false !== strpos($actual, $expected);

            case 'not_contains':
                return false === strpos($actual, $expected);

            case 'greater_than':
                return is_numeric($actual)
                    && is_numeric($expected)
                    && (float) $actual > (float) $expected;

            case 'greater_or_equal':
                return is_numeric($actual)
                    && is_numeric($expected)
                    && (float) $actual >= (float) $expected;

            case 'less_than':
                return is_numeric($actual)
                    && is_numeric($expected)
                    && (float) $actual < (float) $expected;

            case 'less_or_equal':
                return is_numeric($actual)
                    && is_numeric($expected)
                    && (float) $actual <= (float) $expected;

            case 'is_empty':
                return '' === $actual;

            case 'is_not_empty':
                return '' !== $actual;
        }

        return false;
    }

    /**
     * Normalize scalar and structured metadata for comparisons and messages.
     *
     * @param mixed $value Custom-field value.
     *
     * @return string
     */
    public static function normalize_value($value)
    {
        if (null === $value || false === $value) {
            return '';
        }

        if (true === $value) {
            return '1';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        if (is_array($value) || is_object($value)) {
            $encoded = wp_json_encode($value);

            return false !== $encoded ? $encoded : '';
        }

        return '';
    }
}
