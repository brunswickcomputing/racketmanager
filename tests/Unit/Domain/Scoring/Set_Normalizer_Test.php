<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Scoring;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Scoring\Set_Normalizer;
use Racketmanager\Domain\Scoring\Set_Score;
use stdClass;

class Set_Normalizer_Test_Legacy_Obj {
    public string $player1 = '6';
    public string $winner  = 'player1';
    public string $tiebreak = '4';
}

class Set_Normalizer_Test_Custom_Obj {
    public array $sets;
    public function __construct( Set_Score $score ) {
        $this->sets = [ 1 => $score ];
    }
}

class Set_Normalizer_Test_Private_Obj {
    private string $secret = 'pass';
    public string $public  = 'view';
}

class Set_Normalizer_Test_Malformed_Obj {
    public mixed $home_games;
    public mixed $away_games;
    public mixed $player1;
    public mixed $player2;
    public mixed $tiebreak;
    public mixed $winner;

    public function __construct( mixed $home_games = null, mixed $away_games = null, mixed $player1 = null, mixed $player2 = null, mixed $tiebreak = null, mixed $winner = null ) {
        $this->home_games = $home_games;
        $this->away_games = $away_games;
        $this->player1    = $player1;
        $this->player2    = $player2;
        $this->tiebreak   = $tiebreak;
        $this->winner     = $winner;
    }
}

final class Set_Normalizer_Test extends TestCase {

    public function test_normalize_set_preserves_real_set_score_identity(): void {
        $score = new Set_Score( 6, 4, 7, 5 );
        $this->assertSame( $score, Set_Normalizer::normalize_set( $score ) );
    }

    public function test_normalize_set_preserves_stdclass_identity(): void {
        $obj          = new stdClass();
        $obj->player1 = '6';
        $obj->player2 = '3';
        $this->assertSame( $obj, Set_Normalizer::normalize_set( $obj ) );
    }

    public function test_normalize_set_preserves_existing_array(): void {
        $arr = [ 'player1' => '6', 'player2' => '4', 'winner' => 'player1', 'tiebreak' => '7' ];
        $this->assertSame( $arr, Set_Normalizer::normalize_set( $arr ) );
    }

    public function test_normalize_set_preserves_scalars_and_null(): void {
        $this->assertSame( 'raw', Set_Normalizer::normalize_set( 'raw' ) );
        $this->assertNull( Set_Normalizer::normalize_set( null ) );
    }

    public function test_normalize_set_converts_complete_incomplete_class_to_canonical_set_score(): void {
        $original   = new Set_Score( 7, 6, 7, 5 );
        $incomplete = unserialize( serialize( $original ), [ 'allowed_classes' => false ] );
        $this->assertInstanceOf( '__PHP_Incomplete_Class', $incomplete );

        $normalized = Set_Normalizer::normalize_set( $incomplete );
        $this->assertInstanceOf( Set_Score::class, $normalized );
        $this->assertSame( 7, $normalized->get_home_games() );
        $this->assertSame( 6, $normalized->get_away_games() );
        $this->assertSame( 7, $normalized->get_home_tiebreak() );
        $this->assertSame( 5, $normalized->get_away_tiebreak() );
    }

    public function test_normalize_set_converts_partial_incomplete_class_to_minimal_legacy_array(): void {
        $legacy_obj = new Set_Normalizer_Test_Legacy_Obj();
        $incomplete = unserialize( serialize( $legacy_obj ), [ 'allowed_classes' => false ] );
        $this->assertInstanceOf( '__PHP_Incomplete_Class', $incomplete );

        $normalized = Set_Normalizer::normalize_set( $incomplete );
        $this->assertIsArray( $normalized );
        $this->assertSame( '6', $normalized['player1'] );
        $this->assertSame( 'player1', $normalized['winner'] );
        $this->assertSame( '4', $normalized['tiebreak'] );
        $this->assertArrayNotHasKey( '__PHP_Incomplete_Class_Name', $normalized );
        $this->assertArrayNotHasKey( 'home_games', $normalized );
    }

    public function test_normalize_set_preserves_side_specific_tiebreaks_in_legacy_array_fallback(): void {
        $obj          = new stdClass();
        $obj->player1 = '6';
        $obj->player2 = '7';
        $obj->home_tb = 5;
        $obj->away_tb = 7;
        $obj->winner  = 'player2';

        $incomplete = unserialize( serialize( $obj ), [ 'allowed_classes' => false ] );
        $this->assertInstanceOf( '__PHP_Incomplete_Class', $incomplete );

        $normalized = Set_Normalizer::normalize_set( $incomplete );
        $this->assertIsArray( $normalized );
        $this->assertSame( '6', $normalized['player1'] );
        $this->assertSame( '7', $normalized['player2'] );
        $this->assertSame( 5, $normalized['home_tb'] );
        $this->assertSame( 7, $normalized['away_tb'] );
        $this->assertSame( 'player2', $normalized['winner'] );
    }

    public function test_normalize_custom_cleans_incomplete_class_custom_object(): void {
        $score             = new Set_Score( 6, 4 );
        $custom_obj        = new Set_Normalizer_Test_Custom_Obj( $score );
        $incomplete_custom = unserialize( serialize( $custom_obj ), [ 'allowed_classes' => false ] );
        $this->assertInstanceOf( '__PHP_Incomplete_Class', $incomplete_custom );

        $normalized = Set_Normalizer::normalize_custom( $incomplete_custom );
        $this->assertIsArray( $normalized );
        $this->assertArrayHasKey( 'sets', $normalized );
        $this->assertInstanceOf( Set_Score::class, $normalized['sets'][1] );
        $this->assertSame( 6, $normalized['sets'][1]->get_home_games() );
        $this->assertSame( 4, $normalized['sets'][1]->get_away_games() );
    }

    public function test_clean_object_to_array_strips_null_bytes_and_incomplete_class_name(): void {
        $private_obj = new Set_Normalizer_Test_Private_Obj();
        $incomplete  = unserialize( serialize( $private_obj ), [ 'allowed_classes' => false ] );
        $this->assertInstanceOf( '__PHP_Incomplete_Class', $incomplete );

        $cleaned = Set_Normalizer::clean_object_to_array( $incomplete );
        $this->assertSame( [ 'secret' => 'pass', 'public' => 'view' ], $cleaned );
    }

    public function test_normalize_set_preserves_incomplete_class_tiebreak_only_score(): void {
        $match_tb   = new Set_Score( null, null, 10, 8 );
        $incomplete = unserialize( serialize( $match_tb ), [ 'allowed_classes' => false ] );
        $this->assertInstanceOf( '__PHP_Incomplete_Class', $incomplete );

        $normalized = Set_Normalizer::normalize_set( $incomplete );
        $this->assertInstanceOf( Set_Score::class, $normalized );
        $this->assertNull( $normalized->get_home_games() );
        $this->assertNull( $normalized->get_away_games() );
        $this->assertSame( 10, $normalized->get_home_tiebreak() );
        $this->assertSame( 8, $normalized->get_away_tiebreak() );
        $this->assertSame( '[10-8]', $normalized->format() );
    }

    public function test_normalize_set_preserves_incomplete_class_one_sided_tiebreak(): void {
        $partial    = new Set_Score( 6, null, null, 3 );
        $incomplete = unserialize( serialize( $partial ), [ 'allowed_classes' => false ] );
        $this->assertInstanceOf( '__PHP_Incomplete_Class', $incomplete );

        $normalized = Set_Normalizer::normalize_set( $incomplete );
        $this->assertInstanceOf( Set_Score::class, $normalized );
        $this->assertSame( 6, $normalized->get_home_games() );
        $this->assertNull( $normalized->get_away_games() );
        $this->assertNull( $normalized->get_home_tiebreak() );
        $this->assertSame( 3, $normalized->get_away_tiebreak() );
    }

    public function test_normalize_set_handles_malformed_incomplete_object_without_warnings_or_errors(): void {
        $inner_obj = new Set_Normalizer_Test_Private_Obj();
        $malformed = new Set_Normalizer_Test_Malformed_Obj(
            home_games: $inner_obj,
            away_games: [ 1, 2, 3 ],
            tiebreak: new stdClass(),
            winner: [ 'invalid' ]
        );

        $incomplete = unserialize( serialize( $malformed ), [ 'allowed_classes' => false ] );
        $this->assertInstanceOf( '__PHP_Incomplete_Class', $incomplete );

        // Convert warnings/notices to exceptions to ensure no notices/warnings are emitted
        set_error_handler( static function ( int $errno, string $errstr ): bool {
            throw new \RuntimeException( "PHP error [{$errno}]: {$errstr}" );
        } );

        try {
            $normalized = Set_Normalizer::normalize_set( $incomplete );
            $this->assertIsArray( $normalized );
            $this->assertEmpty( $normalized );
        } finally {
            restore_error_handler();
        }
    }
}
