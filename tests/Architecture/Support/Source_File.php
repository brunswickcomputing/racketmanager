<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Architecture\Support;

/**
 * Facts extracted from one PHP file by Source_Scanner. All names are fully qualified without a
 * leading backslash. Every fact carries the 1-based line where it occurs.
 *
 * @phpstan-type Import           array{name: string, kind: string, line: int}
 * @phpstan-type Function_Call    array{name: string, fallback: ?string, line: int, class?: ?string}
 * @phpstan-type Global_Access    array{name: string, via: string, line: int}
 * @phpstan-type Variable_Use     array{name: string, line: int}
 * @phpstan-type New_Target       array{class: string, line: int}
 * @phpstan-type Static_Call      array{class: string, method: ?string, line: int}
 * @phpstan-type Class_Reference  array{class: string, context: string, line: int}
 * @phpstan-type Constructor_Param array{class: ?string, param: string, type: ?string, types: array<int,string>, nullable: bool, defaulted: bool, line: int}
 * @phpstan-type Include_Target   array{kind: string, target: string, line: int}
 * @phpstan-type Fallback_New     array{class: string, op: string, line: int}
 * @phpstan-type Public_Property  array{class: ?string, name: string, readonly: bool, static: bool, restricted_set: bool, promoted: bool, line: int}
 * @phpstan-type Literal_Key_Call array{receiver: string, method: string, key: string, line: int}
 * @phpstan-type Declared_Method  array{class: ?string, name: string, visibility: string, static: bool, docblock: ?string, resets_static_state: bool, has_test_docblock: bool, line: int}
 * @phpstan-type Global_Write     array{name: string, line: int}
 * @phpstan-type Coalesce_Fallback array{root_variable: string, expr: string, op: string, line: int}
 * @phpstan-type Clock_Read       array{detail: string, line: int}
 * @phpstan-type Method_Call      array{receiver: string, method: string, line: int}
 */
final readonly class Source_File {
    /**
     * @param string                        $path               Plugin-root-relative path with forward slashes.
     * @param ?string                       $namespace          First namespace declared in the file, if any.
     * @param bool                          $strict_types       Whether `declare(strict_types=1)` is present.
     * @param ?string                       $parse_error        php-parser error message, if the file failed to parse.
     * @param array<int,Import>             $imports            `use` imports (kind: class|function|const).
     * @param array<int,Function_Call>      $function_calls     Function calls by name (not method calls). `name` is the
     *                                                          namespace-resolved name; `fallback` is the global name an
     *                                                          unqualified call inside a namespace would fall back to.
     * @param array<int,Global_Access>      $globals            `global $x;` statements (via=global) and `$GLOBALS['x']` (via=GLOBALS).
     * @param array<int,Variable_Use>       $variables          Every named variable read or written (excluding `$this`).
     * @param array<int,New_Target>         $new_targets        `new Class` targets with a static class name.
     * @param array<int,Static_Call>        $static_calls       `Class::method()` calls with a static class name.
     * @param array<int,Static_Call>        $dynamic_static_calls `$var::method()` calls with no static class name (class is `{expr}`).
     * @param array<int,Class_Reference>    $class_references   Every static class reference (import, new, static, instanceof, type …).
     * @param array<int,Constructor_Param>  $constructor_params Parameters of every `__construct`, with resolved leaf type names.
     * @param array<int,Include_Target>     $includes           include/require expressions with their literal path fragments.
     * @param array<int,string>             $declared_functions Fully qualified names of functions declared in the file.
     * @param array<int,string>             $declared_classes   Fully qualified names of classes/interfaces/traits/enums declared.
     * @param array<int,string>             $declared_interfaces Fully qualified names of interfaces declared in the file.
     * @param array<int,Fallback_New>       $fallback_news      `$x ?? new Class` / `$x ??= new Class` where the right-hand operand is a
     *                                                          `new` with a static class name. `op` is `??` or `??=`.
     * @param array<int,Public_Property>    $public_properties  Public properties (declared or constructor-promoted) of every class-like
     *                                                          in the file. `readonly` also covers `readonly class`; `restricted_set`
     *                                                          marks `private(set)` / `protected(set)` asymmetric visibility.
     * @param array<int,Literal_Key_Call>   $literal_key_method_calls Instance method calls whose first argument is a string literal,
     *                                                          e.g. `$c->get('league_service')`. `receiver` is the rendered receiver
     *                                                          expression (`$c`, `$this->container`, `$this->plugin->container`, …).
     * @param array<int,Declared_Method>    $declared_methods   Methods declared in class-likes within the file.
     * @param array<int,Global_Write>       $globals_writes     Assignments, compound assignments and unset() whose target is `$GLOBALS[...]`.
     * @param array<int,Coalesce_Fallback>  $coalesce_fallbacks Fallback expressions on `??` or `??=` rooted in a variable.
     * @param array<int,Method_Call>        $method_calls       Every instance method call (including nullsafe) with a static method name.
     * @param array<int,Clock_Read>         $clock_reads        Reads of the current time: argument-less or relative `new DateTime*`, `time()`,
     *                                                          `current_time()`, `date`/`gmdate` without timestamp, relative `strtotime`.
     */
    public function __construct(
        public string $path,
        // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.namespaceFound -- Named argument used by Source_Scanner.
        public ?string $namespace = null,
        public bool $strict_types = false,
        public ?string $parse_error = null,
        public array $imports = [],
        public array $function_calls = [],
        public array $globals = [],
        public array $variables = [],
        public array $new_targets = [],
        public array $static_calls = [],
        public array $dynamic_static_calls = [],
        public array $class_references = [],
        public array $constructor_params = [],
        public array $includes = [],
        public array $declared_functions = [],
        public array $declared_classes = [],
        public array $declared_interfaces = [],
        public array $fallback_news = [],
        public array $public_properties = [],
        public array $literal_key_method_calls = [],
        public array $string_literals = [],
        public array $declared_methods = [],
        public array $globals_writes = [],
        public array $coalesce_fallbacks = [],
        public array $method_calls = [],
        public array $clock_reads = [],
    ) {
    }

    public function has_parse_error(): bool {
        return null !== $this->parse_error;
    }

    /**
     * @return array<int,string>
     */
    public function function_call_names(): array {
        return array_values( array_unique( array_column( $this->function_calls, 'name' ) ) );
    }

    /**
     * @return array<int,string>
     */
    public function import_names(): array {
        return array_values( array_unique( array_column( $this->imports, 'name' ) ) );
    }

    /**
     * @return array<int,string>
     */
    public function variable_names(): array {
        return array_values( array_unique( array_column( $this->variables, 'name' ) ) );
    }

    /**
     * @return array<int,string>
     */
    public function globals_write_names(): array {
        return array_values( array_unique( array_column( $this->globals_writes, 'name' ) ) );
    }
}
