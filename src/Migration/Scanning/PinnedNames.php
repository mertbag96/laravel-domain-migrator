<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Scanning;

use PhpParser\Node;
use PhpParser\Node\Stmt;

/**
 * Methods that return the name a class was stored or broadcast under. Their strings keep the old class
 * name on purpose, so a move neither rewrites them nor reports them as references.
 */
final class PinnedNames
{
    private const array METHODS = ['databasetype', 'broadcastas'];

    public static function isPinningMethod(Node $node): bool
    {
        return $node instanceof Stmt\ClassMethod && in_array($node->name->toLowerString(), self::METHODS, true);
    }
}
