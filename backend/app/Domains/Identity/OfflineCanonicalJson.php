<?php

namespace App\Domains\Identity;

use InvalidArgumentException;

// Closed JCS-compatible subset: ASCII object keys, UTF-8 strings, safe integers,
// booleans/null/lists. No floating point, numeric object keys or arbitrary objects.
final class OfflineCanonicalJson
{
    public static function encode(mixed $value, int $depth = 0): string
    {
        if ($depth > 12 || is_float($value) || is_object($value) || is_resource($value) || (is_int($value) && abs($value) > 9007199254740991)) {
            throw new InvalidArgumentException('Unsupported commercial canonical value.');
        }
        if (! is_array($value)) {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS);
        }
        if (array_is_list($value)) {
            return '['.implode(',', array_map(fn ($entry) => self::encode($entry, $depth + 1), $value)).']';
        }
        foreach (array_keys($value) as $key) {
            if (! is_string($key) || ! preg_match('/\A[a-zA-Z_][a-zA-Z0-9_]*\z/', $key)) {
                throw new InvalidArgumentException('Unsupported commercial canonical key.');
            }
        }
        ksort($value, SORT_STRING);
        $entries = [];
        foreach ($value as $key => $entry) {
            $entries[] = self::encode($key).':'.self::encode($entry, $depth + 1);
        }

        return '{'.implode(',', $entries).'}';
    }

    public static function decode(string $json): array
    {
        if (strlen($json) > 65536) {
            throw new InvalidArgumentException('Commercial JSON too large.');
        }
        $value = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        // Exact round trip also rejects duplicate keys, alternate encodings and
        // ambiguous empty objects. This is a restricted profile, not general JCS.
        if (! is_array($value) || ! hash_equals(self::encode($value), $json)) {
            throw new InvalidArgumentException('Commercial JSON is not canonical.');
        }

        return $value;
    }
}
