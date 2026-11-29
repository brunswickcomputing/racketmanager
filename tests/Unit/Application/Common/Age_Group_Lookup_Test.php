<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Common;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Common\Age_Group_Lookup;

require_once dirname( __DIR__, 3 ) . '/wp-stubs.php';

final class Age_Group_Lookup_Test extends TestCase {

    public function test_all_returns_three_localized_groups(): void {
        $groups = Age_Group_Lookup::all();

        $this->assertCount( 3, $groups );
        $this->assertSame( 'Open', $groups['open'] );
        $this->assertSame( 'Junior', $groups['junior'] );
        $this->assertSame( 'Senior', $groups['senior'] );
    }

    public function test_label_returns_localized_label_or_false(): void {
        $this->assertSame( 'Open', Age_Group_Lookup::label( 'open' ) );
        $this->assertSame( 'Junior', Age_Group_Lookup::label( 'junior' ) );
        $this->assertSame( 'Senior', Age_Group_Lookup::label( 'senior' ) );
        $this->assertFalse( Age_Group_Lookup::label( 'invalid' ) );
        $this->assertFalse( Age_Group_Lookup::label( null ) );
    }
}
