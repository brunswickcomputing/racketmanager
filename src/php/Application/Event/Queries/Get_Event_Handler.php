<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Event\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Common\Query_Label;
use BackedEnum;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_Selector_Interface;
use Racketmanager\Application\Event\DTOs\Event_Page_Result;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Shared\Seo_Slug;

/**
 * Handles requests for event page data.
 *
 * Resolves an event from the supplied query, applies the requested season, validates that the
 * event is available for its competition context, determines the active tab, and builds the
 * menu options required to render the event page.
 */
readonly class Get_Event_Handler {
    /**
     * Initialises the service with competition and event query dependencies.
     *
     * @param Competition_Event_Lookup_Interface $competition_service Competition service dependency.
     * @param Event_Season_Selector_Interface    $event_query_service Event query service dependency.
     *
     * @return void
     */
    public function __construct(
        private Competition_Event_Lookup_Interface $competition_service,
        private Event_Season_Selector_Interface $event_query_service
    ) {}

    /**
     * Handles an event page query by resolving the requested event, selecting the season and tab,
     * validating event availability, and building the event page result data.
     *
     * @param Get_Event_Query $query Event page query containing the event identifier, season, tab, and request context.
     *
     * @return Event_Page_Result Event page result containing event data and menu options, or an error result when the event or season cannot be resolved.
     */
    public function handle( Get_Event_Query $query ): Event_Page_Result {
        $identifier = $query->event_id ?? $query->event_name;
        if ( null === $identifier || '' === $identifier ) {
            return Event_Page_Result::error( Query_Error::EVENT_NOT_FOUND->value );
        }

        try {
            $event = $this->competition_service->get_event_by_id( $identifier );
        } catch ( Competition_Not_Found_Exception ) {
            return Event_Page_Result::error( Query_Error::EVENT_NOT_FOUND->value );
        }

        $this->event_query_service->set_season( $event, $query->season );
        if ( empty( $event->current_season ) ) {
            return Event_Page_Result::error( Query_Error::SEASON_NOT_FOUND_FOR_EVENT->value );
        }

        if ( ! Event_Allowlist_Guard::is_event_allowed( $event, $event->current_season['name'] ?? null, $this->competition_service ) ) {
            return Event_Page_Result::error( Query_Error::EVENT_NOT_FOUND_FOR_COMPETITION->value );
        }

        $season          = isset( $event->current_season['name'] ) ? (string) $event->current_season['name'] : '';
        $seasons         = $event->get_seasons();
        $is_championship = $event->competition->is_championship ?? false;

        $tab = $query->tab;
        if ( empty( $tab ) ) {
            $tab = $is_championship ? 'draw' : 'standings';
        }

        $is_box           = ! empty( $event->is_box );
        $is_singular      = $query->is_singular;
        $competition_type = ( $event->competition->type instanceof BackedEnum ) ? $event->competition->type->value : (string) ( $event->competition->type ?? '' );
        $event_seo_name   = Seo_Slug::encode( (string) $event->name );

        $menu_options = [];
        if ( $is_championship ) {
            $menu_options['draw']    = [
                'name'        => 'draw',
                'selected'    => 'draw' === $tab,
                'available'   => true,
                'template'    => null,
                'description' => Query_Label::DRAW->value,
            ];
            $menu_options['matches'] = [
                'name'        => 'matches',
                'selected'    => 'matches' === $tab,
                'available'   => true,
                'template'    => null,
                'description' => Query_Label::MATCHES->value,
            ];
        } else {
            $menu_options['standings'] = [
                'name'        => 'standings',
                'selected'    => 'standings' === $tab,
                'available'   => true,
                'template'    => null,
                'description' => Query_Label::STANDINGS->value,
            ];
            if ( ! $is_box ) {
                $menu_options['clubs'] = [
                    'name'        => 'clubs',
                    'selected'    => 'clubs' === $tab,
                    'available'   => true,
                    'template'    => null,
                    'description' => Query_Label::CLUBS->value,
                ];
            }
        }
        $menu_options['teams'] = [
            'name'        => 'teams',
            'selected'    => 'teams' === $tab,
            'available'   => true,
            'template'    => $is_championship ? 'list' : null,
            'description' => Query_Label::TEAMS->value,
        ];
        if ( ! $is_box ) {
            $menu_options['players'] = [
                'name'        => 'players',
                'selected'    => 'players' === $tab,
                'available'   => true,
                'template'    => null,
                'description' => Query_Label::PLAYERS->value,
            ];
        }

        return new Event_Page_Result(
            event: $event,
            seasons: $seasons,
            curr_season: $season,
            tab: $tab,
            menu_options: $menu_options,
            is_singular: $is_singular,
            competition_type: $competition_type,
            event_seo_name: $event_seo_name,
            post_id: $query->post_id,
            pagename: $query->pagename,
            template: 'event'
        );
    }
}
