<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Laravel;

use MertBag\DomainMigrator\Data\ClassMove;
use MertBag\DomainMigrator\Data\PlanContext;

/**
 * Finds the moving notifications that are sent through the database channel and store their class name
 * in notifications.type, because they do not define databaseType(). The risk and the fixer both use it.
 */
final readonly class DatabaseNotifications
{
    private const array DATABASE_CHANNELS = ['database', 'Illuminate\\Notifications\\Channels\\DatabaseChannel'];

    /**
     * @return list<ClassMove>
     */
    public function unpinned(PlanContext $context): array
    {
        $found = [];

        foreach ($context->moves as $move) {
            $declarers = $context->project->declarers($move->class);
            $channels = array_merge([], ...array_map(fn ($facts): array => $facts->channels, $declarers));

            if (array_intersect($channels, self::DATABASE_CHANNELS) === []) {
                continue;
            }

            foreach ($declarers as $facts) {
                if ($facts->declares('databaseType')) {
                    continue 2;
                }
            }

            $found[] = $move;
        }

        return $found;
    }
}
