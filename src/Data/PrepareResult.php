<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Data;

final readonly class PrepareResult
{
    /**
     * @param  list<PrepareChange>  $changes  In the order they were made.
     * @param  list<string>  $manual  Fixes that could not be made and need a look by hand.
     */
    public function __construct(
        public string $domain,
        public array $changes,
        public array $manual,
        public bool $dryRun,
        public ?string $backupId = null,
        public ?string $backupRelativePath = null,
    ) {}

}
