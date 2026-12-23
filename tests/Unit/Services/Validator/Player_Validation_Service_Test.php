<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Validator;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Domain\Fixture\Player_Selection_Result;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Player\Player_Factory;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Validator\Player_Details_Validator;
use Racketmanager\Services\Validator\Player_Validation_Service;
use Racketmanager\Domain\DTO\Club\Club_Player_DTO;
use Racketmanager\Domain\Result\Results_Checker;
use Racketmanager\Domain\Club\Club_Player;
use stdClass;

#[AllowMockObjectsWithoutExpectations]
class Player_Validation_Service_Test extends TestCase {
    private $registration_service;
    private $results_checker_repository;
    private $fixture_repository;
    private $player_repository;
    private $service;

    protected function setUp(): void {
        parent::setUp();
        $this->registration_service       = $this->createMock( Registration_Service::class );
        $this->results_checker_repository = $this->createMock( Results_Checker_Repository_Interface::class );
        $this->fixture_repository         = $this->createMock( Fixture_Repository_Interface::class );
        $this->player_repository          = $this->createMock( Player_Repository_Interface::class );
        $this->service                    = new Player_Validation_Service(
            $this->registration_service,
            $this->results_checker_repository,
            $this->fixture_repository,
            $this->player_repository,
            new Player_Details_Validator( $this->player_repository )
        );
    }

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_players'] );
        parent::tearDown();
    }

    public function test_apply_dummy_players_for_share(): void {
        $dummy_players = [
            'home' => [
                'share' => [
                    'male' => $this->club_player( 101 ),
                    'female' => $this->club_player( 102 ),
                ],
            ],
            'away' => [
                'share' => [
                    'male' => $this->club_player( 201 ),
                    'female' => $this->club_player( 202 ),
                ],
            ],
        ];

        $players = [
            'home' => [ '1' => 0, '2' => 0 ],
            'away' => [ '1' => 0, '2' => 0 ],
        ];

        // Test MD
        $result = $this->service->apply_dummy_players( 'MD', \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( 'share' ), $players, $dummy_players );
        $this->assertEquals( 101, $result['home']['1'] );
        $this->assertEquals( 101, $result['home']['2'] );
        $this->assertEquals( 201, $result['away']['1'] );
        $this->assertEquals( 201, $result['away']['2'] );

        // Test WD
        $result = $this->service->apply_dummy_players( 'WD', \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( 'share' ), $players, $dummy_players );
        $this->assertEquals( 102, $result['home']['1'] );
        $this->assertEquals( 202, $result['away']['1'] );

        // Test XD
        $result = $this->service->apply_dummy_players( 'XD', \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( 'share' ), $players, $dummy_players );
        $this->assertEquals( 101, $result['home']['1'] );
        $this->assertEquals( 102, $result['home']['2'] );
        $this->assertEquals( 201, $result['away']['1'] );
        $this->assertEquals( 202, $result['away']['2'] );
    }

    public function test_apply_dummy_players_for_walkover_player1(): void {
        $dummy_players = [
            'home' => [
                'walkover' => [
                    'male' => $this->club_player( 101 ),
                    'female' => $this->club_player( 102 ),
                ],
            ],
            'away' => [
                'noplayer' => [
                    'male' => $this->club_player( 201 ),
                    'female' => $this->club_player( 202 ),
                ],
            ],
        ];

        $players = [
            'home' => [ '1' => 0, '2' => 0 ],
            'away' => [ '1' => 0, '2' => 0 ],
        ];

        // MD
        $result = $this->service->apply_dummy_players( 'MD', \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( 'walkover_player1' ), $players, $dummy_players );
        $this->assertEquals( 101, $result['home']['1'] );
        $this->assertEquals( 101, $result['home']['2'] );
        $this->assertEquals( 201, $result['away']['1'] );
        $this->assertEquals( 201, $result['away']['2'] );

        // WD
        $result = $this->service->apply_dummy_players( 'WD', \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( 'walkover_player1' ), $players, $dummy_players );
        $this->assertEquals( 102, $result['home']['1'] );
        $this->assertEquals( 102, $result['home']['2'] );
        $this->assertEquals( 202, $result['away']['1'] );
        $this->assertEquals( 202, $result['away']['2'] );

        // XD
        $result = $this->service->apply_dummy_players( 'XD', \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( 'walkover_player1' ), $players, $dummy_players );
        $this->assertEquals( 101, $result['home']['1'] );
        $this->assertEquals( 102, $result['home']['2'] );
        $this->assertEquals( 201, $result['away']['1'] );
        $this->assertEquals( 202, $result['away']['2'] );

        // Partial filling
        $players_partial = [
            'home' => [ '1' => 5, '2' => 0 ],
            'away' => [ '1' => 0, '2' => 0 ],
        ];
        $result = $this->service->apply_dummy_players( 'MD', \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( 'walkover_player1' ), $players_partial, $dummy_players );
        $this->assertEquals( 5, $result['home']['1'] );
        $this->assertEquals( 101, $result['home']['2'] );
    }

    public function test_apply_dummy_players_for_walkover_player2(): void {
        $dummy_players = [
            'home' => [
                'noplayer' => [
                    'male' => $this->club_player( 101 ),
                    'female' => $this->club_player( 102 ),
                ],
            ],
            'away' => [
                'walkover' => [
                    'male' => $this->club_player( 201 ),
                    'female' => $this->club_player( 202 ),
                ],
            ],
        ];

        $players = [
            'home' => [ '1' => 0, '2' => 0 ],
            'away' => [ '1' => 0, '2' => 0 ],
        ];

        // MD
        $result = $this->service->apply_dummy_players( 'MD', \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( 'walkover_player2' ), $players, $dummy_players );
        $this->assertEquals( 101, $result['home']['1'] );
        $this->assertEquals( 101, $result['home']['2'] );
        $this->assertEquals( 201, $result['away']['1'] );
        $this->assertEquals( 201, $result['away']['2'] );

        // WD
        $result = $this->service->apply_dummy_players( 'WD', \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( 'walkover_player2' ), $players, $dummy_players );
        $this->assertEquals( 102, $result['home']['1'] );
        $this->assertEquals( 102, $result['home']['2'] );
        $this->assertEquals( 202, $result['away']['1'] );
        $this->assertEquals( 202, $result['away']['2'] );

        // XD
        $result = $this->service->apply_dummy_players( 'XD', \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( 'walkover_player2' ), $players, $dummy_players );
        $this->assertEquals( 101, $result['home']['1'] );
        $this->assertEquals( 102, $result['home']['2'] );
        $this->assertEquals( 201, $result['away']['1'] );
        $this->assertEquals( 202, $result['away']['2'] );

        // Partial filling
        $players_partial = [
            'home' => [ '1' => 0, '2' => 0 ],
            'away' => [ '1' => 6, '2' => 0 ],
        ];
        $result = $this->service->apply_dummy_players( 'MD', \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( 'walkover_player2' ), $players_partial, $dummy_players );
        $this->assertEquals( 6, $result['away']['1'] );
        $this->assertEquals( 201, $result['away']['2'] );
    }

    public function test_apply_dummy_players_unknown_match_type(): void {
        $dummy_players = [
            'home' => [
                'share' => [
                    'unknown' => $this->club_player( 999 ),
                ],
            ],
            'away' => [
                'share' => [
                    'unknown' => $this->club_player( 888 ),
                ],
            ],
        ];

        $players = [
            'home' => [ '1' => 0, '2' => 0 ],
            'away' => [ '1' => 0, '2' => 0 ],
        ];

        $result = $this->service->apply_dummy_players( 'UNKNOWN', \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( 'share' ), $players, $dummy_players );
        $this->assertEquals( 999, $result['home']['1'] );
        $this->assertEquals( 999, $result['home']['2'] );
        $this->assertEquals( 888, $result['away']['1'] );
        $this->assertEquals( 888, $result['away']['2'] );
    }

    public function test_run_fixture_checks_deletes_old_checks(): void {
        $fixture = $this->createMock( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 123 );
        $league = $this->createMock( League::class );

        $this->results_checker_repository->expects( $this->once() )
            ->method( 'delete_by_fixture_id' )
            ->with( 123 );

        $this->service->run_fixture_checks( $fixture, $league, [] );
    }

    public function test_run_rubber_player_checks_wtn_order_violation(): void {
        $fixture_data = new stdClass();
        $fixture_data->id = 123;
        $fixture_data->league_id = 456;
        $fixture_data->home_team = 1000;
        $fixture_data->away_team = 2000;
        $fixture_data->season = '2026';
        $fixture = Fixture_Factory::from_object( $fixture_data );

        $league = $this->createMock( League::class );
        $event = $this->getMockBuilder( Event::class )->disableOriginalConstructor()->onlyMethods( array( 'get_season_by_name', 'get_type' ) )->getMock();
        $competition = Competition_Test_Factory::create( id: 1, type: Competition_Type::LEAGUE, seasons: [ '2026' => [] ] );
        $competition->set_rules( [ 'wtn_check' => true ] );
        $event->set_competition( $competition );
        League_Test_Factory::set_property( $league, 'event', $event );
        $league->method( 'get_id' )->willReturn( 456 );

        $player1 = $this->getMockBuilder( Club_Player_DTO::class )
                        ->disableOriginalConstructor()
                        ->getMock();
        $player1->id = 5;
        $player1->wtn = [ 'S' => 25.0 ];
        $player1->registration_id = 500;

        $player2 = $this->getMockBuilder( Club_Player_DTO::class )
                        ->disableOriginalConstructor()
                        ->getMock();
        $player2->id = 6;
        $player2->wtn = [ 'S' => 20.0 ];
        $player2->registration_id = 600;

        $options = [ 'checks' => [ 'wtn_check' => true ] ];

        $event->method( 'get_season_by_name' )->willReturn( [] );
        $event->method( 'get_type' )->willReturn( 'LS' ); // League Singles

        // Setup WTN for first rubber (25.0)
        $this->registration_service->expects( $this->exactly( 2 ) )
            ->method( 'get_registration' )
            ->willReturnMap(
                [
                    [ 5, $player1 ],
                    [ 6, $player2 ],
                ]
            );

        $rubber_update1 = [
            'id' => 10,
            'rubber_number' => 1,
            'players' => [ 'home' => [ '1' => 5 ], 'away' => [] ],
        ];

        $rubber_update2 = [
            'id' => 11,
            'rubber_number' => 2,
            'players' => [ 'home' => [ '1' => 6 ], 'away' => [] ],
        ];

        $this->results_checker_repository->expects( $this->once() )
            ->method( 'save' )
            ->with(
                $this->callback(
                    function ( $check ) {
                        return 123 === $check->match_id &&
                          6 === $check->player_id &&
                          strpos( $check->description, 'Players out of order' ) !== false;
                    }
                )
            );

        $this->service->run_fixture_checks( $fixture, $league, [ $rubber_update1, $rubber_update2 ], $options );
    }

    public function test_age_limit_check_violation(): void {
        $fixture_data = new stdClass();
        $fixture_data->id = 123;
        $fixture_data->league_id = 456;
        $fixture_data->home_team = 1000;
        $fixture_data->season = '2026';
        $fixture = Fixture_Factory::from_object( $fixture_data );

        $league = $this->createMock( League::class );
        $event = new Event();
        $competition = Competition_Test_Factory::create( id: 1, type: Competition_Type::LEAGUE, seasons: [ '2026' => [] ] );
        $competition->set_rules( [ 'ageLimitCheck' => true ] );
        $event->set_competition( $competition );
        League_Test_Factory::set_property( $league, 'event', $event );
        $event->set_age_limit( '45' ); // Over 45s
        $event->set_age_offset( '0' );
        $options = [ 'checks' => [ 'ageLimitCheck' => true ] ];

        $player = (object) [
            'id' => 5,
            'age' => 40,
            'gender' => 'M',
            'year_of_birth' => 1986,
            'wtn' => [ 'S' => 20.0 ],
        ];
        $rubber = [
            'id' => 10,
            'players' => [ 'home' => [ '1' => $player ], 'away' => [] ],
        ];

        // We expect a save call because 40 < 45 with exact description
        $this->results_checker_repository->expects( $this->once() )
            ->method( 'save' )
            ->with(
                $this->callback(
                    function ( $check ) {
                        return 5 === $check->player_id && 'player age (40) less than event age limit (45)' === $check->description;
                    }
                )
            );

        $this->service->run_fixture_checks( $fixture, $league, [ $rubber ], $options );
    }

    public function test_age_limit_check_junior_violation_exact_message(): void {
        $fixture_data            = new stdClass();
        $fixture_data->id        = 123;
        $fixture_data->league_id = 456;
        $fixture_data->home_team = 1000;
        $fixture_data->season    = '2026';
        $fixture                 = Fixture_Factory::from_object( $fixture_data );

        $league      = $this->createMock( League::class );
        $event       = new Event();
        $competition = Competition_Test_Factory::create( id: 1, type: Competition_Type::LEAGUE, seasons: [ '2026' => [] ] );
        $competition->set_rules( [ 'ageLimitCheck' => true ] );
        $event->set_competition( $competition );
        League_Test_Factory::set_property( $league, 'event', $event );
        $event->set_age_limit( '18' ); // Under 18s (junior)
        $event->set_age_offset( '0' );
        $options = [ 'checks' => [ 'ageLimitCheck' => true ] ];

        $player = (object) [
            'id'     => 7,
            'age'    => 19,
            'gender' => 'M',
            'wtn'    => [ 'S' => 20.0 ],
        ];
        $rubber = [
            'id'      => 10,
            'players' => [ 'home' => [ '1' => $player ], 'away' => [] ],
        ];

        $this->results_checker_repository->expects( $this->once() )
            ->method( 'save' )
            ->with(
                $this->callback(
                    function ( $check ) {
                        return 7 === $check->player_id && 'player age (19) greater than event age limit (18)' === $check->description;
                    }
                )
            );

        $this->service->run_fixture_checks( $fixture, $league, [ $rubber ], $options );
    }

    public function test_age_limit_check_female_offset_senior_violation_exact_message(): void {
        $fixture_data            = new stdClass();
        $fixture_data->id        = 123;
        $fixture_data->league_id = 456;
        $fixture_data->home_team = 1000;
        $fixture_data->season    = '2026';
        $fixture                 = Fixture_Factory::from_object( $fixture_data );

        $league      = $this->createMock( League::class );
        $event       = new Event();
        $competition = Competition_Test_Factory::create( id: 1, type: Competition_Type::LEAGUE, seasons: [ '2026' => [] ] );
        $competition->set_rules( [ 'ageLimitCheck' => true ] );
        $event->set_competition( $competition );
        League_Test_Factory::set_property( $league, 'event', $event );
        $event->set_age_limit( '40' ); // Senior 40+
        $event->set_age_offset( '5' );  // Female offset 5 -> effective limit 35
        $options = [ 'checks' => [ 'ageLimitCheck' => true ] ];

        $player = (object) [
            'id'     => 8,
            'age'    => 34,
            'gender' => 'F',
            'wtn'    => [ 'S' => 20.0 ],
        ];
        $rubber = [
            'id'      => 10,
            'players' => [ 'home' => [ '1' => $player ], 'away' => [] ],
        ];

        $this->results_checker_repository->expects( $this->once() )
            ->method( 'save' )
            ->with(
                $this->callback(
                    function ( $check ) {
                        return 8 === $check->player_id && 'player age (34) less than event age limit (35)' === $check->description;
                    }
                )
            );

        $this->service->run_fixture_checks( $fixture, $league, [ $rubber ], $options );
    }

    public function test_age_limit_check_violation_messages_use_localization(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static function ( string $text, string $domain ): string {
            if ( 'racketmanager' === $domain ) {
                if ( 'player age (%1$d) less than event age limit (%2$d)' === $text ) {
                    return 'loc: player age (%1$d) less than event age limit (%2$d)';
                }
                if ( 'player age (%1$d) greater than event age limit (%2$d)' === $text ) {
                    return 'loc: player age (%1$d) greater than event age limit (%2$d)';
                }
            }
            return $text;
        };

        try {
            $fixture_data            = new stdClass();
            $fixture_data->id        = 123;
            $fixture_data->league_id = 456;
            $fixture_data->home_team = 1000;
            $fixture_data->season    = '2026';
            $fixture                 = Fixture_Factory::from_object( $fixture_data );

            $league      = $this->createMock( League::class );
            $event       = new Event();
            $competition = Competition_Test_Factory::create( id: 1, type: Competition_Type::LEAGUE, seasons: [ '2026' => [] ] );
            $competition->set_rules( [ 'ageLimitCheck' => true ] );
            $event->set_competition( $competition );
            League_Test_Factory::set_property( $league, 'event', $event );
            $event->set_age_limit( '45' );
            $event->set_age_offset( '0' );
            $options = [ 'checks' => [ 'ageLimitCheck' => true ] ];

            $player = (object) [
                'id'     => 5,
                'age'    => 40,
                'gender' => 'M',
                'wtn'    => [ 'S' => 20.0 ],
            ];
            $rubber = [
                'id'      => 10,
                'players' => [ 'home' => [ '1' => $player ], 'away' => [] ],
            ];

            $this->results_checker_repository->expects( $this->once() )
                ->method( 'save' )
                ->with(
                    $this->callback(
                        static function ( $check ) {
                            return 5 === $check->player_id && 'loc: player age (40) less than event age limit (45)' === $check->description;
                        }
                    )
                );

            $this->service->run_fixture_checks( $fixture, $league, [ $rubber ], $options );
        } finally {
            unset( $GLOBALS['wp_stubs_translate_callback'] );
        }
    }

    public function test_age_limit_check_violation_greater_than_limit_uses_localization(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static function ( string $text, string $domain ): string {
            if ( 'racketmanager' === $domain ) {
                if ( 'player age (%1$d) greater than event age limit (%2$d)' === $text ) {
                    return 'loc: player age (%1$d) greater than event age limit (%2$d)';
                }
            }
            return $text;
        };

        try {
            $fixture_data            = new stdClass();
            $fixture_data->id        = 123;
            $fixture_data->league_id = 456;
            $fixture_data->home_team = 1000;
            $fixture_data->season    = '2026';
            $fixture                 = Fixture_Factory::from_object( $fixture_data );

            $league      = $this->createMock( League::class );
            $event       = new Event();
            $competition = Competition_Test_Factory::create( id: 1, type: Competition_Type::LEAGUE, seasons: [ '2026' => [] ] );
            $competition->set_rules( [ 'ageLimitCheck' => true ] );
            $event->set_competition( $competition );
            League_Test_Factory::set_property( $league, 'event', $event );
            $event->set_age_limit( '18' );
            $event->set_age_offset( '0' );
            $options = [ 'checks' => [ 'ageLimitCheck' => true ] ];

            $player = (object) [
                'id'     => 6,
                'age'    => 19,
                'gender' => 'M',
                'wtn'    => [ 'S' => 20.0 ],
            ];
            $rubber = [
                'id'      => 10,
                'players' => [ 'home' => [ '1' => $player ], 'away' => [] ],
            ];

            $this->results_checker_repository->expects( $this->once() )
                ->method( 'save' )
                ->with(
                    $this->callback(
                        static function ( $check ) {
                            return 6 === $check->player_id && 'loc: player age (19) greater than event age limit (18)' === $check->description;
                        }
                    )
                );

            $this->service->run_fixture_checks( $fixture, $league, [ $rubber ], $options );
        } finally {
            unset( $GLOBALS['wp_stubs_translate_callback'] );
        }
    }

    public function test_age_limit_check_valid_player_does_not_save_violation(): void {
        $fixture_data            = new stdClass();
        $fixture_data->id        = 123;
        $fixture_data->league_id = 456;
        $fixture_data->home_team = 1000;
        $fixture_data->season    = '2026';
        $fixture                 = Fixture_Factory::from_object( $fixture_data );

        $league      = $this->createMock( League::class );
        $event       = new Event();
        $competition = Competition_Test_Factory::create( id: 1, type: Competition_Type::LEAGUE, seasons: [ '2026' => [] ] );
        $competition->set_rules( [ 'ageLimitCheck' => true ] );
        $event->set_competition( $competition );
        League_Test_Factory::set_property( $league, 'event', $event );
        $event->set_age_limit( '45' );
        $event->set_age_offset( '0' );
        $options = [ 'checks' => [ 'ageLimitCheck' => true ] ];

        $player = (object) [
            'id'     => 9,
            'age'    => 45,
            'gender' => 'M',
            'wtn'    => [ 'S' => 20.0 ],
        ];
        $rubber = [
            'id'      => 10,
            'players' => [ 'home' => [ '1' => $player ], 'away' => [] ],
        ];

        $this->results_checker_repository->expects( $this->never() )
            ->method( 'save' );

        $this->service->run_fixture_checks( $fixture, $league, [ $rubber ], $options );
    }

    public function test_same_day_play_check(): void {
        $fixture_data = new stdClass();
        $fixture_data->id = 123;
        $fixture_data->league_id = 456;
        $fixture_data->home_team = 1000;
        $fixture_data->season = '2026';
        $fixture_data->match_day = 5;
        $fixture = Fixture_Factory::from_object( $fixture_data );

        $league = $this->createMock( League::class );
        $league->method( 'get_id' )->willReturn( 456 );
        $event = new Event();
        $competition = $this->createMock( Competition::class );
        $event->set_competition( $competition );
        League_Test_Factory::set_property( $league, 'event', $event );

        $player = (object) [
            'id' => 5,
            'registration_id' => 500,
            'wtn' => [ 'S' => 20.0 ],
        ];
        $rubber = [
            'id' => 10,
            'players' => [ 'home' => [ '1' => $player ], 'away' => [] ],
        ];

        $this->fixture_repository->expects( $this->once() )->method( 'count_player_matches_on_same_day' )
            ->with( '2026', 5, 456, 500 )
            ->willReturn( 1 );

        $this->results_checker_repository->expects( $this->once() )
            ->method( 'save' )
            ->with(
                $this->callback(
                    function ( $check ) {
                        return 5 === $check->player_id && strpos( $check->description, 'same match day' ) !== false;
                    }
                )
            );

        $this->service->run_fixture_checks( $fixture, $league, [ $rubber ], [] );
    }

    public function test_result_timeout_check(): void {
        $fixture_data = new stdClass();
        $fixture_data->id = 123;
        $fixture_data->league_id = 456;
        $fixture_data->home_team = 1000;
        $fixture_data->date = '2026-03-20 10:00:00';
        $fixture_data->date_result_entered = '2026-03-22 10:00:00'; // 48 hours later
        $fixture = Fixture_Factory::from_object( $fixture_data );

        $league = $this->createMock( League::class );
        $event = new Event();
        $competition = Competition_Test_Factory::create( id: 1, type: Competition_Type::LEAGUE );
        $competition->set_rules( [ 'resultTimeout' => true ] );
        $event->set_competition( $competition );
        League_Test_Factory::set_property( $league, 'event', $event );

        $options = [
            'league' => [ 'resultTimeout' => 24 ], // 24 hours timeout
        ];

        $this->results_checker_repository->expects( $this->atLeastOnce() )
            ->method( 'save' )
            ->with(
                $this->callback(
                    function ( $check ) {
                        return 123 === $check->match_id &&
                          strpos( $check->description, 'Result entered' ) !== false;
                    }
                )
            );

        $this->service->run_fixture_checks( $fixture, $league, [], $options );
    }

    public function test_validate_player_details_success_shape(): void {
        $input = [
            'firstname'     => 'Jane',
            'surname'       => 'Doe',
            'gender'        => 'F',
            'email'         => 'jane.doe@example.com',
            'btm'           => '12345678',
            'contactno'     => '0123456789',
            'year_of_birth' => '1995',
        ];

        $result = $this->service->validate_player_details( $input );

        $this->assertIsArray( $result );
        $this->assertCount( 2, $result );
        $this->assertTrue( $result[0] );
        $player = $result[1];
        $this->assertInstanceOf( stdClass::class, $player );
        $this->assertSame( 'Jane', $player->firstname );
        $this->assertSame( 'Doe', $player->surname );
        $this->assertSame( 'Jane Doe', $player->fullname );
        $this->assertSame( 'jane.doe', $player->user_login );
        $this->assertSame( 'jane.doe@example.com', $player->email );
        $this->assertSame( '12345678', $player->btm );
        $this->assertSame( '0123456789', $player->contactno );
        $this->assertSame( 'F', $player->gender );
        $this->assertFalse( $player->locked );
        $this->assertSame( 1995, $player->year_of_birth );
    }

    public function test_validate_player_details_defaults_missing_or_empty_contactno_to_empty_string(): void {
        $base = [
            'firstname' => 'Jane',
            'surname'   => 'Doe',
            'gender'    => 'F',
            'email'     => 'jane.doe@example.com',
            'btm'       => '12345678',
        ];

        $missing = $this->service->validate_player_details( $base );
        $this->assertTrue( $missing[0] );
        $this->assertSame( '', $missing[1]->contactno );

        $empty = $this->service->validate_player_details( $base + [ 'contactno' => '' ] );
        $this->assertTrue( $empty[0] );
        $this->assertSame( '', $empty[1]->contactno );

        $failure = $this->service->validate_player_details( [ 'firstname' => '' ] );
        $this->assertFalse( $failure[0] );
        $this->assertSame( '', $failure[3]->contactno );
    }

    public function test_validate_player_returns_null_contactno_when_missing(): void {
        $result = $this->service->validate_player(
            [
                'firstname' => 'Jane',
                'surname'   => 'Doe',
                'gender'    => 'F',
                'email'     => 'jane.doe@example.com',
                'btm'       => '12345678',
            ]
        );

        $this->assertInstanceOf( stdClass::class, $result );
        $this->assertNull( $result->contactno );
    }

    public function test_validate_player_details_failure_shape(): void {
        $input = [
            'firstname' => '',
            'surname'   => '',
            'gender'    => '',
            'email'     => 'not-an-email',
        ];

        $result = $this->service->validate_player_details( $input );

        $this->assertIsArray( $result );
        $this->assertCount( 4, $result );
        $this->assertFalse( $result[0] );
        $this->assertIsArray( $result[1] );
        $this->assertIsArray( $result[2] );
        $this->assertInstanceOf( stdClass::class, $result[3] );
        $this->assertContains( 'firstname', $result[1] );
        $this->assertContains( 'surname', $result[1] );
        $this->assertContains( 'gender', $result[1] );
    }

    public function test_validate_player_details_sanitization_and_trimming(): void {
        $input = [
            'firstname'     => '  John <script>alert(1)</script> ',
            'surname'       => ' Smith  ',
            'gender'        => 'M',
            'email'         => 'john.smith@example.com',
            'btm'           => '87654321',
            'locked'        => '1',
            'year_of_birth' => '',
        ];

        $result = $this->service->validate_player_details( $input );

        $this->assertTrue( $result[0] );
        $player = $result[1];
        $this->assertSame( 'John alert(1)', $player->firstname );
        $this->assertSame( 'Smith', $player->surname );
        $this->assertSame( 'John alert(1) Smith', $player->fullname );
        $this->assertTrue( $player->locked );
        $this->assertNull( $player->year_of_birth );
    }

    public function test_validate_player_details_existing_player_by_name(): void {
        $player_repo = $this->createMock( Player_Repository_Interface::class );
        $existing    = Player_Factory::from_object(
            (object) [
                'ID'           => 99,
                'id'           => 99,
                'display_name' => 'Existing Player',
                'first_name'   => 'Existing',
                'last_name'    => 'Player',
            ]
        );

        // BTM is registered to ID 99 (the same existing player).
        // If lookup resolved player_id = 99, validation passes.
        // If lookup failed, Validator::btm would flag a conflict because player_id would be null.
        $player_repo->expects( $this->exactly( 3 ) )
            ->method( 'find' )
            ->willReturnCallback(
                static function ( int|string $value, string $search_type ) use ( $existing ): ?Player {
                    return match ( true ) {
                        'name' === $search_type && 'Existing Player' === $value => $existing,
                        'btm' === $search_type && 11223344 === (int) $value   => $existing,
                        default                                                   => null,
                    };
                }
            );

        $service = new Player_Validation_Service(
            $this->registration_service,
            $this->results_checker_repository,
            $this->fixture_repository,
            $player_repo,
            new Player_Details_Validator( $player_repo )
        );

        $input = [
            'firstname' => 'Existing',
            'surname'   => 'Player',
            'gender'    => 'M',
            'email'     => 'existing@example.com',
            'btm'       => '11223344',
        ];

        $result = $service->validate_player_details( $input );

        $this->assertTrue( $result[0], 'Validation should succeed when existing player ID matches BTM owner' );
        $this->assertSame( 'Existing Player', $result[1]->fullname );
    }

    private function club_player( int $id ): Club_Player {
        $player = new Club_Player();
        $player->set_id( $id );
        return $player;
    }

    public function test_walkover_missing_dummies_do_not_copy_real_winner_player(): void {
        $players = [ 'home' => [ '1' => 55 ], 'away' => [] ];
        $result  = $this->service->apply_dummy_players( 'MD', \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( 'walkover_player1' ), $players, [] );
        $this->assertSame( 55, $result['home']['1'] );
        $this->assertSame( 0, $result['home']['2'] );
        $this->assertSame( 0, $result['away']['1'] );
    }
    public static function validation_provider(): array {
        return [
            'normal empty'                => [ false, [ 'home' => [ 1 => 0 ], 'away' => [ 1 => 0 ] ], [ 'players_1_home_1', 'players_1_away_1' ] ],
            'skip empty slots'            => [ true, [ 'home' => [ 1 => 0 ], 'away' => [ 1 => 0 ] ], [] ],
            'nonempty unknown skip empty' => [ true, [ 'home' => [ 1 => 999 ], 'away' => [ 1 => 0 ] ], [ 'players_1_home_1' ] ],
            'nonempty unknown normal'     => [ false, [ 'home' => [ 1 => 999 ], 'away' => [ 1 => 0 ] ], [ 'players_1_home_1', 'players_1_away_1' ] ],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'validation_provider' )]
    public function test_validate_players_involved_cases( bool $skip_empty, array $players, array $expected_fields ): void {
        $this->registration_service->method( 'get_registration' )->willThrowException( new \Racketmanager\Domain\Player\Exceptions\Registration_Not_Found_Exception() );
        $this->service->validate_players_involved( $players, [ 1 ], 1, false, false, 'S', null, $skip_empty );
        $this->assertSame( [] !== $expected_fields, $this->service->get_error() );
        $this->assertSame( $expected_fields, $this->service->get_err_flds() );
        $this->assertSame(
            array_fill( 0, count( $expected_fields ), Player_Selection_Result::REASON_NOT_SELECTED ),
            $this->service->get_err_msgs()
        );
    }

    public function test_walkover_singles_has_no_dummies_and_keeps_real_winner(): void {
        $dummies = [
            'home' => [ 'walkover' => [ 'male' => $this->club_player( 101 ), 'female' => $this->club_player( 102 ) ] ],
            'away' => [ 'noplayer' => [ 'male' => $this->club_player( 201 ), 'female' => $this->club_player( 202 ) ] ],
        ];
        $players = [ 'home' => [ '1' => 55, '2' => 0 ], 'away' => [ '1' => 0, '2' => 0 ] ];
        $result  = $this->service->apply_dummy_players( 'MS', \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( 'walkover_player1' ), $players, $dummies );
        $this->assertSame( [ 55, 0 ], [ $result['home']['1'], $result['home']['2'] ] );
        $this->assertSame( [ 0, 0 ], [ $result['away']['1'], $result['away']['2'] ] );
    }

    public function test_walkover_player1_applies_exact_dummies_for_doubles(): void {
        $dummies = [
            'home' => [ 'walkover' => [ 'male' => $this->club_player( 101 ), 'female' => $this->club_player( 102 ) ] ],
            'away' => [ 'noplayer' => [ 'male' => $this->club_player( 201 ), 'female' => $this->club_player( 202 ) ] ],
        ];
        $empty  = [ 'home' => [ '1' => 0, '2' => 0 ], 'away' => [ '1' => 0, '2' => 0 ] ];
        $result = $this->service->apply_dummy_players( 'XD', \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( 'walkover_player1' ), $empty, $dummies );
        $this->assertSame( [ 101, 102, 201, 202 ], [ $result['home']['1'], $result['home']['2'], $result['away']['1'], $result['away']['2'] ] );
        $kept = $this->service->apply_dummy_players( 'XD', \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( 'walkover_player1' ), [ 'home' => [ '1' => 55, '2' => 0 ], 'away' => [ '1' => 0, '2' => 0 ] ], $dummies );
        $this->assertSame( [ 55, 102 ], [ $kept['home']['1'], $kept['home']['2'] ] );
    }

    public function test_walkover_player2_applies_exact_dummies(): void {
        $dummies = [
            'away' => [ 'walkover' => [ 'male' => $this->club_player( 101 ), 'female' => $this->club_player( 102 ) ] ],
            'home' => [ 'noplayer' => [ 'male' => $this->club_player( 201 ), 'female' => $this->club_player( 202 ) ] ],
        ];
        $empty  = [ 'home' => [ '1' => 0, '2' => 0 ], 'away' => [ '1' => 0, '2' => 0 ] ];
        $result = $this->service->apply_dummy_players( 'XD', \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( 'walkover_player2' ), $empty, $dummies );
        $this->assertSame( [ 101, 102, 201, 202 ], [ $result['away']['1'], $result['away']['2'], $result['home']['1'], $result['home']['2'] ] );
    }

    public static function missing_dummy_walkover_provider(): array {
        return [
            'md p1' => [ 'MD', 'walkover_player1', 'home' ],
            'md p2' => [ 'MD', 'walkover_player2', 'away' ],
            'xd p1' => [ 'XD', 'walkover_player1', 'home' ],
            'xd p2' => [ 'XD', 'walkover_player2', 'away' ],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'missing_dummy_walkover_provider' )]
    public function test_walkover_missing_dummies_apply_then_validate_without_error( string $type, string $status, string $winner ): void {
        $this->registration_service->method( 'get_registration' )->willReturn( $this->createStub( Club_Player_DTO::class ) );
        $players = [ 'home' => [ '1' => 0, '2' => 0 ], 'away' => [ '1' => 0, '2' => 0 ] ];
        $players[ $winner ]['1'] = 55;
        $applied = $this->service->apply_dummy_players( $type, \Racketmanager\Domain\Fixture\Fixture_Result_Status::from_form_value( $status ), $players, [] );
        $this->assertSame( 55, $applied[ $winner ]['1'] );
        $this->assertSame( 0, $applied[ $winner ]['2'] );
        $this->service->validate_players_involved( $applied, [ 1, 2 ], 1, false, false, 'D', null, true );
        $this->assertFalse( $this->service->get_error() );
        $this->assertSame( [], $this->service->get_err_msgs() );
        $this->assertSame( [], $this->service->get_err_flds() );
    }

    public function test_reverse_rubber_requires_player_to_have_played_earlier(): void {
        $this->registration_service->method( 'get_registration' )->willReturn( $this->createStub( Club_Player_DTO::class ) );
        $players = [ 1 => [ 'home' => [ 1 => 55 ], 'away' => [ 1 => 66 ] ], 2 => [ 'home' => [ 1 => 55 ], 'away' => [ 1 => 66 ] ] ];
        $this->service->validate_players_involved( $players, [ 1 ], 1, false, false, 'S' );
        $this->service->validate_players_involved( $players, [ 1 ], 2, false, true, 'S' );
        $this->assertFalse( $this->service->get_error() );
        $players[3] = [ 'home' => [ 1 => 88 ], 'away' => [ 1 => 66 ] ];
        $this->service->validate_players_involved( $players, [ 1 ], 3, false, true, 'S' );
        $this->assertTrue( $this->service->get_error() );
        $this->assertSame( [ 'players_3_home_1' ], $this->service->get_err_flds() );
        $this->assertSame( [ Player_Selection_Result::REASON_REVERSE_RUBBER_MUST_HAVE_PLAYED ], $this->service->get_err_msgs() );
    }
}
