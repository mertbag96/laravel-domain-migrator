<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Risks;

use MertBag\DomainMigrator\Data\MigrationRisk;
use MertBag\DomainMigrator\Data\PlanContext;
use MertBag\DomainMigrator\Data\PolicyLink;
use MertBag\DomainMigrator\Data\RiskItem;
use MertBag\DomainMigrator\Enums\RiskLevel;
use MertBag\DomainMigrator\Enums\RiskType;
use MertBag\DomainMigrator\Migration\Laravel\PolicyLinks;

/**
 * Gate guesses a model's policy from the model's namespace; a move can make the guess miss.
 */
final readonly class PolicyDetector implements RiskDetector
{
    public function __construct(
        private PolicyLinks $links,
    ) {}

    public function detect(PlanContext $context): array
    {
        $items = array_map(function (PolicyLink $link) use ($context): RiskItem {
            $policyAfterMove = $context->renamed($link->policy);

            return new RiskItem($link->model, sprintf(
                'Gate will no longer find %s%s',
                class_basename($link->policy),
                $policyAfterMove === $link->policy ? '' : " at {$policyAfterMove}",
            ), $link->modelFile);
        }, $this->links->broken($context));

        if ($items === []) {
            return [];
        }

        return [new MigrationRisk(
            RiskType::Policy,
            RiskLevel::Breaking,
            'Policy discovery',
            'Laravel guesses a model\'s policy from the model\'s namespace. After the move, the guess no longer finds these policies, so authorization checks deny or fail.',
            'Register the policies with Gate::policy() in a service provider, or add #[UsePolicy] to the models, before moving.',
            $items,
        )];
    }
}
