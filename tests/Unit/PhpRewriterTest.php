<?php

declare(strict_types=1);

use MertBag\DomainMigrator\Migration\Rewriting\PhpRewriter;
use PhpParser\Error;
use PhpParser\ParserFactory;

function rewriteCode(string $code, array $moves, array $known = [], ?string $newNamespace = null): string
{
    return (new PhpRewriter)->rewrite($code, 'app/File.php', $moves, array_fill_keys($known, true), $newNamespace)->code;
}

it('rewrites imports and fully qualified names', function (): void {
    $code = <<<'PHP'
    <?php

    namespace App\Http;

    use App\Models\Order;
    use App\Models\Order as Purchase;

    final class Thing
    {
        public function run(): string
        {
            return \App\Models\Order::class.Order::class.Purchase::class;
        }
    }
    PHP;

    $result = rewriteCode($code, ['App\Models\Order' => 'App\Domain\Orders\Models\Order']);

    expect($result)->toContain('use App\Domain\Orders\Models\Order;')
        ->and($result)->toContain('use App\Domain\Orders\Models\Order as Purchase;')
        ->and($result)->toContain('\App\Domain\Orders\Models\Order::class.Order::class.Purchase::class')
        ->and($result)->not->toContain('App\Models');
});

it('imports a moved class that was reached through the file namespace', function (): void {
    $code = <<<'PHP'
    <?php

    namespace App\Models;

    final class User
    {
        public function orders(): string
        {
            return Order::class;
        }
    }
    PHP;

    $result = rewriteCode($code, ['App\Models\Order' => 'App\Domain\Orders\Models\Order'], ['App\Models\Order', 'App\Models\User']);

    expect($result)->toContain("namespace App\Models;\n\nuse App\Domain\Orders\Models\Order;\n\nfinal class User");
});

it('imports what a moved file used to reach through its old namespace', function (): void {
    $code = <<<'PHP'
    <?php

    namespace App\Http\Controllers;

    use App\Domain\Orders\Models\Order;

    final class OrderController extends Controller
    {
        public function show(Order $order, \Exception $e): void {}
    }
    PHP;

    $result = rewriteCode($code, [], ['App\Http\Controllers\Controller'], 'App\Domain\Orders\Http\Controllers');

    expect($result)->toContain('namespace App\Domain\Orders\Http\Controllers;')
        ->and($result)->toContain("use App\Domain\Orders\Models\Order;\nuse App\Http\Controllers\Controller;");
});

it('keeps references to the file own namespace working when both move together', function (): void {
    $code = <<<'PHP'
    <?php

    namespace App\Models;

    final class Order
    {
        public function item(): string
        {
            return OrderItem::class.self::class;
        }
    }
    PHP;

    $moves = ['App\Models\Order' => 'App\Domain\Orders\Order', 'App\Models\OrderItem' => 'App\Domain\Orders\OrderItem'];
    $result = rewriteCode($code, $moves, ['App\Models\Order', 'App\Models\OrderItem'], 'App\Domain\Orders');

    expect($result)->toContain('namespace App\Domain\Orders;')
        ->and($result)->not->toContain('use ');
});

it('rewrites class names in strings with single and escaped backslashes', function (): void {
    $code = <<<'PHP'
    <?php

    return [
        'single' => 'App\Models\Order',
        'double' => "App\\Models\\Order",
        'other' => 'App\Models\OrderItem',
    ];
    PHP;

    $result = rewriteCode($code, ['App\Models\Order' => 'App\Domain\Orders\Models\Order']);

    expect($result)->toContain("'App\Domain\Orders\Models\Order'")
        ->and($result)->toContain('"App\\\\Domain\\\\Orders\\\\Models\\\\Order"')
        ->and($result)->toContain("'App\Models\OrderItem'");
});

it('rewrites a qualified name that goes through an imported namespace', function (): void {
    $code = <<<'PHP'
    <?php

    namespace App;

    use App\Http\Controllers\Restaurant;

    return [Restaurant\Kitchen::class, Restaurant\Table::class];
    PHP;

    $result = rewriteCode($code, ['App\Http\Controllers\Restaurant\Kitchen' => 'App\Domain\Shop\Http\Controllers\Restaurant\Kitchen']);

    expect($result)->toContain('[\App\Domain\Shop\Http\Controllers\Restaurant\Kitchen::class, Restaurant\Table::class]')
        ->and($result)->toContain('use App\Http\Controllers\Restaurant;');
});

it('splits a grouped import that contains a moved class', function (): void {
    $code = "<?php\n\nnamespace App;\n\nuse App\\Models\\{Order, User};\n\nreturn [Order::class, User::class];\n";

    $result = (new PhpRewriter)->rewrite($code, 'app/File.php', ['App\Models\Order' => 'App\Domain\Orders\Models\Order'], []);

    expect($result->code)->toBe("<?php\n\nnamespace App;\n\nuse App\\Models\\User;\nuse App\\Domain\\Orders\\Models\\Order;\n\nreturn [Order::class, User::class];\n")
        ->and($result->manual)->toBe([]);
});

it('keeps the rest of a grouped import grouped, with its aliases and line breaks', function (string $code, string $expected): void {
    $moves = ['App\Models\Order' => 'App\Domain\Orders\Models\Order', 'App\Models\Item' => 'App\Domain\Orders\Models\Item'];

    $result = rewriteCode($code, $moves);

    expect($result)->toBe($expected)
        ->and(fn () => (new ParserFactory)->createForHostVersion()->parse($result))->not->toThrow(Error::class);
})->with([
    'one line' => [
        "<?php\nuse App\\Models\\{Order as Purchase, User, Team as Group};\n",
        "<?php\nuse App\\Models\\{User, Team as Group};\nuse App\\Domain\\Orders\\Models\\Order as Purchase;\n",
    ],
    'multi line' => [
        "<?php\nuse App\\Models\\{\n    Order,\n    User,\n    Team,\n};\n",
        "<?php\nuse App\\Models\\{\n    User,\n    Team,\n};\nuse App\\Domain\\Orders\\Models\\Order;\n",
    ],
    'every class moves' => [
        "<?php\nuse App\\Models\\{Order, Item};\n",
        "<?php\nuse App\\Domain\\Orders\\Models\\Order;\nuse App\\Domain\\Orders\\Models\\Item;\n",
    ],
    'nested names' => [
        "<?php\nuse App\\{Models\\Order, Http\\Kernel};\n",
        "<?php\nuse App\\Http\\Kernel;\nuse App\\Domain\\Orders\\Models\\Order;\n",
    ],
    'functions and constants in the group' => [
        "<?php\nuse App\\{Models\\Order, function helper};\n",
        "<?php\nuse function App\\helper;\nuse App\\Domain\\Orders\\Models\\Order;\n",
    ],
    'several functions left' => [
        "<?php\nuse App\\{Models\\Order, function helper, const LIMIT};\n",
        "<?php\nuse App\\{function helper, const LIMIT};\nuse App\\Domain\\Orders\\Models\\Order;\n",
    ],
    'inside a braced namespace' => [
        "<?php\nnamespace App {\n    use App\\Models\\{Order, User};\n}\n",
        "<?php\nnamespace App {\n    use App\\Models\\User;\n    use App\\Domain\\Orders\\Models\\Order;\n}\n",
    ],
    'windows line endings' => [
        "<?php\r\nuse App\\Models\\{\r\n    Order,\r\n    User,\r\n    Team,\r\n};\r\n",
        "<?php\r\nuse App\\Models\\{\r\n    User,\r\n    Team,\r\n};\r\nuse App\\Domain\\Orders\\Models\\Order;\r\n",
    ],
]);

it('leaves a grouped import without moved classes untouched', function (): void {
    $code = "<?php\nuse App\\Models\\{\n    User,\n    Team\n};\n";

    expect(rewriteCode($code, ['App\Models\Order' => 'App\Domain\Orders\Models\Order']))->toBe($code);
});

it('rewrites class names in docblock types', function (): void {
    $code = <<<'PHP'
    <?php

    namespace App\Http;

    use App\Models\Order;
    use App\Models;

    final class Thing
    {
        /** @var \App\Models\Order|null */
        private $order;

        /**
         * Finds an Order, see \App\Models\Order in the description.
         *
         * @param  Order  $order  The Order to check
         * @param  Models\Order  $other
         * @return array<int, \App\Models\Order>
         *
         * @see \App\Models\Order::ship()
         * @throws \App\Models\Order
         */
        public function run($order, $other): array
        {
            /** @var \App\Models\Order $found */
            $found = $order;

            return [$found];
        }
    }
    PHP;

    $result = rewriteCode($code, ['App\Models\Order' => 'App\Domain\Orders\Models\Order']);

    expect($result)->toContain('/** @var \App\Domain\Orders\Models\Order|null */')
        ->and($result)->toContain('@param  Order  $order  The Order to check')
        ->and($result)->toContain('@param  \App\Domain\Orders\Models\Order  $other')
        ->and($result)->toContain('@return array<int, \App\Domain\Orders\Models\Order>')
        ->and($result)->toContain('@see \App\Domain\Orders\Models\Order::ship()')
        ->and($result)->toContain('/** @var \App\Domain\Orders\Models\Order $found */')
        ->and($result)->toContain('Finds an Order, see \App\Models\Order in the description.')
        ->and($result)->toContain('@throws \App\Models\Order');
});

it('qualifies docblock names that resolved through the old namespace', function (): void {
    $code = <<<'PHP'
    <?php

    namespace App\Models;

    final class User
    {
        /** @return Order|Team|int */
        public function latest() {}
    }
    PHP;

    $known = ['App\Models\Order', 'App\Models\Team', 'App\Models\User'];

    expect(rewriteCode($code, ['App\Models\Order' => 'App\Domain\Orders\Models\Order'], $known))
        ->toContain('/** @return \App\Domain\Orders\Models\Order|Team|int */');

    // The file moves: Order moves with it, Team stays behind.
    expect(rewriteCode($code, ['App\Models\Order' => 'App\Domain\Orders\Models\Order', 'App\Models\User' => 'App\Domain\Orders\Models\User'], $known, 'App\Domain\Orders\Models'))
        ->toContain('/** @return Order|\App\Models\Team|int */');
});

it('keeps the names that databaseType() and broadcastAs() return', function (): void {
    $code = <<<'PHP'
    <?php

    namespace App\Notifications;

    class OrderShipped
    {
        public function databaseType(object $notifiable): string
        {
            return 'App\Notifications\OrderShipped';
        }

        public function broadcastAs(): string
        {
            return 'App\Notifications\OrderShipped';
        }

        public function label(): string
        {
            return 'App\Notifications\OrderShipped';
        }
    }
    PHP;

    $result = rewriteCode($code, ['App\Notifications\OrderShipped' => 'App\Domain\Orders\Notifications\OrderShipped'], [], 'App\Domain\Orders\Notifications');

    expect(substr_count($result, "return 'App\Notifications\OrderShipped';"))->toBe(2)
        ->and($result)->toContain("return 'App\Domain\Orders\Notifications\OrderShipped';");
});

it('keeps the aliases of a morph map', function (): void {
    $code = <<<'PHP'
    <?php

    namespace App\Providers;

    use App\Models\Post;
    use Illuminate\Database\Eloquent\Relations\Relation;

    class AppServiceProvider
    {
        public function boot(): void
        {
            Relation::morphMap(['App\Models\Post' => Post::class]);
            $label = 'App\Models\Post';
        }
    }
    PHP;

    $result = rewriteCode($code, ['App\Models\Post' => 'App\Domain\Posts\Models\Post']);

    expect($result)->toContain("use App\Domain\Posts\Models\Post;", "Relation::morphMap(['App\Models\Post' => Post::class]);", "\$label = 'App\Domain\Posts\Models\Post';");
});
