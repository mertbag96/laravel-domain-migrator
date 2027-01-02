<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Laravel;

use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Scalar;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

/**
 * Reads the directories bootstrap/app.php passes to ->withEvents(discover: [...]) and ->withCommands([...]),
 * as project-relative paths. Laravel searches each one recursively.
 */
final readonly class BootstrapDiscovery
{
    public const string FILE = 'bootstrap/app.php';

    /**
     * @return ?array{events: ?list<string>, commands: list<string>} Null when the file is missing or unparsable.
     *                                                               events is null when withEvents() keeps the default, app/Listeners.
     */
    public function read(?string $code): ?array
    {
        if ($code === null) {
            return null;
        }

        try {
            $statements = (new ParserFactory)->createForHostVersion()->parse($code) ?? [];
        } catch (Error) {
            return null;
        }

        $events = null;
        $commands = [];

        foreach ((new NodeFinder)->findInstanceOf($statements, Expr\MethodCall::class) as $call) {
            $name = $call->name instanceof Node\Identifier ? $call->name->toLowerString() : null;

            if ($name === 'withevents' && ($list = $this->argument($call, 'discover')) instanceof Expr\Array_) {
                $events = [...($events ?? []), ...$this->paths($list)];
            } elseif ($name === 'withcommands' && ($list = $this->argument($call, 'commands')) instanceof Expr\Array_) {
                $commands = [...$commands, ...$this->paths($list)];
            }
        }

        return ['events' => $events, 'commands' => $commands];
    }

    /**
     * Whether a directory is inside one of the discovered paths.
     *
     * @param  list<string>  $paths
     */
    public static function covers(array $paths, string $directory): bool
    {
        foreach ($paths as $path) {
            if ($directory === $path || str_starts_with($directory, $path.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The first argument, or the one with this name.
     */
    public function argument(Expr\MethodCall $call, string $name): ?Expr
    {
        foreach ($call->args as $index => $arg) {
            if (! $arg instanceof Arg) {
                return null;
            }

            if ($arg->name?->toString() === $name || ($arg->name === null && $index === 0)) {
                return $arg->value;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function paths(Expr\Array_ $list): array
    {
        $paths = [];

        foreach ($list->items as $item) {
            $path = $this->path($item->value);

            if ($path !== null) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /**
     * __DIR__.'/../app/Listeners', base_path('app/Listeners') or app_path('Listeners'), as app/Listeners.
     */
    private function path(Expr $expression): ?string
    {
        if ($expression instanceof Expr\BinaryOp\Concat
            && $expression->left instanceof Scalar\MagicConst\Dir
            && $expression->right instanceof Scalar\String_
            && str_starts_with($expression->right->value, '/../')) {
            return $this->normalize(substr($expression->right->value, 4));
        }

        if ($expression instanceof Expr\FuncCall && $expression->name instanceof Node\Name) {
            $function = $expression->name->toLowerString();
            $argument = $expression->args[0] ?? null;
            $value = $argument instanceof Arg && $argument->value instanceof Scalar\String_ ? $argument->value->value : null;

            if ($value !== null && $function === 'base_path') {
                return $this->normalize($value);
            }

            if ($value !== null && $function === 'app_path') {
                return $this->normalize('app/'.$value);
            }
        }

        return null;
    }

    private function normalize(string $path): string
    {
        return trim(str_replace('\\', '/', $path), '/');
    }
}
