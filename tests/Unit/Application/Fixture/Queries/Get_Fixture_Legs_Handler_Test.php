<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Fixture\Queries;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\DTOs\Fixture_Details_DTO;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Details_Query;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Legs_Handler;
use Racketmanager\Application\Fixture\Services\Fixture_Details_Assembler;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Ports\Fixture_Slug_Query_Interface;

final class Get_Fixture_Legs_Handler_Test extends TestCase {
    public function test_empty_criteria_returns_empty_without_query(): void {
        $port = $this->createMock( Fixture_Slug_Query_Interface::class );
        $port->expects( $this->never() )->method( 'find_by_slug_criteria' );
        $handler = new Get_Fixture_Legs_Handler( $port, $this->createStub( Fixture_Details_Assembler::class ) );

        $this->assertSame( array(), $handler->handle( new Get_Fixture_Details_Query( null, array() ) ) );
    }

    public function test_fewer_than_two_fixtures_returns_empty(): void {
        $port = $this->createStub( Fixture_Slug_Query_Interface::class );
        $port->method( 'find_by_slug_criteria' )->willReturnOnConsecutiveCalls( array(), array( $this->createStub( Fixture::class ) ) );
        $handler = new Get_Fixture_Legs_Handler( $port, $this->createStub( Fixture_Details_Assembler::class ) );
        $query   = new Get_Fixture_Details_Query( null, array( 'league_slug' => 'a' ) );

        $this->assertSame( array(), $handler->handle( $query ) );
        $this->assertSame( array(), $handler->handle( $query ) );
    }

    public function test_two_fixtures_are_each_enriched(): void {
        $port = $this->createStub( Fixture_Slug_Query_Interface::class );
        $port->method( 'find_by_slug_criteria' )->willReturn( array( $this->createStub( Fixture::class ), $this->createStub( Fixture::class ) ) );
        $assembler = $this->createMock( Fixture_Details_Assembler::class );
        $assembler->expects( $this->exactly( 2 ) )->method( 'enrich' )->willReturnArgument( 0 );
        $handler = new Get_Fixture_Legs_Handler( $port, $assembler );

        $legs = $handler->handle( new Get_Fixture_Details_Query( null, array( 'league_slug' => 'a' ) ) );

        $this->assertCount( 2, $legs );
        $this->assertContainsOnlyInstancesOf( Fixture_Details_DTO::class, $legs );
    }
}
