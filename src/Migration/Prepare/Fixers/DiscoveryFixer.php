<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Prepare\Fixers;

use MertBag\DomainMigrator\Data\ClassMove;
use MertBag\DomainMigrator\Data\PlanContext;
use MertBag\DomainMigrator\Migration\Laravel\BootstrapDiscovery;
use MertBag\DomainMigrator\Migration\Laravel\FrameworkDiscovery;
use MertBag\DomainMigrator\Migration\Prepare\BootstrapEditor;
use MertBag\DomainMigrator\Migration\Prepare\Fixer;
use MertBag\DomainMigrator\Migration\Prepare\PrepareWorkspace;
use PhpParser\Error;

/**
 * Adds the directories that moving listeners and commands go to, to ->withEvents(discover: [...]) and
 * ->withCommands([...]) in bootstrap/app.php, so Laravel still finds them after the move. Apps that
 * still use an EventServiceProvider or a console Kernel get a note instead.
 */
final readonly class DiscoveryFixer implements Fixer
{
    private const string EVENT_PROVIDER = 'app/Providers/EventServiceProvider.php';

    private const string CONSOLE_KERNEL = 'app/Console/Kernel.php';

    public function __construct(
        private FrameworkDiscovery $discovery,
        private BootstrapEditor $editor,
    ) {}

    public function fix(PlanContext $context, PrepareWorkspace $workspace): void
    {
        $listeners = $this->discovery->listeners($context);

        if ($listeners !== []) {
            $this->register($workspace, $listeners, self::EVENT_PROVIDER, 'withEvents(discover: [...])', 'discoverEventsWithin()', 'addEventPath');
        }

        $commands = $this->discovery->commands($context);

        if ($commands !== []) {
            $this->register($workspace, $commands, self::CONSOLE_KERNEL, 'withCommands([...])', 'commands()', 'addCommandPath');
        }
    }

    /**
     * @param  list<ClassMove>  $moves
     * @param  'addEventPath'|'addCommandPath'  $edit
     */
    private function register(PrepareWorkspace $workspace, array $moves, string $legacyFile, string $call, string $legacyMethod, string $edit): void
    {
        $directory = $this->discovery->targetDirectory($moves);
        $item = $this->editor->item($directory);

        if ($workspace->read($legacyFile) !== null) {
            $workspace->needsLook("{$legacyFile}: add base_path('{$directory}') to {$legacyMethod} by hand");

            return;
        }

        $code = $workspace->read(BootstrapDiscovery::FILE);

        try {
            $code = match (true) {
                $code === null => null,
                $edit === 'addEventPath' => $this->editor->addEventPath($code, $directory),
                default => $this->editor->addCommandPath($code, $directory),
            };
        } catch (Error) {
            $code = null;
        }

        if ($code === null) {
            $workspace->needsLook(BootstrapDiscovery::FILE.": add {$item} to ->{$call} by hand");

            return;
        }

        $workspace->change(BootstrapDiscovery::FILE, $code, "add {$item} to ->{$call}");
    }
}
