<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Support;

use Stringable;

/**
 * Reads a value nobody vouches for (a setting, a field of a request, a column of the application's user) as a
 * text or as a number, without a warning for what is neither: an array or an object without a text is '' or 0.
 */
class Value
{
    public static function text(mixed $value): string
    {
        if (\is_string($value)) {
            return $value;
        }

        if (\is_int($value) || \is_float($value) || $value instanceof Stringable) {
            return (string) $value;
        }

        return ($value === true) ? '1' : '';
    }

    public static function int(mixed $value): int
    {
        if (\is_int($value)) {
            return $value;
        }

        if (\is_float($value) || \is_bool($value) || (\is_string($value) && \is_numeric(\trim($value)))) {
            return (int) $value;
        }

        return 0;
    }
}
