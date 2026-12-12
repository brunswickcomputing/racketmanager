<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Container;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionUnionType;

/**
 * Guards that providers resolve exactly the Competition, Tournament, Player or Event port a constructor declares.
 */
final class Provider_Port_Keys_Test extends TestCase {
    public function test_provider_get_keys_match_declared_competition_tournament_and_player_ports(): void {
        $root       = dirname( __DIR__, 4 ) . '/src/php';
        $providers  = array_merge(
            glob( $root . '/Services/Container/Providers/*.php' ) ?: array(),
            glob( $root . '/Presentation/*Provider*.php' ) ?: array(),
            glob( $root . '/Admin/*Provider*.php' ) ?: array()
        );
        $mismatches = array();
        $checked    = 0;
        foreach ( $providers as $file ) {
            $result     = $this->inspect_provider( (string) file_get_contents( $file ), $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
            $checked   += $result['checked'];
            $mismatches = array_merge( $mismatches, $result['mismatches'] );
        }
        $this->assertGreaterThan( 20, $checked );
        $this->assertSame( array(), $mismatches );
    }

    public function test_named_arguments_are_matched_to_constructor_parameters_by_name(): void {
        $code = <<<'PHP'
<?php
namespace Racketmanager\Tests\Unit\Services\Container;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Tests\Unit\Services\Container\Guard_Named_Arguments_Fixture;
new Guard_Named_Arguments_Fixture(
    tournament: $c->get(Tournament_Lookup_Interface::class),
    reader: $c->get(Competition_Lookup_Interface::class)
);
PHP;

        $result = $this->inspect_provider( $code, 'named-arguments fixture' );

        $this->assertSame( 2, $result['checked'] );
        $this->assertSame( array(), $result['mismatches'] );
    }

    public function test_named_argument_key_mismatch_is_reported(): void {
        $code = <<<'PHP'
<?php
namespace Racketmanager\Tests\Unit\Services\Container;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
new Guard_Named_Arguments_Fixture(
    tournament: $c->get(Competition_Lookup_Interface::class),
    reader: $c->get(Competition_Lookup_Interface::class)
);
PHP;

        $result = $this->inspect_provider( $code, 'named-arguments mismatch fixture' );

        $this->assertCount( 1, $result['mismatches'] );
        $this->assertStringContainsString( 'declares Racketmanager\\Application\\Tournament\\Ports\\Tournament_Lookup_Interface', $result['mismatches'][0] );
    }

    /**
     * Inspect constructor arguments that resolve Competition, Tournament, Player or Event ports through the provider container.
     *
     * @return array{checked: int, mismatches: array<int, string>}
     */
    private function inspect_provider( string $code, string $source ): array {
        preg_match( '/^namespace\s+([^;]+);/m', $code, $namespace_match );
        $namespace = $namespace_match[1] ?? '';
        preg_match_all( '/^use\s+([\w\\\\]+)(?:\s+as\s+(\w+))?;/m', $code, $uses, PREG_SET_ORDER );
        $imports = array();
        foreach ( $uses as $use ) {
            $name                = $use[2] ?? substr( strrchr( '\\' . $use[1], '\\' ), 1 );
            $imports[ $name ] = $use[1];
        }

        $tokens     = token_get_all( $code );
        $checked    = 0;
        $mismatches = array();
        foreach ( $tokens as $index => $token ) {
            if ( ! is_array( $token ) || T_NEW !== $token[0] ) {
                continue;
            }

            $class_index = $this->next_significant_token( $tokens, $index + 1 );
            if ( null === $class_index || ! is_array( $tokens[ $class_index ] ) ) {
                continue;
            }
            $class_token_id = $tokens[ $class_index ][0];
            if ( ! in_array( $class_token_id, array( T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED ), true ) ) {
                continue;
            }
            $class_name = $this->resolve_class_name( $tokens[ $class_index ][1], $imports, $namespace );
            $open_index = $this->next_significant_token( $tokens, $class_index + 1 );
            if ( null === $open_index || '(' !== $this->token_text( $tokens[ $open_index ] ) || ! class_exists( $class_name ) ) {
                continue;
            }

            $constructor = ( new ReflectionClass( $class_name ) )->getConstructor();
            if ( null === $constructor ) {
                continue;
            }
            $parameters      = $constructor->getParameters();
            $parameters_by_name = array();
            foreach ( $parameters as $position => $parameter ) {
                $parameters_by_name[ $parameter->getName() ] = $parameter;
            }

            $position = 0;
            foreach ( $this->split_arguments( $tokens, $open_index ) as $argument ) {
                $significant = array_values( array_filter( $argument, fn( mixed $part ): bool => ! $this->is_ignorable_token( $part ) ) );
                if ( empty( $significant ) ) {
                    continue;
                }

                $parameter = null;
                if ( count( $significant ) >= 2 && is_array( $significant[0] ) && T_STRING === $significant[0][0] && ':' === $this->token_text( $significant[1] ) ) {
                    $parameter = $parameters_by_name[ $significant[0][1] ] ?? null;
                } else {
                    $parameter = $parameters[ $position ] ?? null;
                    ++$position;
                }
                $argument_source = implode( '', array_map( $this->token_text( ... ), $argument ) );
                preg_match_all( '~\$c\s*->\s*get\s*\(\s*((?:\\\\)?[A-Za-z_][A-Za-z0-9_\\\\]*)\s*::\s*class\b~', $argument_source, $gets );
                foreach ( $gets[1] as $key ) {
                    $actual = $this->resolve_class_name( $key, $imports, $namespace );
                    $type   = $parameter?->getType();
                    $types  = match ( true ) {
                        $type instanceof ReflectionNamedType => array( $type->getName() ),
                        $type instanceof ReflectionUnionType => array_map( static fn( ReflectionNamedType $member ): string => $member->getName(), array_filter( $type->getTypes(), static fn( mixed $member ): bool => $member instanceof ReflectionNamedType ) ),
                        default => array(),
                    };
                    $port_types = array_values( array_filter( $types, static fn( string $name ): bool => (bool) preg_match( '~Application\\\\(Competition|Tournament|Player)\\\\Ports\\\\~', $name ) ) );
                    if ( empty( $port_types ) ) {
                        continue;
                    }

                    ++$checked;
                    if ( ! in_array( $actual, $port_types, true ) ) {
                        $expected = implode( ' or ', $port_types );
                        $mismatches[] = basename( $source ) . ": {$class_name} parameter " . ( $parameter?->getName() ?? 'unknown' ) . " declares {$expected} but gets {$actual}";
                    }
                }
            }
        }

        return array(
            'checked'    => $checked,
            'mismatches' => $mismatches,
        );
    }

    /**
     * Split a tokenized constructor argument list at commas on its outermost level.
     *
     * @param array<int, mixed> $tokens token_get_all result.
     * @return array<int, array<int, mixed>>
     */
    private function split_arguments( array $tokens, int $open_index ): array {
        $arguments = array();
        $argument  = array();
        $round     = 0;
        $square    = 0;
        $curly     = 0;

        for ( $index = $open_index + 1, $count = count( $tokens ); $index < $count; ++$index ) {
            $token = $tokens[ $index ];
            $text  = $this->token_text( $token );
            if ( ')' === $text ) {
                if ( 0 === $round && 0 === $square && 0 === $curly ) {
                    if ( ! empty( array_filter( $argument, fn( mixed $part ): bool => ! $this->is_ignorable_token( $part ) ) ) ) {
                        $arguments[] = $argument;
                    }
                    break;
                }
                --$round;
            } elseif ( '(' === $text ) {
                ++$round;
            } elseif ( ']' === $text ) {
                --$square;
            } elseif ( '[' === $text ) {
                ++$square;
            } elseif ( '}' === $text ) {
                --$curly;
            } elseif ( '{' === $text ) {
                ++$curly;
            } elseif ( ',' === $text && 0 === $round && 0 === $square && 0 === $curly ) {
                $arguments[] = $argument;
                $argument    = array();
                continue;
            }
            $argument[] = $token;
        }

        return $arguments;
    }

    /**
     * @param array<int, mixed> $tokens token_get_all result.
     */
    private function next_significant_token( array $tokens, int $start ): ?int {
        for ( $index = $start, $count = count( $tokens ); $index < $count; ++$index ) {
            if ( ! $this->is_ignorable_token( $tokens[ $index ] ) ) {
                return $index;
            }
        }
        return null;
    }

    private function is_ignorable_token( mixed $token ): bool {
        return is_array( $token ) && in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true );
    }

    private function token_text( mixed $token ): string {
        return is_array( $token ) ? $token[1] : $token;
    }

    /**
     * Resolve an imported or namespace-relative class name.
     *
     * @param array<string, string> $imports imported class names by alias.
     */
    private function resolve_class_name( string $name, array $imports, string $namespace ): string { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.namespaceFound
        if ( str_starts_with( $name, '\\' ) ) {
            return substr( $name, 1 );
        }
        $parts = explode( '\\', $name );
        if ( isset( $imports[ $parts[0] ] ) ) {
            array_shift( $parts );
            return $imports[ explode( '\\', $name )[0] ] . ( empty( $parts ) ? '' : '\\' . implode( '\\', $parts ) );
        }
        return ( '' === $namespace ? '' : $namespace . '\\' ) . $name;
    }
}

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class Guard_Named_Arguments_Fixture {
    public function __construct(
        public readonly \Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface $reader,
        public readonly \Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface $tournament,
    ) {
    }
}
