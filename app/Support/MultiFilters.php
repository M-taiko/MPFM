<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class MultiFilters
{
    public static function values(mixed $value, string $key = 'filter'): array
    {
        if ($value === null || $value === '') {
            return [];
        }$items = is_array($value) ? array_values($value) : [$value];
        if (count($items) > 30) {
            throw ValidationException::withMessages([$key => 'Choose at most 30 filter values.']);
        }
        foreach ($items as $item) {
            if ($item !== null && $item !== '' && (! is_string($item) && ! is_int($item) || strlen((string) $item) > 100)) {
                throw ValidationException::withMessages([$key => 'Invalid filter selection.']);
            }
        }

        return array_values(array_unique(array_map('strval', array_filter($items, fn ($v) => $v !== '' && $v !== null))));
    }

    public static function selected(mixed $value, mixed $choice): bool
    {
        return in_array((string) $choice, self::values($value), true);
    }

    public static function rule(?array $allowed = null, int $max = 100): \Closure
    {
        return function ($attribute, $value, $fail) use ($allowed, $max) {
            foreach (self::values($value, $attribute) as $item) {
                if (strlen($item) > $max || ($allowed && ! in_array($item, $allowed, true))) {
                    $fail('Choose valid '.$attribute.' values.');

                    return;
                }
            }
        };
    }

    public static function apply($query, string $column, mixed $value)
    {
        $values = self::values($value);

        return $values ? $query->whereIn($column, $values) : $query;
    }

    public static function nullable($query, string $column, mixed $value, string $nullValue)
    {
        $values = self::values($value);

        return $query->where(function ($q) use ($values, $column, $nullValue) {
            $nonNull = array_values(array_diff($values, [$nullValue]));
            if ($nonNull) {
                $q->whereIn($column, $nonNull);
            }if (in_array($nullValue,$values,true)) {
                $q->orWhereNull($column);
            }
        });
    }
}
