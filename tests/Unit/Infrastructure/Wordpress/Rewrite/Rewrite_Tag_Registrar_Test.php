<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Rewrite;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Rewrite\Rewrite_Tag_Registrar;

final class Rewrite_Tag_Registrar_Test extends TestCase {
    private const array EXPECTED_TAGS = [
        '%competition_name%' => '(.+?)',
        '%competition_type%' => '(.+?)',
        '%round%'            => '(.+?)',
        '%league_name%'      => '(.+?)',
        '%league_id%'        => '([^/]*)',
        '%match_id%'         => '([^/]*)',
        '%season%'           => '([0-9]{4})',
        '%match_day%'        => '([0-9]{1,2})',
        '%team%'             => '(.+?)',
        '%teamHome%'         => '(.+?)',
        '%teamAway%'         => '(.+?)',
        '%club_name%'        => '(.+?)',
        '%match_date%'       => '(.+?)',
        '%type%'             => '(.+?)',
        '%tournament%'       => '(.+?)',
        '%player_id%'        => '(.+?)',
        '%id%'               => '(.+?)',
        '%days%'             => '([0-9]{1,3})',
        '%event%'            => '(.+?)',
        '%draw%'             => '(.+?)',
        '%tab%'              => '(.+?)',
        '%player%'           => '(.+?)',
        '%leg%'              => '([0-9]{1})',
        '%action%'           => '(.+?)',
        '%competition%'      => '(.+?)',
        '%btm%'              => '([0-9]+)',
        '%invoice%'          => '([0-9]+)',
        '%age_group%'        => '(.+?)',
    ];

    protected function setUp(): void {
        $GLOBALS['wp_stubs_rewrite_tags']  = [];
        $GLOBALS['wp_stubs_added_actions'] = [];
    }

    public function test_defines_28_tags_with_expected_patterns(): void {
        self::assertCount( 28, self::EXPECTED_TAGS );
        self::assertSame( self::EXPECTED_TAGS, Rewrite_Tag_Registrar::TAGS );
    }

    public function test_register_tags_registers_every_tag_in_order(): void {
        ( new Rewrite_Tag_Registrar() )->register_tags();

        self::assertSame( self::EXPECTED_TAGS, $GLOBALS['wp_stubs_rewrite_tags'] );
    }

    public function test_register_hooks_on_init(): void {
        $registrar = new Rewrite_Tag_Registrar();
        $registrar->register();

        self::assertCount( 1, $GLOBALS['wp_stubs_added_actions']['init'] );
        self::assertSame( [ $registrar, 'register_tags' ], $GLOBALS['wp_stubs_added_actions']['init'][0]['callback'] );
    }
}
