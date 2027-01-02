<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Scanning;

/**
 * Finds the class names in the types of a docblock's @var, @param, @return and @see tags, including
 * their @phpstan- and @psalm- forms. Descriptions, variable names and other tags are left alone.
 *
 * The names are returned as written (Post, Models\Post, \App\Models\Post); resolving them against the
 * file's imports and namespace is up to the caller.
 *
 * @internal
 */
final class DocblockNames
{
    private const string TAG = '/@(?:phpstan-|psalm-)?(?:var|param|return|see)[ \t]+/';

    private const string NAME = '/(?<![\w\\\\$:-])\\\\?[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*(?:\\\\[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)*(?!-|[\w\\\\]|:(?!:))/';

    /**
     * @return list<array{int, string}> Byte offset in the docblock and the name as written.
     */
    public static function in(string $docblock): array
    {
        if (preg_match_all(self::TAG, $docblock, $tags, PREG_OFFSET_CAPTURE) === false) {
            return [];
        }

        $names = [];

        foreach ($tags[0] as [$tag, $offset]) {
            $start = $offset + strlen($tag);
            $type = self::type($docblock, $start);

            if ($type === '' || str_contains($type, '://')) {
                continue;
            }

            preg_match_all(self::NAME, $type, $matches, PREG_OFFSET_CAPTURE);

            foreach ($matches[0] as [$name, $position]) {
                $names[] = [$start + $position, $name];
            }
        }

        return $names;
    }

    /**
     * The type that starts at the offset: up to the first space outside brackets, or the end of the line.
     */
    private static function type(string $docblock, int $start): string
    {
        $depth = 0;
        $length = strlen($docblock);

        for ($end = $start; $end < $length; $end++) {
            $character = $docblock[$end];

            if ($character === "\n" || $character === "\r" || ($depth === 0 && ($character === ' ' || $character === "\t" || substr($docblock, $end, 2) === '*/'))) {
                break;
            }

            if (str_contains('<({[', $character)) {
                $depth++;
            } elseif (str_contains('>)}]', $character)) {
                $depth = max(0, $depth - 1);
            }
        }

        return substr($docblock, $start, $end - $start);
    }
}
