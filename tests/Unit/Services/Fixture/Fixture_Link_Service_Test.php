<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Unit\Services\Fixture;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Services\Fixture\Fixture_Link_Service;

final class Fixture_Link_Service_Test extends TestCase {
    private function fixture( ?int $leg ): Fixture {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_leg' )->willReturn( $leg );
        $fixture->method( 'get_match_day' )->willReturn( 3 );
        $fixture->method( 'get_season' )->willReturn( '2026' );
        $fixture->method( 'get_id' )->willReturn( 9 );
        $fixture->method( 'get_final' )->willReturn( 'final' );
        return $fixture;
    }

    private function league(): object {
        return (object) array( 'name' => 'Mens A', 'competition_type' => 'league' );
    }

    private function team( string $name ): object {
        return (object) array( 'name' => $name );
    }

    public function test_tie_link_has_no_leg_segment(): void {
        $service = new Fixture_Link_Service();
        $tie     = $service->get_tie_link( $this->fixture( 2 ), $this->league(), $this->team( 'Home' ), $this->team( 'Away' ) );
        $this->assertStringNotContainsString( 'leg-', $tie );
        $this->assertStringEndsWith( '/day3/home-vs-away/', strtolower( $tie ) );
    }

    public function test_standard_link_keeps_leg_segment(): void {
        $service = new Fixture_Link_Service();
        $link    = $service->generate_standard_fixture_link( $this->fixture( 2 ), $this->league(), $this->team( 'Home' ), $this->team( 'Away' ) );
        $tie     = $service->get_tie_link( $this->fixture( 2 ), $this->league(), $this->team( 'Home' ), $this->team( 'Away' ) );
        $this->assertSame( $tie . 'leg-2/', $link );
    }

    public function test_single_leg_tie_and_standard_links_match(): void {
        $service = new Fixture_Link_Service();
        $link    = $service->generate_standard_fixture_link( $this->fixture( null ), $this->league(), $this->team( 'Home' ), $this->team( 'Away' ) );
        $tie     = $service->get_tie_link( $this->fixture( null ), $this->league(), $this->team( 'Home' ), $this->team( 'Away' ) );
        $this->assertSame( $link, $tie );
    }

    public function test_missing_team_returns_empty_string(): void {
        $service = new Fixture_Link_Service();
        $this->assertSame( '', $service->get_tie_link( $this->fixture( 2 ), $this->league(), null, $this->team( 'Away' ) ) );
        $this->assertSame( '', $service->generate_standard_fixture_link( $this->fixture( 2 ), $this->league(), null, null ) );
    }

    public function test_box_tie_link_equals_match_link_without_leg(): void {
        $service = new Fixture_Link_Service();
        $league  = (object) array( 'name' => 'Box One', 'competition_type' => 'box' );
        $tie     = $service->get_tie_link( $this->fixture( 2 ), $league, $this->team( 'Home' ), $this->team( 'Away' ) );
        $this->assertStringEndsWith( '/league/box-one/match/9/', strtolower( str_replace( '_', '-', $tie ) ) );
        $this->assertStringNotContainsString( 'leg-', $tie );
    }

    public function test_championship_links_use_final_and_standard_adds_leg(): void {
        $service = new Fixture_Link_Service();
        $league  = (object) array( 'name' => 'Mens A', 'competition_type' => 'league', 'is_championship' => true );
        $tie     = $service->get_tie_link( $this->fixture( 2 ), $league, $this->team( 'Home' ), $this->team( 'Away' ) );
        $link    = $service->generate_standard_fixture_link( $this->fixture( 2 ), $league, $this->team( 'Home' ), $this->team( 'Away' ) );
        $this->assertStringContainsString( '/final/', $tie );
        $this->assertStringNotContainsString( 'leg-', $tie );
        $this->assertSame( $tie . 'leg-2/', $link );
    }
}
