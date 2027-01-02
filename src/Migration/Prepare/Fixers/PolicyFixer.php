<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Prepare\Fixers;

use MertBag\DomainMigrator\Data\PlanContext;
use MertBag\DomainMigrator\Data\PolicyLink;
use MertBag\DomainMigrator\Migration\Laravel\PolicyLinks;
use MertBag\DomainMigrator\Migration\Prepare\Fixer;
use MertBag\DomainMigrator\Migration\Prepare\PhpClassEditor;
use MertBag\DomainMigrator\Migration\Prepare\PrepareWorkspace;
use PhpParser\Error;

/**
 * Registers each policy that Gate would no longer guess after the move with Gate::policy() in
 * AppServiceProvider::boot(). It works on every supported Laravel version (#[UsePolicy] needs 12.18),
 * and domain:move rewrites the ::class names it adds.
 */
final readonly class PolicyFixer implements Fixer
{
    private const string GATE = 'Illuminate\\Support\\Facades\\Gate';

    private const string PROVIDER = 'App\\Providers\\AppServiceProvider';

    public function __construct(
        private PolicyLinks $links,
        private PhpClassEditor $editor,
    ) {}

    public function fix(PlanContext $context, PrepareWorkspace $workspace): void
    {
        $links = $this->links->broken($context);

        if ($links === []) {
            return;
        }

        $provider = self::PROVIDER;
        $facts = $context->project->facts($provider);

        foreach ($links as $link) {
            $wanted = sprintf('Gate::policy(%s::class, %s::class);', class_basename($link->model), class_basename($link->policy));
            $code = $facts === null ? null : $this->register($workspace->read($facts->file), $provider, $link);

            if ($facts === null || $code === null) {
                $workspace->needsLook(sprintf('%s: register %s in a service provider by hand', $facts->file ?? $link->modelFile, $wanted));

                continue;
            }

            $workspace->change($facts->file, $code, "register {$wanted} in ".class_basename($provider).'::boot()');
        }
    }

    private function register(?string $code, string $provider, PolicyLink $link): ?string
    {
        if ($code === null) {
            return null;
        }

        try {
            [$code, $gate] = $this->editor->import($code, self::GATE);
            [$code, $model] = $this->editor->import($code, $link->model);
            [$code, $policy] = $this->editor->import($code, $link->policy);
            $statement = "{$gate}::policy({$model}::class, {$policy}::class);";

            return $this->editor->addStatement($code, $provider, 'boot', $statement)
                ?? $this->editor->appendMember($code, $provider, "public function boot(): void\n{\n    {$statement}\n}");
        } catch (Error) {
            return null;
        }
    }
}
