<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters\Fixture;

use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Fixture\Rubber;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Presentation\Presenters\Fixture_Presentation_Adapter;
use Racketmanager\Presentation\Presenters\Fixture_Presentation_Adapter_Graph_Builder;
use Racketmanager\Presentation\Presenters\Fixture_Presentation_Adapter_Options_Parser;
use ReflectionClass;
use RuntimeException;
use stdClass;
use TypeError;

#[AllowMockObjectsWithoutExpectations]
final class Fixture_Presentation_Adapter_Extraction_Test extends TestCase {

    public function test_adapter_method_count_is_less_than_or_equal_to_30(): void {
        $reflection = new ReflectionClass( Fixture_Presentation_Adapter::class );
        $methods    = $reflection->getMethods();

        self::assertLessThanOrEqual(
            30,
            count( $methods ),
            'Fixture_Presentation_Adapter must have 30 or fewer methods.'
        );
        self::assertSame(
            23,
            count( $methods ),
            'Fixture_Presentation_Adapter must expose exactly its 23 public methods.'
        );
    }

    public function test_options_parser_pick_option_precedence_and_conflicts(): void {
        $parser = new Fixture_Presentation_Adapter_Options_Parser();

        // 1. Conflict: passed both positionally and by name
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessageIsOrContains( "Option 'link' was passed both positionally and by name" );
        $parser->pick_option( array( 'link' => 'named', 0 => 'pos' ), 'link', 0, array(), '' );
    }

    public function test_options_parser_pick_option_precedence(): void {
        $parser = new Fixture_Presentation_Adapter_Options_Parser();

        // 2. Named takes precedence over dictionary
        $val1 = $parser->pick_option( array( 'link' => 'https://named' ), 'link', 0, array( 'link' => 'https://dict' ), '' );
        self::assertSame( 'https://named', $val1 );

        // 3. Positional takes precedence over dictionary
        $val2 = $parser->pick_option( array( 0 => 'https://pos' ), 'link', 0, array( 'link' => 'https://dict' ), '' );
        self::assertSame( 'https://pos', $val2 );

        // 4. Dictionary used when not in options
        $val3 = $parser->pick_option( array(), 'link', 0, array( 'link' => 'https://dict' ), '' );
        self::assertSame( 'https://dict', $val3 );

        // 5. Default used when absent everywhere
        $val4 = $parser->pick_option( array(), 'link', 0, array(), 'https://default' );
        self::assertSame( 'https://default', $val4 );
    }

    public function test_options_parser_validates_all_five_option_types_with_given_suffix(): void {
        $parser = new Fixture_Presentation_Adapter_Options_Parser();

        // 1. link (must be string)
        try {
            $parser->validate_option_types( 12345, null, null, null, null );
            self::fail( 'Expected TypeError on invalid link type' );
        } catch ( TypeError $e ) {
            self::assertStringContainsString( "Option 'link' must be of type string, int given", $e->getMessage() );
        }

        // 2. is_update_allowed (must be ?object)
        try {
            $parser->validate_option_types( '', 'invalid_update_object', null, null, null );
            self::fail( 'Expected TypeError on invalid is_update_allowed type' );
        } catch ( TypeError $e ) {
            self::assertStringContainsString( "Option 'is_update_allowed' must be of type ?object, string given", $e->getMessage() );
        }

        // 3. prev_home_title (must be ?string)
        try {
            $parser->validate_option_types( '', null, 999, null, null );
            self::fail( 'Expected TypeError on invalid prev_home_title type' );
        } catch ( TypeError $e ) {
            self::assertStringContainsString( "Option 'prev_home_title' must be of type ?string, int given", $e->getMessage() );
        }

        // 4. prev_away_title (must be ?string)
        try {
            $parser->validate_option_types( '', null, null, false, null );
            self::fail( 'Expected TypeError on invalid prev_away_title type' );
        } catch ( TypeError $e ) {
            self::assertStringContainsString( "Option 'prev_away_title' must be of type ?string, bool given", $e->getMessage() );
        }

        // 5. option_gateway (must be ?Option_Gateway_Interface)
        try {
            $parser->validate_option_types( '', null, null, null, new stdClass() );
            self::fail( 'Expected TypeError on invalid option_gateway type' );
        } catch ( TypeError $e ) {
            self::assertStringContainsString( "Option 'option_gateway' must be of type ?" . Option_Gateway_Interface::class . ', stdClass given', $e->getMessage() );
        }
    }

    public function test_graph_builder_resolve_competition_flag_branches(): void {
        $builder = new Fixture_Presentation_Adapter_Graph_Builder();

        // Branch 1: $comp_type === $target_type
        $comp1 = new stdClass();
        self::assertTrue( $builder->resolve_competition_flag( $comp1, 'cup', 'cup' ) );

        // Branch 2: $competition->is_{target} is truthy
        $comp2         = new stdClass();
        $comp2->is_cup = true;
        self::assertTrue( $builder->resolve_competition_flag( $comp2, 'other', 'cup' ) );

        // Branch 3: method is_{target}() exists and returns truthy
        $comp3 = new class() {
            public function is_cup(): bool {
                return true;
            }
        };
        self::assertTrue( $builder->resolve_competition_flag( $comp3, 'other', 'cup' ) );

        // Branch 4: false when none match
        $comp4 = new stdClass();
        self::assertFalse( $builder->resolve_competition_flag( $comp4, 'league', 'cup' ) );
    }

    public function test_graph_builder_resolve_competition_flag_short_circuits_method(): void {
        $builder = new Fixture_Presentation_Adapter_Graph_Builder();

        $comp = new class() {
            public bool $is_championship = true;

            public function is_championship(): bool {
                throw new RuntimeException( 'Method must not be called when property is already truthy' );
            }
        };

        // When property is_championship is true, method should never be invoked.
        self::assertTrue( $builder->resolve_competition_flag( $comp, 'other', 'championship' ) );
    }
}
