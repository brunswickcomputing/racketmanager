<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use Racketmanager\Tests\Architecture\Rules\Layer_Rules;
use Racketmanager\Tests\Architecture\Support\Layer_Rule;

/**
 * Guardrails for src/php/Domain: no persistence, no WordPress runtime, no outer-layer references,
 * typed hydration. Rule catalogue: Layer_Rules (`domain.*`).
 */
final class Domain_Layer_Test extends Architecture_Test_Case {
    #[DataProvider( 'rules' )]
    public function test_rule( Layer_Rule $rule ): void {
        $this->assert_rule_holds( $rule );
    }

    public function test_domain_dto_admin_and_rest_directories_do_not_exist(): void {
        $base = dirname( __DIR__, 2 ) . '/src/php/Domain/DTO/';
        self::assertDirectoryDoesNotExist( $base . 'Admin', 'src/php/Domain/DTO/Admin must not exist.' );
        self::assertDirectoryDoesNotExist( $base . 'Rest', 'src/php/Domain/DTO/Rest must not exist.' );
    }

    /**
     * @return iterable<string, array{0: Layer_Rule}>
     */
    public static function rules(): iterable {
        yield from Layer_Rules::provide( 'domain.' );
    }
}
