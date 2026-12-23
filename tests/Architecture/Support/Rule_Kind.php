<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Architecture\Support;

use PHPUnit\Framework\Attributes\Test;

/**
 * The kind of fact a Layer_Rule evaluates. Each kind reads one fact list from Source_File
 * and interprets the rule arguments as described below.
 */
#[Test]
enum Rule_Kind: string {
    /** Arguments: name patterns matched against resolved `use` imports (class, function and const). */
    case FORBIDDEN_NAMESPACE_IMPORT = 'forbidden_namespace_import';

    /**
     * Arguments: name patterns matched against resolved function call names. A call matches when the
     * pattern matches either its namespace-resolved name (e.g. `Racketmanager\get_league`) or its
     * global fallback name (e.g. `sanitize_text_field` for an unqualified call inside a namespace).
     */
    case FORBIDDEN_FUNCTION_CALL = 'forbidden_function_call';
    /**
     * Arguments: function-name patterns to count. Uses the rule's `threshold` (violation when count is greater)
     * and `excluded_names` (not counted). One weighted violation per class.
     */
    case MAX_FUNCTION_CALLS_PER_CLASS = 'max_function_calls_per_class';

    /**
     * No arguments: interfaces declared under a `/Ports/` directory with more methods than the rule's
     * `threshold`. One violation per interface, weighted by its method count.
     */
    case MAX_PORT_METHODS = 'max_port_methods';

    /** Arguments: variable names (without `$`) used in `global $x;` statements or `$GLOBALS['x']`. */
    case FORBIDDEN_GLOBAL = 'forbidden_global';

    /** Arguments: variable names (without `$`), e.g. `wpdb`, `_POST`, `_GET`. */
    case FORBIDDEN_VARIABLE = 'forbidden_variable';

    /**
     * Arguments: either a list of class patterns, or `['classes' => [...], 'methods' => [...]]`
     * where both lists are patterns; an omitted `methods` list matches any method.
     */
    case FORBIDDEN_STATIC_CALL = 'forbidden_static_call';

    /** Arguments: class patterns matched against `new` targets. */
    case FORBIDDEN_NEW = 'forbidden_new';

    /**
     * Arguments: class patterns matched against every resolved class reference (imports, `new`,
     * static calls, `::class`/constants, `instanceof`, extends/implements, type declarations, catch).
     * Alternatively `['classes' => [...], 'contexts' => [...]]` restricts the match to the listed
     * reference contexts (`import`, `new`, `static`, `instanceof`, `extends`, `implements`, `type`,
     * `catch`, `trait_use`); an omitted `contexts` list matches every context.
     */
    case FORBIDDEN_CLASS_REFERENCE = 'forbidden_class_reference';

    /**
     * Arguments: class patterns, as for FORBIDDEN_CLASS_REFERENCE, but reported once per distinct class
     * a file references (first occurrence wins). Use it for layer-inversion rules: the violation is
     * "this file depends on that class", however the dependency is spelled (`use`, fully-qualified
     * `new`, type hint, static call, `instanceof`).
     */
    case FORBIDDEN_DEPENDENCY = 'forbidden_dependency';

    /** No arguments: the file must start with `declare(strict_types=1)`. */
    case REQUIRE_STRICT_TYPES = 'require_strict_types';

    /** Arguments: type names (e.g. `object`, `stdClass`) forbidden on `__construct` parameters. */
    case FORBIDDEN_CONSTRUCTOR_PARAM_TYPE = 'forbidden_constructor_param_type';

    /**
     * Arguments: type names that `__construct` parameters may only declare as required: a parameter
     * whose leaf types match is a violation when it is nullable (`?T`, `T|null`, `null|T`) or has a
     * default value. Read from the AST, so multi-line signatures and promoted parameters are covered.
     */
    case FORBIDDEN_OPTIONAL_CONSTRUCTOR_PARAM_TYPE = 'forbidden_optional_constructor_param_type';

    /** Arguments: patterns matched against the literal parts of `include`/`require` targets. */
    case FORBIDDEN_INCLUDE = 'forbidden_include';

    /** No arguments: the file must parse without errors. */
    case NO_PARSE_ERRORS = 'no_parse_errors';

    /**
     * Arguments: class patterns matched against the `new` target of `$x ?? new Class` and
     * `$x ??= new Class`. Both spellings are reported with the detail `?? new Class`.
     */
    case FORBIDDEN_FALLBACK_NEW = 'forbidden_fallback_new';

    /**
     * No arguments (the rule scope does the work): every public property that can be written from
     * outside the class — declared or constructor-promoted — is a violation. `readonly` properties,
     * properties of a `readonly class`, `private(set)` / `protected(set)` properties and `static`
     * properties are exempt. Detail: `Class::$property` (short class name).
     */
    case FORBIDDEN_PUBLIC_MUTABLE_PROPERTY = 'forbidden_public_mutable_property';

    /**
     * Arguments: `['receivers' => [...], 'methods' => [...]]`, both pattern lists matched against the
     * rendered receiver (e.g. `$c`, `$this->container`, `*->container`) and the method name of an
     * instance method call whose first argument is a string literal. An omitted or empty list matches
     * anything. Detail: `$c->set('league_service')`.
     */
    case FORBIDDEN_LITERAL_CONTAINER_KEY = 'forbidden_literal_container_key';

    /** Arguments: lower-case string literal values (e.g. `share`) that must not appear (case-insensitive; array keys/dims ignored). Detail: `'share'`. */
    case FORBIDDEN_STRING_LITERAL = 'forbidden_string_literal';

    /**
     * Arguments: variable names (without `$`) that every file in scope must use at least once, e.g.
     * `vm` for templates. One violation per missing variable, reported at line 1 as `missing $vm`.
     */
    case REQUIRE_VARIABLE = 'require_variable';

    /**
     * Arguments: optional `['allowed' => [...]]` (or a list of allowed `Class::method` names/patterns).
     * `@internal ... for test isolation`, or "(primarily for testing)"), or (b) structurally clearing singleton /
     * container state (a static property named `instance`/`container`, set to null/false/[] or unset).
     * Other static-state invalidation (cache flushes, lazy init) is business code and is not flagged.
     * Allowlisted `Class::method` entries are exempt; their health is checked by Test_Seam_Allowlist.
     */
    case FORBIDDEN_METHOD_DECLARATION = 'forbidden_method_declarations';

    /**
     * Arguments: optional `['allow' => [...]]` (or a list of allowed function names).
     * Forbids bare function calls that cannot be resolved against PHP internal functions,
     * WordPress core stubs, plugin-declared functions or an explicit allowlist.
     */
    case UNRESOLVED_FUNCTION_CALL = 'unresolved_function_call';

    /**
     * Arguments: optional variable names (without `$`) to forbid writes to. An empty list forbids all writes.
     * Flags assignments, compound assignments and unset() whose target is rooted in `$GLOBALS[...]`.
     * Detail: `$GLOBALS['league'] =`.
     */
    case FORBIDDEN_GLOBALS_WRITE = 'forbidden_globals_write';

    /**
     * Arguments: optional `['allow' => [...]]` (or a list of allowed root variable names, without `$`).
     * Flags `??` and `??=` expressions whose right operand is rooted in a variable not on the allow list.
     * Detail: `?? $vars['x']` or `?? $league`.
     */
    case FORBIDDEN_COALESCE_FALLBACK = 'forbidden_coalesce_fallback';

    /**
     * Arguments: method-name patterns matched against instance method calls (`$x->name()`, `$x?->name()`),
     * whatever the receiver. Declarations of a method with the same name are not flagged.
     * Detail: `->send_result_notification()`.
     */
    case FORBIDDEN_METHOD_CALL = 'forbidden_method_call';

    /**
     * No arguments (the rule scope does the work): flags every read of the current time — `new DateTime*()`
     * with no argument or a relative string, `time()`, `current_time()`, `date`/`gmdate` without a timestamp
     * and `strtotime` with no base and a relative or empty string. Detail: `new DateTime()`, `gmdate()`.
     */
    case CLOCK_READ = 'clock_read';
}
