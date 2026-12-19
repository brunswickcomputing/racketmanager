<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Support;

use BackedEnum;

/**
 * Reusable assertions for N-6 error enums: every case must map to a non-empty message.
 *
 * Use in a TestCase: `$this->assert_total_mapping( Foo_Error::class, Foo_Presenter::message_for( ... ) )`.
 */
trait Asserts_Error_Mapping {
    /**
     * Asserts the mapper returns a non-empty string for every case of the enum.
     *
     * @param class-string<BackedEnum>   $enum_class Enum under test.
     * @param callable(BackedEnum):string $mapper    Maps a case to its message.
     */
    protected function assert_total_mapping( string $enum_class, callable $mapper ): void {
        $cases = $enum_class::cases();
        $this->assertNotEmpty( $cases, $enum_class . ' has no cases.' );
        foreach ( $cases as $case ) {
            $message = $mapper( $case );
            $this->assertNotSame( '', trim( $message ), $enum_class . '::' . $case->name . ' maps to an empty message.' );
            $this->assertNotSame( (string) $case->value, $message, $enum_class . '::' . $case->name . ' is unmapped (returns its code).' );
        }
    }
}
