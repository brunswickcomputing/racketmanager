<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Player\Ports\Player_Roster_Policy_Interface;
use Racketmanager\Application\Ports\Manage_Url_Resolver_Interface;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Infrastructure\Wordpress\Bootstrap\Plugin_Bootstrap;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Route_Mapper;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Url_Resolver;
use Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher;
use Racketmanager\Public_Api;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use Racketmanager\Tests\Support\Test_Lifecycle_Resetter;

#[AllowMockObjectsWithoutExpectations]
final class Template_Tags_Decoupling_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private const HELPER_RUNNER = __DIR__ . '/Infrastructure/Wordpress/Templates/Fixtures/template_tags_helper_runner.php';

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        Template_Tag_Dispatcher::set_container( null );
        Plugin_Bootstrap::reset();
        Test_Lifecycle_Resetter::reset_public_api();
    }

    protected function tearDown(): void {
        Template_Tag_Dispatcher::set_container( null );
        Plugin_Bootstrap::reset();
        Test_Lifecycle_Resetter::reset_public_api();
        $this->restore_globals();
        parent::tearDown();
    }

    /**
     * Executes the child process runner running the real template-tags.php.
     *
     * @param string $scenario
     * @return array<string, mixed>
     */
    private function run_helper_runner( string $scenario ): array {
        $payload = json_encode( [ 'scenario' => $scenario ], JSON_THROW_ON_ERROR );
        $command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( self::HELPER_RUNNER ) . ' ' . escapeshellarg( $payload );

        $process = proc_open( $command, [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
        $this->assertIsResource( $process );
        $stdout = (string) stream_get_contents( $pipes[1] );
        $stderr = (string) stream_get_contents( $pipes[2] );
        fclose( $pipes[1] );
        fclose( $pipes[2] );
        $exit = proc_close( $process );

        $this->assertSame( 0, $exit, 'Helper runner failed: ' . $stderr . $stdout );
        $decoded = json_decode( $stdout, true, 512, JSON_THROW_ON_ERROR );
        $this->assertIsArray( $decoded );
        return $decoded;
    }

    public function test_real_template_tags_no_container_and_no_global(): void {
        $result = $this->run_helper_runner( 'no_container_no_global' );

        $this->assertFalse( $result['is_lta_required'] );
        $this->assertFalse( $result['is_portal_context'] );
        $this->assertSame( 'http://example.com/wp-admin/admin.php?page=racketmanager-clubs&view=club&club_id=10', $result['manage_url'] );
    }

    public function test_real_template_tags_resolves_via_bootstrap_roster_policy(): void {
        $result = $this->run_helper_runner( 'bootstrap_container_policy' );

        $this->assertTrue( $result['is_lta_required'] );
    }

    public function test_real_template_tags_resolves_via_bootstrap_option_service(): void {
        $result = $this->run_helper_runner( 'bootstrap_container_option_service' );

        $this->assertTrue( $result['is_lta_required'] );
    }

    public function test_real_template_tags_policy_takes_precedence_over_option_service(): void {
        $result = $this->run_helper_runner( 'policy_takes_precedence_over_option_service' );

        $this->assertTrue( $result['is_lta_required'] );
    }

    public function test_real_template_tags_resolves_via_public_api_container(): void {
        $result = $this->run_helper_runner( 'public_api_container_resolution' );

        $this->assertTrue( $result['is_portal_context'] );
        $this->assertSame( 'http://example.com/manage/competitions', $result['manage_url'] );
    }

    public function test_real_template_tags_resolves_via_dispatcher_container_override(): void {
        $result = $this->run_helper_runner( 'dispatcher_container_override' );

        $this->assertTrue( $result['is_portal_context'] );
        $this->assertSame( 'http://example.com/manage/clubs/club?club_id=99', $result['manage_url'] );
    }

    public function test_real_template_tags_absent_services_in_container_falls_back_gracefully(): void {
        $result = $this->run_helper_runner( 'absent_services_in_container' );

        $this->assertFalse( $result['is_lta_required'] );
        $this->assertFalse( $result['is_portal_context'] );
        $this->assertSame( 'http://example.com/wp-admin/admin.php?page=racketmanager-clubs', $result['manage_url'] );
    }

    public function test_real_template_tags_ignores_legacy_global_racketmanager(): void {
        $result = $this->run_helper_runner( 'global_racketmanager_ignored' );

        $this->assertFalse( $result['is_lta_required'] );
        $this->assertFalse( $result['is_portal_context'] );
        $this->assertSame( 'http://example.com/wp-admin/admin.php?page=racketmanager-clubs', $result['manage_url'] );
    }

    public function test_manage_url_resolves_portal_or_admin_urls(): void {
        // Without container: falls back to admin URL via route mapper.
        $admin_url = Public_Api::manage_url( 'clubs', 'club', [ 'club_id' => 12 ] );
        $this->assertStringContainsString( 'admin.php', $admin_url );
        $this->assertStringContainsString( 'page=racketmanager-clubs', $admin_url );
        $this->assertStringContainsString( 'view=club', $admin_url );
        $this->assertStringContainsString( 'club_id=12', $admin_url );

        // With container and portal resolver.
        $container = new \Racketmanager\Services\Container\Simple_Container();
        $resolver  = new \Racketmanager\Infrastructure\Wordpress\Routing\Manage_Url_Resolver(
            new \Racketmanager\Infrastructure\Wordpress\Routing\Manage_Route_Mapper(),
            force_portal_context: true
        );
        $container->set( \Racketmanager\Application\Ports\Manage_Url_Resolver_Interface::class, fn() => $resolver );

        Public_Api::init( $container );

        $portal_url = Public_Api::manage_url( 'clubs', 'club', [ 'club_id' => 12 ] );
        $this->assertSame( home_url( '/manage/clubs/club?club_id=12' ), $portal_url );

        $portal_comp_url = Public_Api::manage_url( 'competitions' );
        $this->assertSame( home_url( '/manage/competitions' ), $portal_comp_url );
    }

    public function test_manage_url_and_portal_context_resolve_without_global_racketmanager(): void {
        global $racketmanager;
        $racketmanager = null;

        $container = new Simple_Container();
        $resolver  = new Manage_Url_Resolver(
            new Manage_Route_Mapper(),
            force_portal_context: true
        );
        $container->set( Manage_Url_Resolver_Interface::class, fn() => $resolver );

        Public_Api::init( $container );

        $this->assertTrue( Public_Api::is_manage_portal_context() );
        $url = Public_Api::manage_url( 'clubs', 'club', [ 'club_id' => 42 ] );
        $this->assertSame( home_url( '/manage/clubs/club?club_id=42' ), $url );
    }

    public function test_manage_url_and_portal_context_resolve_directly_via_plugin_bootstrap(): void {
        global $racketmanager;
        $racketmanager = null;

        $container = new Simple_Container();
        $resolver  = new Manage_Url_Resolver(
            new Manage_Route_Mapper(),
            force_portal_context: true
        );
        $container->set( Manage_Url_Resolver_Interface::class, fn() => $resolver );

        Plugin_Bootstrap::set_container( $container );

        $this->assertTrue( Public_Api::is_manage_portal_context() );
        $url = Public_Api::manage_url( 'leagues' );
        $this->assertSame( home_url( '/manage/leagues' ), $url );
    }

    public function test_container_takes_precedence_over_global_racketmanager(): void {
        $container_resolver = new Manage_Url_Resolver(
            new Manage_Route_Mapper(),
            force_portal_context: true
        );
        $container = new Simple_Container();
        $container->set( Manage_Url_Resolver_Interface::class, fn() => $container_resolver );
        Public_Api::init( $container );

        global $racketmanager;
        $racketmanager = (object) [ 'ignored' => true ];

        $this->assertTrue( Public_Api::is_manage_portal_context() );
        $this->assertStringContainsString( '/manage/clubs', Public_Api::manage_url( 'clubs' ) );
    }

    public function test_is_lta_number_required_resolves_via_policy_interface_in_container_without_global(): void {
        global $racketmanager;
        $racketmanager = null;

        $policy = $this->createMock( Player_Roster_Policy_Interface::class );
        $policy->expects( $this->once() )
            ->method( 'is_lta_number_required' )
            ->willReturn( true );

        $container = new Simple_Container();
        $container->set( Player_Roster_Policy_Interface::class, fn() => $policy );
        Public_Api::init( $container );

        $this->assertTrue( Public_Api::is_lta_number_required() );
    }

    public function test_is_lta_number_required_resolves_via_option_service_in_container_without_global(): void {
        global $racketmanager;
        $racketmanager = null;

        $gateway = $this->createMock( Option_Gateway_Interface::class );
        $gateway->method( 'get_option' )
            ->willReturnCallback( function( string $option, mixed $default = null ) {
                if ( $option === 'racketmanager' ) {
                    return [ 'rosters' => [ 'btm' => '1' ] ];
                }
                return $default;
            } );

        $option_service = new Option_Service( $gateway );

        $container = new Simple_Container();
        $container->set( Option_Service::class, fn() => $option_service );
        Public_Api::init( $container );

        $this->assertTrue( Public_Api::is_lta_number_required() );
    }

    public function test_is_lta_number_required_policy_takes_precedence_over_option_service_in_container(): void {
        global $racketmanager;
        $racketmanager = null;

        $policy = $this->createMock( Player_Roster_Policy_Interface::class );
        $policy->method( 'is_lta_number_required' )->willReturn( true );

        $gateway = $this->createMock( Option_Gateway_Interface::class );
        $gateway->method( 'get_option' )
            ->willReturnCallback( fn( string $opt, mixed $def = null ) => $opt === 'racketmanager' ? [ 'rosters' => [ 'btm' => '' ] ] : $def );
        $option_service = new Option_Service( $gateway );

        $container = new Simple_Container();
        $container->set( Player_Roster_Policy_Interface::class, fn() => $policy );
        $container->set( Option_Service::class, fn() => $option_service );
        Public_Api::init( $container );

        $this->assertTrue( Public_Api::is_lta_number_required() );
    }

    public function test_is_lta_number_required_ignores_legacy_global_when_container_has_no_service(): void {
        $container = new Simple_Container();
        Public_Api::init( $container );

        $GLOBALS['wp_stubs_is_lta_number_required'] = true;
        $this->assertFalse( Public_Api::is_lta_number_required() );
        unset( $GLOBALS['wp_stubs_is_lta_number_required'] );

        global $racketmanager;
        $legacy_service = $this->createMock( Option_Service::class );
        $legacy_service->method( 'is_lta_number_required' )->willReturn( true );

        $racketmanager = (object) [ 'option_service' => $legacy_service ];

        $this->assertFalse( Public_Api::is_lta_number_required() );

        // Legacy options array is also ignored
        $racketmanager = new class {
            public function get_options( string $type ): array {
                return $type === 'rosters' ? [ 'btm' => '1' ] : [];
            }
        };

        $this->assertFalse( Public_Api::is_lta_number_required() );
    }

    public function test_is_lta_number_required_returns_false_when_no_container_and_no_global(): void {
        global $racketmanager;
        $racketmanager = null;
        Test_Lifecycle_Resetter::reset_public_api();

        $this->assertFalse( Public_Api::is_lta_number_required() );
    }
}
