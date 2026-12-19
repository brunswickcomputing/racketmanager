<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Common\Query_Label;
use Racketmanager\Presentation\Presenters\Query_Label_Presenter;

final class Query_Label_Presenter_Test extends TestCase {
    public function test_every_case_maps_to_non_empty_text(): void {
        foreach ( Query_Label::cases() as $case ) {
            $text = Query_Label_Presenter::text( $case->value );
            $this->assertNotSame( '', $text );
            $this->assertNotSame( $case->value, $text );
        }
    }

    public function test_exact_text_and_passthrough(): void {
        $this->assertSame( 'Order of play', Query_Label_Presenter::text( 'order_of_play' ) );
        $this->assertSame( 'New team', Query_Label_Presenter::text( 'new_team' ) );
        $this->assertSame( 'Some team', Query_Label_Presenter::text( 'Some team' ) );
    }

    public function test_menu_maps_descriptions(): void {
        $menu = Query_Label_Presenter::menu( array( 'events' => array( 'name' => 'events', 'description' => 'events' ) ) );
        $this->assertSame( 'Events', $menu['events']['description'] );
        $this->assertSame( 'events', $menu['events']['name'] );
    }
}
