<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Queries;

use Racketmanager\Application\Fixture\DTOs\Fixture_Details_DTO;
use Racketmanager\Application\Fixture\Services\Fixture_Details_Assembler;
use Racketmanager\Domain\Fixture\Ports\Fixture_Slug_Query_Interface;

/**
 * Handles retrieval of every leg of a tie when a leg-less fixture query matches several fixtures.
 */
class Get_Fixture_Legs_Handler {
    /**
     * Initialise the handler.
     *
     * @param Fixture_Slug_Query_Interface $repository     Fixture slug query port.
     * @param Fixture_Details_Assembler    $detail_service Fixture details assembler.
     *
     * @return void
     */
    public function __construct(
        private readonly Fixture_Slug_Query_Interface $repository,
        private readonly Fixture_Details_Assembler $detail_service
    ) {}

    /**
     * Return the enriched legs when the query matches more than one fixture.
     *
     * @param Get_Fixture_Details_Query $query Query containing slug criteria.
     *
     * @return Fixture_Details_DTO[] Enriched legs, or an empty array when fewer than two fixtures match.
     */
    public function handle( Get_Fixture_Details_Query $query ): array {
        if ( empty( $query->slug_criteria ) ) {
            return array();
        }
        $fixtures = $this->repository->find_by_slug_criteria( $query->slug_criteria );
        if ( count( $fixtures ) < 2 ) {
            return array();
        }
        $legs = array();
        foreach ( $fixtures as $fixture ) {
            $legs[] = $this->detail_service->enrich( new Fixture_Details_DTO( $fixture ) );
        }

        return $legs;
    }
}
