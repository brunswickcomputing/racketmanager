<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Container;

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionUnionType;

/**
 * Every provider factory passing a Club, League or Finance port must pass the port its constructor parameter declares.
 *
 * All Club, League and Finance ports alias one shared service, so container tests cannot catch a wrong port; this parses the providers.
 */
final class Provider_Port_Contract_Test extends TestCase {
    private const PORT_PATTERN = '/\\\\(Club_[A-Za-z]+_Service_Interface|League_(Match_Query|Team_Query|View_State)_Interface|Invoice_(Query|Command)_Service_Interface|Charge_Service_Interface|Payment_Service_Interface)$/';

    public function test_providers_request_the_port_declared_by_each_constructor(): void {
        $root    = dirname( __DIR__, 4 ) . '/src/php';
        $files   = array();
        $found   = array();
        $counts  = array( 'club' => 0, 'league' => 0, 'finance' => 0 );
        $observed_ports = array();
        $parser  = ( new ParserFactory() )->createForNewestSupportedVersion();
        $finder  = new NodeFinder();
        $checked = 0;
        $iter    = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) );
        foreach ( $iter as $file ) {
            if ( str_ends_with( $file->getFilename(), 'Provider.php' ) ) {
                $files[] = $file->getPathname();
            }
        }
        foreach ( $files as $file ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
            $ast = $parser->parse( (string) file_get_contents( $file ) );
            self::assertNotNull( $ast, $file );
            $traverser = new NodeTraverser();
            $traverser->addVisitor( new NameResolver() );
            $ast = $traverser->traverse( $ast );
            foreach ( $finder->findInstanceOf( $ast, Node\Expr\New_::class ) as $new ) {
                if ( ! $new->class instanceof Node\Name ) {
                    continue;
                }
                foreach ( $new->args as $position => $arg ) {
                    $port = $this->requested_port( $arg );
                    if ( null === $port ) {
                        continue;
                    }
                    $where = basename( $file ) . ':' . $new->getStartLine() . ' ' . $new->class;
                    self::assertTrue( class_exists( $new->class->toString() ), "Unresolved class $where" );
                    $ctor = ( new ReflectionClass( $new->class->toString() ) )->getConstructor();
                    self::assertNotNull( $ctor, "No constructor $where" );
                    $param = $this->parameter_for( $ctor->getParameters(), $arg, $position );
                    self::assertNotNull( $param, "No matching constructor parameter $where" );
                    self::assertContains( $port, $this->declared_types( $param ), "$where \$" . $param->getName() . " must not receive $port" );
                    $found[ basename( $file ) ] = true;
                    $observed_ports[ $port ]    = true;

                    if ( str_contains( $port, '\\Club_' ) ) {
                        ++$counts['club'];
                    } elseif ( str_contains( $port, '\\League_' ) ) {
                        ++$counts['league'];
                    } elseif ( str_contains( $port, '\\Invoice_' ) || str_contains( $port, '\\Charge_' ) || str_contains( $port, '\\Payment_' ) ) {
                        ++$counts['finance'];
                    }
                    ++$checked;
                }
            }
        }
        self::assertGreaterThan( 25, $checked );
        self::assertGreaterThanOrEqual( 47, $counts['club'], 'Club port call sites checked' );
        self::assertGreaterThanOrEqual( 39, $counts['league'], 'League port call sites checked' );
        self::assertGreaterThanOrEqual( 20, $counts['finance'], 'Finance port call sites checked' );

        $expected_ports = array(
            'Racketmanager\Application\Club\Ports\Club_Query_Service_Interface',
            'Racketmanager\Application\Club\Ports\Club_Command_Service_Interface',
            'Racketmanager\Application\Club\Ports\Club_Role_Service_Interface',
            'Racketmanager\Application\Club\Ports\Club_Authorization_Service_Interface',
            'Racketmanager\Application\League\Ports\League_Match_Query_Interface',
            'Racketmanager\Application\League\Ports\League_Team_Query_Interface',
            'Racketmanager\Application\League\Ports\League_View_State_Interface',
            'Racketmanager\Application\Ports\Invoice_Query_Service_Interface',
            'Racketmanager\Application\Ports\Invoice_Command_Service_Interface',
            'Racketmanager\Application\Ports\Charge_Service_Interface',
            'Racketmanager\Application\Ports\Payment_Service_Interface',
        );
        foreach ( $expected_ports as $expected ) {
            self::assertArrayHasKey( $expected, $observed_ports, "Port $expected not observed" );
        }

        self::assertArrayHasKey( 'Admin_Screens_Service_Provider.php', $found );
        self::assertArrayHasKey( 'Admin_Service_Provider.php', $found );
        self::assertArrayHasKey( 'Club_Service_Provider.php', $found );
    }

    private function requested_port( Node\Arg $arg ): ?string {
        $call = $arg->value;
        if ( ! $call instanceof Node\Expr\MethodCall || ! $call->name instanceof Node\Identifier || 'get' !== $call->name->name ) {
            return null;
        }
        $target = $call->args[0]->value ?? null;
        if ( ! $target instanceof Node\Expr\ClassConstFetch || ! $target->class instanceof Node\Name ) {
            return null;
        }
        $name = '\\' . $target->class->toString();

        return 1 === preg_match( self::PORT_PATTERN, $name ) ? ltrim( $name, '\\' ) : null;
    }

    /**
     * @param \ReflectionParameter[] $params Constructor parameters.
     */
    private function parameter_for( array $params, Node\Arg $arg, int $position ): ?\ReflectionParameter {
        if ( null === $arg->name ) {
            return $params[ $position ] ?? null;
        }
        foreach ( $params as $param ) {
            if ( $param->getName() === $arg->name->name ) {
                return $param;
            }
        }

        return null;
    }

    /**
     * @return string[]
     */
    private function declared_types( \ReflectionParameter $param ): array {
        $type = $param->getType();
        if ( $type instanceof ReflectionNamedType ) {
            return array( $type->getName() );
        }
        if ( $type instanceof ReflectionUnionType ) {
            return array_map( static fn( ReflectionNamedType $t ): string => $t->getName(), $type->getTypes() );
        }

        return array();
    }
}
