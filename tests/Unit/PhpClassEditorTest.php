<?php

declare(strict_types=1);

use MertBag\DomainMigrator\Migration\Prepare\PhpClassEditor;

it('adds an import in sorted order', function (): void {
    [$code, $name] = (new PhpClassEditor)->import(<<<'PHP'
        <?php

        namespace App\Models;

        use Illuminate\Database\Eloquent\Factories\HasFactory;
        use Illuminate\Database\Eloquent\Model;

        class Post extends Model {}
        PHP, 'Illuminate\Database\Eloquent\Attributes\UseFactory');

    expect($name)->toBe('UseFactory')
        ->and($code)->toContain("use Illuminate\\Database\\Eloquent\\Attributes\\UseFactory;\nuse Illuminate\\Database\\Eloquent\\Factories\\HasFactory;\nuse Illuminate\\Database\\Eloquent\\Model;");
});

it('adds the first import after the namespace', function (): void {
    [$code, $name] = (new PhpClassEditor)->import("<?php\n\nnamespace Database\\Factories;\n\nclass PostFactory {}\n", 'App\Models\Post');

    expect($name)->toBe('Post')
        ->and($code)->toBe("<?php\n\nnamespace Database\\Factories;\n\nuse App\\Models\\Post;\n\nclass PostFactory {}\n");
});

it('reuses an existing import or alias', function (): void {
    $code = "<?php\n\nnamespace Database\\Factories;\n\nuse App\\Models\\Post as BlogPost;\n\nclass PostFactory {}\n";

    expect((new PhpClassEditor)->import($code, 'App\Models\Post'))->toBe([$code, 'BlogPost']);
});

it('reuses a class imported in a group', function (): void {
    $code = "<?php\n\nnamespace Database\\Factories;\n\nuse App\\Models\\{Comment, Post};\n\nclass PostFactory {}\n";

    expect((new PhpClassEditor)->import($code, 'App\Models\Post'))->toBe([$code, 'Post']);
});

it('writes the fully qualified name when the short name is taken', function (string $code): void {
    expect((new PhpClassEditor)->import($code, 'App\Models\Post'))->toBe([$code, '\App\Models\Post']);
})->with([
    'by an import' => "<?php\n\nnamespace Database\\Factories;\n\nuse Legacy\\Post;\n\nclass PostFactory {}\n",
    'by a class of the file' => "<?php\n\nnamespace Database\\Factories;\n\nclass Post {}\n",
    'by a class of the namespace' => "<?php\n\nnamespace Database\\Factories;\n\nclass PostFactory { public function make(): Post {} }\n",
]);

it('uses the short name for a class of the same namespace', function (): void {
    $code = "<?php\n\nnamespace App\\Models;\n\nclass Post {}\n";

    expect((new PhpClassEditor)->import($code, 'App\Models\Comment'))->toBe([$code, 'Comment']);
});

it('adds an attribute above the class, after its docblock and before other attributes', function (): void {
    $code = (new PhpClassEditor)->addAttribute(<<<'PHP'
        <?php

        namespace App\Models;

        /**
         * A blog post.
         */
        #[ObservedBy(PostObserver::class)]
        final class Post extends Model {}
        PHP, 'App\Models\Post', 'UseFactory(PostFactory::class)');

    expect($code)->toContain(" */\n#[UseFactory(PostFactory::class)]\n#[ObservedBy(PostObserver::class)]\nfinal class Post");
});

it('adds a member at the top of the class body, keeping its indentation', function (): void {
    $code = (new PhpClassEditor)->addMember(<<<'PHP'
        <?php

        namespace Database\Factories;

        class PostFactory extends Factory
        {
          /** The definition. */
          public function definition(): array
          {
              return [];
          }
        }
        PHP, 'Database\Factories\PostFactory', 'protected $model = Post::class;');

    expect($code)->toContain("{\n  protected \$model = Post::class;\n\n  /** The definition. */\n  public function definition()");
});

it('adds a member to an empty class', function (): void {
    $code = (new PhpClassEditor)->addMember("<?php\n\nnamespace Database\\Factories;\n\nclass PostFactory extends Factory\n{\n}\n", 'Database\Factories\PostFactory', 'protected $model = Post::class;');

    expect($code)->toBe("<?php\n\nnamespace Database\\Factories;\n\nclass PostFactory extends Factory\n{\n    protected \$model = Post::class;\n}\n");
});

it('keeps Windows line endings', function (): void {
    $editor = new PhpClassEditor;
    [$code] = $editor->import("<?php\r\n\r\nnamespace App\\Models;\r\n\r\nuse Illuminate\\Database\\Eloquent\\Model;\r\n\r\nclass Post extends Model\r\n{\r\n}\r\n", 'Database\Factories\PostFactory');
    $code = (string) $editor->addAttribute($code, 'App\Models\Post', 'UseFactory(PostFactory::class)');

    expect($code)->toContain("use Database\\Factories\\PostFactory;\r\nuse Illuminate", "#[UseFactory(PostFactory::class)]\r\nclass Post")
        ->and(str_replace("\r\n", '', $code))->not->toContain("\n");
});

it('returns null for a class that is not in the code', function (): void {
    $editor = new PhpClassEditor;

    expect($editor->addAttribute("<?php\n\nclass Other {}\n", 'App\Models\Post', 'UseFactory(X::class)'))->toBeNull()
        ->and($editor->addMember("<?php\n\nclass Other {}\n", 'App\Models\Post', 'protected $x;'))->toBeNull();
});

it('appends a member after the last one, indenting each of its lines', function (): void {
    $code = (new PhpClassEditor)->appendMember(<<<'PHP'
        <?php

        class PostPublished
        {
            use Queueable;

            public function via(): array
            {
                return ['database'];
            }
        }
        PHP, 'PostPublished', "public function databaseType(): string\n{\n    return 'x';\n}");

    expect($code)->toEndWith(<<<'PHP'
                return ['database'];
            }

            public function databaseType(): string
            {
                return 'x';
            }
        }
        PHP);
});

it('adds a statement after the last one of a method', function (): void {
    $code = (new PhpClassEditor)->addStatement(<<<'PHP'
        <?php

        class AppServiceProvider
        {
            public function boot(): void
            {
                Model::shouldBeStrict();
                // Policies
            }
        }
        PHP, 'AppServiceProvider', 'boot', 'Gate::policy(Post::class, PostPolicy::class);');

    expect($code)->toContain("        Model::shouldBeStrict();\n        // Policies\n        Gate::policy(Post::class, PostPolicy::class);\n    }");
});

it('adds a statement to an empty method', function (): void {
    $code = (new PhpClassEditor)->addStatement("<?php\n\nclass AppServiceProvider\n{\n    public function boot(): void\n    {\n    }\n}\n", 'AppServiceProvider', 'boot', 'Gate::policy(A::class, B::class);');

    expect($code)->toBe("<?php\n\nclass AppServiceProvider\n{\n    public function boot(): void\n    {\n        Gate::policy(A::class, B::class);\n    }\n}\n");
});

it('returns null when the method is missing', function (): void {
    expect((new PhpClassEditor)->addStatement("<?php\n\nclass AppServiceProvider\n{\n}\n", 'AppServiceProvider', 'boot', 'x();'))->toBeNull();
});
