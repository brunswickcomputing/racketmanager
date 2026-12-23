<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Architecture\Support;

/**
 * Evaluates a Layer_Rule against scanned Source_File facts and returns every violation.
 */
final class Rule_Evaluator {
    /** @var array<string, array{methods: array<int,string>, parents: array<int,string>}>|null */
    private ?array $interface_index = null;

    public function __construct(
        private ?Function_Catalogue $catalogue = null,
    ) {
    }

    /**
     * @param array<string, Source_File> $files Scanned files keyed by plugin-root-relative path.
     *
     * @return array<int, Violation> Sorted by file then line.
     */
    public function evaluate( Layer_Rule $rule, array $files ): array {
        if ( Rule_Kind::UNRESOLVED_FUNCTION_CALL === $rule->kind && null === $this->catalogue ) {
            $evaluator = new self( Function_Catalogue::from_files( $files ) );

            return $evaluator->evaluate( $rule, $files );
        }

        if ( Rule_Kind::MAX_PORT_METHODS === $rule->kind ) {
            $this->interface_index = self::build_interface_index( $files );
        }

        $violations = [];
        foreach ( $files as $file ) {
            if ( ! $rule->applies_to( $file->path ) ) {
                continue;
            }
            foreach ( $this->evaluate_file( $rule, $file ) as $violation ) {
                $violations[] = $violation;
            }
        }

        usort(
            $violations,
            static fn( Violation $a, Violation $b ): int => [ $a->file, $a->line, $a->detail ] <=> [ $b->file, $b->line, $b->detail ]
        );

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    public function evaluate_file( Layer_Rule $rule, Source_File $file ): array {
        if ( Rule_Kind::NO_PARSE_ERRORS === $rule->kind ) {
            return $file->has_parse_error()
                ? [ $this->violation( $rule, $file, 1, 'parse error: ' . $file->parse_error ) ]
                : [];
        }

        // A file that failed to parse has no facts; the parse-error rule reports it instead.
        if ( $file->has_parse_error() ) {
            return [];
        }

        return match ( $rule->kind ) {
            Rule_Kind::FORBIDDEN_NAMESPACE_IMPORT       => $this->forbidden_imports( $rule, $file ),
            Rule_Kind::FORBIDDEN_FUNCTION_CALL          => $this->forbidden_function_calls( $rule, $file ),
            Rule_Kind::MAX_FUNCTION_CALLS_PER_CLASS     => $this->max_function_calls_per_class( $rule, $file ),
            Rule_Kind::MAX_PORT_METHODS                 => $this->max_port_methods( $rule, $file ),
            Rule_Kind::FORBIDDEN_GLOBAL                 => $this->forbidden_globals( $rule, $file ),
            Rule_Kind::FORBIDDEN_VARIABLE               => $this->forbidden_variables( $rule, $file ),
            Rule_Kind::FORBIDDEN_STATIC_CALL            => $this->forbidden_static_calls( $rule, $file ),
            Rule_Kind::FORBIDDEN_NEW                    => $this->forbidden_new( $rule, $file ),
            Rule_Kind::FORBIDDEN_CLASS_REFERENCE        => $this->forbidden_class_references( $rule, $file ),
            Rule_Kind::FORBIDDEN_DEPENDENCY             => $this->forbidden_dependencies( $rule, $file ),
            Rule_Kind::REQUIRE_STRICT_TYPES             => $this->require_strict_types( $rule, $file ),
            Rule_Kind::FORBIDDEN_CONSTRUCTOR_PARAM_TYPE => $this->forbidden_constructor_param_types( $rule, $file ),
            Rule_Kind::FORBIDDEN_OPTIONAL_CONSTRUCTOR_PARAM_TYPE => $this->forbidden_optional_constructor_param_types( $rule, $file ),
            Rule_Kind::FORBIDDEN_INCLUDE                => $this->forbidden_includes( $rule, $file ),
            Rule_Kind::NO_PARSE_ERRORS                  => [],
            Rule_Kind::FORBIDDEN_FALLBACK_NEW           => $this->forbidden_fallback_new( $rule, $file ),
            Rule_Kind::FORBIDDEN_PUBLIC_MUTABLE_PROPERTY => $this->forbidden_public_mutable_properties( $rule, $file ),
            Rule_Kind::FORBIDDEN_LITERAL_CONTAINER_KEY  => $this->forbidden_literal_container_keys( $rule, $file ),
            Rule_Kind::FORBIDDEN_STRING_LITERAL         => $this->forbidden_string_literals( $rule, $file ),
            Rule_Kind::REQUIRE_VARIABLE                 => $this->require_variables( $rule, $file ),
            Rule_Kind::FORBIDDEN_METHOD_DECLARATION     => $this->forbidden_method_declarations( $rule, $file ),
            Rule_Kind::UNRESOLVED_FUNCTION_CALL         => $this->unresolved_function_calls( $rule, $file ),
            Rule_Kind::FORBIDDEN_GLOBALS_WRITE          => $this->forbidden_globals_writes( $rule, $file ),
            Rule_Kind::FORBIDDEN_COALESCE_FALLBACK      => $this->forbidden_coalesce_fallbacks( $rule, $file ),
            Rule_Kind::FORBIDDEN_METHOD_CALL            => $this->forbidden_method_calls( $rule, $file ),
            Rule_Kind::CLOCK_READ                       => $this->clock_reads( $rule, $file ),
        };
    }

    /**
     * @return array<int, Violation>
     */
    private function forbidden_imports( Layer_Rule $rule, Source_File $file ): array {
        $patterns   = $this->patterns( $rule );
        $violations = [];
        foreach ( $file->imports as $import ) {
            if ( Name_Pattern::matches_any( $patterns, $import['name'] ) ) {
                $prefix       = 'class' === $import['kind'] ? 'use ' : 'use ' . $import['kind'] . ' ';
                $violations[] = $this->violation( $rule, $file, $import['line'], $prefix . $import['name'] );
            }
        }

        return $violations;
    }

    /**
     * One violation per interface under a `/Ports/` directory whose method count exceeds the threshold.
     *
     * @return array<int, Violation>
     */
    private function max_port_methods( Layer_Rule $rule, Source_File $file ): array {
        if ( ! str_contains( $file->path, '/Ports/' ) ) {
            return [];
        }
        $lines = [];
        foreach ( $file->declared_methods as $method ) {
            $owner = $method['class'];
            if ( null === $owner || ! in_array( $owner, $file->declared_interfaces, true ) ) {
                continue;
            }
            $lines[ $owner ] = min( $lines[ $owner ] ?? $method['line'], $method['line'] );
        }
        $index = $this->interface_index ?? self::build_interface_index( [ $file->path => $file ] );
        if ( 1 === count( $file->declared_interfaces ) && [] === $lines ) {
            $lines[ $file->declared_interfaces[0] ] = 1;
        }
        $violations = [];
        foreach ( $lines as $owner => $line ) {
            $count = count( self::effective_methods( $owner, $index, [] ) );
            if ( $count > $rule->threshold ) {
                $violations[] = new Violation(
                    $rule->id,
                    $file->path,
                    $line,
                    sprintf( '%s has %d methods (max %d)', $owner, $count, $rule->threshold ),
                    $count,
                    $owner . ' exceeds ' . $rule->threshold . ' methods'
                );
            }
        }

        return $violations;
    }

    /**
     * @param array<string, Source_File> $files
     *
     * @return array<string, array{methods: array<int,string>, parents: array<int,string>}>
     */
    private static function build_interface_index( array $files ): array {
        $index = [];
        foreach ( $files as $file ) {
            foreach ( $file->declared_interfaces as $interface ) {
                $index[ $interface ] = [ 'methods' => [], 'parents' => [] ];
            }
            foreach ( $file->declared_methods as $method ) {
                if ( null !== $method['class'] && isset( $index[ $method['class'] ] ) ) {
                    $index[ $method['class'] ]['methods'][] = $method['name'];
                }
            }
            if ( 1 === count( $file->declared_interfaces ) ) {
                foreach ( $file->class_references as $reference ) {
                    if ( 'extends' === $reference['context'] ) {
                        $index[ $file->declared_interfaces[0] ]['parents'][] = ltrim( $reference['class'], '\\' );
                    }
                }
            }
        }

        return $index;
    }

    /**
     * Distinct method names of a port including inherited ones.
     *
     * @param array<string, array{methods: array<int,string>, parents: array<int,string>}> $index
     * @param array<int,string>                                                           $seen
     *
     * @return array<int,string>
     */
    private static function effective_methods( string $port, array $index, array $seen ): array {
        if ( ! isset( $index[ $port ] ) || in_array( $port, $seen, true ) ) {
            return [];
        }
        $seen[]  = $port;
        $methods = $index[ $port ]['methods'];
        foreach ( $index[ $port ]['parents'] as $parent ) {
            $methods = array_merge( $methods, self::effective_methods( $parent, $index, $seen ) );
        }

        return array_values( array_unique( $methods ) );
    }

    /**
     * One violation per class (or per file when a call is outside any class) whose matching
     * function-call count exceeds the rule threshold. The key has no line number.
     *
     * @return array<int, Violation>
     */
    private function max_function_calls_per_class( Layer_Rule $rule, Source_File $file ): array {
        $patterns = $this->patterns( $rule );
        $excluded = $this->normalise_patterns( $rule->excluded_names );
        $counts   = [];
        $lines    = [];
        foreach ( $file->function_calls as $call ) {
            if ( null === $this->matched_call_name( $call, $patterns ) || null !== $this->matched_call_name( $call, $excluded ) ) {
                continue;
            }
            $owner            = $call['class'] ?? $file->path; // Calls outside any class are owned by the file path.
            $counts[ $owner ] = ( $counts[ $owner ] ?? 0 ) + 1;
            $lines[ $owner ]  = $lines[ $owner ] ?? $call['line'];
        }
        $violations = [];
        foreach ( $counts as $owner => $count ) {
            if ( $count > $rule->threshold ) {
                $violations[] = new Violation(
                    $rule->id,
                    $file->path,
                    $lines[ $owner ],
                    sprintf( '%s has %d calls (max %d)', $owner, $count, $rule->threshold ),
                    $count,
                    $owner . ' exceeds ' . $rule->threshold . ' calls'
                );
            }
        }

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    private function forbidden_function_calls( Layer_Rule $rule, Source_File $file ): array {
        $patterns   = $this->patterns( $rule );
        $violations = [];
        foreach ( $file->function_calls as $call ) {
            $matched = $this->matched_call_name( $call, $patterns );
            if ( null !== $matched ) {
                $violations[] = $this->violation( $rule, $file, $call['line'], $matched . '()' );
            }
        }

        return $violations;
    }

    /**
     * Resolved name first, then the global fallback; null when neither matches.
     *
     * @param array{name: string, fallback: ?string, line: int, class?: ?string} $call
     * @param array<mixed>                                                      $patterns
     */
    private function matched_call_name( array $call, array $patterns ): ?string {
        if ( Name_Pattern::matches_any( $patterns, $call['name'] ) ) {
            return $call['name'];
        }
        if ( null !== $call['fallback'] && Name_Pattern::matches_any( $patterns, $call['fallback'] ) ) {
            return $call['fallback'];
        }

        return null;
    }

    /**
     * @return array<int, Violation>
     */
    private function forbidden_globals( Layer_Rule $rule, Source_File $file ): array {
        $names      = $this->variable_names( $rule );
        $violations = [];
        foreach ( $file->globals as $global ) {
            if ( Name_Pattern::matches_any( $names, $global['name'] ) ) {
                $detail       = 'GLOBALS' === $global['via'] ? "\$GLOBALS['" . $global['name'] . "']" : 'global $' . $global['name'];
                $violations[] = $this->violation( $rule, $file, $global['line'], $detail );
            }
        }

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    private function forbidden_variables( Layer_Rule $rule, Source_File $file ): array {
        $names      = $this->variable_names( $rule );
        $violations = [];
        foreach ( $file->variables as $variable ) {
            if ( Name_Pattern::matches_any( $names, $variable['name'] ) ) {
                $violations[] = $this->violation( $rule, $file, $variable['line'], '$' . $variable['name'] );
            }
        }

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    private function clock_reads( Layer_Rule $rule, Source_File $file ): array {
        $violations = [];
        foreach ( $file->clock_reads as $read ) {
            $violations[] = $this->violation( $rule, $file, $read['line'], $read['detail'] );
        }

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    private function forbidden_method_calls( Layer_Rule $rule, Source_File $file ): array {
        $patterns   = $this->patterns( $rule );
        $violations = [];
        foreach ( $file->method_calls as $call ) {
            if ( Name_Pattern::matches_any( $patterns, $call['method'] ) ) {
                $violations[] = $this->violation( $rule, $file, $call['line'], '->' . $call['method'] . '()' );
            }
        }

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    private function forbidden_static_calls( Layer_Rule $rule, Source_File $file ): array {
        $classes = $this->keyed_patterns( $rule, 'classes' );
        $methods = $this->normalise_patterns( $rule->arguments['methods'] ?? [] );

        $violations = [];
        $calls = $file->static_calls;
        if ( in_array( '*', $classes, true ) ) {
            $calls = array_merge( $calls, $file->dynamic_static_calls );
        }
        foreach ( $calls as $call ) {
            if ( [] !== $classes && ! Name_Pattern::matches_any( $classes, $call['class'] ) ) {
                continue;
            }
            if ( [] !== $methods && ( null === $call['method'] || ! Name_Pattern::matches_any( $methods, $call['method'] ) ) ) {
                continue;
            }
            $violations[] = $this->violation( $rule, $file, $call['line'], $call['class'] . '::' . ( $call['method'] ?? '{expr}' ) . '()' );
        }

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    private function forbidden_new( Layer_Rule $rule, Source_File $file ): array {
        $patterns   = $this->patterns( $rule );
        $violations = [];
        foreach ( $file->new_targets as $target ) {
            if ( Name_Pattern::matches_any( $patterns, $target['class'] ) ) {
                $violations[] = $this->violation( $rule, $file, $target['line'], 'new ' . $target['class'] );
            }
        }

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    private function forbidden_class_references( Layer_Rule $rule, Source_File $file ): array {
        $patterns   = $this->keyed_patterns( $rule, 'classes' );
        $contexts   = $this->normalise_patterns( $rule->arguments['contexts'] ?? [] );
        $violations = [];
        foreach ( $file->class_references as $reference ) {
            if ( [] !== $contexts && ! Name_Pattern::matches_any( $contexts, $reference['context'] ) ) {
                continue;
            }
            if ( Name_Pattern::matches_any( $patterns, $reference['class'] ) ) {
                $violations[] = $this->violation( $rule, $file, $reference['line'], $reference['context'] . ' ' . $reference['class'] );
            }
        }

        return $violations;
    }

    /**
     * One violation per distinct forbidden class the file references, reported at its first occurrence.
     *
     * @return array<int, Violation>
     */
    private function forbidden_dependencies( Layer_Rule $rule, Source_File $file ): array {
        $patterns   = $this->patterns( $rule );
        $violations = [];
        foreach ( $file->class_references as $reference ) {
            $class = ltrim( $reference['class'], '\\' );
            if ( isset( $violations[ $class ] ) || ! Name_Pattern::matches_any( $patterns, $class ) ) {
                continue;
            }
            $violations[ $class ] = $this->violation( $rule, $file, $reference['line'], 'depends on ' . $class );
        }

        return array_values( $violations );
    }

    /**
     * @return array<int, Violation>
     */
    private function require_strict_types( Layer_Rule $rule, Source_File $file ): array {
        return $file->strict_types ? [] : [ $this->violation( $rule, $file, 1, 'missing declare(strict_types=1)' ) ];
    }

    /**
     * @return array<int, Violation>
     */
    private function forbidden_constructor_param_types( Layer_Rule $rule, Source_File $file ): array {
        $patterns   = $this->patterns( $rule );
        $violations = [];
        foreach ( $file->constructor_params as $param ) {
            if ( Name_Pattern::any_subject_matches( $patterns, $param['types'] ) ) {
                $class        = null === $param['class'] ? '' : $param['class'];
                $detail       = sprintf( '%s::__construct($%s: %s)', $class, $param['param'], $param['type'] ?? 'mixed' );
                $violations[] = $this->violation( $rule, $file, $param['line'], $detail );
            }
        }

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    private function forbidden_optional_constructor_param_types( Layer_Rule $rule, Source_File $file ): array {
        $patterns   = $this->patterns( $rule );
        $violations = [];
        foreach ( $file->constructor_params as $param ) {
            if ( ! $param['nullable'] && ! $param['defaulted'] ) {
                continue;
            }
            $types = array_values( array_filter( $param['types'], static fn( string $type ): bool => 'null' !== strtolower( $type ) ) );
            if ( Name_Pattern::any_subject_matches( $patterns, $types ) ) {
                $class        = null === $param['class'] ? '' : $param['class'];
                $detail       = sprintf( '%s::__construct($%s: %s)%s', $class, $param['param'], $param['type'] ?? 'mixed', $param['defaulted'] ? ' with default' : '' );
                $violations[] = $this->violation( $rule, $file, $param['line'], $detail );
            }
        }

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    private function forbidden_includes( Layer_Rule $rule, Source_File $file ): array {
        $patterns   = $this->patterns( $rule );
        $violations = [];
        foreach ( $file->includes as $include ) {
            if ( Name_Pattern::matches_any( $patterns, $include['target'] ) ) {
                $violations[] = $this->violation( $rule, $file, $include['line'], $include['kind'] . ' ' . $include['target'] );
            }
        }

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    private function forbidden_fallback_new( Layer_Rule $rule, Source_File $file ): array {
        $patterns   = $this->patterns( $rule );
        $violations = [];
        foreach ( $file->fallback_news as $fallback ) {
            if ( Name_Pattern::matches_any( $patterns, $fallback['class'] ) ) {
                $violations[] = $this->violation( $rule, $file, $fallback['line'], '?? new ' . $fallback['class'] );
            }
        }

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    private function forbidden_public_mutable_properties( Layer_Rule $rule, Source_File $file ): array {
        $violations = [];
        foreach ( $file->public_properties as $property ) {
            if ( $property['readonly'] || $property['static'] || $property['restricted_set'] ) {
                continue;
            }
            $class        = null === $property['class'] ? '{anonymous}' : self::short_name( $property['class'] );
            $violations[] = $this->violation( $rule, $file, $property['line'], $class . '::$' . $property['name'] );
        }

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    private function forbidden_literal_container_keys( Layer_Rule $rule, Source_File $file ): array {
        $receivers = $this->normalise_patterns( $rule->arguments['receivers'] ?? [] );
        $methods   = $this->normalise_patterns( $rule->arguments['methods'] ?? [] );

        $violations = [];
        foreach ( $file->literal_key_method_calls as $call ) {
            if ( [] !== $receivers && ! Name_Pattern::matches_any( $receivers, $call['receiver'] ) ) {
                continue;
            }
            if ( [] !== $methods && ! Name_Pattern::matches_any( $methods, $call['method'] ) ) {
                continue;
            }
            $detail       = sprintf( "%s->%s('%s')", $call['receiver'], $call['method'], $call['key'] );
            $violations[] = $this->violation( $rule, $file, $call['line'], $detail );
        }

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    private function forbidden_string_literals( Layer_Rule $rule, Source_File $file ): array {
        $violations = [];
        foreach ( $file->string_literals as $literal ) {
            if ( ! empty( $literal['is_key'] ) ) {
                continue;
            }
            if ( in_array( strtolower( $literal['value'] ), $rule->arguments, true ) ) {
                $violations[] = $this->violation( $rule, $file, $literal['line'], "'" . $literal['value'] . "'" );
            }
        }

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    private function require_variables( Layer_Rule $rule, Source_File $file ): array {
        $present    = $file->variable_names();
        $violations = [];
        foreach ( $this->variable_names( $rule ) as $name ) {
            if ( ! in_array( $name, $present, true ) ) {
                $violations[] = $this->violation( $rule, $file, 1, 'missing $' . $name );
            }
        }

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    private function forbidden_method_declarations( Layer_Rule $rule, Source_File $file ): array {
        $allowed    = $this->keyed_patterns( $rule, 'allowed' );
        $violations = [];
        foreach ( $file->declared_methods as $method ) {
            if ( 'public' !== $method['visibility'] ) {
                continue;
            }

            $is_seam = $method['has_test_docblock'] || $method['resets_static_state'];
            if ( ! $is_seam ) {
                continue;
            }

            $class     = $method['class'] ?? '';
            $fq_method = '' !== $class ? $class . '::' . $method['name'] : $method['name'];

            if ( [] !== $allowed && Name_Pattern::matches_any( $allowed, $fq_method ) ) {
                continue;
            }

            $reasons = [];
            if ( $method['has_test_docblock'] ) {
                $reasons[] = 'documented test seam';
            }
            if ( $method['resets_static_state'] ) {
                $reasons[] = 'resets static state';
            }

            $detail       = sprintf( '%s() (test seam: %s)', $fq_method, implode( ', ', $reasons ) );
            $violations[] = $this->violation( $rule, $file, $method['line'], $detail );
        }

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    private function unresolved_function_calls( Layer_Rule $rule, Source_File $file ): array {
        $catalogue  = $this->catalogue ?? Function_Catalogue::from_files( [ $file->path => $file ] );
        $allow      = $this->keyed_patterns( $rule, 'allow' );
        $violations = [];

        foreach ( $file->function_calls as $call ) {
            if ( $catalogue->is_resolved( $call['name'], $call['fallback'], $allow ) ) {
                continue;
            }

            $detail       = ( $call['fallback'] ?? $call['name'] ) . '()';
            $violations[] = $this->violation( $rule, $file, $call['line'], $detail );
        }

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    private function forbidden_globals_writes( Layer_Rule $rule, Source_File $file ): array {
        $names      = $this->variable_names( $rule );
        $violations = [];
        foreach ( $file->globals_writes as $write ) {
            if ( [] === $names || Name_Pattern::matches_any( $names, $write['name'] ) ) {
                $detail       = '{expr}' === $write['name']
                    ? '$GLOBALS[{expr}] ='
                    : "\$GLOBALS['" . $write['name'] . "'] =";
                $violations[] = $this->violation( $rule, $file, $write['line'], $detail );
            }
        }

        return $violations;
    }

    /**
     * @return array<int, Violation>
     */
    private function forbidden_coalesce_fallbacks( Layer_Rule $rule, Source_File $file ): array {
        $allow      = array_map( static fn( string $name ): string => ltrim( $name, '$' ), $this->keyed_patterns( $rule, 'allow' ) );
        $violations = [];
        foreach ( $file->coalesce_fallbacks as $fallback ) {
            if ( [] !== $allow && Name_Pattern::matches_any( $allow, $fallback['root_variable'] ) ) {
                continue;
            }

            $detail       = '?? ' . $fallback['expr'];
            $violations[] = $this->violation( $rule, $file, $fallback['line'], $detail );
        }

        return $violations;
    }

    private static function short_name( string $fqcn ): string {
        $position = strrpos( $fqcn, '\\' );

        return false === $position ? $fqcn : substr( $fqcn, $position + 1 );
    }

    private function violation( Layer_Rule $rule, Source_File $file, int $line, string $detail ): Violation {
        return new Violation( $rule->id, $file->path, $line, $detail );
    }

    /**
     * @return array<int,string>
     */
    private function patterns( Layer_Rule $rule ): array {
        return $this->normalise_patterns( $rule->arguments );
    }

    /**
     * Patterns for kinds that accept either a plain list or a keyed map (`['classes' => [...], …]`).
     *
     * @return array<int,string>
     */
    private function keyed_patterns( Layer_Rule $rule, string $key ): array {
        return $this->normalise_patterns( $rule->arguments[ $key ] ?? ( array_is_list( $rule->arguments ) ? $rule->arguments : [] ) );
    }

    /**
     * Variable-name arguments may be written with or without the `$` sigil.
     *
     * @return array<int,string>
     */
    private function variable_names( Layer_Rule $rule ): array {
        return array_map( static fn( string $name ): string => ltrim( $name, '$' ), $this->patterns( $rule ) );
    }

    /**
     * @param array<mixed> $arguments
     *
     * @return array<int,string>
     */
    private function normalise_patterns( array $arguments ): array {
        $patterns = [];
        foreach ( $arguments as $argument ) {
            if ( is_string( $argument ) && '' !== $argument ) {
                $patterns[] = $argument;
            }
        }

        return $patterns;
    }
}
