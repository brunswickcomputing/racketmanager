<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Architecture\Support_Test;

use PHPUnit\Framework\TestCase;
use Racketmanager\Tests\Architecture\Support\Baseline;
use Racketmanager\Tests\Architecture\Support\Layer_Rule;
use Racketmanager\Tests\Architecture\Support\Rule_Evaluator;
use Racketmanager\Tests\Architecture\Support\Rule_Kind;
use Racketmanager\Tests\Architecture\Support\Rule_Mode;
use Racketmanager\Tests\Architecture\Support\Source_File;
use Racketmanager\Tests\Architecture\Support\Source_Scanner;
use Racketmanager\Tests\Architecture\Support\Violation;

final class Rule_Evaluator_Test extends TestCase {
    private const string FIXTURES = 'tests/Fixtures/architecture/';

    /** @var array<string, Source_File> */
    private static array $files = [];

    public static function setUpBeforeClass(): void {
        Source_Scanner::reset_cache();
        self::$files = Source_Scanner::scan( Source_Scanner::plugin_root() . '/' . rtrim( self::FIXTURES, '/' ) );
    }

    /**
     * @param array<mixed>      $arguments
     * @param array<int,string> $prefixes
     * @param array<int,string> $excludes
     */
    private function rule( Rule_Kind $kind, array $arguments, array $prefixes = [ self::FIXTURES ], array $excludes = [] ): Layer_Rule {
        return new Layer_Rule( 'test.' . $kind->value, 'test rule', 'fix it', $prefixes, $kind, $arguments, Rule_Mode::RATCHET, $excludes );
    }

    /**
     * @return array<int,string>
     */
    private function describe( array $violations ): array {
        return array_map( static fn( Violation $violation ): string => $violation->describe(), $violations );
    }

    public function test_forbidden_variable_ignores_comments_and_strings(): void {
        $rule = $this->rule( Rule_Kind::FORBIDDEN_VARIABLE, [ 'wpdb' ], [ self::FIXTURES . 'untyped_entity.php' ] );
        $violations = ( new Rule_Evaluator() )->evaluate( $rule, self::$files );

        self::assertSame( [], $violations );
    }

    public function test_forbidden_variable_reports_each_superglobal_read(): void {
        $violations = ( new Rule_Evaluator() )->evaluate( $this->rule( Rule_Kind::FORBIDDEN_VARIABLE, [ '$_GET', '_POST', '_REQUEST' ] ), self::$files );

        self::assertSame(
            [
                self::FIXTURES . 'globals_access.php:4 — $_POST',
                self::FIXTURES . 'procedural_template.php:22 — $_GET',
                self::FIXTURES . 'procedural_template.php:24 — $_POST',
            ],
            $this->describe( $violations )
        );
    }

    public function test_forbidden_variable_detects_globals_wpdb(): void {
        $violations = ( new Rule_Evaluator() )->evaluate( $this->rule( Rule_Kind::FORBIDDEN_VARIABLE, [ 'wpdb', '_POST' ] ), self::$files );

        self::assertSame(
            [
                self::FIXTURES . 'globals_access.php:3 — $wpdb',
                self::FIXTURES . 'globals_access.php:4 — $_POST',
                self::FIXTURES . 'procedural_template.php:24 — $_POST',
            ],
            $this->describe( $violations )
        );
    }

    public function test_forbidden_global_covers_global_statement_and_globals_array(): void {
        $violations = ( new Rule_Evaluator() )->evaluate( $this->rule( Rule_Kind::FORBIDDEN_GLOBAL, [ 'racketmanager' ] ), self::$files );

        self::assertSame(
            [
                self::FIXTURES . 'procedural_template.php:16 — global $racketmanager',
                self::FIXTURES . "procedural_template.php:23 — \$GLOBALS['racketmanager']",
            ],
            $this->describe( $violations )
        );
    }

    public function test_forbidden_function_call_resolves_use_function_and_root_namespace_calls(): void {
        $rule = $this->rule( Rule_Kind::FORBIDDEN_FUNCTION_CALL, [ 'Racketmanager\get_league', 'Racketmanager\get_event', 'Racketmanager\seo_url', 'Racketmanager\un_seo_url' ] );

        $violations = ( new Rule_Evaluator() )->evaluate( $rule, self::$files );

        self::assertSame(
            [
                self::FIXTURES . 'procedural_template.php:24 — Racketmanager\get_event()',
                self::FIXTURES . 'procedural_template.php:25 — Racketmanager\seo_url()',
                self::FIXTURES . 'procedural_template.php:27 — Racketmanager\un_seo_url()',
                self::FIXTURES . 'untyped_entity.php:29 — Racketmanager\get_league()',
            ],
            $this->describe( $violations ),
            'the root-namespace \seo_url() call on line 26 must not match the Racketmanager helper'
        );
    }

    public function test_forbidden_function_call_matches_wordpress_functions_via_global_fallback(): void {
        $rule = $this->rule( Rule_Kind::FORBIDDEN_FUNCTION_CALL, [ 'sanitize_text_field', 'esc_*' ] );

        $violations = ( new Rule_Evaluator() )->evaluate( $rule, self::$files );

        self::assertSame(
            [
                self::FIXTURES . 'procedural_template.php:34 — esc_attr()',
                self::FIXTURES . 'procedural_template.php:35 — esc_html()',
                self::FIXTURES . 'untyped_entity.php:30 — sanitize_text_field()',
            ],
            $this->describe( $violations )
        );
    }

    public function test_forbidden_function_call_does_not_match_same_named_methods(): void {
        $violations = ( new Rule_Evaluator() )->evaluate( $this->rule( Rule_Kind::FORBIDDEN_FUNCTION_CALL, [ 'extract' ] ), self::$files );

        self::assertSame( [], $violations, '$this->extract() in clean_service.php is a method call' );
    }

    public function test_forbidden_function_call_supports_glob_and_regex_patterns(): void {
        $glob  = $this->rule( Rule_Kind::FORBIDDEN_FUNCTION_CALL, [ 'Racketmanager\get_*' ] );
        $regex = $this->rule( Rule_Kind::FORBIDDEN_FUNCTION_CALL, [ '/^Racketmanager\\\\(un_)?seo_url$/' ] );

        self::assertCount( 2, ( new Rule_Evaluator() )->evaluate( $glob, self::$files ) );
        self::assertCount( 2, ( new Rule_Evaluator() )->evaluate( $regex, self::$files ) );
    }

    public function test_forbidden_namespace_import_matches_resolved_imports_including_group_use(): void {
        $rule = $this->rule( Rule_Kind::FORBIDDEN_NAMESPACE_IMPORT, [ 'Racketmanager\Repositories\*' ] );

        $violations = ( new Rule_Evaluator() )->evaluate( $rule, self::$files );

        self::assertSame(
            [
                self::FIXTURES . 'procedural_template.php:13 — use Racketmanager\Repositories\Club_Repository',
                self::FIXTURES . 'untyped_entity.php:12 — use Racketmanager\Repositories\Club_Repository',
            ],
            $this->describe( $violations )
        );
    }

    public function test_regex_pattern_can_exclude_interfaces_from_a_namespace(): void {
        $rule = $this->rule( Rule_Kind::FORBIDDEN_NAMESPACE_IMPORT, [ '/^Racketmanager\\\\Repositories\\\\(?!Interfaces\\\\)/' ] );

        $violations = ( new Rule_Evaluator() )->evaluate( $rule, self::$files );

        self::assertSame(
            [
                self::FIXTURES . 'procedural_template.php:13 — use Racketmanager\Repositories\Club_Repository',
                self::FIXTURES . 'untyped_entity.php:12 — use Racketmanager\Repositories\Club_Repository',
            ],
            $this->describe( $violations )
        );
    }

    public function test_forbidden_static_call_filters_by_class_and_optionally_method(): void {
        $any_method = $this->rule( Rule_Kind::FORBIDDEN_STATIC_CALL, [ 'Racketmanager\Util\Util', 'Racketmanager\Util\Util_Lookup' ] );
        $one_method = $this->rule( Rule_Kind::FORBIDDEN_STATIC_CALL, [ 'classes' => [ 'Racketmanager\Util\*' ], 'methods' => [ 'get_instance' ] ] );

        self::assertSame(
            [ self::FIXTURES . 'untyped_entity.php:30 — Racketmanager\Util\Util::seo_url()' ],
            $this->describe( ( new Rule_Evaluator() )->evaluate( $any_method, self::$files ) )
        );
        self::assertSame( [], ( new Rule_Evaluator() )->evaluate( $one_method, self::$files ) );
    }

    public function test_forbidden_new_and_class_reference(): void {
        $new       = $this->rule( Rule_Kind::FORBIDDEN_NEW, [ 'Racketmanager\Repositories\*' ] );
        $reference = $this->rule( Rule_Kind::FORBIDDEN_CLASS_REFERENCE, [ 'Racketmanager\Repositories\Club_Repository' ] );

        self::assertSame(
            [
                self::FIXTURES . 'procedural_template.php:28 — new Racketmanager\Repositories\Club_Repository',
                self::FIXTURES . 'untyped_entity.php:36 — new Racketmanager\Repositories\Club_Repository',
            ],
            $this->describe( ( new Rule_Evaluator() )->evaluate( $new, self::$files ) )
        );
        self::assertSame(
            [
                self::FIXTURES . 'procedural_template.php:13 — import Racketmanager\Repositories\Club_Repository',
                self::FIXTURES . 'procedural_template.php:28 — new Racketmanager\Repositories\Club_Repository',
                self::FIXTURES . 'untyped_entity.php:12 — import Racketmanager\Repositories\Club_Repository',
                self::FIXTURES . 'untyped_entity.php:35 — type Racketmanager\Repositories\Club_Repository',
                self::FIXTURES . 'untyped_entity.php:36 — new Racketmanager\Repositories\Club_Repository',
            ],
            $this->describe( ( new Rule_Evaluator() )->evaluate( $reference, self::$files ) )
        );
    }

    public function test_forbidden_dependency_reports_each_class_once_per_file_at_first_occurrence(): void {
        $rule = $this->rule( Rule_Kind::FORBIDDEN_DEPENDENCY, [ '/^Racketmanager\\\\Repositories\\\\(?!Interfaces\\\\)/' ] );

        self::assertSame(
            [
                self::FIXTURES . 'procedural_template.php:13 — depends on Racketmanager\Repositories\Club_Repository',
                self::FIXTURES . 'untyped_entity.php:12 — depends on Racketmanager\Repositories\Club_Repository',
            ],
            $this->describe( ( new Rule_Evaluator() )->evaluate( $rule, self::$files ) ),
            'import + type hint + new of the same class collapse into one dependency violation'
        );

        $no_import = Source_Scanner::scan_source(
            "<?php\nnamespace Racketmanager\\Application\\X;\nclass H { function f( \\Racketmanager\\Presentation\\Presenters\\P \$p ) { return new \\Racketmanager\\Presentation\\Presenters\\P(); } }",
            'src/php/Application/X/H.php'
        );
        $fq_rule   = $this->rule( Rule_Kind::FORBIDDEN_DEPENDENCY, [ 'Racketmanager\Presentation\*' ], [ 'src/php/Application/' ] );

        self::assertSame(
            [ 'src/php/Application/X/H.php:3 — depends on Racketmanager\Presentation\Presenters\P' ],
            $this->describe( ( new Rule_Evaluator() )->evaluate( $fq_rule, [ $no_import->path => $no_import ] ) ),
            'a fully-qualified reference without a use statement is still a dependency'
        );
    }

    public function test_require_strict_types_reports_files_without_declaration(): void {
        $violations = ( new Rule_Evaluator() )->evaluate( $this->rule( Rule_Kind::REQUIRE_STRICT_TYPES, [] ), self::$files );

        self::assertSame(
            [
                self::FIXTURES . 'procedural_template.php:1 — missing declare(strict_types=1)',
                self::FIXTURES . 'untyped_entity.php:1 — missing declare(strict_types=1)',
            ],
            $this->describe( $violations )
        );
    }

    public function test_forbidden_constructor_param_type_detects_nullable_object(): void {
        $violations = ( new Rule_Evaluator() )->evaluate( $this->rule( Rule_Kind::FORBIDDEN_CONSTRUCTOR_PARAM_TYPE, [ 'object', 'stdClass' ] ), self::$files );

        self::assertSame(
            [ self::FIXTURES . 'untyped_entity.php:18 — Racketmanager\Tests\Fixtures\Architecture\Untyped_Entity::__construct($data: ?object)' ],
            $this->describe( $violations ),
            'typed constructor params in clean_service.php must not be reported'
        );
    }

    public function test_forbidden_include_matches_literal_path_fragments(): void {
        $violations = ( new Rule_Evaluator() )->evaluate( $this->rule( Rule_Kind::FORBIDDEN_INCLUDE, [ '*templates/admin/*' ] ), self::$files );

        self::assertSame(
            [ self::FIXTURES . 'procedural_template.php:31 — require_once templates/admin/includes/.php' ],
            $this->describe( $violations )
        );
    }

    public function test_forbidden_class_reference_contexts_filter_restricts_to_listed_contexts(): void {
        $code = "<?php\nnamespace Racketmanager\\Admin;\nuse Racketmanager\\Admin\\Admin_Display;\nfinal class Admin_Result extends Admin_Display {\n    public function f( Admin_Display \$d ): bool { return \$d instanceof Admin_Display; }\n}\n";
        $file = Source_Scanner::scan_source( $code, 'src/php/Admin/Admin_Result.php' );
        $files = [ $file->path => $file ];

        $extends_only = $this->rule( Rule_Kind::FORBIDDEN_CLASS_REFERENCE, [ 'classes' => [ 'Racketmanager\Admin\Admin_Display' ], 'contexts' => [ 'extends' ] ], [ 'src/php/Admin/' ] );
        $keyed_any    = $this->rule( Rule_Kind::FORBIDDEN_CLASS_REFERENCE, [ 'classes' => [ 'Racketmanager\Admin\Admin_Display' ] ], [ 'src/php/Admin/' ] );
        $plain_list   = $this->rule( Rule_Kind::FORBIDDEN_CLASS_REFERENCE, [ 'Racketmanager\Admin\Admin_Display' ], [ 'src/php/Admin/' ] );

        self::assertSame(
            [ 'src/php/Admin/Admin_Result.php:4 — extends Racketmanager\Admin\Admin_Display' ],
            $this->describe( ( new Rule_Evaluator() )->evaluate( $extends_only, $files ) ),
            'import, type and instanceof references are filtered out'
        );
        self::assertCount( 4, ( new Rule_Evaluator() )->evaluate( $keyed_any, $files ), 'keyed form without contexts matches every context' );
        self::assertCount( 4, ( new Rule_Evaluator() )->evaluate( $plain_list, $files ), 'the plain-list form is unchanged' );
    }

    public function test_forbidden_fallback_new_matches_collaborator_patterns_only(): void {
        $pattern = [ '/(_Service|_Repository|_Presenter|_Handler)$/' ];
        $rule    = $this->rule( Rule_Kind::FORBIDDEN_FALLBACK_NEW, $pattern );

        self::assertSame(
            [
                self::FIXTURES . 'container_consumer.php:34 — ?? new Racketmanager\Services\Team_Service',
                self::FIXTURES . 'container_consumer.php:39 — ?? new Racketmanager\Services\Team_Service',
                self::FIXTURES . 'container_consumer.php:40 — ?? new Racketmanager\Services\Team_Service',
            ],
            $this->describe( ( new Rule_Evaluator() )->evaluate( $rule, self::$files ) ),
            '`??=` is reported as `?? new`; `?? new DateTimeImmutable()`, `?? new Money()` and `?: new` are not violations'
        );
    }

    public function test_forbidden_fallback_new_is_not_triggered_by_plain_new(): void {
        $rule = $this->rule( Rule_Kind::FORBIDDEN_FALLBACK_NEW, [ 'Racketmanager\Repositories\*' ] );

        self::assertSame( [], ( new Rule_Evaluator() )->evaluate( $rule, self::$files ), 'the plain `new Club_Repository()` sites in the fixtures are not fallbacks' );
    }

    public function test_forbidden_public_mutable_property_exempts_readonly_static_and_restricted_set(): void {
        $rule = $this->rule( Rule_Kind::FORBIDDEN_PUBLIC_MUTABLE_PROPERTY, [] );

        self::assertSame(
            [
                self::FIXTURES . 'container_consumer.php:17 — Container_Consumer::$count',
                self::FIXTURES . 'container_consumer.php:20 — Container_Consumer::$legacy',
                self::FIXTURES . 'container_consumer.php:20 — Container_Consumer::$other',
                self::FIXTURES . 'container_consumer.php:25 — Container_Consumer::$injected',
                self::FIXTURES . 'untyped_entity.php:16 — Untyped_Entity::$id',
            ],
            $this->describe( ( new Rule_Evaluator() )->evaluate( $rule, self::$files ) ),
            'public readonly, public static and promoted public readonly are exempt; private promoted params are not public'
        );

        $code = "<?php\nnamespace Racketmanager\\Domain\\Sample;\nfinal readonly class Frozen { public int \$year; }\nfinal class Guarded { public private(set) int \$guarded = 0; public function __construct( public protected(set) int \$p = 0, public int \$q = 0 ) {} }\n\$anon = new class { public int \$z = 1; };\n";
        $file = Source_Scanner::scan_source( $code, 'src/php/Domain/Sample/Frozen.php' );

        self::assertSame(
            [
                'src/php/Domain/Sample/Frozen.php:4 — Guarded::$q',
                'src/php/Domain/Sample/Frozen.php:5 — {anonymous}::$z',
            ],
            $this->describe( ( new Rule_Evaluator() )->evaluate( $this->rule( Rule_Kind::FORBIDDEN_PUBLIC_MUTABLE_PROPERTY, [], [ 'src/php/Domain/' ] ), [ $file->path => $file ] ) ),
            'readonly classes and private(set)/protected(set) properties are exempt'
        );
    }

    public function test_forbidden_literal_container_key_is_receiver_and_method_scoped(): void {
        $scoped = $this->rule(
            Rule_Kind::FORBIDDEN_LITERAL_CONTAINER_KEY,
            [
                'receivers' => [ '$c', '$container', '$this->container', '*->container' ],
                'methods'   => [ 'get', 'set', 'has', 'alias', 'bind' ],
            ]
        );

        self::assertSame(
            [
                self::FIXTURES . "container_consumer.php:48 — \$c->set('league_service')",
                self::FIXTURES . "container_consumer.php:50 — \$this->container->get('team_service')",
                self::FIXTURES . "container_consumer.php:51 — \$this->plugin->container->get('club_service')",
                self::FIXTURES . "container_consumer.php:53 — \$c->has('nullsafe_key')",
            ],
            $this->describe( ( new Rule_Evaluator() )->evaluate( $scoped, self::$files ) ),
            '$request->get(\'id\') and $c->get( Team_Service::class ) are not container-key lookups'
        );

        $methods_only = $this->rule( Rule_Kind::FORBIDDEN_LITERAL_CONTAINER_KEY, [ 'methods' => [ 'set' ] ] );
        self::assertSame(
            [ self::FIXTURES . "container_consumer.php:48 — \$c->set('league_service')" ],
            $this->describe( ( new Rule_Evaluator() )->evaluate( $methods_only, self::$files ) ),
            'an omitted receivers list matches any receiver'
        );

        $receiver_only = $this->rule( Rule_Kind::FORBIDDEN_LITERAL_CONTAINER_KEY, [ 'receivers' => [ '$request' ] ] );
        self::assertSame(
            [ self::FIXTURES . "container_consumer.php:52 — \$request->get('id')" ],
            $this->describe( ( new Rule_Evaluator() )->evaluate( $receiver_only, self::$files ) ),
            'an omitted methods list matches any method'
        );
    }

    public function test_require_variable_reports_each_missing_variable_once_at_line_one(): void {
        $with_vm    = Source_Scanner::scan_source( "<?php\nif ( empty( \$vm ) ) {\n    return;\n}\n?>\n<p><?php echo \$vm->title; ?></p>\n", 'templates/with_vm.php' );
        $without_vm = Source_Scanner::scan_source( "<?php\n\$league = \$GLOBALS['league'];\n?>\n<p><?php echo esc_html( \$league->title ); ?></p>\n", 'templates/without_vm.php' );
        $html_only  = Source_Scanner::scan_source( "<div class=\"vm\">\$vm in text only</div>\n", 'templates/html_only.php' );
        $files      = [ $with_vm->path => $with_vm, $without_vm->path => $without_vm, $html_only->path => $html_only ];

        $rule = $this->rule( Rule_Kind::REQUIRE_VARIABLE, [ '$vm' ], [ 'templates/' ] );

        self::assertSame(
            [
                'templates/html_only.php:1 — missing $vm',
                'templates/without_vm.php:1 — missing $vm',
            ],
            $this->describe( ( new Rule_Evaluator() )->evaluate( $rule, $files ) ),
            'a `$vm` mention in inline HTML is not a variable use'
        );

        $two = $this->rule( Rule_Kind::REQUIRE_VARIABLE, [ 'vm', 'league' ], [ 'templates/' ] );
        self::assertSame(
            [
                'templates/html_only.php:1 — missing $league',
                'templates/html_only.php:1 — missing $vm',
                'templates/with_vm.php:1 — missing $league',
                'templates/without_vm.php:1 — missing $vm',
            ],
            $this->describe( ( new Rule_Evaluator() )->evaluate( $two, $files ) ),
            'one violation per missing variable, sorted by file then detail'
        );
    }

    public function test_path_prefixes_and_excludes_scope_the_rule(): void {
        $evaluator = new Rule_Evaluator();
        $scoped    = $this->rule( Rule_Kind::REQUIRE_STRICT_TYPES, [], [ self::FIXTURES . 'untyped_' ] );
        $excluded  = $this->rule( Rule_Kind::REQUIRE_STRICT_TYPES, [], [ self::FIXTURES ], [ self::FIXTURES . 'untyped_entity.php' ] );
        $elsewhere = $this->rule( Rule_Kind::REQUIRE_STRICT_TYPES, [], [ 'src/php/Domain/' ] );

        self::assertSame( [ self::FIXTURES . 'untyped_entity.php:1 — missing declare(strict_types=1)' ], $this->describe( $evaluator->evaluate( $scoped, self::$files ) ) );
        self::assertSame( [ self::FIXTURES . 'procedural_template.php:1 — missing declare(strict_types=1)' ], $this->describe( $evaluator->evaluate( $excluded, self::$files ) ) );
        self::assertSame( [], $evaluator->evaluate( $elsewhere, self::$files ) );
    }

    public function test_parse_errors_are_reported_only_by_the_parse_error_rule(): void {
        $broken = Source_Scanner::scan_source( "<?php\nnamespace Racketmanager;\nglobal \$wpdb\nclass {\n", 'src/php/Broken.php' );
        $files  = [ $broken->path => $broken ];

        $parse_rule = $this->rule( Rule_Kind::NO_PARSE_ERRORS, [], [ 'src/php/' ] );
        $wpdb_rule  = $this->rule( Rule_Kind::FORBIDDEN_VARIABLE, [ 'wpdb' ], [ 'src/php/' ] );

        $parse_violations = ( new Rule_Evaluator() )->evaluate( $parse_rule, $files );
        self::assertCount( 1, $parse_violations );
        self::assertStringStartsWith( 'src/php/Broken.php:1 — parse error: Syntax error', $parse_violations[0]->describe() );
        self::assertSame( [], ( new Rule_Evaluator() )->evaluate( $wpdb_rule, $files ) );
    }

    public function test_violations_carry_rule_id_and_line_independent_keys(): void {
        $rule       = $this->rule( Rule_Kind::FORBIDDEN_FUNCTION_CALL, [ 'Racketmanager\seo_url' ] );
        $violations = ( new Rule_Evaluator() )->evaluate( $rule, self::$files );

        self::assertCount( 1, $violations );
        self::assertSame( $rule->id, $violations[0]->rule_id );
        self::assertSame( self::FIXTURES . 'procedural_template.php|Racketmanager\seo_url()', $violations[0]->key() );
        self::assertSame( $rule->id . '|' . self::FIXTURES . 'procedural_template.php|Racketmanager\seo_url()', $violations[0]->full_key() );
    }

    private const SEAM_FIXTURE = <<<'PHP'
<?php
namespace Racketmanager\Domain\Sample;

interface Plan_Interface {
    public function reset_plan(): void;
}

class Sample_Entity {
    private static ?self $instance = null;
    private static ?object $container = null;
    private static ?array $cache = [];
    private ?int $home_points = 5;

    // ---- Business behaviour / legitimate code: must NOT be flagged ----

    public function reset_result(): void {
        $this->home_points = null;
    }

    public static function reset_tie_result( object $target ): void {
        $target->score = null;
    }

    /** @internal Used by internal domain dispatchers only. */
    public function legitimate_internal_method(): void {
    }

    /** Useful for testing whether the tournament schedule is valid. */
    public function prose_testing_whether(): void {
    }

    /** Used for testing the remote connection. */
    public function prose_testing_connection(): void {
    }

    /** Notifies admin@test.example when the club is renamed. */
    public function email_with_at_test(): void {
    }

    /** Invalidate cached lookups after a club rename. */
    public static function flush_cache(): void {
        self::$cache = null;
    }

    public static function clear_cache_with_empty_array(): void {
        self::$cache = [];
    }

    public static function lazy_init_null_check(): array {
        if ( null === self::$cache ) {
            self::$cache = [];
        }
        return self::$cache;
    }

    public static function lazy_init_isset(): array {
        if ( ! isset( self::$cache ) ) {
            self::$cache = [];
        }
        return self::$cache;
    }

    public static function lazy_init_empty(): array {
        if ( empty( self::$cache ) ) {
            self::$cache = [];
        }
        return self::$cache;
    }

    public static function null_check_else_branch(): array {
        if ( null === self::$cache ) {
            return [];
        } else {
            self::$cache = [];
        }
        return self::$cache;
    }

    protected static function protected_singleton_reset(): void {
        self::$instance = null;
    }

    public static function get_instance(): self {
        return self::$instance ??= new self();
    }

    // ---- Test seams: must be flagged ----

    /** @internal For test isolation only. */
    public function documented_internal_seam(): void {
    }

    /** @test */
    public function documented_test_tag(): void {
    }

    /** Reset the singleton instance (primarily for testing). */
    public static function documented_parenthetical_seam(): void {
    }

    public static function undocumented_singleton_reset(): void {
        self::$instance = null;
    }

    public function public_instance_method_resetting_container(): void {
        static::$container = null;
    }

    public static function empty_array_container_reset(): void {
        self::$container = [];
    }

    public static function unset_singleton(): void {
        unset( self::$instance );
    }
}

class Bootstrap_Boundary {
    private static ?object $container = null;

    /** @internal For test isolation only. */
    public static function reset(): void {
        self::$container = null;
    }
}
PHP;

    private const EXPECTED_SEAMS = [
        'Sample_Entity::documented_internal_seam',
        'Sample_Entity::documented_test_tag',
        'Sample_Entity::documented_parenthetical_seam',
        'Sample_Entity::undocumented_singleton_reset',
        'Sample_Entity::public_instance_method_resetting_container',
        'Sample_Entity::empty_array_container_reset',
        'Sample_Entity::unset_singleton',
        'Bootstrap_Boundary::reset',
    ];

    /**
     * @param array<int,string> $allowed
     *
     * @return array<int,string> Flagged `Class::method` names (namespace stripped).
     */
    private function flagged_seams( array $allowed ): array {
        $file = Source_Scanner::scan_source( self::SEAM_FIXTURE, 'src/php/Domain/Sample/Sample_Entity.php' );
        $rule = $this->rule( Rule_Kind::FORBIDDEN_METHOD_DECLARATION, [ 'allowed' => $allowed ], [ 'src/php/Domain/' ] );

        return array_map(
            static function ( Violation $violation ): string {
                preg_match( '/\\\\(\w+::\w+)\(\)/', $violation->detail, $match );
                return $match[1];
            },
            ( new Rule_Evaluator() )->evaluate( $rule, [ $file->path => $file ] )
        );
    }

    public function test_forbidden_method_declaration_flags_documented_and_singleton_reset_seams_only(): void {
        self::assertSame(
            self::EXPECTED_SEAMS,
            $this->flagged_seams( [] ),
            'only anchored test markers and singleton/container resets are flagged; business resets, cache flushes, guarded lazy init, prose, e-mail addresses, protected resets and getters are not'
        );
    }

    public function test_forbidden_method_declaration_skips_allowlisted_boundary_methods(): void {
        self::assertSame(
            array_values( array_diff( self::EXPECTED_SEAMS, [ 'Bootstrap_Boundary::reset' ] ) ),
            $this->flagged_seams( [ 'Racketmanager\Domain\Sample\Bootstrap_Boundary::reset' ] )
        );
    }

    public function test_forbidden_method_declaration_reports_structural_reason_for_undocumented_singleton_reset(): void {
        $file       = Source_Scanner::scan_source( self::SEAM_FIXTURE, 'src/php/Domain/Sample/Sample_Entity.php' );
        $rule       = $this->rule( Rule_Kind::FORBIDDEN_METHOD_DECLARATION, [], [ 'src/php/Domain/' ] );
        $violations = $this->describe( ( new Rule_Evaluator() )->evaluate( $rule, [ $file->path => $file ] ) );

        $matching = array_values( array_filter( $violations, static fn( string $line ): bool => str_contains( $line, '::undocumented_singleton_reset()' ) ) );
        self::assertCount( 1, $matching );
        self::assertStringContainsString( '(test seam: resets static state)', $matching[0] );
    }

    public function test_unresolved_function_call_detects_unknown_and_fq_missing_calls(): void {
        $code = <<<'PHP'
<?php
namespace Racketmanager;

unknown_func();
\Racketmanager\missing_function();
PHP;
        $file = Source_Scanner::scan_source( $code, 'templates/test.php' );
        $rule = $this->rule( Rule_Kind::UNRESOLVED_FUNCTION_CALL, [], [ 'templates/' ] );

        $violations = ( new Rule_Evaluator() )->evaluate( $rule, [ $file->path => $file ] );

        self::assertSame(
            [
                'templates/test.php:4 — unknown_func()',
                'templates/test.php:5 — Racketmanager\missing_function()',
            ],
            $this->describe( $violations )
        );
    }

    public function test_unresolved_function_call_allows_php_wordpress_plugin_and_allowlisted_calls(): void {
        $code = <<<'PHP'
<?php
namespace Racketmanager;

echo esc_html( (string) strlen( 'hello' ) );
sydney_masonry_data();
maybe_buffer_export( 'info' );
$obj->method_call();
Sample_Class::static_call();
PHP;
        $file = Source_Scanner::scan_source( $code, 'templates/test.php' );
        $rule = $this->rule( Rule_Kind::UNRESOLVED_FUNCTION_CALL, [ 'allow' => [ 'sydney_masonry_data' ] ], [ 'templates/' ] );

        $violations = ( new Rule_Evaluator() )->evaluate( $rule, [ $file->path => $file ] );

        self::assertSame( [], $this->describe( $violations ) );
    }

    public function test_unresolved_function_call_honors_case_insensitivity(): void {
        $code = <<<'PHP'
<?php
namespace Racketmanager;

echo ESC_HTML( STRLEN( 'x' ) );
MAYBE_BUFFER_EXPORT( 'y' );
SYDNEY_MASONRY_DATA();
PHP;
        $file = Source_Scanner::scan_source( $code, 'templates/test.php' );
        $rule = $this->rule( Rule_Kind::UNRESOLVED_FUNCTION_CALL, [ 'allow' => [ 'sydney_masonry_data' ] ], [ 'templates/' ] );

        $violations = ( new Rule_Evaluator() )->evaluate( $rule, [ $file->path => $file ] );

        self::assertSame( [], $this->describe( $violations ) );
    }

    public function test_unresolved_function_call_resolves_fully_qualified_php_and_wordpress_functions(): void {
        $code = <<<'PHP'
<?php
namespace Racketmanager;

echo \esc_html( (string) \strlen( 'hello' ) );
PHP;
        $file = Source_Scanner::scan_source( $code, 'templates/test.php' );
        $rule = $this->rule( Rule_Kind::UNRESOLVED_FUNCTION_CALL, [], [ 'templates/' ] );

        $violations = ( new Rule_Evaluator() )->evaluate( $rule, [ $file->path => $file ] );

        self::assertSame( [], $this->describe( $violations ) );
    }

    public function test_unresolved_function_call_supports_global_namespace_templates(): void {
        $code = <<<'PHP'
<?php
echo esc_html( (string) strlen( 'hello' ) );
non_existent_global_function();
PHP;
        $file = Source_Scanner::scan_source( $code, 'templates/test.php' );
        $rule = $this->rule( Rule_Kind::UNRESOLVED_FUNCTION_CALL, [], [ 'templates/' ] );

        $violations = ( new Rule_Evaluator() )->evaluate( $rule, [ $file->path => $file ] );

        self::assertSame(
            [ 'templates/test.php:3 — non_existent_global_function()' ],
            $this->describe( $violations )
        );
    }

    public function test_unresolved_function_call_ignores_function_exists_string_arguments(): void {
        $code = <<<'PHP'
<?php
namespace Racketmanager;

if ( function_exists( 'sydney_masonry_data' ) && function_exists( 'some_unknown_func_string' ) ) {
    esc_html( 'guard' );
}
PHP;
        $file = Source_Scanner::scan_source( $code, 'templates/test.php' );
        $rule = $this->rule( Rule_Kind::UNRESOLVED_FUNCTION_CALL, [], [ 'templates/' ] );

        $violations = ( new Rule_Evaluator() )->evaluate( $rule, [ $file->path => $file ] );

        self::assertSame( [], $this->describe( $violations ) );
    }

    public function test_unresolved_function_call_flags_wordpress_class_methods_called_as_functions(): void {
        $code = <<<'PHP'
<?php
namespace Racketmanager;

get_store();
parse_block_styles();
PHP;
        $file = Source_Scanner::scan_source( $code, 'templates/test.php' );
        $rule = $this->rule( Rule_Kind::UNRESOLVED_FUNCTION_CALL, [], [ 'templates/' ] );

        $violations = ( new Rule_Evaluator() )->evaluate( $rule, [ $file->path => $file ] );

        self::assertSame(
            [
                'templates/test.php:4 — get_store()',
                'templates/test.php:5 — parse_block_styles()',
            ],
            $this->describe( $violations )
        );
    }

    public function test_forbidden_globals_write_flags_writes_and_unset_but_not_reads(): void {
        $code = <<<'PHP'
<?php
namespace Racketmanager;

$read_val = $GLOBALS['wpdb'];
if ( isset( $GLOBALS['event'] ) ) {}

$GLOBALS['league'] = $val;
$GLOBALS['count'] += 1;
unset( $GLOBALS['event'] );
$GLOBALS['nested']['deep'] = 42;
unset( $GLOBALS['nested_unset']['deep'] );
PHP;

        $file = Source_Scanner::scan_source( $code, 'src/php/test.php' );
        $rule = $this->rule( Rule_Kind::FORBIDDEN_GLOBALS_WRITE, [], [ 'src/php/' ] );

        $violations = ( new Rule_Evaluator() )->evaluate( $rule, [ $file->path => $file ] );

        self::assertSame(
            [
                "src/php/test.php:7 — \$GLOBALS['league'] =",
                "src/php/test.php:8 — \$GLOBALS['count'] =",
                "src/php/test.php:9 — \$GLOBALS['event'] =",
                "src/php/test.php:10 — \$GLOBALS['nested'] =",
                "src/php/test.php:11 — \$GLOBALS['nested_unset'] =",
            ],
            $this->describe( $violations )
        );
    }

    public function test_forbidden_globals_write_filters_by_variable_name(): void {
        $code = <<<'PHP'
<?php
namespace Racketmanager;

$GLOBALS['league'] = $val;
$GLOBALS['other'] = 123;
unset( $GLOBALS['league'] );
PHP;

        $file = Source_Scanner::scan_source( $code, 'src/php/test.php' );
        $rule = $this->rule( Rule_Kind::FORBIDDEN_GLOBALS_WRITE, [ 'league' ], [ 'src/php/' ] );

        $violations = ( new Rule_Evaluator() )->evaluate( $rule, [ $file->path => $file ] );

        self::assertSame(
            [
                "src/php/test.php:4 — \$GLOBALS['league'] =",
                "src/php/test.php:6 — \$GLOBALS['league'] =",
            ],
            $this->describe( $violations )
        );
    }

    public function test_forbidden_globals_write_is_not_triggered_by_fixture_globals_access_reads(): void {
        $rule       = $this->rule( Rule_Kind::FORBIDDEN_GLOBALS_WRITE, [], [ self::FIXTURES ] );
        $violations = ( new Rule_Evaluator() )->evaluate( $rule, self::$files );

        self::assertSame( [], $this->describe( $violations ), 'globals_access.php reads $GLOBALS, which must not trigger write violations' );
    }

    public function test_forbidden_coalesce_fallback_flags_unallowed_variable_fallbacks_and_ignores_allowed_and_literals(): void {
        $code = <<<'PHP'
<?php
namespace Racketmanager;

$a = $x ?? $vars['a'];
$b = $x ?? $league;
$c = $x ?? $vm->a;
$d = $x ?? '';
$e = $x ?? 0;
$f = $x ?? null;
$g = $x ?? new \stdClass();
$h = $x ?? $this->method();
PHP;

        $file = Source_Scanner::scan_source( $code, 'templates/test.php' );
        $rule = $this->rule( Rule_Kind::FORBIDDEN_COALESCE_FALLBACK, [ 'allow' => [ 'vm', 'this' ] ], [ 'templates/' ] );

        $violations = ( new Rule_Evaluator() )->evaluate( $rule, [ $file->path => $file ] );

        self::assertSame(
            [
                "templates/test.php:4 — ?? \$vars['a']",
                'templates/test.php:5 — ?? $league',
            ],
            $this->describe( $violations )
        );
    }

    public function test_forbidden_coalesce_fallback_handles_chains_and_assignment_operators(): void {
        $code = <<<'PHP'
<?php
namespace Racketmanager;

$event = $event ?? $vars['event'] ?? $vm->event;
$assigned ??= $vars['assigned'];
$nested = $x ?? $vars['first']['second'];
PHP;

        $file = Source_Scanner::scan_source( $code, 'templates/test.php' );
        $rule = $this->rule( Rule_Kind::FORBIDDEN_COALESCE_FALLBACK, [ 'allow' => [ 'vm' ] ], [ 'templates/' ] );

        $violations = ( new Rule_Evaluator() )->evaluate( $rule, [ $file->path => $file ] );

        self::assertSame(
            [
                "templates/test.php:4 — ?? \$vars['event']",
                "templates/test.php:5 — ?? \$vars['assigned']",
                "templates/test.php:6 — ?? \$vars['first']['second']",
            ],
            $this->describe( $violations )
        );
    }

    /**
     * @param array<int,string> $calls
     */
    private function class_body( string $name, array $calls ): string {
        return 'class ' . $name . " {\n    public function run(): void {\n        " . implode( "\n        ", array_map( static fn( string $c ): string => $c . '();', $calls ) ) . "\n    }\n}\n";
    }

    /**
     * @return array<string,int> key => weight
     */
    private function heavy_weights( string $code ): array {
        $file = Source_Scanner::scan_source( "<?php\nnamespace Racketmanager\\Application;\n" . $code, 'src/php/Application/Heavy.php' );
        $rule = new Layer_Rule(
            'test.heavy',
            'heavy',
            'fix',
            [],
            Rule_Kind::MAX_FUNCTION_CALLS_PER_CLASS,
            [ 'get_option', 'update_option', 'esc_*', '__', '_e' ],
            Rule_Mode::RATCHET,
            [],
            5,
            [ '__', '_e' ]
        );

        $weights = [];
        foreach ( ( new Rule_Evaluator() )->evaluate_file( $rule, $file ) as $violation ) {
            $weights[ $violation->key() ] = $violation->weight;
        }

        return $weights;
    }

    /**
     * @return array<int,string>
     */
    private function heavy( string $code ): array {
        return array_keys( $this->heavy_weights( $code ) );
    }

    public function test_max_calls_per_class_allows_five_and_flags_six(): void {
        self::assertSame( [], $this->heavy( $this->class_body( 'Five', array_fill( 0, 5, 'get_option' ) ) ) );
        self::assertSame(
            [ 'src/php/Application/Heavy.php|Racketmanager\Application\Six exceeds 5 calls' ],
            $this->heavy( $this->class_body( 'Six', array_fill( 0, 6, 'get_option' ) ) )
        );
    }

    public function test_max_calls_per_class_matches_namespaced_calls_and_ignores_exclusions(): void {
        $calls = [ '\get_option', 'get_option', 'update_option', 'esc_html', 'esc_attr', '__', '__', '_e' ];

        self::assertSame( [], $this->heavy( $this->class_body( 'Mixed', $calls ) ) );
        self::assertCount( 1, $this->heavy( $this->class_body( 'Mixed', [ ...$calls, 'esc_url' ] ) ) );
    }

    public function test_max_calls_per_class_counts_each_class_independently(): void {
        $code = $this->class_body( 'A', array_fill( 0, 4, 'get_option' ) ) . $this->class_body( 'B', array_fill( 0, 6, 'get_option' ) ) . $this->class_body( 'C', array_fill( 0, 3, 'get_option' ) );

        self::assertSame( [ 'src/php/Application/Heavy.php|Racketmanager\Application\B exceeds 5 calls' ], $this->heavy( $code ) );
    }

    public function test_max_calls_key_is_stable_and_weight_is_call_count(): void {
        $file = Source_Scanner::scan_source( "<?php\nnamespace Racketmanager\\Application;\n" . $this->class_body( 'Six', array_fill( 0, 6, 'get_option' ) ), 'src/php/Application/Heavy.php' );
        $seven = Source_Scanner::scan_source( "<?php\nnamespace Racketmanager\\Application;\n" . $this->class_body( 'Six', array_fill( 0, 7, 'get_option' ) ), 'src/php/Application/Heavy.php' );
        $rule  = new Layer_Rule( 'test.heavy', 'd', 'r', [], Rule_Kind::MAX_FUNCTION_CALLS_PER_CLASS, [ 'get_option' ], Rule_Mode::RATCHET, [], 5 );
        $eval  = new Rule_Evaluator();
        $six   = $eval->evaluate_file( $rule, $file );
        $sev   = $eval->evaluate_file( $rule, $seven );

        self::assertSame( $six[0]->key(), $sev[0]->key() );
        self::assertSame( 6, $six[0]->weight );
        self::assertSame( 7, $sev[0]->weight );

        $baseline = ( new Baseline( [] ) )->with_rule_violations( 'test.heavy', $six );
        self::assertSame( 6, $baseline->count_for( 'test.heavy' ) );
        self::assertFalse( $baseline->compare( 'test.heavy', $six )->has_new_violations() );
        self::assertTrue( $baseline->compare( 'test.heavy', $sev )->has_new_violations() );
        self::assertFalse( $baseline->compare( 'test.heavy', [] )->has_new_violations() );
        $five = $eval->evaluate_file( $rule, Source_Scanner::scan_source( "<?php\nnamespace Racketmanager\\Application;\n" . $this->class_body( 'Six', array_fill( 0, 5, 'get_option' ) ), 'src/php/Application/Heavy.php' ) );
        self::assertSame( [], $five );
    }

    public function test_max_calls_fully_qualified_excluded_call_does_not_count_towards_weight(): void {
        $five = [ '\__', 'get_option', 'get_option', 'get_option', 'get_option', 'get_option' ];
        self::assertSame( [], $this->heavy( $this->class_body( 'Five', $five ) ) );

        $six = [ '\__', '\_e', 'get_option', 'get_option', 'get_option', 'get_option', 'get_option', 'get_option' ];
        $key = 'src/php/Application/Heavy.php|Racketmanager\Application\Six exceeds 5 calls';
        self::assertSame( [ $key => 6 ], $this->heavy_weights( $this->class_body( 'Six', $six ) ) );
    }

    public function test_max_calls_anonymous_class_calls_credited_to_enclosing_class(): void {
        $code = "class Outer {\n public function run() {\n \\__('a'); get_option('a'); get_option('b'); get_option('c');\n \$x = new class { public function f() { get_option('d'); get_option('e'); get_option('f'); } };\n }\n}\n";

        self::assertSame( [ 'src/php/Application/Heavy.php|Racketmanager\Application\Outer exceeds 5 calls' => 6 ], $this->heavy_weights( $code ) );
    }

    public function test_max_calls_debt_reduced_within_flagged_class_is_stale_not_new(): void {
        $rule  = new Layer_Rule( 'test.heavy', 'd', 'r', [], Rule_Kind::MAX_FUNCTION_CALLS_PER_CLASS, [ 'get_option' ], Rule_Mode::RATCHET, [], 5 );
        $eval  = new Rule_Evaluator();
        $seven = $eval->evaluate_file( $rule, Source_Scanner::scan_source( "<?php\nnamespace Racketmanager\\Application;\n" . $this->class_body( 'Six', array_fill( 0, 7, 'get_option' ) ), 'src/php/Application/Heavy.php' ) );
        $six   = $eval->evaluate_file( $rule, Source_Scanner::scan_source( "<?php\nnamespace Racketmanager\\Application;\n" . $this->class_body( 'Six', array_fill( 0, 6, 'get_option' ) ), 'src/php/Application/Heavy.php' ) );
        $key   = 'src/php/Application/Heavy.php|Racketmanager\Application\Six exceeds 5 calls';

        $diff = ( new Baseline( [] ) )->with_rule_violations( 'test.heavy', $seven )->compare( 'test.heavy', $six );

        self::assertFalse( $diff->has_new_violations() );
        self::assertSame( [ $key => [ 'allowed' => 7, 'count' => 6 ] ], $diff->stale );
        self::assertSame( 6, $diff->accepted );
        self::assertSame( 6, $diff->total );
    }

    public function test_max_calls_outside_class_owned_by_file(): void {
        $keys = $this->heavy( "function f() {\n" . str_repeat( "get_option('a');\n", 6 ) . "}\n" );

        self::assertSame( [ 'src/php/Application/Heavy.php|src/php/Application/Heavy.php exceeds 5 calls' ], $keys );
    }
}
