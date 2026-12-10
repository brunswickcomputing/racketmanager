<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition\Scheduling;

use Closure;

/**
 * Handles detection, greedy pairing, host determination, and scheduling of replacement matches for byes.
 */
final class Bye_Match_Replacer {
    private Closure $shuffle_fn;

    /**
     * @param Fixture_Conflict_Simulator $simulator  Simulator used for match date resolution.
     * @param Closure|null               $shuffle_fn Optional shuffle closure `fn( array &$items ): void`.
     */
    public function __construct(
        private readonly Fixture_Conflict_Simulator $simulator,
        ?Closure $shuffle_fn = null,
    ) {
        $this->shuffle_fn = $shuffle_fn ?? static function ( array &$items ): void {
            shuffle( $items );
        };
    }

    /**
     * Replaces compatible bye entries in under-populated divisions with additional intra-division matches.
     *
     * @param array<int|string, Schedule_Division_DTO> $divisions           Division data keyed by division ID.
     * @param array                                    $best_schedule       Schedule data modified in place.
     * @param array                                    $best_home_counts    Home match counts modified in place.
     * @param int                                      $total_weeks         Total weeks in the season.
     * @param int                                      $teams_per_division  Maximum teams per division threshold.
     * @param array                                    $team_resources      Team court resources mapping.
     * @param array                                    $match_dates         Season match dates.
     *
     * @return void
     */
    public function add_bye_replacement_matches(
        array $divisions,
        array &$best_schedule,
        array &$best_home_counts,
        int $total_weeks,
        int $teams_per_division,
        array $team_resources,
        array $match_dates
    ): void {
        $under_populated_div_ids = $this->get_under_populated_division_ids( $divisions, $teams_per_division );
        if ( empty( $under_populated_div_ids ) ) {
            return;
        }

        $run = new Bye_Replacement_Run(
            $best_schedule,
            $best_home_counts,
            $this->build_initial_meeting_counts( $best_schedule ),
            $team_resources,
            $match_dates
        );

        for ( $week = 1; $week <= $total_weeks; $week++ ) {
            $context = $this->create_weekly_context( $run->schedule, $week );

            $teams_with_byes = $this->collect_weekly_bye_candidates(
                $under_populated_div_ids,
                $divisions,
                $run,
                $context
            );

            ( $this->shuffle_fn )( $teams_with_byes );

            $removed_indexes = $this->process_weekly_bye_pairings(
                $teams_with_byes,
                $run,
                $context
            );

            $run->remove_matches( $week, $removed_indexes );
        }

        $best_schedule    = $run->schedule;
        $best_home_counts = $run->home_counts;
    }

    /**
     * Indexes initial head-to-head meeting counts per division from non-bye matches.
     *
     * @param array $schedule Schedule data keyed by division ID.
     *
     * @return array Meeting counts structure: [div_id][pair_key => [team_id => count]].
     */
    private function build_initial_meeting_counts( array $schedule ): array {
        $meeting_counts = [];
        foreach ( $schedule as $meeting_div_id => $div_data ) {
            foreach ( $div_data['weeks'] as $matches ) {
                foreach ( $matches as $match ) {
                    /** @var Scheduled_Match_DTO $match */
                    $this->record_initial_match_meeting( $match, $meeting_div_id, $meeting_counts );
                }
            }
        }

        return $meeting_counts;
    }

    /**
     * Records head-to-head meeting count for an initial non-bye match.
     *
     * @param Scheduled_Match_DTO $match          Match DTO to inspect.
     * @param int|string          $div_id         Division identifier.
     * @param array               &$meeting_counts Meeting counts map modified in place.
     */
    private function record_initial_match_meeting(
        Scheduled_Match_DTO $match,
        int|string $div_id,
        array &$meeting_counts,
    ): void {
        if ( $match->is_bye || null === $match->home_id || null === $match->away_id ) {
            return;
        }

        $key = $this->meeting_key( $match->home_id, $match->away_id );
        if ( ! isset( $meeting_counts[ $div_id ][ $key ] ) ) {
            $meeting_counts[ $div_id ][ $key ] = [
                $match->home_id => 0,
                $match->away_id => 0,
            ];
        }
        ++$meeting_counts[ $div_id ][ $key ][ $match->home_id ];
    }

    /**
     * Identifies division IDs that have fewer teams than the maximum teams per division.
     *
     * @param array $divisions          Division data keyed by division ID.
     * @param int   $teams_per_division Maximum teams per division.
     *
     * @return array<int|string> List of under-populated division IDs.
     */
    private function get_under_populated_division_ids( array $divisions, int $teams_per_division ): array {
        $under_populated_div_ids = [];
        foreach ( $divisions as $div_id => $division ) {
            if ( count( $division->teams ) <= ( $teams_per_division - 1 ) ) {
                $under_populated_div_ids[] = $div_id;
            }
        }

        return $under_populated_div_ids;
    }

    /**
     * Builds weekly pairing context by inspecting the schedule for a given week across all divisions.
     *
     * @param array $schedule Schedule data keyed by division ID.
     * @param int   $week     The week number to inspect.
     *
     * @return Bye_Pairing_Context
     */
    private function create_weekly_context( array $schedule, int $week ): Bye_Pairing_Context {
        $already_playing = [];
        $occupied_courts = [];
        $home_teams      = [];

        foreach ( $schedule as $s_div_id => $div_data ) {
            foreach ( $div_data['weeks'][ $week ] ?? [] as $match ) {
                /** @var Scheduled_Match_DTO $match */
                $this->record_weekly_match_activity(
                    $match,
                    $s_div_id,
                    $already_playing,
                    $occupied_courts,
                    $home_teams
                );
            }
        }

        return new Bye_Pairing_Context( $already_playing, $occupied_courts, $home_teams, $week );
    }

    /**
     * Records court and team playing activity for a weekly scheduled match.
     *
     * @param Scheduled_Match_DTO $match            Match to inspect.
     * @param int|string          $div_id           Division identifier.
     * @param array               &$already_playing Already playing map modified in place.
     * @param array               &$occupied_courts Occupied courts map modified in place.
     * @param array               &$home_teams      Home teams map modified in place.
     */
    private function record_weekly_match_activity(
        Scheduled_Match_DTO $match,
        int|string $div_id,
        array &$already_playing,
        array &$occupied_courts,
        array &$home_teams,
    ): void {
        if ( $match->is_bye ) {
            return;
        }

        if ( null !== $match->home_id ) {
            $already_playing[ $div_id ][ $match->home_id ] = true;
            $home_teams[ $match->home_id ]                 = true;
        }
        if ( null !== $match->away_id ) {
            $already_playing[ $div_id ][ $match->away_id ] = true;
        }
        if ( ! empty( $match->resource ) && 'N/A' !== $match->resource ) {
            $occupied_courts[ $match->resource ] = true;
        }
    }

    /**
     * Collects bye candidates eligible for replacement in the specified week.
     *
     * @param array<int|string>                        $under_div_ids Under-populated division IDs.
     * @param array<int|string, Schedule_Division_DTO> $divisions     Division data keyed by division ID.
     * @param Bye_Replacement_Run                      $run           Bye replacement run state.
     * @param Bye_Pairing_Context                      $context       Current week pairing context.
     *
     * @return array List of bye candidate descriptors.
     */
    private function collect_weekly_bye_candidates(
        array $under_div_ids,
        array $divisions,
        Bye_Replacement_Run $run,
        Bye_Pairing_Context $context
    ): array {
        $teams_with_byes = [];
        $week            = $context->week;
        foreach ( $under_div_ids as $under_div_id ) {
            foreach ( $run->schedule[ $under_div_id ]['weeks'][ $week ] ?? [] as $idx => $match ) {
                if ( $match->is_bye && null !== $match->bye_team_id && ! $context->is_team_playing( $under_div_id, $match->bye_team_id ) ) {
                    $team_data = $divisions[ $under_div_id ]->find_team( $match->bye_team_id );
                    if ( null === $team_data ) {
                        continue;
                    }
                    $teams_with_byes[] = [
                        'div_id'    => $under_div_id,
                        'match_idx' => $idx,
                        'team_data' => $team_data,
                    ];
                }
            }
        }

        return $teams_with_byes;
    }

    /**
     * Processes greedy pairing of bye candidates for a given week.
     *
     * @param array               $candidates Bye candidates to pair.
     * @param Bye_Replacement_Run $run        Bye replacement run state.
     * @param Bye_Pairing_Context $context    Weekly context modified in place.
     *
     * @return array Map of division ID to array of match indices to remove.
     */
    private function process_weekly_bye_pairings(
        array $candidates,
        Bye_Replacement_Run $run,
        Bye_Pairing_Context $context
    ): array {
        $to_process      = $candidates;
        $removed_indexes = [];
        $remaining_count = count( $to_process );

        while ( $remaining_count >= 2 ) {
            $t1_info = array_shift( $to_process );
            --$remaining_count;

            foreach ( $to_process as $i => $t2_info ) {
                if ( $t1_info['div_id'] !== $t2_info['div_id'] ) {
                    continue;
                }

                $div_id = $t1_info['div_id'];
                /** @var Schedule_Team_DTO $team_a */
                $team_a = $t1_info['team_data'];
                /** @var Schedule_Team_DTO $team_b */
                $team_b = $t2_info['team_data'];
                $key    = $this->meeting_key( $team_a->id, $team_b->id );

                $current_pair_counts = $run->meeting_counts[ $div_id ][ $key ] ?? [
                    $team_a->id => 0,
                    $team_b->id => 0,
                ];

                if ( array_sum( $current_pair_counts ) >= 3 ) {
                    continue;
                }

                $host_info = $this->determine_match_host(
                    $team_a,
                    $team_b,
                    $div_id,
                    $current_pair_counts,
                    $context,
                    $run->team_resources
                );

                if ( null === $host_info ) {
                    continue;
                }

                [ $home, $away, $home_res ] = $host_info;
                array_splice( $to_process, $i, 1 );
                --$remaining_count;

                $this->apply_bye_replacement_match(
                    $run,
                    $context,
                    new Bye_Match_Params(
                        $div_id,
                        $t1_info['match_idx'],
                        $home,
                        $away,
                        $home_res,
                        $key
                    )
                );

                $removed_indexes[ $div_id ][] = $t2_info['match_idx'];
                break;
            }
        }

        return $removed_indexes;
    }

    /**
     * Determines which team should host an extra match between two bye candidates, if eligible.
     *
     * @param Schedule_Team_DTO   $team_a              First candidate team.
     * @param Schedule_Team_DTO   $team_b              Second candidate team.
     * @param int|string          $div_id              Division ID.
     * @param array               $current_pair_counts Current head-to-head match counts for the pair.
     * @param Bye_Pairing_Context $context             Weekly pairing context.
     * @param array               $team_resources      Team court resources.
     *
     * @return array{0: Schedule_Team_DTO, 1: Schedule_Team_DTO, 2: string}|null Array of [home_team, away_team, home_resource] or null if neither can host.
     */
    private function determine_match_host(
        Schedule_Team_DTO $team_a,
        Schedule_Team_DTO $team_b,
        int|string $div_id,
        array $current_pair_counts,
        Bye_Pairing_Context $context,
        array $team_resources
    ): ?array {
        $res_a = $team_resources[ $div_id ][ $team_a->id ] ?? 'N/A';
        $res_b = $team_resources[ $div_id ][ $team_b->id ] ?? 'N/A';

        $can_a_host = ( ( $current_pair_counts[ $team_a->id ] ?? 0 ) < 2 )
            && ! $context->is_court_occupied( $res_a )
            && ! $context->is_team_home( $team_a->id );

        $can_b_host = ( ( $current_pair_counts[ $team_b->id ] ?? 0 ) < 2 )
            && ! $context->is_court_occupied( $res_b )
            && ! $context->is_team_home( $team_b->id );

        if ( ! $can_a_host && ! $can_b_host ) {
            return null;
        }

        return $this->select_host_candidate( $team_a, $team_b, $res_a, $res_b, $can_a_host, $can_b_host, $current_pair_counts );
    }

    /**
     * Selects between eligible host candidates based on historical home match balance.
     *
     * @param Schedule_Team_DTO $team_a              First candidate team.
     * @param Schedule_Team_DTO $team_b              Second candidate team.
     * @param string            $res_a               First candidate court resource.
     * @param string            $res_b               Second candidate court resource.
     * @param bool              $can_a_host          Whether first candidate can host.
     * @param bool              $can_b_host          Whether second candidate can host.
     * @param array             $current_pair_counts Current head-to-head match counts.
     *
     * @return array{0: Schedule_Team_DTO, 1: Schedule_Team_DTO, 2: string} [home, away, resource]
     */
    private function select_host_candidate(
        Schedule_Team_DTO $team_a,
        Schedule_Team_DTO $team_b,
        string $res_a,
        string $res_b,
        bool $can_a_host,
        bool $can_b_host,
        array $current_pair_counts
    ): array {
        if ( $can_a_host && $can_b_host ) {
            $a_home_count = $current_pair_counts[ $team_a->id ] ?? 0;
            $b_home_count = $current_pair_counts[ $team_b->id ] ?? 0;

            return $a_home_count <= $b_home_count
                ? [ $team_a, $team_b, $res_a ]
                : [ $team_b, $team_a, $res_b ];
        }

        return $can_a_host
            ? [ $team_a, $team_b, $res_a ]
            : [ $team_b, $team_a, $res_b ];
    }

    /**
     * Applies a bye replacement match to the schedule and updates tracking states.
     *
     * @param Bye_Replacement_Run $run     Bye replacement run state.
     * @param Bye_Pairing_Context $context Weekly pairing context modified in place.
     * @param Bye_Match_Params    $params  Bye match parameter values.
     *
     * @return void
     */
    private function apply_bye_replacement_match(
        Bye_Replacement_Run $run,
        Bye_Pairing_Context $context,
        Bye_Match_Params $params
    ): void {
        $div_id    = $params->div_id;
        $week      = $context->week;
        $match_idx = $params->match_idx;
        $home      = $params->home;
        $away      = $params->away;
        $home_res  = $params->home_res;
        $pair_key  = $params->pair_key;

        $new_match = Scheduled_Match_DTO::fixture(
            $home,
            $away,
            $this->simulator->match_date_for( $home, $week, $run->match_dates ),
            $home_res,
            'Extra Match',
            true,
        );

        $run->record_match( $div_id, $week, $match_idx, $new_match );
        $run->increment_home_count( $div_id, $home->id );
        $run->increment_meeting_count( $div_id, $pair_key, $home->id, $away->id );

        $context->mark_team_playing( $div_id, $home->id );
        $context->mark_team_playing( $div_id, $away->id );
        $context->mark_court_occupied( $home_res );
        $context->mark_team_home( $home->id );
    }

    /**
     * Generates a consistent meeting key for two integer identifiers.
     *
     * @param int $a First identifier.
     * @param int $b Second identifier.
     *
     * @return string Normalized meeting key containing the lower identifier first.
     */
    private function meeting_key( int $a, int $b ): string {
        return min( $a, $b ) . '_' . max( $a, $b );
    }
}
