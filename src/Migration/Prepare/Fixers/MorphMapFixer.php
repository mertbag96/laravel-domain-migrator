<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Prepare\Fixers;

use MertBag\DomainMigrator\Data\PlanContext;
use MertBag\DomainMigrator\Data\RiskItem;
use MertBag\DomainMigrator\Migration\Laravel\MorphTypes;
use MertBag\DomainMigrator\Migration\Prepare\Fixer;
use MertBag\DomainMigrator\Migration\Prepare\PhpClassEditor;
use MertBag\DomainMigrator\Migration\Prepare\PrepareWorkspace;
use PhpParser\Error;

/**
 * Maps each moving model stored in a polymorphic *_type column under its current class name, with
 * Relation::morphMap(['App\Models\Post' => Post::class]) in AppServiceProvider::boot(). Rows already in
 * the database keep resolving, new rows keep the same type, and no data changes. domain:move keeps the
 * aliases and rewrites the ::class names.
 */
final readonly class MorphMapFixer implements Fixer
{
    private const string RELATION = 'Illuminate\\Database\\Eloquent\\Relations\\Relation';

    private const string PROVIDER = 'App\\Providers\\AppServiceProvider';

    public function __construct(
        private MorphTypes $types,
        private PhpClassEditor $editor,
    ) {}

    public function fix(PlanContext $context, PrepareWorkspace $workspace): void
    {
        $models = array_values(array_unique(array_map(fn (RiskItem $item): string => $item->class, $this->types->unmapped($context))));

        if ($models === []) {
            return;
        }

        $facts = $context->project->facts(self::PROVIDER);
        $entries = implode(', ', array_map(fn (string $model): string => "'{$model}' => ".class_basename($model).'::class', $models));
        $wanted = "Relation::morphMap([{$entries}]);";
        $code = $facts === null ? null : $this->register($workspace->read($facts->file), $models);

        if ($facts === null || $code === null) {
            $file = $facts->file ?? ($context->moves[$models[0]]->file ?? $models[0]);
            $workspace->needsLook("{$file}: add {$wanted} to a service provider by hand");

            return;
        }

        $workspace->change($facts->file, $code, sprintf(
            'map %s under %s in AppServiceProvider::boot()',
            implode(', ', array_map(fn (string $model): string => class_basename($model), $models)),
            count($models) === 1 ? 'its current class name' : 'their current class names',
        ));
    }

    /**
     * @param  list<string>  $models
     */
    private function register(?string $code, array $models): ?string
    {
        if ($code === null) {
            return null;
        }

        try {
            [$code, $relation] = $this->editor->import($code, self::RELATION);
            $lines = [];

            foreach ($models as $model) {
                [$code, $name] = $this->editor->import($code, $model);
                $lines[] = "    '{$model}' => {$name}::class,";
            }

            $statement = "{$relation}::morphMap([\n".implode("\n", $lines)."\n]);";

            return $this->editor->addStatement($code, self::PROVIDER, 'boot', $statement)
                ?? $this->editor->appendMember($code, self::PROVIDER, "public function boot(): void\n{\n    ".str_replace("\n", "\n    ", $statement)."\n}");
        } catch (Error) {
            return null;
        }
    }
}
