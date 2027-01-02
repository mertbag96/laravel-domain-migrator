<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Scanning;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;

/**
 * Strings that keep the old class name on purpose, so a move neither rewrites them nor reports them as
 * references: what databaseType() and broadcastAs() return, and the aliases of a morph map, which name
 * what was already stored or broadcast.
 */
final class PinnedNames
{
    private const array METHODS = ['databasetype', 'broadcastas'];

    private const array MORPH_MAP_METHODS = ['morphmap', 'enforcemorphmap', 'requiremorphmap'];

    public static function isPinningMethod(Node $node): bool
    {
        return $node instanceof Stmt\ClassMethod && in_array($node->name->toLowerString(), self::METHODS, true);
    }

    /**
     * The alias keys of a Relation::morphMap([...]) call (or enforceMorphMap(), requireMorphMap()).
     *
     * @return list<Scalar\String_>
     */
    public static function morphMapKeys(Node $node): array
    {
        if (! $node instanceof Expr\StaticCall || ! $node->name instanceof Node\Identifier || ! in_array($node->name->toLowerString(), self::MORPH_MAP_METHODS, true)) {
            return [];
        }

        $keys = [];

        foreach ($node->getArgs() as $argument) {
            if ($argument->value instanceof Expr\Array_) {
                foreach ($argument->value->items as $item) {
                    if ($item->key instanceof Scalar\String_) {
                        $keys[] = $item->key;
                    }
                }
            }
        }

        return $keys;
    }
}
