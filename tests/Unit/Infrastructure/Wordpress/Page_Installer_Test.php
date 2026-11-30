<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Page_Installer;

final class Page_Installer_Test extends TestCase {

    protected function tearDown(): void {
        unset(
            $GLOBALS['wp_stubs_is_page'],
            $GLOBALS['wp_stubs_wp_insert_post'],
            $GLOBALS['wp_stubs_wp_insert_post_calls'],
            $GLOBALS['wp_stubs_update_option'],
            $GLOBALS['wp_stubs_updated_options'],
            $GLOBALS['wp_stubs_insert_post_id'],
            $GLOBALS['wp_stubs_options']
        );
        parent::tearDown();
    }

    public function test_add_page_creates_page_and_sets_option_when_page_does_not_exist(): void {
        $GLOBALS['wp_stubs_is_page']        = fn (): bool => false;
        $GLOBALS['wp_stubs_insert_post_id'] = 456;

        $page = [
            'title'   => 'Tournaments Archive',
            'content' => '[racketmanager_tournaments]',
        ];

        $page_id = Page_Installer::add_page( 'tournaments', $page );

        $this->assertSame( 456, $page_id );
        $this->assertCount( 1, $GLOBALS['wp_stubs_wp_insert_post_calls'] );
        $inserted = $GLOBALS['wp_stubs_wp_insert_post_calls'][0];
        $this->assertSame( '[racketmanager_tournaments]', $inserted['post_content'] );
        $this->assertSame( 'tournaments', $inserted['post_name'] );
        $this->assertSame( 'Tournaments Archive', $inserted['post_title'] );
        $this->assertSame( 'publish', $inserted['post_status'] );
        $this->assertSame( 'page', $inserted['post_type'] );
        $this->assertSame( 'closed', $inserted['ping_status'] );
        $this->assertSame( 'closed', $inserted['comment_status'] );
        $this->assertSame( 'templates/page_template/template_notitle.php', $inserted['page_template'] );
        $this->assertArrayNotHasKey( 'post_parent', $inserted );

        $this->assertSame( 456, $GLOBALS['wp_stubs_updated_options']['racketmanager_page_tournaments-archive_id'] );
    }

    public function test_add_page_supports_custom_template_and_parent(): void {
        $GLOBALS['wp_stubs_is_page']        = fn (): bool => false;
        $GLOBALS['wp_stubs_insert_post_id'] = 789;

        $page = [
            'title'         => 'Child Page',
            'content'       => '<p>Child</p>',
            'page_template' => 'custom-template.php',
            'parent'        => 123,
        ];

        $page_id = Page_Installer::add_page( 'child', $page );

        $this->assertSame( 789, $page_id );
        $inserted = $GLOBALS['wp_stubs_wp_insert_post_calls'][0];
        $this->assertSame( 'custom-template.php', $inserted['page_template'] );
        $this->assertSame( 123, $inserted['post_parent'] );
        $this->assertSame( 789, $GLOBALS['wp_stubs_updated_options']['racketmanager_page_child-page_id'] );
    }

    public function test_add_page_returns_null_when_page_already_exists(): void {
        $GLOBALS['wp_stubs_is_page'] = fn (): bool => true;

        $page = [
            'title'   => 'Existing Page',
            'content' => 'Content',
        ];

        $page_id = Page_Installer::add_page( 'existing', $page );

        $this->assertNull( $page_id );
        $this->assertEmpty( $GLOBALS['wp_stubs_wp_insert_post_calls'] ?? [] );
        $this->assertEmpty( $GLOBALS['wp_stubs_updated_options'] ?? [] );
    }

    public function test_add_page_returns_null_and_does_not_set_option_when_insert_fails(): void {
        $GLOBALS['wp_stubs_is_page']        = fn (): bool => false;
        $GLOBALS['wp_stubs_insert_post_id'] = 0;

        $page = [
            'title'   => 'Failed Page',
            'content' => 'Content',
        ];

        $page_id = Page_Installer::add_page( 'failed', $page );

        $this->assertNull( $page_id );
        $this->assertCount( 1, $GLOBALS['wp_stubs_wp_insert_post_calls'] );
        $this->assertEmpty( $GLOBALS['wp_stubs_updated_options'] ?? [] );
    }

    public function test_add_pages_iterates_over_definitions(): void {
        $GLOBALS['wp_stubs_is_page'] = fn (): bool => false;
        $inserted_ids                = [ 11, 22 ];
        $index                       = 0;
        $GLOBALS['wp_stubs_wp_insert_post'] = function () use ( &$index, $inserted_ids ): int {
            return $inserted_ids[ $index++ ];
        };

        $definitions = [
            'page-one' => [
                'title'   => 'Page One',
                'content' => 'Content 1',
            ],
            'page-two' => [
                'title'   => 'Page Two',
                'content' => 'Content 2',
            ],
        ];

        Page_Installer::add_pages( $definitions );

        $this->assertCount( 2, $GLOBALS['wp_stubs_wp_insert_post_calls'] );
        $this->assertSame( 11, $GLOBALS['wp_stubs_updated_options']['racketmanager_page_page-one_id'] );
        $this->assertSame( 22, $GLOBALS['wp_stubs_updated_options']['racketmanager_page_page-two_id'] );
    }

    public function test_add_page_sets_option_for_arbitrary_slug(): void {
        $GLOBALS['wp_stubs_is_page']        = fn (): bool => false;
        $GLOBALS['wp_stubs_insert_post_id'] = 999;

        $page = [
            'title'   => 'Legacy Page',
            'content' => 'Content',
        ];

        $page_id = Page_Installer::add_page( 'legacy', $page );

        $this->assertSame( 999, $page_id );
        $this->assertSame( 999, $GLOBALS['wp_stubs_updated_options']['racketmanager_page_legacy-page_id'] );
    }
}
