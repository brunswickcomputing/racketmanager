<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\DTOs\Competition_Page_Result;
use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Competition_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;

require_once __DIR__ . '/../../../wp-stubs.php';

final class Competition_Shortcode_Presenter_Error_Test extends TestCase {
    public function test_query_error_code_is_rendered_as_text(): void {
        $captured = null;
        $renderer = $this->createStub( View_Renderer_Interface::class );
        $renderer->method( 'render_to_string' )->willReturnCallback(
            static function ( string $template, array $args, array $vars ) use ( &$captured ): string {
                $captured = $vars;
                return 'ok';
            }
        );
        $presenter = new Competition_Shortcode_Presenter(
            $renderer,
            $this->createStub( Club_Presenter::class ),
            $this->createStub( Player_Presenter::class )
        );

        $presenter->render( Competition_Page_Result::error( Query_Error::NO_SEASONS_FOUND_FOR_COMPETITION->value ) );

        $this->assertSame( 'No seasons found for competition', $captured['msg'] );
    }
}
