<?php

declare(strict_types=1);

use MertBag\DomainMigrator\Migration\Laravel\BootstrapDiscovery;
use MertBag\DomainMigrator\Migration\Prepare\BootstrapEditor;

function bootstrapWith(string $calls): string
{
    return "<?php\n\nreturn Application::configure(basePath: dirname(__DIR__))\n{$calls}    ->create();\n";
}

it('fills in an empty or true withEvents() and keeps app/Listeners', function (string $call): void {
    $code = (new BootstrapEditor(new BootstrapDiscovery))->addEventPath(bootstrapWith("    ->{$call}\n"), 'app/Domain/Posts/Listeners');

    expect($code)->toContain("__DIR__.'/../app/Listeners', __DIR__.'/../app/Domain/Posts/Listeners']");
})->with(['withEvents()', 'withEvents(true)', 'withEvents(discover: true)']);

it('leaves disabled event discovery alone', function (): void {
    expect((new BootstrapEditor(new BootstrapDiscovery))->addEventPath(bootstrapWith("    ->withEvents(false)\n"), 'app/Domain/Posts/Listeners'))->toBeNull();
});

it('needs an Application::configure() chain', function (): void {
    expect((new BootstrapEditor(new BootstrapDiscovery))->addCommandPath("<?php\n\nreturn \$app;\n", 'app/Domain/Posts/Console/Commands'))->toBeNull();
});

it('reads discovery directories in every form', function (): void {
    $paths = (new BootstrapDiscovery)->read(bootstrapWith(<<<'PHP'
            ->withEvents(discover: [__DIR__.'/../app/Listeners', base_path('app/Domain/Posts/Listeners')])
            ->withCommands([app_path('Domain/Posts/Console/Commands'), App\Console\Commands\Report::class])

        PHP));

    expect($paths)->toBe([
        'events' => ['app/Listeners', 'app/Domain/Posts/Listeners'],
        'commands' => ['app/Domain/Posts/Console/Commands'],
    ])
        ->and(BootstrapDiscovery::covers($paths['commands'], 'app/Domain/Posts/Console/Commands/Reports'))->toBeTrue()
        ->and(BootstrapDiscovery::covers($paths['commands'], 'app/Domain/PostsArchive'))->toBeFalse();
});

it('keeps app/Listeners when the discover list is empty', function (): void {
    $code = (new BootstrapEditor(new BootstrapDiscovery))->addEventPath(bootstrapWith("    ->withEvents(discover: [])\n"), 'app/Domain/Posts/Listeners');

    expect($code)->toContain("->withEvents(discover: [__DIR__.'/../app/Listeners', __DIR__.'/../app/Domain/Posts/Listeners'])");
});
