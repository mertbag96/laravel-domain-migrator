<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Prepare;

use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;

/**
 * Small, format-preserving edits to a PHP class: an import, an attribute above the class, or a member at
 * the top of its body. Every edit parses the code again, so edits can follow each other. An edit that cannot
 * be made safely returns null and leaves the code alone.
 */
final readonly class PhpClassEditor
{
    private Parser $parser;

    public function __construct()
    {
        $this->parser = (new ParserFactory)->createForHostVersion();
    }

    /**
     * Makes a class usable by a short name: reuses an existing import, adds one in sorted order, or falls
     * back to the fully qualified name when the short name is taken.
     *
     * @return array{string, string} The new code and the name to write.
     *
     * @throws Error When the code cannot be parsed.
     */
    public function import(string $code, string $class): array
    {
        $class = ltrim($class, '\\');
        $statements = $this->parse($code);
        $namespace = $this->namespace($statements);
        $current = $namespace?->name?->toString() ?? '';
        $short = $this->shortName($class);
        $qualified = '\\'.$class;
        $taken = false;

        foreach ($this->imports($namespace === null ? $statements : $namespace->stmts) as $alias => $imported) {
            if (strcasecmp($imported, $class) === 0) {
                return [$code, $alias];
            }

            $taken = $taken || strcasecmp($alias, $short) === 0;
        }

        if ($taken || $this->declaresOrUses($statements, $short, $class)) {
            return [$code, $qualified];
        }

        if ($current !== '' && strcasecmp($this->namespaceOf($class), $current) === 0) {
            return [$code, $short];
        }

        if ($current === '' && $this->namespaceOf($class) === '') {
            return [$code, $short];
        }

        $inserted = $this->insertImport($code, $namespace, $class);

        return $inserted === null ? [$code, $qualified] : [$inserted, $short];
    }

    /**
     * Adds an attribute on its own line above the class, after its docblock.
     *
     * @param  string  $attribute  The attribute without #[ ], such as UseFactory(PostFactory::class).
     *
     * @throws Error When the code cannot be parsed.
     */
    public function addAttribute(string $code, string $class, string $attribute): ?string
    {
        $node = $this->class($this->parse($code), $class);

        if ($node === null) {
            return null;
        }

        $start = $node->attrGroups === [] ? $node->getStartFilePos() : min($node->getStartFilePos(), $node->attrGroups[0]->getStartFilePos());
        $indent = $this->indentAt($code, $start);

        if ($indent === null) {
            return null;
        }

        return substr($code, 0, $start)."#[{$attribute}]".$this->eol($code).$indent.substr($code, $start);
    }

    /**
     * Adds a member, such as a property, as the first line of the class body.
     *
     * @throws Error When the code cannot be parsed.
     */
    public function addMember(string $code, string $class, string $member): ?string
    {
        $node = $this->class($this->parse($code), $class);

        if ($node === null || $node->name === null) {
            return null;
        }

        $brace = strpos($code, '{', $node->name->getEndFilePos() + 1);

        if ($brace === false || $brace > $node->getEndFilePos()) {
            return null;
        }

        $eol = $this->eol($code);
        $first = $node->stmts[0] ?? null;

        if ($first === null) {
            $indent = ($this->indentAt($code, $node->getStartFilePos()) ?? '').'    ';

            return substr($code, 0, $brace + 1).$eol.$indent.$member.substr($code, $brace + 1);
        }

        $comments = $first->getComments();
        $indent = $this->indentAt($code, $comments === [] ? $first->getStartFilePos() : $comments[0]->getStartFilePos()) ?? '    ';

        return substr($code, 0, $brace + 1).$eol.$indent.$member.$eol.substr($code, $brace + 1);
    }

    /**
     * Adds a member, such as a method, as the last one of the class body, after a blank line.
     * Each line of the member is indented like the other members.
     *
     * @throws Error When the code cannot be parsed.
     */
    public function appendMember(string $code, string $class, string $member): ?string
    {
        $node = $this->class($this->parse($code), $class);

        if ($node === null) {
            return null;
        }

        $last = $node->stmts === [] ? null : $node->stmts[count($node->stmts) - 1];

        if ($last === null) {
            return $this->addMember($code, $class, $member);
        }

        $first = $node->stmts[0];
        $comments = $first->getComments();
        $indent = $this->indentAt($code, $comments === [] ? $first->getStartFilePos() : $comments[0]->getStartFilePos()) ?? '    ';
        $eol = $this->eol($code);
        $lines = array_map(
            fn (string $line): string => $line === '' ? '' : $indent.$line,
            explode("\n", str_replace("\r\n", "\n", $member)),
        );
        $end = $last->getEndFilePos() + 1;

        return substr($code, 0, $end).$eol.$eol.implode($eol, $lines).substr($code, $end);
    }

    /**
     * Adds a statement as the last one of a method body. A body that holds only a `//` placeholder loses it.
     * Returns null when the class or the method is not in the code.
     *
     * @throws Error When the code cannot be parsed.
     */
    public function addStatement(string $code, string $class, string $method, string $statement): ?string
    {
        $node = $this->class($this->parse($code), $class);
        $function = $node?->getMethod($method);

        if ($function === null || $function->stmts === null) {
            return null;
        }

        $eol = $this->eol($code);
        $stmts = $function->stmts;
        $only = count($stmts) === 1 ? $stmts[0] : null;

        if ($only instanceof Stmt\Nop && count($only->getComments()) === 1 && trim($only->getComments()[0]->getText()) === '//') {
            $comment = $only->getComments()[0];
            $start = $comment->getStartFilePos();
            $text = $this->indentLines($statement, $this->indentAt($code, $start) ?? '        ', $eol);

            return substr($code, 0, $start).$text.substr($code, $comment->getEndFilePos() + 1);
        }

        if ($stmts === []) {
            $brace = strpos($code, '{', ($function->returnType ?? $function->name)->getEndFilePos() + 1);

            if ($brace === false) {
                return null;
            }

            $indent = ($this->indentAt($code, $function->getStartFilePos()) ?? '    ').'    ';

            return substr($code, 0, $brace + 1).$eol.$indent.$this->indentLines($statement, $indent, $eol).substr($code, $brace + 1);
        }

        $first = $stmts[0];
        $comments = $first->getComments();
        $indent = $this->indentAt($code, $comments === [] ? $first->getStartFilePos() : $comments[0]->getStartFilePos()) ?? '        ';
        $last = $stmts[count($stmts) - 1];
        $lastComments = $last->getComments();
        $end = ($last instanceof Stmt\Nop && $lastComments !== [] ? $lastComments[count($lastComments) - 1]->getEndFilePos() : $last->getEndFilePos()) + 1;

        return substr($code, 0, $end).$eol.$indent.$this->indentLines($statement, $indent, $eol).substr($code, $end);
    }

    /**
     * Joins the lines of a multi-line statement, indenting every line after the first.
     */
    private function indentLines(string $statement, string $indent, string $eol): string
    {
        return implode($eol.$indent, explode("\n", str_replace("\r\n", "\n", $statement)));
    }

    /**
     * @return array<Node>
     *
     * @throws Error
     */
    private function parse(string $code): array
    {
        $statements = $this->parser->parse($code) ?? [];

        return (new NodeTraverser(new NameResolver(null, ['preserveOriginalNames' => true])))->traverse($statements);
    }

    /**
     * The only namespace of the file, or null when it has none or more than one.
     *
     * @param  array<Node>  $statements
     */
    private function namespace(array $statements): ?Stmt\Namespace_
    {
        $namespaces = array_values(array_filter($statements, fn (Node $node): bool => $node instanceof Stmt\Namespace_));

        return count($namespaces) === 1 ? $namespaces[0] : null;
    }

    /**
     * @param  array<Node>  $statements
     */
    private function class(array $statements, string $class): ?Stmt\Class_
    {
        $found = (new NodeFinder)->findFirst(
            $statements,
            fn (Node $node): bool => $node instanceof Stmt\Class_ && $node->namespacedName !== null && strcasecmp($node->namespacedName->toString(), $class) === 0,
        );

        return $found instanceof Stmt\Class_ ? $found : null;
    }

    /**
     * Class imports of the file, alias => imported class.
     *
     * @param  array<Node>  $statements
     * @return array<string, string>
     */
    private function imports(array $statements): array
    {
        $imports = [];

        foreach ($statements as $statement) {
            if ($statement instanceof Stmt\Use_ && $statement->type === Stmt\Use_::TYPE_NORMAL) {
                foreach ($statement->uses as $use) {
                    $imports[$use->getAlias()->toString()] = $use->name->toString();
                }
            }

            if ($statement instanceof Stmt\GroupUse) {
                foreach ($statement->uses as $use) {
                    if (($use->type === Stmt\Use_::TYPE_UNKNOWN ? $statement->type : $use->type) === Stmt\Use_::TYPE_NORMAL) {
                        $imports[$use->getAlias()->toString()] = $statement->prefix->toString().'\\'.$use->name->toString();
                    }
                }
            }
        }

        return $imports;
    }

    /**
     * Whether the file declares a class with this short name, or uses the short name for another class.
     *
     * @param  array<Node>  $statements
     */
    private function declaresOrUses(array $statements, string $short, string $class): bool
    {
        $finder = new NodeFinder;

        $declared = $finder->findFirst($statements, fn (Node $node): bool => $node instanceof Stmt\ClassLike
            && $node->name !== null
            && strcasecmp($node->name->toString(), $short) === 0
            && ($node->namespacedName === null || strcasecmp($node->namespacedName->toString(), $class) !== 0));

        if ($declared !== null) {
            return true;
        }

        return $finder->findFirst($statements, function (Node $node) use ($short, $class): bool {
            if (! $node instanceof Name) {
                return false;
            }

            $original = $node->getAttribute('originalName');

            return $original instanceof Name
                && $original->isUnqualified()
                && strcasecmp($original->toString(), $short) === 0
                && strcasecmp($node->toString(), $class) !== 0
                && ! in_array(strtolower($short), ['self', 'static', 'parent'], true);
        }) !== null;
    }

    private function insertImport(string $code, ?Stmt\Namespace_ $namespace, string $class): ?string
    {
        if ($namespace === null || $namespace->getAttribute('kind') !== Stmt\Namespace_::KIND_SEMICOLON || $namespace->name === null) {
            return null;
        }

        $eol = $this->eol($code);
        $line = "use {$class};";
        $uses = array_values(array_filter($namespace->stmts, fn (Node $node): bool => $node instanceof Stmt\Use_ || $node instanceof Stmt\GroupUse));
        $classUses = array_values(array_filter($uses, fn (Node $node): bool => $node instanceof Stmt\GroupUse || $node->type === Stmt\Use_::TYPE_NORMAL));

        foreach ($classUses as $use) {
            $name = $use instanceof Stmt\GroupUse ? $use->prefix->toString() : $use->uses[0]->name->toString();

            if ($this->sortsAfter($name, $class)) {
                return substr($code, 0, $use->getStartFilePos()).$line.$eol.substr($code, $use->getStartFilePos());
            }
        }

        $last = $classUses === [] ? null : $classUses[count($classUses) - 1];

        if ($last !== null) {
            return substr($code, 0, $last->getEndFilePos() + 1).$eol.$line.substr($code, $last->getEndFilePos() + 1);
        }

        if ($uses !== []) {
            return substr($code, 0, $uses[0]->getStartFilePos()).$line.$eol.substr($code, $uses[0]->getStartFilePos());
        }

        $semicolon = strpos($code, ';', $namespace->name->getEndFilePos() + 1);

        return $semicolon === false ? null : substr($code, 0, $semicolon + 1).$eol.$eol.$line.substr($code, $semicolon + 1);
    }

    /**
     * Pint's (PHP-CS-Fixer's) alphabetical import order: case-insensitive, with namespace separators read as spaces.
     */
    private function sortsAfter(string $import, string $class): bool
    {
        return strcasecmp(str_replace('\\', ' ', $import), str_replace('\\', ' ', $class)) > 0;
    }

    /**
     * The whitespace before a position on its line, or null when other code comes before it.
     */
    private function indentAt(string $code, int $position): ?string
    {
        $lineStart = strrpos(substr($code, 0, $position), "\n");
        $before = substr($code, $lineStart === false ? 0 : $lineStart + 1, $position - ($lineStart === false ? 0 : $lineStart + 1));

        return trim($before) === '' ? $before : null;
    }

    private function eol(string $code): string
    {
        return str_contains($code, "\r\n") ? "\r\n" : "\n";
    }

    private function shortName(string $class): string
    {
        $position = strrpos($class, '\\');

        return $position === false ? $class : substr($class, $position + 1);
    }

    private function namespaceOf(string $class): string
    {
        $position = strrpos($class, '\\');

        return $position === false ? '' : substr($class, 0, $position);
    }
}
