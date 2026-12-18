<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Templates;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Shortcode_Registrar;

/**
 * Guards against rendering a tag that has no registered shortcode (it would be output as raw text).
 */
// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local source files.
final class Template_Tag_Registration_Guard_Test extends TestCase {
    private const ROOT = __DIR__ . '/../../../../..';

    /**
     * @return array<int, string>
     */
    private static function registered(): array {
        return array_map( static fn( array $d ): string => $d[0], Shortcode_Registrar::SHORTCODE_DEFINITIONS );
    }

    /**
     * @return array<string, string> tag => file
     */
    private static function literal_tags(): array {
        $found = array();
        $files = array();
        foreach ( array( 'src/php', 'templates' ) as $dir ) {
            $it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::ROOT . '/' . $dir, \FilesystemIterator::SKIP_DOTS ) );
            foreach ( $it as $f ) {
                if ( 'php' === $f->getExtension() ) {
                    $files[] = $f->getPathname();
                }
            }
        }
        foreach ( $files as $file ) {
            $src = (string) file_get_contents( $file );
            if ( preg_match_all( "/Template_Tag_Dispatcher::render\(\s*'([^']+)'/", $src, $m ) ) {
                foreach ( $m[1] as $tag ) {
                    $found[ $tag . ' @ ' . basename( $file ) ] = $tag;
                }
            }
        }
        return $found;
    }

    public function test_every_literal_dispatcher_tag_is_registered(): void {
        $literals = self::literal_tags();
        $this->assertNotEmpty( $literals );
        $this->assertContains( 'show-message', $literals );
        foreach ( $literals as $where => $tag ) {
            $this->assertContains( $tag, self::registered(), "Unregistered tag rendered: $where" );
        }
    }
}
