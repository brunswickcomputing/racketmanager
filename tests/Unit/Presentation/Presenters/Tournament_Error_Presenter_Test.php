<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Tournament\Tournament_Error;
use Racketmanager\Presentation\Presenters\Tournament_Error_Presenter;
use Racketmanager\Tests\Unit\Support\Asserts_Error_Mapping;

final class Tournament_Error_Presenter_Test extends TestCase {
    use Asserts_Error_Mapping;

    public function test_every_case_has_a_non_empty_message(): void {
        $this->assert_total_mapping( Tournament_Error::class, static fn ( Tournament_Error $e ): string => Tournament_Error_Presenter::message_for( $e, [ 'name' => 'Jo' ] ) );
        foreach ( Tournament_Error::cases() as $error ) {
            $this->assertSame( Tournament_Error_Presenter::message_for( $error ), Tournament_Error_Presenter::message( $error->value ) );
        }
    }

    public function test_parameterised_messages_use_context(): void {
        $this->assertSame( 'Email address already used by Jo Bloggs', Tournament_Error_Presenter::message( 'email_used_by', [ 'name' => 'Jo Bloggs' ] ) );
        $this->assertSame( 'LTA Tennis Number already used by Jo Bloggs', Tournament_Error_Presenter::message( 'lta_number_used_by', [ 'name' => 'Jo Bloggs' ] ) );
    }

    public function test_unknown_code_is_returned_unchanged(): void {
        $this->assertSame( 'Legacy text', Tournament_Error_Presenter::message( 'Legacy text' ) );
    }
}
