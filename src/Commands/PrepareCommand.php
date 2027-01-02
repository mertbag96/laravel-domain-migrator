<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Commands;

use Illuminate\Console\Command;
use MertBag\DomainMigrator\Actions\PrepareDomainAction;
use MertBag\DomainMigrator\Boundaries\DomainMapReader;
use MertBag\DomainMigrator\Data\AnalysisOptions;
use MertBag\DomainMigrator\Data\BoundaryOptions;
use MertBag\DomainMigrator\Data\MigrationOptions;
use MertBag\DomainMigrator\Data\MoveOptions;
use MertBag\DomainMigrator\Exceptions\InvalidConfigurationException;
use MertBag\DomainMigrator\Exceptions\InvalidDomainMapException;
use MertBag\DomainMigrator\Exceptions\InvalidMigrationPlanException;

final class PrepareCommand extends Command
{
    /** @var string */
    protected $signature = 'domain:prepare
        {domain : The domain from the domain map to prepare for domain:move}
        {--map= : The domain map (default: boundaries.map, domain-map.json)}
        {--dry-run : Show the fixes without writing anything}
        {--no-backup : Skip writing a rollback backup (not recommended)}';

    /** @var string */
    protected $description = 'Fix, in place, what would break when a domain moves (model factories), before domain:move';

    public function handle(PrepareDomainAction $prepare, DomainMapReader $mapReader): int
    {
        try {
            $mapPath = $this->stringOption('map') ?? $this->laravel->make(BoundaryOptions::class)->mapPath;

            $result = $prepare->execute(
                $this->laravel->make(AnalysisOptions::class),
                $this->laravel->make(MigrationOptions::class),
                $mapReader->read($mapPath),
                $this->stringArgument('domain'),
                $this->laravel->make(MoveOptions::class),
                (bool) $this->option('dry-run'),
                (bool) $this->option('no-backup'),
            );
        } catch (InvalidConfigurationException|InvalidDomainMapException|InvalidMigrationPlanException $exception) {
            $this->components->error($exception->getMessage());

            return self::INVALID;
        }

        $count = count($result->changes);

        if ($count === 0 && $result->manual === []) {
            $this->components->info("Nothing to prepare in [{$result->domain}]: no fixer found anything to change. Run domain:plan {$result->domain} to see the risks that are left.");

            return self::SUCCESS;
        }

        $this->line(sprintf(
            '  %s: %d %s %s',
            $result->domain,
            $count,
            $count === 1 ? 'fix' : 'fixes',
            $result->dryRun ? 'would be made' : 'made',
        ));

        if ($result->changes !== []) {
            $this->newLine();
        }

        foreach ($result->changes as $change) {
            $this->line("  {$change->file}: {$change->description}");
        }

        if ($result->manual !== []) {
            $this->newLine();
            $this->components->warn('Needs a look by hand:');

            foreach ($result->manual as $item) {
                $this->line("  {$item}");
            }
        }

        if ($result->backupRelativePath !== null) {
            $this->newLine();
            $this->line("  Backup: {$result->backupRelativePath}");
            $this->line('  Rollback: php artisan domain:rollback '.$result->backupId);
        }

        $this->newLine();
        $this->components->info(match (true) {
            $result->dryRun => 'Dry run: nothing was changed.',
            $count === 0 => 'Nothing was changed.',
            default => "Done. Run your tests, then domain:plan {$result->domain} to see what is left.",
        });

        return self::SUCCESS;
    }

    private function stringArgument(string $name): string
    {
        $value = $this->argument($name);

        return is_string($value) ? $value : '';
    }

    private function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
