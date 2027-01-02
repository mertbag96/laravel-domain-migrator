<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Support;

final class ProjectRelativePath
{
    /**
     * Paths are compared both as given and in their real form, because the two sides often come
     * from different places: a base path through a link (/var on macOS) or in a Windows short
     * name (RUNNER~1), and file paths found under either form.
     */
    public static function toRelative(string $absolutePath, string $basePath): string
    {
        $normalized = self::normalize($absolutePath);

        foreach (self::forms($absolutePath) as $path) {
            foreach (self::forms($basePath) as $base) {
                $prefix = rtrim($base, '/').'/';

                if (self::startsWith($path, $prefix)) {
                    return substr($path, strlen($prefix));
                }
            }
        }

        return $normalized;
    }

    public static function toAbsolute(string $path, string $basePath): string
    {
        $path = str_replace('\\', '/', $path);

        return preg_match('#^(/|[A-Za-z]:/)#', $path) === 1 ? $path : $basePath.'/'.$path;
    }

    /**
     * @return list<string>
     */
    private static function forms(string $path): array
    {
        $real = realpath($path);

        return array_values(array_unique([
            self::normalize($path),
            ...($real === false ? [] : [self::normalize($real)]),
        ]));
    }

    private static function normalize(string $path): string
    {
        return str_replace('\\', '/', $path);
    }

    private static function startsWith(string $path, string $prefix): bool
    {
        return PHP_OS_FAMILY === 'Windows'
            ? strncasecmp($path, $prefix, strlen($prefix)) === 0
            : str_starts_with($path, $prefix);
    }
}
