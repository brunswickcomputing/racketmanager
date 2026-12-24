<?php
declare( strict_types=1 );
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions -- CLI tool: plain-text/Markdown output to terminal or file, not an HTML context.

namespace Racketmanager\Tests\Architecture\Tools;

require dirname( __DIR__, 3 ) . '/vendor/autoload.php';

use Racketmanager\Tests\Architecture\Support\Dead_Code_Auditor;
use Racketmanager\Tests\Architecture\Support\Dead_Code_Decisions;

/**
 * Whole-Tree Static Dead-Code & Test-Only Symbol Audit CLI Tool.
 *
 * Supports options:
 *   --output=<path>   Write markdown report to specified path (default: .junie/plans/step-5-dead-code-audit-report.md)
 *   --stdout          Output markdown report to stdout instead of file
 *   --check-only      Check all candidates and stale decisions without writing a report
 *   --plugin-root=... Scan a fixture plugin root instead (for auditor tests)
 *   --project-root=... Override the theme project root (for auditor tests)
 */

$options = getopt( '', [ 'output:', 'stdout', 'check-only', 'plugin-root:', 'project-root:', 'ignore-stale' ] );

$plugin_root  = $options['plugin-root'] ?? dirname( __DIR__, 3 );
$project_root = $options['project-root'] ?? dirname( $plugin_root, 3 );

$output_path  = $options['output'] ?? ( $project_root . '/.junie/plans/step-5-dead-code-audit-report.md' );
$is_stdout    = isset( $options['stdout'] );
$check_only   = isset( $options['check-only'] );
$ignore_stale = isset( $options['ignore-stale'] );

$src_dir = $plugin_root . '/src/php';
if ( ! is_dir( $src_dir ) ) {
    fwrite( STDERR, "Error: Source directory does not exist: {$src_dir}\n" );
    exit( 1 );
}

$start_time = microtime( true );
if ( ! $is_stdout && ! $check_only ) {
    echo "Starting whole-tree dead-code and symbol audit...\n";
}

$auditor = new Dead_Code_Auditor( $plugin_root, $project_root );
try {
    $auditor->scan();
} catch ( \RuntimeException $e ) {
    fwrite( STDERR, 'Error: ' . $e->getMessage() . "\n" );
    exit( 1 );
}

$declared = array_merge( $auditor->declared_methods, $auditor->declared_properties, $auditor->declared_constants );
if ( empty( $declared ) ) {
    fwrite( STDERR, "Error: Zero symbols scanned in {$src_dir}\n" );
    exit( 1 );
}

$results = $auditor->classify();
$decisions = Dead_Code_Decisions::all();

$dead_methods      = $results['dead_methods'];
$test_only_methods = $results['test_only_methods'];
$dead_props        = $results['dead_props'];
$test_only_props   = $results['test_only_props'];
$dead_consts       = $results['dead_consts'];
$test_only_consts  = $results['test_only_consts'];

// Every dead AND test-only candidate is subject to the same decision check.
$groups = [
    'Fully unreferenced methods' => $dead_methods,
    'Test-only methods'        => $test_only_methods,
    'Fully unreferenced properties' => $dead_props,
    'Test-only properties'     => $test_only_props,
    'Fully unreferenced constants' => $dead_consts,
    'Test-only constants'      => $test_only_consts,
];
$candidates = array_merge( ...array_values( $groups ) );
$validation = Dead_Code_Decisions::validate( $candidates, $declared, $decisions );

if ( $check_only ) {
    foreach ( $validation as $kind => $symbols ) {
        if ( 'stale' === $kind && $ignore_stale ) {
            continue;
        }
        foreach ( $symbols as $symbol ) {
            fwrite( STDERR, strtoupper( $kind ) . ': ' . $symbol . "\n" );
        }
    }
    $stale_count = $ignore_stale ? 0 : count( $validation['stale'] );
    printf( "Audit check: %d candidates, %d unhandled, %d stale decisions.\n", count( $candidates ), count( $validation['unhandled'] ), $stale_count );
    exit( $validation['unhandled'] || $stale_count ? 1 : 0 );
}

// Build report
$md  = "# Step 5: Whole-Tree Dead-Code and Symbol Audit Report\n\n";
$md .= "**Tool:** `tests/Architecture/Tools/audit_dead_code.php`  \n";
$md .= "**Target:** All PHP classes, traits, and interfaces across `src/php/`  \n\n";

$md .= "## 1. Executive Summary\n\n";
$md .= "| Symbol Category | Total Scanned | Production / Dynamic Alive | Test-Only Candidates | Fully Unreferenced |\n";
$md .= "|---|---:|---:|---:|---:|\n";
$md .= sprintf(
    "| **Methods** | %d | %d | %d | %d |\n",
    count( $auditor->declared_methods ),
    $results['alive_methods_count'],
    count( $test_only_methods ),
    count( $dead_methods )
);
$md .= sprintf(
    "| **Properties** | %d | %d | %d | %d |\n",
    count( $auditor->declared_properties ),
    $results['alive_props_count'],
    count( $test_only_props ),
    count( $dead_props )
);
$md .= sprintf(
    "| **Constants** | %d | %d | %d | %d |\n\n",
    count( $auditor->declared_constants ),
    $results['alive_consts_count'],
    count( $test_only_consts ),
    count( $dead_consts )
);
$md .= sprintf( "**Decision check:** %d candidates; %d unhandled; %d stale decisions.\n\n", count( $candidates ), count( $validation['unhandled'] ), count( $validation['stale'] ) );

$md .= "## 2. Methodology & Dynamic Entry Point Resolution\n\n";
$md .= "The audit parses the Abstract Syntax Tree (AST) of every source file in `src/php/` via `PhpParser`.\n";
$md .= "References are categorized into two distinct buckets:\n";
$md .= "- **Production References:** `src/php/`, `templates/`, `racketmanager.php`, and `wp-content/themes/`.\n";
$md .= "- **Test References:** `tests/Unit/`, `tests/Integration/`, `tests/Architecture/`.\n\n";
$md .= "Dynamic contract and entry-point handling includes:\n";
$md .= "1. **Callbacks:** Targeted two-item variable/class/string callables, `Shortcode_Registrar::SHORTCODE_DEFINITIONS`, `Plugin_Bootstrap::APP_HOOKS` / task maps, and explicit `Class::method` strings.\n";
$md .= "2. **WordPress callbacks and overrides:** Standard WordPress lifecycle and controller method overrides (`WP_Widget`, `WP_REST_Controller`, `WP_List_Table`).\n";
$md .= "3. **Interfaces:** Parsed interface declarations and ancestry; implementations of uncalled project ports remain candidates. PHP runtime interface methods (e.g. `ArrayAccess`) are exempt only on implementing classes.\n";
$md .= "4. **Magic Methods:** PHP lifecycle methods (`__construct`, `__get`, `__set`, `__serialize`, `__unserialize`, etc.).\n";
$md .= "5. **Parse Error Enforcement:** The auditor throws a runtime exception and halts immediately if any source file fails to parse.\n\n";

$md .= "## 3. Candidate dispositions\n\n";
$md .= "Decisions are recorded in `tests/Architecture/Support/Dead_Code_Decisions.php`, grouped by class.\n";
$md .= "Every candidate is still ratcheted individually. `evidence` is one of:\n";
$md .= "- **VERIFIED_RUNTIME_CONTRACT** — in-repo production wiring the auditor cannot see as a typed call (e.g. Draw_Action_Dispatcher method-name maps).\n";
$md .= "- **UNVERIFIED_DOMAIN_API** — entity/VO/enum public API; production typically writes through hydration DTOs.\n";
$md .= "- **VERIFIED_PORT_CONTRACT** — interface + implementation required by PHP ports.\n";
$md .= "- **VERIFIED_VIEW_MODEL** — DTO / view-model / request-object fields.\n";
$md .= "- **NAMED_TEST_CONSUMER** — only proven callers are named tests; the reason states removal risk.\n";
$md .= "- **ASSUMED_PUBLIC_API** — possible external theme/shortcode consumer, **not** proven in-repo.\n";
$md .= "- **BOUNDARY_TEST_SEAM** — allowlisted `@internal` bootstrap/infrastructure seams only.\n\n";
$md .= "UNHANDLED entries require investigation; they are not presumed safe to keep or remove.\n\n";

$evidence_counts = [];
foreach ( $candidates as $symbol => $_info ) {
    $ev = $decisions[ $symbol ]['evidence'] ?? 'UNREVIEWED';
    $evidence_counts[ $ev ] = ( $evidence_counts[ $ev ] ?? 0 ) + 1;
}
ksort( $evidence_counts );
$md .= "### Evidence summary (current candidates)\n\n";
$md .= "| Evidence | Count |\n|---|---:|\n";
foreach ( $evidence_counts as $ev => $count ) {
    $md .= sprintf( "| `%s` | %d |\n", $ev, $count );
}
$md .= "\n";

foreach ( $groups as $label => $items ) {
    ksort( $items );
    $md .= sprintf( "### %s (%d)\n\n", $label, count( $items ) );
    if ( ! $items ) {
        $md .= "_None._\n\n";
        continue;
    }

    $by_class = [];
    foreach ( $items as $symbol => $info ) {
        $class = explode( '::', $symbol, 2 )[0];
        $by_class[ $class ][ $symbol ] = $info;
    }
    ksort( $by_class );

    foreach ( $by_class as $class => $class_items ) {
        $first_symbol = array_key_first( $class_items );
        $decision     = $decisions[ $first_symbol ] ?? [
            'disposition' => 'UNHANDLED',
            'category'    => 'UNREVIEWED',
            'evidence'    => 'UNREVIEWED',
            'reason'      => 'Needs evidence-based review before removal or retention.',
        ];
        $md .= sprintf(
            "#### `%s` (%d)\n\n**Category:** `%s`  \n**Evidence:** `%s`  \n**Disposition:** `%s`  \n\n%s\n\n",
            $class,
            count( $class_items ),
            $decision['category'],
            $decision['evidence'] ?? 'UNREVIEWED',
            $decision['disposition'],
            str_replace( '|', '\\|', $decision['reason'] )
        );
        $md .= "| Symbol | Location | Prod refs | Test refs |\n";
        $md .= "|---|---|---:|---:|\n";
        foreach ( $class_items as $symbol => $info ) {
            $member   = explode( '::', $symbol, 2 )[1] ?? $symbol;
            $location = str_replace( $plugin_root . '/', '', $info['file'] ) . ':' . $info['line'];
            $md .= sprintf( "| `%s` | `%s` | %d | %d |\n", $member, $location, $info['prod_refs'], $info['test_refs'] );
        }
        $md .= "\n";
    }
}
$md .= "### Previously removed symbols\n\n";
foreach ( $decisions as $symbol => $decision ) {
    if ( 'REMOVED' === $decision['disposition'] ) {
        $md .= sprintf( "- `%s`: %s\n", $symbol, $decision['reason'] );
    }
}
$md .= "\n";
if ( $validation['stale'] ) {
    $md .= "### Stale decisions\n\n";
    foreach ( $validation['stale'] as $symbol ) {
        $md .= "- `{$symbol}`\n";
    }
    $md .= "\n";
}

$md .= "## 4. Limitations of Approximate Static Analysis\n\n";
$md .= "Approximate static analysis via AST traversal has documented characteristics:\n";
$md .= "- **Loose Name Collision (Upper Bound):** Matching calls by method name (`->method()`) without whole-tree type-inference is conservative and may consider a method referenced if an unrelated class shares the name.\n";
$md .= "- **Dynamic WordPress Hooks:** Variable-name hook registrations or callbacks passed via variables cannot be resolved without runtime hooks. Config maps such as Draw_Action_Dispatcher `handler => array(method => ...)` are **not** treated as callables; those are recorded as VERIFIED_RUNTIME_CONTRACT when inspected by hand.\n";
$md .= "- **External themes and consumers:** Templates outside this repository are not scanned; zero references is not proof that a public API can be removed. Those retentions are tagged **ASSUMED_PUBLIC_API**, not verified runtime contracts.\n";
$md .= "- **Project interface implementations:** An uncalled port and its implementations are both candidates; they are tagged VERIFIED_PORT_CONTRACT when PHP still requires the method, even if no production caller was found.\n";
$md .= "- **Domain hydration:** Production often assigns entity state through DTOs/repositories, so public getters/setters look test-only. Those are UNVERIFIED_DOMAIN_API with an explicit limitation, not proof of a controller caller.\n";
$md .= "- **Named test consumers:** Application/service methods with only test callers keep a named PHPUnit class and a removal-risk sentence. That is not a production consumer.\n";
$md .= "- **Private members:** Calls on `\$this` or an explicit class count for that owner; private calls on a differently named object of the same type cannot be typed without further inference.\n";
$md .= "- **Class-level grouping:** Members of one class share one rationale. That is disclosed here; it is not per-member proof.\n\n";
$md .= "## 5. Outstanding review\n\n";
$md .= sprintf( "%d unhandled candidates need a concrete external registration/consumer or removal with tests before CI can enforce `--check-only`.\n", count( $validation['unhandled'] ) );
$md .= "ASSUMED_PUBLIC_API and NAMED_TEST_CONSUMER rows are still ratcheted but are **not** verified production callers; they remain open to a later deletion pass.\n";

if ( $is_stdout ) {
    echo $md;
} else {
    file_put_contents( $output_path, $md );
    $elapsed = round( microtime( true ) - $start_time, 2 );
    printf(
        "Audit completed in %.2fs. Report written to %s (Unhandled candidates: %d).\n",
        $elapsed,
        $output_path,
        count( $validation['unhandled'] )
    );
}

exit( 0 );
