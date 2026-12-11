<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Admin\Presenters;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\Presenters\Admin_Date_Presenter;
use Racketmanager\Admin\Presenters\Admin_Results_Match_Presenter;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Admin\DTO\Results\Admin_Results_Match_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use ReflectionClass;
use ReflectionMethod;
use stdClass;

require_once dirname( __DIR__, 3 ) . '/wp-stubs.php';

final class Admin_Results_Match_Presenter_Test extends TestCase {

    private Admin_Results_Match_Presenter $presenter;
    private League_Repository_Interface $league_repository;

    protected function setUp(): void {
        parent::setUp();
        $this->league_repository = $this->createStub( League_Repository_Interface::class );
        $this->presenter = new Admin_Results_Match_Presenter( new Admin_Date_Presenter( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway() ), $this->league_repository );
    }

    public function test_present_builds_referrer_links_without_literal_php_terminator(): void {
        $dto = new Admin_Results_Match_DTO(
            league_id: 12,
            league_name: 'Division 1',
            date: '2026-04-04 18:30:00',
            match_title: 'Home vs Away',
            link: 'https://example.test/match/home-vs-away/',
            confirmed_display: 'Pending',
            score: '6-4',
        );

        $row = $this->presenter->present( $dto, 'pending-results', true, 'Result pending' );

        $this->assertSame( 12, $row->league_id );
        $this->assertSame( 'Division 1', $row->league_name );
        $this->assertSame( 'Division 1', $row->league_title );
        $this->assertSame( '2026-04-04', $row->formatted_date );
        $this->assertSame( 'Home vs Away', $row->match_title );
        $this->assertSame( 'https://example.test/match/home-vs-away/?referrer=pending-results', $row->match_link );
        $this->assertSame( 'https://example.test/match/home-vs-away/result/?referrer=pending-results', $row->result_link );
        $this->assertStringNotContainsString( '; ?>', $row->match_link );
        $this->assertStringNotContainsString( '; ?>', $row->result_link );
        $this->assertSame( 'Result pending', $row->tooltip );
    }

    public function test_tournament_result_link_does_not_append_result_path(): void {
        $dto = new Admin_Results_Match_DTO(
            league_id: 3,
            league_name: 'Mens Singles',
            date: '2026-05-01 10:00:00',
            match_title: 'QF',
            link: 'https://example.test/tournament/match/',
        );

        $row = $this->presenter->present( $dto, 'tournament', false );

        $this->assertSame( 'https://example.test/tournament/match/?referrer=tournament', $row->match_link );
        $this->assertSame( 'https://example.test/tournament/match/?referrer=tournament', $row->result_link );
        $this->assertStringNotContainsString( '/result/', $row->result_link );
    }

    public function test_overdue_tooltip_replaces_default_when_result_pending_is_set(): void {
        $dto = new Admin_Results_Match_DTO(
            league_id: 1,
            league_name: 'Div 2',
            date: '2026-01-01 10:00:00',
            match_title: 'Late',
            link: 'https://example.test/match/late/',
            result_overdue_date: '2020-01-01',
            overdue_time: 4.2,
        );

        $row = $this->presenter->present( $dto, 'pending-results', true, 'Result pending', 3 );

        $this->assertSame( 'Result overdue by 5 days', $row->tooltip );
    }

    public function test_future_overdue_date_keeps_default_tooltip(): void {
        $dto = new Admin_Results_Match_DTO(
            league_id: 1,
            league_name: 'Div 2',
            date: '2026-01-01 10:00:00',
            match_title: 'On time',
            link: 'https://example.test/match/on-time/',
            result_overdue_date: '2099-01-01',
            overdue_time: 0,
        );

        $row = $this->presenter->present( $dto, 'pending-results', true, 'Result pending', 3 );

        $this->assertSame( 'Result pending', $row->tooltip );
    }

    public function test_present_collection_skips_non_objects(): void {
        $dto = new Admin_Results_Match_DTO(
            league_id: 9,
            league_name: 'A',
            date: '2026-04-04 09:00:00',
            link: 'https://example.test/m/',
        );

        $rows = $this->presenter->present_collection( array( $dto, null, 'skip' ), 'results' );

        $this->assertCount( 1, $rows );
        $this->assertSame( 'https://example.test/m/result/?referrer=results', $rows[0]->result_link );
    }

    public function test_present_resolves_missing_league_via_repository(): void {
        $dto = new Admin_Results_Match_DTO(
            league_id: 12,
            date: '2026-05-01 10:00:00',
        );

        $league = $this->createStub( League::class );
        $league->method( 'get_id' )->willReturn( 12 );
        $league->method( 'get_name' )->willReturn( 'Division 1' );
        $repository = $this->createMock( League_Repository_Interface::class );
        $repository->expects( $this->once() )->method( 'find_by_id' )->with( 12 )->willReturn( $league );
        $presenter = new Admin_Results_Match_Presenter( new Admin_Date_Presenter( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway() ), $repository );

        $row = $presenter->present( $dto, 'results' );

        $this->assertSame( 12, $row->league_id );
        $this->assertSame( 'Division 1', $row->league_name );
        $this->assertSame( 'Division 1', $row->league_title );
    }

    public function test_dto_without_league_falls_back_to_repository_with_cache(): void {
        $dto = new Admin_Results_Match_DTO(
            league_id: 7,
            date: '2026-05-01 10:00:00',
        );

        $league = $this->createStub( League::class );
        $league->method( 'get_id' )->willReturn( 7 );
        $league->method( 'get_name' )->willReturn( 'Division 7' );
        $repository = $this->createMock( League_Repository_Interface::class );
        $repository->expects( $this->once() )->method( 'find_by_id' )->with( 7 )->willReturn( $league );
        $presenter = new Admin_Results_Match_Presenter( new Admin_Date_Presenter( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway() ), $repository );

        $rows = $presenter->present_collection( array( $dto, $dto ), 'results' );

        $this->assertSame( 7, $rows[0]->league_id );
        $this->assertSame( 'Division 7', $rows[0]->league_name );
        $this->assertSame( 'Division 7', $rows[0]->league_title );
        $this->assertSame( 'Division 7', $rows[1]->league_name );
        $this->assertSame( 'Division 7', $rows[1]->league_title );
    }

    public function test_present_maps_all_dto_properties_to_view_model(): void {
        $league = $this->createStub( League::class );
        $league->method( 'get_id' )->willReturn( 4 );
        $league->method( 'get_name' )->willReturn( 'Premier Division' );

        $dto = new Admin_Results_Match_DTO(
            id: 101,
            league_id: 4,
            league_name: 'Premier Division',
            date: '2026-06-15 14:00:00',
            match_title: 'Team A - Team B',
            link: 'https://example.test/fixtures/101/',
            score: '7 - 5',
            confirmed_display: 'Approved',
            league: $league,
        );

        $row = $this->presenter->present( $dto, 'results' );

        $this->assertSame( 4, $row->league_id );
        $this->assertSame( 'Premier Division', $row->league_name );
        $this->assertSame( 'Premier Division', $row->league_title );
        $this->assertSame( '2026-06-15', $row->formatted_date );
        $this->assertSame( 'Team A - Team B', $row->match_title );
        $this->assertSame( 'https://example.test/fixtures/101/?referrer=results', $row->match_link );
        $this->assertSame( 'https://example.test/fixtures/101/result/?referrer=results', $row->result_link );
        $this->assertSame( 'Approved', $row->confirmed_display );
        $this->assertSame( '7 - 5', $row->score );
    }

    public function test_present_passes_through_score_from_dto(): void {
        $dto = new Admin_Results_Match_DTO(
            score: '8 - 4',
        );

        $row = $this->presenter->present( $dto, 'results' );

        $this->assertSame( '8 - 4', $row->score );
    }

    public function test_present_reads_formatted_score_string_from_dto(): void {
        $dto = new Admin_Results_Match_DTO(
            score: '6-4 6-2',
        );

        $row = $this->presenter->present( $dto, 'results' );

        $this->assertSame( '6-4 6-2', $row->score );
    }

    public function test_handler_hydration_to_presenter_integration_preserves_localized_status_and_links(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn( string $text ): string => 'i18n-' . $text;

        try {
            $fixture_repo = $this->createStub( \Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface::class );
            $option_service = $this->createStub( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class );
            $relation_loader = new \Racketmanager\Services\Fixture\Fixture_Relation_Loader();
            $link_service = new \Racketmanager\Services\Fixture\Fixture_Link_Service();

            $handler = new \Racketmanager\Admin\Controllers\Results_Fixtures_Tab_Handler(
                $fixture_repo,
                $this->presenter,
                $option_service,
                $relation_loader,
                $link_service
            );

            $match_row = (object) array(
                'id'          => 456,
                'league_id'   => 8,
                'league_name' => 'Premier Division',
                'date'        => '2026-08-10 18:00:00',
                'match_title' => 'Club Alpha vs Club Beta',
                'link'        => 'https://example.test/fixtures/456/',
                'score'       => '6-2 6-3',
                'confirmed'   => 'C',
            );

            $method = new ReflectionMethod( $handler, 'hydrate_match' );
            $dto    = $method->invoke( $handler, $match_row );

            $this->assertInstanceOf( Admin_Results_Match_DTO::class, $dto );
            $this->assertSame( 'i18n-Challenged', $dto->confirmed_display );

            $view_model = $this->presenter->present( $dto, 'challenged-results' );

            $this->assertSame( 456, $dto->id );
            $this->assertSame( 8, $view_model->league_id );
            $this->assertSame( 'Premier Division', $view_model->league_name );
            $this->assertSame( 'Club Alpha vs Club Beta', $view_model->match_title );
            $this->assertSame( 'https://example.test/fixtures/456/?referrer=challenged-results', $view_model->match_link );
            $this->assertSame( 'https://example.test/fixtures/456/result/?referrer=challenged-results', $view_model->result_link );
            $this->assertSame( 'i18n-Challenged', $view_model->confirmed_display );
            $this->assertSame( '6-2 6-3', $view_model->score );
        } finally {
            unset( $GLOBALS['wp_stubs_translate_callback'] );
        }
    }

    public function test_present_handles_empty_confirmed_status_gracefully(): void {
        $dto = new Admin_Results_Match_DTO(
            confirmed_display: '',
        );

        $row = $this->presenter->present( $dto, 'results' );
        $this->assertSame( '', $row->confirmed_display );
    }

    public function test_present_explicit_properties_take_priority(): void {
        $dto = new Admin_Results_Match_DTO(
            match_title: 'Explicit Title',
            link: 'https://explicit.test/match/1',
            score: 'Explicit Score',
            confirmed_display: 'Explicit Confirmed',
        );

        $row = $this->presenter->present( $dto, 'results' );

        $this->assertSame( 'Explicit Title', $row->match_title );
        $this->assertSame( 'https://explicit.test/match/1?referrer=results', $row->match_link );
        $this->assertSame( 'Explicit Score', $row->score );
        $this->assertSame( 'Explicit Confirmed', $row->confirmed_display );
    }

    public function test_present_preserves_score_zero(): void {
        $match = new stdClass();
        $match->score = '0';

        $row = $this->presenter->present( $match, 'results' );
        $this->assertSame( '0', $row->score );

        $dto = new Admin_Results_Match_DTO(
            score: '0',
        );

        $row_dto = $this->presenter->present( $dto, 'results' );
        $this->assertSame( '0', $row_dto->score );
    }

    public function test_present_calculates_overdue_tooltip_from_dto(): void {
        $dto = new Admin_Results_Match_DTO(
            result_overdue_date: '2020-01-01 10:00:00',
            overdue_time: 4.2,
        );

        $row = $this->presenter->present( $dto, 'results', true, 'Default Tooltip', 24 );

        $this->assertSame( 'Result overdue by 5 days', $row->tooltip );
    }

    public function test_present_maps_hydrated_dto_to_view_model(): void {
        $league = $this->createStub( League::class );
        $league->method( 'get_id' )->willReturn( 22 );
        $league->method( 'get_name' )->willReturn( 'Division 2' );

        $dto = new Admin_Results_Match_DTO(
            id: 202,
            league_id: 22,
            league_name: 'Division 2',
            date: '2026-07-20 18:00:00',
            match_title: 'Westcliff - Leigh CC',
            link: 'https://example.test/match/division-2/2026/westcliff-vs-leigh-cc/',
            score: '4 - 2',
            confirmed_display: 'Approved',
            result_overdue_date: null,
            overdue_time: null,
            league: $league,
        );

        $row = $this->presenter->present( $dto, 'pending-results', true, 'Result pending' );

        $this->assertSame( 202, $dto->id );
        $this->assertSame( 22, $row->league_id );
        $this->assertSame( 'Division 2', $row->league_name );
        $this->assertSame( 'Division 2', $row->league_title );
        $this->assertSame( '2026-07-20', $row->formatted_date );
        $this->assertSame( 'Westcliff - Leigh CC', $row->match_title );
        $this->assertSame( 'https://example.test/match/division-2/2026/westcliff-vs-leigh-cc/?referrer=pending-results', $row->match_link );
        $this->assertSame( 'https://example.test/match/division-2/2026/westcliff-vs-leigh-cc/result/?referrer=pending-results', $row->result_link );
        $this->assertSame( 'Approved', $row->confirmed_display );
        $this->assertSame( '4 - 2', $row->score );
        $this->assertSame( 'Result pending', $row->tooltip );
    }

    #[DataProvider( 'provide_score_normalization_scenarios' )]
    public function test_present_with_dto_normalizes_and_preserves_various_score_formats(
        object $source,
        string $expected_score,
        string $referrer
    ): void {
        $dto = Admin_Results_Match_DTO::from_match( $source );
        $row = $this->presenter->present( $dto, $referrer );

        $this->assertSame( $expected_score, $row->score );
    }

    /**
     * @return array<string, array{0: object, 1: string, 2: string}>
     */
    public static function provide_score_normalization_scenarios(): array {
        return array(
            'whole number points with trailing zeros' => array(
                (object) array(
                    'home_points' => '6.00',
                    'away_points' => '3.00',
                ),
                '6 - 3',
                'results',
            ),
            'preformatted score string with redundant decimals' => array(
                (object) array(
                    'score' => '6.00 - 3.00',
                ),
                '6 - 3',
                'awaiting-confirmation',
            ),
            'fractional points preserving decimals' => array(
                (object) array(
                    'home_points' => '3.50',
                    'away_points' => '1.50',
                ),
                '3.5 - 1.5',
                'challenge-results',
            ),
            'fractional score string' => array(
                (object) array(
                    'score' => '3.50 - 1.50',
                ),
                '3.5 - 1.5',
                'results',
            ),
            'zero points without decimals' => array(
                (object) array(
                    'home_points' => '0.00',
                    'away_points' => '0.00',
                ),
                '0 - 0',
                'results',
            ),
            'standalone zero score' => array(
                (object) array(
                    'score' => '0',
                ),
                '0',
                'results',
            ),
            'standalone decimal zero score' => array(
                (object) array(
                    'score' => '0.00',
                ),
                '0',
                'results',
            ),
            'tennis set score unchanged' => array(
                (object) array(
                    'score' => '6-4, 3-6, 10-8',
                ),
                '6-4, 3-6, 10-8',
                'results',
            ),
            'walkover status score unchanged' => array(
                (object) array(
                    'score' => 'W/O (home)',
                ),
                'W/O (home)',
                'results',
            ),
        );
    }
}
