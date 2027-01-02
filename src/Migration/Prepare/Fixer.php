<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Prepare;

use MertBag\DomainMigrator\Data\PlanContext;

/**
 * Fixes, in place and before the move, something that would break when a domain moves.
 * A fixer only changes files through the workspace, which domain:prepare writes, backs up or only lists.
 */
interface Fixer
{
    public function fix(PlanContext $context, PrepareWorkspace $workspace): void;
}
