<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Player;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Player\Player_Url;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Util\Player_Link_Util;

final class Player_Url_Test extends TestCase {
    public function test_generate_link_simple_name_without_btm(): void {
        $link = Player_Url::generate( 'John Smith' );
        $this->assertSame( '/player/john-smith/', $link );
        $this->assertSame( 'john smith', Seo_Slug::decode( 'john-smith' ) );
    }

    public function test_generate_link_simple_name_with_btm(): void {
        $link = Player_Url::generate( 'John Smith', '123456' );
        $this->assertSame( '/player/john-smith/123456/', $link );
    }

    public function test_generate_link_hyphenated_name_preserves_reversible_slug(): void {
        $link = Player_Url::generate( 'Mary-Jane Smith' );
        $this->assertSame( '/player/mary_jane-smith/', $link );

        // Must round-trip correctly via un_seo_url
        $slug = trim( str_replace( '/player/', '', $link ), '/' );
        $this->assertSame( 'mary-jane smith', Seo_Slug::decode( $slug ) );
    }

    public function test_generate_link_hyphenated_name_with_btm(): void {
        $link = Player_Url::generate( 'Mary-Jane Smith', '987654' );
        $this->assertSame( '/player/mary_jane-smith/987654/', $link );
    }

    public function test_generate_link_accented_and_apostrophe_names(): void {
        $link = Player_Url::generate( "Seán O'Brien" );
        $this->assertSame( '/player/sen-obrien/', $link );
    }

    public function test_generate_link_multiple_spaces_and_underscores(): void {
        $link = Player_Url::generate( 'Smi_th  Two' );
        $this->assertSame( '/player/smi_th-two/', $link );
    }

    public function test_generate_link_handles_null_or_empty_btm(): void {
        $this->assertSame( '/player/jane-doe/', Player_Url::generate( 'Jane Doe', null ) );
        $this->assertSame( '/player/jane-doe/', Player_Url::generate( 'Jane Doe', '' ) );
    }
}
