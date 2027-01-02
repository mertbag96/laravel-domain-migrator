<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Data;

/**
 * A model whose policy Gate finds by guessing from the model's namespace, and would no longer find after the move.
 */
final readonly class PolicyLink
{
    public function __construct(
        public string $model,
        public string $modelFile,
        public string $policy,
    ) {}
}
