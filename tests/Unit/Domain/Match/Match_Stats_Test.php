<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Match;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Match\Match_Stats;

final class Match_Stats_Test extends TestCase {

    public function test_initialise_returns_expected_structure(): void {
        $stats = Match_Stats::initialise();

        $this->assertSame(
            [
                'rubbers' => [
                    'home' => 0,
                    'away' => 0,
                ],
                'sets'    => [
                    'home' => 0,
                    'away' => 0,
                ],
                'games'   => [
                    'home' => 0,
                    'away' => 0,
                ],
            ],
            $stats
        );
    }

    public function test_initialise_returns_fresh_instance_structure(): void {
        $expected = [
            'rubbers' => [
                'home' => 0,
                'away' => 0,
            ],
            'sets'    => [
                'home' => 0,
                'away' => 0,
            ],
            'games'   => [
                'home' => 0,
                'away' => 0,
            ],
        ];
        $this->assertSame( $expected, Match_Stats::initialise() );
    }
}
