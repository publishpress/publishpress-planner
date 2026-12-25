<?php
/**
 * Comparison helpers for advanced workflow conditions.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Workflow;

defined('ABSPATH') || exit;

class Advanced_Condition_Comparator
{
    /**
     * Return operators grouped for the workflow editor.
     *
     * @return array<string, array<string, string>>
     */
    public static function get_operator_groups()
    {
        return [
            __('General', 'publishpress') => [
                'equals' => __('Equals', 'publishpress'),
                'not_equals' => __('Does not equal', 'publishpress'),
                'is_empty' => __('Is empty', 'publishpress'),
                'is_not_empty' => __('Is not empty', 'publishpress'),
            ],
            __('Text', 'publishpress') => [
                'contains' => __('Contains', 'publishpress'),
                'not_contains' => __('Does not contain', 'publishpress'),
                'starts_with' => __('Starts with', 'publishpress'),
                'ends_with' => __('Ends with', 'publishpress'),
                'matches_regex' => __('Matches regular expression', 'publishpress'),
            ],
            __('Number', 'publishpress') => [
                'greater_than' => __('Is greater than', 'publishpress'),
                'greater_or_equal' => __(
                    'Is greater than or equal to',
                    'publishpress'
                ),
                'less_than' => __('Is less than', 'publishpress'),
                'less_or_equal' => __(
                    'Is less than or equal to',
                    'publishpress'
                ),
            ],
            __('Date and time', 'publishpress') => [
                'date_before' => __('Is before', 'publishpress'),
                'date_after' => __('Is after', 'publishpress'),
            ],
        ];
    }

    /**
     * Return the flat operator map.
     *
     * @return array<string, string>
     */
    public static function get_operators()
    {
        $operators = [];

        foreach (static::get_operator_groups() as $groupOperators) {
            $operators = array_merge($operators, $groupOperators);
        }

        return $operators;
    }

    /**
     * Sanitize an operator.
     *
     * @param mixed $operator Potential operator.
     *
     * @return string
     */
    public static function sanitize_operator($operator)
    {
        $operator = is_scalar($operator)
            ? sanitize_key((string) $operator)
            : 'equals';
        $operators = static::get_operators();

        return isset($operators[$operator])
            ? $operator
            : 'equals';
    }

    /**
     * Whether an operator needs a right-hand comparison value.
     *
     * @param string $operator Operator.
     *
     * @return bool
     */
    public static function requires_expected_value($operator)
    {
        return ! in_array(
            static::sanitize_operator($operator),
            ['is_empty', 'is_not_empty'],
            true
        );
    }

    /**
     * Whether case sensitivity can affect an operator.
     *
     * @param string $operator Operator.
     *
     * @return bool
     */
    public static function supports_case_sensitivity($operator)
    {
        return in_array(
            static::sanitize_operator($operator),
            [
                'equals',
                'not_equals',
                'contains',
                'not_contains',
                'starts_with',
                'ends_with',
                'matches_regex',
            ],
            true
        );
    }

    /**
     * Compare two resolved condition values.
     *
     * @param mixed  $actual Actual value.
     * @param string $operator Operator.
     * @param mixed  $expected Expected value.
     * @param bool   $caseSensitive Whether text comparisons are case-sensitive.
     *
     * @return bool
     */
    public static function matches(
        $actual,
        $operator,
        $expected = '',
        $caseSensitive = false
    ) {
        $operator = static::sanitize_operator($operator);
        $actual = static::normalize_value($actual);
        $expected = static::normalize_value($expected);

        if (
            static::requires_expected_value($operator)
            && '' === $expected
        ) {
            return false;
        }

        switch ($operator) {
            case 'is_empty':
                return '' === $actual;

            case 'is_not_empty':
                return '' !== $actual;

            case 'greater_than':
                return static::compare_numbers($actual, $expected, '>');

            case 'greater_or_equal':
                return static::compare_numbers($actual, $expected, '>=');

            case 'less_than':
                return static::compare_numbers($actual, $expected, '<');

            case 'less_or_equal':
                return static::compare_numbers($actual, $expected, '<=');

            case 'date_before':
                return static::compare_dates($actual, $expected, '<');

            case 'date_after':
                return static::compare_dates($actual, $expected, '>');

            case 'matches_regex':
                return static::matches_regular_expression(
                    $actual,
                    $expected,
                    (bool) $caseSensitive
                );
        }

        $left = (bool) $caseSensitive
            ? $actual
            : static::lowercase($actual);
        $right = (bool) $caseSensitive
            ? $expected
            : static::lowercase($expected);

        switch ($operator) {
            case 'equals':
                return $left === $right;

            case 'not_equals':
                return $left !== $right;

            case 'contains':
                return false !== strpos($left, $right);

            case 'not_contains':
                return false === strpos($left, $right);

            case 'starts_with':
                return 0 === strpos($left, $right);

            case 'ends_with':
                return '' === $right
                    || substr($left, -strlen($right)) === $right;
        }

        return false;
    }

    /**
     * Normalize values before comparison.
     *
     * @param mixed $value Value.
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
            return trim((string) $value);
        }

        if (is_array($value) || is_object($value)) {
            $encoded = wp_json_encode($value);

            return false !== $encoded ? trim($encoded) : '';
        }

        return '';
    }

    /**
     * Compare numeric values.
     *
     * @param string $actual Actual value.
     * @param string $expected Expected value.
     * @param string $operator Operator.
     *
     * @return bool
     */
    private static function compare_numbers($actual, $expected, $operator)
    {
        if (! is_numeric($actual) || ! is_numeric($expected)) {
            return false;
        }

        $actual = (float) $actual;
        $expected = (float) $expected;

        switch ($operator) {
            case '>':
                return $actual > $expected;

            case '>=':
                return $actual >= $expected;

            case '<':
                return $actual < $expected;

            case '<=':
                return $actual <= $expected;
        }

        return false;
    }

    /**
     * Compare parseable date or date-time values.
     *
     * @param string $actual Actual value.
     * @param string $expected Expected value.
     * @param string $operator Operator.
     *
     * @return bool
     */
    private static function compare_dates($actual, $expected, $operator)
    {
        $actualTime = strtotime($actual);
        $expectedTime = strtotime($expected);

        if (false === $actualTime || false === $expectedTime) {
            return false;
        }

        return '<' === $operator
            ? $actualTime < $expectedTime
            : $actualTime > $expectedTime;
    }

    /**
     * Match a user-entered regular-expression body.
     *
     * The delimiter is supplied internally, so users can enter expressions
     * such as ^editor- or \.(jpg|png)$ without wrapping delimiters.
     *
     * @param string $actual Actual value.
     * @param string $expression Regular-expression body.
     * @param bool   $caseSensitive Whether matching is case-sensitive.
     *
     * @return bool
     */
    private static function matches_regular_expression(
        $actual,
        $expression,
        $caseSensitive
    ) {
        $expression = str_replace('~', '\\~', $expression);
        $modifiers = $caseSensitive ? 'u' : 'iu';
        $result = @preg_match('~' . $expression . '~' . $modifiers, $actual);

        return 1 === $result;
    }

    /**
     * Lowercase Unicode text where possible.
     *
     * @param string $value Value.
     *
     * @return string
     */
    private static function lowercase($value)
    {
        return function_exists('mb_strtolower')
            ? mb_strtolower($value, 'UTF-8')
            : strtolower($value);
    }
}
