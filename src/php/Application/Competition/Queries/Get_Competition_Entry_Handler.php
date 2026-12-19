<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Queries;

use Racketmanager\Application\Common\Query_Label;
use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Domain\Player\Player_Age;
use Racketmanager\Domain\Shared\Utc_Year;
use BackedEnum;
use Racketmanager\Application\Club\Ports\Club_Service_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Competition\DTOs\Competition_Entry_Result;
use Racketmanager\Application\Competition\Ports\Competition_Entry_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Event_Club_Team_Query_Interface;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Ports\Finance_Service_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Event_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Overview_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Player_Query_Interface;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Application\Common\Event_Type_Lookup;
use Racketmanager\Application\Common\Match_Day_Lookup;
use stdClass;
use function array_column;
use function in_array;
use function is_array;
use function is_object;
use function method_exists;
use function str_starts_with;
use function substr;

/**
 * Handles retrieval and preparation of competition entry data.
 *
 * Resolves the requested competition from either a tournament name or competition
 * identifier, validates the requested entry context, and returns a structured
 * competition entry result for tournament, league, or cup entry flows.
 *
 * Tournament entries resolve the relevant tournament and player before building
 * the tournament entry response. League and cup entries require a valid season
 * and club context, including authorisation checks for club-based entry. When no
 * club is supplied and multiple eligible clubs are available, the handler returns
 * a club-selection result instead of an entry form result.
 *
 * The handler converts missing or invalid entities, unavailable seasons,
 * unauthorised club access, and unsupported competition types into error results
 * rather than allowing domain lookup failures to escape to the caller.
 */
final readonly class Get_Competition_Entry_Handler {
    /**
     * Initialises the service with required dependencies.
     *
     * @param Club_Entry_Selection_Service        $club_entry_selection Service for club entry selection operations.
     * @param Competition_Event_Lookup_Interface  $competition_service Service for competition operations.
     * @param Tournament_Event_Query_Interface    $tournament_event Tournament event port.
     * @param Tournament_Lookup_Interface         $tournament_lookup Tournament lookup port.
     * @param Tournament_Overview_Query_Interface $tournament_overview Tournament overview port.
     * @param Tournament_Player_Query_Interface   $tournament_player Tournament player port.
     * @param Player_Reader_Interface             $player_service Service for player operations.
     * @param Club_Service_Interface              $club_service Service for club operations.
     * @param Team_Service_Interface              $team_service Service for team operations.
     * @param Registration_Service_Interface      $registration_service Service for registration operations.
     * @param Competition_Entry_Service_Interface $competition_entry_service Service for competition entry operations.
     * @param Finance_Service_Interface           $finance_service Service for finance operations.
     * @param Event_Club_Team_Query_Interface     $event_query_service Service for event query operations.
     * @param Clock_Interface                     $clock Clock port.
     *
     * @return void
     */
    public function __construct(
        private Club_Entry_Selection_Service $club_entry_selection,
        private Competition_Event_Lookup_Interface $competition_service,
        private Tournament_Event_Query_Interface $tournament_event,
        private Tournament_Lookup_Interface $tournament_lookup,
        private Tournament_Overview_Query_Interface $tournament_overview,
        private Tournament_Player_Query_Interface $tournament_player,
        private Player_Reader_Interface $player_service,
        private Club_Service_Interface $club_service,
        private Team_Service_Interface $team_service,
        private Registration_Service_Interface $registration_service,
        private Competition_Entry_Service_Interface $competition_entry_service,
        private Finance_Service_Interface $finance_service,
        private Event_Club_Team_Query_Interface $event_query_service,
        private Clock_Interface $clock
    ) {
    }

    /**
     * Handles a competition entry query and returns the appropriate entry result.
     *
     * @param Get_Competition_Entry_Query $query Query containing competition, tournament, season, club, player, user, and template context.
     *
     * @return Competition_Entry_Result Result containing the resolved entry form data, club selection list, or an error message.
     */
    public function handle( Get_Competition_Entry_Query $query ): Competition_Entry_Result {
        $resolved = $this->resolve_competition_and_tournament( $query );
        if ( $resolved instanceof Competition_Entry_Result ) {
            return $resolved;
        }

        [ 'competition' => $competition, 'tournament' => $tournament ] = $resolved;

        if ( ! $competition->is_tournament ) {
            return $this->handle_non_tournament_flow( $competition, $query );
        }

        return $tournament
            ? $this->handle_tournament_flow( $tournament, $competition, $query )
            : Competition_Entry_Result::error( Query_Error::TOURNAMENT_NOT_FOUND->value );
    }

    /**
     * Resolves tournament entity by name when specified.
     *
     * @param string|null $tournament_name Optional tournament name.
     *
     * @return Competition_Entry_Result|Tournament|null Resolved tournament, error result, or null if not found.
     */
    private function resolve_tournament( ?string $tournament_name ): Competition_Entry_Result|Tournament|null {
        try {
            return $this->tournament_lookup->get_tournament_by_name( (string) $tournament_name );
        } catch ( Tournament_Not_Found_Exception $e ) {
            return Competition_Entry_Result::error( $e->getMessage() );
        }
    }

    /**
     * Resolves tournament and competition entities based on the query.
     *
     * @param Get_Competition_Entry_Query $query Query containing tournament or competition identifiers.
     *
     * @return Competition_Entry_Result|array{competition: Competition, tournament: ?Tournament}
     */
    private function resolve_competition_and_tournament( Get_Competition_Entry_Query $query ): Competition_Entry_Result|array {
        $tournament = null;
        if ( ! empty( $query->tournament_name ) ) {
            $tournament_result = $this->resolve_tournament( $query->tournament_name );
            if ( $tournament_result instanceof Competition_Entry_Result ) {
                return $tournament_result;
            }
            $tournament = $tournament_result;
        } elseif ( ! $query->competition_name ) {
            return Competition_Entry_Result::error( Query_Error::COMPETITION_NOT_FOUND->value );
        }

        $competition_ref = $tournament ? $tournament->get_competition_id() : $query->competition_name;
        $competition     = $this->resolve_competition( $competition_ref );

        return $competition instanceof Competition_Entry_Result
            ? $competition
            : [
                'competition' => $competition,
                'tournament'  => $tournament,
            ];
    }

    /**
     * Resolves competition entity by reference identifier.
     *
     * @param int|string|null $competition_ref Competition identifier or name.
     *
     * @return Competition_Entry_Result|Competition Resolved competition or error result.
     */
    private function resolve_competition( int|string|null $competition_ref ): Competition_Entry_Result|Competition {
        try {
            return $this->competition_service->get_by_id( $competition_ref );
        } catch ( Competition_Not_Found_Exception $e ) {
            return Competition_Entry_Result::error( $e->getMessage() );
        }
    }

    /**
     * Handles tournament entry workflow and resolves player details.
     *
     * @param Tournament                  $tournament Resolved tournament entity.
     * @param Competition                 $competition Associated competition entity.
     * @param Get_Competition_Entry_Query $query Query containing player and user context.
     *
     * @return Competition_Entry_Result Built tournament entry or error result.
     */
    private function handle_tournament_flow( Tournament $tournament, Competition $competition, Get_Competition_Entry_Query $query ): Competition_Entry_Result {
        if ( ! $tournament->get_competition_object() ) {
            $tournament->set_competition( $competition );
        }

        try {
            $player = $query->player_id
                ? $this->player_service->get_player_by_name( $query->player_id )
                : $this->player_service->get_player( $query->user_id );
        } catch ( Player_Not_Found_Exception $e ) {
            return Competition_Entry_Result::error( $e->getMessage() );
        }

        return $this->build_tournament_entry( $tournament, $player, $query->template, $query->user_id, $query->is_admin );
    }

    /**
     * Orchestrates non-tournament (league/cup) entry flow.
     *
     * @param Competition                 $competition Competition entity.
     * @param Get_Competition_Entry_Query $query Query context.
     *
     * @return Competition_Entry_Result Dispatched entry result or error.
     */
    private function handle_non_tournament_flow( Competition $competition, Get_Competition_Entry_Query $query ): Competition_Entry_Result {
        $season_result = $this->resolve_competition_season( $competition, $query->season );
        if ( $season_result instanceof Competition_Entry_Result ) {
            return $season_result;
        }

        $club_result = $this->resolve_club_for_entry( $competition, $season_result, $query );
        if ( $club_result instanceof Competition_Entry_Result ) {
            return $club_result;
        }

        return $this->dispatch_competition_entry( $competition, (string) $query->season, $season_result, $club_result, $query->template );
    }

    /**
     * Resolves competition season data and populates venue details.
     *
     * @param Competition $competition Competition entity.
     * @param string|null $season Requested season identifier.
     *
     * @return Competition_Entry_Result|array Resolved season data array or error result.
     */
    private function resolve_competition_season( Competition $competition, ?string $season ): Competition_Entry_Result|array {
        if ( ! $season ) {
            return Competition_Entry_Result::error( Query_Error::NO_SEASON_SPECIFIED->value );
        }

        $competition_season = $competition->get_season_by_name( $season );
        if ( ! $competition_season ) {
            return Competition_Entry_Result::error( Query_Error::SEASON_NOT_FOUND->value );
        }

        $competition->set_current_season( $this->clock->now(), $season );

        if ( ! empty( $competition_season['venue'] ) ) {
            try {
                $venue_club                       = $this->club_service->get_club( (int) $competition_season['venue'] );
                $competition_season['venue_name'] = $venue_club->shortcode;
            } catch ( Club_Not_Found_Exception ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
                // venue club not found.
            }
        }

        return $competition_season;
    }

    /**
     * Resolves club entry or delegates to club selection list.
     *
     * @param Competition                 $competition Competition entity.
     * @param array                       $competition_season Competition season data.
     * @param Get_Competition_Entry_Query $query Query context.
     *
     * @return object Resolved club object or error/selection list result.
     */
    private function resolve_club_for_entry( Competition $competition, array $competition_season, Get_Competition_Entry_Query $query ): object {
        if ( $query->club_name ) {
            return $this->resolve_single_club_entry( $query->club_name, $query );
        }

        return $this->resolve_club_selection_list( $competition, $competition_season, $query );
    }

    /**
     * Resolves a specified club by shortcode and validates user entry permissions.
     *
     * @param string                      $club_name Club shortcode.
     * @param Get_Competition_Entry_Query $query Query context.
     *
     * @return object Resolved club object or error result.
     */
    private function resolve_single_club_entry( string $club_name, Get_Competition_Entry_Query $query ): object {
        try {
            $club = $this->club_service->get_club_by_shortcode( $club_name );
        } catch ( Club_Not_Found_Exception ) {
            $club = null;
        }
        if ( ! $club ) {
            return Competition_Entry_Result::error( Query_Error::CLUB_NOT_FOUND->value );
        }

        $club_id   = $this->resolve_club_id( $club );
        $can_enter = $this->club_entry_selection->available_clubs(
            $query->is_admin,
            $query->user_id,
            $club_id,
            $query->entry_level
        );

        if ( ! $can_enter ) {
            return Competition_Entry_Result::error( Query_Error::USER_NOT_AUTHORISED_FOR_CLUB_ENTRY->value );
        }

        return $club;
    }

    /**
     * Builds a club selection list or returns an error if no clubs are available.
     *
     * @param Competition                 $competition Competition entity.
     * @param array                       $competition_season Competition season data.
     * @param Get_Competition_Entry_Query $query Query context.
     *
     * @return Competition_Entry_Result Club selection list result or error result.
     */
    private function resolve_club_selection_list( Competition $competition, array $competition_season, Get_Competition_Entry_Query $query ): Competition_Entry_Result {
        $clubs = $this->club_entry_selection->available_clubs(
            $query->is_admin,
            $query->user_id,
            null,
            $query->entry_level
        );

        if ( $clubs ) {
            return new Competition_Entry_Result(
                type: 'clubs_list',
                competition: $competition,
                clubs: is_array( $clubs ) ? $clubs : [ $clubs ],
                season: $query->season,
                competition_season: $competition_season,
                template: 'entry-form-clubs-list'
            );
        }

        return Competition_Entry_Result::error( Query_Error::NO_CLUB_SPECIFIED->value );
    }

    /**
     * Dispatches competition entry to league or cup entry builders.
     *
     * @param Competition $competition Competition entity.
     * @param string      $season Season identifier.
     * @param array       $competition_season Competition season data.
     * @param object      $club Resolved club object.
     * @param string      $template Template suffix.
     *
     * @return Competition_Entry_Result Dispatched competition entry result or error.
     */
    private function dispatch_competition_entry( Competition $competition, string $season, array $competition_season, object $club, string $template ): Competition_Entry_Result {
        $raw_type = method_exists( $competition, 'get_type' ) ? $competition->get_type() : ( $competition->type ?? '' );
        $type_key = $raw_type instanceof BackedEnum ? (string) $raw_type->value : (string) $raw_type;

        return match ( $type_key ) {
            'league' => $this->build_league_entry( $competition, $season, $competition_season, $club, $template ),
            'cup'    => $this->build_cup_entry( $competition, $season, $competition_season, $club, $template ),
            default  => Competition_Entry_Result::error( Query_Error::INVALID_COMPETITION_TYPE->value ),
        };
    }

    /**
     * Resolves the closing date from the competition season data.
     *
     * @param array $competition_season Competition season data that may contain a non-empty date_closing value.
     *
     * @return string|null The closing date when available, or null when missing, empty, or not a string.
     */
    private function resolve_closing_date( array $competition_season ): ?string {
        $date = $competition_season['date_closing'] ?? null;
        return is_string( $date ) && '' !== $date ? $date : null;
    }

    /**
     * Resolves the entry events for a competition and optional season.
     *
     * Accepts a Competition instance or an object exposing get_id() or id, and returns an empty array when no identifier is available or the competition cannot be found.
     *
     * @param object      $competition Competition entity or object containing a competition identifier.
     * @param string|null $season Optional season used to filter entry events.
     *
     * @return array Entry events for the resolved competition and season, or an empty array when unavailable.
     */
    private function resolve_entry_events( object $competition, ?string $season ): array {
        if ( $competition instanceof Competition ) {
            return $this->competition_service->get_entry_events( $competition, $season );
        }
        $comp_id = method_exists( $competition, 'get_id' ) ? $competition->get_id() : ( $competition->id ?? null );
        if ( ! $comp_id ) {
            return [];
        }
        try {
            $comp_entity = $this->competition_service->get_by_id( (int) $comp_id );
            $response    = $this->competition_service->get_entry_events( $comp_entity, $season );
        } catch ( Competition_Not_Found_Exception ) {
            $response = [];
        }
        return $response;
    }

    /**
     * Updates club entry property or domain object if modified.
     *
     * @param object $club Club entity or data object.
     * @param array  $entry Updated entry map.
     * @param array  $initial Initial entry map before processing.
     */
    private function update_club_entry( object $club, array $entry, array $initial ): void {
        if ( $entry === $initial ) {
            return;
        }

        if ( $club instanceof Club ) {
            $club->set_entry( $entry );
        } else {
            $club->entry = $entry;
        }
    }

    /**
     * Creates a team placeholder object for entry selection.
     *
     * @param int    $team_id Numeric team identifier.
     * @param string $name Team display name.
     *
     * @return stdClass Team placeholder data object.
     */
    private function create_team_placeholder( int $team_id, string $name ): stdClass {
        $placeholder            = new stdClass();
        $placeholder->team_id   = $team_id;
        $placeholder->name      = $name;
        $placeholder->league_id = 0;
        $placeholder->status    = null;
        return $placeholder;
    }

    /**
     * Builds a cup competition entry result for the given competition, season, and club.
     *
     * @param object $competition Competition object used to resolve the competition ID and load related events.
     * @param string $season Season identifier used to filter club teams registered for each event.
     * @param array  $competition_season Competition season data used to resolve season-specific entry details.
     * @param object $club Club object used to resolve the club ID and attach matching event entry data.
     * @param string $template Optional template suffix used to determine the entry result template filename.
     *
     * @return Competition_Entry_Result Cup competition entry result containing competition, club, event, team, match day, closing date, and template data.
     */
    private function build_cup_entry( object $competition, string $season, array $competition_season, object $club, string $template ): Competition_Entry_Result {
        $events  = $this->resolve_entry_events( $competition, $season );
        $club_id = $this->resolve_club_id( $club );
        $entry   = is_array( $club->entry ?? null ) ? $club->entry : [];
        $initial = $entry;

        $events = $this->process_cup_events( $events, $season, $club_id, $entry );
        $this->update_club_entry( $club, $entry, $initial );

        [ $ladies_teams, $mens_teams, $mixed_teams ] = $this->get_club_discipline_teams( $club_id );

        return new Competition_Entry_Result(
            type: 'cup',
            competition: $competition,
            club: $club,
            season: $season,
            competition_season: $competition_season,
            events: $events,
            ladies_teams: $ladies_teams,
            mens_teams: $mens_teams,
            mixed_teams: $mixed_teams,
            match_days: Match_Day_Lookup::all(),
            date_closing: $this->resolve_closing_date( $competition_season ),
            template: ! empty( $template ) ? 'entry-cup-' . $template : 'entry-cup'
        );
    }

    /**
     * Retrieves club teams grouped by women's, men's, and mixed doubles disciplines.
     *
     * @param int $club_id Numeric club identifier.
     *
     * @return array{0: array, 1: array, 2: array} Tuple of [ladies_teams, mens_teams, mixed_teams].
     */
    private function get_club_discipline_teams( int $club_id ): array {
        return [
            $this->team_service->get_teams_for_club( $club_id, 'WD' ),
            $this->team_service->get_teams_for_club( $club_id, 'MD' ),
            $this->team_service->get_teams_for_club( $club_id, 'XD' ),
        ];
    }

    /**
     * Resolves the numeric identifier for a club object or entity.
     *
     * @param object $club Club entity or data object exposing an identifier.
     *
     * @return int The resolved club identifier, or 0 when not resolvable.
     */
    private function resolve_club_id( object $club ): int {
        return method_exists( $club, 'get_id' ) ? (int) $club->get_id() : (int) ( $club->id ?? 0 );
    }

    /**
     * Resolves an event entity from an Event instance or event identifier.
     *
     * @param mixed $event Event entity, identifier, or object containing an event identifier.
     *
     * @return Event|null Resolved Event entity or null if not found.
     */
    private function resolve_event_entity( mixed $event ): ?Event {
        if ( $event instanceof Event ) {
            return $event;
        }

        $event_id = is_object( $event ) && isset( $event->id ) ? (int) $event->id : (int) $event;

        try {
            return $this->competition_service->get_event_by_id( $event_id );
        } catch ( Competition_Not_Found_Exception ) {
            return null;
        }
    }

    /**
     * Processes cup events, attaches matching event teams, and updates entries.
     *
     * @param array  $events List of raw or resolved event objects.
     * @param string $season Season identifier.
     * @param int    $club_id Resolved club identifier.
     * @param array  $entry Collected entry map keyed by event identifier.
     *
     * @return array List of valid resolved Event objects.
     */
    private function process_cup_events( array $events, string $season, int $club_id, array &$entry ): array {
        foreach ( $events as $i => $raw_event ) {
            $event = $this->resolve_event_entity( $raw_event );
            if ( ! ( $event instanceof Event ) ) {
                unset( $events[ $i ] );
                continue;
            }

            $event->set_status( '' );
            $event_teams = $this->event_query_service->get_teams(
                $event,
                [
                    'season' => $season,
                    'club'   => $club_id,
                ]
            );

            foreach ( $event_teams as $event_team ) {
                $event_team->team_info = $this->event_query_service->get_team_info( $event, (int) $event_team->team_id );
                $event->set_team( $event_team );
                $event->set_status( 'checked' );
                $entry[ $event->id ] = $event;
            }

            $events[ $i ] = $event;
        }

        return $events;
    }

    /**
     * Builds a league competition entry result for the specified club and season.
     *
     * @param object $competition Competition object or data object used to resolve the competition ID and related events.
     * @param string $season Season identifier used to filter event team entries.
     * @param array  $competition_season Competition season data used to resolve season-specific entry details.
     * @param object $club Club object or data object used to resolve club teams and mark entered events.
     * @param string $template Optional template suffix used to determine the league entry template name.
     *
     * @return Competition_Entry_Result League entry result containing competition, club, event, match day, closing date, and template data.
     */
    private function build_league_entry( object $competition, string $season, array $competition_season, object $club, string $template ): Competition_Entry_Result {
        $events  = $this->resolve_entry_events( $competition, $season );
        $club_id = $this->resolve_club_id( $club );
        $entry   = is_array( $club->entry ?? null ) ? $club->entry : [];
        $initial = $entry;

        $events = $this->process_league_events( $events, $season, $club_id, $entry );
        $this->update_club_entry( $club, $entry, $initial );

        return new Competition_Entry_Result(
            type: 'league',
            competition: $competition,
            club: $club,
            season: $season,
            competition_season: $competition_season,
            events: $events,
            match_days: Match_Day_Lookup::all(),
            date_closing: $this->resolve_closing_date( $competition_season ),
            template: ! empty( $template ) ? 'entry-league-' . $template : 'entry-league'
        );
    }

    /**
     * Processes league events, enriches event teams, and updates entries.
     *
     * @param array  $events Raw list of events or event IDs.
     * @param string $season Season identifier.
     * @param int    $club_id Resolved club identifier.
     * @param array  $entry Reference to club entry array to update.
     *
     * @return array List of processed Event instances.
     */
    private function process_league_events( array $events, string $season, int $club_id, array &$entry ): array {
        foreach ( $events as $i => $raw_event ) {
            $event = $this->resolve_event_entity( $raw_event );
            if ( ! ( $event instanceof Event ) ) {
                unset( $events[ $i ] );
                continue;
            }

            $this->process_single_league_event( $event, $season, $club_id );
            $events[ $i ] = $event;

            if ( ! empty( $event->status ) ) {
                $entry[ $event->id ] = true;
            }
        }

        return $events;
    }

    /**
     * Prepares and attaches event teams and available club teams to a league event.
     *
     * @param Event  $event Event instance to configure.
     * @param string $season Season identifier.
     * @param int    $club_id Resolved club identifier.
     */
    private function process_single_league_event( Event $event, string $season, int $club_id ): void {
        $event->set_status( '' );

        $event_teams = $this->event_query_service->get_teams(
            $event,
            [
                'season' => $season,
                'club'   => $club_id,
            ]
        );

        foreach ( $event_teams as $event_team ) {
            $event_team->team_info = $this->event_query_service->get_team_info( $event, (int) $event_team->team_id );
            $is_entered            = in_array( (string) $event_team->profile, [ '0', '1', '2' ], true );

            $event_team->status = $is_entered ? 'checked' : '';
            if ( $is_entered ) {
                $event->set_status( 'checked' );
            }
        }

        $event_type = Event_Type_Lookup::team_type_for_event( $event->type );
        $all_teams  = $this->team_service->get_teams_for_club( $club_id, $event_type );

        $entered_team_ids = array_flip( array_column( $event_teams, 'team_id' ) );
        $available_teams  = array_values(
            array_filter(
                $all_teams,
                static fn( object $team ): bool => ! isset( $entered_team_ids[ $team->id ] )
            )
        );

        foreach ( $available_teams as $team ) {
            if ( ! empty( $team->league_id ) ) {
                $team_title    = $team->title ?? $team->name ?? '';
                $event_teams[] = $this->create_team_placeholder( (int) $team->id, $team_title );
            }
        }

        $event_teams[] = $this->create_team_placeholder( 0, Query_Label::NEW_TEAM->value );

        $event->set_event_teams( $event_teams );
        $event->set_teams( $available_teams );
    }

    /**
     * Calculates a player's age as of the tournament end year.
     *
     * @param Player|null $player Player entering the tournament.
     * @param string      $tournament_end_date Tournament end date in Y-m-d format; when it has no 4-digit year
     *                                         (e.g. empty), the current UTC year from the clock is used.
     *
     * @return int Player's age or 0 if player or birth year is missing.
     */
    private function calculate_player_age( ?Player $player, string $tournament_end_date ): int {
        $year_of_birth = $player?->year_of_birth;
        if ( empty( $year_of_birth ) ) {
            $year_of_birth = null;
        }
        if ( 1 !== preg_match( '/^\d{4}/', $tournament_end_date ) ) {
            $tournament_end_date = (string) Utc_Year::of( $this->clock->now() );
        }
        return Player_Age::calculate( $year_of_birth, $tournament_end_date );
    }

    /**
     * Determines whether a player meets gender and age eligibility requirements for an event.
     *
     * @param object      $event Tournament event object.
     * @param Player|null $player Player entering the tournament.
     * @param int         $player_age Player's calculated age.
     *
     * @return bool True if the player is eligible, false otherwise.
     */
    private function is_player_eligible_for_event( object $event, ?Player $player, int $player_age ): bool {
        $gender = $player?->gender ?? '';

        $gender_eligible = match ( $gender ) {
            'M'     => ! str_starts_with( $event->type, 'W' ) && ! str_starts_with( $event->type, 'G' ),
            'F'     => ! str_starts_with( $event->type, 'M' ) && ! str_starts_with( $event->type, 'B' ),
            default => false,
        };

        if ( ! $gender_eligible ) {
            return false;
        }

        if ( empty( $event->age_limit ) || 'open' === $event->age_limit || empty( $player_age ) ) {
            return true;
        }

        $min_age = ( $event->age_limit >= 30 && 'F' === $gender && ! empty( $event->age_offset ) )
            ? $event->age_limit - $event->age_offset
            : $event->age_limit;

        return $event->age_limit >= 30 ? $player_age >= $min_age : $player_age <= $event->age_limit;
    }

    /**
     * Builds player entries map for the eligible tournament events.
     *
     * @param array $events Eligible tournament events.
     * @param int   $player_id Player ID.
     * @param int   $season Tournament season.
     *
     * @return array<int|string, stdClass> Array of player entries indexed by event ID.
     */
    private function build_player_entries( array $events, int $player_id, int $season ): array {
        $player_entries = [];

        foreach ( $events as $event ) {
            $entry_details = $this->tournament_player->get_player_entry_for_event( $event->get_id(), $player_id, $season );
            if ( ! $entry_details ) {
                continue;
            }

            $player_entry          = new stdClass();
            $player_entry->team_id = $entry_details->team_id;
            if ( ! empty( $entry_details->partner_id ) ) {
                $player_entry->partner_id   = $entry_details->partner_id;
                $player_entry->partner_name = $entry_details->partner_name;
            }
            $player_entry->event          = $event->name;
            $player_entries[ $event->id ] = $player_entry;
        }

        return $player_entries;
    }

    /**
     * Builds a tournament competition entry result for the specified tournament and player.
     *
     * Determines eligible events based on player gender and age, loads existing player event entries,
     * tournament fees, player payments, club memberships, and tournament entry details, then packages
     * the data for rendering with the selected entry template.
     *
     * @param Tournament  $tournament Tournament for which the entry result is being built.
     * @param Player|null $player Player entering the tournament, or null when no player is selected.
     * @param string      $template Optional template suffix used to select the tournament entry template.
     * @param int         $user_id User ID associated with the entry context.
     * @param bool        $can_manage Whether the current context allows management of the entry.
     *
     * @return Competition_Entry_Result Tournament entry result containing tournament, player, eligible events, entry details, memberships, permissions, and template information.
     */
    private function build_tournament_entry( Tournament $tournament, ?Player $player, string $template, int $user_id = 0, bool $can_manage = false ): Competition_Entry_Result {
        $player_id     = $player ? $player->get_id() : 0;
        $tournament_id = $tournament->get_id();
        $season        = $tournament->get_season();
        $player_age    = $this->calculate_player_age( $player, $tournament->date_end );

        $tournament->set_fees( $this->tournament_overview->get_fees( $tournament_id ) );
        $tournament->set_payments( $this->finance_service->get_tournament_paid_total_for_player( $player_id, $tournament_id ) );

        $raw_events     = $this->tournament_event->get_events_for_tournament( $tournament_id );
        $allowed_events = array_values(
            array_filter(
                $raw_events,
                static fn( object $event ): bool => $tournament->is_event_allowed( $event, true, $raw_events )
            )
        );

        $eligible_events = array_values(
            array_filter(
                $allowed_events,
                fn( object $event ): bool => $this->is_player_eligible_for_event( $event, $player, $player_age )
            )
        );

        $player_entries   = $this->build_player_entries( $eligible_events, $player_id, $season );
        $club_memberships = $player_id ? $this->registration_service->get_clubs_for_player( $player_id ) : [];
        $tournament_entry = $player_id ? $this->competition_entry_service->get_tournament_entry_by_tournament_and_player( $tournament_id, $player_id ) : null;
        $template_name    = ! empty( $template ) ? 'entry-tournament-' . $template : 'entry-tournament';

        return new Competition_Entry_Result(
            type: 'tournament',
            tournament: $tournament,
            player: $player,
            season: $tournament->season,
            events: $eligible_events,
            player_entries: $player_entries,
            club_memberships: $club_memberships,
            tournament_entry: $tournament_entry,
            user_id: $user_id,
            can_manage: $can_manage,
            template: $template_name
        );
    }
}
