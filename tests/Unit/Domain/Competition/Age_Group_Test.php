<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Competition;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Age_Group;

final class Age_Group_Test extends TestCase {
    public function test_cases_are_open_junior_and_senior(): void {
        self::assertSame(
            array( 'open', 'junior', 'senior' ),
            array_map( static fn( Age_Group $group ): string => $group->value, Age_Group::cases() )
        );
    }
}
