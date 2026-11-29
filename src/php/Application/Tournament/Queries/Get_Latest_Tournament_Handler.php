<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

use Racketmanager\Application\Tournament\DTOs\Latest_Tournament_Result;
use Racketmanager\Application\Tournament\Ports\Tournament_Service_Interface;
use Racketmanager\Domain\Shared\Seo_Slug;

/**
 * Handles requests for the latest active tournament and determines the appropriate redirect URL.
 *
 * Resolves the active tournament for the requested age group, returning a result that includes
 * the tournament when available and a redirect target for either the tournament detail page,
 * the age-group tournament listing, or the base tournaments listing.
 */
class Get_Latest_Tournament_Handler {
    private const string BASE_TOURNAMENTS = '/tournaments/';

    /**
     * Initialises the service with the tournament service dependency.
     *
     * @param Tournament_Service_Interface $tournament_service Service used to manage tournament operations.
     *
     * @return void
     */
    public function __construct(
        private readonly Tournament_Service_Interface $tournament_service
    ) {}

    /**
     * Handles a request for the latest tournament and determines the appropriate redirect URL.
     *
     * @param Get_Latest_Tournament_Query $query Query containing the optional age group filter.
     *
     * @return Latest_Tournament_Result Result containing the active tournament, if available, and the redirect URL.
     */
    public function handle( Get_Latest_Tournament_Query $query ): Latest_Tournament_Result {
        $age_group         = $query->age_group;
        $active_tournament = $this->tournament_service->get_active_tournament( $age_group );

        if ( $active_tournament ) {
            $new_url = '/tournament/' . Seo_Slug::encode( $active_tournament->get_name() ) . '/';
        } elseif ( $age_group ) {
            $new_url = self::BASE_TOURNAMENTS . $age_group . '/';
        } else {
            $new_url = self::BASE_TOURNAMENTS;
        }

        return new Latest_Tournament_Result(
            tournament: $active_tournament,
            redirect_url: $new_url
        );
    }
}
