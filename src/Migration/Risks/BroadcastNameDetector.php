<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Risks;

use MertBag\DomainMigrator\Data\ClassMove;
use MertBag\DomainMigrator\Data\MigrationRisk;
use MertBag\DomainMigrator\Data\PlanContext;
use MertBag\DomainMigrator\Data\RiskItem;
use MertBag\DomainMigrator\Enums\RiskLevel;
use MertBag\DomainMigrator\Enums\RiskType;
use MertBag\DomainMigrator\Migration\Laravel\BroadcastEvents;

/**
 * Broadcast events are named after their class unless they define broadcastAs().
 */
final readonly class BroadcastNameDetector implements RiskDetector
{
    public function __construct(
        private BroadcastEvents $events,
    ) {}

    public function detect(PlanContext $context): array
    {
        $items = array_map(
            fn (ClassMove $move): RiskItem => new RiskItem($move->class, "is broadcast as {$move->class}", $move->file),
            $this->events->unpinned($context),
        );

        if ($items === []) {
            return [];
        }

        return [new MigrationRisk(
            RiskType::BroadcastName,
            RiskLevel::Breaking,
            'Broadcast event names',
            'Broadcast events are named after their full class name unless they define broadcastAs(). Echo listeners for the old name stop receiving them after the move.',
            sprintf(
                "Before moving, add a broadcastAs() method that returns the current name, such as return '%s'; in %s, so existing listeners keep working. Or update the frontend listeners after the move.",
                $items[0]->class,
                class_basename($items[0]->class),
            ),
            $items,
        )];
    }
}
