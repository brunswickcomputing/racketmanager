<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Admin;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\Competition_Error;
use Racketmanager\Application\Finance\Finance_Error;

final class Admin_Flash_Error_Mapper_Test extends TestCase {
    public function test_finance_and_competition_error_values_do_not_overlap(): void {
        $finance_codes     = array_map( static fn( Finance_Error $error ): string => $error->value, Finance_Error::cases() );
        $competition_codes = array_map( static fn( Competition_Error $error ): string => $error->value, Competition_Error::cases() );

        self::assertSame( array(), array_intersect( $finance_codes, $competition_codes ) );
    }
}
