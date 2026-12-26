<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Competition;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Draw_Size_Policy;

final class Draw_Size_Policy_Test extends TestCase {
    /**
     * @return array<string, array{int, int, bool, bool, int, int}>
     */
    public static function cases(): array {
        return array(
            'zero teams, not active, 3 rounds uses configured' => array( 0, 3, false, false, 8, 3 ),
            'teams equal to 2^days uses configured'            => array( 8, 3, false, false, 8, 3 ),
            'fewer teams uses configured'                      => array( 5, 3, false, false, 8, 3 ),
            'teams exceed 2^days'                              => array( 9, 3, false, false, 16, 4 ),
            'active uses teams'                                => array( 5, 3, true, false, 8, 3 ),
            'active small draw ignores configured'             => array( 3, 4, true, false, 4, 2 ),
            'complete uses teams'                              => array( 3, 4, false, true, 4, 2 ),
            'active zero teams'                                => array( 0, 4, true, false, 1, 0 ),
            'active one team'                                  => array( 1, 4, true, false, 1, 0 ),
            'active exact power'                               => array( 16, 2, true, false, 16, 4 ),
            'zero match days not active'                       => array( 1, 0, false, false, 1, 0 ),
        );
    }

    #[DataProvider( 'cases' )]
    public function test_standard_progression( int $teams, int $days, bool $active, bool $complete, int $first_round, int $rounds ): void {
        $result = Draw_Size_Policy::standard_progression( $teams, $days, $active, $complete );

        $this->assertSame( $first_round, $result['num_teams_first_round'] );
        $this->assertSame( $rounds, $result['num_rounds'] );
        $this->assertSame( $teams, $result['num_teams'] );
        $this->assertSame( (int) ( 2 ** $days ), $result['num_advance'] );
    }
}
