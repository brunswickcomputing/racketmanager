<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Presentation\Presenters\Query_Error_Presenter;

final class Query_Error_Presenter_Test extends TestCase {
    public function test_every_case_maps_to_non_empty_text(): void {
        foreach ( Query_Error::cases() as $case ) {
            $text = Query_Error_Presenter::message( $case->value );
            $this->assertNotSame( '', $text );
            $this->assertNotSame( $case->value, $text );
        }
    }

    public function test_exact_text_and_passthrough(): void {
        $this->assertSame( 'Tournament not found', Query_Error_Presenter::message( 'tournament_not_found' ) );
        $this->assertSame( 'Season not found for competition', Query_Error_Presenter::message( 'season_not_found_for_competition' ) );
        $this->assertSame( 'Some legacy text', Query_Error_Presenter::message( 'Some legacy text' ) );
    }

    public function test_security_token_codes_map_to_full_sentences(): void {
        $this->assertSame( 'There was a problem with your request. Please try again or refresh the page', Query_Error_Presenter::message( 'request_problem' ) );
        $this->assertStringStartsWith( 'Sorry, the action could not be completed.', Query_Error_Presenter::message( 'action_link_expired' ) );
    }
}
