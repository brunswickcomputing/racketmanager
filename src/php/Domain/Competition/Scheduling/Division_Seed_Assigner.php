<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition\Scheduling;

use Closure;

/**
 * Assigns seeds to division teams prioritising shared physical court pairings and derbies.
 */
final class Division_Seed_Assigner {

    private Closure $shuffle_fn;
    private Closure $rand_bool;

    /**
     * @param Closure|null $shuffle   `fn( array &$items ): void` – defaults to shuffle().
     * @param Closure|null $rand_bool `fn(): bool` – defaults to random_int( 0, 1 ).
     */
    public function __construct(
        ?Closure $shuffle = null,
        ?Closure $rand_bool = null,
    ) {
        $this->shuffle_fn = $shuffle ?? static function ( array &$items ): void {
            shuffle( $items );
        };
        $this->rand_bool  = $rand_bool ?? static fn(): bool => 1 === random_int( 0, 1 );
    }

    /**
     * Shuffle array items using the injected shuffle callback.
     *
     * @param array $items Array to shuffle in place.
     */
    private function shuffle( array &$items ): void {
        ( $this->shuffle_fn )( $items );
    }

    /**
     * Attempts a single seed assignment iteration across all divisions, prioritising shared resources.
     *
     * @param array<int, Schedule_Division_DTO>                                                                         $divisions         Divisions keyed by league ID.
     * @param array<int, Schedule_Division_DTO>                                                                         $ranked_divisions  Ranked divisions keyed by league ID.
     * @param int                                                                                                       $n                 Teams per division.
     * @param int                                                                                                       $half              Half of teams per division for complementary seeding.
     * @param array<string, array<int, array{id: int, name: string, division: string, league: string, league_id: int}>> $resource_pairings Resource pairings mapped to teams.
     *
     * @return array<int, array<int, Schedule_Team_DTO>>|null Division seeds keyed by league ID, or null if seeding failed.
     */
    public function attempt_seed_assignment(
        array $divisions,
        array $ranked_divisions,
        int $n,
        int $half,
        array $resource_pairings,
    ): ?array {
        $division_seeds = [];
        $this->seed_shared_resources( $divisions, $half, $resource_pairings, $division_seeds );

        if ( ! $this->seed_remaining_divisions( $ranked_divisions, $n, $division_seeds ) ) {
            return null;
        }

        return $division_seeds;
    }

    /**
     * Seeds paired teams on shared court resources with complementary seeds (x and x + n/2).
     *
     * @param array<int, Schedule_Division_DTO>                                                                         $divisions         Divisions keyed by league ID.
     * @param int                                                                                                       $half              Half of teams per division.
     * @param array<string, array<int, array{id: int, name: string, division: string, league: string, league_id: int}>> $resource_pairings Resource pairings mapped to teams.
     * @param array<int, array<int, Schedule_Team_DTO>>                                                                 &$division_seeds   Division seeds map modified in place.
     */
    private function seed_shared_resources(
        array $divisions,
        int $half,
        array $resource_pairings,
        array &$division_seeds,
    ): void {
        $res_keys = array_keys( $resource_pairings );
        $this->shuffle( $res_keys );

        foreach ( $res_keys as $res_id ) {
            $this->seed_shared_resource_pair(
                $resource_pairings[ $res_id ],
                $divisions,
                $half,
                $division_seeds
            );
        }
    }

    /**
     * Seeds a single shared court resource pair with complementary seeds.
     *
     * @param array<int, array{id: int, name: string, division: string, league: string, league_id: int}> $teams           Teams sharing the resource.
     * @param array<int, Schedule_Division_DTO>                                                          $divisions       Divisions keyed by league ID.
     * @param int                                                                                        $half            Half of teams per division.
     * @param array<int, array<int, Schedule_Team_DTO>>                                                  &$division_seeds Division seeds map modified in place.
     */
    private function seed_shared_resource_pair(
        array $teams,
        array $divisions,
        int $half,
        array &$division_seeds,
    ): void {
        if ( count( $teams ) < 2 ) {
            return;
        }

        [ $t1_info, $t2_info ] = ( $this->rand_bool )() ? [ $teams[0], $teams[1] ] : [ $teams[1], $teams[0] ];

        $t1_id = $t1_info['id'];
        $t2_id = $t2_info['id'];
        $l1_id = $t1_info['league_id'];
        $l2_id = $t2_info['league_id'];

        if ( $this->is_team_already_seeded( $t1_id, $division_seeds[ $l1_id ] ?? [] )
            || $this->is_team_already_seeded( $t2_id, $division_seeds[ $l2_id ] ?? [] )
        ) {
            return;
        }

        $team1 = $divisions[ $l1_id ]->find_team( $t1_id );
        $team2 = $divisions[ $l2_id ]->find_team( $t2_id );
        if ( null === $team1 || null === $team2 ) {
            return;
        }

        $this->assign_complementary_seeds( $team1, $team2, $l1_id, $l2_id, $half, $division_seeds );
    }

    /**
     * Assigns complementary seeds (x and x + half) to two paired teams sharing a court resource.
     *
     * @param Schedule_Team_DTO                         $team1          First team.
     * @param Schedule_Team_DTO                         $team2          Second team.
     * @param int                                       $l1_id          First team's league ID.
     * @param int                                       $l2_id          Second team's league ID.
     * @param int                                       $half           Half of teams per division.
     * @param array<int, array<int, Schedule_Team_DTO>> &$division_seeds Division seeds map modified in place.
     */
    private function assign_complementary_seeds(
        Schedule_Team_DTO $team1,
        Schedule_Team_DTO $team2,
        int $l1_id,
        int $l2_id,
        int $half,
        array &$division_seeds,
    ): void {
        $seeds_to_try = $half > 0 ? range( 1, $half ) : [];
        $this->shuffle( $seeds_to_try );

        foreach ( $seeds_to_try as $x ) {
            $seed_t1 = $x;
            $seed_t2 = $x + $half;
            if ( ! isset( $division_seeds[ $l1_id ][ $seed_t1 ] ) && ! isset( $division_seeds[ $l2_id ][ $seed_t2 ] ) ) {
                $division_seeds[ $l1_id ][ $seed_t1 ] = $team1;
                $division_seeds[ $l2_id ][ $seed_t2 ] = $team2;
                break;
            }
        }
    }

    /**
     * Checks whether a team ID is already present in a division's assigned seeds.
     *
     * @param int                           $team_id Team ID to check.
     * @param array<int, Schedule_Team_DTO> $seeds   Assigned seeds.
     *
     * @return bool True if team is already seeded, false otherwise.
     */
    private function is_team_already_seeded( int $team_id, array $seeds ): bool {
        foreach ( $seeds as $team ) {
            if ( $team->id === $team_id ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Finalises remaining seeds for each division (derbies first, then random).
     *
     * @param array<int, Schedule_Division_DTO>         $ranked_divisions Ranked divisions keyed by league ID.
     * @param int                                       $n                Teams per division.
     * @param array<int, array<int, Schedule_Team_DTO>> &$division_seeds  Division seeds map modified in place.
     *
     * @return bool True if all divisions were seeded successfully, false otherwise.
     */
    private function seed_remaining_divisions( array $ranked_divisions, int $n, array &$division_seeds ): bool {
        $div_ids = array_keys( $ranked_divisions );
        $this->shuffle( $div_ids );

        foreach ( $div_ids as $div_id ) {
            $division                  = $ranked_divisions[ $div_id ];
            $division_seeds[ $div_id ] = $this->finalize_seeds( $division->teams, $n, $division_seeds[ $div_id ] ?? [] );
            if ( count( $division_seeds[ $div_id ] ) < count( $division->teams ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Completes the seed assignment for a division, preserving existing seeds and
     * placing two-team club derbies into week-one opponent slots where possible.
     *
     * @param Schedule_Team_DTO[]           $teams          Teams to seed.
     * @param int                           $n              Number of seed positions used by the rotation.
     * @param array<int, Schedule_Team_DTO> $existing_seeds Pre-assigned seeds keyed by seed number.
     *
     * @return array<int, Schedule_Team_DTO> Completed seeds keyed by seed number, or an empty array if a valid assignment cannot be made.
     */
    private function finalize_seeds( array $teams, int $n, array $existing_seeds = [] ): array {
        $seeds        = $existing_seeds;
        $assigned_ids = [];
        foreach ( $seeds as $t ) {
            $assigned_ids[ $t->id ] = true;
        }

        if ( ! $this->seed_division_derbies( $teams, $n, $seeds, $assigned_ids ) ) {
            return [];
        }

        $unassigned_teams = [];
        foreach ( $teams as $t ) {
            if ( ! isset( $assigned_ids[ $t->id ] ) ) {
                $unassigned_teams[] = $t;
            }
        }
        $this->shuffle( $unassigned_teams );

        $available_seeds = [];
        $team_count      = count( $teams );
        for ( $i = 1; $i <= $team_count; $i++ ) {
            if ( ! isset( $seeds[ $i ] ) ) {
                $available_seeds[] = $i;
            }
        }

        if ( count( $unassigned_teams ) > count( $available_seeds ) ) {
            return [];
        }

        foreach ( $unassigned_teams as $idx => $team ) {
            $seeds[ $available_seeds[ $idx ] ] = $team;
        }

        return $seeds;
    }

    /**
     * Seeds two-team club derbies into week-one opponent slots.
     *
     * @param Schedule_Team_DTO[]           $teams        Division teams.
     * @param int                           $n            Number of seed positions.
     * @param array<int, Schedule_Team_DTO> &$seeds       Seeds array modified in place.
     * @param array<int, bool>              &$assigned_ids Assigned team IDs modified in place.
     *
     * @return bool True if all derbies were successfully placed, false otherwise.
     */
    private function seed_division_derbies(
        array $teams,
        int $n,
        array &$seeds,
        array &$assigned_ids,
    ): bool {
        $club_counts    = array_count_values( array_map( static fn( Schedule_Team_DTO $t ): int => $t->club_id, $teams ) );
        $derby_club_ids = array_keys( $club_counts, 2, true );
        if ( empty( $derby_club_ids ) ) {
            return true;
        }

        $this->shuffle( $derby_club_ids );
        foreach ( $derby_club_ids as $derby_club_id ) {
            $derby_teams = array_values( array_filter( $teams, static fn( Schedule_Team_DTO $t ): bool => $t->club_id === $derby_club_id ) );
            $this->shuffle( $derby_teams );

            if ( ! $this->place_single_derby( $derby_teams, $n, $seeds, $assigned_ids ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Places a single derby pair into week 1 opponent slots.
     *
     * @param Schedule_Team_DTO[]           $derby_teams  Two teams from the same club.
     * @param int                           $n            Number of seed positions.
     * @param array<int, Schedule_Team_DTO> &$seeds       Seeds array modified in place.
     * @param array<int, bool>              &$assigned_ids Assigned team IDs modified in place.
     *
     * @return bool True if placed successfully, false otherwise.
     */
    private function place_single_derby(
        array $derby_teams,
        int $n,
        array &$seeds,
        array &$assigned_ids,
    ): bool {
        $d1_seed = null;
        $d2_seed = null;
        foreach ( $seeds as $seed => $t ) {
            if ( $t->id === $derby_teams[0]->id ) {
                $d1_seed = $seed;
            }
            if ( $t->id === $derby_teams[1]->id ) {
                $d2_seed = $seed;
            }
        }

        if ( null === $d1_seed && null === $d2_seed ) {
            return $this->place_unseeded_derby( $derby_teams, $n, $seeds, $assigned_ids );
        }

        if ( null !== $d1_seed && null !== $d2_seed ) {
            return true;
        }

        return $this->place_half_seeded_derby(
            $d1_seed ?? $d2_seed,
            null === $d1_seed ? $derby_teams[0] : $derby_teams[1],
            $n,
            $seeds,
            $assigned_ids
        );
    }

    /**
     * Places an unseeded derby pair into week 1 opponent slots.
     *
     * @param Schedule_Team_DTO[]           $derby_teams  Two teams from the same club.
     * @param int                           $n            Number of seed positions.
     * @param array<int, Schedule_Team_DTO> &$seeds       Seeds array modified in place.
     * @param array<int, bool>              &$assigned_ids Assigned team IDs modified in place.
     *
     * @return bool True if placed, false otherwise.
     */
    private function place_unseeded_derby(
        array $derby_teams,
        int $n,
        array &$seeds,
        array &$assigned_ids,
    ): bool {
        if ( ! isset( $seeds[1] ) && ! isset( $seeds[ $n ] ) ) {
            $seeds[1]                            = $derby_teams[0];
            $seeds[ $n ]                         = $derby_teams[1];
            $assigned_ids[ $derby_teams[0]->id ] = true;
            $assigned_ids[ $derby_teams[1]->id ] = true;
            return true;
        }

        $week1_pairs = $this->get_week1_rotation_pairs( $n );
        $this->shuffle( $week1_pairs );
        foreach ( $week1_pairs as $pair ) {
            if ( ! isset( $seeds[ $pair[0] ] ) && ! isset( $seeds[ $pair[1] ] ) ) {
                $seeds[ $pair[0] ]                   = $derby_teams[0];
                $seeds[ $pair[1] ]                   = $derby_teams[1];
                $assigned_ids[ $derby_teams[0]->id ] = true;
                $assigned_ids[ $derby_teams[1]->id ] = true;
                return true;
            }
        }

        return false;
    }

    /**
     * Places the second team of a derby when one team is already seeded.
     *
     * @param int                           $seeded_number Seed number of the already-seeded team.
     * @param Schedule_Team_DTO             $unseeded_team Second team to place.
     * @param int                           $n             Number of seed positions.
     * @param array<int, Schedule_Team_DTO> &$seeds        Seeds array modified in place.
     * @param array<int, bool>              &$assigned_ids  Assigned team IDs modified in place.
     *
     * @return bool True if placed, false otherwise.
     */
    private function place_half_seeded_derby(
        int $seeded_number,
        Schedule_Team_DTO $unseeded_team,
        int $n,
        array &$seeds,
        array &$assigned_ids,
    ): bool {
        $target = $this->get_week1_opponent( $seeded_number, $n );
        if ( null !== $target && ! isset( $seeds[ $target ] ) ) {
            $seeds[ $target ]                   = $unseeded_team;
            $assigned_ids[ $unseeded_team->id ] = true;
            return true;
        }

        return false;
    }

    /**
     * Get the week 1 rotation pairs for a given number of seeds.
     *
     * @param int $n Total number of seeds.
     *
     * @return array<int, array{0: int, 1: int}> Week 1 pairings.
     */
    private function get_week1_rotation_pairs( int $n ): array {
        if ( 0 !== $n % 2 ) {
            ++$n;
        }
        if ( $n < 2 ) {
            return [];
        }

        $half     = intdiv( $n, 2 );
        $fixtures = [];
        for ( $i = 0; $i < $half; $i++ ) {
            $fixtures[] = [ $i + 1, $n - $i ];
        }

        return $fixtures;
    }

    /**
     * Get the Week 1 opponent for a seed in a circle-rotation schedule.
     *
     * @param int $seed Seed number to look up.
     * @param int $n    Total number of seeds in the rotation.
     *
     * @return int|null Opponent seed for Week 1, or null if no opponent is found.
     */
    private function get_week1_opponent( int $seed, int $n ): ?int {
        $week1 = $this->get_week1_rotation_pairs( $n );
        foreach ( $week1 as $pair ) {
            if ( $pair[0] === $seed ) {
                return $pair[1];
            }
            if ( $pair[1] === $seed ) {
                return $pair[0];
            }
        }
        return null;
    }
}
