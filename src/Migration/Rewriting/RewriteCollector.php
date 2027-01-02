<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Rewriting;

use MertBag\DomainMigrator\Migration\Scanning\PinnedNames;
use PhpParser\Comment;
use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;
use PhpParser\NodeVisitorAbstract;

/**
 * Collects what a rewrite needs from the unresolved syntax tree: the namespace, the imports, the strings
 * and the docblocks.
 *
 * @internal
 */
final class RewriteCollector extends NodeVisitorAbstract
{
    public ?Stmt\Namespace_ $namespace = null;

    /** @var array<string, string> Lower-case alias => imported class. */
    public array $imports = [];

    /** @var list<array{Name, string, bool}> Name node, imported class and whether it is part of a grouped import. */
    public array $useItems = [];

    /** @var list<Stmt\GroupUse> */
    public array $groups = [];

    public ?Stmt $lastImport = null;

    /** @var array<string, true> Lower-case short names of the classes declared in the file. */
    public array $declared = [];

    /** @var list<Scalar\String_> */
    public array $strings = [];

    /** @var array<int, Comment\Doc> Docblocks by their start offset. */
    public array $docblocks = [];

    /** How many databaseType() or broadcastAs() methods the current node is inside. */
    private int $pinned = 0;

    /** @var array<int, true> Morph map aliases, by object id. */
    private array $pinnedStrings = [];

    public function enterNode(Node $node): null
    {
        foreach ($node->getComments() as $comment) {
            if ($comment instanceof Comment\Doc) {
                $this->docblocks[$comment->getStartFilePos()] = $comment;
            }
        }

        if ($node instanceof Stmt\Namespace_) {
            $this->namespace ??= $node;
        } elseif ($node instanceof Stmt\Use_ || $node instanceof Stmt\GroupUse) {
            $this->collectImports($node);
        } elseif ($node instanceof Stmt\ClassLike && $node->name !== null) {
            $this->declared[$node->name->toLowerString()] = true;
        } elseif ($node instanceof Scalar\String_ && $this->pinned === 0 && ! isset($this->pinnedStrings[spl_object_id($node)])) {
            $this->strings[] = $node;
        }

        if (PinnedNames::isPinningMethod($node)) {
            $this->pinned++;
        }

        foreach (PinnedNames::morphMapKeys($node) as $key) {
            $this->pinnedStrings[spl_object_id($key)] = true;
        }

        return null;
    }

    public function leaveNode(Node $node): null
    {
        if (PinnedNames::isPinningMethod($node)) {
            $this->pinned--;
        }

        return null;
    }

    private function collectImports(Stmt\Use_|Stmt\GroupUse $node): void
    {
        $this->lastImport = $node;
        $grouped = $node instanceof Stmt\GroupUse;

        if ($node instanceof Stmt\GroupUse) {
            $this->groups[] = $node;
        }

        $prefix = $grouped ? $node->prefix->toString().'\\' : '';

        foreach ($node->uses as $use) {
            $type = $use->type === Stmt\Use_::TYPE_UNKNOWN ? $node->type : $use->type;

            if ($type !== Stmt\Use_::TYPE_NORMAL) {
                continue;
            }

            $class = $prefix.$use->name->toString();
            $this->imports[$use->getAlias()->toLowerString()] = $class;
            $this->useItems[] = [$use->name, $class, $grouped];
        }
    }
}
