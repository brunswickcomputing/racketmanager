<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\League\Queries;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\League\Queries\Get_League_Season_Match_Count_Handler;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;

final class Get_League_Season_Match_Count_Handler_Test extends TestCase {
    public function test_counts_with_season_and_withdrawn_args(): void {
        $repository = $this->createMock( League_Repository_Interface::class );
        $repository->expects( self::once() )
            ->method( 'query_matches' )
            ->with( 7, array( 'count' => true, 'season' => '2024', 'withdrawn' => true ), true )
            ->willReturn( 12 );

        self::assertSame( 12, ( new Get_League_Season_Match_Count_Handler( $repository ) )->count_for_season( 7, '2024' ) );
    }

    public function test_each_season_is_queried_separately(): void {
        $repository = $this->createStub( League_Repository_Interface::class );
        $repository->method( 'query_matches' )->willReturnCallback(
            static fn( int $id, array $args ) => '2024' === $args['season'] ? 3 : 9
        );
        $handler = new Get_League_Season_Match_Count_Handler( $repository );

        self::assertSame( 3, $handler->count_for_season( 7, '2024' ) );
        self::assertSame( 9, $handler->count_for_season( 7, '2025' ) );
    }
}
