<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Data;

/**
 * A moving model and its factory, when at least one of them finds the other only by its class name.
 */
final readonly class FactoryLink
{
    /**
     * @param  bool  $modelLinked  The model names its factory (newFactory() or #[UseFactory]).
     * @param  bool  $factoryLinked  The factory names its model ($model or #[UseModel]).
     */
    public function __construct(
        public ClassMove $model,
        public string $factory,
        public string $factoryFile,
        public int $factoryLine,
        public bool $modelLinked,
        public bool $factoryLinked,
    ) {}
}
