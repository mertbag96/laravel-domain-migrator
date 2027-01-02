<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Laravel;

use MertBag\DomainMigrator\Data\ClassMove;
use MertBag\DomainMigrator\Data\PlanContext;
use MertBag\DomainMigrator\Enums\ClassKind;

/**
 * Finds the moving listeners and commands that Laravel finds by directory (app/Listeners,
 * app/Console/Commands) and would no longer find after the move. The discovery risk and the
 * discovery fixer both use it.
 */
final readonly class FrameworkDiscovery
{
    public const string LISTENERS = 'app/Listeners';

    public const string COMMANDS = 'app/Console/Commands';

    public function __construct(
        private BootstrapDiscovery $bootstrap,
    ) {}

    /**
     * @return list<ClassMove>
     */
    public function listeners(PlanContext $context): array
    {
        $paths = $this->paths($context)['events'] ?? null;

        return $this->discovered($context, ClassKind::Listener, self::LISTENERS, ['app/Providers/', 'bootstrap/'], $paths ?? [self::LISTENERS]);
    }

    /**
     * @return list<ClassMove>
     */
    public function commands(PlanContext $context): array
    {
        $paths = $this->paths($context)['commands'] ?? [];

        return $this->discovered($context, ClassKind::Command, self::COMMANDS, ['app/Providers/', 'bootstrap/', 'app/Console/Kernel.php'], [self::COMMANDS, ...$paths]);
    }

    /**
     * The deepest directory that contains every target file; Laravel searches it recursively.
     *
     * @param  list<ClassMove>  $moves
     */
    public function targetDirectory(array $moves): string
    {
        $common = null;

        foreach ($moves as $move) {
            $segments = explode('/', dirname($move->targetFile));
            $common ??= $segments;
            $length = 0;

            while ($length < min(count($common), count($segments)) && $common[$length] === $segments[$length]) {
                $length++;
            }

            $common = array_slice($common, 0, $length);
        }

        return implode('/', $common ?? []);
    }

    /**
     * @param  list<string>  $registrationPaths  Where a reference to the class counts as registering it.
     * @param  list<string>  $discoveredPaths  The directories Laravel searches.
     * @return list<ClassMove>
     */
    private function discovered(PlanContext $context, ClassKind $kind, string $directory, array $registrationPaths, array $discoveredPaths): array
    {
        return array_values(array_filter(
            $context->moves,
            fn (ClassMove $move): bool => $move->kind === $kind
                && str_starts_with($move->file, $directory.'/')
                && ! $context->isReferencedFrom($move->class, $registrationPaths)
                && ! BootstrapDiscovery::covers($discoveredPaths, dirname($move->targetFile)),
        ));
    }

    /**
     * @return ?array{events: ?list<string>, commands: list<string>}
     */
    private function paths(PlanContext $context): ?array
    {
        $file = $context->basePath.'/'.BootstrapDiscovery::FILE;

        return $this->bootstrap->read(is_file($file) ? (string) file_get_contents($file) : null);
    }
}
