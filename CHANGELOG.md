# Changelog

All notable changes to `laravel-domain-migrator` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.9.0] - 2027-01-02

**`domain:prepare` fixes breaking risks before the move** ([#26](https://github.com/mertbag96/laravel-domain-migrator/pull/26)): model factories, database notification types ([#27](https://github.com/mertbag96/laravel-domain-migrator/pull/27)), broadcast names ([#28](https://github.com/mertbag96/laravel-domain-migrator/pull/28)), policies ([#29](https://github.com/mertbag96/laravel-domain-migrator/pull/29)), listener and command discovery ([#30](https://github.com/mertbag96/laravel-domain-migrator/pull/30)) and polymorphic types ([#31](https://github.com/mertbag96/laravel-domain-migrator/pull/31)). It supports `--dry-run` and writes a backup that `domain:rollback` restores.

### Added

- `domain:prepare {Domain}` fixes breaking risks in place before `domain:move`, without moving anything. For now it links each moving model and its factory by class: the model gets `#[UseFactory(PostFactory::class)]` and the factory gets `protected $model = Post::class;`, with the imports they need in sorted order. It fixes exactly the items of the plan's "Model factories" risk, so the risk is gone from `domain:plan` afterwards. `--dry-run` lists the fixes without writing, and a real run writes a backup that `domain:rollback` restores (`--no-backup` skips it).
- `domain:prepare` pins database notification types: a moving notification sent through the database channel gets a `databaseType()` that returns its current class name, so notifications already stored in `notifications.type` keep matching after the move. It fixes the plan's "Database notifications" risk.
- `domain:prepare` pins broadcast names: a moving event that implements `ShouldBroadcast` or `ShouldBroadcastNow` gets a `broadcastAs()` that returns its current class name, so Echo listeners for that name keep receiving it after the move. It fixes the plan's "Broadcast event names" risk.
- `domain:prepare` registers policies that Gate would no longer guess after the move, with `Gate::policy(Post::class, PostPolicy::class);` in `AppServiceProvider::boot()`. It works on every supported Laravel version (`#[UsePolicy]` needs Laravel 12.18) and fixes the plan's "Policy discovery" risk.
- `domain:prepare` registers the new directories of moving listeners and commands in `bootstrap/app.php`, in `->withEvents(discover: [...])` (keeping `app/Listeners`) and `->withCommands([...])`. It fixes the plan's "Listener discovery" and "Command discovery" risks. Apps with an `EventServiceProvider` or a console `Kernel` get a note to register them by hand.
- `domain:prepare` maps moving models stored in polymorphic `*_type` columns under their current class name, with `Relation::morphMap(['App\Models\Post' => Post::class])` in `AppServiceProvider::boot()`, so existing rows keep resolving without a data migration. It fixes the plan's "Polymorphic types" risk.

### Fixed

- `domain:move` rewrote the class-name keys of `Relation::morphMap([...])` to the new namespace, which broke the types already stored in the database, and the move check reported them as old references. The keys now stay as they are.
- `domain:plan` reported listeners and commands as no longer discovered even when their new directory was already listed in `->withEvents(discover: [...])` or `->withCommands([...])` in `bootstrap/app.php`. Those directories now count, including `base_path()` and `app_path()` forms.
- `domain:move` rewrote class names in the strings returned by `databaseType()` and `broadcastAs()`, which undid the fix the plan suggests for database notifications and broadcast names. Strings inside those methods are now kept, and `domain:plan` and `--verify` no longer report them as references.
- Two backups written in the same second for the same domain, such as a `domain:prepare` followed at once by a `domain:move`, shared one backup directory, so the second overwrote the first's manifest, and `domain:rollback` could not tell which was the latest. Each backup now gets its own id, with `-2`, `-3` and so on added when needed, and records its time to the microsecond.

## [0.8.0] - 2027-01-02

**`domain:move` rewrites grouped imports and docblock types** ([#24](https://github.com/mertbag96/laravel-domain-migrator/pull/24)), and a fix for `domain:move` on Windows and linked project paths, now covered by Windows CI ([#23](https://github.com/mertbag96/laravel-domain-migrator/pull/23)).

### Added

- `domain:move` rewrites grouped imports. `use App\Models\{Post, User};` becomes `use App\Models\User;` plus a `use` line of its own for each moved class, keeping aliases, line breaks and `function`/`const` items. They are no longer listed under "Needs a look by hand".
- `domain:move` rewrites class names in the types of `@var`, `@param`, `@return` and `@see` docblock tags (and their `@phpstan-` and `@psalm-` forms). A name that would no longer resolve is written fully qualified. Descriptions, ordinary comments and other tags are left as they are.

### Changed

- `domain:plan` and `domain:move --verify` also find references in those docblock tags. They appear in the plan JSON with the new reference kind `docblock`, count towards `summary.referencing_files`, and files that mention a moved class only in a docblock are now updated by the move.

### Fixed

- When the project path differed from its real form (a Windows short name such as `RUNNER~1`, a different letter case on Windows, or a symbolic link such as `/var` on macOS), file paths stayed absolute instead of relative to the project. `domain:move` then failed with `mkdir(): No such file or directory` while writing its backup. Paths are now compared both as given and in their real form, and without regard to case on Windows.

## [0.7.0] - 2026-11-01

**`domain:move --verify`** ([#13](https://github.com/mertbag96/laravel-domain-migrator/pull/13)), Laravel Boost resources for AI coding agents ([#14](https://github.com/mertbag96/laravel-domain-migrator/pull/14)), and a Windows path fix ([#18](https://github.com/mertbag96/laravel-domain-migrator/pull/18)). Thanks [@mhmadahmd](https://github.com/mhmadahmd) for #13 and #18.

### Added

- `domain:move --verify`: after a real move, checks that the old files are gone, that every written PHP file parses, that the moved classes are part of the domain, that planning the domain again finds nothing left to move, and that no file still refers to an old class name. It exits with a failure and lists the problems otherwise, pointing to `domain:rollback` when a backup was written. It does nothing on `--dry-run`.
- [Laravel Boost](https://laravel.com/docs/boost) resources: package guidelines and a `domain-migrator` skill that teach AI coding agents the safe analyze, check, plan, move and rollback workflow. Run `php artisan boost:install` or `boost:update` in your app to pick them up.
- [JSON output reference](docs/json-output.md) for `domain:analyze`, `domain:check` and `domain:plan`.

### Fixed

- Absolute Windows paths (`C:\...`) in `boundaries.map`, `boundaries.baseline`, `paths` and `domain.reference_paths` were treated as relative to the project, so the domain map was reported as missing. They are now recognized as absolute.

## [0.6.0] - 2026-10-29

Safer **`domain:move`** with on-disk backups and **`domain:rollback`** ([#11](https://github.com/mertbag96/laravel-domain-migrator/pull/11)).

### Added

- **`domain:rollback`**: restores file contents from a **`domain:move`** backup (latest or by id, `--list`, `--dry-run`).
- Move backups written by default to **`.domain-migrator/backups/{id}/`** before each real move; **`domain:move --no-backup`** and **`move.backup`** config to opt out.
- Automatic restore from the snapshot if a move fails while writing files.

### Changed

- **`domain:move`** prints the backup path and a rollback command after a successful move.
- README: backups, rollback commands, and `.domain-migrator/` gitignore note.

## [0.5.0] - 2026-10-29

First **`domain:move`** release: an early executor for what `domain:plan` previews ([#8](https://github.com/mertbag96/laravel-domain-migrator/pull/8), thanks [@mhmadahmd](https://github.com/mhmadahmd)).

### Added

- `domain:move {Domain}`: moves a domain's classes to `app/Domain/{Name}` and rewrites namespaces, imports, fully qualified names, class names in strings, views and data files, then updates the domain map.
- `--dry-run` lists every file that would move or change without writing anything.
- `--force` moves even when the plan has breaking risks; blockers always stop the move.
- `--map` selects the domain map (default: `boundaries.map`, then `domain-map.json`).
- `PlanMigrationAction::executeWithScan()` for callers that already have a project scan (used by `domain:move`).

### Known limitations (0.5.0)

Treat **`domain:move` as early**. It is useful with **`domain:plan`**, git, and **`--dry-run`**, but it is not a full “safe production migration” yet.

- **Breaking risks stay yours.** The command does not fix polymorphic types, queued job payloads, database notifications, broadcast names, factory or policy discovery, and similar issues that `domain:plan` reports. Use `--force` only when you have a plan to handle those risks before deploy.
- **No rollback.** There is no built-in snapshot or undo. Commit (or branch) before you move; review the diff like any large refactor.
- **Domain map quality matters.** Suggested domains come from clustering. A domain can list classes that should not move together (for example app-wide exception handlers). Always read **`--dry-run`** output and trim or adjust the map before a real run.
- **Manual follow-up.** Grouped imports and class names in comments are reported for hand editing; not every reference shape is rewritten.

## [0.4.4] - 2026-10-29

Windows path handling for migration planning and analysis.

### Fixed

- Windows: `relativePath()` now normalizes backslashes, so scanned file paths are relative and the "File path does not match the namespace" check no longer flags every class ([#6](https://github.com/mertbag96/laravel-domain-migrator/issues/6), thanks [@mhmadahmd](https://github.com/mhmadahmd)).

### Added

- Regression test for backslash paths via `ProjectRelativePath` ([#7](https://github.com/mertbag96/laravel-domain-migrator/pull/7)).

## [0.4.3] - 2026-10-18

Documentation and repository polish ahead of public launch.

### Added

- [CONTRIBUTING.md](CONTRIBUTING.md), [SECURITY.md](SECURITY.md), and optional GitHub issue and pull request templates (no enforced commit or PR format).
- README **Real-world examples** for [Snipe-IT](https://github.com/grokability/snipe-it) and [Koel](https://github.com/koel/koel) with scale and readiness notes.
- `art/social-preview.png` (1280×640) for the GitHub repository social preview.

### Changed

- Refreshed README screenshots (`art/html-report.png`, `art/where-to-start.png`) from Snipe-IT on v0.4.2.

## [0.4.2] - 2026-10-18

Saved HTML and JSON reports now show which Laravel application they came from.

### Added

- HTML and JSON reports include the application name (`config('app.name')`) and project root path so a saved report file shows which app it belongs to.

## [0.4.1] - 2026-10-18

Analyze now ranks every suggested domain for extraction readiness, and the HTML report is rebuilt for domain-level planning.

### Added

- Move readiness in `domain:analyze`: each suggested domain is planned once from a single project scan. Console output lists **Where to start** (easiest domains first). JSON and HTML reports include status (`ready`, `needs_preparation`, `blocked`), risk counts and the same ordering as `domain:plan`.
- Redesigned self-contained HTML report: domain bubble graph with drill-down to classes, domain dependency matrix, detail panel (readiness, move targets, risks, depends on / used by), ranked **Where to start** list, light/dark/auto theme, hash links for shareable state, class search, labels toggle and PNG export.

### Changed

- `PlanMigrationAction` can plan all domains in one scan (`executeAll`), reused by readiness assessment.
- `ClassNameMatcher` uses a single generic FQCN pattern with a hash-set lookup (same matches as before).

## [0.4.0] - 2026-10-18

Migration planning: see what moving a domain would change and break, before changing anything.

### Added

- `domain:plan {domain}` command that lists where each class of a domain would move in `app/Domain/{Name}`, keeping its path below the domain, and which files refer to the moved classes. Targets and file paths follow the PSR-4 roots in `composer.json`. It exits with `0`, or `2` for an unknown domain, an invalid map or invalid configuration.
- Risk detection for the move, in three levels. Blockers: classes outside PSR-4, files at the wrong path, files with more than one class, existing and duplicate targets. Breaking: polymorphic types without a morph map (including Notifiable, Sanctum, Spatie and Auditing traits), queued payloads and the models they carry, database notifications, broadcast event names, factory and policy guessing, and listener, command, Livewire, Filament and Nova discovery. Review: class names in strings, Blade templates and JSON or YAML files. Risks the app already handles, such as morph map entries, `databaseType()`, `broadcastAs()`, `#[UseFactory]` and explicit registrations, are left out. Each risk comes with a fix written for the affected classes, such as the morph map entries to add or the line that loads the new commands directory in `bootstrap/app.php` or `app/Console/Kernel.php`.
- `--format=json` for `domain:plan`, with every move, risk and reference.
- `domain.reference_paths` configuration option: where `domain:plan` looks for references to moved classes.

### Removed

- The unused `domain.path` configuration option. The directory of a domain now follows from `domain.namespace` and the PSR-4 roots in `composer.json`.

## [0.3.2] - 2026-10-18

Boundary checks run in your Pest suite, from the same domain map as `domain:check` and PHPStan.

### Added

- Pest arch preset: `arch()->preset()->domains()` fails on the same boundary violations as `domain:check` and shows the same report. It is registered automatically on Pest 3 and newer, honors `domain-baseline.json`, and reads `config/domain-migrator.php` when the application is not booted.

## [0.3.1] - 2026-10-17

Boundary violations show up in PHPStan, next to the rest of your static analysis.

### Added

- PHPStan rule that reports the same boundary violations as `domain:check`, with the identifier `domainMigrator.boundary`. It is registered automatically with `phpstan/extension-installer`, reads `domain-map.json` and `domain-baseline.json`, and does nothing until the map exists. On PHPStan 2.3 and newer, editing the map or the baseline re-analyses the affected files.

## [0.3.0] - 2026-10-17

Boundary enforcement: once the team has reviewed the domain map, CI keeps the boundaries from getting worse.

### Added

- `domain:check` command that fails when a class depends on a domain that its own domain does not list in `depends_on`. It prints each violation with its file and line, and exits with `0` (no new violations), `1` (new violations) or `2` (invalid map, baseline or configuration).
- Baseline for existing violations: `domain:check --generate-baseline` writes `domain-baseline.json`, after which only new violations fail. Fixed baseline entries are reported.
- `--format=json` and `--format=github` for `domain:check`; the GitHub format shows violations inline on pull requests.
- `domain:analyze --update --map=...` places new and unassigned classes in an existing map without changing reviewed domains, rules or assignments.
- `boundaries.map` and `boundaries.baseline` configuration options.
- The scanner records the line of the first reference to each dependency.

### Changed

- Domain maps use schema 2: each domain has `depends_on` (pre-filled with today's domain-to-domain dependencies) and `namespaces`; `cohesion` and `pinned` stay in the analysis report only. Schema 1 maps are still read but not checked; `domain:analyze --update --map=domain-map.json` upgrades them, keeping every assignment and adding `depends_on` from today's dependencies.

## [0.2.1] - 2026-10-17

Clustering fixes found by running the analyzer on [Koel](https://github.com/koel/koel) and [Snipe-IT](https://github.com/grokability/snipe-it).

### Added

- `clustering.base_type_threshold` option: inheritance from classes with at least this many subclasses is ignored while grouping.
- Repository, query builder, validation rule and cast roles.

### Changed

- Domains are detected in two passes: shared classes are found first and then left out, so they no longer glue domains together.
- Eloquent models always stay in a domain and are never moved to the shared kernel.
- Base classes and traits that many classes extend no longer pull unrelated features into one domain. Hierarchies inside one feature namespace still stay together.
- Domains are named after a feature namespace nearly all of their classes share before falling back to models. Pivot models are not used as names, and names that only differ in plural form (`User` and `Users`) are not suggested twice.
- `app/Http/Kernel.php` and `app/Console/Kernel.php` are excluded by default, like service providers.
- The console lists the shared kernel as a count and its eight most used classes, with full names when short names collide.
- The HTML report generates a distinct color for every domain and spaces domains further apart.

### Fixed

- Classes in a `Models` namespace that do not extend Eloquent (label templates, builders, traits) are no longer reported as models.

## [0.2.0] - 2026-10-17

First public release.

### Added

- `domain:analyze` command with console, JSON (`--format=json`) and HTML (`--format=html`) reports, and `--output` to write them to a file.
- Self-contained HTML report with an interactive dependency graph colored by domain, a domain legend with cohesion, class details, search, and hot spot and skipped file tables. It works offline and loads no external assets.
- Domain suggestions based on deterministic Louvain community detection, with configurable resolution.
- Shared kernel detection for classes used by many domains (`clustering.shared_min_domains`).
- Domain hints to pin classes to named domains (`hints`).
- Domain names derived from the most connected model, and a cohesion score per domain.
- `--map` option to write the suggested domains to a reviewable `domain-map.json`, never overwritten without `--force`.
- Static scanner that collects relationships, inheritance, attribute bindings, listener handlers, type-hints, instantiations and imports for every class, without executing application code.
- Laravel role detection (model, controller, form request, resource, response, job, listener, ...) from base classes, namespaces and class names.
- Weighted dependency graph limited to application classes, with configurable weights.
- Coupling metrics per class (dependents, dependencies, instability) and a ranked list of hot spots.
- Unparsable files are reported instead of aborting the analysis.

[Unreleased]: https://github.com/mertbag96/laravel-domain-migrator/compare/v0.9.0...HEAD
[0.9.0]: https://github.com/mertbag96/laravel-domain-migrator/compare/v0.8.0...v0.9.0
[0.8.0]: https://github.com/mertbag96/laravel-domain-migrator/compare/v0.7.0...v0.8.0
[0.7.0]: https://github.com/mertbag96/laravel-domain-migrator/compare/v0.6.0...v0.7.0
[0.6.0]: https://github.com/mertbag96/laravel-domain-migrator/compare/v0.5.0...v0.6.0
[0.5.0]: https://github.com/mertbag96/laravel-domain-migrator/compare/v0.4.4...v0.5.0
[0.4.4]: https://github.com/mertbag96/laravel-domain-migrator/compare/v0.4.3...v0.4.4
[0.4.3]: https://github.com/mertbag96/laravel-domain-migrator/compare/v0.4.2...v0.4.3
[0.4.2]: https://github.com/mertbag96/laravel-domain-migrator/compare/v0.4.1...v0.4.2
[0.4.1]: https://github.com/mertbag96/laravel-domain-migrator/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/mertbag96/laravel-domain-migrator/compare/v0.3.2...v0.4.0
[0.3.2]: https://github.com/mertbag96/laravel-domain-migrator/compare/v0.3.1...v0.3.2
[0.3.1]: https://github.com/mertbag96/laravel-domain-migrator/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/mertbag96/laravel-domain-migrator/compare/v0.2.1...v0.3.0
[0.2.1]: https://github.com/mertbag96/laravel-domain-migrator/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/mertbag96/laravel-domain-migrator/releases/tag/v0.2.0
