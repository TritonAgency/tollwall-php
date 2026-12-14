<?php

declare(strict_types=1);

namespace Tollwall;

/** @internal Small typed readers for decoded JSON. */
final class Json
{
    /** @param array<mixed> $a */
    public static function str(array $a, string $key): ?string
    {
        $v = $a[$key] ?? null;
        return is_string($v) ? $v : null;
    }

    /** @param array<mixed> $a */
    public static function bool(array $a, string $key): bool
    {
        return ($a[$key] ?? false) === true;
    }

    /** @param array<mixed> $a */
    public static function int(array $a, string $key): ?int
    {
        $v = $a[$key] ?? null;
        return is_int($v) ? $v : null;
    }

    /**
     * @param array<mixed> $a
     * @return array<mixed>
     */
    public static function arr(array $a, string $key): array
    {
        $v = $a[$key] ?? null;
        return is_array($v) ? $v : [];
    }

    /**
     * @param array<mixed> $a
     * @return list<string>
     */
    public static function strings(array $a, string $key): array
    {
        return array_values(array_filter(self::arr($a, $key), 'is_string'));
    }
}
