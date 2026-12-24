<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Admin\Controllers;

use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\Controllers\Admin_Redirect_Url_Builder;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Route_Mapper;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Url_Resolver;

final class Admin_Redirect_Url_Builder_Test extends TestCase {

    protected function tearDown(): void {
        Admin_Redirect_Url_Builder::set_resolver( null );
        parent::tearDown();
    }

    public function test_club_screen_in_admin_context(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: false );
        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $url = Admin_Redirect_Url_Builder::club_screen(
            [
                'page'    => 'racketmanager-clubs',
                'view'    => 'club',
                'club_id' => '15',
            ]
        );

        $this->assertStringContainsString( 'admin.php', $url );
        $this->assertStringContainsString( 'page=racketmanager-clubs', $url );
        $this->assertStringContainsString( 'view=club', $url );
        $this->assertStringContainsString( 'club_id=15', $url );
    }

    public function test_club_screen_in_portal_context(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: true );
        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $url = Admin_Redirect_Url_Builder::club_screen(
            [
                'page'    => 'racketmanager-clubs',
                'view'    => 'club',
                'club_id' => '15',
            ]
        );

        $this->assertSame( home_url( '/manage/clubs/club?club_id=15' ), $url );
    }

    public function test_index_screen_in_admin_context(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: false );
        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $url = Admin_Redirect_Url_Builder::index_screen(
            [
                'page'      => 'racketmanager',
                'age_group' => 'seniors',
            ]
        );

        $this->assertStringContainsString( 'admin.php', $url );
        $this->assertStringContainsString( 'page=racketmanager', $url );
        $this->assertStringContainsString( 'age_group=seniors', $url );
    }

    public function test_index_screen_in_portal_context(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: true );
        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $url = Admin_Redirect_Url_Builder::index_screen(
            [
                'page'      => 'racketmanager',
                'age_group' => 'seniors',
            ]
        );

        $this->assertSame( home_url( '/manage/competitions?age_group=seniors' ), $url );
    }

    public function test_players_screen_in_admin_context(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: false );
        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $url = Admin_Redirect_Url_Builder::players_screen(
            [
                'page'      => 'racketmanager-players',
                'view'      => 'player',
                'player_id' => '42',
            ]
        );

        $this->assertStringContainsString( 'admin.php', $url );
        $this->assertStringContainsString( 'page=racketmanager-players', $url );
        $this->assertStringContainsString( 'view=player', $url );
        $this->assertStringContainsString( 'player_id=42', $url );
    }

    public function test_players_screen_in_portal_context(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: true );
        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $url = Admin_Redirect_Url_Builder::players_screen(
            [
                'page'      => 'racketmanager-players',
                'view'      => 'player',
                'player_id' => '42',
            ]
        );

        $this->assertSame( home_url( '/manage/players/player?player_id=42' ), $url );
    }

    public function test_results_screen_in_admin_context(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: false );
        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $url = Admin_Redirect_Url_Builder::results_screen(
            [
                'page' => 'racketmanager-results',
                'tab'  => 'resultschecker',
            ]
        );

        $this->assertStringContainsString( 'admin.php', $url );
        $this->assertStringContainsString( 'page=racketmanager-results', $url );
        $this->assertStringContainsString( 'tab=resultschecker', $url );
    }

    public function test_results_screen_in_portal_context(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: true );
        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $url = Admin_Redirect_Url_Builder::results_screen(
            [
                'page' => 'racketmanager-results',
                'tab'  => 'resultschecker',
            ]
        );

        $this->assertSame( home_url( '/manage/results?tab=resultschecker' ), $url );
    }

    public function test_season_screen_in_admin_context(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: false );
        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $url = Admin_Redirect_Url_Builder::season_screen(
            [
                'page' => 'racketmanager-seasons',
            ]
        );

        $this->assertStringContainsString( 'admin.php', $url );
        $this->assertStringContainsString( 'page=racketmanager-seasons', $url );
    }

    public function test_season_screen_in_portal_context(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: true );
        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $url = Admin_Redirect_Url_Builder::season_screen(
            [
                'page' => 'racketmanager-seasons',
            ]
        );

        $this->assertSame( home_url( '/manage/seasons' ), $url );
    }

    public function test_finances_screen_in_admin_context(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: false );
        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $url = Admin_Redirect_Url_Builder::finances_screen(
            [
                'page' => 'racketmanager-finances',
                'view' => 'charges',
            ]
        );

        $this->assertStringContainsString( 'admin.php', $url );
        $this->assertStringContainsString( 'page=racketmanager-finances', $url );
        $this->assertStringContainsString( 'view=charges', $url );
    }

    public function test_finances_screen_in_portal_context(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: true );
        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $url = Admin_Redirect_Url_Builder::finances_screen(
            [
                'page' => 'racketmanager-finances',
                'view' => 'charges',
            ]
        );

        $this->assertSame( home_url( '/manage/finances/charges' ), $url );
    }

    public function test_options_screen_in_admin_context(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: false );
        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $url = Admin_Redirect_Url_Builder::options_screen(
            [
                'page' => 'racketmanager-settings',
                'tab'  => 'billing',
            ]
        );

        $this->assertStringContainsString( 'admin.php', $url );
        $this->assertStringContainsString( 'page=racketmanager-settings', $url );
        $this->assertStringContainsString( 'tab=billing', $url );
    }

    public function test_options_screen_in_portal_context(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: true );
        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $url = Admin_Redirect_Url_Builder::options_screen(
            [
                'page' => 'racketmanager-settings',
                'tab'  => 'billing',
            ]
        );

        $this->assertSame( home_url( '/manage/settings?tab=billing' ), $url );
    }

    public function test_import_screen_in_admin_context(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: false );
        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $url = Admin_Redirect_Url_Builder::import_screen(
            [
                'page' => 'racketmanager-import',
            ]
        );

        $this->assertStringContainsString( 'admin.php', $url );
        $this->assertStringContainsString( 'page=racketmanager-import', $url );
    }

    public function test_import_screen_in_portal_context(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: true );
        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $url = Admin_Redirect_Url_Builder::import_screen(
            [
                'page' => 'racketmanager-import',
            ]
        );

        $this->assertSame( home_url( '/manage/import' ), $url );
    }

    private function portal_resolver( string $section ): Manage_Url_Resolver {
        $vars = new class( $section ) implements \Racketmanager\Application\Ports\Query_Vars_Interface {
            public function __construct( private string $section ) {}
            public function get( string $key, mixed $fallback = null ): mixed {
                return match ( $key ) {
                    'rm_manage'  => '1',
                    'rm_section' => $this->section,
                    default      => $fallback,
                };
            }
            public function has( string $key ): bool {
                return null !== $this->get( $key );
            }
            public function set( string $key, mixed $value ): void {}
            public function all(): array {
                return array();
            }
        };
        return new Manage_Url_Resolver( new Manage_Route_Mapper(), $vars );
    }

    public function test_competition_screen_portal_cups_section_stays_in_cups(): void {
        Admin_Redirect_Url_Builder::set_resolver( $this->portal_resolver( 'cups' ) );
        $url = Admin_Redirect_Url_Builder::competition_screen( array( 'view' => 'modify', 'competition_id' => '7' ) );
        $this->assertSame( home_url( '/manage/cups/modify?competition_id=7' ), $url );
    }

    public function test_competition_screen_portal_leagues_section_stays_in_leagues(): void {
        Admin_Redirect_Url_Builder::set_resolver( $this->portal_resolver( 'leagues' ) );
        $url = Admin_Redirect_Url_Builder::competition_screen( array( 'view' => 'modify', 'competition_id' => '7' ) );
        $this->assertSame( home_url( '/manage/leagues/modify?competition_id=7' ), $url );
    }

    public function test_competition_screen_query_page_beats_portal_section(): void {
        Admin_Redirect_Url_Builder::set_resolver( $this->portal_resolver( 'cups' ) );
        $url = Admin_Redirect_Url_Builder::competition_screen( array( 'page' => 'racketmanager-leagues', 'view' => 'modify' ) );
        $this->assertSame( home_url( '/manage/leagues/modify' ), $url );
    }

    public function test_competition_screen_extra_page_beats_portal_section(): void {
        Admin_Redirect_Url_Builder::set_resolver( $this->portal_resolver( 'cups' ) );
        $url = Admin_Redirect_Url_Builder::competition_screen( array( 'view' => 'modify' ), array( 'page' => 'racketmanager-leagues' ) );
        $this->assertSame( home_url( '/manage/leagues/modify' ), $url );
    }

    public function test_competition_screen_type_hint_used_when_section_unknown_and_not_leaked(): void {
        Admin_Redirect_Url_Builder::set_resolver( $this->portal_resolver( '' ) );
        $url = Admin_Redirect_Url_Builder::competition_screen( array( 'view' => 'modify' ), array(), fn(): string => 'cup' );
        $this->assertSame( home_url( '/manage/cups/modify' ), $url );
    }

    public function test_competition_screen_lazy_hint_not_called_when_section_known_or_page_given(): void {
        $calls = 0;
        $hint  = function () use ( &$calls ): string {
            ++$calls;
            return 'cup';
        };
        Admin_Redirect_Url_Builder::set_resolver( $this->portal_resolver( 'leagues' ) );
        Admin_Redirect_Url_Builder::competition_screen( array( 'view' => 'modify' ), array(), $hint );
        Admin_Redirect_Url_Builder::competition_screen( array( 'page' => 'racketmanager-cups' ), array(), $hint );
        $this->assertSame( 0, $calls );
    }

    public function test_competition_screen_unknown_section_and_no_hint_defaults_to_leagues(): void {
        Admin_Redirect_Url_Builder::set_resolver( $this->portal_resolver( '' ) );
        $url = Admin_Redirect_Url_Builder::competition_screen( array( 'view' => 'modify' ), array(), fn(): string => '' );
        $this->assertSame( home_url( '/manage/leagues/modify' ), $url );
    }

    public function test_competition_screen_admin_context_without_page_defaults_to_leagues(): void {
        Admin_Redirect_Url_Builder::set_resolver( new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: false ) );
        $url = Admin_Redirect_Url_Builder::competition_screen( array( 'view' => 'modify' ) );
        $this->assertStringContainsString( 'page=racketmanager-leagues', $url );
    }
}
