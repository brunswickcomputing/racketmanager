<?php

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Shortcodes;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Fixture_Shortcode_Controller;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Fixture_Shortcode_Adapter;

class Fixture_Shortcode_Controller_Test extends TestCase {
    public function test_handle_delegates_to_injected_adapter(): void {
        $adapter = $this->createMock(Fixture_Shortcode_Adapter::class);
            
        $atts = ['match_id' => 123];
        $adapter->expects( $this->once() )
            ->method('handle')
            ->with($atts)
            ->willReturn('html output');
            
        $controller = new Fixture_Shortcode_Controller($adapter);
        $result = $controller->handle($atts);
        
        $this->assertEquals('html output', $result);
    }
}
