<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Admin\Controllers;

use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\Controllers\Admin_Redirect_Url_Builder;
use Racketmanager\Admin\Controllers\Admin_Redirect_Support;
use Racketmanager\Admin\Controllers\Tournament_Redirect_Url_Builder;
use Racketmanager\Application\Ports\Manage_Url_Resolver_Interface;

final class Tournament_Redirect_Url_Builder_Test extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        Admin_Redirect_Support::set_resolver( null );
    }

    protected function tearDown(): void {
        Admin_Redirect_Support::set_resolver( null );
        parent::tearDown();
    }

    public function test_setup_view_forces_view_and_preserves_season(): void {
        $url = Tournament_Redirect_Url_Builder::tournament_setup_view(
            array(
                'page' => 'racketmanager-tournaments',
                'view' => 'other',
            ),
            array( 'season' => '2026' ),
            5
        );

        self::assertSame( 'https://example.test/wp-admin/admin.php?page=racketmanager-tournaments&view=setup&tournament=5&season=2026', $url );
    }

    public function test_plan_view_merges_flags(): void {
        $url = Tournament_Redirect_Url_Builder::tournament_plan_view(
            array( 'page' => 'racketmanager-tournaments' ),
            array(),
            6,
            array( 'saved' => '1' )
        );

        self::assertSame( 'https://example.test/wp-admin/admin.php?page=racketmanager-tournaments&view=plan&tournament=6&saved=1', $url );
    }

    public function test_modify_uses_default_page_and_flags(): void {
        $url = Tournament_Redirect_Url_Builder::tournament_modify( array(), 9, array( 'tab' => 'general' ) );

        self::assertSame( 'https://example.test/wp-admin/admin.php?page=racketmanager-tournaments&view=modify&tournament=9&tab=general', $url );
    }

    public function test_competitions_screen_keeps_age_group_and_extra_args(): void {
        $url = Tournament_Redirect_Url_Builder::tournament_competitions_screen(
            array(
                'page'      => '',
                'age_group' => 'open',
            ),
            array( 'tournament' => 3 )
        );

        self::assertSame( 'https://example.test/wp-admin/admin.php?page=racketmanager-tournaments&view=competitions&age_group=open&tournament=3', $url );
    }

    public function test_resolver_injection_from_original_builder_affects_tournament_builder(): void {
        $resolver = $this->createMock( Manage_Url_Resolver_Interface::class );
        $resolver->expects( self::once() )
            ->method( 'is_portal_context' )
            ->willReturn( true );
        $resolver->expects( self::once() )
            ->method( 'get_url' )
            ->with( 'tournaments', 'draw', array( 'tournament' => 1, 'league' => 2, 'tab' => 'draw' ) )
            ->willReturn( 'https://portal.test/tournaments/draw?tournament=1&league=2&tab=draw' );

        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $url = Tournament_Redirect_Url_Builder::tournament_draw_view(
            array( 'page' => 'racketmanager-tournaments' ),
            array(),
            'draw',
            1,
            2,
            'draw'
        );

        self::assertSame( 'https://portal.test/tournaments/draw?tournament=1&league=2&tab=draw', $url );
    }
}
