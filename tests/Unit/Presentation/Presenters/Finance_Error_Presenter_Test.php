<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Finance\Finance_Error;
use Racketmanager\Presentation\Presenters\Finance_Error_Presenter;
use Racketmanager\Tests\Unit\Support\Asserts_Error_Mapping;

final class Finance_Error_Presenter_Test extends TestCase {
	use Asserts_Error_Mapping;

	public function test_every_case_maps_to_text(): void {
		$this->assert_total_mapping( Finance_Error::class, static fn( Finance_Error $error ): string => Finance_Error_Presenter::message_for( $error, array( 'type' => 'end', 'prev_type' => 'start' ) ) );
	}

	public function test_exact_text_with_context_and_unknown_code(): void {
		$this->assertSame( 'End date must be after start date', Finance_Error_Presenter::message( 'finance_date_order', array( 'type' => 'end', 'prev_type' => 'start' ) ) );
		$this->assertSame( 'Start date must be set', Finance_Error_Presenter::message( 'finance_typed_date_required', array( 'type' => 'start' ) ) );
		$this->assertSame( 'Charge already exists', Finance_Error_Presenter::message( 'finance_charge_already_exists' ) );
		$this->assertSame( 'something else', Finance_Error_Presenter::message( 'something else' ) );
	}
}
