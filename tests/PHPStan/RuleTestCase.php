<?php

declare(strict_types=1);

namespace MertBag\DomainMigrator\Tests\PHPStan;

use MertBag\DomainMigrator\PHPStan\DomainBoundaryRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase as PHPStanRuleTestCase;

/**
 * @extends PHPStanRuleTestCase<DomainBoundaryRule>
 */
abstract class RuleTestCase extends PHPStanRuleTestCase
{
    public string $mapPath = '';

    public ?string $baselinePath = null;

    /**
     * PHPStan's container reads cache files with `@`, which fails quietly while the cache is cold
     * (always on CI). PHPUnit ignores such suppressed warnings, but Pest's printer still reports
     * them. Drop only what `@` silenced and pass everything else on.
     *
     * PHPUnit lowers error_reporting() while a test runs, so the level of the error says nothing
     * here. As in PHPUnit's own handler, `@` is active when only the fatal levels are left.
     */
    protected function setUp(): void
    {
        $fatal = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR;

        $previous = set_error_handler(static function (int $errno, string $message, string $file, int $line) use (&$previous, $fatal): bool {
            if ((error_reporting() & ~$fatal) === 0) {
                return true;
            }

            return $previous !== null && (bool) $previous($errno, $message, $file, $line);
        });

        try {
            parent::setUp();
        } finally {
            restore_error_handler();
        }
    }

    protected function getRule(): Rule
    {
        return new DomainBoundaryRule($this->mapPath, $this->baselinePath);
    }
}
