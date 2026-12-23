<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Templates;

use PHPUnit\Framework\TestCase;

class Fixture_Header_Status_Tooltip_Test extends TestCase {
    private string $template_path;

    protected function setUp(): void {
        parent::setUp();
        $this->template_path = dirname( __DIR__, 3 ) . '/templates/match/fragments/header.php';
    }

    private function render( array $props ): string {
        $vm = new class( $props ) {
            public function __construct( private array $props ) {}
            public function __get( string $name ): mixed {
                return $this->props[ $name ] ?? '';
            }
            public function __isset( string $name ): bool {
                return isset( $this->props[ $name ] );
            }
        };
        ob_start();
        include $this->template_path;
        return (string) ob_get_clean();
    }

    public function test_message_without_description_renders_no_tooltip(): void {
        $html = $this->render( [ 'status_message' => 'Postponed', 'status_description' => null ] );

        $this->assertStringContainsString( 'Postponed', $html );
        $this->assertStringContainsString( 'match__message match-warning', $html );
        $this->assertStringNotContainsString( 'data-bs-toggle="tooltip"', $html );
        $this->assertStringNotContainsString( 'data-bs-title', $html );
    }

    public function test_message_with_description_renders_tooltip(): void {
        $html = $this->render( [ 'status_message' => 'Walkover', 'status_description' => 'Team A conceded' ] );

        $this->assertStringContainsString( 'Walkover', $html );
        $this->assertStringContainsString( 'data-bs-toggle="tooltip"', $html );
        $this->assertStringContainsString( 'data-bs-title="Team A conceded"', $html );
    }

    public function test_no_message_renders_no_status_block(): void {
        $html = $this->render( [ 'status_message' => null, 'status_description' => 'ignored' ] );

        $this->assertStringNotContainsString( 'match__message', $html );
        $this->assertStringNotContainsString( 'data-bs-toggle="tooltip"', $html );
    }
}
