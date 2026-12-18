<?php
/**
 * Regression test: admin players template uses no Bootstrap 4 data attributes (audit N-14 / DEL-9).
 *
 * @package Racketmanager\Tests
 */

declare(strict_types=1);

namespace Racketmanager\Tests\Unit\Templates;

use PHPUnit\Framework\TestCase;

final class Players_Template_Bootstrap_Attributes_Test extends TestCase {

	public function test_players_template_has_no_bootstrap_4_data_attributes(): void {
		$path = dirname( __DIR__, 3 ) . '/templates/admin/players/players.php';
		$this->assertFileExists( $path );
		$source = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertNotEmpty( $source );
		$this->assertDoesNotMatchRegularExpression( '/data-(toggle|placement|html)\b/i', $source );
	}
}
