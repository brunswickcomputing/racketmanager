<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Templates;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Services\View\Php_View_Renderer;

class Championship_Draw_Carousel_Test extends TestCase {
    private Shortcode_Template_Renderer $template_renderer;

    protected function setUp(): void {
        $template_path = defined( 'RACKETMANAGER_PATH' ) ? RACKETMANAGER_PATH . 'templates/' : dirname( __DIR__, 3 ) . '/templates/';
        $view_renderer = new Php_View_Renderer( $template_path );
        $this->template_renderer = new Shortcode_Template_Renderer(
            $view_renderer,
            new Club_Presenter(),
            new Player_Presenter()
        );
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function carousel_round_dates_provider(): array {
        $today = gmdate( 'Y-m-d' );
        $past2 = gmdate( 'Y-m-d', strtotime( '-2 days' ) );
        $past1 = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
        $future1 = gmdate( 'Y-m-d', strtotime( '+1 day' ) );
        $future2 = gmdate( 'Y-m-d', strtotime( '+2 days' ) );
        $future3 = gmdate( 'Y-m-d', strtotime( '+3 days' ) );

        return [
            'past, today, future selects today round' => [
                [
                    'quarter' => $past1,
                    'semi'    => $today,
                    'final'   => $future1,
                ],
                'Semi Final',
            ],
            'past, future, future selects first future round' => [
                [
                    'quarter' => $past1,
                    'semi'    => $future1,
                    'final'   => $future2,
                ],
                'Semi Final',
            ],
            'all past selects last round' => [
                [
                    'quarter' => $past2,
                    'semi'    => $past1,
                    'final'   => $past1,
                ],
                'Final',
            ],
            'all future selects first round' => [
                [
                    'quarter' => $future1,
                    'semi'    => $future2,
                    'final'   => $future3,
                ],
                'Quarter Final',
            ],
        ];
    }

    #[DataProvider( 'carousel_round_dates_provider' )]
    public function test_carousel_active_round_selection( array $round_dates, string $expected_active_round_name ): void {
        $league = (object) [
            'id'             => 1,
            'current_season' => [ 'name' => '2026' ],
            'seasons'        => [
                '2026' => [
                    'rounds' => array_map(
                        static fn( string $date ): object => (object) [ 'date' => $date ],
                        $round_dates
                    ),
                ],
            ],
        ];

        $finals = [
            (object) [ 'key' => 'quarter', 'name' => 'Quarter Final' ],
            (object) [ 'key' => 'semi', 'name' => 'Semi Final' ],
            (object) [ 'key' => 'final', 'name' => 'Final' ],
        ];

        $output = $this->template_renderer->render(
            'includes/championship-draw',
            [
                'league' => $league,
                'finals' => $finals,
            ],
            ''
        );

        // Verify exactly one carousel-item is active
        $this->assertSame( 1, substr_count( $output, 'carousel-item active' ) );

        // Match the active carousel item and verify its round title
        $matched = preg_match(
            '/<div class="carousel-item active">\s*<div class="knockout-carousel__header row">\s*<h4 class="d-block d-md-none">([^<]+)<\/h4>/',
            $output,
            $matches
        );

        $this->assertSame( 1, $matched, 'Active carousel item header could not be matched' );
        $this->assertSame( $expected_active_round_name, trim( $matches[1] ) );
    }
}
