<?php

declare(strict_types=1);

namespace Burki24\OpenHomeAlarm;

/**
 * Converts and compares persisted trigger values according to a Symcon variable type.
 */
final class AlarmTriggerValue
{
    public const CONDITION_EQUALS = 'equals';
    public const CONDITION_NOT_EQUALS = 'not_equals';

    /**
     * Converts a Symcon value to the stable string representation stored in module properties.
     *
     * @param int|null $variableType Symcon variable type, or null when it is not known
     */
    public static function toStorageString(mixed $value, ?int $variableType = null): ?string
    {
        if ($variableType === 0 && (is_bool($value) || is_int($value) || is_float($value))) {
            return (bool) $value ? 'true' : 'false';
        }
        if ($variableType === 1 && (is_int($value) || is_float($value))) {
            return (string) (int) $value;
        }
        if ($variableType === 2 && (is_int($value) || is_float($value))) {
            return json_encode((float) $value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        }
        if ($variableType === 3 && is_scalar($value)) {
            return (string) $value;
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        }
        if (is_string($value)) {
            return $value;
        }

        return null;
    }

    /** Interprets a configured raw value using its Symcon variable type. */
    public static function parse(int $variableType, string $triggerValue): bool|int|float|string|null
    {
        return match ($variableType) {
            0 => match (strtolower(trim($triggerValue))) {
                'true', '1'  => true,
                'false', '0' => false,
                default      => null
            },
            1       => preg_match('/^-?\d+$/', trim($triggerValue)) === 1 ? (int) $triggerValue : null,
            2       => is_numeric(trim($triggerValue)) ? (float) $triggerValue : null,
            3       => $triggerValue,
            default => null
        };
    }

    /**
     * Returns true for a matching value, false for a mismatch, and null when the
     * value cannot be evaluated for the supplied Symcon variable type.
     */
    public static function matches(int $variableType, string $triggerValue, mixed $currentValue): ?bool
    {
        $expectedValue = self::parse($variableType, $triggerValue);
        if ($expectedValue === null || gettype($expectedValue) !== gettype($currentValue)) {
            return null;
        }

        return $currentValue === $expectedValue;
    }

    /**
     * Evaluates whether a current value represents an alarm for the configured condition.
     *
     * An unevaluable value always remains null. In particular, invalid or unreadable
     * values must not become alarms merely because the normal-value rule is inverted.
     */
    public static function isTriggered(
        int $variableType,
        string $triggerValue,
        mixed $currentValue,
        string $condition = self::CONDITION_EQUALS
    ): ?bool {
        $matches = self::matches($variableType, $triggerValue, $currentValue);
        if ($matches === null) {
            return null;
        }

        return match ($condition) {
            self::CONDITION_EQUALS     => $matches,
            self::CONDITION_NOT_EQUALS => !$matches,
            default                    => null
        };
    }
}
