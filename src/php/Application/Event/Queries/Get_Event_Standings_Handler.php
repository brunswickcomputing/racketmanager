<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Event\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_League_Query_Interface;
use Racketmanager\Application\Event\DTOs\Event_Standings_Result;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;

/**
 * Get Event Standings Handler.
 */
class Get_Event_Standings_Handler {
    /**
     * Construct.
     *
     * @param Competition_Event_Lookup_Interface  $competition_service Competition service.
     * @param Event_Season_League_Query_Interface $event_query_service Event query service.
     */
    public function __construct(
        private readonly Competition_Event_Lookup_Interface $competition_service,
        private readonly Event_Season_League_Query_Interface $event_query_service
    ) {}

    /**
     * Handle.
     *
     * @param Get_Event_Standings_Query $query Query.
     *
     * @return Event_Standings_Result
     */
    public function handle( Get_Event_Standings_Query $query ): Event_Standings_Result {
        $identifier = $query->event_id ?? $query->event_name;
        if ( null === $identifier || '' === $identifier ) {
            return Event_Standings_Result::error( Query_Error::EVENT_NOT_FOUND->value );
        }

        try {
            $event = $this->competition_service->get_event_by_id( $identifier );
        } catch ( Competition_Not_Found_Exception ) {
            return Event_Standings_Result::error( Query_Error::EVENT_NOT_FOUND->value );
        }

        $this->event_query_service->set_season( $event, $query->season );
        $event->set_leagues( $this->event_query_service->get_leagues( $event ) );

        if ( ! Event_Allowlist_Guard::is_event_allowed( $event, $event->current_season['name'] ?? $query->season, $this->competition_service ) ) {
            return Event_Standings_Result::error( Query_Error::EVENT_NOT_FOUND_FOR_COMPETITION->value );
        }

        $filename = ! empty( $query->template ) ? 'standings-' . $query->template : 'standings';

        return new Event_Standings_Result(
            event: $event,
            leagues: $event->leagues ?? [],
            template: $filename
        );
    }
}
