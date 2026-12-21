<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Unit\Domain\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Shared\Currency_Code;

final class Currency_Code_Test extends TestCase {
    public static function provide_cases(): array {
        return array(
            'empty'          => array( '', 'en_GB', 'GBP' ),
            'whitespace'     => array( '   ', 'en_GB', 'GBP' ),
            'generic symbol' => array( '¤', 'en_US', 'GBP' ),
            'en_GB EUR'      => array( 'EUR ', 'en_GB', 'GBP' ),
            'other EUR'      => array( 'EUR ', 'fr_FR', 'EUR' ),
            'GBP'            => array( 'GBP ', 'en_GB', 'GBP' ),
            'USD'            => array( 'USD ', 'en_US', 'USD' ),
        );
    }

    #[DataProvider( 'provide_cases' )]
    public function test_resolve( string $symbol, string $locale, string $expected ): void {
        self::assertSame( $expected, Currency_Code::resolve( $symbol, $locale ) );
    }
}
