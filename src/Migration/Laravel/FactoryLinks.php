<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Laravel;

use MertBag\DomainMigrator\Data\FactoryLink;
use MertBag\DomainMigrator\Data\PlanContext;
use MertBag\DomainMigrator\Data\Psr4Root;
use MertBag\DomainMigrator\Enums\ClassKind;

/**
 * Finds the moving models whose factory, or whose factory's model, Laravel would guess from class names.
 * The factory risk and the factory fixer both use it, so domain:prepare fixes exactly what domain:plan reports.
 */
final readonly class FactoryLinks
{
    public const string HAS_FACTORY = 'Illuminate\\Database\\Eloquent\\Factories\\HasFactory';

    public const string USE_FACTORY = 'Illuminate\\Database\\Eloquent\\Attributes\\UseFactory';

    public const string USE_MODEL = 'Illuminate\\Database\\Eloquent\\Factories\\Attributes\\UseModel';

    private const string FACTORY_NAMESPACE = 'Database\\Factories\\';

    /**
     * @return list<FactoryLink> Only pairs where the model, the factory or both are not linked.
     */
    public function find(PlanContext $context): array
    {
        $links = [];

        foreach ($context->moves as $move) {
            if ($move->kind !== ClassKind::Model || ! in_array(self::HAS_FACTORY, $context->project->traitsOf($move->class), true)) {
                continue;
            }

            $factory = $this->factoryName($move->class, $context->roots);
            $facts = $context->project->facts($factory);

            if ($facts === null) {
                continue;
            }

            $modelLinked = $this->linksItsFactory($context, $move->class);
            $factoryLinked = $facts->modelProperty !== null || in_array(self::USE_MODEL, $facts->attributes, true);

            if (! $modelLinked || ! $factoryLinked) {
                $links[] = new FactoryLink($move, $factory, $facts->file, $facts->line, $modelLinked, $factoryLinked);
            }
        }

        return $links;
    }

    /**
     * The factory Factory::resolveFactoryName() guesses for a model.
     *
     * @param  list<Psr4Root>  $roots
     */
    public function factoryName(string $model, array $roots): string
    {
        $appNamespace = 'App\\';

        foreach ($roots as $root) {
            if ($root->contains($model)) {
                $appNamespace = $root->namespace;

                break;
            }
        }

        $relative = str_starts_with($model, $appNamespace.'Models\\')
            ? substr($model, strlen($appNamespace.'Models\\'))
            : (str_starts_with($model, $appNamespace) ? substr($model, strlen($appNamespace)) : $model);

        return self::FACTORY_NAMESPACE.$relative.'Factory';
    }

    private function linksItsFactory(PlanContext $context, string $model): bool
    {
        foreach ($context->project->declarers($model) as $facts) {
            if ($facts->declares('newFactory')) {
                return true;
            }
        }

        foreach ($context->project->lineage($model) as $facts) {
            if (in_array(self::USE_FACTORY, $facts->attributes, true)) {
                return true;
            }
        }

        return false;
    }
}
