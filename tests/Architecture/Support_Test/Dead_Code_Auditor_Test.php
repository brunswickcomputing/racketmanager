<?php
declare( strict_types=1 );
// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec, WordPress.WP.AlternativeFunctions -- Test runs the CLI under test as a subprocess and builds temp fixtures.

namespace Racketmanager\Tests\Architecture\Support_Test;

use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;
use Racketmanager\Tests\Architecture\Support\Dead_Code_Auditor;
use Racketmanager\Tests\Architecture\Support\Dead_Code_Decisions;

final class Dead_Code_Auditor_Test extends TestCase {
    private string $temp_dir;

    protected function setUp(): void {
        parent::setUp();
        $this->temp_dir = sys_get_temp_dir() . '/auditor_test_' . uniqid();
        mkdir( $this->temp_dir . '/src/php', 0777, true );
        mkdir( $this->temp_dir . '/tests', 0777, true );
    }

    protected function tearDown(): void {
        $this->remove_directory( $this->temp_dir );
        parent::tearDown();
    }

    private function remove_directory( string $dir ): void {
        if ( ! is_dir( $dir ) ) {
            return;
        }
        $items = scandir( $dir );
        if ( false === $items ) {
            return;
        }
        foreach ( $items as $item ) {
            if ( '.' === $item || '..' === $item ) {
                continue;
            }
            $path = $dir . '/' . $item;
            if ( is_dir( $path ) ) {
                $this->remove_directory( $path );
            } else {
                unlink( $path );
            }
        }
        rmdir( $dir );
    }

    public function test_classifies_dead_and_test_only_methods(): void {
        file_put_contents(
            $this->temp_dir . '/src/php/Sample_Class.php',
            <<<'PHP'
<?php
namespace MyPlugin;

class Sample_Class {
    public string $dead_prop = 'dead';
    public string $alive_prop = 'alive';

    public const DEAD_CONST = 'dead';
    public const ALIVE_CONST = 'alive';

    public function dead_method(): void {}
    public function test_only_method(): void {}
    public function prod_method(): void {}
    public function callback_method(): void {}
}
PHP
        );

        file_put_contents(
            $this->temp_dir . '/src/php/Consumer.php',
            <<<'PHP'
<?php
namespace MyPlugin;

class Consumer {
    public function run( Sample_Class $obj ): void {
        $obj->prod_method();
        echo $obj->alive_prop;
        echo Sample_Class::ALIVE_CONST;

        // Dynamic callback registration
        $cb = [ $obj, 'callback_method' ];
    }
}
PHP
        );

        file_put_contents(
            $this->temp_dir . '/tests/Sample_Test.php',
            <<<'PHP'
<?php
namespace MyPlugin\Tests;

use MyPlugin\Sample_Class;

class Sample_Test {
    public function test_something(): void {
        $obj = new Sample_Class();
        $obj->test_only_method();
    }
}
PHP
        );

        $auditor = new Dead_Code_Auditor( $this->temp_dir, $this->temp_dir );
        $parser  = ( new ParserFactory() )->createForHostVersion();
        $auditor->scan( $parser );
        $results = $auditor->classify();

        // 1. dead_method should be dead
        $this->assertArrayHasKey( 'MyPlugin\\Sample_Class::dead_method', $results['dead_methods'] );

        // 2. test_only_method should be test-only
        $this->assertArrayHasKey( 'MyPlugin\\Sample_Class::test_only_method', $results['test_only_methods'] );

        // 3. prod_method and callback_method should be alive (not in dead or test_only)
        $this->assertArrayNotHasKey( 'MyPlugin\\Sample_Class::prod_method', $results['dead_methods'] );
        $this->assertArrayNotHasKey( 'MyPlugin\\Sample_Class::prod_method', $results['test_only_methods'] );
        $this->assertArrayNotHasKey( 'MyPlugin\\Sample_Class::callback_method', $results['dead_methods'] );
        $this->assertArrayNotHasKey( 'MyPlugin\\Sample_Class::callback_method', $results['test_only_methods'] );

        // 4. dead_prop should be dead, alive_prop should be alive
        $this->assertArrayHasKey( 'MyPlugin\\Sample_Class::$dead_prop', $results['dead_props'] );
        $this->assertArrayNotHasKey( 'MyPlugin\\Sample_Class::$alive_prop', $results['dead_props'] );

        // 5. DEAD_CONST should be dead, ALIVE_CONST should be alive
        $this->assertArrayHasKey( 'MyPlugin\\Sample_Class::DEAD_CONST', $results['dead_consts'] );
        $this->assertArrayNotHasKey( 'MyPlugin\\Sample_Class::ALIVE_CONST', $results['dead_consts'] );
    }

    public function test_implementation_of_unused_interface_is_also_a_candidate(): void {
        file_put_contents(
            $this->temp_dir . '/src/php/Repository.php',
            <<<'PHP'
<?php
namespace MyPlugin;

interface Repository {
    public function interface_contract_method(): void;
}
PHP
        );

        file_put_contents(
            $this->temp_dir . '/src/php/Implementation_Class.php',
            <<<'PHP'
<?php
namespace MyPlugin;

class Implementation_Class implements Repository {
    public function interface_contract_method(): void {
        // Implements contract
    }
}
PHP
        );

        $auditor = new Dead_Code_Auditor( $this->temp_dir, $this->temp_dir );
        $parser  = ( new ParserFactory() )->createForHostVersion();
        $auditor->scan( $parser );
        $results = $auditor->classify();

        $this->assertArrayHasKey( 'MyPlugin\\Repository::interface_contract_method', $results['dead_methods'] );
        $this->assertArrayHasKey( 'MyPlugin\\Implementation_Class::interface_contract_method', $results['dead_methods'] );
    }

    public function test_fails_loudly_on_parse_error(): void {
        file_put_contents(
            $this->temp_dir . '/src/php/Broken.php',
            '<?php syntax error here !!!'
        );

        $auditor = new Dead_Code_Auditor( $this->temp_dir, $this->temp_dir );
        $parser  = ( new ParserFactory() )->createForHostVersion();

        $this->expectException( \RuntimeException::class );
        $this->expectExceptionMessage( 'Parse error in' );
        $auditor->scan( $parser );
    }

    public function test_enums_and_methods_after_anonymous_classes_are_indexed(): void {
        file_put_contents(
            $this->temp_dir . '/src/php/Types.php',
            <<<'PHP'
<?php
namespace Example;
enum Mode { case Idle; public function action(): void {} }
class Worker {
    public function make(): object { return new class { public function nested(): void {} }; }
    public function after_anonymous(): void {}
}
PHP
        );

        $auditor = new Dead_Code_Auditor( $this->temp_dir, $this->temp_dir );
        $auditor->scan();
        $this->assertArrayHasKey( 'Example\Mode::Idle', $auditor->declared_constants );
        $this->assertArrayHasKey( 'Example\Mode::action', $auditor->declared_methods );
        $this->assertArrayHasKey( 'Example\Worker::after_anonymous', $auditor->declared_methods );
    }

    public function test_targeted_callbacks_do_not_hide_same_named_methods_or_generic_arrays(): void {
        file_put_contents(
            $this->temp_dir . '/src/php/Callbacks.php',
            <<<'PHP'
<?php
namespace Example;
class Target { public function run_hook(): void {} public function by_string(): void {} }
class Other { public function run_hook(): void {} public function by_string(): void {} }
class Registration {
    private const APP_HOOKS = [ ['action', 'hook', Target::class, 'run_hook', 10, 0] ];
    public function register(): void {
        $callable = [Target::class, 'by_string'];
        $data = ['id', 'by_string'];
    }
}
PHP
        );
        $auditor = new Dead_Code_Auditor( $this->temp_dir, $this->temp_dir );
        $auditor->scan();
        $results = $auditor->classify();
        $this->assertArrayNotHasKey( 'Example\Target::by_string', $results['dead_methods'] );
        $this->assertArrayHasKey( 'Example\Other::by_string', $results['dead_methods'] );
    }

    public function test_app_hooks_and_static_callable_strings_resolve_registered_targets(): void {
        file_put_contents(
            $this->temp_dir . '/src/php/Hooks.php',
            <<<'PHP'
<?php
namespace Racketmanager;
class RacketManager {
    public function register_widget(): void {}
    public function on_event(): void {}
}
class Alternative {
    public function on_event(): void {}
    public function task_method(): void {}
}
class Plugin_Bootstrap {
    private const APP_HOOKS = [ ['action', 'widgets_init', RacketManager::class, 'register_widget', 10, 0] ];
    private const APP_TASK_HOOKS = [ ['cron_hook', Alternative::class, 'task_method', 10, 0] ];
}
$callback = 'Racketmanager\\RacketManager::on_event';
PHP
        );
        $auditor = new Dead_Code_Auditor( $this->temp_dir, $this->temp_dir );
        $auditor->scan();
        $results = $auditor->classify();
        $this->assertArrayHasKey( 'racketmanager\racketmanager::register_widget', $auditor->dynamic_callables );
        $this->assertArrayHasKey( 'racketmanager\alternative::task_method', $auditor->dynamic_callables );
        $this->assertArrayNotHasKey( 'Racketmanager\RacketManager::on_event', $results['dead_methods'] );
        $this->assertArrayHasKey( 'Racketmanager\Alternative::on_event', $results['dead_methods'] );
    }

    public function test_private_members_are_not_kept_alive_by_calls_on_other_objects(): void {
        file_put_contents(
            $this->temp_dir . '/src/php/Privacy.php',
            <<<'PHP'
<?php
namespace Example;
class Worker {
    private $secret;
    private function finish(): void {}
    public function run(object $other): void {
        $other->finish();
        $other->secret;
    }
}
PHP
        );
        $auditor = new Dead_Code_Auditor( $this->temp_dir, $this->temp_dir );
        $auditor->scan();
        $results = $auditor->classify();
        $this->assertArrayHasKey( 'Example\Worker::finish', $results['dead_methods'] );
        $this->assertArrayHasKey( 'Example\Worker::$secret', $results['dead_props'] );
    }

    public function test_decision_validation_rejects_unhandled_and_stale_symbols(): void {
        $candidates = [ 'Example\Item::new_method' => [], 'Example\Item::kept' => [] ];
        $declared = $candidates + [ 'Example\Item::not_removed' => [] ];
        $decisions = [
            'Example\Item::kept' => [ 'disposition' => 'RETAINED_JUSTIFIED', 'category' => 'API', 'evidence' => Dead_Code_Decisions::EVIDENCE_ASSUMED_PUBLIC_API, 'reason' => 'External consumer.' ],
            'Example\Item::old' => [ 'disposition' => 'RETAINED_JUSTIFIED', 'category' => 'API', 'evidence' => Dead_Code_Decisions::EVIDENCE_ASSUMED_PUBLIC_API, 'reason' => 'No longer candidate.' ],
            'Example\Item::not_removed' => [ 'disposition' => 'REMOVED', 'category' => 'PURGED', 'reason' => 'Still declared.' ],
        ];
        $result = Dead_Code_Decisions::validate( $candidates, $declared, $decisions );
        $this->assertSame( [ 'Example\Item::new_method' ], $result['unhandled'] );
        $this->assertCount( 2, $result['stale'] );
        $this->assertSame(
            [ 'unhandled' => [], 'stale' => [] ],
            Dead_Code_Decisions::validate(
                [ 'Example\Item::kept' => [] ],
                [ 'Example\Item::kept' => [] ],
                [ 'Example\Item::kept' => $decisions['Example\Item::kept'] ]
            )
        );
    }

    public function test_private_trait_methods_called_on_using_class_are_alive(): void {
        file_put_contents(
            $this->temp_dir . '/src/php/TraitSample.php',
            <<<'PHP'
<?php
namespace Example;
trait Worker_Trait {
    private function do_work(): void {}
}
class Worker {
    use Worker_Trait;
    public function run(): void {
        $this->do_work();
    }
}
PHP
        );
        $auditor = new Dead_Code_Auditor( $this->temp_dir, $this->temp_dir );
        $auditor->scan();
        $results = $auditor->classify();
        $this->assertArrayNotHasKey( 'Example\Worker_Trait::do_work', $results['dead_methods'] );
    }

    public function test_two_element_string_class_array_callables_are_recognized(): void {
        file_put_contents(
            $this->temp_dir . '/src/php/StringCallable.php',
            <<<'PHP'
<?php
namespace Example;
class Handler {
    public static function process(): void {}
}
class Dispatcher {
    public function dispatch(): void {
        $cb = [ 'Example\Handler', 'process' ];
    }
}
PHP
        );
        $auditor = new Dead_Code_Auditor( $this->temp_dir, $this->temp_dir );
        $auditor->scan();
        $results = $auditor->classify();
        $this->assertArrayNotHasKey( 'Example\Handler::process', $results['dead_methods'] );
    }

    public function test_external_parent_overrides_are_exempt(): void {
        file_put_contents(
            $this->temp_dir . '/src/php/WidgetSample.php',
            <<<'PHP'
<?php
namespace Example;
class My_Widget extends \WP_Widget {
    public function widget( $args, $instance ): void {}
    public function update( $new, $old ): array { return []; }
}
PHP
        );
        $auditor = new Dead_Code_Auditor( $this->temp_dir, $this->temp_dir );
        $auditor->scan();
        $results = $auditor->classify();
        $this->assertArrayNotHasKey( 'Example\My_Widget::widget', $results['dead_methods'] );
        $this->assertArrayNotHasKey( 'Example\My_Widget::update', $results['dead_methods'] );
    }

    public function test_constructor_promoted_properties_are_collected_and_audited(): void {
        file_put_contents(
            $this->temp_dir . '/src/php/PromotedSample.php',
            <<<'PHP'
<?php
namespace Example;
class Service {
    public function __construct(
        private string $unused_dep,
        private string $used_dep
    ) {}
    public function get_dep(): string {
        return $this->used_dep;
    }
}
PHP
        );
        $auditor = new Dead_Code_Auditor( $this->temp_dir, $this->temp_dir );
        $auditor->scan();
        $results = $auditor->classify();
        $this->assertArrayHasKey( 'Example\Service::$unused_dep', $auditor->declared_properties );
        $this->assertArrayHasKey( 'Example\Service::$unused_dep', $results['dead_props'] );
        $this->assertArrayNotHasKey( 'Example\Service::$used_dep', $results['dead_props'] );
    }

    public function test_check_only_cli_reports_exit_codes_without_creating_a_report(): void {
        file_put_contents( $this->temp_dir . '/src/php/LiveSymbol.php', '<?php class LiveSymbol { public function run(): void {} } (new LiveSymbol())->run();' );
        $script = dirname( __DIR__ ) . '/Tools/audit_dead_code.php';
        $report = $this->temp_dir . '/report.md';
        $command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script )
            . ' --check-only --ignore-stale --plugin-root=' . escapeshellarg( $this->temp_dir )
            . ' --project-root=' . escapeshellarg( $this->temp_dir )
            . ' --output=' . escapeshellarg( $report ) . ' 2>&1';

        $output = [];
        exec( $command, $output, $status );
        $this->assertSame( 0, $status, implode( "\n", $output ) );
        $this->assertFileDoesNotExist( $report );

        file_put_contents( $this->temp_dir . '/src/php/NewSymbol.php', '<?php class NewSymbol { public function unreviewed(): void {} }' );
        $output = [];
        exec( $command, $output, $status );
        $this->assertSame( 1, $status );
        $this->assertStringContainsString( 'UNHANDLED: NewSymbol::unreviewed', implode( "\n", $output ) );
        $this->assertFileDoesNotExist( $report );
    }

    public function test_production_read_only_check_only_passes_cleanly(): void {
        $plugin_root = dirname( __DIR__, 3 );
        $project_root = dirname( $plugin_root, 3 );
        $script = dirname( __DIR__ ) . '/Tools/audit_dead_code.php';
        $command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script )
            . ' --check-only --plugin-root=' . escapeshellarg( $plugin_root )
            . ' --project-root=' . escapeshellarg( $project_root ) . ' 2>&1';

        $output = [];
        exec( $command, $output, $status );
        $this->assertSame( 0, $status, 'audit_dead_code.php --check-only failed: ' . implode( "\n", $output ) );
        $this->assertStringContainsString( '0 unhandled, 0 stale decisions', implode( "\n", $output ) );
    }

    public function test_retained_decisions_have_grounded_evidence_not_generic_reasons(): void {
        $generic = [
            'Public domain entity accessor, mutator, invariant check, or value object operation.',
            'Data transfer object, view model representation, or HTTP request/response contract property.',
            'Application service operation, validator check, or infrastructure routing helper.',
            'Port contract method or gateway/repository adapter implementation.',
        ];
        $allowed_evidence = [
            Dead_Code_Decisions::EVIDENCE_VERIFIED_RUNTIME_CONTRACT,
            Dead_Code_Decisions::EVIDENCE_UNVERIFIED_DOMAIN_API,
            Dead_Code_Decisions::EVIDENCE_VERIFIED_PORT_CONTRACT,
            Dead_Code_Decisions::EVIDENCE_VERIFIED_VIEW_MODEL,
            Dead_Code_Decisions::EVIDENCE_NAMED_TEST_CONSUMER,
            Dead_Code_Decisions::EVIDENCE_ASSUMED_PUBLIC_API,
            Dead_Code_Decisions::EVIDENCE_BOUNDARY_TEST_SEAM,
        ];

        foreach ( Dead_Code_Decisions::all() as $symbol => $decision ) {
            if ( 'REMOVED' === $decision['disposition'] ) {
                $this->assertSame( Dead_Code_Decisions::EVIDENCE_REMOVED, $decision['evidence'], $symbol );
                continue;
            }
            $this->assertContains( $decision['evidence'], $allowed_evidence, $symbol );
            $this->assertNotContains( $decision['reason'], $generic, $symbol );
            $this->assertGreaterThan( 40, strlen( $decision['reason'] ), $symbol );
        }

        $groups = Dead_Code_Decisions::retained_groups();
        $this->assertNotEmpty( $groups );
        foreach ( $groups as $class => $group ) {
            $this->assertNotEmpty( $group['members'], $class );
            $this->assertContains( $group['evidence'], $allowed_evidence, $class );
        }
    }

    public function test_missing_or_empty_src_php_fails_hard(): void {
        $script = dirname( __DIR__ ) . '/Tools/audit_dead_code.php';
        $empty_root = $this->temp_dir . '/empty_root';
        mkdir( $empty_root, 0777, true );

        // 1. Missing src/php directory
        $command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script )
            . ' --check-only --ignore-stale --plugin-root=' . escapeshellarg( $empty_root )
            . ' --project-root=' . escapeshellarg( $empty_root ) . ' 2>&1';
        $output = [];
        exec( $command, $output, $status );
        $this->assertSame( 1, $status, 'Expected exit code 1 when src/php is missing.' );
        $this->assertStringContainsString( 'Source directory does not exist', implode( "\n", $output ) );

        // 2. Empty src/php directory (0 symbols declared)
        mkdir( $empty_root . '/src/php', 0777, true );
        $output = [];
        exec( $command, $output, $status );
        $this->assertSame( 1, $status, 'Expected exit code 1 when src/php is empty.' );
        $text = implode( "\n", $output );
        $this->assertStringContainsString( 'No PHP source files found in', $text );
        $this->assertStringNotContainsString( 'Stack trace', $text );
        $this->assertStringNotContainsString( 'Fatal error', $text );
    }
}
