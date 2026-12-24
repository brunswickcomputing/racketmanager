<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Routing;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Ports\Query_Vars_Interface;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Route_Mapper;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Url_Resolver;

final class Manage_Url_Resolver_Current_Section_Test extends TestCase {

    private function vars( array $values ): Query_Vars_Interface {
        return new class( $values ) implements Query_Vars_Interface {
            public function __construct( private array $values ) {}
            public function get( string $key, mixed $fallback = null ): mixed {
                return $this->values[ $key ] ?? $fallback;
            }
            public function has( string $key ): bool {
                return isset( $this->values[ $key ] );
            }
            public function set( string $key, mixed $value ): void {}
            public function all(): array {
                return $this->values;
            }
        };
    }

    public function test_returns_empty_outside_portal(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), $this->vars( array( 'rm_section' => 'cups' ) ), false );
        self::assertSame( '', $resolver->current_section() );
    }

    public function test_returns_section_in_portal(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), $this->vars( array( 'rm_manage' => '1', 'rm_section' => 'cups' ) ) );
        self::assertSame( 'cups', $resolver->current_section() );
    }

    public function test_normalises_case_and_whitespace(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), $this->vars( array( 'rm_manage' => '1', 'rm_section' => ' CUPS ' ) ) );
        self::assertSame( ( new Manage_Route_Mapper() )->normalize_section( ' CUPS ' ), $resolver->current_section() );
        self::assertSame( 'cups', $resolver->current_section() );
    }

    public function test_returns_empty_when_section_missing(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), $this->vars( array( 'rm_manage' => '1' ) ) );
        self::assertSame( '', $resolver->current_section() );
    }

    public function test_falls_back_to_get_query_var_when_query_vars_empty(): void {
        $GLOBALS['query_vars'] = array( 'rm_section' => ' Cups ' );
        try {
            $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), $this->vars( array( 'rm_manage' => '1' ) ) );
            self::assertSame( 'cups', $resolver->current_section() );
            $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), null, true );
            self::assertSame( 'cups', $resolver->current_section() );
        } finally {
            unset( $GLOBALS['query_vars'] );
        }
    }
}
