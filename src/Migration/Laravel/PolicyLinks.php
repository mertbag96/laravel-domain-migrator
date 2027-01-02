<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Laravel;

use Closure;
use MertBag\DomainMigrator\Data\PlanContext;
use MertBag\DomainMigrator\Data\PolicyLink;
use MertBag\DomainMigrator\Enums\ClassKind;

/**
 * Finds the models whose policy Gate guesses from the model's namespace and would no longer find after the
 * move. The policy risk and the policy fixer both use it, so domain:prepare fixes exactly what domain:plan reports.
 */
final readonly class PolicyLinks
{
    public const string USE_POLICY = 'Illuminate\\Database\\Eloquent\\Attributes\\UsePolicy';

    /** Where policies are usually registered by hand with Gate::policy(). */
    private const array REGISTRATION_PATHS = ['app/Providers/', 'bootstrap/'];

    /**
     * @return list<PolicyLink>
     */
    public function broken(PlanContext $context): array
    {
        $links = [];

        foreach ($context->graph->nodes as $model) {
            if ($model->kind !== ClassKind::Model) {
                continue;
            }

            $policy = $this->guess($model->name, $context->exists(...));

            if ($policy === null || ! ($context->isMoved($model->name) || $context->isMoved($policy)) || $this->isRegistered($context, $model->name, $policy)) {
                continue;
            }

            if ($this->guess($context->renamed($model->name), $context->existsAfterMove(...)) !== $context->renamed($policy)) {
                $links[] = new PolicyLink($model->name, $model->file, $policy);
            }
        }

        return $links;
    }

    private function isRegistered(PlanContext $context, string $model, string $policy): bool
    {
        foreach ($context->project->lineage($model) as $facts) {
            if (in_array(self::USE_POLICY, $facts->attributes, true)) {
                return true;
            }
        }

        return $context->isReferencedFrom($model, self::REGISTRATION_PATHS) || $context->isReferencedFrom($policy, self::REGISTRATION_PATHS);
    }

    /**
     * The policy Gate::guessPolicyName() finds for a model, given which classes exist.
     *
     * @param  Closure(string): bool  $exists
     */
    private function guess(string $model, Closure $exists): ?string
    {
        $shortName = class_basename($model);
        $namespace = substr($model, 0, (int) strrpos($model, '\\'));
        $segments = explode('\\', $namespace);
        $candidates = [];

        for ($index = 1; $index <= count($segments); $index++) {
            $candidates[] = implode('\\', array_slice($segments, 0, $index)).'\\Policies\\'.$shortName.'Policy';
        }

        if (str_contains($namespace, '\\Models\\')) {
            $candidates[] = str_replace('\\Models\\', '\\Policies\\', $namespace).'\\'.$shortName.'Policy';
            $candidates[] = str_replace('\\Models\\', '\\Models\\Policies\\', $namespace).'\\'.$shortName.'Policy';
        }

        foreach (array_reverse($candidates) as $candidate) {
            if ($exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
