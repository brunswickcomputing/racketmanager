<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\Competition_Error;
use Racketmanager\Presentation\Presenters\Competition_Error_Presenter;

final class Competition_Error_Presenter_Test extends TestCase {
    public function test_every_case_has_a_non_empty_message(): void {
        foreach ( Competition_Error::cases() as $error ) {
            $this->assertNotSame( '', Competition_Error_Presenter::message_for( $error ), $error->name );
            $this->assertSame( Competition_Error_Presenter::message_for( $error ), Competition_Error_Presenter::message( $error->value ) );
        }
    }

    public function test_unknown_code_is_returned_unchanged(): void {
        $this->assertSame( 'nope', Competition_Error_Presenter::message( 'nope' ) );
    }
}
