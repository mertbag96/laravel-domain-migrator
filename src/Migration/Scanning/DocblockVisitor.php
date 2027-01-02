<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Scanning;

use MertBag\DomainMigrator\Data\ClassReference;
use MertBag\DomainMigrator\Enums\ReferenceKind;
use PhpParser\Comment;
use PhpParser\NameContext;
use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\NodeVisitorAbstract;

/**
 * Collects references to the moved classes in docblock types (see DocblockNames).
 *
 * Runs after PhpParser's NameResolver in the same traversal, so each name is resolved against the
 * imports and the namespace in effect where the docblock is written.
 *
 * @internal
 */
final class DocblockVisitor extends NodeVisitorAbstract
{
    /** @var array<string, ClassReference> */
    private array $references = [];

    /** @var array<int, true> Start offsets of the docblocks already read. */
    private array $seen = [];

    /**
     * @param  array<string, true>  $moved  The moved class names, as keys.
     */
    public function __construct(
        private readonly string $file,
        private readonly array $moved,
        private readonly NameContext $names,
    ) {}

    public function enterNode(Node $node): null
    {
        foreach ($node->getComments() as $comment) {
            if (! $comment instanceof Comment\Doc || isset($this->seen[$comment->getStartFilePos()])) {
                continue;
            }

            $this->seen[$comment->getStartFilePos()] = true;
            $text = $comment->getText();

            foreach (DocblockNames::in($text) as [$offset, $name]) {
                $class = str_starts_with($name, '\\')
                    ? substr($name, 1)
                    : $this->names->getResolvedClassName(new Name($name))->toString();

                if (isset($this->moved[$class])) {
                    $line = $comment->getStartLine() + substr_count($text, "\n", 0, $offset);
                    $this->references["{$class}:{$line}"] ??= new ClassReference($class, $this->file, $line, ReferenceKind::Docblock);
                }
            }
        }

        return null;
    }

    /**
     * @return list<ClassReference>
     */
    public function references(): array
    {
        return array_values($this->references);
    }
}
