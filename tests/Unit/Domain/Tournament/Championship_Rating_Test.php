<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Tournament;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Tournament\Championship_Rating;
use Racketmanager\Services\Competition_Service;

final class Championship_Rating_Test extends TestCase {

    #[DataProvider( 'event_points_provider' )]
    public function test_event_points_multiplier( mixed $age_limit, float $expected_multiplier ): void {
        $this->assertSame( $expected_multiplier, Championship_Rating::event_points( $age_limit ) );
    }

    public static function event_points_provider(): array {
        return [
            'age 30'            => [ 30, 0.25 ],
            'age 35'            => [ 35, 0.25 ],
            'age 45'            => [ 45, 0.25 ],
            'age 16'            => [ 16, 0.4 ],
            'age 14'            => [ 14, 0.25 ],
            'age 12'            => [ 12, 0.15 ],
            'age 18'            => [ 18, 1.0 ],
            'age 10'            => [ 10, 1.0 ],
            'age open'          => [ 'open', 0.25 ],
            'null'              => [ null, 1.0 ],
            'string 16 (strict)' => [ '16', 1.0 ],
            'other age 21'      => [ 21, 1.0 ],
        ];
    }

    #[DataProvider( 'championship_rating_provider' )]
    public function test_calculate_championship_rating(
        string $final_round,
        bool $is_winner,
        bool $is_consolation,
        ?string $first_round,
        ?int $leg,
        mixed $age_limit,
        bool $older_than_year,
        int $expected_points,
        ?int $winner_id_tie = null,
        ?int $loser_id_tie = null
    ): void {
        $team_id   = 10;
        $opponent  = 20;
        $winner_id = $is_winner ? $team_id : $opponent;
        $loser_id  = $is_winner ? $opponent : $team_id;

        $championship = new class( $first_round, $is_consolation ) {
            public function __construct(
                private readonly ?string $first_round,
                public readonly bool $is_consolation
            ) {}

            public function get_final_keys( int $key ): ?string {
                return 1 === $key ? $this->first_round : null;
            }
        };

        $event = (object) [];
        if ( null !== $age_limit ) {
            $event->age_limit = $age_limit;
        }

        $league = (object) [
            'event'        => $event,
            'championship' => $championship,
        ];

        $match_date = $older_than_year
            ? '2024-06-15 00:00:00'
            : '2026-05-15 00:00:00';

        $match = (object) [
            'league'         => $league,
            'final_round'    => $final_round,
            'leg'            => $leg,
            'date'           => $match_date,
            'winner_id'      => $winner_id,
            'loser_id'       => $loser_id,
            'winner_id_tie'  => $winner_id_tie ?? $winner_id,
            'loser_id_tie'   => $loser_id_tie ?? $loser_id,
        ];

        $actual = Championship_Rating::calculate( $match, $team_id, new \DateTimeImmutable( '2026-06-15 00:00:00' ) );
        $this->assertSame( $expected_points, $actual );

        // Parity with Competition_Service entry point
        $this->assertSame( $expected_points, Competition_Service::calculate_championship_rating( $match, $team_id, new \DateTimeImmutable( '2026-06-15 00:00:00' ) ) );
    }

    public function test_one_year_cutoff_is_computed_in_utc(): void {
        $championship = new class() {
            public bool $is_consolation = false;

            public function get_final_keys( int $key ): ?string {
                return 1 === $key ? 'semi' : null;
            }
        };
        $match = (object) [
            'league'        => (object) [ 'event' => (object) [], 'championship' => $championship ],
            'final_round'   => 'final',
            'leg'           => null,
            'date'          => '2025-06-15 00:00:00',
            'winner_id'     => 1,
            'loser_id'      => 2,
            'winner_id_tie' => 1,
            'loser_id_tie'  => 2,
        ];
        // 2026-06-15 00:30 London is 2026-06-14 23:30 UTC, so the cutoff is 2025-06-14 23:30 UTC and the match is not older.
        $now = new \DateTimeImmutable( '2026-06-15 00:30:00', new \DateTimeZone( 'Europe/London' ) );
        $this->assertSame( 300, Championship_Rating::calculate( $match, 1, $now ) );
        $later = new \DateTimeImmutable( '2026-06-15 02:30:00', new \DateTimeZone( 'Europe/London' ) );
        $this->assertSame( 150, Championship_Rating::calculate( $match, 1, $later ) );
    }

    public static function championship_rating_provider(): array {
        return [
            // Normal championship rounds
            'final winner normal'                 => [ 'final', true, false, 'semi', null, null, false, 300 ],
            'final loser normal'                  => [ 'final', false, false, 'semi', null, null, false, 240 ],
            'semi loser normal'                   => [ 'semi', false, false, 'quarter', null, null, false, 180 ],
            'semi winner gets zero'               => [ 'semi', true, false, 'quarter', null, null, false, 0 ],
            'quarter loser normal'                => [ 'quarter', false, false, 'last-16', null, null, false, 120 ],
            'last-16 loser normal'                => [ 'last-16', false, false, 'last-32', null, null, false, 88 ],
            'last-32 loser normal'                => [ 'last-32', false, false, 'last-64', null, null, false, 72 ],
            'last-64 loser normal'                => [ 'last-64', false, false, 'round-1', null, null, false, 20 ],
            'unknown round normal'                => [ 'unknown', false, false, 'round-1', null, null, false, 0 ],

            // Consolation championship rounds
            'final winner consolation'            => [ 'final', true, true, 'semi', null, null, false, 88 ],
            'final loser consolation'             => [ 'final', false, true, 'semi', null, null, false, 80 ],
            'semi loser consolation'              => [ 'semi', false, true, 'quarter', null, null, false, 72 ],
            'quarter loser consolation'           => [ 'quarter', false, true, 'last-16', null, null, false, 56 ],
            'last-16 loser consolation'           => [ 'last-16', false, true, 'last-32', null, null, false, 24 ],
            'last-32 loser consolation'           => [ 'last-32', false, true, 'last-64', null, null, false, 24 ],
            'last-64 loser consolation'           => [ 'last-64', false, true, 'round-1', null, null, false, 0 ],

            // First round match zeroing
            'first round match gets zero'         => [ 'last-16', false, false, 'last-16', null, null, false, 0 ],

            // Leg rules
            'leg 1 match gets zero'               => [ 'final', true, false, 'semi', 1, null, false, 0 ],
            'leg 2 match uses tie result'         => [ 'final', true, false, 'semi', 2, null, false, 300 ],
            'leg 2 match uses tie result diff'    => [ 'final', false, false, 'semi', 2, null, false, 300, 10, 20 ],
            'leg 2 tie match gives 240'           => [ 'final', true, false, 'semi', 2, null, false, 240, 20, 10 ],

            // Age limit multipliers with ceil rounding
            'last-16 normal age 12 (0.15 * 88)'   => [ 'last-16', false, false, 'last-32', null, 12, false, 14 ],
            'last-32 normal age 16 (0.4 * 72)'    => [ 'last-32', false, false, 'last-64', null, 16, false, 29 ],
            'final winner normal age 30 (0.25 * 300)' => [ 'final', true, false, 'semi', null, 30, false, 75 ],
            'semi loser normal age 14 (0.25 * 180)'   => [ 'semi', false, false, 'quarter', null, 14, false, 45 ],

            // Matches older than a year get 0.5 adjustment
            'final winner normal older than year' => [ 'final', true, false, 'semi', null, null, true, 150 ],
            'final winner age 14 older than year' => [ 'final', true, false, 'semi', null, 14, true, 38 ],
        ];
    }
}
