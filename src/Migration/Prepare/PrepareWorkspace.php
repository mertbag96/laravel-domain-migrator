<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Migration\Prepare;

use MertBag\DomainMigrator\Data\PrepareChange;
use MertBag\DomainMigrator\Support\ProjectRelativePath;

/**
 * The files the fixers of one domain:prepare run change, held in memory until the run writes them.
 * A fixer reads a file here, so it sees what earlier fixers changed.
 */
final class PrepareWorkspace
{
    /** @var array<string, string> Relative path => contents before the run. */
    private array $originals = [];

    /** @var array<string, string> Relative path => new contents. */
    private array $contents = [];

    /** @var list<PrepareChange> */
    private array $changes = [];

    /** @var list<string> */
    private array $manual = [];

    public function __construct(
        public readonly string $basePath,
    ) {}

    /**
     * The current contents of a project file, or null when it does not exist.
     */
    public function read(string $file): ?string
    {
        $file = $this->normalize($file);

        if (isset($this->contents[$file])) {
            return $this->contents[$file];
        }

        $path = ProjectRelativePath::toAbsolute($file, $this->basePath);

        return is_file($path) ? (string) file_get_contents($path) : null;
    }

    public function change(string $file, string $contents, string $description): void
    {
        $file = $this->normalize($file);
        $current = $this->read($file);

        if ($current === null || $current === $contents) {
            return;
        }

        $this->originals[$file] ??= $current;
        $this->contents[$file] = $contents;
        $this->changes[] = new PrepareChange($file, $description);
    }

    public function needsLook(string $note): void
    {
        $this->manual[] = $note;
    }

    /**
     * @return array<string, string> Relative path => new contents.
     */
    public function contents(): array
    {
        return $this->contents;
    }

    /**
     * @return array<string, string> Relative path => contents before the run.
     */
    public function originals(): array
    {
        return $this->originals;
    }

    /**
     * @return list<PrepareChange>
     */
    public function changes(): array
    {
        return $this->changes;
    }

    /**
     * @return list<string>
     */
    public function manual(): array
    {
        return array_values(array_unique($this->manual));
    }

    private function normalize(string $file): string
    {
        return ProjectRelativePath::toRelative(ProjectRelativePath::toAbsolute($file, $this->basePath), $this->basePath);
    }
}
