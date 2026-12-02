<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Registration_Repository_Interface;
use Racketmanager\Domain\Communication\Ports\Message_Repository_Interface;
use Racketmanager\Domain\Communication\Ports\Results_Report_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface;
use Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Error_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Statistics_Repository_Interface;
use Racketmanager\Domain\Player\Ports\User_Repository_Interface;
use Racketmanager\Domain\Ports\Repository_Interface;
use Racketmanager\Domain\Result\Ports\Result_Repository_Interface;
use Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface;
use Racketmanager\Domain\Season\Ports\Season_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Entry_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use ReflectionClass;

final class Repository_Ports_Autoload_Test extends TestCase {
    private const array PORTS = [
        Repository_Interface::class,
        Club_Repository_Interface::class,
        Club_Role_Repository_Interface::class,
        Registration_Repository_Interface::class,
        Message_Repository_Interface::class,
        Results_Report_Repository_Interface::class,
        Competition_Repository_Interface::class,
        Event_Repository_Interface::class,
        League_Repository_Interface::class,
        League_Team_Repository_Interface::class,
        Charge_Repository_Interface::class,
        Invoice_Repository_Interface::class,
        Fixture_Repository_Interface::class,
        Rubber_Repository_Interface::class,
        Player_Error_Repository_Interface::class,
        Player_Repository_Interface::class,
        Player_Statistics_Repository_Interface::class,
        User_Repository_Interface::class,
        Result_Repository_Interface::class,
        Results_Checker_Repository_Interface::class,
        Season_Repository_Interface::class,
        Team_Repository_Interface::class,
        Tournament_Entry_Repository_Interface::class,
        Tournament_Repository_Interface::class,
    ];

    public function test_legacy_interfaces_are_identical_to_canonical_ports(): void {
        self::assertCount( 24, self::PORTS );
        foreach ( self::PORTS as $canonical ) {
            $legacy = 'Racketmanager\\Repositories\\Interfaces\\' . substr( $canonical, strrpos( $canonical, '\\' ) + 1 );
            self::assertTrue( interface_exists( $legacy ), $legacy );
            self::assertSame( $canonical, ( new ReflectionClass( $legacy ) )->getName() );
            $mock = $this->createStub( $canonical );
            self::assertInstanceOf( $legacy, $mock );

            $port_file = ( new ReflectionClass( $canonical ) )->getFileName();
            self::assertIsString( $port_file );
            $port_source = file_get_contents( $port_file );
            self::assertIsString( $port_source );
            preg_match_all( '/^use\s+([^;]+);/m', $port_source, $imports );
            foreach ( $imports[1] as $import ) {
                if ( str_starts_with( $import, 'Racketmanager\\' ) ) {
                    self::assertStringStartsWith( 'Racketmanager\\Domain\\', $import, "$canonical imports $import" );
                }
            }

            $shim_file = dirname( __DIR__, 3 ) . '/src/php/Repositories/Interfaces/' . substr( $legacy, strrpos( $legacy, '\\' ) + 1 ) . '.php';
            $shim_source = file_get_contents( $shim_file );
            self::assertIsString( $shim_source );
            self::assertStringContainsString( '@deprecated 11.0.0 Use \\' . $canonical, $shim_source );
            self::assertSame( 1, substr_count( $shim_source, 'class_alias(' ), $shim_file );
            self::assertDoesNotMatchRegularExpression( '/\binterface\s+\w+\s*(?:extends|\{)/', $shim_source );
        }
    }

    public function test_concrete_repositories_implement_canonical_ports(): void {
        foreach ( array_slice( self::PORTS, 1 ) as $canonical ) {
            $name = substr( $canonical, strrpos( $canonical, '\\' ) + 1, -strlen( '_Interface' ) );
            $repository = 'Racketmanager\\Repositories\\' . $name;
            self::assertTrue( class_exists( $repository ), $repository );
            self::assertContains( $canonical, ( new ReflectionClass( $repository ) )->getInterfaceNames(), $repository );
        }
    }

    public function test_production_autoload_without_test_bootstrap(): void {
        $autoload = dirname( __DIR__, 3 ) . '/vendor/autoload.php';
        $classes = [
            'Racketmanager\\Domain\\DTO\\Export\\Export_Criteria',
        ];
        foreach ( array_slice( self::PORTS, 1 ) as $canonical ) {
            $classes[] = 'Racketmanager\\Repositories\\' . substr( $canonical, strrpos( $canonical, '\\' ) + 1, -strlen( '_Interface' ) );
        }
        $classes[] = 'Racketmanager\\Services\\Competition\\Championship_League_Repository';
        $code = 'require $argv[1]; if ( ! class_exists( $argv[2] ) ) { exit( 1 ); }';
        $command = escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) . ' ' . escapeshellarg( $autoload );
        foreach ( $classes as $class ) {
            $output = [];
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec
            exec( $command . ' ' . escapeshellarg( $class ) . ' 2>&1', $output, $exit_code );
            self::assertSame( 0, $exit_code, "$class: " . implode( "\n", $output ) );
            self::assertEmpty( $output, "$class: Unexpected output: " . implode( "\n", $output ) );
        }
    }
}