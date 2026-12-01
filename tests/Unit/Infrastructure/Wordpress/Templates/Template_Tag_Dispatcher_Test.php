<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Templates;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Club_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Shortcode_Registrar;
use Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher;
use Racketmanager\Services\Container\Simple_Container;

#[AllowMockObjectsWithoutExpectations]
final class Template_Tag_Dispatcher_Test extends TestCase {
    private const FIXTURE_DIR = __DIR__ . '/Fixtures';

    protected function tearDown(): void {
        Template_Tag_Dispatcher::set_container( null );
        unset(
            $GLOBALS['wp_stubs_added_filters']['pre_do_shortcode_tag'],
            $GLOBALS['wp_stubs_added_filters']['do_shortcode_tag'],
            $GLOBALS['shortcode_tags']['club'],
            $GLOBALS['wp_stubs_added_shortcodes']['club']
        );
        parent::tearDown();
    }

    public function test_map_mirrors_shortcode_registrar_definitions(): void {
        $map = Template_Tag_Dispatcher::get_map();

        $this->assertCount( count( Shortcode_Registrar::SHORTCODE_DEFINITIONS ), $map );
        foreach ( Shortcode_Registrar::SHORTCODE_DEFINITIONS as [ $tag, $class, $method ] ) {
            $this->assertSame( [ $class, $method ], $map[ $tag ] );
        }
    }

    public function test_render_dispatches_directly_to_adapter_method(): void {
        $adapter = $this->createMock( Club_Shortcode_Adapter::class );
        $adapter->expects( $this->once() )
            ->method( 'show_club' )
            ->with( [ 'club_id' => '7', 'template' => '' ] )
            ->willReturn( '<p>club</p>' );

        $container = new Simple_Container();
        $container->set( Club_Shortcode_Adapter::class, $adapter );
        Template_Tag_Dispatcher::set_container( $container );
        add_shortcode( 'club', [ $adapter, 'show_club' ] );

        $this->assertSame( '<p>club</p>', Template_Tag_Dispatcher::render( 'club', [ 'club_id' => 7, 'template' => '' ] ) );
    }

    public function test_render_preserves_direct_presenter_path_when_default_callback_is_registered(): void {
        $adapter = $this->createMock( Club_Shortcode_Adapter::class );
        $adapter->expects( $this->once() )
            ->method( 'show_club' )
            ->with( [ 'club_id' => '7', 'template' => '' ] )
            ->willReturn( '<p>default direct club</p>' );

        $container = new Simple_Container();
        $container->set( Club_Shortcode_Adapter::class, $adapter );
        Template_Tag_Dispatcher::set_container( $container );

        // Register default adapter callback as Shortcode_Registrar does
        add_shortcode( 'club', [ $adapter, 'show_club' ] );

        $this->assertFalse( Template_Tag_Dispatcher::should_fallback_to_shortcode( 'club', Club_Shortcode_Adapter::class, 'show_club', $container ) );
        $this->assertSame( '<p>default direct club</p>', Template_Tag_Dispatcher::render( 'club', [ 'club_id' => 7, 'template' => '' ] ) );
    }

    public function test_render_falls_back_to_shortcode_when_pre_do_shortcode_tag_filter_is_active(): void {
        $adapter = $this->createMock( Club_Shortcode_Adapter::class );
        $adapter->expects( $this->never() )->method( 'show_club' );

        $container = new Simple_Container();
        $container->set( Club_Shortcode_Adapter::class, $adapter );
        Template_Tag_Dispatcher::set_container( $container );

        add_shortcode( 'club', [ $adapter, 'show_club' ] );
        add_filter( 'pre_do_shortcode_tag', static fn( $return, $tag ) => '<p>filtered pre ' . $tag . '</p>' );

        $this->assertTrue( Template_Tag_Dispatcher::should_fallback_to_shortcode( 'club', Club_Shortcode_Adapter::class, 'show_club', $container ) );
        $result = Template_Tag_Dispatcher::render( 'club', [ 'club_id' => 7 ] );
        $this->assertSame( '<p>filtered pre club</p>', $result );
    }

    public function test_render_falls_back_to_shortcode_when_do_shortcode_tag_filter_is_active(): void {
        $adapter = $this->createMock( Club_Shortcode_Adapter::class );
        $adapter->expects( $this->once() )
            ->method( 'show_club' )
            ->with( [ 'club_id' => '7' ] )
            ->willReturn( '<p>default club 7</p>' );

        $container = new Simple_Container();
        $container->set( Club_Shortcode_Adapter::class, $adapter );
        Template_Tag_Dispatcher::set_container( $container );

        add_shortcode( 'club', [ $adapter, 'show_club' ] );
        add_filter( 'do_shortcode_tag', static fn( string $output ) => $output . '<!-- filtered -->' );

        $this->assertTrue( Template_Tag_Dispatcher::should_fallback_to_shortcode( 'club', Club_Shortcode_Adapter::class, 'show_club', $container ) );
        $result = Template_Tag_Dispatcher::render( 'club', [ 'club_id' => 7 ] );
        $this->assertSame( '<p>default club 7</p><!-- filtered -->', $result );
    }

    public function test_render_falls_back_to_shortcode_when_shortcode_callback_is_customized(): void {
        $adapter = $this->createMock( Club_Shortcode_Adapter::class );
        $adapter->expects( $this->never() )->method( 'show_club' );

        $container = new Simple_Container();
        $container->set( Club_Shortcode_Adapter::class, $adapter );
        Template_Tag_Dispatcher::set_container( $container );

        add_shortcode( 'club', static fn( array $atts ) => '<div>Third-party club ' . ( $atts['club_id'] ?? '' ) . '</div>' );

        $result = Template_Tag_Dispatcher::render( 'club', [ 'club_id' => 42 ] );
        $this->assertSame( '<div>Third-party club 42</div>', $result );
    }

    public function test_render_falls_back_when_callback_uses_a_different_adapter_instance(): void {
        $container_adapter = $this->createMock( Club_Shortcode_Adapter::class );
        $container_adapter->expects( $this->never() )->method( 'show_club' );

        $registered_adapter = $this->createMock( Club_Shortcode_Adapter::class );
        $registered_adapter->expects( $this->once() )
            ->method( 'show_club' )
            ->with( [ 'club_id' => '42' ] )
            ->willReturn( '<div>Registered instance club 42</div>' );

        $container = new Simple_Container();
        $container->set( Club_Shortcode_Adapter::class, $container_adapter );
        Template_Tag_Dispatcher::set_container( $container );
        add_shortcode( 'club', [ $registered_adapter, 'show_club' ] );

        $this->assertTrue( Template_Tag_Dispatcher::should_fallback_to_shortcode( 'club', Club_Shortcode_Adapter::class, 'show_club', $container ) );
        $this->assertSame( '<div>Registered instance club 42</div>', Template_Tag_Dispatcher::render( 'club', [ 'club_id' => 42 ] ) );
    }

    public function test_render_falls_back_when_shortcode_has_been_removed(): void {
        $adapter = $this->createMock( Club_Shortcode_Adapter::class );
        $adapter->expects( $this->never() )->method( 'show_club' );

        $container = new Simple_Container();
        $container->set( Club_Shortcode_Adapter::class, $adapter );
        Template_Tag_Dispatcher::set_container( $container );
        add_shortcode( 'club', [ $adapter, 'show_club' ] );
        remove_shortcode( 'club' );

        $this->assertFalse( shortcode_exists( 'club' ) );
        $this->assertTrue( Template_Tag_Dispatcher::should_fallback_to_shortcode( 'club', Club_Shortcode_Adapter::class, 'show_club', $container ) );
        $this->assertSame( "[club club_id='9']", Template_Tag_Dispatcher::render( 'club', [ 'club_id' => 9 ] ) );
    }

    public function test_attributes_are_normalised_like_shortcode_attributes(): void {
        $this->assertSame(
            [
                'mixed'  => 'Case',
                'flag'   => '',
                'yes'    => '1',
                'n'      => '12',
                'zero'   => '0',
                'nul'    => '',
                'nested' => [ 'a' => 1 ],
            ],
            Template_Tag_Dispatcher::normalise_args(
                [
                    'Mixed'  => 'Case',
                    'flag'   => false,
                    'yes'    => true,
                    'n'      => 12,
                    'zero'   => 0,
                    'nul'    => null,
                    'nested' => [ 'a' => 1 ],
                ]
            )
        );
    }

    public function test_render_without_container_falls_back_to_shortcode_processing(): void {
        // wp-stubs do_shortcode() echoes its input, exposing the legacy string that WordPress would receive.
        $this->assertNull( Template_Tag_Dispatcher::container() );

        $this->assertSame(
            "[club club_id='7' template='']",
            Template_Tag_Dispatcher::render( 'club', [ 'club_id' => 7, 'template' => '' ] )
        );
    }

    public function test_unmapped_tag_falls_back_to_shortcode_processing_even_with_container(): void {
        Template_Tag_Dispatcher::set_container( new Simple_Container() );

        $this->assertSame(
            "[competition-matches id='7' season='2026']",
            Template_Tag_Dispatcher::render( 'competition-matches', [ 'id' => 7, 'season' => '2026' ] )
        );
    }

    public function test_explicit_container_override_can_be_reset(): void {
        $container = new Simple_Container();
        Template_Tag_Dispatcher::set_container( $container );
        $this->assertSame( $container, Template_Tag_Dispatcher::container() );

        Template_Tag_Dispatcher::set_container( null );
        $this->assertNull( Template_Tag_Dispatcher::container() );
    }

    public function test_fixture_covers_every_mapped_tag_except_unmapped_competition_matches(): void {
        $fixture = $this->fixture();
        $tags    = array_unique( array_column( $fixture, 'tag' ) );
        $mapped  = array_keys( Template_Tag_Dispatcher::get_map() );

        // Tags with a public template-tag wrapper must all be covered; a few mapped tags have no wrapper.
        foreach ( $tags as $tag ) {
            $this->assertContains( $tag, $mapped, "Fixture tag [$tag] is not registered" );
        }
        $this->assertGreaterThanOrEqual( 55, count( $tags ) );
        $this->assertCount( 2, array_filter( $fixture, static fn( array $c ): bool => 'club' === $c['fn'] ) );
    }

    /**
     * Replays every public template-tag wrapper (real template-tags.php) in an isolated PHP process and
     * checks the adapter call matches what the legacy do_shortcode() string path produced.
     * The fixture was derived from the pre-refactor wrappers parsed with WordPress shortcode_parse_atts().
     */
    public function test_wrappers_match_legacy_shortcode_behaviour_in_isolated_process(): void {
        $fixture = $this->fixture();
        $results = $this->run_runner();

        $this->assertCount( count( $fixture ), $results, 'Runner did not return a result for every case' );

        $failures = [];
        foreach ( $fixture as $index => $case ) {
            $actual = $results[ $index ];
            $label  = $case['fn'] . ' [' . $case['variant'] . ']';
            if ( isset( $actual['error'] ) ) {
                $failures[] = "$label: " . $actual['error'];
                continue;
            }
            $expected_args = $case['args'];
            $actual_args   = $actual['args'];
            ksort( $expected_args );
            ksort( $actual_args );
            if ( $case['class'] !== $actual['class'] || $case['method'] !== $actual['method'] ) {
                $failures[] = "$label: expected {$case['class']}::{$case['method']}, got {$actual['class']}::{$actual['method']}";
            } elseif ( $expected_args !== $actual_args ) {
                $failures[] = "$label: expected " . json_encode( $expected_args ) . ' got ' . json_encode( $actual_args );
            }
        }

        $this->assertSame( [], $failures, implode( "\n", $failures ) );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fixture(): array {
        return json_decode( (string) file_get_contents( self::FIXTURE_DIR . '/template_tag_legacy_expectations.json' ), true, 512, JSON_THROW_ON_ERROR );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function run_runner(): array {
        $command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( self::FIXTURE_DIR . '/template_tag_wrapper_runner.php' )
            . ' ' . escapeshellarg( self::FIXTURE_DIR . '/template_tag_legacy_expectations.json' );
        $process = proc_open( $command, [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes );
        $this->assertIsResource( $process );
        $stdout = (string) stream_get_contents( $pipes[1] );
        $stderr = (string) stream_get_contents( $pipes[2] );
        fclose( $pipes[1] );
        fclose( $pipes[2] );
        $exit = proc_close( $process );

        $this->assertSame( 0, $exit, 'Runner failed: ' . $stderr . $stdout );
        $decoded = json_decode( $stdout, true, 512, JSON_THROW_ON_ERROR );
        $this->assertIsArray( $decoded );
        return $decoded;
    }
}
