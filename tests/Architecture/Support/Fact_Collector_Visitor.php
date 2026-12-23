<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Architecture\Support;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;
use PhpParser\Node\UnionType;
use PhpParser\Node\UseItem;
use PhpParser\NodeVisitorAbstract;
use PHPUnit\Framework\Attributes\Test;

/**
 * Collects the facts recorded in Source_File from an AST that has already been passed through
 * PhpParser\NodeVisitor\NameResolver (so class names are FullyQualified and unqualified function
 * calls inside a namespace carry a `namespacedName` attribute).
 *
 * @internal Used by Source_Scanner only.
 */
final class Fact_Collector_Visitor extends NodeVisitorAbstract {
    public ?string $namespace = null;
    public bool $strict_types = false;
    /** @var array<int,array{name: string, kind: string, line: int}> */
    public array $imports = [];
    /** @var array<int,array{name: string, fallback: ?string, line: int, class: ?string}> */
    public array $function_calls = [];
    /** @var array<int,array{name: string, via: string, line: int}> */
    public array $globals = [];
    /** @var array<int,array{name: string, line: int}> */
    public array $variables = [];
    /** @var array<int,array{class: string, line: int}> */
    public array $new_targets = [];
    /** @var array<int,array{class: string, method: ?string, line: int}> */
    public array $static_calls = [];
    /** @var array<int,array{class: string, method: ?string, line: int}> `$var::method()` calls with no static class name. */
    public array $dynamic_static_calls = [];
    /** @var array<int,array{class: string, context: string, line: int}> */
    public array $class_references = [];
    /** @var array<int,array{class: ?string, param: string, type: ?string, types: array<int,string>, nullable: bool, defaulted: bool, line: int}> */
    public array $constructor_params = [];
    /** @var array<int,array{kind: string, target: string, line: int}> */
    public array $includes = [];
    /** @var array<int,string> */
    public array $declared_functions = [];
    /** @var array<int,string> */
    public array $declared_classes = [];
    /** @var array<int,string> */
    public array $declared_interfaces = [];
    /** @var array<int,array{class: string, op: string, line: int}> */
    public array $fallback_news = [];
    /** @var array<int,array{class: ?string, name: string, readonly: bool, static: bool, restricted_set: bool, promoted: bool, line: int}> */
    public array $public_properties = [];
    /** @var array<int,array{receiver: string, method: string, key: string, line: int}> */
    public array $literal_key_method_calls = [];
    /** @var array<int,array{value: string, line: int, is_key: bool}> */
    public array $string_literals = [];
    /** @var array<int,true> Object ids of string nodes used as an array key or dimension. */
    private array $key_literal_ids = [];
    /** @var array<int,array{receiver: string, method: string, line: int}> */
    public array $method_calls = [];
    /** @var array<int,array{class: ?string, name: string, visibility: string, static: bool, docblock: ?string, resets_static_state: bool, has_test_docblock: bool, line: int}> */
    public array $declared_methods = [];
    /** @var array<int,array{name: string, line: int}> */
    public array $globals_writes = [];
    /** @var array<int,array{root_variable: string, expr: string, op: string, line: int}> */
    public array $coalesce_fallbacks = [];
    /** @var array<int,array{detail: string, line: int}> */
    public array $clock_reads = [];

    /** @var array<int,?string> Stack of enclosing class-like names (null for anonymous classes). */
    private array $class_stack = [];
    /** @var array<int,bool> Stack parallel to $class_stack: whether the enclosing class is declared `readonly`. */
    private array $readonly_class_stack = [];

    public function enterNode( Node $node ): null {
        if ( $node instanceof Expr\ArrayDimFetch && $node->dim instanceof Scalar\String_ ) {
            $this->key_literal_ids[ spl_object_id( $node->dim ) ] = true;
        } elseif ( $node instanceof Node\ArrayItem && $node->key instanceof Scalar\String_ ) {
            $this->key_literal_ids[ spl_object_id( $node->key ) ] = true;
        }
        match ( true ) {
            $node instanceof Stmt\Namespace_    => $this->enter_namespace( $node ),
            $node instanceof Stmt\Declare_      => $this->enter_declare( $node ),
            $node instanceof Stmt\Use_          => $this->enter_use( $node->uses, $node->type, null ),
            $node instanceof Stmt\GroupUse      => $this->enter_use( $node->uses, $node->type, $node->prefix ),
            $node instanceof Stmt\Global_       => $this->enter_global( $node ),
            $node instanceof Stmt\Function_     => $this->enter_function( $node ),
            $node instanceof Stmt\ClassLike     => $this->enter_class_like( $node ),
            $node instanceof Stmt\TraitUse      => $this->add_class_references( $node->traits, 'trait_use' ),
            $node instanceof Stmt\Catch_        => $this->add_class_references( $node->types, 'catch' ),
            $node instanceof Stmt\ClassMethod   => $this->enter_class_method( $node ),
            $node instanceof Expr\FuncCall      => $this->enter_func_call( $node ),
            $node instanceof Expr\Variable      => $this->enter_variable( $node ),
            $node instanceof Expr\ArrayDimFetch => $this->enter_array_dim_fetch( $node ),
            $node instanceof Expr\Assign,
            $node instanceof Expr\AssignRef,
            $node instanceof Expr\AssignOp      => $this->enter_assign( $node ),
            $node instanceof Expr\PreInc,
            $node instanceof Expr\PostInc,
            $node instanceof Expr\PreDec,
            $node instanceof Expr\PostDec       => $this->enter_globals_write( $node->var ),
            $node instanceof Stmt\Unset_        => $this->enter_unset( $node ),
            $node instanceof Expr\New_          => $this->enter_new( $node ),
            $node instanceof Expr\StaticCall    => $this->enter_static_call( $node ),
            $node instanceof Expr\ClassConstFetch,
            $node instanceof Expr\StaticPropertyFetch => $this->add_class_reference_if_name( $node->class, 'static' ),
            $node instanceof Expr\Instanceof_   => $this->add_class_reference_if_name( $node->class, 'instanceof' ),
            $node instanceof Scalar\String_     => $this->string_literals[] = [
                'value'  => $node->value,
                'line'   => $node->getStartLine(),
                'is_key' => isset( $this->key_literal_ids[ spl_object_id( $node ) ] ),
            ],
            $node instanceof Expr\Include_      => $this->enter_include( $node ),
            $node instanceof Param              => $this->enter_param( $node ),
            $node instanceof Stmt\Property      => $this->enter_property( $node ),
            $node instanceof Expr\Closure,
            // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- php-parser API property name.
            $node instanceof Expr\ArrowFunction => $this->add_type_references( $node->returnType ),
            default                             => null,
        };

        return null;
    }

    /**
     * Facts that read a child node's class name are collected on leave: NameResolver resolves names
     * when it enters each node, so a parent's enterNode() still sees the child's unresolved name.
     */
    public function leaveNode( Node $node ): null {
        match ( true ) {
            $node instanceof Stmt\ClassLike         => $this->leave_class_like(),
            $node instanceof Expr\BinaryOp\Coalesce => $this->leave_binary_coalesce( $node ),
            $node instanceof Expr\AssignOp\Coalesce => $this->leave_coalesce( $node->expr, '??=', $node ),
            $node instanceof Expr\MethodCall,
            $node instanceof Expr\NullsafeMethodCall => $this->leave_method_call( $node ),
            default                                 => null,
        };

        return null;
    }

    private function leave_class_like(): void {
        array_pop( $this->class_stack );
        array_pop( $this->readonly_class_stack );
    }

    private function enter_namespace( Stmt\Namespace_ $node ): void {
        if ( null === $this->namespace && null !== $node->name ) {
            $this->namespace = $node->name->toString();
        }
    }

    private function enter_declare( Stmt\Declare_ $node ): void {
        foreach ( $node->declares as $declare ) {
            if ( 'strict_types' !== $declare->key->toString() ) {
                continue;
            }
            if ( $declare->value instanceof Scalar\Int_ && 1 === $declare->value->value ) {
                $this->strict_types = true;
            }
        }
    }

    /**
     * @param array<int,UseItem> $uses
     */
    private function enter_use( array $uses, int $type, ?Name $prefix ): void {
        foreach ( $uses as $use ) {
            $item_type = Stmt\Use_::TYPE_UNKNOWN !== $use->type ? $use->type : $type;
            $name      = null === $prefix ? $use->name->toString() : $prefix->toString() . '\\' . $use->name->toString();
            $kind      = match ( $item_type ) {
                Stmt\Use_::TYPE_FUNCTION => 'function',
                Stmt\Use_::TYPE_CONSTANT => 'const',
                default                  => 'class',
            };

            $this->imports[] = [ 'name' => $name, 'kind' => $kind, 'line' => $use->getStartLine() ];
            if ( 'class' === $kind ) {
                $this->class_references[] = [ 'class' => $name, 'context' => 'import', 'line' => $use->getStartLine() ];
            }
        }
    }

    private function enter_global( Stmt\Global_ $node ): void {
        foreach ( $node->vars as $var ) {
            if ( $var instanceof Expr\Variable && is_string( $var->name ) ) {
                $this->globals[] = [ 'name' => $var->name, 'via' => 'global', 'line' => $var->getStartLine() ];
            }
        }
    }

    private function enter_function( Stmt\Function_ $node ): void {
        // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- php-parser API property name.
        $resolved                   = $node->namespacedName ?? $node->name;
        $this->declared_functions[] = $resolved->toString();
        // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- php-parser API property name.
        $this->add_type_references( $node->returnType );
    }

    private function enter_class_like( Stmt\ClassLike $node ): void {
        $name = null;
        if ( null !== $node->name ) {
            // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- php-parser API property name.
            $resolved = $node->namespacedName ?? $node->name;
            $name     = $resolved->toString();

            $this->declared_classes[] = $name;
            if ( $node instanceof Stmt\Interface_ ) {
                $this->declared_interfaces[] = $name;
            }
        }
        $this->class_stack[]          = $name;
        $this->readonly_class_stack[] = $node instanceof Stmt\Class_ && $node->isReadonly();

        if ( $node instanceof Stmt\Class_ ) {
            if ( null !== $node->extends ) {
                $this->add_class_references( [ $node->extends ], 'extends' );
            }
            $this->add_class_references( $node->implements, 'implements' );
        } elseif ( $node instanceof Stmt\Interface_ ) {
            $this->add_class_references( $node->extends, 'extends' );
        } elseif ( $node instanceof Stmt\Enum_ ) {
            $this->add_class_references( $node->implements, 'implements' );
        }
    }

    private function enter_class_method( Stmt\ClassMethod $node ): void {
        // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- php-parser API property name.
        $this->add_type_references( $node->returnType );

        $class      = $this->current_class();
        $name       = $node->name->toString();
        $visibility = $node->isPublic() ? 'public' : ( $node->isProtected() ? 'protected' : 'private' );
        $is_static  = $node->isStatic();
        $docblock   = $node->getDocComment()?->getText();

        $has_test_docblock = null !== $docblock && self::docblock_declares_test_seam( $docblock );

        $resets_static_state = false;
        if ( null !== $node->stmts ) {
            $resets_static_state = self::resets_singleton_state( $node );
        }

        $this->declared_methods[] = [
            'class'               => $class,
            'name'                => $name,
            'visibility'          => $visibility,
            'static'              => $is_static,
            'docblock'            => $docblock,
            'resets_static_state' => $resets_static_state,
            'has_test_docblock'   => $has_test_docblock,
            'line'                => $node->getStartLine(),
        ];

        if ( '__construct' !== $node->name->toLowerString() ) {
            return;
        }

        foreach ( $node->params as $param ) {
            $param_name = $param->var instanceof Expr\Variable && is_string( $param->var->name ) ? $param->var->name : '?';

            $types = self::leaf_type_names( $param->type );

            $this->constructor_params[] = [
                'class'     => $class,
                'param'     => $param_name,
                'type'      => null === $param->type ? null : self::type_to_string( $param->type ),
                'types'     => $types,
                'nullable'  => $param->type instanceof NullableType || in_array( 'null', array_map( 'strtolower', $types ), true ),
                'defaulted' => null !== $param->default,
                'line'      => $param->getStartLine(),
            ];
        }
    }

    /**
     * A docblock declares a test seam only through an explicit, line-anchored marker:
     * parenthetical such as "(primarily for testing)". Incidental prose ("Used for testing the
     * connection") and e-mail addresses ("admin@test.example") never match.
     */
    #[Test]
    private static function docblock_declares_test_seam( string $docblock ): bool {
        return 1 === preg_match( '/^[ \t]*(?:\/\*\*)?[ \t]*\*?[ \t]*@test\b/mi', $docblock )
            || 1 === preg_match( '/^[ \t]*(?:\/\*\*)?[ \t]*\*?[ \t]*@internal\b[^\r\n]*\b(?:for\s+test(?:ing|s)?|test\s+(?:isolation|lifecycle|only))\b/mi', $docblock )
            || 1 === preg_match( '/\((?:primarily\s+)?for\s+(?:testing|tests?|test\s+isolation)(?:\s+only)?\)/i', $docblock );
    }

    /**
     * Structural detector for undocumented seams: the method clears singleton / container state
     * (a static property named `instance` or `container`, optionally with a prefix or suffix
     * such as `container_instance`) by assigning null/false/[] or unsetting it.
     *
     * Deliberately NOT detected: resets of other static state (caches, registries, memoised
     * lookups), because business code legitimately invalidates those. The detector only sees
     * property names, not types, and does not follow indirection (helper calls, reflection).
     */
    private static function resets_singleton_state( Node $node ): bool {
        if ( $node instanceof Expr\Assign && $node->var instanceof Expr\StaticPropertyFetch && self::is_singleton_property( $node->var ) ) {
            $expr = $node->expr;
            if ( $expr instanceof Expr\ConstFetch && in_array( $expr->name->toLowerString(), [ 'null', 'false' ], true ) ) {
                return true;
            }
            if ( $expr instanceof Expr\Array_ && [] === $expr->items ) {
                return true;
            }
        }
        if ( $node instanceof Stmt\Unset_ ) {
            foreach ( $node->vars as $var ) {
                if ( $var instanceof Expr\StaticPropertyFetch && self::is_singleton_property( $var ) ) {
                    return true;
                }
            }
        }
        if ( $node instanceof Expr\Closure || $node instanceof Expr\ArrowFunction || $node instanceof Stmt\ClassLike ) {
            return false;
        }
        foreach ( $node->getSubNodeNames() as $sub_name ) {
            $sub = $node->$sub_name;
            if ( is_array( $sub ) ) {
                foreach ( $sub as $item ) {
                    if ( $item instanceof Node && self::resets_singleton_state( $item ) ) {
                        return true;
                    }
                }
            } elseif ( $sub instanceof Node && self::resets_singleton_state( $sub ) ) {
                return true;
            }
        }
        return false;
    }

    private static function is_singleton_property( Expr\StaticPropertyFetch $fetch ): bool {
        return $fetch->name instanceof Node\Identifier
            && 1 === preg_match( '/(?:^|_)(?:instance|container)$/i', $fetch->name->toString() );
    }

    private function enter_param( Param $node ): void {
        $this->add_type_references( $node->type );

        if ( ! $node->isPromoted() || ! $node->isPublic() ) {
            return;
        }
        if ( ! $node->var instanceof Expr\Variable || ! is_string( $node->var->name ) ) {
            return;
        }

        $this->public_properties[] = [
            'class'          => $this->current_class(),
            'name'           => $node->var->name,
            'readonly'       => $node->isReadonly() || $this->in_readonly_class(),
            'static'         => false,
            'restricted_set' => $node->isPrivateSet() || $node->isProtectedSet(),
            'promoted'       => true,
            'line'           => $node->getStartLine(),
        ];
    }

    private function enter_property( Stmt\Property $node ): void {
        $this->add_type_references( $node->type );

        if ( ! $node->isPublic() ) {
            return;
        }

        foreach ( $node->props as $prop ) {
            $this->public_properties[] = [
                'class'          => $this->current_class(),
                'name'           => $prop->name->toString(),
                'readonly'       => $node->isReadonly() || $this->in_readonly_class(),
                'static'         => $node->isStatic(),
                'restricted_set' => $node->isPrivateSet() || $node->isProtectedSet(),
                'promoted'       => false,
                'line'           => $prop->getStartLine(),
            ];
        }
    }

    private function enter_func_call( Expr\FuncCall $node ): void {
        $name = $node->name;
        if ( ! $name instanceof Name ) {
            return;
        }

        $this->record_clock_function( $node, $name );

        if ( $name instanceof Name\FullyQualified ) {
            $this->function_calls[] = [ 'name' => $name->toString(), 'fallback' => null, 'line' => $node->getStartLine(), 'class' => $this->nearest_named_class() ];
            return;
        }

        $namespaced = $name->getAttribute( 'namespacedName' );
        if ( $namespaced instanceof Name ) {
            $this->function_calls[] = [
                'name'     => $namespaced->toString(),
                'fallback' => $name->isUnqualified() ? $name->toString() : null,
                'line'     => $node->getStartLine(),
                'class'    => $this->nearest_named_class(),
            ];
            return;
        }

        $this->function_calls[] = [ 'name' => $name->toString(), 'fallback' => null, 'line' => $node->getStartLine(), 'class' => $this->nearest_named_class() ];
    }

    private function enter_variable( Expr\Variable $node ): void {
        if ( is_string( $node->name ) && 'this' !== $node->name ) {
            $this->variables[] = [ 'name' => $node->name, 'line' => $node->getStartLine() ];
        }
    }

    private function enter_array_dim_fetch( Expr\ArrayDimFetch $node ): void {
        if ( $node->var instanceof Expr\Variable && 'GLOBALS' === $node->var->name && $node->dim instanceof Scalar\String_ ) {
            $this->globals[] = [ 'name' => $node->dim->value, 'via' => 'GLOBALS', 'line' => $node->getStartLine() ];
            $this->variables[] = [ 'name' => $node->dim->value, 'line' => $node->getStartLine() ];
        } elseif ( $node->var instanceof Expr\Variable && 'GLOBALS' === $node->var->name && null !== $node->dim ) {
            // Non-literal key: record the leading literal prefix (concat / interpolation) or `{expr}`.
            $this->globals[] = [ 'name' => self::dynamic_key_name( $node->dim ), 'via' => 'GLOBALS', 'line' => $node->getStartLine() ];
        }
    }

    private function record_clock_function( Expr\FuncCall $node, Name $name ): void {
        if ( str_contains( $name->toString(), '\\' ) ) {
            return;
        }
        $function = strtolower( $name->toString() );
        $args     = $node->args;
        foreach ( $args as $arg ) {
            if ( $arg instanceof Node\Arg && $arg->unpack ) {
                return;
            }
        }
        $reads = match ( $function ) {
            'time', 'current_time'                 => true,
            'date', 'gmdate'                       => self::is_null_literal( self::arg( $args, [ 'timestamp' ], 1 ) ) || null === self::arg( $args, [ 'timestamp' ], 1 ),
            'strtotime'                            => self::strtotime_reads_now( $args ),
            'date_create', 'date_create_immutable' => self::is_now_literal( self::arg( $args, [ 'datetime' ], 0 ) ),
            default                                => false,
        };
        if ( $reads ) {
            $this->clock_reads[] = [ 'detail' => $function . '()', 'line' => $node->getStartLine() ];
        }
    }

    /**
     * Resolves an argument by PHP parameter name, falling back to its position among positional args.
     *
     * @param array<int,mixed> $args  Call arguments.
     * @param array<int,string> $names Accepted parameter names.
     */
    private static function arg( array $args, array $names, int $position ): ?Node {
        $positional = 0;
        foreach ( $args as $arg ) {
            if ( ! $arg instanceof Node\Arg ) {
                continue;
            }
            if ( null !== $arg->name ) {
                if ( in_array( $arg->name->toString(), $names, true ) ) {
                    return $arg->value;
                }
                continue;
            }
            if ( $positional === $position ) {
                return $arg->value;
            }
            ++$positional;
        }
        return null;
    }

    /** @param array<int,mixed> $args */
    private static function strtotime_reads_now( array $args ): bool {
        $value = self::arg( $args, [ 'datetime' ], 0 );
        $base  = self::arg( $args, [ 'baseTimestamp' ], 1 );
        if ( null === $value ) {
            return true;
        }
        if ( null !== $base && ! self::is_null_literal( $base ) ) {
            return false;
        }
        return $value instanceof Scalar\String_ && self::is_relative_time( $value->value );
    }

    private static function is_null_literal( ?Node $value ): bool {
        return $value instanceof Expr\ConstFetch && 'null' === strtolower( $value->name->toString() );
    }

    /** Whether the first argument of a date constructor means "now": missing, null, or a relative literal. */
    private static function is_now_literal( ?Node $value ): bool {
        if ( null === $value || self::is_null_literal( $value ) ) {
            return true;
        }
        return $value instanceof Scalar\String_ && self::is_relative_time( $value->value );
    }

    private function record_clock_new( Expr\New_ $node, string $class_name ): void {
        if ( ! in_array( strtolower( ltrim( $class_name, '\\' ) ), [ 'datetime', 'datetimeimmutable' ], true ) ) {
            return;
        }
        foreach ( $node->args as $arg ) {
            if ( $arg instanceof Node\Arg && $arg->unpack ) {
                return;
            }
        }
        $value = self::arg( $node->args, [ 'datetime' ], 0 );
        $short = ltrim( $class_name, '\\' );
        if ( null === $value || self::is_null_literal( $value ) ) {
            $this->clock_reads[] = [ 'detail' => 'new ' . $short . '()', 'line' => $node->getStartLine() ];
            return;
        }
        if ( $value instanceof Scalar\String_ && self::is_relative_time( $value->value ) ) {
            $this->clock_reads[] = [ 'detail' => 'new ' . $short . "('" . $value->value . "')", 'line' => $node->getStartLine() ];
        }
    }

    /** Whether a literal date string depends on the current time: anything that is not an `@timestamp` or a full absolute date. */
    private static function is_relative_time( string $value ): bool {
        $value = strtolower( trim( $value ) );
        if ( '' === $value ) {
            return true;
        }
        if ( str_starts_with( $value, '@' ) ) {
            return false;
        }
        if ( 1 === preg_match( '/\b\d{4}-\d{1,2}-\d{1,2}\b|\b\d{1,2}\/\d{1,2}\/\d{4}\b|\b\d{1,2}\.\d{1,2}\.\d{4}\b/', $value ) ) {
            return false;
        }
        $has_month = 1 === preg_match( '/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\b/', $value );
        return ! ( $has_month && 1 === preg_match( '/\b\d{4}\b/', $value ) );
    }

    private function enter_new( Expr\New_ $node ): void {
        if ( $node->class instanceof Name ) {
            $class               = $node->class->toString();
            $this->record_clock_new( $node, $class );
            $this->new_targets[] = [ 'class' => $class, 'line' => $node->getStartLine() ];
            $this->class_references[] = [ 'class' => $class, 'context' => 'new', 'line' => $node->getStartLine() ];
        }
    }

    private function enter_assign( Expr\Assign|Expr\AssignRef|Expr\AssignOp $node ): void {
        $this->enter_globals_write( $node->var );
    }

    private function enter_globals_write( Expr $target ): void {
        foreach ( self::extract_write_targets( $target ) as $write_target ) {
            $name = self::globals_write_name( $write_target );
            if ( null !== $name ) {
                $this->globals_writes[] = [ 'name' => $name, 'line' => $write_target->getStartLine() ];
            }
        }
    }

    private function enter_unset( Stmt\Unset_ $node ): void {
        foreach ( $node->vars as $target ) {
            $name = self::globals_write_name( $target );
            if ( null !== $name ) {
                $this->globals_writes[] = [ 'name' => $name, 'line' => $target->getStartLine() ];
            }
        }
    }

    /**
     * @return array<int, Expr>
     */
    private static function extract_write_targets( Expr $target ): array {
        if ( $target instanceof Expr\Array_ || $target instanceof Expr\List_ ) {
            $targets = [];
            foreach ( $target->items as $item ) {
                if ( null !== $item ) {
                    $targets = array_merge( $targets, self::extract_write_targets( $item->value ) );
                }
            }

            return $targets;
        }

        return [ $target ];
    }

    /**
     * Name for a non-literal $GLOBALS key: the leading literal prefix plus `{expr}`, or just `{expr}`.
     */
    private static function dynamic_key_name( Expr $dim ): string {
        while ( $dim instanceof Expr\BinaryOp\Concat ) {
            $dim = $dim->left;
        }
        if ( $dim instanceof Scalar\String_ && '' !== $dim->value ) {
            return $dim->value . '{expr}';
        }
        if ( $dim instanceof Scalar\InterpolatedString && ! empty( $dim->parts ) && $dim->parts[0] instanceof Node\InterpolatedStringPart && '' !== $dim->parts[0]->value ) {
            return $dim->parts[0]->value . '{expr}';
        }

        return '{expr}';
    }

    /**
     * If the target is rooted in $GLOBALS[...], returns the root key name (e.g. 'league') or '{expr}'.
     * Returns null if the target is not rooted in $GLOBALS.
     */
    private static function globals_write_name( Expr $target ): ?string {
        if ( $target instanceof Expr\Variable && 'GLOBALS' === $target->name ) {
            return '{expr}';
        }

        if ( ! $target instanceof Expr\ArrayDimFetch ) {
            return null;
        }

        $fetch = $target;
        $dim   = $fetch->dim;
        while ( $fetch->var instanceof Expr\ArrayDimFetch ) {
            $fetch = $fetch->var;
            $dim   = $fetch->dim;
        }

        if ( ! ( $fetch->var instanceof Expr\Variable && 'GLOBALS' === $fetch->var->name ) ) {
            return null;
        }

        if ( $dim instanceof Scalar\String_ ) {
            return $dim->value;
        }

        return '{expr}';
    }

    /**
     * Returns the name of the root variable if the expression is rooted in a variable
     * (e.g. `$vars['x']` -> 'vars', `$league->id` -> 'league', `$vm` -> 'vm').
     * Returns null for non-variable-rooted expressions (literals, calls, new, casts, ternary, etc.).
     */
    public static function root_variable_name( Expr $expr ): ?string {
        $node = $expr;
        while ( true ) {
            if ( $node instanceof Expr\ArrayDimFetch ) {
                $node = $node->var;
            } elseif ( $node instanceof Expr\PropertyFetch || $node instanceof Expr\NullsafePropertyFetch ) {
                $node = $node->var;
            } else {
                break;
            }
        }

        if ( $node instanceof Expr\Variable && is_string( $node->name ) ) {
            return $node->name;
        }

        return null;
    }

    public static function render_variable_rooted_expr( Expr $expr ): string {
        if ( $expr instanceof Expr\Variable ) {
            return is_string( $expr->name ) ? '$' . $expr->name : '${expr}';
        }

        if ( $expr instanceof Expr\ArrayDimFetch ) {
            $dim = self::render_dim( $expr->dim );

            return self::render_variable_rooted_expr( $expr->var ) . '[' . $dim . ']';
        }

        if ( $expr instanceof Expr\PropertyFetch ) {
            $name = $expr->name instanceof Identifier ? $expr->name->toString() : '{expr}';

            return self::render_variable_rooted_expr( $expr->var ) . '->' . $name;
        }

        if ( $expr instanceof Expr\NullsafePropertyFetch ) {
            $name = $expr->name instanceof Identifier ? $expr->name->toString() : '{expr}';

            return self::render_variable_rooted_expr( $expr->var ) . '?->' . $name;
        }

        return '{expr}';
    }

    private static function render_dim( ?Expr $dim ): string {
        if ( null === $dim ) {
            return '';
        }
        if ( $dim instanceof Scalar\String_ ) {
            return "'" . $dim->value . "'";
        }
        if ( $dim instanceof Scalar\Int_ ) {
            return (string) $dim->value;
        }
        if ( $dim instanceof Expr\Variable && is_string( $dim->name ) ) {
            return '$' . $dim->name;
        }

        return '{expr}';
    }

    /**
     * `$x ?? new Class` / `$x ??= new Class`, and variable-rooted fallback expressions (`$x ?? $vars['a']`).
     * Only the operand directly to the right of the operator is inspected.
     */
    private function leave_coalesce( Expr $right, string $op, Expr $node ): void {
        if ( $right instanceof Expr\New_ && $right->class instanceof Name ) {
            $this->fallback_news[] = [ 'class' => $right->class->toString(), 'op' => $op, 'line' => $node->getStartLine() ];
        }

        $target_expr = $right instanceof Expr\BinaryOp\Coalesce ? $right->left : $right;
        $root_var    = self::root_variable_name( $target_expr );
        if ( null !== $root_var ) {
            $this->add_coalesce_fallback( $root_var, self::render_variable_rooted_expr( $target_expr ), $op, $target_expr->getStartLine() );
        }
    }

    private function add_coalesce_fallback( string $root_variable, string $expr, string $op, int $line ): void {
        $entry = [ 'root_variable' => $root_variable, 'expr' => $expr, 'op' => $op, 'line' => $line ];
        if ( ! in_array( $entry, $this->coalesce_fallbacks, true ) ) {
            $this->coalesce_fallbacks[] = $entry;
        }
    }

    /**
     * Binary `??`: inspects the right operand and also flags a `$vars[...]` left operand (audit P1-4, DEL-5).
     */
    private function leave_binary_coalesce( Expr\BinaryOp\Coalesce $node ): void {
        $this->leave_coalesce( $node->right, '??', $node );

        if ( $node->left instanceof Expr\ArrayDimFetch && 'vars' === self::root_variable_name( $node->left ) ) {
            $this->add_coalesce_fallback( 'vars', self::render_variable_rooted_expr( $node->left ), '??', $node->left->getStartLine() );
        }
    }

    private function leave_method_call( Expr\MethodCall|Expr\NullsafeMethodCall $node ): void {
        if ( ! $node->name instanceof Identifier ) {
            return;
        }
        $this->method_calls[] = [
            'receiver' => self::render_receiver( $node->var ),
            'method'   => $node->name->toString(),
            'line'     => $node->getStartLine(),
        ];
        $first = $node->args[0] ?? null;
        if ( ! $first instanceof Node\Arg || ! $first->value instanceof Scalar\String_ ) {
            return;
        }

        $this->literal_key_method_calls[] = [
            'receiver' => self::render_receiver( $node->var ),
            'method'   => $node->name->toString(),
            'key'      => $first->value->value,
            'line'     => $node->getStartLine(),
        ];
    }

    private function enter_static_call( Expr\StaticCall $node ): void {
        if ( ! $node->class instanceof Name ) {
            $this->dynamic_static_calls[] = [
                'class'  => '{expr}',
                'method' => $node->name instanceof Identifier ? $node->name->toString() : null,
                'line'   => $node->getStartLine(),
            ];
            return;
        }
        $class                = $node->class->toString();
        $this->static_calls[] = [
            'class'  => $class,
            'method' => $node->name instanceof Identifier ? $node->name->toString() : null,
            'line'   => $node->getStartLine(),
        ];
        $this->class_references[] = [ 'class' => $class, 'context' => 'static', 'line' => $node->getStartLine() ];
    }

    private function enter_include( Expr\Include_ $node ): void {
        $kind = match ( $node->type ) {
            Expr\Include_::TYPE_INCLUDE_ONCE => 'include_once',
            Expr\Include_::TYPE_REQUIRE      => 'require',
            Expr\Include_::TYPE_REQUIRE_ONCE => 'require_once',
            default                          => 'include',
        };

        $this->includes[] = [
            'kind'   => $kind,
            'target' => implode( '', self::string_literals( $node->expr ) ),
            'line'   => $node->getStartLine(),
        ];
    }

    /**
     * Collect string literal fragments of an expression in source order (e.g. the pieces of a
     * concatenated path), ignoring non-literal parts such as constants and variables.
     *
     * @return array<int,string>
     */
    private static function string_literals( Expr $expr ): array {
        if ( $expr instanceof Scalar\String_ ) {
            return [ $expr->value ];
        }
        if ( $expr instanceof Scalar\InterpolatedString ) {
            $parts = [];
            foreach ( $expr->parts as $part ) {
                if ( $part instanceof Node\InterpolatedStringPart ) {
                    $parts[] = $part->value;
                }
            }
            return $parts;
        }
        if ( $expr instanceof Expr\BinaryOp\Concat ) {
            return array_merge( self::string_literals( $expr->left ), self::string_literals( $expr->right ) );
        }
        if ( $expr instanceof Expr\FuncCall ) {
            $parts = [];
            foreach ( $expr->args as $arg ) {
                if ( $arg instanceof Node\Arg ) {
                    $parts = array_merge( $parts, self::string_literals( $arg->value ) );
                }
            }
            return $parts;
        }

        return [];
    }

    /**
     * Source-like rendering of a method-call receiver: `$c`, `$this->container`, `$this->plugin->container`,
     * `self::$container`, `$this->container()`, `container()`. Anything else renders as `{expr}`.
     */
    public static function render_receiver( Expr $expr ): string {
        if ( $expr instanceof Expr\Variable ) {
            return is_string( $expr->name ) ? '$' . $expr->name : '${expr}';
        }
        if ( $expr instanceof Expr\PropertyFetch || $expr instanceof Expr\NullsafePropertyFetch ) {
            $name = $expr->name instanceof Identifier ? $expr->name->toString() : '{expr}';
            return self::render_receiver( $expr->var ) . '->' . $name;
        }
        if ( $expr instanceof Expr\StaticPropertyFetch ) {
            $class = $expr->class instanceof Name ? $expr->class->toString() : '{expr}';
            $name  = $expr->name instanceof Node\VarLikeIdentifier ? $expr->name->toString() : '{expr}';
            return $class . '::$' . $name;
        }
        if ( $expr instanceof Expr\MethodCall || $expr instanceof Expr\NullsafeMethodCall ) {
            $name = $expr->name instanceof Identifier ? $expr->name->toString() : '{expr}';
            return self::render_receiver( $expr->var ) . '->' . $name . '()';
        }
        if ( $expr instanceof Expr\StaticCall ) {
            $class = $expr->class instanceof Name ? $expr->class->toString() : '{expr}';
            $name  = $expr->name instanceof Identifier ? $expr->name->toString() : '{expr}';
            return $class . '::' . $name . '()';
        }
        if ( $expr instanceof Expr\FuncCall ) {
            if ( ! $expr->name instanceof Name ) {
                return '{expr}()';
            }
            $namespaced = $expr->name->getAttribute( 'namespacedName' );
            return ( $namespaced instanceof Name ? $namespaced : $expr->name )->toString() . '()';
        }

        return '{expr}';
    }

    private function current_class(): ?string {
        return [] === $this->class_stack ? null : end( $this->class_stack );
    }

    private function nearest_named_class(): ?string {
        for ( $i = count( $this->class_stack ) - 1; $i >= 0; $i-- ) {
            if ( null !== $this->class_stack[ $i ] ) {
                return $this->class_stack[ $i ];
            }
        }

        return null;
    }

    private function in_readonly_class(): bool {
        return [] !== $this->readonly_class_stack && end( $this->readonly_class_stack );
    }

    /**
     * @param array<int,Name> $names
     */
    private function add_class_references( array $names, string $context ): void {
        foreach ( $names as $name ) {
            $this->add_class_reference_if_name( $name, $context );
        }
    }

    private function add_class_reference_if_name( mixed $name, string $context ): void {
        if ( $name instanceof Name && ! $name->isSpecialClassName() ) {
            $this->class_references[] = [ 'class' => $name->toString(), 'context' => $context, 'line' => $name->getStartLine() ];
        }
    }

    /**
     * Record class names appearing in a type declaration (param, property, return).
     */
    private function add_type_references( mixed $type ): void {
        if ( null === $type ) {
            return;
        }
        if ( $type instanceof Name ) {
            $this->add_class_reference_if_name( $type, 'type' );
            return;
        }
        if ( $type instanceof NullableType ) {
            $this->add_type_references( $type->type );
            return;
        }
        if ( $type instanceof UnionType || $type instanceof IntersectionType ) {
            foreach ( $type->types as $inner ) {
                $this->add_type_references( $inner );
            }
        }
    }

    /**
     * Leaf type names of a (possibly nullable/union/intersection) type, e.g. `?object` → ['object'].
     *
     * @return array<int,string>
     */
    public static function leaf_type_names( mixed $type ): array {
        if ( null === $type ) {
            return [];
        }
        if ( $type instanceof Identifier ) {
            return [ $type->toLowerString() ];
        }
        if ( $type instanceof Name ) {
            return [ $type->toString() ];
        }
        if ( $type instanceof NullableType ) {
            return self::leaf_type_names( $type->type );
        }
        if ( $type instanceof UnionType || $type instanceof IntersectionType ) {
            $names = [];
            foreach ( $type->types as $inner ) {
                $names = array_merge( $names, self::leaf_type_names( $inner ) );
            }
            return $names;
        }

        return [];
    }

    /**
     * Human-readable form of a type declaration, e.g. `?object`, `int|string`, `A&B`.
     */
    public static function type_to_string( mixed $type ): string {
        if ( $type instanceof Identifier ) {
            return $type->toString();
        }
        if ( $type instanceof Name ) {
            return $type->toString();
        }
        if ( $type instanceof NullableType ) {
            return '?' . self::type_to_string( $type->type );
        }
        if ( $type instanceof UnionType ) {
            return implode( '|', array_map( self::type_to_string( ... ), $type->types ) );
        }
        if ( $type instanceof IntersectionType ) {
            return implode( '&', array_map( self::type_to_string( ... ), $type->types ) );
        }

        return 'mixed';
    }
}
