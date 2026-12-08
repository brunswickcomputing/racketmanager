<?php
declare( strict_types=1 );

/**
 * Admin League Schedule Presenter
 *
 * @package RacketManager
 * @subpackage Admin/Presenters
 */

namespace Racketmanager\Admin\Presenters;

use Racketmanager\Admin\View_Models\Admin_League_Schedule_Event_View_Model;
use Racketmanager\Admin\View_Models\Admin_League_Schedule_Page_View_Model;
use Racketmanager\Application\Ports\Manage_Url_Resolver_Interface;
use Racketmanager\Public_Api;
use function array_filter;
use function array_key_exists;
use function array_values;
use function is_array;
use function is_object;
use function method_exists;

/**
 * Builds the admin league schedule page view model.
 *
 * Converts competition details, season context, event data, and optional scheduling
 * report flash data into the normalised structures required by the admin schedule
 * template.
 *
 * @package RacketManager
 * @subpackage Admin\Presenters
 */
final readonly class Admin_League_Schedule_Presenter {

    /**
     * Admin_League_Schedule_Presenter constructor.
     *
     * @param Manage_Url_Resolver_Interface|null $url_resolver URL resolver for admin and portal routes.
     */
    public function __construct(
        private ?Manage_Url_Resolver_Interface $url_resolver = null,
    ) {}

    /**
     * Build the admin league schedule page view model from competition, season, events, and schedule report data.
     *
     * @param object                                                                       $competition Competition-like object used to resolve the competition ID and type.
     * @param string                                                                       $season Season identifier used as the default event season.
     * @param array<int,Admin_League_Schedule_Event_View_Model|array<string,mixed>|object> $events Event view models or raw event data to present.
     * @param array<string,mixed>|null                                                     $schedule_report Optional schedule report data to normalise for the page view model.
     *
     * @return Admin_League_Schedule_Page_View_Model
     */
    public function present(
        object $competition,
        string $season,
        array $events,
        ?array $schedule_report = null,
    ): Admin_League_Schedule_Page_View_Model {
        $competition_id = $this->resolve_competition_id( $competition );
        $comp_type      = $this->resolve_competition_type( $competition );

        $schedule_events = array();
        foreach ( $events as $event_item ) {
            $view_model = $this->present_event( $event_item, $competition_id, $comp_type, $season );
            if ( null !== $view_model ) {
                $schedule_events[] = $view_model;
            }
        }

        return new Admin_League_Schedule_Page_View_Model(
            competition: $competition,
            season: $season,
            competition_id: $competition_id,
            events: $schedule_events,
            schedule_report: $this->normalise_schedule_report( $schedule_report ),
        );
    }

    /**
     * Resolves the competition identifier from the provided competition object.
     *
     * @param object $competition Competition object that may expose an ID via get_id() or an id property.
     *
     * @return int Competition ID, or 0 when no ID is available.
     */
    private function resolve_competition_id( object $competition ): int {
        return method_exists( $competition, 'get_id' ) ? $competition->get_id() : ( $competition->id ?? 0 );
    }

    /**
     * Resolves the competition type from the provided competition object.
     *
     * @param object $competition Competition object that may expose the type through a get_type() method or type property.
     *
     * @return string The resolved competition type, or an empty string when unavailable.
     */
    private function resolve_competition_type( object $competition ): string {
        return method_exists( $competition, 'get_type' ) ? $competition->get_type() : ( $competition->type ?? '' );
    }

    /**
     * Converts an event item into an admin league schedule event view model.
     *
     * @param mixed  $event_item Event data as an existing view model, array, or object.
     * @param int    $competition_id Competition identifier used to build the event link.
     * @param string $comp_type Competition type used to build the event link.
     * @param string $default_season Default season used when the event season is missing.
     *
     * @return Admin_League_Schedule_Event_View_Model|null Event view model, or null when the event item cannot be presented.
     */
    private function present_event( mixed $event_item, int $competition_id, string $comp_type, string $default_season ): ?Admin_League_Schedule_Event_View_Model {
        if ( $event_item instanceof Admin_League_Schedule_Event_View_Model ) {
            return $event_item;
        }

        if ( is_array( $event_item ) ) {
            $event_id               = (int) ( $event_item['id'] ?? 0 );
            $event_name             = (string) ( $event_item['name'] ?? '' );
            $event_season           = (string) ( $event_item['season'] ?? $default_season );
            $match_count            = (int) ( $event_item['match_count'] ?? 0 );
            $match_completion_count = (int) ( $event_item['match_completion_count'] ?? 0 );
        } elseif ( is_object( $event_item ) ) {
            $event_id               = (int) ( method_exists( $event_item, 'get_id' ) ? $event_item->get_id() : ( $event_item->id ?? 0 ) );
            $event_name             = (string) ( method_exists( $event_item, 'get_name' ) ? $event_item->get_name() : ( $event_item->name ?? '' ) );
            $event_season           = (string) ( method_exists( $event_item, 'get_season' ) ? $event_item->get_season() : ( $event_item->season ?? $default_season ) );
            $match_count            = $event_item->match_count ?? 0;
            $match_completion_count = $event_item->match_completion_count ?? 0;
        } else {
            return null;
        }

        if ( '' === $event_season ) {
            $event_season = $default_season;
        }

        $event_link        = $this->build_event_link( $comp_type, $competition_id, $event_id, $default_season );
        $can_send_fixtures = ( $match_count > 0 ) && ( 0 === $match_completion_count );

        return new Admin_League_Schedule_Event_View_Model(
            id: $event_id,
            name: $event_name,
            season: $event_season,
            event_link: $event_link,
            can_send_fixtures: $can_send_fixtures,
        );
    }

    /**
     * Builds the event schedule link for a competition event.
     *
     * @param string $comp_type Competition type to include in the link query string.
     * @param int    $competition_id Competition identifier to include in the link query string.
     * @param int    $event_id Event identifier to include in the link query string.
     * @param string $season Season value to include in the link query string.
     *
     * @return string The generated event schedule URL for the specified competition event.
     */
    private function build_event_link( string $comp_type, int $competition_id, int $event_id, string $season ): string {
        $query_args = [
            'competition_id'   => (string) $competition_id,
            'competition_type' => $comp_type,
            'season'           => $season,
            'event_id'         => (string) $event_id,
        ];

        if ( null !== $this->url_resolver ) {
            return $this->url_resolver->get_url( 'leagues', 'matches', $query_args );
        }

        return Public_Api::manage_url( 'leagues', 'matches', $query_args );
    }
    /**
     * Normalises a schedule report payload into a consistent array structure.
     *
     * Accepts either a direct report array or a wrapper containing a schedule_report
     * array. Returns an empty array when the payload is empty or does not contain
     * the required retry value.
     *
     * @param array|null $report Schedule report data to normalise.
     *
     * @return array Normalised schedule report data, or an empty array when invalid.
     */
    private function normalise_schedule_report( ?array $report ): array {
        if ( empty( $report ) ) {
            return array();
        }

        if ( isset( $report['schedule_report'] ) && is_array( $report['schedule_report'] ) ) {
            $report = $report['schedule_report'];
        }

        if ( empty( $report ) || ! array_key_exists( 'retry', $report ) ) {
            return array();
        }

        $conflicts = is_array( $report['conflicts'] ?? null ) ? array_values( $report['conflicts'] ) : array();
        $alerts    = is_array( $report['alerts'] ?? null ) ? array_values( $report['alerts'] ) : array();
        $pairings  = is_array( $report['resource_pairings'] ?? null ) ? $report['resource_pairings'] : array();

        return array(
            'retry'             => (int) $report['retry'],
            'scheduled'         => (int) ( $report['scheduled'] ?? 0 ),
            'conflicts'         => $conflicts,
            'alerts'            => $alerts,
            'resource_pairings' => array_filter( $pairings, 'is_array' ),
        );
    }
}
