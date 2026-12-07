<?php
declare(strict_types=1);

namespace {
    // Mock __ function if it doesn't exist
    if (!function_exists('__')) {
        function __($text, $domain) {
            return $text;
        }
    }
}

namespace Racketmanager\Tests\Unit\Services\Validator {

    use PHPUnit\Framework\TestCase;
    use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
    use Racketmanager\Services\Validator\Player_Validation_Service;
    use Racketmanager\Services\Validator\Player_Details_Validator;
    use Racketmanager\Services\Registration_Service;
    use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
    use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
    use Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface;
    use Racketmanager\Domain\DTO\Club\Club_Player_DTO;
    use stdClass;

    #[AllowMockObjectsWithoutExpectations]
    class Player_Validation_Service_Players_Involved_Test extends TestCase
    {
        private $validator;
        private $registration_service;

        protected function setUp(): void
        {
            parent::setUp();
            
            $this->registration_service = $this->createStub(Registration_Service::class);
            $results_checker_repository = $this->createStub(Results_Checker_Repository_Interface::class);
            $fixture_repository         = $this->createStub(Fixture_Repository_Interface::class);
            $player_repository          = $this->createStub(Player_Repository_Interface::class);
            $player_details_validator   = $this->createStub(Player_Details_Validator::class);

            $this->validator = new Player_Validation_Service(
                $this->registration_service,
                $results_checker_repository,
                $fixture_repository,
                $player_repository,
                $player_details_validator
            );
        }

        public function get_mock_service($service)
        {
            return match($service) {
                'registration_service' => $this->registration_service,
                'competition_service' => $this->competition_service,
                'club_service' => $this->club_service,
                'player_service' => $this->player_service,
                default => new stdClass(),
            };
        }

        protected function tearDown(): void
        {
            unset($GLOBALS['racketmanager']);
            parent::tearDown();
        }

        private function create_mock_player_dto(bool $system_record = false): Club_Player_DTO
        {
            $dto = $this->getMockBuilder(Club_Player_DTO::class)
                ->disableOriginalConstructor()
                ->getMock();
            $dto->system_record = $system_record;
            return $dto;
        }

        public function test_players_involved_success(): void
        {
            $players = [
                'home' => [1 => 'H1', 2 => 'H2'],
                'away' => [1 => 'A1', 2 => 'A2']
            ];
            $player_numbers = [1, 2];
            
            $this->registration_service->method('get_registration')
                ->willReturn($this->create_mock_player_dto(false));

            $result = $this->validator->validate_players_involved($players, $player_numbers, 1, false, false);

            $this->assertFalse( $this->validator->get_error() );
            $this->assertEmpty( $this->validator->get_err_msgs() );
        }

        public function test_players_involved_missing_selection(): void
        {
            $players = [
                'home' => [1 => 'H1'], // 2 is missing
                'away' => [1 => 'A1', 2 => 'A2']
            ];
            $player_numbers = [1, 2];

            $this->registration_service->method('get_registration')
                ->willReturn($this->create_mock_player_dto(false));

            $this->validator->validate_players_involved($players, $player_numbers, 1, false, false);

            $this->assertTrue( $this->validator->get_error() );
            $this->assertContains( 'players_1_home_2', $this->validator->get_err_flds() );
            $this->assertContains( 'Player not selected', $this->validator->get_err_msgs() );
        }

        public function test_players_involved_system_record_skipped(): void
        {
            $players = [
                'home' => [1 => 'H1'],
                'away' => [1 => 'A1']
            ];
            $player_numbers = [1];

            // System record = true should skip the rest of the logic
            $this->registration_service->method('get_registration')
                ->willReturn($this->create_mock_player_dto(true));

            $this->validator->validate_players_involved($players, $player_numbers, 1, false, false);

            $this->assertFalse( $this->validator->get_error() );
        }

        public function test_players_involved_playoff_must_have_played(): void
        {
            $players = [
                'home' => [1 => 'H1'],
                'away' => [1 => 'A1']
            ];
            $player_numbers = [1];

            $this->registration_service->method('get_registration')
                ->willReturn($this->create_mock_player_dto(false));
            
            $this->validator->validate_players_involved($players, $player_numbers, 1, false, false);
            $this->assertFalse( $this->validator->get_error() );

            // Now call for rubber 2 where A2 is new and it's a playoff
            $players2 = [
                'home' => [1 => 'H1'],
                'away' => [1 => 'A2'] // A2 was not in rubber 1
            ];
            $this->validator->validate_players_involved($players2, $player_numbers, 2, true, false);

            $this->assertTrue( $this->validator->get_error() );
            $this->assertContains( 'players_2_away_1', $this->validator->get_err_flds() );
            $this->assertContains( 'Player for playoff must have played', $this->validator->get_err_msgs() );
        }

        public function test_players_involved_reverse_rubber_must_have_played(): void
        {
            $players = [
                'home' => [1 => 'H1'],
                'away' => [1 => 'A1']
            ];
            $player_numbers = [1];

            $this->registration_service->method('get_registration')
                ->willReturn($this->create_mock_player_dto(false));

            $this->validator->validate_players_involved($players, $player_numbers, 1, false, true);

            $this->assertTrue( $this->validator->get_error() );
            $this->assertContains( 'Player for reverse rubber must have played', $this->validator->get_err_msgs() );
        }

        public function test_players_involved_duplicate_player(): void
        {
            $players = [
                'home' => [1 => 'H1'],
                'away' => [1 => 'H1'] // Same player on both sides
            ];
            $player_numbers = [1];

            $this->registration_service->method('get_registration')
                ->willReturn($this->create_mock_player_dto(false));

            $this->validator->validate_players_involved($players, $player_numbers, 1, false, false);

            $this->assertTrue( $this->validator->get_error() );
            $this->assertContains( 'Player already selected', $this->validator->get_err_msgs() );
        }

        public function test_players_involved_team_event_singles_and_doubles_allows_same_player_in_both(): void
        {
            $this->registration_service->method('get_registration')
                ->willReturn($this->create_mock_player_dto(false));

            $singles_players = [
                'home' => [1 => 'H1'],
                'away' => [1 => 'A1']
            ];
            $doubles_players = [
                'home' => [1 => 'H1', 2 => 'H2'],
                'away' => [1 => 'A1', 2 => 'A2']
            ];

            // Rubber 1: Singles in Team event (OT)
            $this->validator->validate_players_involved($singles_players, [1], 1, false, false, 'OS', 'OT');
            $this->assertFalse( $this->validator->get_error() );

            // Rubber 2: Doubles in Team event (OT) with same player H1 and A1
            $this->validator->validate_players_involved($doubles_players, [1, 2], 2, false, false, 'OD', 'OT');
            $this->assertFalse( $this->validator->get_error() );
        }

        public function test_players_involved_team_event_duplicate_within_singles_fails(): void
        {
            $this->registration_service->method('get_registration')
                ->willReturn($this->create_mock_player_dto(false));

            $singles_players1 = [
                'home' => [1 => 'H1'],
                'away' => [1 => 'A1']
            ];
            $singles_players2 = [
                'home' => [1 => 'H1'],
                'away' => [1 => 'A2']
            ];

            // Rubber 1: Singles
            $this->validator->validate_players_involved($singles_players1, [1], 1, false, false, 'OS', 'OT');
            $this->assertFalse( $this->validator->get_error() );

            // Rubber 2: Another Singles with H1 again -> should fail
            $this->validator->validate_players_involved($singles_players2, [1], 2, false, false, 'OS', 'OT');
            $this->assertTrue( $this->validator->get_error() );
            $this->assertContains( 'Player already selected', $this->validator->get_err_msgs() );
        }
    }
}
