<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Presentation\Presenters\Query_Error_Presenter;

final class Query_Error_Presenter_Test extends TestCase {
    public function test_every_case_has_a_message(): void {
        foreach ( Query_Error::cases() as $error ) {
            $this->assertNotSame( '', Query_Error_Presenter::message_for( $error ), $error->value );
        }
    }

    public function test_localise_details_maps_codes_and_passes_text_through(): void {
        $details           = new \stdClass();
        $details->msg      = Query_Error::MATCH_NOT_FOUND->value;
        $details->err_msgs = [ Query_Error::MATCH_NOT_FOUND->value, 'Plain text' ];
        Query_Error_Presenter::localise_details( $details );
        $this->assertSame( 'Match not found', $details->msg );
        $this->assertSame( [ 'Match not found', 'Plain text' ], $details->err_msgs );
    }
}
