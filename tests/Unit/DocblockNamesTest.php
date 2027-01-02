<?php

declare(strict_types=1);

use MertBag\DomainMigrator\Migration\Scanning\DocblockNames;

function docblockNames(string $docblock): array
{
    return array_map(fn (array $name): string => $name[1], DocblockNames::in($docblock));
}

it('finds the class names in the type of each supported tag', function (string $docblock, array $expected): void {
    expect(docblockNames($docblock))->toBe($expected);
})->with([
    'var' => ['/** @var Post $post */', ['Post']],
    'param with description' => ["/**\n * @param  Post  \$post  The Post to publish\n */", ['Post']],
    'return' => ['/** @return \App\Models\Post */', ['\App\Models\Post']],
    'qualified' => ['/** @return Models\Post */', ['Models\Post']],
    'see with a method' => ['/** @see Post::publish() */', ['Post']],
    'nullable and union' => ['/** @param ?Post|User|null $author */', ['Post', 'User', 'null']],
    'generics with spaces' => ['/** @return Collection<int, Post> posts */', ['Collection', 'int', 'Post']],
    'class-string' => ['/** @param class-string<Post> $class */', ['Post']],
    'array shape keys are skipped' => ['/** @return array{post: Post, count: int} */', ['array', 'Post', 'int']],
    'phpstan and psalm forms' => ["/**\n * @phpstan-param Post \$post\n * @psalm-return User\n */", ['Post', 'User']],
    'variadic' => ['/** @param Post ...$posts */', ['Post']],
]);

it('leaves descriptions, links and other tags alone', function (string $docblock): void {
    expect(docblockNames($docblock))->toBe([]);
})->with([
    'plain text' => ['/** Publishes a Post for the User. */'],
    'link' => ['/** @see https://laravel.com/docs/Post */'],
    'other tags' => ["/**\n * @throws PostException\n * @property Post \$post\n * @method Post find()\n */"],
    'tag without a type' => ["/**\n * @return\n */"],
]);

it('returns the byte offset of each name', function (): void {
    $docblock = "/**\n * @param  Post  \$post\n */";

    [[$offset, $name]] = DocblockNames::in($docblock);

    expect(substr($docblock, $offset, strlen($name)))->toBe('Post');
});
