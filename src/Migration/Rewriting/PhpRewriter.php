<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Rewriting;

use MertBag\DomainMigrator\Data\RewrittenFile;
use MertBag\DomainMigrator\Migration\Scanning\ClassNameMatcher;
use PhpParser\Error;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;

/**
 * Rewrites one PHP file for a move: the namespace declaration, imports, fully qualified names and class
 * names in strings. Only the changed bytes are touched, so formatting and comments are kept.
 *
 * A name that used to resolve through the file's own namespace (no import) gets an import when the
 * class or the file moved away from it. A grouped import that contains a moved class is split: the
 * classes that stay keep their group, and each moved class gets an import of its own.
 *
 * Class names in comments are not rewritten.
 */
final readonly class PhpRewriter
{
    private Parser $parser;

    public function __construct()
    {
        $this->parser = (new ParserFactory)->createForHostVersion();
    }

    /**
     * @param  array<string, string>  $moves  Old class name => new class name, for every class that moves.
     * @param  array<string, true>  $known  Every class declared in the project, as keys.
     * @param  ?string  $newNamespace  The namespace the file moves to; null when the file stays where it is.
     *
     * @throws Error When the file cannot be parsed.
     */
    public function rewrite(string $code, string $file, array $moves, array $known, ?string $newNamespace = null): RewrittenFile
    {
        $statements = $this->parser->parse($code) ?? [];
        $collector = new RewriteCollector;
        (new NodeTraverser($collector))->traverse($statements);

        $namespace = $collector->namespace;
        $oldNamespace = $namespace?->name?->toString() ?? '';
        $newNamespace ??= $oldNamespace;

        $resolved = (new NodeTraverser(new NameResolver(null, ['preserveOriginalNames' => true, 'replaceNodes' => true])))->traverse($this->parser->parse($code) ?? []);
        $visitor = new RewriteVisitor($code, $moves, $known, $collector->imports, $oldNamespace, $newNamespace, $collector->declared);
        (new NodeTraverser($visitor))->traverse($resolved);

        $edits = $visitor->edits;
        $manual = $visitor->manual;

        if ($namespace?->name !== null && $newNamespace !== $oldNamespace) {
            $edits[] = [$namespace->name->getStartFilePos(), $namespace->name->getEndFilePos() + 1, $newNamespace];
        }

        foreach ($collector->useItems as [$name, $class, $grouped]) {
            if (! $grouped && isset($moves[$class])) {
                $edits[] = [$name->getStartFilePos(), $name->getEndFilePos() + 1, $moves[$class]];
            }
        }

        foreach ($collector->groups as $group) {
            $edits[] = $this->groupEdit($code, $group, $moves);
        }

        foreach ($collector->strings as $string) {
            $raw = substr($code, $string->getStartFilePos(), $string->getEndFilePos() - $string->getStartFilePos() + 1);
            $replaced = ClassNameMatcher::replace($raw, $moves);

            if ($replaced !== $raw) {
                $edits[] = [$string->getStartFilePos(), $string->getEndFilePos() + 1, $replaced];
            }
        }

        $eol = str_contains($code, "\r\n") ? "\r\n" : "\n";
        $imports = array_values(array_unique($visitor->imports));
        sort($imports);

        if ($imports !== []) {
            $edits[] = $this->importEdit($code, $collector, $imports, $eol, $file, $manual);
        }

        return new RewrittenFile($this->apply($code, array_filter($edits)), array_values(array_unique($manual)));
    }

    /**
     * Rewrites a grouped import that contains a moved class: use App\Models\{Post, User}; becomes
     * use App\Models\User; plus use App\Domain\Posts\Models\Post; on a line of its own.
     *
     * @param  array<string, string>  $moves
     * @return array{int, int, string}|null
     */
    private function groupEdit(string $code, Stmt\GroupUse $group, array $moves): ?array
    {
        $prefix = $group->prefix->toString();
        $kept = [];
        $moved = [];

        foreach ($group->uses as $use) {
            $type = $use->type === Stmt\Use_::TYPE_UNKNOWN ? $group->type : $use->type;
            $class = $prefix.'\\'.$use->name->toString();

            if ($type === Stmt\Use_::TYPE_NORMAL && isset($moves[$class])) {
                $alias = $use->getAlias()->toString() !== $this->shortName($moves[$class]) ? ' as '.$use->getAlias()->toString() : '';
                $moved[] = "use {$moves[$class]}{$alias};";

                continue;
            }

            $kept[] = [
                $group->type === Stmt\Use_::TYPE_UNKNOWN ? $this->keyword($use->type) : '',
                substr($code, $use->getStartFilePos(), $use->getEndFilePos() - $use->getStartFilePos() + 1),
            ];
        }

        if ($moved === []) {
            return null;
        }

        $start = $group->getStartFilePos();
        $end = $group->getEndFilePos() + 1;
        $original = substr($code, $start, $end - $start);
        $eol = str_contains($code, "\r\n") ? "\r\n" : "\n";
        $lineStart = strrpos(substr($code, 0, $start), "\n");
        $indent = substr($code, $lineStart === false ? 0 : $lineStart + 1, $start - ($lineStart === false ? 0 : $lineStart + 1));
        $indent = trim($indent) === '' ? $indent : '';
        $groupKeyword = $this->keyword($group->type);
        $lines = [];

        if (count($kept) === 1) {
            [$keyword, $item] = $kept[0];
            $lines[] = 'use '.($keyword === '' ? $groupKeyword : $keyword)."{$prefix}\\{$item};";
        } elseif ($kept !== []) {
            $items = array_map(fn (array $item): string => $item[0].$item[1], $kept);
            $lines[] = str_contains($original, "\n")
                ? "use {$groupKeyword}{$prefix}\\{".$eol.implode($eol, array_map(fn (string $item): string => "{$indent}    {$item},", $items)).$eol.$indent.'};'
                : "use {$groupKeyword}{$prefix}\\{".implode(', ', $items).'};';
        }

        return [$start, $end, implode($eol.$indent, [...$lines, ...$moved])];
    }

    private function keyword(int $type): string
    {
        return match ($type) {
            Stmt\Use_::TYPE_FUNCTION => 'function ',
            Stmt\Use_::TYPE_CONSTANT => 'const ',
            default => '',
        };
    }

    private function shortName(string $class): string
    {
        $position = strrpos($class, '\\');

        return $position === false ? $class : substr($class, $position + 1);
    }

    /**
     * @param  list<string>  $imports
     * @param  list<string>  $manual
     * @return array{int, int, string}|null
     */
    private function importEdit(string $code, RewriteCollector $collector, array $imports, string $eol, string $file, array &$manual): ?array
    {
        $lines = implode($eol, array_map(fn (string $class): string => "use {$class};", $imports));

        if ($collector->lastImport !== null) {
            return [$collector->lastImport->getEndFilePos() + 1, $collector->lastImport->getEndFilePos() + 1, $eol.$lines];
        }

        if ($collector->namespace !== null && $collector->namespace->getAttribute('kind') === Stmt\Namespace_::KIND_SEMICOLON) {
            $end = $collector->namespace->name !== null ? $collector->namespace->name->getEndFilePos() + 1 : null;
            $semicolon = $end === null ? false : strpos($code, ';', $end);

            if ($semicolon !== false) {
                return [$semicolon + 1, $semicolon + 1, $eol.$eol.$lines];
            }
        }

        $manual[] = sprintf('%s needs these imports: %s', $file, implode(', ', $imports));

        return null;
    }

    /**
     * @param  array<int, array{int, int, string}>  $edits  Start offset, end offset (exclusive) and replacement.
     */
    private function apply(string $code, array $edits): string
    {
        usort($edits, fn (array $a, array $b): int => [$b[0], $b[1]] <=> [$a[0], $a[1]]);

        foreach ($edits as [$start, $end, $replacement]) {
            $code = substr($code, 0, $start).$replacement.substr($code, $end);
        }

        return $code;
    }
}
