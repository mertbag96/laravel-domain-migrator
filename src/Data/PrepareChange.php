<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Data;

/**
 * One fix domain:prepare makes, or would make, to a file.
 */
final readonly class PrepareChange
{
    public function __construct(
        public string $file,
        public string $description,
    ) {}
}
