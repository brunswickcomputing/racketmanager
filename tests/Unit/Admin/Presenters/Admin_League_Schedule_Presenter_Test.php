<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Admin\Presenters;

use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\Presenters\Admin_League_Schedule_Presenter;
use Racketmanager\Admin\View_Models\Admin_League_Schedule_Event_View_Model;
use Racketmanager\Application\Ports\Manage_Url_Resolver_Interface;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Route_Mapper;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Url_Resolver;

require_once dirname( __DIR__, 3 ) . '/wp-stubs.php';

final class Admin_League_Schedule_Presenter_Test extends TestCase {

    private Admin_League_Schedule_Presenter $presenter;

    protected function setUp(): void {
        parent::setUp();
        $this->presenter = new Admin_League_Schedule_Presenter();
    }

    public function test_present_without_report_leaves_schedule_report_empty(): void {
        $vm = $this->presenter->present( $this->competition(), '2026', array() );

        $this->assertSame( array(), $vm->schedule_report );
        $this->assertFalse( $vm->has_schedule_report() );
    }

    public function test_present_normalises_flash_report(): void {
        $report = array(
            'retry'             => '7',
            'scheduled'         => '30',
            'conflicts'         => array(
                3 => array( 'week' => 2, 'division' => 'Div 1', 'court' => '5_Mon 18:00_C0', 'home' => 'Club A', 'with' => 'Club B' ),
            ),
            'alerts'            => array(
                array( 'type' => 'equity_compromise', 'team_name' => 'Club A', 'division' => 'Div 1', 'count' => 6, 'ideal' => 5 ),
            ),
            'resource_pairings' => array(
                '5_Mon 18:00_C0' => array(
                    array( 'id' => 1, 'name' => 'Club A', 'division' => 'Div 1' ),
                    array( 'id' => 2, 'name' => 'Club A Ladies', 'division' => 'Ladies 1' ),
                ),
                'broken'          => 'not-an-array',
            ),
        );

        $vm = $this->presenter->present( $this->competition(), '2026', array(), $report );

        $this->assertTrue( $vm->has_schedule_report() );
        $this->assertSame( 7, $vm->schedule_report['retry'] );
        $this->assertSame( 30, $vm->schedule_report['scheduled'] );
        $this->assertSame( array( 0 ), array_keys( $vm->schedule_report['conflicts'] ) );
        $this->assertSame( 'Club B', $vm->schedule_report['conflicts'][0]['with'] );
        $this->assertCount( 1, $vm->schedule_report['alerts'] );
        $this->assertSame( array( '5_Mon 18:00_C0' ), array_keys( $vm->schedule_report['resource_pairings'] ) );
        $this->assertCount( 2, $vm->schedule_report['resource_pairings']['5_Mon 18:00_C0'] );
    }

    public function test_present_ignores_unrelated_flash_data(): void {
        $vm = $this->presenter->present( $this->competition(), '2026', array(), array( 'form_data' => array( 'x' => 1 ) ) );

        $this->assertSame( array(), $vm->schedule_report );
        $this->assertFalse( $vm->has_schedule_report() );
    }

    public function test_report_with_only_counts_is_kept_but_not_flagged_for_display(): void {
        $vm = $this->presenter->present( $this->competition(), '2026', array(), array( 'retry' => 1, 'scheduled' => 10 ) );

        $this->assertSame( 1, $vm->schedule_report['retry'] );
        $this->assertSame( 10, $vm->schedule_report['scheduled'] );
        $this->assertFalse( $vm->has_schedule_report() );
    }

    public function test_present_retains_existing_event_view_models(): void {
        $event1 = new Admin_League_Schedule_Event_View_Model(
            id: 101,
            name: 'Premier Division',
            season: '2026',
            event_link: '/wp-admin/admin.php?page=racketmanager-league-schedule&competition_id=10&competition_type=league&season=2026&event_id=101',
            can_send_fixtures: true,
        );
        $event2 = new Admin_League_Schedule_Event_View_Model(
            id: 102,
            name: 'Division One',
            season: '2026',
            event_link: '/wp-admin/admin.php?page=racketmanager-league-schedule&competition_id=10&competition_type=league&season=2026&event_id=102',
            can_send_fixtures: false,
        );

        $vm = $this->presenter->present( $this->competition(), '2026', array( $event1, $event2 ) );

        $this->assertCount( 2, $vm->events );
        $this->assertSame( $event1, $vm->events[0] );
        $this->assertSame( $event2, $vm->events[1] );
    }

    public function test_present_transforms_array_events_and_verifies_fixture_eligibility_truth_table(): void {
        $events = array(
            // Case 1: match_count > 0 && match_completion_count === 0 => can_send_fixtures: true
            // Also tests differing event season ('2025') vs presenter default ('2026')
            array(
                'id'                     => 1,
                'name'                   => 'Men Division 1',
                'season'                 => '2025',
                'match_count'            => 12,
                'match_completion_count' => 0,
            ),
            // Case 2: match_count === 0 && match_completion_count === 0 => can_send_fixtures: false
            array(
                'id'                     => 2,
                'name'                   => 'Men Division 2',
                'season'                 => '2026',
                'match_count'            => 0,
                'match_completion_count' => 0,
            ),
            // Case 3: match_count > 0 && match_completion_count > 0 => can_send_fixtures: false
            array(
                'id'                     => 3,
                'name'                   => 'Ladies Division 1',
                'season'                 => '2026',
                'match_count'            => 10,
                'match_completion_count' => 2,
            ),
        );

        $vm = $this->presenter->present( $this->competition(), '2026', $events );

        $this->assertCount( 3, $vm->events );

        $this->assertSame( 1, $vm->events[0]->id );
        $this->assertSame( 'Men Division 1', $vm->events[0]->name );
        $this->assertSame( '2025', $vm->events[0]->season );
        // The event_link must use default season ('2026') even when event season is '2025'
        $this->assertSame(
            'https://example.test/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=1',
            $vm->events[0]->event_link,
        );
        $this->assertTrue( $vm->events[0]->can_send_fixtures );

        $this->assertSame( 2, $vm->events[1]->id );
        $this->assertSame( 'Men Division 2', $vm->events[1]->name );
        $this->assertSame( '2026', $vm->events[1]->season );
        $this->assertSame(
            'https://example.test/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=2',
            $vm->events[1]->event_link,
        );
        $this->assertFalse( $vm->events[1]->can_send_fixtures );

        $this->assertSame( 3, $vm->events[2]->id );
        $this->assertSame( 'Ladies Division 1', $vm->events[2]->name );
        $this->assertSame( '2026', $vm->events[2]->season );
        $this->assertSame(
            'https://example.test/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=3',
            $vm->events[2]->event_link,
        );
        $this->assertFalse( $vm->events[2]->can_send_fixtures );
    }

    public function test_present_transforms_object_events_with_getters(): void {
        $event_with_getters = new class() {
            // Conflicting public properties to ensure getters take precedence
            public int $id = 999;
            public string $name = 'Ignored Name';
            public string $season = '9999';

            public int $match_count = 8;
            public int $match_completion_count = 0;

            public function get_id(): int {
                return 42;
            }

            public function get_name(): string {
                return 'Mixed Division 1';
            }

            public function get_season(): string {
                return '2025';
            }
        };

        $vm = $this->presenter->present( $this->competition(), '2026', array( $event_with_getters ) );

        $this->assertCount( 1, $vm->events );
        $presented = $vm->events[0];
        $this->assertInstanceOf( Admin_League_Schedule_Event_View_Model::class, $presented );
        $this->assertSame( 42, $presented->id );
        $this->assertSame( 'Mixed Division 1', $presented->name );
        $this->assertSame( '2025', $presented->season );
        // The event_link must use default season ('2026') even when event season is '2025'
        $this->assertSame(
            'https://example.test/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=42',
            $presented->event_link,
        );
        $this->assertTrue( $presented->can_send_fixtures );
    }

    public function test_present_transforms_object_events_with_public_properties(): void {
        $event1 = (object) array(
            'id'                     => 55,
            'name'                   => 'Veterans Division',
            'season'                 => '2025',
            'match_count'            => 6,
            'match_completion_count' => 0,
        );
        $event2 = (object) array(
            'id'                     => 56,
            'name'                   => 'Masters Division',
            'season'                 => '2026',
            'match_count'            => 6,
            'match_completion_count' => 6,
        );

        $vm = $this->presenter->present( $this->competition(), '2026', array( $event1, $event2 ) );

        $this->assertCount( 2, $vm->events );

        $this->assertSame( 55, $vm->events[0]->id );
        $this->assertSame( 'Veterans Division', $vm->events[0]->name );
        $this->assertSame( '2025', $vm->events[0]->season );
        // The event_link must use default season ('2026') even when event season is '2025'
        $this->assertSame(
            'https://example.test/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=55',
            $vm->events[0]->event_link,
        );
        $this->assertTrue( $vm->events[0]->can_send_fixtures );

        $this->assertSame( 56, $vm->events[1]->id );
        $this->assertSame( 'Masters Division', $vm->events[1]->name );
        $this->assertSame( '2026', $vm->events[1]->season );
        $this->assertSame(
            'https://example.test/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=56',
            $vm->events[1]->event_link,
        );
        $this->assertFalse( $vm->events[1]->can_send_fixtures );
    }

    public function test_present_falls_back_to_default_season_when_event_season_is_missing_null_or_empty(): void {
        $array_missing_season = array(
            'id'                     => 1,
            'name'                   => 'Array Missing Season',
            'match_count'            => 4,
            'match_completion_count' => 0,
        );

        $array_null_season = array(
            'id'                     => 2,
            'name'                   => 'Array Null Season',
            'season'                 => null,
            'match_count'            => 4,
            'match_completion_count' => 0,
        );

        $array_empty_season = array(
            'id'                     => 3,
            'name'                   => 'Array Empty Season',
            'season'                 => '',
            'match_count'            => 0,
            'match_completion_count' => 0,
        );

        $getter_null_season = new class() {
            public int $match_count = 2;
            public int $match_completion_count = 0;

            public function get_id(): int {
                return 4;
            }

            public function get_name(): string {
                return 'Getter Null Season';
            }

            public function get_season(): ?string {
                return null;
            }
        };

        $getter_empty_season = new class() {
            public int $match_count = 0;
            public int $match_completion_count = 0;

            public function get_id(): int {
                return 5;
            }

            public function get_name(): string {
                return 'Getter Empty Season';
            }

            public function get_season(): string {
                return '';
            }
        };

        $object_missing_season = (object) array(
            'id'                     => 6,
            'name'                   => 'Object Missing Season',
            'match_count'            => 3,
            'match_completion_count' => 0,
        );

        $object_null_season = (object) array(
            'id'                     => 7,
            'name'                   => 'Object Null Season',
            'season'                 => null,
            'match_count'            => 3,
            'match_completion_count' => 1,
        );

        $object_empty_season = (object) array(
            'id'                     => 8,
            'name'                   => 'Object Empty Season',
            'season'                 => '',
            'match_count'            => 0,
            'match_completion_count' => 0,
        );

        $events = array(
            $array_missing_season,
            $array_null_season,
            $array_empty_season,
            $getter_null_season,
            $getter_empty_season,
            $object_missing_season,
            $object_null_season,
            $object_empty_season,
        );

        $vm = $this->presenter->present( $this->competition(), '2026', $events );

        $this->assertCount( 8, $vm->events );

        // 1. Array with missing season
        $this->assertSame( 1, $vm->events[0]->id );
        $this->assertSame( 'Array Missing Season', $vm->events[0]->name );
        $this->assertSame( '2026', $vm->events[0]->season );
        $this->assertSame(
            'https://example.test/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=1',
            $vm->events[0]->event_link,
        );
        $this->assertTrue( $vm->events[0]->can_send_fixtures );

        // 2. Array with null season
        $this->assertSame( 2, $vm->events[1]->id );
        $this->assertSame( 'Array Null Season', $vm->events[1]->name );
        $this->assertSame( '2026', $vm->events[1]->season );
        $this->assertSame(
            'https://example.test/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=2',
            $vm->events[1]->event_link,
        );
        $this->assertTrue( $vm->events[1]->can_send_fixtures );

        // 3. Array with empty string season
        $this->assertSame( 3, $vm->events[2]->id );
        $this->assertSame( 'Array Empty Season', $vm->events[2]->name );
        $this->assertSame( '2026', $vm->events[2]->season );
        $this->assertSame(
            'https://example.test/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=3',
            $vm->events[2]->event_link,
        );
        $this->assertFalse( $vm->events[2]->can_send_fixtures );

        // 4. Getter returning null
        $this->assertSame( 4, $vm->events[3]->id );
        $this->assertSame( 'Getter Null Season', $vm->events[3]->name );
        $this->assertSame( '2026', $vm->events[3]->season );
        $this->assertSame(
            'https://example.test/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=4',
            $vm->events[3]->event_link,
        );
        $this->assertTrue( $vm->events[3]->can_send_fixtures );

        // 5. Getter returning empty string
        $this->assertSame( 5, $vm->events[4]->id );
        $this->assertSame( 'Getter Empty Season', $vm->events[4]->name );
        $this->assertSame( '2026', $vm->events[4]->season );
        $this->assertSame(
            'https://example.test/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=5',
            $vm->events[4]->event_link,
        );
        $this->assertFalse( $vm->events[4]->can_send_fixtures );

        // 6. Object with missing season property
        $this->assertSame( 6, $vm->events[5]->id );
        $this->assertSame( 'Object Missing Season', $vm->events[5]->name );
        $this->assertSame( '2026', $vm->events[5]->season );
        $this->assertSame(
            'https://example.test/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=6',
            $vm->events[5]->event_link,
        );
        $this->assertTrue( $vm->events[5]->can_send_fixtures );

        // 7. Object with null season property
        $this->assertSame( 7, $vm->events[6]->id );
        $this->assertSame( 'Object Null Season', $vm->events[6]->name );
        $this->assertSame( '2026', $vm->events[6]->season );
        $this->assertSame(
            'https://example.test/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=7',
            $vm->events[6]->event_link,
        );
        $this->assertFalse( $vm->events[6]->can_send_fixtures );

        // 8. Object with empty string season property
        $this->assertSame( 8, $vm->events[7]->id );
        $this->assertSame( 'Object Empty Season', $vm->events[7]->name );
        $this->assertSame( '2026', $vm->events[7]->season );
        $this->assertSame(
            'https://example.test/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=8',
            $vm->events[7]->event_link,
        );
        $this->assertFalse( $vm->events[7]->can_send_fixtures );
    }

    public function test_present_falls_back_to_defaults_for_empty_array_and_bare_object(): void {
        $empty_array = array();
        $bare_object = (object) array();

        $vm = $this->presenter->present( $this->competition(), '2026', array( $empty_array, $bare_object ) );

        $this->assertCount( 2, $vm->events );

        // 1. Empty array
        $this->assertSame( 0, $vm->events[0]->id );
        $this->assertSame( '', $vm->events[0]->name );
        $this->assertSame( '2026', $vm->events[0]->season );
        $this->assertSame(
            'https://example.test/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=0',
            $vm->events[0]->event_link,
        );
        $this->assertFalse( $vm->events[0]->can_send_fixtures );

        // 2. Bare stdClass object
        $this->assertSame( 0, $vm->events[1]->id );
        $this->assertSame( '', $vm->events[1]->name );
        $this->assertSame( '2026', $vm->events[1]->season );
        $this->assertSame(
            'https://example.test/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=0',
            $vm->events[1]->event_link,
        );
        $this->assertFalse( $vm->events[1]->can_send_fixtures );
    }

    public function test_present_filters_invalid_event_items_interspersed_with_valid_items(): void {
        $valid_event_1 = array(
            'id'                     => 10,
            'name'                   => 'First Valid Event',
            'season'                 => '2026',
            'match_count'            => 5,
            'match_completion_count' => 0,
        );

        $valid_event_2 = new Admin_League_Schedule_Event_View_Model(
            id: 20,
            name: 'Second Valid Event',
            season: '2026',
            event_link: '/wp-admin/admin.php?page=racketmanager-league-schedule&competition_id=10&competition_type=league&season=2026&event_id=20',
            can_send_fixtures: false,
        );

        $valid_event_3 = (object) array(
            'id'                     => 30,
            'name'                   => 'Third Valid Event',
            'season'                 => '2026',
            'match_count'            => 0,
            'match_completion_count' => 0,
        );

        $events = array(
            null,
            'string_item',
            42,
            3.14159,
            $valid_event_1,
            false,
            true,
            $valid_event_2,
            null,
            $valid_event_3,
            'another_string',
        );

        $vm = $this->presenter->present( $this->competition(), '2026', $events );

        // Should densely contain only the 3 valid items in exact original relative order
        $this->assertCount( 3, $vm->events );
        $this->assertSame( 10, $vm->events[0]->id );
        $this->assertSame( 'First Valid Event', $vm->events[0]->name );
        $this->assertTrue( $vm->events[0]->can_send_fixtures );

        $this->assertSame( $valid_event_2, $vm->events[1] );
        $this->assertSame( 20, $vm->events[1]->id );
        $this->assertSame( 'Second Valid Event', $vm->events[1]->name );
        $this->assertFalse( $vm->events[1]->can_send_fixtures );

        $this->assertSame( 30, $vm->events[2]->id );
        $this->assertSame( 'Third Valid Event', $vm->events[2]->name );
        $this->assertFalse( $vm->events[2]->can_send_fixtures );

        // Ensure array keys are strictly zero-indexed (dense array)
        $this->assertSame( array( 0, 1, 2 ), array_keys( $vm->events ) );
    }

    public function test_present_resolves_event_link_with_injected_resolver_in_admin_context(): void {
        $resolver = $this->createMock( Manage_Url_Resolver_Interface::class );
        $resolver->expects( $this->once() )
            ->method( 'get_url' )
            ->with(
                'leagues',
                'matches',
                [
                    'competition_id'   => '10',
                    'competition_type' => 'league',
                    'season'           => '2026',
                    'event_id'         => '101',
                ]
            )
            ->willReturn( 'https://example.com/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=101' );

        $presenter = new Admin_League_Schedule_Presenter( $resolver );
        $vm        = $presenter->present(
            $this->competition(),
            '2026',
            [
                [
                    'id'                     => 101,
                    'name'                   => 'Premier Division',
                    'season'                 => '2026',
                    'match_count'            => 10,
                    'match_completion_count' => 0,
                ],
            ]
        );

        $this->assertCount( 1, $vm->events );
        $this->assertSame(
            'https://example.com/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=101',
            $vm->events[0]->event_link
        );
    }

    public function test_present_resolves_event_link_with_injected_resolver_in_portal_context(): void {
        $resolver = $this->createMock( Manage_Url_Resolver_Interface::class );
        $resolver->expects( $this->once() )
            ->method( 'get_url' )
            ->with(
                'leagues',
                'matches',
                [
                    'competition_id'   => '10',
                    'competition_type' => 'league',
                    'season'           => '2026',
                    'event_id'         => '102',
                ]
            )
            ->willReturn( 'https://example.com/manage/leagues/matches?competition_id=10&competition_type=league&season=2026&event_id=102' );

        $presenter = new Admin_League_Schedule_Presenter( $resolver );
        $vm        = $presenter->present(
            $this->competition(),
            '2026',
            [
                [
                    'id'                     => 102,
                    'name'                   => 'Division One',
                    'season'                 => '2026',
                    'match_count'            => 8,
                    'match_completion_count' => 0,
                ],
            ]
        );

        $this->assertCount( 1, $vm->events );
        $this->assertSame(
            'https://example.com/manage/leagues/matches?competition_id=10&competition_type=league&season=2026&event_id=102',
            $vm->events[0]->event_link
        );
    }

    public function test_present_generates_correct_routes_with_real_url_resolver_in_admin_context(): void {
        $mapper   = new Manage_Route_Mapper();
        $resolver = new Manage_Url_Resolver( $mapper, force_portal_context: false );

        $presenter = new Admin_League_Schedule_Presenter( $resolver );
        $vm        = $presenter->present(
            $this->competition(),
            '2026',
            [
                [
                    'id'   => 45,
                    'name' => 'Championship',
                ],
            ]
        );

        $this->assertCount( 1, $vm->events );
        $this->assertSame(
            admin_url( 'admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=45' ),
            $vm->events[0]->event_link
        );
    }

    public function test_present_generates_correct_routes_with_real_url_resolver_in_portal_context(): void {
        $mapper   = new Manage_Route_Mapper();
        $resolver = new Manage_Url_Resolver( $mapper, force_portal_context: true );

        $presenter = new Admin_League_Schedule_Presenter( $resolver );
        $vm        = $presenter->present(
            $this->competition(),
            '2026',
            [
                [
                    'id'   => 45,
                    'name' => 'Championship',
                ],
            ]
        );

        $this->assertCount( 1, $vm->events );
        $this->assertSame(
            home_url( '/manage/leagues/matches?competition_id=10&competition_type=league&season=2026&event_id=45' ),
            $vm->events[0]->event_link
        );
    }

    public function test_present_falls_back_to_public_api_manage_url_when_resolver_is_null(): void {
        $presenter = new Admin_League_Schedule_Presenter( null );
        $vm        = $presenter->present(
            $this->competition(),
            '2026',
            [
                [
                    'id'   => 77,
                    'name' => 'Mixed League',
                ],
            ]
        );

        $this->assertCount( 1, $vm->events );
        // In PHPUnit environment with default stubs, Public_Api::manage_url() resolves to admin URL
        $this->assertSame(
            'https://example.test/wp-admin/admin.php?page=racketmanager-leagues&view=matches&competition_id=10&competition_type=league&season=2026&event_id=77',
            $vm->events[0]->event_link
        );
    }

    private function competition(): Competition {
        return new Competition( name: 'Leagues', type: 'league', age_group: 'open', id: 10 );
    }
}
