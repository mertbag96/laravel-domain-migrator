<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Prepare\Fixers;

use MertBag\DomainMigrator\Data\PlanContext;
use MertBag\DomainMigrator\Migration\Laravel\BroadcastEvents;
use MertBag\DomainMigrator\Migration\Prepare\Fixer;
use MertBag\DomainMigrator\Migration\Prepare\PhpClassEditor;
use MertBag\DomainMigrator\Migration\Prepare\PrepareWorkspace;
use PhpParser\Error;

/**
 * Gives each moving broadcast event a broadcastAs() that returns its current class name, so Echo
 * listeners for that name keep receiving it after the move. domain:move keeps that string.
 */
final readonly class BroadcastNameFixer implements Fixer
{
    public function __construct(
        private BroadcastEvents $events,
        private PhpClassEditor $editor,
    ) {}

    public function fix(PlanContext $context, PrepareWorkspace $workspace): void
    {
        foreach ($this->events->unpinned($context) as $move) {
            $name = "'{$move->class}'";
            $method = "public function broadcastAs(): string\n{\n    return {$name};\n}";
            $code = $workspace->read($move->file);

            try {
                $code = $code === null ? null : $this->editor->appendMember($code, $move->class, $method);
            } catch (Error) {
                $code = null;
            }

            if ($code === null) {
                $workspace->needsLook("{$move->file}: add a broadcastAs() that returns {$name} to {$move->class} by hand");

                continue;
            }

            $workspace->change($move->file, $code, "add broadcastAs() returning {$name} to ".class_basename($move->class));
        }
    }
}
