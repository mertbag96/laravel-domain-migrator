<?php

declare(strict_types=1);

use MertBag\DomainMigrator\Data\MoveOptions;
use MertBag\DomainMigrator\Migration\Move\MoveSnapshotStore;

it('gives every backup its own id, even within the same second', function (): void {
    $project = blogCopy();
    $store = new MoveSnapshotStore;
    $options = new MoveOptions;

    $first = $store->write($project, $options, 'Posts', null, [], ['app/Models/Post.php'], ['app/Models/Post.php' => 'first']);
    $second = $store->write($project, $options, 'Posts', null, [], ['app/Models/Post.php'], ['app/Models/Post.php' => 'second']);

    expect($second->id)->not->toBe($first->id)
        ->and($store->originalContents($first, $options, 'app/Models/Post.php'))->toBe('first')
        ->and($store->originalContents($second, $options, 'app/Models/Post.php'))->toBe('second')
        ->and($store->list($project, $options))->toHaveCount(2)
        ->and($store->latest($project, $options)->id)->toBe($second->id);
});
