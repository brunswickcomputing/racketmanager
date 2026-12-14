<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Architecture\Support;

require_once dirname( __DIR__, 3 ) . '/vendor/autoload.php';

use PhpParser\Node;
use PhpParser\Node\Stmt;
use PhpParser\Node\Expr;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Whole-Tree Static Dead-Code & Symbol Auditor.
 *
 * Scans all declared methods, properties, and constants across `src/php/`.
 * Differentiates production references and test references.
 * Resolves dynamic entry points:
 *   - Explicit hook registrations: Plugin_Bootstrap::APP_HOOKS, APP_TASK_HOOKS, SERVICE_TASK_HOOKS
 *   - Explicit shortcode registrations: Shortcode_Registrar::SHORTCODE_DEFINITIONS
 *   - Targeted 2-element array callables: `[ $obj, 'method' ]`, `[ Class::class, 'method' ]`
 *   - Explicit string callables: `'Class::method'`
 *   - True interface implementations via Stmt\Interface_ and class/interface inheritance graph
 *   - Abstract / parent method overrides
 *   - Magic methods and standard PHP interface methods
 *   - Private member references scoped to declaring class
 *
 * Reports candidate dead symbols with FQCN, file:line, and reference counts.
 * Matches candidates against a versioned decisions allowlist.
 */
class Dead_Code_Auditor {
    private string $plugin_root;
    private string $project_root;

    /** @var array<string, array{class: string, name: string, visibility: string, static: bool, file: string, line: int, docblock: ?string}> */
    public array $declared_methods = [];

    /** @var array<string, array{class: string, name: string, visibility: string, static: bool, file: string, line: int}> */
    public array $declared_properties = [];

    /** @var array<string, array{class: string, name: string, visibility: string, file: string, line: int}> */
    public array $declared_constants = [];

    /** @var array<string, int> */
    public array $prod_method_refs = [];
    /** @var array<string, int> */
    public array $test_method_refs = [];

    /** @var array<string, int> */
    public array $prod_prop_refs = [];
    /** @var array<string, int> */
    public array $test_prop_refs = [];

    /** @var array<string, int> */
    public array $prod_const_refs = [];
    /** @var array<string, int> */
    public array $test_const_refs = [];

    /**
     * Map of lowercase trait FQCN => array of lowercase using class FQCNs.
     *
     * @var array<string, array<string, true>>
     */
    public array $trait_usage_map = [];

    /**
     * Map of lowercase class FQCN => array of lowercase used trait FQCNs.
     *
     * @var array<string, array<string, true>>
     */
    public array $class_trait_map = [];

    /**
     * Map of lowercase class FQCN => lowercase parent class FQCN.
     *
     * @var array<string, string>
     */
    public array $class_parent_map = [];

    /**
     * Set of lowercase FQCNs declared inside src/php.
     *
     * @var array<string, true>
     */
    public array $internal_classes = [];

    /**
     * Map of lowercase interface FQCN => list of lowercase method names.
     *
     * @var array<string, array<string, true>>
     */
    public array $interface_method_map = [];

    /**
     * Map of lowercase class/interface FQCN => array of lowercase ancestor FQCNs.
     *
     * @var array<string, array<string, true>>
     */
    public array $ancestor_map = [];

    /**
     * Set of method names registered dynamically via hooks, shortcodes, or targeted callables.
     *
     * @var array<string, true>
     */
    public array $dynamic_callables = [];

    /** @var int */
    public int $parse_errors_count = 0;

    /** @var array<string> */
    public array $parse_error_files = [];

    public function __construct( ?string $plugin_root = null, ?string $project_root = null ) {
        $this->plugin_root  = $plugin_root ?? dirname( __DIR__, 3 );
        $this->project_root = $project_root ?? dirname( $this->plugin_root, 3 );
    }

    public function scan( ?Parser $parser = null ): void {
        $parser = $parser ?? ( new ParserFactory() )->createForHostVersion();

        // 1. Collect declarations
        $this->collect_declarations( $parser );

        // 2. Resolve complete interface inheritance
        $this->resolve_interface_inheritance();

        // 3. Scan production references
        $this->scan_references( $parser, false );

        // 4. Scan test references
        $this->scan_references( $parser, true );
    }

    public function collect_declarations( Parser $parser ): void {
        $src_dir = $this->plugin_root . '/src/php';
        if ( ! is_dir( $src_dir ) ) {
            throw new \RuntimeException( "Source directory does not exist: {$src_dir}" );
        }

        $files = $this->find_php_files( $src_dir );
        if ( empty( $files ) ) {
            throw new \RuntimeException( "No PHP source files found in: {$src_dir}" );
        }

        foreach ( $files as $file ) {
            $code = (string) file_get_contents( $file );
            try {
                $raw_stmts = $parser->parse( $code );
            } catch ( \Throwable $e ) {
                ++$this->parse_errors_count;
                $this->parse_error_files[] = $file;
                throw new \RuntimeException( "Parse error in {$file}: " . $e->getMessage(), 0, $e );
            }
            if ( ! $raw_stmts ) {
                continue;
            }

            $name_resolver = new NameResolver();
            $traverser     = new NodeTraverser();
            $traverser->addVisitor( $name_resolver );
            $stmts = $traverser->traverse( $raw_stmts );

            $declaration_traverser = new NodeTraverser();
            $visitor = new class( $this, $file ) extends NodeVisitorAbstract {
                /** @var array<int, array{node: Node, fqcn: ?string}> */
                private array $class_stack = [];

                public function __construct( private Dead_Code_Auditor $auditor, private string $file ) {}

                public function enterNode( Node $node ) {
                    if ( $node instanceof Stmt\Class_ || $node instanceof Stmt\Interface_ || $node instanceof Stmt\Enum_ || $node instanceof Stmt\Trait_ ) {
                        $fqcn = null;
                        if ( isset( $node->namespacedName ) && $node->namespacedName ) {
                            $fqcn = ltrim( $node->namespacedName->toString(), '\\' );
                        } elseif ( $node->name ) {
                            $fqcn = ltrim( $node->name->toString(), '\\' );
                        }
                        $this->class_stack[] = [
                            'node' => $node,
                            'fqcn' => $fqcn,
                        ];

                        if ( $fqcn ) {
                            $lower_fqcn = strtolower( $fqcn );
                            $this->auditor->internal_classes[ $lower_fqcn ] = true;
                            if ( $node instanceof Stmt\Interface_ ) {
                                $this->auditor->interface_method_map[ $lower_fqcn ] = [];
                                foreach ( $node->extends as $ext ) {
                                    $this->auditor->ancestor_map[ $lower_fqcn ][ strtolower( ltrim( $ext->toString(), '\\' ) ) ] = true;
                                }
                            } elseif ( $node instanceof Stmt\Class_ ) {
                                foreach ( $node->implements as $imp ) {
                                    $this->auditor->ancestor_map[ $lower_fqcn ][ strtolower( ltrim( $imp->toString(), '\\' ) ) ] = true;
                                }
                                if ( $node->extends ) {
                                    $parent_lower = strtolower( ltrim( $node->extends->toString(), '\\' ) );
                                    $this->auditor->ancestor_map[ $lower_fqcn ][ $parent_lower ] = true;
                                    $this->auditor->class_parent_map[ $lower_fqcn ] = $parent_lower;
                                }
                            } elseif ( $node instanceof Stmt\Enum_ ) {
                                foreach ( $node->implements as $imp ) {
                                    $this->auditor->ancestor_map[ $lower_fqcn ][ strtolower( ltrim( $imp->toString(), '\\' ) ) ] = true;
                                }
                            }
                        }
                    }

                    $current = end( $this->class_stack );
                    $current_class = $current['fqcn'] ?? null;
                    if ( ! $current_class ) {
                        return null;
                    }

                    // Collect trait usages
                    if ( $node instanceof Stmt\TraitUse ) {
                        foreach ( $node->traits as $trait_name ) {
                            $trait_fqcn = strtolower( ltrim( $trait_name->toString(), '\\' ) );
                            $lower_class = strtolower( $current_class );
                            $this->auditor->trait_usage_map[ $trait_fqcn ][ $lower_class ] = true;
                            $this->auditor->class_trait_map[ $lower_class ][ $trait_fqcn ] = true;
                        }
                    }

                    // Collect methods
                    if ( $node instanceof Stmt\ClassMethod ) {
                        $method_name = $node->name->toString();
                        $vis         = 'public';
                        if ( $node->isPrivate() ) {
                            $vis = 'private';
                        } elseif ( $node->isProtected() ) {
                            $vis = 'protected';
                        }

                        $key = $current_class . '::' . $method_name;
                        $this->auditor->declared_methods[ $key ] = [
                            'class'      => $current_class,
                            'name'       => $method_name,
                            'visibility' => $vis,
                            'static'     => $node->isStatic(),
                            'file'       => $this->file,
                            'line'       => $node->getStartLine(),
                            'docblock'   => $node->getDocComment()?->getText(),
                        ];

                        $lower_class = strtolower( $current_class );
                        if ( isset( $this->auditor->interface_method_map[ $lower_class ] ) ) {
                            $this->auditor->interface_method_map[ $lower_class ][ strtolower( $method_name ) ] = true;
                        }

                        // Collect constructor-promoted properties
                        if ( '__construct' === strtolower( $method_name ) ) {
                            foreach ( $node->params as $param ) {
                                if ( 0 !== $param->flags ) {
                                    $p_vis = 'public';
                                    if ( ( $param->flags & Stmt\Class_::MODIFIER_PRIVATE ) !== 0 ) {
                                        $p_vis = 'private';
                                    } elseif ( ( $param->flags & Stmt\Class_::MODIFIER_PROTECTED ) !== 0 ) {
                                        $p_vis = 'protected';
                                    }
                                    if ( $param->var instanceof Expr\Variable && is_string( $param->var->name ) ) {
                                        $prop_name = $param->var->name;
                                        $p_key     = $current_class . '::$' . $prop_name;
                                        $this->auditor->declared_properties[ $p_key ] = [
                                            'class'      => $current_class,
                                            'name'       => $prop_name,
                                            'visibility' => $p_vis,
                                            'static'     => false,
                                            'file'       => $this->file,
                                            'line'       => $param->getStartLine(),
                                        ];
                                    }
                                }
                            }
                        }
                    }

                    // Collect properties
                    if ( $node instanceof Stmt\Property ) {
                        $vis = 'public';
                        if ( $node->isPrivate() ) {
                            $vis = 'private';
                        } elseif ( $node->isProtected() ) {
                            $vis = 'protected';
                        }
                        foreach ( $node->props as $p ) {
                            $prop_name = $p->name->toString();
                            $key       = $current_class . '::$' . $prop_name;
                            $this->auditor->declared_properties[ $key ] = [
                                'class'      => $current_class,
                                'name'       => $prop_name,
                                'visibility' => $vis,
                                'static'     => $node->isStatic(),
                                'file'       => $this->file,
                                'line'       => $p->getStartLine(),
                            ];
                        }
                    }

                    // Collect class constants
                    if ( $node instanceof Stmt\ClassConst ) {
                        $vis = 'public';
                        if ( $node->isPrivate() ) {
                            $vis = 'private';
                        } elseif ( $node->isProtected() ) {
                            $vis = 'protected';
                        }
                        foreach ( $node->consts as $c ) {
                            $const_name = $c->name->toString();
                            $key        = $current_class . '::' . $const_name;
                            $this->auditor->declared_constants[ $key ] = [
                                'class'      => $current_class,
                                'name'       => $const_name,
                                'visibility' => $vis,
                                'file'       => $this->file,
                                'line'       => $c->getStartLine(),
                            ];
                        }
                    }

                    // Collect enum cases
                    if ( $node instanceof Stmt\EnumCase ) {
                        $case_name = $node->name->toString();
                        $key       = $current_class . '::' . $case_name;
                        $this->auditor->declared_constants[ $key ] = [
                            'class'      => $current_class,
                            'name'       => $case_name,
                            'visibility' => 'public',
                            'file'       => $this->file,
                            'line'       => $node->getStartLine(),
                        ];
                    }

                    return null;
                }

                public function leaveNode( Node $node ) {
                    if ( $node instanceof Stmt\Class_ || $node instanceof Stmt\Interface_ || $node instanceof Stmt\Enum_ || $node instanceof Stmt\Trait_ ) {
                        array_pop( $this->class_stack );
                    }
                }
            };

            $declaration_traverser->addVisitor( $visitor );
            $declaration_traverser->traverse( $stmts );
        }
    }

    public function resolve_interface_inheritance(): void {
        // Transitively expand ancestors
        $changed = true;
        while ( $changed ) {
            $changed = false;
            foreach ( $this->ancestor_map as $type => $ancestors ) {
                foreach ( array_keys( $ancestors ) as $anc ) {
                    if ( isset( $this->ancestor_map[ $anc ] ) ) {
                        foreach ( array_keys( $this->ancestor_map[ $anc ] ) as $parent_anc ) {
                            if ( ! isset( $this->ancestor_map[ $type ][ $parent_anc ] ) ) {
                                $this->ancestor_map[ $type ][ $parent_anc ] = true;
                                $changed = true;
                            }
                        }
                    }
                }
            }
        }

        // Expand interface methods down inherited interfaces
        foreach ( $this->interface_method_map as $iface => $methods ) {
            $ancestors = $this->ancestor_map[ $iface ] ?? [];
            foreach ( array_keys( $ancestors ) as $parent_iface ) {
                if ( isset( $this->interface_method_map[ $parent_iface ] ) ) {
                    foreach ( array_keys( $this->interface_method_map[ $parent_iface ] ) as $m ) {
                        $this->interface_method_map[ $iface ][ $m ] = true;
                    }
                }
            }
        }
    }

    public function scan_references( Parser $parser, bool $is_tests ): void {
        if ( $is_tests ) {
            $dirs = [ $this->plugin_root . '/tests' ];
        } else {
            $dirs = [
                $this->plugin_root . '/src/php',
                $this->plugin_root . '/templates',
            ];
        }

        $files = [];
        foreach ( $dirs as $dir ) {
            if ( is_dir( $dir ) ) {
                $files = array_merge( $files, $this->find_php_files( $dir ) );
            }
        }

        if ( ! $is_tests ) {
            $root_files = [
                $this->plugin_root . '/racketmanager.php',
            ];
            foreach ( $root_files as $rf ) {
                if ( file_exists( $rf ) ) {
                    $files[] = $rf;
                }
            }
        }

        foreach ( $files as $file ) {
            $code = (string) file_get_contents( $file );
            try {
                $raw_stmts = $parser->parse( $code );
            } catch ( \Throwable $e ) {
                ++$this->parse_errors_count;
                $this->parse_error_files[] = $file;
                throw new \RuntimeException( "Parse error in {$file}: " . $e->getMessage(), 0, $e );
            }
            if ( ! $raw_stmts ) {
                continue;
            }

            $name_resolver = new NameResolver();
            $traverser     = new NodeTraverser();
            $traverser->addVisitor( $name_resolver );
            $stmts = $traverser->traverse( $raw_stmts );

            $ref_traverser = new NodeTraverser();
            $visitor = new class( $this, $is_tests ) extends NodeVisitorAbstract {
                /** @var array<int, ?string> */
                private array $class_stack = [];

                public function __construct( private Dead_Code_Auditor $auditor, private bool $is_tests ) {}

                public function enterNode( Node $node ) {
                    if ( $node instanceof Stmt\Class_ || $node instanceof Stmt\Interface_ || $node instanceof Stmt\Enum_ || $node instanceof Stmt\Trait_ ) {
                        $fqcn = null;
                        if ( isset( $node->namespacedName ) && $node->namespacedName ) {
                            $fqcn = ltrim( $node->namespacedName->toString(), '\\' );
                        } elseif ( $node->name ) {
                            $fqcn = ltrim( $node->name->toString(), '\\' );
                        }
                        $this->class_stack[] = $fqcn;
                    }

                    $current_class = end( $this->class_stack ) ?: null;

                    // Method calls: $obj->method()
                    if ( $node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall ) {
                        if ( $node->name instanceof Node\Identifier ) {
                            $method = $node->name->toString();
                            $owner = $node->var instanceof Expr\Variable && 'this' === $node->var->name ? $current_class : null;
                            $this->auditor->record_method_ref( $method, $this->is_tests, $owner );
                        }
                    }

                    // Static method calls: Class::method()
                    if ( $node instanceof Expr\StaticCall ) {
                        if ( $node->name instanceof Node\Identifier ) {
                            $method = $node->name->toString();
                            $target_class = null;
                            if ( $node->class instanceof Node\Name ) {
                                $resolved = $node->class->toString();
                                if ( in_array( strtolower( $resolved ), [ 'self', 'static' ], true ) ) {
                                    $target_class = $current_class;
                                } elseif ( 'parent' !== strtolower( $resolved ) ) {
                                    $target_class = ltrim( $resolved, '\\' );
                                }
                            }
                            $this->auditor->record_method_ref( $method, $this->is_tests, null, $target_class );
                        }
                    }

                    // Property fetches: $obj->prop
                    if ( $node instanceof Expr\PropertyFetch || $node instanceof Expr\NullsafePropertyFetch ) {
                        if ( $node->name instanceof Node\Identifier ) {
                            $prop = $node->name->toString();
                            $owner = $node->var instanceof Expr\Variable && 'this' === $node->var->name ? $current_class : null;
                            $this->auditor->record_prop_ref( $prop, $this->is_tests, $owner );
                        }
                    }

                    // Static property fetches: Class::$prop
                    if ( $node instanceof Expr\StaticPropertyFetch ) {
                        if ( $node->name instanceof Node\Identifier ) {
                            $prop = $node->name->toString();
                            $target_class = null;
                            if ( $node->class instanceof Node\Name ) {
                                $resolved = $node->class->toString();
                                if ( in_array( strtolower( $resolved ), [ 'self', 'static' ], true ) ) {
                                    $target_class = $current_class;
                                } elseif ( 'parent' !== strtolower( $resolved ) ) {
                                    $target_class = ltrim( $resolved, '\\' );
                                }
                            }
                            $this->auditor->record_prop_ref( $prop, $this->is_tests, null, $target_class );
                        }
                    }

                    // Class constants: Class::CONST
                    if ( $node instanceof Expr\ClassConstFetch ) {
                        if ( $node->name instanceof Node\Identifier ) {
                            $const = $node->name->toString();
                            $target_class = null;
                            if ( $node->class instanceof Node\Name ) {
                                $resolved = $node->class->toString();
                                if ( in_array( strtolower( $resolved ), [ 'self', 'static' ], true ) ) {
                                    $target_class = $current_class;
                                } elseif ( 'parent' !== strtolower( $resolved ) ) {
                                    $target_class = ltrim( $resolved, '\\' );
                                }
                            }
                            $this->auditor->record_const_ref( $const, $this->is_tests, $target_class );
                        }
                    }

                    if ( ! $this->is_tests ) {
                        // Inspect known hook and registration arrays:
                        // Plugin_Bootstrap::APP_HOOKS: [ type, tag, adapter class, method, prio, args ]
                        // Plugin_Bootstrap::APP_TASK_HOOKS: [ tag, adapter class, method, prio, args ]
                        // Plugin_Bootstrap::SERVICE_TASK_HOOKS: [ tag, service, method, prio, args ]
                        // Shortcode_Registrar::SHORTCODE_DEFINITIONS: [ tag, service, method ]
                        if ( $node instanceof Stmt\ClassConst ) {
                            foreach ( $node->consts as $c ) {
                                $const_name = $c->name->toString();
                                if ( ( 'APP_HOOKS' === $const_name || 'APP_TASK_HOOKS' === $const_name ) && $c->value instanceof Expr\Array_ ) {
                                    $class_index = 'APP_HOOKS' === $const_name ? 2 : 1;
                                    foreach ( $c->value->items as $item ) {
                                        if ( $item && $item->value instanceof Expr\Array_ && isset( $item->value->items[ $class_index ]->value, $item->value->items[ $class_index + 1 ]->value ) ) {
                                            $adapter = $item->value->items[ $class_index ]->value;
                                            $m       = $item->value->items[ $class_index + 1 ]->value;
                                            $adapter_class = null;
                                            if ( $adapter instanceof Expr\ClassConstFetch && $adapter->class instanceof Node\Name ) {
                                                $adapter_class = ltrim( $adapter->class->toString(), '\\' );
                                            }
                                            if ( $m instanceof Node\Scalar\String_ ) {
                                                $this->auditor->record_dynamic_callable( $m->value, $adapter_class );
                                            }
                                        }
                                    }
                                } elseif ( 'SERVICE_TASK_HOOKS' === $const_name && $c->value instanceof Expr\Array_ ) {
                                    foreach ( $c->value->items as $item ) {
                                        if ( $item && $item->value instanceof Expr\Array_ && isset( $item->value->items[1]->value, $item->value->items[2]->value ) ) {
                                            $svc = $item->value->items[1]->value;
                                            $m   = $item->value->items[2]->value;
                                            $svc_class = null;
                                            if ( $svc instanceof Expr\ClassConstFetch && $svc->class instanceof Node\Name ) {
                                                $svc_class = ltrim( $svc->class->toString(), '\\' );
                                            }
                                            if ( $m instanceof Node\Scalar\String_ ) {
                                                $this->auditor->record_dynamic_callable( $m->value, $svc_class );
                                            }
                                        }
                                    }
                                } elseif ( 'SHORTCODE_DEFINITIONS' === $const_name && $c->value instanceof Expr\Array_ ) {
                                    foreach ( $c->value->items as $item ) {
                                        if ( $item && $item->value instanceof Expr\Array_ && isset( $item->value->items[1]->value, $item->value->items[2]->value ) ) {
                                            $svc = $item->value->items[1]->value;
                                            $m   = $item->value->items[2]->value;
                                            $svc_class = null;
                                            if ( $svc instanceof Expr\ClassConstFetch && $svc->class instanceof Node\Name ) {
                                                $svc_class = ltrim( $svc->class->toString(), '\\' );
                                            }
                                            if ( $m instanceof Node\Scalar\String_ ) {
                                                $this->auditor->record_dynamic_callable( $m->value, $svc_class );
                                            }
                                        }
                                    }
                                }
                            }
                        }

                        // Targeted array callables: [ $target, 'method_name' ] where $target is $this, $var, Class::class, or 'Class'
                        if ( $node instanceof Expr\Array_ && 2 === count( $node->items ) ) {
                            $first = $node->items[0]->value ?? null;
                            $second = $node->items[1]->value ?? null;
                            $is_target = ( $first instanceof Expr\Variable )
                                || ( $first instanceof Expr\PropertyFetch )
                                || ( $first instanceof Node\Scalar\String_ && '' !== $first->value )
                                || ( $first instanceof Expr\ClassConstFetch && $first->name instanceof Node\Identifier && 'class' === strtolower( $first->name->toString() ) );

                            if ( $is_target && $second instanceof Node\Scalar\String_ && '' !== $second->value && ! str_contains( $second->value, ' ' ) ) {
                                $target_class = null;
                                if ( $first instanceof Expr\ClassConstFetch && $first->class instanceof Node\Name ) {
                                    $target_class = ltrim( $first->class->toString(), '\\' );
                                } elseif ( $first instanceof Node\Scalar\String_ ) {
                                    $target_class = ltrim( $first->value, '\\' );
                                } elseif ( $first instanceof Expr\Variable && 'this' === $first->name ) {
                                    $target_class = $current_class;
                                }
                                $this->auditor->record_dynamic_callable( $second->value, $target_class );
                            }
                        }

                        // Static string callables: 'Class::method_name'
                        if ( $node instanceof Node\Scalar\String_ && str_contains( $node->value, '::' ) ) {
                            $parts = explode( '::', $node->value, 2 );
                            if ( 2 === count( $parts ) && '' !== $parts[1] && ! str_contains( $parts[1], ' ' ) ) {
                                $this->auditor->record_dynamic_callable( $parts[1], ltrim( $parts[0], '\\' ) );
                            }
                        }
                    }

                    return null;
                }

                public function leaveNode( Node $node ) {
                    if ( $node instanceof Stmt\Class_ || $node instanceof Stmt\Interface_ || $node instanceof Stmt\Enum_ || $node instanceof Stmt\Trait_ ) {
                        array_pop( $this->class_stack );
                    }
                }
            };

            $ref_traverser->addVisitor( $visitor );
            $ref_traverser->traverse( $stmts );
        }
    }

    public function record_method_ref( string $name, bool $is_tests, ?string $current_class = null, ?string $target_class = null ): void {
        $k = strtolower( $name );
        if ( $is_tests ) {
            $this->test_method_refs[ $k ] = ( $this->test_method_refs[ $k ] ?? 0 ) + 1;
        } else {
            $this->prod_method_refs[ $k ] = ( $this->prod_method_refs[ $k ] ?? 0 ) + 1;
        }

        if ( $target_class ) {
            $fq = strtolower( $target_class . '::' . $name );
            if ( $is_tests ) {
                $this->test_method_refs[ $fq ] = ( $this->test_method_refs[ $fq ] ?? 0 ) + 1;
            } else {
                $this->prod_method_refs[ $fq ] = ( $this->prod_method_refs[ $fq ] ?? 0 ) + 1;
            }
        }
        if ( $current_class ) {
            $fq_current = strtolower( $current_class . '::' . $name );
            if ( $is_tests ) {
                $this->test_method_refs[ $fq_current ] = ( $this->test_method_refs[ $fq_current ] ?? 0 ) + 1;
            } else {
                $this->prod_method_refs[ $fq_current ] = ( $this->prod_method_refs[ $fq_current ] ?? 0 ) + 1;
            }
        }
    }

    public function record_prop_ref( string $name, bool $is_tests, ?string $current_class = null, ?string $target_class = null ): void {
        $k = strtolower( $name );
        if ( $is_tests ) {
            $this->test_prop_refs[ $k ] = ( $this->test_prop_refs[ $k ] ?? 0 ) + 1;
        } else {
            $this->prod_prop_refs[ $k ] = ( $this->prod_prop_refs[ $k ] ?? 0 ) + 1;
        }

        if ( $target_class ) {
            $fq = strtolower( $target_class . '::$' . $name );
            if ( $is_tests ) {
                $this->test_prop_refs[ $fq ] = ( $this->test_prop_refs[ $fq ] ?? 0 ) + 1;
            } else {
                $this->prod_prop_refs[ $fq ] = ( $this->prod_prop_refs[ $fq ] ?? 0 ) + 1;
            }
        }
        if ( $current_class ) {
            $fq_current = strtolower( $current_class . '::$' . $name );
            if ( $is_tests ) {
                $this->test_prop_refs[ $fq_current ] = ( $this->test_prop_refs[ $fq_current ] ?? 0 ) + 1;
            } else {
                $this->prod_prop_refs[ $fq_current ] = ( $this->prod_prop_refs[ $fq_current ] ?? 0 ) + 1;
            }
        }
    }

    public function record_const_ref( string $name, bool $is_tests, ?string $target_class = null ): void {
        $k = strtolower( $name );
        if ( $is_tests ) {
            $this->test_const_refs[ $k ] = ( $this->test_const_refs[ $k ] ?? 0 ) + 1;
        } else {
            $this->prod_const_refs[ $k ] = ( $this->prod_const_refs[ $k ] ?? 0 ) + 1;
        }

        if ( $target_class ) {
            $fq = strtolower( $target_class . '::' . $name );
            if ( $is_tests ) {
                $this->test_const_refs[ $fq ] = ( $this->test_const_refs[ $fq ] ?? 0 ) + 1;
            } else {
                $this->prod_const_refs[ $fq ] = ( $this->prod_const_refs[ $fq ] ?? 0 ) + 1;
            }
        }
    }

    public function record_dynamic_callable( string $method, ?string $target_class = null ): void {
        $lower = strtolower( $method );
        if ( $target_class ) {
            $target_lower = strtolower( $target_class );
            $fq = $target_lower . '::' . $lower;
            $this->prod_method_refs[ $fq ] = ( $this->prod_method_refs[ $fq ] ?? 0 ) + 1;
            $this->dynamic_callables[ $fq ] = true;

            // Also record for any subclasses / implementors of the target class/interface
            foreach ( $this->ancestor_map as $subclass => $ancestors ) {
                if ( isset( $ancestors[ $target_lower ] ) ) {
                    $sub_fq = $subclass . '::' . $lower;
                    $this->prod_method_refs[ $sub_fq ] = ( $this->prod_method_refs[ $sub_fq ] ?? 0 ) + 1;
                    $this->dynamic_callables[ $sub_fq ] = true;
                }
            }
        } else {
            // An untyped variable may refer to any class; preserve this as an upper bound.
            $this->prod_method_refs[ $lower ] = ( $this->prod_method_refs[ $lower ] ?? 0 ) + 1;
            $this->dynamic_callables[ $lower ] = true;
        }
    }

    public function is_magic_or_framework_method( string $name ): bool {
        $magic = [
            '__construct',
            '__destruct',
            '__call',
            '__callstatic',
            '__get',
            '__set',
            '__isset',
            '__unset',
            '__sleep',
            '__wakeup',
            '__serialize',
            '__unserialize',
            '__tostring',
            '__invoke',
            '__set_state',
            '__clone',
            '__debuginfo',
        ];
        return in_array( strtolower( $name ), $magic, true );
    }

    public function is_external_parent_override( array $method_info ): bool {
        $lower_class = strtolower( $method_info['class'] );
        $lower_name  = strtolower( $method_info['name'] );

        // Standard WordPress and PHP parent overrides
        $known_overrides = [
            'wp_widget'          => [ 'widget', 'update', 'form', 'is_preview' ],
            'wp_rest_controller' => [
                'register_routes',
                'get_items_permissions_check',
                'get_items',
                'get_item_permissions_check',
                'get_item',
                'create_item_permissions_check',
                'create_item',
                'update_item_permissions_check',
                'update_item',
                'delete_item_permissions_check',
                'delete_item',
                'prepare_item_for_response',
                'prepare_response_for_collection',
                'get_schema',
                'get_collection_params',
            ],
            'wp_list_table'      => [
                'get_columns',
                'get_sortable_columns',
                'prepare_items',
                'display_rows',
                'single_row',
                'column_default',
                'column_cb',
                'get_views',
                'extra_tablenav',
                'get_bulk_actions',
                'process_bulk_action',
            ],
        ];

        $ancestors = $this->ancestor_map[ $lower_class ] ?? [];
        foreach ( array_keys( $ancestors ) as $ancestor ) {
            if ( isset( $known_overrides[ $ancestor ] ) && in_array( $lower_name, $known_overrides[ $ancestor ], true ) ) {
                return true;
            }
        }

        return false;
    }

    public function is_interface_method_implementation( array $method_info ): bool {
        $lower_name  = strtolower( $method_info['name'] );
        $lower_class = strtolower( $method_info['class'] );

        $standard_interfaces = [
            'arrayaccess'       => [ 'offsetexists', 'offsetget', 'offsetset', 'offsetunset' ],
            'iteratoraggregate' => [ 'getiterator' ],
            'iterator'          => [ 'current', 'key', 'next', 'rewind', 'valid' ],
            'countable'         => [ 'count' ],
            'jsonserializable'  => [ 'jsonserialize' ],
        ];
        $ancestors = $this->ancestor_map[ $lower_class ] ?? [];
        foreach ( array_keys( $ancestors ) as $ancestor ) {
            if ( isset( $standard_interfaces[ $ancestor ] ) && in_array( $lower_name, $standard_interfaces[ $ancestor ], true ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{
     *     dead_methods: array<string, array>,
     *     test_only_methods: array<string, array>,
     *     alive_methods_count: int,
     *     dead_props: array<string, array>,
     *     test_only_props: array<string, array>,
     *     alive_props_count: int,
     *     dead_consts: array<string, array>,
     *     test_only_consts: array<string, array>,
     *     alive_consts_count: int,
     * }
     */
    public function classify(): array {
        $dead_methods        = [];
        $test_only_methods   = [];
        $alive_methods_count = 0;

        foreach ( $this->declared_methods as $fq => $info ) {
            $lower = strtolower( $info['name'] );
            $fq_lower = strtolower( $fq );

            if ( $this->is_magic_or_framework_method( $info['name'] ) || $this->is_interface_method_implementation( $info ) || $this->is_external_parent_override( $info ) ) {
                ++$alive_methods_count;
                continue;
            }

            if ( isset( $this->dynamic_callables[ $lower ] ) || isset( $this->dynamic_callables[ $fq_lower ] ) ) {
                ++$alive_methods_count;
                continue;
            }

            // Private methods only count if called on the declaring class or on a class that uses its trait
            if ( 'private' === $info['visibility'] ) {
                $prod_count = $this->prod_method_refs[ $fq_lower ] ?? 0;
                $test_count = $this->test_method_refs[ $fq_lower ] ?? 0;

                // If declared in a trait, also check using classes
                $lower_class = strtolower( $info['class'] );
                if ( isset( $this->trait_usage_map[ $lower_class ] ) ) {
                    foreach ( array_keys( $this->trait_usage_map[ $lower_class ] ) as $using_class ) {
                        $using_fq_lower = $using_class . '::' . $lower;
                        $prod_count += $this->prod_method_refs[ $using_fq_lower ] ?? 0;
                        $test_count += $this->test_method_refs[ $using_fq_lower ] ?? 0;
                    }
                }
            } else {
                $prod_count = ( $this->prod_method_refs[ $lower ] ?? 0 ) + ( $this->prod_method_refs[ $fq_lower ] ?? 0 );
                $test_count = ( $this->test_method_refs[ $lower ] ?? 0 ) + ( $this->test_method_refs[ $fq_lower ] ?? 0 );
            }

            if ( $prod_count > 0 ) {
                ++$alive_methods_count;
            } elseif ( $test_count > 0 ) {
                $test_only_methods[ $fq ] = array_merge( $info, [ 'prod_refs' => $prod_count, 'test_refs' => $test_count ] );
            } else {
                $dead_methods[ $fq ] = array_merge( $info, [ 'prod_refs' => $prod_count, 'test_refs' => $test_count ] );
            }
        }

        $dead_props        = [];
        $test_only_props   = [];
        $alive_props_count = 0;

        foreach ( $this->declared_properties as $fq => $info ) {
            $lower = strtolower( $info['name'] );
            $fq_lower = strtolower( $fq );

            // Private properties only count if accessed on declaring class or using class
            if ( 'private' === $info['visibility'] ) {
                $prod_count = $this->prod_prop_refs[ $fq_lower ] ?? 0;
                $test_count = $this->test_prop_refs[ $fq_lower ] ?? 0;

                $lower_class = strtolower( $info['class'] );
                if ( isset( $this->trait_usage_map[ $lower_class ] ) ) {
                    foreach ( array_keys( $this->trait_usage_map[ $lower_class ] ) as $using_class ) {
                        $using_fq_lower = $using_class . '::$' . $lower;
                        $prod_count += $this->prod_prop_refs[ $using_fq_lower ] ?? 0;
                        $test_count += $this->test_prop_refs[ $using_fq_lower ] ?? 0;
                    }
                }
            } else {
                $prod_count = ( $this->prod_prop_refs[ $lower ] ?? 0 ) + ( $this->prod_prop_refs[ $fq_lower ] ?? 0 );
                $test_count = ( $this->test_prop_refs[ $lower ] ?? 0 ) + ( $this->test_prop_refs[ $fq_lower ] ?? 0 );
            }

            if ( $prod_count > 0 ) {
                ++$alive_props_count;
            } elseif ( $test_count > 0 ) {
                $test_only_props[ $fq ] = array_merge( $info, [ 'prod_refs' => $prod_count, 'test_refs' => $test_count ] );
            } else {
                $dead_props[ $fq ] = array_merge( $info, [ 'prod_refs' => $prod_count, 'test_refs' => $test_count ] );
            }
        }

        $dead_consts        = [];
        $test_only_consts   = [];
        $alive_consts_count = 0;

        foreach ( $this->declared_constants as $fq => $info ) {
            $lower = strtolower( $info['name'] );
            $fq_lower = strtolower( $fq );

            $prod_count = ( $this->prod_const_refs[ $lower ] ?? 0 ) + ( $this->prod_const_refs[ $fq_lower ] ?? 0 );
            $test_count = ( $this->test_const_refs[ $lower ] ?? 0 ) + ( $this->test_const_refs[ $fq_lower ] ?? 0 );

            if ( $prod_count > 0 ) {
                ++$alive_consts_count;
            } elseif ( $test_count > 0 ) {
                $test_only_consts[ $fq ] = array_merge( $info, [ 'prod_refs' => $prod_count, 'test_refs' => $test_count ] );
            } else {
                $dead_consts[ $fq ] = array_merge( $info, [ 'prod_refs' => $prod_count, 'test_refs' => $test_count ] );
            }
        }

        return [
            'dead_methods'        => $dead_methods,
            'test_only_methods'   => $test_only_methods,
            'alive_methods_count' => $alive_methods_count,
            'dead_props'          => $dead_props,
            'test_only_props'     => $test_only_props,
            'alive_props_count'   => $alive_props_count,
            'dead_consts'         => $dead_consts,
            'test_only_consts'    => $test_only_consts,
            'alive_consts_count'  => $alive_consts_count,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function find_php_files( string $dir ): array {
        $files = [];
        $it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir ) );
        /** @var SplFileInfo $file */
        foreach ( $it as $file ) {
            if ( $file->isFile() && 'php' === strtolower( $file->getExtension() ) ) {
                $files[] = $file->getPathname();
            }
        }
        return $files;
    }
}
