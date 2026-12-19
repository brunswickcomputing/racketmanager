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
}
