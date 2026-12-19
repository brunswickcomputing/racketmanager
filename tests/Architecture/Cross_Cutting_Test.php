<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use Racketmanager\Tests\Architecture\Rules\Layer_Rules;
use Racketmanager\Tests\Architecture\Support\Layer_Rule;
use Racketmanager\Tests\Architecture\Support\Test_Seam_Allowlist;

/**
 * Guardrails that span layers: legacy/deprecated helper calls, class aliases, strict_types,
 * extract(), composition-root singletons, templates and admin screens, scanner health.
 * Rule catalogue: Layer_Rules (`all.*`, `templates.*`, `admin.*`, `scanner.*`).
 */
final class Cross_Cutting_Test extends Architecture_Test_Case {
    #[DataProvider( 'rules' )]
    public function test_rule( Layer_Rule $rule ): void {
        $this->assert_rule_holds( $rule );
    }

    /**
     * The allowlist of `all.no_test_seams` must only name seams that still exist, are public and
     * carry a test-only marker (see Test_Seam_Allowlist; its failure paths are unit-tested in
     * Layer_Rules_Test).
     */
    public function test_allowed_test_seams_exist_and_are_tagged_internal_test_only(): void {
        $rule     = Layer_Rules::all()['all.no_test_seams'];
        $problems = Test_Seam_Allowlist::problems( $rule->arguments['allowed'] ?? [], $this->files() );

        self::assertSame( [], $problems, implode( "\n", $problems ) );
    }

    /**
     * @return iterable<string, array{0: Layer_Rule}>
     */
    public static function rules(): iterable {
        yield from Layer_Rules::provide( 'all.', 'templates.', 'admin.', 'ports.', 'scanner.' );
    }
}
