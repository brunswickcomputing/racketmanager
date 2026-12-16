<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Season\Season;
use Racketmanager\Repositories\Season_Repository;
use Racketmanager\Services\Season_Service;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;

require_once __DIR__ . '/../../wp-stubs.php';

final class Season_Service_Test extends TestCase {

    public function test_empty_season_error_has_field_code_and_message(): void {
        $service = new Season_Service(
            $this->createStub( Season_Repository::class )
        );

        try {
            $service->create_season( null );
            self::fail( 'Expected Validation_Failed_Exception' );
        } catch ( Validation_Failed_Exception $e ) {
            self::assertSame( array( 'seasonName' => 'Season must be specified' ), $e->errors );
            self::assertSame( array( 'Season must be specified' ), $e->messages );
            self::assertSame( 'Season must be specified', $e->getMessage() );
        }
    }

    public function test_duplicate_season_throws_field_error_and_does_not_save(): void {
        $repository = $this->createMock( Season_Repository::class );
        $repository->method( 'find_by_id' )->willReturn( $this->createStub( Season::class ) );
        $repository->expects( self::never() )->method( 'save' );

        $service = new Season_Service( $repository );

        try {
            $service->create_season( '2031' );
            self::fail( 'Expected Validation_Failed_Exception' );
        } catch ( Validation_Failed_Exception $e ) {
            self::assertSame( array( 'seasonName' => 'Season already exists' ), $e->errors );
        }
    }

    public function test_create_season_saves_season_built_by_factory_with_name(): void {
        $repository = $this->createMock( Season_Repository::class );
        $repository->method( 'find_by_id' )->willReturn( null );
        $repository->expects( self::once() )
            ->method( 'save' )
            ->with( self::callback( static fn( $season ): bool => $season instanceof Season && '2031' === $season->get_name() && null === $season->get_id() ) )
            ->willReturn( true );

        $service = new Season_Service( $repository );

        self::assertTrue( $service->create_season( '2031' ) );
    }
}
