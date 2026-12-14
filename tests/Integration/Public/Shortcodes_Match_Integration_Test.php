<?php
declare( strict_types=1 );

namespace Racketmanager\Public { // phpcs:ignore Universal.Namespaces.DisallowCurlyBraceSyntax.Forbidden
    if ( ! function_exists( 'Racketmanager\Public\shortcode_atts' ) ) {
        function shortcode_atts( array $pairs, array $atts, string $shortcode = '' ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
            return array_merge( $pairs, $atts );
        }
    }
}

namespace Racketmanager\Services\Fixture { // phpcs:ignore Universal.Namespaces.OneDeclarationPerFile.MultipleFound, Universal.Namespaces.DisallowCurlyBraceSyntax.Forbidden
    if ( ! function_exists( 'Racketmanager\Services\Fixture\home_url' ) ) {
        function home_url( string $path = '' ): string {
            return 'https://example.com' . $path;
        }
    }
}

namespace Racketmanager\Tests\Integration\Public { // phpcs:ignore Universal.Namespaces.OneDeclarationPerFile.MultipleFound, Universal.Namespaces.DisallowCurlyBraceSyntax.Forbidden
    use Racketmanager\Application\Fixture\Ports\Fixture_Detail_Service_Interface;
        use Racketmanager\Application\Competition\Ports\Competition_Event_Reader_Interface;
    use Racketmanager\Application\Competition\Ports\Competition_Event_Removal_Interface;
    use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
    use Racketmanager\Application\Club\Ports\Team_Service_Interface;
    use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
    use PHPUnit\Framework\TestCase;
    use Racketmanager\Application\Matches\Queries\Get_Daily_Matches_Handler;
    use Racketmanager\Application\Matches\Queries\Get_Latest_Results_Handler;
    use Racketmanager\Application\Matches\Queries\Get_Match_Detail_Handler;
    use Racketmanager\Application\Matches\Queries\Get_Match_Header_Handler;
    use Racketmanager\Application\Matches\Queries\Get_Match_Score_Handler;
    use Racketmanager\Domain\Competition\Competition;
    use Racketmanager\Domain\Competition\Competition_Type;
    use Racketmanager\Domain\Competition\Event;
    use Racketmanager\Domain\Competition\League;
    use Racketmanager\Domain\DTO\Fixture\Fixture_Details_DTO;
    use Racketmanager\Application\Ports\Option_Gateway_Interface;
    use Racketmanager\Domain\Fixture\Fixture;
    use Racketmanager\Domain\Fixture\Fixture_Factory;
    use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
    use Racketmanager\Infrastructure\Wordpress\Shortcodes\Matches_Shortcode_Adapter;
    use Racketmanager\Presentation\Presenters\Club_Presenter;
    use Racketmanager\Presentation\Presenters\Match_Shortcode_Presenter;
    use Racketmanager\Presentation\Presenters\Fixture_Presenter;
    use Racketmanager\Presentation\Presenters\Matches_List_Presenter;
    use Racketmanager\Presentation\Presenters\Player_Presenter;
    use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
    use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
    use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
    use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
    use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
    use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
    use Racketmanager\Services\Competition_Service;
    use Racketmanager\Services\Fixture\Fixture_Detail_Service;
    use Racketmanager\Services\Fixture\Fixture_Link_Service;
    use Racketmanager\Services\Fixture\Fixture_Permission_Service;
    use Racketmanager\Services\Player_Service;
    use Racketmanager\Services\Registration_Service;
    use Racketmanager\Services\Tournament_Service;
    use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
    use Racketmanager\Application\Ports\View_Renderer_Interface;
    use Racketmanager\Tests\Helpers\Competition_Test_Factory;
    use Racketmanager\Tests\Helpers\Creates_Test_Container;
    use Racketmanager\Tests\Helpers\League_Test_Factory;

    #[AllowMockObjectsWithoutExpectations]
    // phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed
    class Shortcodes_Match_Integration_Test extends TestCase {
 // phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed
        use Creates_Test_Container;

        private $container;
        private $shortcode;
        private array $rendered = [];

        public function test_shortcode_flow_with_real_detail_service(): void {
            $result = $this->shortcode->show_match_header( [ 'id' => 123 ] );

            $this->assertEquals( 'header_html', $result );
            $this->assertSame( 'match/match-header', $this->rendered['path'] );
            $this->assertSame( 'Premier League', $this->rendered['vars']['model']->league_name );
            $this->assertSame( 'Premier League', $this->rendered['vars']['model']->league_title );
            $this->assertSame( 123, $this->rendered['vars']['model']->id );
            $this->assertInstanceOf( Fixture_Details_DTO::class, $this->rendered['vars']['dto'] );
            $this->assertInstanceOf( Fixture::class, $this->rendered['vars']['match'] );
        }

        protected function setUp(): void {

            $this->container = $this->create_test_container(
                [
                    '1' => [ 'name' => 'Home Team', 'type' => 'T' ],
                    '2' => [ 'name' => 'Away Team', 'type' => 'T' ],
                ]
            );

            $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
            $league_repo  = $this->createMock( League_Repository_Interface::class );
            $team_repo    = $this->createMock( Team_Repository_Interface::class );
            $rubber_repo  = $this->createMock( Rubber_Repository_Interface::class );
            $club_repo    = $this->createMock( Club_Repository_Interface::class );

            $competition_service = $this->createStub( Competition_Service::class );
            $team_service        = $this->container->get( Team_Service_Interface::class );
            $registration_service = $this->createStub( Registration_Service::class );
            $permission_service   = new Fixture_Permission_Service(
                $fixture_repo,
                $league_repo,
                $team_repo,
                $club_repo,
                $registration_service,
                []
            );
            $link_service         = new Fixture_Link_Service( $this->createMock( Tournament_Service::class ) );

            $detail_service = new Fixture_Detail_Service(
                $fixture_repo,
                $league_repo,
                $team_repo,
                $rubber_repo,
                $competition_service,
                $team_service,
                $permission_service,
                $link_service
            );

            $this->container->set( Fixture_Detail_Service_Interface::class, $detail_service );
            $this->container->set( Fixture_Repository_Interface::class, $fixture_repo );
            $this->container->set( Competition_Service::class, $competition_service );
            $this->container->set( Competition_Event_Reader_Interface::class, $competition_service );
            $this->container->set( Competition_Event_Removal_Interface::class, $competition_service );
            $this->container->set( Registration_Service_Interface::class, $registration_service );

            $fixture = Fixture_Factory::from_object(
                (object) [
                    'id'        => 123,
                    'league_id' => 10,
                    'home_team' => '1',
                    'away_team' => '2',
                    'date'      => '2026-04-11 03:30',
                    'season'    => '2026',
                ]
            );
            $fixture_repo->method( 'find_by_id' )->willReturn( $fixture );

            $league = $this->createMock( League::class );
            $league->method( 'get_id' )->willReturn( 10 );
            $league->method( 'get_event_id' )->willReturn( 20 );
            League_Test_Factory::set_property( $league, 'title', 'Premier League' );
            $league_repo->method( 'find_by_id' )->willReturn( $league );

            $event = $this->getMockBuilder( Event::class )->disableOriginalConstructor()->onlyMethods( array( 'get_id', 'get_competition_id' ) )->getMock();
            $event->method( 'get_id' )->willReturn( 20 );
            $event->method( 'get_competition_id' )->willReturn( 30 );
            $event->set_name( 'Men\'s Singles' );
            $competition_service->method( 'get_event_by_id' )->willReturn( $event );

            $competition = Competition_Test_Factory::create(
                id: 30,
                type: Competition_Type::LEAGUE
            );
            $competition_service->method( 'get_by_id' )->willReturn( $competition );

            $renderer = $this->createStub( View_Renderer_Interface::class );
            $renderer->method( 'render_to_string' )->willReturnCallback(
                function ( string $path, $vm, array $vars ): string {
                    $this->rendered = [ 'path' => $path, 'vars' => $vars ];

                    return 'header_html';
                }
            );
            $this->shortcode = new Matches_Shortcode_Adapter(
                $this->createStub( Get_Daily_Matches_Handler::class ),
                $this->createStub( Get_Latest_Results_Handler::class ),
                $this->createStub( Matches_List_Presenter::class ),
                new Get_Match_Score_Handler( $detail_service ),
                new Get_Match_Header_Handler( $detail_service ),
                new Get_Match_Detail_Handler( $detail_service, $this->createStub( Player_Service::class ), $this->createStub( Rubber_Repository_Interface::class ) ),
                new Match_Shortcode_Presenter( new Shortcode_View_Presenter( new Shortcode_Template_Renderer( $renderer, new Club_Presenter(), new Player_Presenter() ) ), new Fixture_Presenter( $link_service, $this->createStub( Option_Gateway_Interface::class ), $renderer ), $this->createStub( Player_Service::class ) ),
                new Wp_Http_Request(),
                new \Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler( $this->createStub( \Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface::class ), $this->createStub( \Racketmanager\Application\Club\Ports\Team_Service_Interface::class ), $this->createStub( \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface::class ), $this->createStub( \Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface::class ), $this->createStub( \Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface::class ), new \Racketmanager\Application\Fixture\Queries\Fixture_Club_Membership_Query( $this->createStub( \Racketmanager\Domain\Club\Ports\Club_Repository_Interface::class ) ) ),
                $this->createStub( \Racketmanager\Application\Ports\Current_User_Interface::class )
            );
            $this->container->set( Matches_Shortcode_Adapter::class, fn() => $this->shortcode );
        }
    }
}
