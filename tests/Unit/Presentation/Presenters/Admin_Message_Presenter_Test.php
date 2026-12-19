<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Admin\DTO\Admin_Message;
use Racketmanager\Application\Admin\DTO\Admin_Message_List;
use Racketmanager\Presentation\Presenters\Admin_Message_Presenter;

require_once dirname( __DIR__, 3 ) . '/wp-stubs.php';

/**
 * Totality test for Admin_Message codes.
 */
final class Admin_Message_Presenter_Test extends TestCase {
	private const CONTEXT = array(
		'name'    => 'X',
		'id'      => 1,
		'count'   => 2,
		'error'   => 'E',
		'final'   => 'F',
		'row'     => 3,
		'date'    => 'D',
		'skipped' => 1,
		'round'   => 4,
	);

	/**
	 * Every case maps to a non-empty message.
	 */
	public function test_every_case_has_a_message(): void {
		foreach ( Admin_Message::cases() as $case ) {
			$this->assertNotSame( '', Admin_Message_Presenter::message_for( $case, self::CONTEXT ), $case->value );
		}
	}

	/**
	 * Unknown codes pass through unchanged.
	 */
	public function test_unknown_code_is_returned_unchanged(): void {
		$this->assertSame( 'Something else', Admin_Message_Presenter::message( 'Something else' ) );
	}

	/**
  * Structured lines expand with context, also when joined.
	 */
 public function test_structured_lines_expand_in_joined_text(): void {
        $text = new Admin_Message_List( array( Admin_Message::ITEM_DELETED->item( array( 'name' => 'Team A' ) ), Admin_Message::MATCH_DELETED->item( array( 'id' => 7 ) ) ) );
        $this->assertSame( 'Team A deleted<br>Match id 7 deleted', Admin_Message_Presenter::render( $text ) );
	}

	/**
	 * Plural messages follow the count.
	 */
 public function test_plural_item(): void {
        $this->assertSame( '2 Matches added', Admin_Message_Presenter::render( Admin_Message::MATCHES_ADDED->item( array( 'count' => 2 ) ) ) );
	}
}
