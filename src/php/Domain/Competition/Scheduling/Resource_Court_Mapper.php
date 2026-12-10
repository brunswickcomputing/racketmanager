<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition\Scheduling;

/**
 * Maps teams to shared physical court resources and ranks divisions by aggregate club demand.
 */
final class Resource_Court_Mapper {

    /**
     * Maps division teams to shared physical court resources by grouping teams by club and slot,
     * interleaving teams across events, and pairing them onto courts.
     *
     * @param array<int, Schedule_Division_DTO> $divisions Division objects containing teams to be assigned to physical court resources.
     *
     * @return array{team_resources: array<int, array<int, string>>, resource_pairings: array<string, array<int, array{id: int, name: string, division: string, league: string, league_id: int}>>}
     */
    public function map_physical_courts( array $divisions ): array {
        $grouped_teams     = $this->group_teams_by_club_slot( $divisions );
        $team_resources    = [];
        $resource_pairings = [];

        foreach ( $grouped_teams as $key => $entries ) {
            $interleaved = $this->interleave_by_event( $entries );
            $this->assign_court_resources( $key, $interleaved, $team_resources, $resource_pairings );
        }

        return [
            'team_resources'    => $team_resources,
            'resource_pairings' => $resource_pairings,
        ];
    }

    /**
     * Groups all division teams by club and slot key.
     *
     * @param array<int, Schedule_Division_DTO> $divisions Division objects containing teams.
     *
     * @return array<string, list<array{team: Schedule_Team_DTO, league_id: int, league_name: string}>>
     */
    private function group_teams_by_club_slot( array $divisions ): array {
        $grouped = [];

        foreach ( $divisions as $league_id => $division ) {
            foreach ( $division->teams as $team ) {
                $key               = $team->club_id . '_' . $team->slot();
                $grouped[ $key ][] = [
                    'team'        => $team,
                    'league_id'   => $league_id,
                    'league_name' => $division->league_name,
                ];
            }
        }

        return $grouped;
    }

    /**
     * Interleaves teams across events so pairs alternate between different events where possible.
     *
     * @param list<array{team: Schedule_Team_DTO, league_id: int, league_name: string}> $entries Team entries for a club slot.
     *
     * @return list<array{team: Schedule_Team_DTO, league_id: int, league_name: string}> Interleaved entries.
     */
    private function interleave_by_event( array $entries ): array {
        $by_event = [];
        foreach ( $entries as $entry ) {
            $by_event[ $entry['team']->event_id ][] = $entry;
        }

        $interleaved = [];
        $max_count   = max( array_map( 'count', $by_event ) );
        for ( $i = 0; $i < $max_count; $i++ ) {
            foreach ( $by_event as $event_teams ) {
                if ( isset( $event_teams[ $i ] ) ) {
                    $interleaved[] = $event_teams[ $i ];
                }
            }
        }

        return $interleaved;
    }

    /**
     * Assigns physical court resource IDs and pairings to interleaved club slot teams.
     *
     * @param string                                                                                                    $key               Club slot key.
     * @param list<array{team: Schedule_Team_DTO, league_id: int, league_name: string}>                                 $interleaved       Interleaved team entries.
     * @param array<int, array<int, string>>                                                                            &$team_resources   Team resources map modified in place.
     * @param array<string, array<int, array{id: int, name: string, division: string, league: string, league_id: int}>> &$resource_pairings Resource pairings map modified in place.
     */
    private function assign_court_resources(
        string $key,
        array $interleaved,
        array &$team_resources,
        array &$resource_pairings,
    ): void {
        foreach ( $interleaved as $idx => $entry ) {
            $team = $entry['team'];
            $res  = $key . '_C' . intdiv( $idx, 2 );
            $team_resources[ $entry['league_id'] ][ $team->id ] = $res;
            $resource_pairings[ $res ][]                        = [
                'id'        => $team->id,
                'name'      => $team->name,
                'division'  => $entry['league_name'],
                'league'    => $entry['league_name'],
                'league_id' => $entry['league_id'],
            ];
        }
    }

    /**
     * Rank divisions by aggregate club demand, highest demand first.
     *
     * @param array<int, Schedule_Division_DTO> $divisions Divisions keyed by division identifier.
     *
     * @return array<int, Schedule_Division_DTO> Divisions reordered by descending aggregate club demand.
     */
    public function rank_divisions( array $divisions ): array {
        $club_demand = [];
        foreach ( $divisions as $division ) {
            foreach ( $division->teams as $team ) {
                $club_demand[ $team->club_id ] = ( $club_demand[ $team->club_id ] ?? 0 ) + 1;
            }
        }
        $scores = [];
        foreach ( $divisions as $id => $division ) {
            $score = 0;
            foreach ( $division->teams as $team ) {
                $score += $club_demand[ $team->club_id ];
            }
            $scores[ $id ] = $score;
        }
        arsort( $scores );
        $ordered = [];
        foreach ( array_keys( $scores ) as $id ) {
            $ordered[ $id ] = $divisions[ $id ];
        }
        return $ordered;
    }
}
