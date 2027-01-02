<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Prepare;

use MertBag\DomainMigrator\Migration\Laravel\BootstrapDiscovery;
use MertBag\DomainMigrator\Migration\Laravel\FrameworkDiscovery;
use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\NodeFinder;
use PhpParser\Parser;
use PhpParser\ParserFactory;

/**
 * Adds discovery directories to the Application::configure() chain of bootstrap/app.php, keeping its format.
 * An edit that cannot be made safely returns null and leaves the code alone.
 */
final readonly class BootstrapEditor
{
    private Parser $parser;

    public function __construct(
        private BootstrapDiscovery $discovery,
    ) {
        $this->parser = (new ParserFactory)->createForHostVersion();
    }

    /**
     * Adds a directory to ->withEvents(discover: [...]). A new list also keeps app/Listeners, because it
     * replaces the default one.
     *
     * @throws Error When the code cannot be parsed.
     */
    public function addEventPath(string $code, string $directory): ?string
    {
        $create = $this->create($code);

        if ($create === null) {
            return null;
        }

        $item = $this->item($directory);
        $default = $this->item(FrameworkDiscovery::LISTENERS);
        $events = $this->call($create, 'withEvents');

        if ($events === null) {
            return $this->insertCall($code, $create, 'withEvents(discover: [', [$default, $item], '])');
        }

        $argument = $this->discovery->argument($events, 'discover');

        if ($argument instanceof Expr\Array_) {
            // An empty list means the default, so it has to keep app/Listeners too.
            return $this->appendItem($code, $argument, $argument->items === [] ? "{$default}, {$item}" : $item);
        }

        if ($events->args === [] && $events->name instanceof Node\Identifier) {
            $open = strpos($code, '(', $events->name->getEndFilePos() + 1);

            return $open === false || $open > $events->getEndFilePos()
                ? null
                : substr($code, 0, $open + 1)."discover: [{$default}, {$item}]".substr($code, $events->getEndFilePos());
        }

        if ($argument instanceof Expr\ConstFetch && $argument->name->toLowerString() === 'true') {
            return substr($code, 0, $argument->getStartFilePos())."[{$default}, {$item}]".substr($code, $argument->getEndFilePos() + 1);
        }

        return null;
    }

    /**
     * Adds a directory to ->withCommands([...]), or adds the call. Command paths add to the default one.
     *
     * @throws Error When the code cannot be parsed.
     */
    public function addCommandPath(string $code, string $directory): ?string
    {
        $create = $this->create($code);

        if ($create === null) {
            return null;
        }

        $item = $this->item($directory);
        $commands = $this->call($create, 'withCommands');
        $argument = $commands === null ? null : $this->discovery->argument($commands, 'commands');

        return $argument instanceof Expr\Array_
            ? $this->appendItem($code, $argument, $item)
            : $this->insertCall($code, $create, 'withCommands([', [$item], '])');
    }

    public function item(string $directory): string
    {
        return "__DIR__.'/../{$directory}'";
    }

    /**
     * The ->create() call at the end of the Application::configure() chain.
     *
     * @throws Error
     */
    private function create(string $code): ?Expr\MethodCall
    {
        $statements = $this->parser->parse($code) ?? [];

        foreach ((new NodeFinder)->findInstanceOf($statements, Expr\MethodCall::class) as $call) {
            if ($this->isNamed($call, 'create') && $this->root($call) !== null) {
                return $call;
            }
        }

        return null;
    }

    private function root(Expr\MethodCall $call): ?Expr\StaticCall
    {
        $node = $call->var;

        while ($node instanceof Expr\MethodCall) {
            $node = $node->var;
        }

        return $node instanceof Expr\StaticCall && $node->name instanceof Node\Identifier && $node->name->toLowerString() === 'configure' ? $node : null;
    }

    private function call(Expr\MethodCall $create, string $name): ?Expr\MethodCall
    {
        $node = $create->var;

        while ($node instanceof Expr\MethodCall) {
            if ($this->isNamed($node, $name)) {
                return $node;
            }

            $node = $node->var;
        }

        return null;
    }

    private function isNamed(Expr\MethodCall $call, string $name): bool
    {
        return $call->name instanceof Node\Identifier && $call->name->toLowerString() === strtolower($name);
    }

    /**
     * Inserts ->{open} items {close} before ->create(), one item per line, indented like the rest of the chain.
     *
     * @param  list<string>  $items
     */
    private function insertCall(string $code, Expr\MethodCall $create, string $open, array $items, string $close): ?string
    {
        $arrow = strrpos(substr($code, 0, $create->name->getStartFilePos()), '->');

        if ($arrow === false) {
            return null;
        }

        $eol = str_contains($code, "\r\n") ? "\r\n" : "\n";
        $ownLine = $this->indentAt($code, $arrow);
        $indent = $ownLine ?? $this->chainIndent($code, $create) ?? '    ';
        $lines = array_map(fn (string $item): string => $indent.'    '.$item.',', $items);
        $call = '->'.$open.$eol.implode($eol, $lines).$eol.$indent.$close;

        return $ownLine !== null
            ? substr($code, 0, $arrow).$call.$eol.$indent.substr($code, $arrow)
            : substr($code, 0, $arrow).$eol.$indent.$call.$eol.$indent.substr($code, $arrow);
    }

    /**
     * The indentation of a call in the chain that starts its own line.
     */
    private function chainIndent(string $code, Expr\MethodCall $create): ?string
    {
        $node = $create->var;

        while ($node instanceof Expr\MethodCall) {
            $arrow = strrpos(substr($code, 0, $node->name->getStartFilePos()), '->');
            $indent = $arrow === false ? null : $this->indentAt($code, $arrow);

            if ($indent !== null) {
                return $indent;
            }

            $node = $node->var;
        }

        return null;
    }

    private function appendItem(string $code, Expr\Array_ $list, string $item): ?string
    {
        $items = $list->items;

        if ($items === []) {
            return $code[$list->getStartFilePos()] === '['
                ? substr($code, 0, $list->getStartFilePos() + 1).$item.substr($code, $list->getStartFilePos() + 1)
                : null;
        }

        $last = $items[count($items) - 1];
        $end = $last->getEndFilePos() + 1;
        $eol = str_contains($code, "\r\n") ? "\r\n" : "\n";

        if ($last->getStartLine() === $list->getStartLine()) {
            return substr($code, 0, $end).', '.$item.substr($code, $end);
        }

        $indent = $this->indentAt($code, $last->getStartFilePos()) ?? '        ';
        $after = ltrim(substr($code, $end, $list->getEndFilePos() - $end));

        if (str_starts_with($after, ',')) {
            $comma = (int) strpos($code, ',', $end);

            return substr($code, 0, $comma + 1).$eol.$indent.$item.','.substr($code, $comma + 1);
        }

        return substr($code, 0, $end).','.$eol.$indent.$item.substr($code, $end);
    }

    private function indentAt(string $code, int $position): ?string
    {
        $lineStart = strrpos(substr($code, 0, $position), "\n");
        $start = $lineStart === false ? 0 : $lineStart + 1;
        $before = substr($code, $start, $position - $start);

        return trim($before) === '' ? $before : null;
    }
}
