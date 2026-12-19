<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Matches\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Fixture\Ports\Fixture_Detail_Service_Interface;
use Racketmanager\Application\Matches\DTOs\Match_Header_Result;

/**
 * Handles the [match-header] query.
 */
class Get_Match_Header_Handler {
    /**
     * Constructor.
     *
     * @param Fixture_Detail_Service_Interface $fixture_detail_service Dependency.
     */
    public function __construct( private readonly Fixture_Detail_Service_Interface $fixture_detail_service ) {}

    /**
     * Handle the query.
     *
     * @param Get_Match_Header_Query $query Query.
     * @return Match_Header_Result
     */
    public function handle( Get_Match_Header_Query $query ): Match_Header_Result {
        if ( 0 === $query->match_id ) {
            return Match_Header_Result::error( Query_Error::MATCH_ID_NOT_FOUND->value );
        }

        $details = $this->fixture_detail_service->get_fixture_with_details( $query->match_id );
        if ( ! $details ) {
            return Match_Header_Result::error( Query_Error::MATCH_NOT_FOUND->value );
        }

        return new Match_Header_Result(
            details: $details,
            edit_mode: $query->edit,
            template: $query->template
        );
    }
}
