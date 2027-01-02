<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Actions;

use MertBag\DomainMigrator\Data\AnalysisOptions;
use MertBag\DomainMigrator\Data\BoundaryMap;
use MertBag\DomainMigrator\Data\MigrationOptions;
use MertBag\DomainMigrator\Data\MoveOptions;
use MertBag\DomainMigrator\Data\PrepareResult;
use MertBag\DomainMigrator\Exceptions\InvalidConfigurationException;
use MertBag\DomainMigrator\Exceptions\InvalidMigrationPlanException;
use MertBag\DomainMigrator\Migration\Move\MoveSnapshotStore;
use MertBag\DomainMigrator\Migration\Prepare\Fixer;
use MertBag\DomainMigrator\Migration\Prepare\PrepareWorkspace;
use MertBag\DomainMigrator\Support\ProjectRelativePath;
use RuntimeException;
use Throwable;

/**
 * Fixes, in place, what would break when a domain moves, so domain:move can run without --force.
 * Nothing moves: the fixers only edit files where they are. A real run writes a backup first, which
 * domain:rollback restores like the backup of a move.
 */
final readonly class PrepareDomainAction
{
    /** @var list<Fixer> */
    private array $fixers;

    public function __construct(
        private ScanApplicationAction $scan,
        private PlanMigrationAction $plan,
        private MoveSnapshotStore $snapshots,
        Fixer ...$fixers,
    ) {
        $this->fixers = array_values($fixers);
    }

    /**
     * @throws InvalidConfigurationException
     * @throws InvalidMigrationPlanException
     */
    public function execute(
        AnalysisOptions $options,
        MigrationOptions $migration,
        BoundaryMap $map,
        string $domain,
        MoveOptions $moveOptions,
        bool $dryRun = false,
        bool $withoutBackup = false,
    ): PrepareResult {
        $context = $this->plan->contextWithScan($this->scan->execute($options), $options->basePath, $migration, $map, $domain);
        $basePath = rtrim(str_replace('\\', '/', realpath($options->basePath) ?: $options->basePath), '/');
        $workspace = new PrepareWorkspace($basePath);

        foreach ($this->fixers as $fixer) {
            $fixer->fix($context, $workspace);
        }

        $contents = $workspace->contents();
        $backupId = null;
        $backupRelativePath = null;

        if (! $dryRun && $contents !== []) {
            if ($moveOptions->backup && ! $withoutBackup) {
                $manifest = $this->snapshots->write($basePath, $moveOptions, $context->domain, null, [], array_keys($contents), $workspace->originals());
                $backupId = $manifest->id;
                $backupRelativePath = $moveOptions->backupPath.'/'.$manifest->id;
            }

            $this->write($basePath, $contents, $workspace->originals());
        }

        return new PrepareResult($context->domain, $workspace->changes(), $workspace->manual(), $dryRun, $backupId, $backupRelativePath);
    }

    /**
     * Writes every changed file, or puts back the ones already written when a write fails.
     *
     * @param  array<string, string>  $contents
     * @param  array<string, string>  $originals
     */
    private function write(string $basePath, array $contents, array $originals): void
    {
        $written = [];

        try {
            foreach ($contents as $file => $code) {
                $path = ProjectRelativePath::toAbsolute($file, $basePath);

                if (@file_put_contents($path, $code) === false) {
                    throw new RuntimeException("Could not write [{$file}].");
                }

                $written[] = $file;
            }
        } catch (Throwable $exception) {
            foreach ($written as $file) {
                file_put_contents(ProjectRelativePath::toAbsolute($file, $basePath), $originals[$file]);
            }

            throw $exception;
        }
    }
}
