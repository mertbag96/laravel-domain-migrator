<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Prepare\Fixers;

use MertBag\DomainMigrator\Data\PlanContext;
use MertBag\DomainMigrator\Migration\Laravel\DatabaseNotifications;
use MertBag\DomainMigrator\Migration\Prepare\Fixer;
use MertBag\DomainMigrator\Migration\Prepare\PhpClassEditor;
use MertBag\DomainMigrator\Migration\Prepare\PrepareWorkspace;
use PhpParser\Error;

/**
 * Gives each moving database notification a databaseType() that returns its current class name, so
 * the rows already in notifications.type still match it after the move. domain:move keeps that string.
 */
final readonly class NotificationTypeFixer implements Fixer
{
    public function __construct(
        private DatabaseNotifications $notifications,
        private PhpClassEditor $editor,
    ) {}

    public function fix(PlanContext $context, PrepareWorkspace $workspace): void
    {
        foreach ($this->notifications->unpinned($context) as $move) {
            $name = "'{$move->class}'";
            $method = "public function databaseType(object \$notifiable): string\n{\n    return {$name};\n}";
            $code = $workspace->read($move->file);

            try {
                $code = $code === null ? null : $this->editor->appendMember($code, $move->class, $method);
            } catch (Error) {
                $code = null;
            }

            if ($code === null) {
                $workspace->needsLook("{$move->file}: add a databaseType() that returns {$name} to {$move->class} by hand");

                continue;
            }

            $workspace->change($move->file, $code, "add databaseType() returning {$name} to ".class_basename($move->class));
        }
    }
}
