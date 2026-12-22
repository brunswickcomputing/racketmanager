<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters\Fixture;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\DTOs\Fixture_Leg_List_Read_Model;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Event_Test_Factory;

final class Fixture_Presenter_Leg_List_Test extends TestCase {
    use Fixture_Presenter_Test_Helpers;

    private function legs(): array {
        $competition = Competition_Test_Factory::create( id: 1, type: Competition_Type::LEAGUE );
        $event = Event_Test_Factory::league_event( 1, 'Mens A' );
        $legs  = array();
        foreach ( array( 1, 2 ) as $n ) {
            $fixture = $this->make_fixture( array( 'get_leg' => $n, 'get_match_day' => 4, 'get_final' => '', 'get_season' => '2026', 'get_date' => '2026-06-0' . $n . ' 18:00:00' ) );
            $legs[]  = $this->make_app_details_dto(
                $fixture,
                array(
                    'competition' => $competition,
                    'event'       => $event,
                    'home_team'   => $this->make_team_details( 'Home' ),
                    'away_team'   => $this->make_team_details( 'Away' ),
                    'link'        => 'https://x.test/match/a/2026/day4/home-vs-away/leg-' . $n . '/',
                )
            );
        }
        return $legs;
    }

    public function test_render_leg_list_builds_model_without_enum_fatal(): void {
        $captured = null;
        $renderer = $this->createStub( View_Renderer_Interface::class );
        $renderer->method( 'template_exists' )->willReturn( true );
        $renderer->method( 'render_to_string' )->willReturnCallback(
            static function ( string $template, object|array $vm ) use ( &$captured ) {
                $captured = array( $vm );
                return 'html';
            }
        );
        $out = $this->make_presenter( $renderer, null, array( 'date_format' => 'Y-m-d' ) )->render_leg_list( $this->legs(), 'result' );

        $this->assertSame( 'html', $out );
        $model = reset( $captured );
        $this->assertInstanceOf( Fixture_Leg_List_Read_Model::class, $model );
        $this->assertSame( 'Home', $model->home_team );
        $this->assertSame( 'Away', $model->away_team );
        $this->assertSame( 'Match Day 4', $model->heading );
        $this->assertStringStartsWith( '/leagues/', $model->event_url );
        $this->assertCount( 2, $model->legs );
        $this->assertSame( 'https://x.test/match/a/2026/day4/home-vs-away/leg-2/result/', $model->legs[1]['url'] );
        $this->assertSame( '2026-06-01', $model->legs[0]['date'] );
    }
}
