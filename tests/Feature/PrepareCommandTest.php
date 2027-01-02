<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;

beforeEach(function (): void {
    $this->project = blogCopy();

    config([
        'domain-migrator.base_path' => $this->project,
        'domain-migrator.paths' => ['app'],
        'domain-migrator.exclude' => ['app/Providers/*'],
        'domain-migrator.move.backup' => true,
        'domain-migrator.move.backup_path' => '.domain-migrator/backups',
    ]);

    $this->mapPath = $this->project.'/domain-map.json';

    file_put_contents($this->mapPath, json_encode([
        'schema' => 2,
        'domains' => array_map(fn ($domain): array => [
            'name' => $domain->name,
            'depends_on' => [],
            'classes' => $domain->classes,
        ], blogMap()->domains),
        'shared' => ['App\Http\Controllers\Controller'],
        'unassigned' => [],
    ]));
});

/**
 * @return array{int, string}
 */
function prepareOutput(array $arguments): array
{
    $exitCode = Artisan::call('domain:prepare', ['--map' => test()->mapPath, ...$arguments]);

    return [$exitCode, (string) preg_replace('/\s+/', ' ', Artisan::output())];
}

it('lists the factory fixes on a dry run without changing anything', function (): void {
    $model = (string) file_get_contents($this->project.'/app/Models/Post.php');
    $factory = (string) file_get_contents($this->project.'/database/factories/PostFactory.php');

    [$exitCode, $output] = prepareOutput(['domain' => 'Posts', '--dry-run' => true]);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain(
            'Posts: 4 fixes would be made',
            'app/Models/Post.php: add #[UseFactory(PostFactory::class)] to Post',
            'database/factories/PostFactory.php: add protected $model = Post::class; to PostFactory',
            'Dry run: nothing was changed.',
        )
        ->and((string) file_get_contents($this->project.'/app/Models/Post.php'))->toBe($model)
        ->and((string) file_get_contents($this->project.'/database/factories/PostFactory.php'))->toBe($factory)
        ->and($this->project.'/.domain-migrator/backups')->not->toBeDirectory();
});

it('links the model and its factory by class and writes a backup', function (): void {
    [$exitCode, $output] = prepareOutput(['domain' => 'Posts']);

    $model = (string) file_get_contents($this->project.'/app/Models/Post.php');
    $factory = (string) file_get_contents($this->project.'/database/factories/PostFactory.php');

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('Posts: 4 fixes made', 'Rollback: php artisan domain:rollback')
        ->and($model)->toContain(
            "use Database\\Factories\\PostFactory;\nuse Illuminate\\Database\\Eloquent\\Attributes\\UseFactory;\nuse Illuminate\\Database\\Eloquent\\Factories\\HasFactory;",
            "#[UseFactory(PostFactory::class)]\nclass Post extends Model",
        )
        ->and($factory)->toContain(
            "use App\\Models\\Post;\nuse Illuminate\\Database\\Eloquent\\Factories\\Factory;",
            "{\n    protected \$model = Post::class;\n\n    public function definition(): array",
        )
        ->and(glob($this->project.'/.domain-migrator/backups/*/manifest.json'))->toHaveCount(1);
});

it('leaves no factory risk for domain:plan, and domain:move keeps the link', function (): void {
    prepareOutput(['domain' => 'Posts']);

    Artisan::call('domain:plan', ['domain' => 'Posts', '--map' => $this->mapPath]);
    $plan = Artisan::output();

    Artisan::call('domain:move', ['domain' => 'Posts', '--map' => $this->mapPath, '--force' => true]);

    expect($plan)->not->toContain('Model factories')
        ->and((string) file_get_contents($this->project.'/database/factories/PostFactory.php'))->toContain('use App\Domain\Posts\Models\Post;')
        ->and((string) file_get_contents($this->project.'/app/Domain/Posts/Models/Post.php'))->toContain('use Database\Factories\PostFactory;', '#[UseFactory(PostFactory::class)]')
        ->and(glob($this->project.'/.domain-migrator/backups/*/manifest.json'))->toHaveCount(2);
});

it('is restored by domain:rollback', function (): void {
    $model = (string) file_get_contents($this->project.'/app/Models/Post.php');
    $factory = (string) file_get_contents($this->project.'/database/factories/PostFactory.php');

    prepareOutput(['domain' => 'Posts']);
    $exitCode = Artisan::call('domain:rollback');

    expect($exitCode)->toBe(0)
        ->and((string) file_get_contents($this->project.'/app/Models/Post.php'))->toBe($model)
        ->and((string) file_get_contents($this->project.'/database/factories/PostFactory.php'))->toBe($factory);
});

it('has nothing left to prepare the second time', function (): void {
    prepareOutput(['domain' => 'Posts']);

    [$exitCode, $output] = prepareOutput(['domain' => 'Posts']);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('Nothing to prepare in [Posts]')
        ->and(glob($this->project.'/.domain-migrator/backups/*/manifest.json'))->toHaveCount(1);
});

it('skips the backup with --no-backup', function (): void {
    [$exitCode, $output] = prepareOutput(['domain' => 'Posts', '--no-backup' => true]);

    expect($exitCode)->toBe(0)
        ->and($output)->not->toContain('Rollback:')
        ->and((string) file_get_contents($this->project.'/app/Models/Post.php'))->toContain('#[UseFactory(PostFactory::class)]')
        ->and($this->project.'/.domain-migrator/backups')->not->toBeDirectory();
});

it('only links the side that is missing', function (): void {
    file_put_contents($this->project.'/database/factories/PostFactory.php', <<<'PHP'
        <?php

        namespace Database\Factories;

        use App\Models\Post;
        use Illuminate\Database\Eloquent\Factories\Factory;

        class PostFactory extends Factory
        {
            protected $model = Post::class;

            public function definition(): array
            {
                return [];
            }
        }
        PHP);

    [$exitCode, $output] = prepareOutput(['domain' => 'Posts', '--dry-run' => true]);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('Posts: 3 fixes would be made', 'add #[UseFactory(PostFactory::class)] to Post')
        ->and($output)->not->toContain('protected $model');
});

it('refuses an unknown domain', function (): void {
    [$exitCode, $output] = prepareOutput(['domain' => 'Nope']);

    expect($exitCode)->not->toBe(0)->and($output)->toContain('not in the domain map');
});

it('pins the type of database notifications, and domain:move keeps it', function (): void {
    [$exitCode, $output] = prepareOutput(['domain' => 'Posts']);

    $notification = (string) file_get_contents($this->project.'/app/Notifications/PostPublished.php');

    Artisan::call('domain:plan', ['domain' => 'Posts', '--map' => $this->mapPath]);
    $plan = Artisan::output();

    Artisan::call('domain:move', ['domain' => 'Posts', '--map' => $this->mapPath, '--force' => true, '--verify' => true]);
    $moved = (string) file_get_contents($this->project.'/app/Domain/Posts/Notifications/PostPublished.php');

    expect($exitCode)->toBe(0)
        ->and($output)->toContain("app/Notifications/PostPublished.php: add databaseType() returning 'App\\Notifications\\PostPublished' to PostPublished")
        ->and($notification)->toContain(<<<'PHP'
                return ['database', 'mail'];
            }

            public function databaseType(object $notifiable): string
            {
                return 'App\Notifications\PostPublished';
            }
        }
        PHP)
        ->and($plan)->not->toContain('Database notifications')
        ->and($plan)->not->toContain('PostPublished.php:')
        ->and($moved)->toContain('namespace App\\Domain\\Posts\\Notifications;', "return 'App\\Notifications\\PostPublished';")
        ->and(Artisan::output())->not->toContain('still refers to App\Notifications\PostPublished');
});

it('pins the name of broadcast events, and domain:move keeps it', function (): void {
    [$exitCode, $output] = prepareOutput(['domain' => 'Posts']);

    $event = (string) file_get_contents($this->project.'/app/Events/PostWasPublished.php');

    Artisan::call('domain:plan', ['domain' => 'Posts', '--map' => $this->mapPath]);
    $plan = Artisan::output();

    Artisan::call('domain:move', ['domain' => 'Posts', '--map' => $this->mapPath, '--force' => true, '--verify' => true]);
    $moved = (string) file_get_contents($this->project.'/app/Domain/Posts/Events/PostWasPublished.php');

    expect($exitCode)->toBe(0)
        ->and($output)->toContain("app/Events/PostWasPublished.php: add broadcastAs() returning 'App\\Events\\PostWasPublished' to PostWasPublished")
        ->and($event)->toContain(<<<'PHP'
                return [new PrivateChannel('posts')];
            }

            public function broadcastAs(): string
            {
                return 'App\Events\PostWasPublished';
            }
        }
        PHP)
        ->and($plan)->not->toContain('Broadcast event names')
        ->and($moved)->toContain('namespace App\\Domain\\Posts\\Events;', "return 'App\\Events\\PostWasPublished';")
        ->and(Artisan::output())->not->toContain('still refers to App\Events\PostWasPublished');
});

it('registers a policy that Gate would no longer guess, and domain:move keeps it', function (): void {
    file_put_contents($this->mapPath, json_encode([
        'schema' => 2,
        'domains' => [
            ['name' => 'Posts', 'depends_on' => [], 'classes' => ['App\Policies\PostPolicy']],
        ],
        'shared' => [],
        'unassigned' => [],
    ]));

    [$exitCode, $output] = prepareOutput(['domain' => 'Posts']);
    $provider = (string) file_get_contents($this->project.'/app/Providers/AppServiceProvider.php');

    Artisan::call('domain:plan', ['domain' => 'Posts', '--map' => $this->mapPath]);
    $plan = Artisan::output();

    Artisan::call('domain:move', ['domain' => 'Posts', '--map' => $this->mapPath, '--force' => true]);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('app/Providers/AppServiceProvider.php: register Gate::policy(Post::class, PostPolicy::class); in AppServiceProvider::boot()')
        ->and($provider)->toBe(<<<'PHP'
            <?php

            namespace App\Providers;

            use App\Models\Post;
            use App\Policies\PostPolicy;
            use Illuminate\Support\Facades\Gate;
            use Illuminate\Support\ServiceProvider;

            class AppServiceProvider extends ServiceProvider
            {
                public function boot(): void
                {
                    Gate::policy(Post::class, PostPolicy::class);
                }
            }

            PHP)
        ->and($plan)->not->toContain('Policy discovery')
        ->and((string) file_get_contents($this->project.'/app/Providers/AppServiceProvider.php'))->toContain('use App\Domain\Posts\Policies\PostPolicy;', 'Gate::policy(Post::class, PostPolicy::class);');
});

it('lists a policy it cannot register by hand when there is no AppServiceProvider', function (): void {
    unlink($this->project.'/app/Providers/AppServiceProvider.php');
    file_put_contents($this->mapPath, json_encode([
        'schema' => 2,
        'domains' => [['name' => 'Posts', 'depends_on' => [], 'classes' => ['App\Policies\PostPolicy']]],
        'shared' => [],
        'unassigned' => [],
    ]));

    [$exitCode, $output] = prepareOutput(['domain' => 'Posts']);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('Needs a look by hand', 'app/Models/Post.php: register Gate::policy(Post::class, PostPolicy::class); in a service provider by hand', 'Nothing was changed.')
        ->and($this->project.'/.domain-migrator/backups')->not->toBeDirectory();
});
