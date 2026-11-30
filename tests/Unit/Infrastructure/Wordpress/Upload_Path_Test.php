<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Upload_Path;

final class Upload_Path_Test extends TestCase {

    public function test_get_file_path_without_file_returns_base_directory(): void {
        $expected = WP_CONTENT_DIR . '/uploads/leagues';

        $this->assertSame( $expected, Upload_Path::get_file_path() );
        $this->assertSame( $expected, Upload_Path::get_file_path( false ) );
    }

    public function test_get_file_path_with_file_appends_filename(): void {
        $file     = 'tournament-entries.csv';
        $expected = WP_CONTENT_DIR . '/uploads/leagues/' . $file;

        $this->assertSame( $expected, Upload_Path::get_file_path( $file ) );
    }

    public function test_get_file_path_reduces_path_traversal_to_basename(): void {
        $malicious = '../x/evil.csv';
        $expected  = WP_CONTENT_DIR . '/uploads/leagues/evil.csv';

        $this->assertSame( $expected, Upload_Path::get_file_path( $malicious ) );
    }

    public function test_get_file_path_reduces_absolute_path_to_basename(): void {
        $absolute = '/etc/passwd';
        $expected = WP_CONTENT_DIR . '/uploads/leagues/passwd';

        $this->assertSame( $expected, Upload_Path::get_file_path( $absolute ) );
    }
}
