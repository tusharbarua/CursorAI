<?php

namespace App\Support;

/**
 * Safe boolean normalization for JSON and multipart form payloads.
 *
 * Accepts only explicit representations. Never uses loose PHP truthiness
 * (e.g. the string "false" must not become true).
 */
class BooleanInput
{
    /**
     * Normalize a single boolean-like value.
     *
     * @return bool|mixed Returns bool when recognized; otherwise the original value
     *                    so Laravel's `boolean` rule can reject it.
     */
    public static function normalize(mixed $value): mixed
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            if ((int) $value === 1 && (float) $value == 1.0) {
                return true;
            }
            if ((int) $value === 0 && (float) $value == 0.0) {
                return false;
            }

            return $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            return match (strtolower($trimmed)) {
                '1', 'true' => true,
                '0', 'false' => false,
                default => $value,
            };
        }

        return $value;
    }

    /**
     * Merge normalized boolean fields onto a request input bag.
     *
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    public static function normalizeFields(array $input, array $fields): array
    {
        $normalized = [];

        foreach ($fields as $field) {
            if (! array_key_exists($field, $input)) {
                continue;
            }

            $normalized[$field] = self::normalize($input[$field]);
        }

        return $normalized;
    }
}
