<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Laravel;

use MertBag\DomainMigrator\Data\ClassMove;
use MertBag\DomainMigrator\Data\PlanContext;

/**
 * Finds the moving broadcast events that are broadcast under their class name, because they do not
 * define broadcastAs(). The risk and the fixer both use it.
 */
final readonly class BroadcastEvents
{
    private const array BROADCAST_INTERFACES = [
        'Illuminate\\Contracts\\Broadcasting\\ShouldBroadcast',
        'Illuminate\\Contracts\\Broadcasting\\ShouldBroadcastNow',
    ];

    /**
     * @return list<ClassMove>
     */
    public function unpinned(PlanContext $context): array
    {
        $found = [];

        foreach ($context->moves as $move) {
            if (array_intersect($context->project->interfacesOf($move->class), self::BROADCAST_INTERFACES) === []) {
                continue;
            }

            foreach ($context->project->declarers($move->class) as $facts) {
                if ($facts->declares('broadcastAs')) {
                    continue 2;
                }
            }

            $found[] = $move;
        }

        return $found;
    }
}
