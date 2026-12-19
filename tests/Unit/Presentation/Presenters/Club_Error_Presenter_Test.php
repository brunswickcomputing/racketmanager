<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Club\Club_Error;
use Racketmanager\Presentation\Presenters\Club_Error_Presenter;
use Racketmanager\Tests\Unit\Support\Asserts_Error_Mapping;

final class Club_Error_Presenter_Test extends TestCase {
    use Asserts_Error_Mapping;

    public function test_every_case_maps_to_text(): void {
        $this->assert_total_mapping( Club_Error::class, static fn( Club_Error $error ): string => Club_Error_Presenter::message_for( $error, array( 'display_name' => 'X' ) ) );
    }

    public function test_message_with_context_and_unknown_code(): void {
        $this->assertSame( 'Email address already used by Jane', Club_Error_Presenter::message( 'email_already_used', array( 'display_name' => 'Jane' ) ) );
        $this->assertSame( 'Unable to add club', Club_Error_Presenter::message( 'Unable to add club' ) );
    }
}
