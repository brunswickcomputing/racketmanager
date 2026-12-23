<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters\Fixture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\DTOs\Fixture_Status_Read_Model;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\DTO\Fixture\Fixture_Details_DTO;
use Racketmanager\Domain\DTO\Fixture\Fixture_Update_Response;
use Racketmanager\Domain\Enums\Fixture\Fixture_Update_Status;
use Racketmanager\Domain\Enums\Fixture_Reset_Status;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Status_Update_Request;
use Racketmanager\Presentation\Presenters\Fixture_Presenter;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;

/**
 * Unit tests for Fixture_Presenter status, message and alert mapping.
 */
class Fixture_Presenter_Status_Test extends TestCase {
    use Fixture_Presenter_Test_Helpers;

    private const int HOME = 10;
    private const int AWAY = 20;

    private Fixture_Presenter $presenter;

    protected function setUp(): void {
        parent::setUp();
        $this->presenter = $this->make_presenter();
    }

    // -------------------------------------------------------------------------
    // get_status_details
    // -------------------------------------------------------------------------

    #[DataProvider( 'status_details_provider' )]
    public function test_get_status_details( string $status, string $expected_status, array $expected_message, array $expected_class ): void {
        $details = $this->presenter->get_status_details( $status, self::HOME, self::AWAY );

        $this->assertSame( $expected_status, $details->status );
        $this->assertSame( $expected_message, $details->message );
        $this->assertSame( $expected_class, $details->class );
    }

    public static function status_details_provider(): array {
        $h = self::HOME;
        $a = self::AWAY;
        return [
            'walkover player1'  => [ 'walkover_player1', 'walkover_player1', [ $h => '', $a => 'Walkover' ], [ $h => 'winner', $a => 'loser' ] ],
            'walkover player2'  => [ 'walkover_player2', 'walkover_player2', [ $a => '', $h => 'Walkover' ], [ $a => 'winner', $h => 'loser' ] ],
            'walkover no ref'   => [ 'walkover', 'walkover', [ $h => '', $a => '' ], [ $h => '', $a => '' ] ],
            'retired player1'   => [ 'retired_player1', 'retired_player1', [ $a => '', $h => 'Retired' ], [ $a => 'winner', $h => 'loser' ] ],
            'retired player2'   => [ 'retired_player2', 'retired_player2', [ $h => '', $a => 'Retired' ], [ $h => 'winner', $a => 'loser' ] ],
            'retired no ref'    => [ 'retired', 'retired', [ $h => '', $a => '' ], [ $h => '', $a => '' ] ],
            'invalid player1'   => [ 'invalid_player1', 'invalid_player1', [ $a => '', $h => 'Invalid player' ], [ $a => 'winner', $h => 'loser' ] ],
            'invalid player2'   => [ 'invalid_player2', 'invalid_player2', [ $h => '', $a => 'Invalid player' ], [ $h => 'winner', $a => 'loser' ] ],
            'invalid both'      => [ 'invalid_players', 'invalid_players', [ $h => 'Invalid player', $a => 'Invalid player' ], [ $h => 'tie', $a => 'tie' ] ],
            'invalid no ref'    => [ 'invalid', 'invalid', [ $h => 'Invalid player', $a => 'Invalid player' ], [ $h => 'tie', $a => 'tie' ] ],
            'share'             => [ 'share', 'share', [ $h => 'Not played', $a => 'Not played' ], [ $h => 'tie', $a => 'tie' ] ],
            'cancelled'         => [ 'cancelled', 'cancelled', [ $h => 'Cancelled', $a => 'Cancelled' ], [ $h => 'tie', $a => 'tie' ] ],
            'abandoned'         => [ 'abandoned', 'abandoned', [ $h => 'Abandoned', $a => 'Abandoned' ], [ $h => '', $a => '' ] ],
            'none clears'       => [ 'none', '', [ $h => '', $a => '' ], [ $h => '', $a => '' ] ],
            'unknown'           => [ 'bogus_player1', 'bogus_player1', [ $h => '', $a => '' ], [ $h => '', $a => '' ] ],
            'empty'             => [ '', '', [ $h => '', $a => '' ], [ $h => '', $a => '' ] ],
        ];
    }

    // -------------------------------------------------------------------------
    // map_to_status_read_model
    // -------------------------------------------------------------------------

    public function test_map_to_status_read_model_builds_full_model(): void {
        $fixture = $this->make_fixture( [ 'get_id' => 99, 'get_home_team' => (string) self::HOME, 'get_away_team' => (string) self::AWAY ] );
        $request = new Fixture_Status_Update_Request( 99, 'walkover_player2', 'statusModal', 3 );

        $model = $this->presenter->map_to_status_read_model( $fixture, $request, 5 );

        $this->assertInstanceOf( Fixture_Status_Read_Model::class, $model );
        $this->assertSame(
            [
                'match_id'       => 99,
                'match_status'   => 'walkover_player2',
                'score_status'   => 'walkover_player2',
                'status_message' => [ self::AWAY => '', self::HOME => 'Walkover' ],
                'status_class'   => [ self::AWAY => 'winner', self::HOME => 'loser' ],
                'modal'          => 'statusModal',
                'num_rubbers'    => 5,
                'rubber_number'  => 3,
            ],
            $model->to_array()
        );
    }

    public function test_map_to_status_read_model_normalises_numeric_status(): void {
        $fixture = $this->make_fixture( [ 'get_id' => 99, 'get_home_team' => (string) self::HOME, 'get_away_team' => (string) self::AWAY ] );
        $request = new Fixture_Status_Update_Request( 99, '3', 'statusModal' );

        $model = $this->presenter->map_to_status_read_model( $fixture, $request );

        $this->assertSame( 'share', $model->match_status );
        $this->assertSame( [ self::HOME => 'Not played', self::AWAY => 'Not played' ], $model->status_message );
    }

    public function test_map_to_status_read_model_defaults_and_null_status(): void {
        $fixture = $this->make_fixture( [ 'get_id' => 7, 'get_home_team' => (string) self::HOME, 'get_away_team' => (string) self::AWAY ] );
        $request = new Fixture_Status_Update_Request( 7 );

        $model = $this->presenter->map_to_status_read_model( $fixture, $request );

        $this->assertSame( 7, $model->match_id );
        $this->assertSame( '', $model->match_status );
        $this->assertSame( [ self::HOME => '', self::AWAY => '' ], $model->status_message );
        $this->assertSame( [ self::HOME => '', self::AWAY => '' ], $model->status_class );
        $this->assertNull( $model->modal );
        $this->assertSame( 0, $model->num_rubbers );
        $this->assertNull( $model->rubber_number );
        $this->assertArrayNotHasKey( 'rubber_number', $model->to_array() );
    }

    // -------------------------------------------------------------------------
    // map_to_status_options
    // -------------------------------------------------------------------------

    #[DataProvider( 'resolved_status_provider' )]
    public function test_map_to_status_options_resolves_status_from_fixture( array $fixture_state, ?string $passed, ?string $expected ): void {
        $fixture = $this->make_fixture( $fixture_state );
        $dto     = $this->make_status_dto( $fixture, false, false );

        $result = $this->presenter->map_to_status_options( $dto, $passed, 'modalId' );

        $this->assertSame( $expected, $result['status'] );
        $this->assertSame( $dto, $result['dto'] );
        $this->assertSame( $fixture, $result['match'] );
        $this->assertSame( 'modalId', $result['modal'] );
    }

    public static function resolved_status_provider(): array {
        return [
            'walkover home'   => [ [ 'get_status' => 1, 'get_custom' => [ 'walkover' => 'home' ] ], null, 'walkover_player1' ],
            'walkover away'   => [ [ 'get_status' => 1, 'get_custom' => [ 'walkover' => 'away' ] ], '', 'walkover_player2' ],
            'retired home'    => [ [ 'get_status' => 2, 'get_custom' => [ 'retired' => 'home' ] ], null, 'retired_player1' ],
            'retired away'    => [ [ 'get_status' => 2, 'get_custom' => [ 'retired' => 'away' ] ], null, 'retired_player2' ],
            'shared'          => [ [ 'get_status' => 3 ], null, 'share' ],
            'nothing'         => [ [], null, null ],
            'explicit status' => [ [ 'get_status' => 1, 'get_custom' => [ 'walkover' => 'home' ] ], 'cancelled', 'cancelled' ],
        ];
    }

    public function test_map_to_status_options_player_entry_includes_retired_without_abandoned(): void {
        $dto = $this->make_status_dto( $this->make_fixture(), true, false, $this->make_team_details( 'Alice' ), $this->make_team_details( 'Bob' ) );

        $select = $this->presenter->map_to_status_options( $dto, 'share', null )['select'];

        $this->assertSame(
            [
                [ 'walkover_player2', 'Match not played - Alice did not show' ],
                [ 'walkover_player1', 'Match not played - Bob did not show' ],
                [ 'retired_player1', 'Retired - Alice' ],
                [ 'retired_player2', 'Retired - Bob' ],
                [ 'cancelled', 'Cancelled' ],
                [ 'share', 'Not played' ],
                [ 'none', 'Reset' ],
            ],
            $this->flatten_options( $select )
        );
    }

    public function test_map_to_status_options_team_entry_includes_abandoned_without_retired(): void {
        $dto = $this->make_status_dto( $this->make_fixture(), false, true, $this->make_team_details( 'Leigh A' ), $this->make_team_details( 'Westcliff B' ) );

        $select = $this->presenter->map_to_status_options( $dto, 'share', null )['select'];

        $this->assertSame(
            [
                [ 'walkover_player2', 'Match not played - Leigh A did not show' ],
                [ 'walkover_player1', 'Match not played - Westcliff B did not show' ],
                [ 'cancelled', 'Cancelled' ],
                [ 'share', 'Not played' ],
                [ 'abandoned', 'Abandoned' ],
                [ 'none', 'Reset' ],
            ],
            $this->flatten_options( $select )
        );
    }

    public function test_map_to_status_options_option_objects_mirror_value_in_select(): void {
        $dto = $this->make_status_dto( $this->make_fixture(), false, false, $this->make_team_details( 'H' ), $this->make_team_details( 'A' ) );

        foreach ( $this->presenter->map_to_status_options( $dto, 'share', null )['select'] as $option ) {
            $this->assertSame( $option->value, $option->select );
        }
    }

    public function test_map_to_status_options_falls_back_to_previous_fixture_titles(): void {
        $dto = $this->make_status_dto( $this->make_fixture(), false, false, null, null, 'Winner of M1', 'Winner of M2' );

        $select = $this->flatten_options( $this->presenter->map_to_status_options( $dto, 'share', null )['select'] );

        $this->assertSame( [ 'walkover_player2', 'Match not played - Winner of M1 did not show' ], $select[0] );
        $this->assertSame( [ 'walkover_player1', 'Match not played - Winner of M2 did not show' ], $select[1] );
    }

    public function test_map_to_status_options_falls_back_to_empty_names(): void {
        $dto = $this->make_status_dto( $this->make_fixture(), true, false );

        $select = $this->flatten_options( $this->presenter->map_to_status_options( $dto, 'share', null )['select'] );

        $this->assertSame( [ 'walkover_player2', 'Match not played -  did not show' ], $select[0] );
        $this->assertSame( [ 'retired_player2', 'Retired - ' ], $select[3] );
    }

    // -------------------------------------------------------------------------
    // map_to_rubber_status_options
    // -------------------------------------------------------------------------

    public function test_map_to_rubber_status_options_returns_full_option_set(): void {
        $fixture = $this->make_fixture();
        $dto     = $this->make_status_dto( $fixture, false, true, $this->make_team_details( 'Home XI' ), $this->make_team_details( 'Away XI' ) );
        $rubber  = (object) [ 'id' => 3 ];

        $result = $this->presenter->map_to_rubber_status_options( $dto, $rubber, 'abandoned', 'rubberModal' );

        $this->assertSame( $dto, $result['dto'] );
        $this->assertSame( $fixture, $result['match'] );
        $this->assertSame( 'abandoned', $result['status'] );
        $this->assertSame( 'rubberModal', $result['modal'] );
        $this->assertSame( $rubber, $result['rubber'] );
        $this->assertSame( 'Not played', $result['not_played'] );
        $this->assertSame(
            [
                [ 'walkover_player2', 'Match not played - Home XI did not show' ],
                [ 'walkover_player1', 'Match not played - Away XI did not show' ],
                [ 'retired_player1', 'Retired - Home XI' ],
                [ 'retired_player2', 'Retired - Away XI' ],
                [ 'abandoned', 'Abandoned' ],
                [ 'share', 'Not played' ],
                [ 'none', 'Reset' ],
                [ 'invalid_player1', 'Invalid player - Home XI' ],
                [ 'invalid_player2', 'Invalid player - Away XI' ],
                [ 'invalid_players', 'Invalid player on both teams' ],
            ],
            $this->flatten_options( $result['select'] )
        );
    }

    public function test_map_to_rubber_status_options_uses_previous_titles_and_null_status(): void {
        $dto = $this->make_status_dto( $this->make_fixture(), false, true, null, null, 'Prev H', null );

        $result = $this->presenter->map_to_rubber_status_options( $dto, (object) [], null, null );
        $select = $this->flatten_options( $result['select'] );

        $this->assertNull( $result['status'] );
        $this->assertNull( $result['modal'] );
        $this->assertSame( [ 'invalid_player1', 'Invalid player - Prev H' ], $select[7] );
        $this->assertSame( [ 'invalid_player2', 'Invalid player - ' ], $select[8] );
    }

    // -------------------------------------------------------------------------
    // Messages and alerts
    // -------------------------------------------------------------------------

    #[DataProvider( 'alert_provider' )]
    public function test_map_to_alert( string $message, string $type ): void {
        $this->assertSame( [ 'msg' => $message, 'class' => $type ], $this->presenter->map_to_alert( $message, $type ) );
    }

    public static function alert_provider(): array {
        return [
            'success' => [ 'Saved', 'success' ],
            'danger'  => [ 'Failed', 'danger' ],
            'empty'   => [ '', '' ],
        ];
    }

    #[DataProvider( 'update_message_provider' )]
    public function test_get_update_message( array $outcomes, string $expected ): void {
        $this->assertSame( $expected, $this->presenter->get_update_message( new Fixture_Update_Response( $outcomes ) ) );
    }

    public static function update_message_provider(): array {
        return [
            'progressed'             => [ [ Fixture_Update_Status::PROGRESSED ], 'Result saved and draw updated' ],
            'progressed wins table'  => [ [ Fixture_Update_Status::TABLE_UPDATED, Fixture_Update_Status::PROGRESSED ], 'Result saved and draw updated' ],
            'table updated'          => [ [ Fixture_Update_Status::TABLE_UPDATED ], 'Result saved and league table updated' ],
            'no outcomes'            => [ [], 'Result saved' ],
        ];
    }

    #[DataProvider( 'reset_message_provider' )]
    public function test_get_reset_message( Fixture_Reset_Status $status, string $expected ): void {
        $this->assertSame( $expected, $this->presenter->get_reset_message( $status ) );
    }

    public static function reset_message_provider(): array {
        return [
            'division reset' => [ Fixture_Reset_Status::SUCCESS_DIVISION_RESET, 'Fixture result reset' ],
            'knockout reset' => [ Fixture_Reset_Status::SUCCESS_KNOCKOUT_RESET, 'Knockout result and progression reset' ],
            'not found'      => [ Fixture_Reset_Status::ERROR_NOT_FOUND, 'Fixture not found' ],
        ];
    }

    public function test_reset_message_provider_covers_every_enum_case(): void {
        $this->assertCount( count( Fixture_Reset_Status::cases() ), self::reset_message_provider() );
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function make_status_dto(
        Fixture $fixture,
        bool $player_entry,
        bool $team_entry,
        mixed $home = null,
        mixed $away = null,
        ?string $prev_home = null,
        ?string $prev_away = null
    ): Fixture_Details_DTO {
        $competition = Competition_Test_Factory::create();
        $competition->set_is_player_entry( $player_entry );
        $competition->set_is_team_entry( $team_entry );

        return new Fixture_Details_DTO(
            $fixture,
            $this->createStub( League::class ),
            $this->createStub( Event::class ),
            $competition,
            $home,
            $away,
            $prev_home,
            $prev_away
        );
    }

    /**
     * @param list<object> $select
     * @return list<array{0: string, 1: string}>
     */
    private function flatten_options( array $select ): array {
        return array_map( static fn( object $o ): array => [ $o->value, $o->desc ], $select );
    }

    #[DataProvider( 'stored_status_provider' )]
    public function test_detail_read_model_status_from_stored( int $code, ?array $custom, ?int $winner_id, ?string $expected ): void {
        $rubber  = (object) [ 'id' => 1, 'type' => 'MD', 'rubber_number' => 1, 'winner_id' => $winner_id, 'status' => $code, 'custom' => $custom, 'players' => [], 'sets' => [] ];
        $fixture = $this->make_fixture(
            [
                'get_id'        => 123,
                'get_home_team' => '1',
                'get_away_team' => '2',
                'get_status'    => $code,
                'get_custom'    => $custom,
                'get_winner_id' => $winner_id,
            ]
        );
        $dto     = $this->make_app_details_dto(
            $fixture,
            [
                'event'       => \Racketmanager\Tests\Helpers\Event_Test_Factory::create( name: 'Event', num_sets: 3 ),
                'competition' => Competition_Test_Factory::create( type: \Racketmanager\Domain\Competition\Competition_Type::LEAGUE ),
                'rubbers'     => array( $rubber ),
            ]
        );

        $model = $this->presenter->map_to_detail_read_model( $dto, false, true );

        $this->assertSame( $expected, $model->rubbers[0]['status_key'] );
        $this->assertSame( $expected, $model->match_status );
        $round_trip = \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( $model->rubbers[0]['status_key'] );
        $this->assertSame( $expected, $round_trip->to_form_value() );
    }

    public static function stored_status_provider(): array {
        return [
            'share no custom'             => [ 3, null, null, 'share' ],
            'walkover home'               => [ 1, array( 'walkover' => 'home' ), 1, 'walkover_player1' ],
            'walkover away'               => [ 1, array( 'walkover' => 'away' ), 2, 'walkover_player2' ],
            'retired home'                => [ 2, array( 'retired' => 'home' ), 2, 'retired_player1' ],
            'retired away'                => [ 2, array( 'retired' => 'away' ), 1, 'retired_player2' ],
            'explicit side beats winner'  => [ 1, array( 'walkover' => 'home' ), 2, 'walkover_player1' ],
            'legacy walkover home winner' => [ 1, array(), 1, 'walkover_player1' ],
            'legacy walkover away winner' => [ 1, null, 2, 'walkover_player2' ],
            'legacy retired home winner'  => [ 2, array(), 1, 'retired_player2' ],
            'legacy retired away winner'  => [ 2, array(), 2, 'retired_player1' ],
            'legacy walkover no winner'   => [ 1, array(), null, 'walkover' ],
            'legacy retired no winner'    => [ 2, array(), null, 'retired' ],
            'complete'                    => [ 0, array(), null, null ],
        ];
    }
}
