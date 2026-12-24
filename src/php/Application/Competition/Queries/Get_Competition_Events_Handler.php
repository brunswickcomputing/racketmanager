<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Competition\DTOs\Competition_Events_Result;
use Racketmanager\Application\Competition\Ports\Competition_Season_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Season\Exceptions\Season_Not_Found_Exception;
use Throwable;
use function is_numeric;

/**
 * Handler for resolving [competition-events] shortcode data into a view model.
 */
readonly class Get_Competition_Events_Handler {
    /**
     * Initialises the instance with competition and season services.
     *
     * @param Competition_Event_Query_Interface    $competition_event Competition event port.
     * @param Competition_Lookup_Interface         $competition_lookup Competition lookup port.
     * @param Competition_Season_Service_Interface $competition_season_service The competition season service dependency.
     *
     * @return void
     */
    public function __construct(
        private Competition_Event_Query_Interface $competition_event,
        private Competition_Lookup_Interface $competition_lookup,
        private Competition_Season_Service_Interface $competition_season_service
    ) {}

    /**
     * Handles a competition events query and returns the resolved competition events result.
     *
     * Resolves the current season on the competition before loading events, which may update the competition instance state.
     *
     * @param Get_Competition_Events_Query $query Query containing the competition identifier, optional season, and template variant.
     *
     * @return Competition_Events_Result Result containing the competition events data, or an error result when the competition or season cannot be resolved.
     * @throws Throwable If an uncaught dependency, slug decoding, season resolution, or filtering error occurs.
     */
    public function handle( Get_Competition_Events_Query $query ): Competition_Events_Result {
        $comp_id = $query->competition_id ?? $query->competition_name;
        if ( null === $comp_id || '' === $comp_id ) {
            return Competition_Events_Result::error( Query_Error::COMPETITION_NOT_FOUND->value );
        }

        if ( is_string( $comp_id ) ) {
            $comp_id = Seo_Slug::decode( $comp_id );
        }

        try {
            $competition = $this->competition_lookup->get_by_id( $comp_id );
        } catch ( Competition_Not_Found_Exception $e ) {
            return Competition_Events_Result::error( $e->getMessage() );
        }

        $this->competition_season_service->resolve_current_season( $competition, (string) ( $query->season ?? '' ) );

        $season_name = $competition->current_season['name'] ?? null;
        $season_int  = $query->season ?? ( ( is_numeric( $season_name ) ) ? (int) $season_name : null );

        try {
            $events = $this->competition_event->get_events_with_details_for_competition( (int) $competition->get_id(), $season_int );
            $events = $this->filter_by_allowlist( $competition, (string) $season_name, $events );

            $template = '' !== $query->template ? 'events-' . $query->template : 'events';

            $result = new Competition_Events_Result(
                competition: $competition,
                events: $events,
                template: $template
            );
        } catch ( Season_Not_Found_Exception $e ) {
            $result = Competition_Events_Result::error( $e->getMessage() );
        }

        return $result;
    }

    /**
     * Restrict events to the season's frontend allowlist. An unset or empty allowlist shows all events.
     *
     * @param object      $competition Competition.
     * @param string|null $season_name Season name.
     * @param array       $events      Events with details.
     *
     * @return array
     */
    private function filter_by_allowlist( object $competition, ?string $season_name, array $events ): array {
        $season_config = null !== $season_name ? $competition->get_season_config( $season_name ) : null;
        $allowlist     = is_array( $season_config ) ? ( $season_config['entry_events'] ?? null ) : null;
        if ( ! is_array( $allowlist ) || empty( $allowlist ) ) {
            return $events;
        }
        $allowed_ids = array_map( 'intval', $allowlist );

        return array_values(
            array_filter(
                $events,
                static fn( $event ): bool => in_array( (int) ( $event->event_id ), $allowed_ids, true )
            )
        );
    }
}
