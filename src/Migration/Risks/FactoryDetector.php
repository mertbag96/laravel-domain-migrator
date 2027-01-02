<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Risks;

use MertBag\DomainMigrator\Data\MigrationRisk;
use MertBag\DomainMigrator\Data\PlanContext;
use MertBag\DomainMigrator\Data\RiskItem;
use MertBag\DomainMigrator\Enums\RiskLevel;
use MertBag\DomainMigrator\Enums\RiskType;
use MertBag\DomainMigrator\Migration\Laravel\FactoryLinks;

/**
 * Laravel finds a model's factory, and a factory's model, from their class names.
 */
final readonly class FactoryDetector implements RiskDetector
{
    public function __construct(
        private FactoryLinks $links,
    ) {}

    public function detect(PlanContext $context): array
    {
        $items = [];
        $unlinkedModels = [];
        $unlinkedFactories = [];

        foreach ($this->links->find($context) as $link) {
            $model = $link->model;

            if (! $link->modelLinked) {
                $items[] = new RiskItem($model->class, 'will look for its factory at '.$this->links->factoryName($model->target, $context->roots), $model->file);
                $unlinkedModels[class_basename($model->class)] = class_basename($link->factory);
            }

            if (! $link->factoryLinked) {
                $items[] = new RiskItem($link->factory, "guesses its model as {$model->class}", $link->factoryFile, $link->factoryLine);
                $unlinkedFactories[class_basename($link->factory)] = class_basename($model->class);
            }
        }

        if ($items === []) {
            return [];
        }

        return [new MigrationRisk(
            RiskType::Factory,
            RiskLevel::Breaking,
            'Model factories',
            'Laravel finds a model\'s factory, and a factory\'s model, from their class names. After the move the names no longer match, so factory() and seeders fail.',
            $this->fix($unlinkedModels, $unlinkedFactories),
            $items,
        )];
    }

    /**
     * @param  array<string, string>  $unlinkedModels  Model => its factory.
     * @param  array<string, string>  $unlinkedFactories  Factory => its model.
     */
    private function fix(array $unlinkedModels, array $unlinkedFactories): string
    {
        $steps = [];

        if ($unlinkedModels !== []) {
            $model = array_key_first($unlinkedModels);
            $steps[] = sprintf('add #[UseFactory(%s::class)] to %s%s', $unlinkedModels[$model], $model, $this->others(count($unlinkedModels), 'model'));
        }

        if ($unlinkedFactories !== []) {
            $factory = array_key_first($unlinkedFactories);
            $steps[] = sprintf('add protected $model = %s::class; to %s%s', $unlinkedFactories[$factory], $factory, $this->others(count($unlinkedFactories), 'factory', 'factories'));
        }

        return 'Before moving, '.implode(', and ', $steps).'.';
    }

    private function others(int $count, string $singular, ?string $plural = null): string
    {
        return match ($count) {
            1 => '',
            2 => " and the same to the other {$singular}",
            default => sprintf(' and the same to the other %d %s', $count - 1, $plural ?? "{$singular}s"),
        };
    }
}
