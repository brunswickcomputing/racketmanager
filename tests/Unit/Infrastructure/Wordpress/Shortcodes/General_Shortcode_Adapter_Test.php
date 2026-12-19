<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Shortcodes;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Tests\Helpers\Creates_Test_Container;
use Racketmanager\Application\General\Queries\Get_Alert_Handler;
use Racketmanager\Application\General\Queries\Get_Favourites_Handler;
use Racketmanager\Application\General\Queries\Get_Favourites_Query;
use Racketmanager\Application\General\Queries\Get_Invoice_Handler;
use Racketmanager\Application\General\Queries\Get_Memberships_Handler;
use Racketmanager\Application\General\Queries\Get_Memberships_Query;
use Racketmanager\Application\General\Queries\Get_Player_Handler;
use Racketmanager\Application\General\Queries\Get_Player_Search_Handler;
use Racketmanager\Application\General\Queries\Get_Players_Handler;
use Racketmanager\Application\General\Queries\Get_Players_Query;
use Racketmanager\Application\General\Queries\Get_Purchase_Order_Handler;
use Racketmanager\Application\General\Queries\Get_Team_Order_Handler;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\General_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Presentation\Presenters\Invoice_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Application\General\DTOs\Alert_Result;
use Racketmanager\Application\General\DTOs\Favourites_Result;
use Racketmanager\Application\General\DTOs\Invoice_Result;
use Racketmanager\Application\General\DTOs\Memberships_Result;
use Racketmanager\Application\General\DTOs\Player_Result;
use Racketmanager\Application\General\DTOs\Player_Search_Result;
use Racketmanager\Application\General\DTOs\Players_Result;
use Racketmanager\Application\General\DTOs\Purchase_Order_Result;
use Racketmanager\Application\General\DTOs\Team_Order_Result;
use Racketmanager\Presentation\View_Models\Shortcode_View_Model;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;

#[AllowMockObjectsWithoutExpectations]
class General_Shortcode_Adapter_Test extends TestCase {
    use Creates_Test_Container;

    private General_Shortcode_Adapter $adapter;
    private Get_Players_Handler $players_handler;
    private Get_Player_Handler $player_handler;
    private Get_Favourites_Handler $favourites_handler;
    private Get_Invoice_Handler $invoice_handler;
    private Get_Purchase_Order_Handler $purchase_order_handler;
    private Get_Memberships_Handler $memberships_handler;
    private Get_Player_Search_Handler $player_search_handler;
    private Get_Team_Order_Handler $team_order_handler;
    private Get_Alert_Handler $alert_handler;
    private Shortcode_View_Presenter $view_presenter;
    private Shortcode_Template_Renderer $template_renderer;

    protected function setUp(): void {
        parent::setUp();

        $this->players_handler        = $this->createStub( Get_Players_Handler::class );
        $this->player_handler         = $this->createStub( Get_Player_Handler::class );
        $this->favourites_handler     = $this->createStub( Get_Favourites_Handler::class );
        $this->invoice_handler        = $this->createStub( Get_Invoice_Handler::class );
        $this->purchase_order_handler = $this->createStub( Get_Purchase_Order_Handler::class );
        $this->memberships_handler    = $this->createStub( Get_Memberships_Handler::class );
        $this->player_search_handler  = $this->createStub( Get_Player_Search_Handler::class );
        $this->team_order_handler     = $this->createStub( Get_Team_Order_Handler::class );
        $this->alert_handler          = $this->createStub( Get_Alert_Handler::class );
        $this->view_presenter         = $this->createMock( Shortcode_View_Presenter::class );
        $this->template_renderer      = $this->createMock( Shortcode_Template_Renderer::class );

        $this->adapter = new General_Shortcode_Adapter(
            view_presenter: $this->view_presenter,
            players_handler: $this->players_handler,
            player_handler: $this->player_handler,
            favourites_handler: $this->favourites_handler,
            invoice_handler: $this->invoice_handler,
            purchase_order_handler: $this->purchase_order_handler,
            memberships_handler: $this->memberships_handler,
            player_search_handler: $this->player_search_handler,
            team_order_handler: $this->team_order_handler,
            alert_handler: $this->alert_handler,
            player_presenter: new Player_Presenter(),
            invoice_presenter: new Invoice_Presenter(),
            request: new Wp_Http_Request(),
            template_renderer: $this->template_renderer
        );
    }

    public function test_show_players_renders_via_handler(): void {
        $result = new Players_Result( players: [ 'p1' ], search_string: 'test', template: 'custom' );
        $this->players_handler->method( 'handle' )->willReturn( $result );

        $this->template_renderer
            ->expects( $this->once() )
            ->method( 'render' )
            ->with( 'players-list', [ 'players' => [ 'p1' ] ] )
            ->willReturn( 'RENDERED_LIST' );

        $this->view_presenter
            ->expects( $this->once() )
            ->method( 'render' )
            ->with(
                $this->callback(
                    function ( Shortcode_View_Model $vm ) {
                        return 'players-custom' === $vm->template &&
                          isset( $vm->vars['search_results'] ) &&
                          'RENDERED_LIST' === $vm->vars['search_results'];
                    }
                )
            )
            ->willReturn( '<div class="players-list"></div>' );

        $output = $this->adapter->show_players( [ 'template' => 'custom' ] );
        $this->assertSame( '<div class="players-list"></div>', $output );
    }

    public function test_show_players_renders_empty_search_results(): void {
        $this->players_handler->method( 'handle' )->willReturn( new Players_Result( search_string: 'No Match' ) );
        $this->template_renderer
            ->expects( $this->once() )
            ->method( 'render' )
            ->with( 'players-list', [ 'players' => [] ] )
            ->willReturn( '<p>No players found</p>' );

        $this->view_presenter
            ->expects( $this->once() )
            ->method( 'render' )
            ->with(
                $this->callback(
                    function ( Shortcode_View_Model $vm ) {
                        return 'players' === $vm->template
                        && '<p>No players found</p>' === ( $vm->vars['search_results'] ?? null );
                    }
                )
            )
            ->willReturn( '<div class="players">No players found</div>' );

        $this->assertSame( '<div class="players">No players found</div>', $this->adapter->show_players() );
    }

    public function test_show_players_does_not_render_players_list_when_both_players_and_search_string_are_empty(): void {
        $this->players_handler->method( 'handle' )->willReturn( new Players_Result( players: [], search_string: '' ) );
        $this->template_renderer
            ->expects( $this->never() )
            ->method( 'render' );

        $this->view_presenter
            ->expects( $this->once() )
            ->method( 'render' )
            ->with(
                $this->callback(
                    function ( Shortcode_View_Model $vm ) {
                        return 'players' === $vm->template
                            && null === ( $vm->vars['search_results'] ?? null );
                    }
                )
            )
            ->willReturn( '<div class="players">Directory</div>' );

        $this->assertSame( '<div class="players">Directory</div>', $this->adapter->show_players() );
    }

    public function test_show_players_handles_null_template_renderer(): void {
        $adapter = new General_Shortcode_Adapter(
            view_presenter: $this->view_presenter,
            players_handler: $this->players_handler,
            player_handler: $this->player_handler,
            favourites_handler: $this->favourites_handler,
            invoice_handler: $this->invoice_handler,
            purchase_order_handler: $this->purchase_order_handler,
            memberships_handler: $this->memberships_handler,
            player_search_handler: $this->player_search_handler,
            team_order_handler: $this->team_order_handler,
            alert_handler: $this->alert_handler,
            player_presenter: new Player_Presenter(),
            invoice_presenter: new Invoice_Presenter(),
            request: new Wp_Http_Request(),
            template_renderer: null
        );

        $this->players_handler->method( 'handle' )->willReturn( new Players_Result( players: [ 'p1' ], search_string: 'Smith' ) );

        $this->view_presenter
            ->expects( $this->once() )
            ->method( 'render' )
            ->with(
                $this->callback(
                    function ( Shortcode_View_Model $vm ) {
                        return 'players' === $vm->template
                            && null === ( $vm->vars['search_results'] ?? null );
                    }
                )
            )
            ->willReturn( '<div class="players">Directory</div>' );

        $this->assertSame( '<div class="players">Directory</div>', $adapter->show_players() );
    }

    public function test_show_player_renders_via_handler(): void {
        $this->player_handler
            ->method( 'handle' )
            ->willReturn( new Player_Result() );
        $this->view_presenter
            ->method( 'render' )
            ->willReturn( '<div class="player-profile">John Doe</div>' );

        $output = $this->adapter->show_player( [ 'player_id' => 'john-doe' ] );
        $this->assertSame( '<div class="player-profile">John Doe</div>', $output );
    }

    public function test_show_favourites_renders_via_handler(): void {
        $this->favourites_handler
            ->method( 'handle' )
            ->willReturn( new Favourites_Result() );
        $this->view_presenter
            ->method( 'render' )
            ->willReturn( '<div class="favourites">Favs</div>' );

        $output = $this->adapter->show_favourites( [] );
        $this->assertSame( '<div class="favourites">Favs</div>', $output );
    }

    public function test_show_invoice_renders_via_handler(): void {
        $this->invoice_handler
            ->method( 'handle' )
            ->willReturn( new Invoice_Result() );
        $this->view_presenter
            ->method( 'render' )
            ->willReturn( '<div class="invoice">INV-100</div>' );

        $output = $this->adapter->show_invoice( [ 'id' => 100 ] );
        $this->assertSame( '<div class="invoice">INV-100</div>', $output );
    }

    public function test_show_purchase_order_renders_via_handler(): void {
        $this->purchase_order_handler
            ->method( 'handle' )
            ->willReturn( new Purchase_Order_Result() );
        $this->view_presenter
            ->method( 'render' )
            ->willReturn( '<div class="po-modal">PO</div>' );

        $output = $this->adapter->show_purchase_order( [ 'id' => 100, 'modal' => 'true' ] );
        $this->assertSame( '<div class="po-modal">PO</div>', $output );
    }

    public function test_show_purchase_order_renders_modal_error(): void {
        $this->purchase_order_handler->method( 'handle' )->willReturn( Purchase_Order_Result::error( 'Invoice not found' ) );
        $this->view_presenter
            ->expects( $this->once() )
            ->method( 'render' )
            ->with(
                $this->callback(
                    function ( Shortcode_View_Model $vm ) {
                        return $vm->is_error()
                        && 'Invoice not found' === $vm->error_message
                        && 'modal' === $vm->error_variant;
                    }
                )
            )
            ->willReturn( '<div class="alert-modal">Invoice not found</div>' );

        $this->assertSame(
            '<div class="alert-modal">Invoice not found</div>',
            $this->adapter->show_purchase_order( [ 'id' => 100, 'modal' => 'true' ] )
        );
    }

    public function test_show_memberships_renders_via_handler(): void {
        $this->memberships_handler
            ->method( 'handle' )
            ->willReturn( new Memberships_Result( template: 'custom' ) );
        $this->view_presenter
            ->expects( $this->once() )
            ->method( 'render' )
            ->with(
                $this->callback(
                    function ( Shortcode_View_Model $vm ) {
                        return 'player-clubs-custom' === $vm->template
                        && [ 'clubs' => [], 'clubs_archive' => [] ] === $vm->vars
                        && 'account' === $vm->template_type;
                    }
                )
            )
            ->willReturn( '<div class="memberships">Clubs</div>' );

        $output = $this->adapter->show_memberships( [] );
        $this->assertSame( '<div class="memberships">Clubs</div>', $output );
    }

    public function test_show_player_search_renders_via_handler(): void {
        $this->player_search_handler
            ->method( 'handle' )
            ->willReturn( new Player_Search_Result() );
        $this->view_presenter
            ->method( 'render' )
            ->willReturn( '<div class="player-search">Results</div>' );

        $output = $this->adapter->show_player_search( [ 'search' => 'Smith' ] );
        $this->assertSame( '<div class="player-search">Results</div>', $output );
    }

    public function test_show_team_order_renders_via_handler(): void {
        $this->team_order_handler
            ->method( 'handle' )
            ->willReturn( new Team_Order_Result() );
        $this->view_presenter
            ->method( 'render' )
            ->willReturn( '<div class="team-order">Order</div>' );

        $output = $this->adapter->show_team_order( [] );
        $this->assertSame( '<div class="team-order">Order</div>', $output );
    }

    public function test_show_team_order_supplies_event_types_and_age_groups(): void {
        $this->team_order_handler
            ->method( 'handle' )
            ->willReturn( new Team_Order_Result() );
        $captured = null;
        $this->view_presenter
            ->method( 'render' )
            ->willReturnCallback(
                static function ( $vm ) use ( &$captured ): string {
                    $captured = $vm;
                    return 'x';
                }
            );

        $this->adapter->show_team_order( [] );

        $this->assertSame( \Racketmanager\Infrastructure\Wordpress\Messages\Event_Type_Lookup::all(), $captured->vars['event_types'] );
        $this->assertSame( \Racketmanager\Infrastructure\Wordpress\Messages\Age_Group_Lookup::all(), $captured->vars['age_groups'] );
    }

    public function test_show_alert_renders_via_handler(): void {
        $this->alert_handler
            ->method( 'handle' )
            ->willReturn( new Alert_Result() );
        $this->view_presenter
            ->method( 'render' )
            ->willReturn( '<div class="alert alert-info">Test message</div>' );

        $output = $this->adapter->show_alert( [ 'type' => 'info', 'msg' => 'Test message' ] );
        $this->assertSame( '<div class="alert alert-info">Test message</div>', $output );
    }

    public function test_resolve_user_context_uses_security_service_when_authenticated(): void {
        $players_handler  = $this->createMock( Get_Players_Handler::class );
        $security_service = $this->createStub( Security_Service_Interface::class );
        $security_service->method( 'is_user_logged_in' )->willReturn( true );
        $security_service->method( 'get_current_user_id' )->willReturn( 42 );

        $adapter = new General_Shortcode_Adapter(
            view_presenter: $this->view_presenter,
            players_handler: $players_handler,
            player_handler: $this->player_handler,
            favourites_handler: $this->favourites_handler,
            invoice_handler: $this->invoice_handler,
            purchase_order_handler: $this->purchase_order_handler,
            memberships_handler: $this->memberships_handler,
            player_search_handler: $this->player_search_handler,
            team_order_handler: $this->team_order_handler,
            alert_handler: $this->alert_handler,
            player_presenter: new Player_Presenter(),
            invoice_presenter: new Invoice_Presenter(),
            request: new Wp_Http_Request(),
            security_service: $security_service
        );

        $players_handler
            ->expects( $this->once() )
            ->method( 'handle' )
            ->with(
                $this->callback(
                    function ( Get_Players_Query $query ) {
                        return true === $query->is_logged_in && 42 === $query->user_id;
                    }
                )
            )
            ->willReturn( new Players_Result() );

        $this->view_presenter->method( 'render' )->willReturn( '<div>Players</div>' );

        $adapter->show_players();
    }

    public function test_resolve_user_context_uses_security_service_when_guest(): void {
        $favourites_handler = $this->createMock( Get_Favourites_Handler::class );
        $security_service   = $this->createStub( Security_Service_Interface::class );
        $security_service->method( 'is_user_logged_in' )->willReturn( false );
        $security_service->method( 'get_current_user_id' )->willReturn( 42 );

        $adapter = new General_Shortcode_Adapter(
            view_presenter: $this->view_presenter,
            players_handler: $this->players_handler,
            player_handler: $this->player_handler,
            favourites_handler: $favourites_handler,
            invoice_handler: $this->invoice_handler,
            purchase_order_handler: $this->purchase_order_handler,
            memberships_handler: $this->memberships_handler,
            player_search_handler: $this->player_search_handler,
            team_order_handler: $this->team_order_handler,
            alert_handler: $this->alert_handler,
            player_presenter: new Player_Presenter(),
            invoice_presenter: new Invoice_Presenter(),
            request: new Wp_Http_Request(),
            security_service: $security_service
        );

        $favourites_handler
            ->expects( $this->once() )
            ->method( 'handle' )
            ->with(
                $this->callback(
                    function ( Get_Favourites_Query $query ) {
                        return false === $query->is_logged_in && null === $query->user_id;
                    }
                )
            )
            ->willReturn( new Favourites_Result() );

        $this->view_presenter->method( 'render' )->willReturn( '<div>Favs</div>' );

        $adapter->show_favourites();
    }

    public function test_resolve_user_context_is_passed_to_memberships_query(): void {
        $memberships_handler = $this->createMock( Get_Memberships_Handler::class );
        $security_service    = $this->createStub( Security_Service_Interface::class );
        $security_service->method( 'is_user_logged_in' )->willReturn( true );
        $security_service->method( 'get_current_user_id' )->willReturn( 42 );

        $adapter = new General_Shortcode_Adapter(
            view_presenter: $this->view_presenter,
            players_handler: $this->players_handler,
            player_handler: $this->player_handler,
            favourites_handler: $this->favourites_handler,
            invoice_handler: $this->invoice_handler,
            purchase_order_handler: $this->purchase_order_handler,
            memberships_handler: $memberships_handler,
            player_search_handler: $this->player_search_handler,
            team_order_handler: $this->team_order_handler,
            alert_handler: $this->alert_handler,
            player_presenter: new Player_Presenter(),
            invoice_presenter: new Invoice_Presenter(),
            request: new Wp_Http_Request(),
            security_service: $security_service
        );

        $memberships_handler
            ->expects( $this->once() )
            ->method( 'handle' )
            ->with(
                $this->callback(
                    function ( Get_Memberships_Query $query ) {
                        return true === $query->is_logged_in && 42 === $query->user_id;
                    }
                )
            )
            ->willReturn( new Memberships_Result() );

        $this->view_presenter->method( 'render' )->willReturn( '<div>Memberships</div>' );

        $adapter->show_memberships();
    }

    public static function template_resolution_provider(): array {
        $handlers = [
            [ 'players_handler', 'show_players', [], 'players', Players_Result::class, [] ],
            [ 'player_handler', 'show_player', [ 'player_id' => 'john-doe' ], 'player', Player_Result::class, [ 'player' => new \stdClass() ] ],
            [ 'favourites_handler', 'show_favourites', [], 'form-favourites', Favourites_Result::class, [] ],
            [ 'invoice_handler', 'show_invoice', [ 'id' => 100 ], 'invoice', Invoice_Result::class, [ 'invoice' => new \stdClass() ] ],
            [ 'purchase_order_handler', 'show_purchase_order', [ 'id' => 100, 'modal' => 'true' ], 'purchase-order-modal', Purchase_Order_Result::class, [ 'invoice' => new \stdClass() ] ],
            [ 'memberships_handler', 'show_memberships', [], 'player-clubs', Memberships_Result::class, [] ],
            [ 'player_search_handler', 'show_player_search', [ 'search' => 'Smith' ], 'players-list', Player_Search_Result::class, [] ],
            [ 'team_order_handler', 'show_team_order', [], 'team-order', Team_Order_Result::class, [] ],
            [ 'alert_handler', 'show_alert', [ 'type' => 'info', 'msg' => 'Test message' ], 'alert', Alert_Result::class, [] ],
        ];

        $cases = [];
        foreach ( $handlers as [ $handler, $method, $args, $prefix, $result_class, $payload ] ) {
            foreach ( [ 'custom', null, '', '0' ] as $template ) {
                $template_label = null === $template ? 'null' : "'" . $template . "'";
                $cases[ $method . ' template=' . $template_label ] = [ $handler, $method, $args, $prefix, $result_class, $template, $payload ];
            }
        }

        return $cases;
    }

    #[DataProvider( 'template_resolution_provider' )]
    public function test_template_resolves_to_prefix_with_suffix_or_falls_back_to_prefix( string $handler_property, string $method, array $args, string $prefix, string $result_class, ?string $template, array $payload ): void {
        $expected = 'custom' === $template ? $prefix . '-custom' : $prefix;

        $this->{$handler_property}
            ->method( 'handle' )
            ->willReturn( new $result_class( ...$payload, template: $template ) );

        $this->view_presenter
            ->expects( $this->once() )
            ->method( 'render' )
            ->with( $this->callback( fn( Shortcode_View_Model $vm ) => $expected === $vm->template ) )
            ->willReturn( '<div></div>' );

        $this->adapter->$method( $args );
    }

    public static function error_rendering_provider(): array {
        return [
            'show_players error with message' => [
                'players_handler',
                'show_players',
                [],
                Players_Result::error( 'Failed to load players' ),
                'Failed to load players',
                null,
            ],
            'show_player error with message' => [
                'player_handler',
                'show_player',
                [ 'player_id' => 'john-doe' ],
                Player_Result::error( 'Database error' ),
                'Database error',
                null,
            ],
            'show_player not found fallback' => [
                'player_handler',
                'show_player',
                [ 'player_id' => 'john-doe' ],
                new Player_Result( player: null ),
                'Player not found',
                null,
            ],
            'show_favourites error with message' => [
                'favourites_handler',
                'show_favourites',
                [],
                Favourites_Result::error( 'Failed favourites' ),
                'Failed favourites',
                null,
            ],
            'show_invoice error with message' => [
                'invoice_handler',
                'show_invoice',
                [ 'id' => 100 ],
                Invoice_Result::error( 'Invoice error' ),
                'Invoice error',
                null,
            ],
            'show_invoice not found fallback' => [
                'invoice_handler',
                'show_invoice',
                [ 'id' => 100 ],
                new Invoice_Result( invoice: null ),
                'Invoice not found',
                null,
            ],
            'show_purchase_order error with message preserves modal variant' => [
                'purchase_order_handler',
                'show_purchase_order',
                [ 'id' => 100 ],
                Purchase_Order_Result::error( 'PO error' ),
                'PO error',
                'modal',
            ],
            'show_purchase_order not found fallback preserves modal variant' => [
                'purchase_order_handler',
                'show_purchase_order',
                [ 'id' => 100 ],
                new Purchase_Order_Result( invoice: null ),
                'Invoice not found',
                'modal',
            ],
            'show_memberships error with message' => [
                'memberships_handler',
                'show_memberships',
                [],
                Memberships_Result::error( 'Membership error' ),
                'Membership error',
                null,
            ],
            'show_player_search error with message' => [
                'player_search_handler',
                'show_player_search',
                [ 'search' => 'test' ],
                Player_Search_Result::error( 'Search error' ),
                'Search error',
                null,
            ],
            'show_team_order error with message' => [
                'team_order_handler',
                'show_team_order',
                [],
                Team_Order_Result::error( 'Order error' ),
                'Order error',
                null,
            ],
        ];
    }

    #[DataProvider( 'error_rendering_provider' )]
    public function test_error_rendering_across_handlers( string $handler_property, string $method, array $args, object $result, string $expected_message, ?string $expected_variant ): void {
        $this->{$handler_property}
            ->method( 'handle' )
            ->willReturn( $result );

        $this->view_presenter
            ->expects( $this->once() )
            ->method( 'render' )
            ->with(
                $this->callback(
                    function ( Shortcode_View_Model $vm ) use ( $expected_message, $expected_variant ) {
                        return $vm->is_error()
                            && $vm->error_message === $expected_message
                            && $vm->error_variant === $expected_variant;
                    }
                )
            )
            ->willReturn( '<div class="alert">Error</div>' );

        $output = $this->adapter->$method( $args );
        $this->assertSame( '<div class="alert">Error</div>', $output );
    }
}
