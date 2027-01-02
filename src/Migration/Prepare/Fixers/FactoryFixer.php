<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Prepare\Fixers;

use MertBag\DomainMigrator\Data\FactoryLink;
use MertBag\DomainMigrator\Data\PlanContext;
use MertBag\DomainMigrator\Migration\Laravel\FactoryLinks;
use MertBag\DomainMigrator\Migration\Prepare\Fixer;
use MertBag\DomainMigrator\Migration\Prepare\PhpClassEditor;
use MertBag\DomainMigrator\Migration\Prepare\PrepareWorkspace;
use PhpParser\Error;

/**
 * Links each moving model and its factory by class, so they still find each other after the move:
 * #[UseFactory(PostFactory::class)] on the model and protected $model = Post::class; on the factory.
 */
final readonly class FactoryFixer implements Fixer
{
    public function __construct(
        private FactoryLinks $links,
        private PhpClassEditor $editor,
    ) {}

    public function fix(PlanContext $context, PrepareWorkspace $workspace): void
    {
        foreach ($this->links->find($context) as $link) {
            if (! $link->modelLinked) {
                $this->linkModel($link, $workspace);
            }

            if (! $link->factoryLinked) {
                $this->linkFactory($link, $workspace);
            }
        }
    }

    private function linkModel(FactoryLink $link, PrepareWorkspace $workspace): void
    {
        $file = $link->model->file;
        $wanted = sprintf('#[UseFactory(%s::class)]', class_basename($link->factory));
        $code = $workspace->read($file);

        try {
            if ($code !== null) {
                [$code, $attribute] = $this->editor->import($code, FactoryLinks::USE_FACTORY);
                [$code, $factory] = $this->editor->import($code, $link->factory);
                $code = $this->editor->addAttribute($code, $link->model->class, "{$attribute}({$factory}::class)");
            }
        } catch (Error) {
            $code = null;
        }

        if ($code === null) {
            $workspace->needsLook("{$file}: add {$wanted} to {$link->model->class} by hand");

            return;
        }

        $workspace->change($file, $code, "add {$wanted} to ".class_basename($link->model->class));
    }

    private function linkFactory(FactoryLink $link, PrepareWorkspace $workspace): void
    {
        $file = $link->factoryFile;
        $wanted = sprintf('protected $model = %s::class;', class_basename($link->model->class));
        $code = $workspace->read($file);

        try {
            if ($code !== null) {
                [$code, $model] = $this->editor->import($code, $link->model->class);
                $code = $this->editor->addMember($code, $link->factory, "protected \$model = {$model}::class;");
            }
        } catch (Error) {
            $code = null;
        }

        if ($code === null) {
            $workspace->needsLook("{$file}: add {$wanted} to {$link->factory} by hand");

            return;
        }

        $workspace->change($file, $code, "add {$wanted} to ".class_basename($link->factory));
    }
}
