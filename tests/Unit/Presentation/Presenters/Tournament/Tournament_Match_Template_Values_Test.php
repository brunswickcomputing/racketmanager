<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters\Tournament;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\DTO\Fixture\Fixture_Details_DTO;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture_Result_Status;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Tests\Helpers\Fixture_Test_Factory;
use Racketmanager\Tests\Helpers\League_Test_Factory;

/**
 * Match-tournament.php reads every value from $vm (built from these vars), never from $vars fallbacks.
 */
final class Tournament_Match_Template_Values_Test extends TestCase {

    public function test_match_data_exposes_league_display_name_and_template_keys(): void {
        $vars = ( new Tournament_Presenter() )->present_tournament_match_data( null, null, null );

        $this->assertArrayHasKey( 'league_display_name', $vars );
        $this->assertSame( '', $vars['league_display_name'] );
        foreach ( [ 'fixture_details', 'tournament_link', 'back_url', 'player_urls', 'tournament_head', 'image', 'match_status' ] as $key ) {
            $this->assertArrayHasKey( $key, $vars );
        }
    }

    #[DataProvider( 'tournament_match_status_provider' )]
    public function test_present_tournament_match_data_status_from_stored( int $code, array $custom, ?int $winner_id, ?string $expected ): void {
        $fixture = Fixture_Test_Factory::create(
            id: 501,
            home_team: '10',
            away_team: '20',
            winner_id: $winner_id,
            status: $code,
            custom: $custom,
        );

        $event = new Event();
        $event->set_name( 'Singles Event' );
        $league = League_Test_Factory::create( event: $event );

        $home = new Team();
        $home->set_id( 10 );
        $away = new Team();
        $away->set_id( 20 );

        $details = new Fixture_Details_DTO(
            fixture: $fixture,
            league: $league,
            event: $event,
            competition: $this->createStub( Competition::class ),
            home_team: new Team_Details_DTO( $home ),
            away_team: new Team_Details_DTO( $away ),
        );

        $vars = ( new Tournament_Presenter() )->present_tournament_match_data( null, $details, null );

        $this->assertSame( $expected, $vars['match_status'] );
        $this->assertSame( $expected, Fixture_Result_Status::from_form_value( $vars['match_status'] )->to_form_value() );
    }

    public static function tournament_match_status_provider(): array {
        return [
            'share no custom winner 0'             => [ 3, array(), 0, 'share' ],
            'share no custom winner -1'            => [ 3, array(), -1, 'share' ],
            'walkover home'                        => [ 1, array( 'walkover' => 'home' ), 10, 'walkover_player1' ],
            'walkover away'                        => [ 1, array( 'walkover' => 'away' ), 20, 'walkover_player2' ],
            'retired home'                         => [ 2, array( 'retired' => 'home' ), 20, 'retired_player1' ],
            'retired away'                         => [ 2, array( 'retired' => 'away' ), 10, 'retired_player2' ],
            'legacy walkover home winner'          => [ 1, array(), 10, 'walkover_player1' ],
            'legacy retired away winner'           => [ 2, array(), 20, 'retired_player1' ],
            'legacy walkover unknown winner'       => [ 1, array(), 99, 'walkover' ],
            'explicit side beats winner'           => [ 1, array( 'walkover' => 'home' ), 20, 'walkover_player1' ],
        ];
    }
}
