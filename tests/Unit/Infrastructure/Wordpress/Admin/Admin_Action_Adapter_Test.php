<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Admin;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\Flash\Admin_Flash_Message_Store;
use Racketmanager\Application\Admin\DTO\Admin_Message;
use Racketmanager\Application\Admin\DTO\Admin_Message_List;
use Racketmanager\Application\Competition\Validators\Competition_Config_Input_Validator;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Flash_Error_Mapper;
use Racketmanager\Application\Admin\Ports\Admin_Redirector_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Services\Admin\Admin_Message_Service;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

require_once __DIR__ . '/../../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Admin_Action_Adapter_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_result_without_redirect_is_not_delivered(): void {
        $store      = $this->createMock( Admin_Flash_Message_Store::class );
        $redirector = $this->createMock( Admin_Redirector_Interface::class );
        $store->expects( self::never() )->method( 'set' );
        $redirector->expects( self::never() )->method( 'redirect' );

        $adapter = new Admin_Action_Adapter( new Admin_Message_Service( $store ), $redirector, new Wp_Http_Request(), new Admin_Flash_Error_Mapper() );

        self::assertFalse( $adapter->deliver_redirect( array( 'message' => 'Hello' ) ) );
    }

    public function test_redirect_stores_flash_message_and_redirects_once(): void {
        $store      = $this->createMock( Admin_Flash_Message_Store::class );
        $redirector = $this->createMock( Admin_Redirector_Interface::class );
        $store->expects( self::once() )->method( 'set' )->with( 'Saved', 'warning' );
        $redirector->expects( self::once() )->method( 'redirect' )->with( 'https://example.test/admin.php?page=x' );

        $adapter = new Admin_Action_Adapter( new Admin_Message_Service( $store ), $redirector, new Wp_Http_Request(), new Admin_Flash_Error_Mapper() );

        self::assertTrue(
            $adapter->deliver_redirect(
                array(
                    'redirect'     => 'https://example.test/admin.php?page=x',
                    'message'      => 'Saved',
                    'message_type' => 'warning',
                )
            )
        );
    }

    public function test_season_field_errors_render_without_context_in_flash(): void {
        $store = $this->createMock( Admin_Flash_Message_Store::class );
        $store->expects( self::once() )->method( 'set' )->with(
            'Errors found',
            true,
            array( 'errors' => array( 'entry_events' => 'Invalid entry events format' ), 'form_data' => array( 'entry_events' => 'broken' ) )
        );
        $redirector = $this->createMock( Admin_Redirector_Interface::class );
        $redirector->expects( self::once() )->method( 'redirect' );
        $adapter = new Admin_Action_Adapter( new Admin_Message_Service( $store ), $redirector, new Wp_Http_Request(), new Admin_Flash_Error_Mapper() );

        self::assertTrue( $adapter->deliver_redirect( array(
            'redirect' => 'https://example.test/admin.php',
            'message' => Admin_Message::ERRORS_FOUND->value,
            'message_type' => true,
            'flash_data' => array( 'errors' => array( 'entry_events' => Admin_Message::INVALID_ENTRY_EVENTS_FORMAT->value ), 'form_data' => array( 'entry_events' => 'broken' ) ),
        ) ) );
    }

    public function test_structured_lines_render_once_and_leave_token_like_legacy_text_unchanged(): void {
        $store = $this->createMock( Admin_Flash_Message_Store::class );
        $store->expects( self::once() )->method( 'set' )->with( 'A [[rm:item_deleted:%5B%5D]] deleted<br>2 Matches added<br>Failure: [[rm:unknown:%5B%5D]]', false );
        $redirector = $this->createMock( Admin_Redirector_Interface::class );
        $redirector->expects( self::once() )->method( 'redirect' );
        $adapter = new Admin_Action_Adapter( new Admin_Message_Service( $store ), $redirector, new Wp_Http_Request(), new Admin_Flash_Error_Mapper() );

        self::assertTrue( $adapter->deliver_redirect( array(
            'redirect' => 'https://example.test/admin.php',
            'message' => new Admin_Message_List( array(
                Admin_Message::ITEM_DELETED->item( array( 'name' => 'A [[rm:item_deleted:%5B%5D]]' ) ),
                Admin_Message::MATCHES_ADDED->item( array( 'count' => 2 ) ),
                'Failure: [[rm:unknown:%5B%5D]]',
            ) ),
        ) ) );
    }

    public function test_config_validator_date_codes_are_rendered_only_at_admin_delivery(): void {
        $validator = new Competition_Config_Input_Validator();
        $validator->date( '', 'start' );
        $validator->date( '', null );
        $validator->date( '2026-01-01', 'end', '2026-02-01', 'start' );
        self::assertSame( array( 'date_must_be_set', 'untyped_date_required', 'date_order' ), $validator->err_codes );
        self::assertSame( array( array( 'type' => 'start' ), array(), array( 'type' => 'End', 'prev_type' => 'start' ) ), $validator->err_context );

        $store = $this->createMock( Admin_Flash_Message_Store::class );
        $store->expects( self::once() )->method( 'set' )->with(
            'Start date must be set',
            true,
            array(
                'errors' => array(
                    'date_start' => 'Start date must be set',
                    'date'       => 'Date must be set',
                    'date_end'   => 'End date must be after start date',
                ),
            )
        );
        $redirector = $this->createMock( Admin_Redirector_Interface::class );
        $redirector->expects( self::once() )->method( 'redirect' );
        $adapter = new Admin_Action_Adapter( new Admin_Message_Service( $store ), $redirector, new Wp_Http_Request(), new Admin_Flash_Error_Mapper() );

        self::assertTrue(
            $adapter->deliver_redirect(
                array(
                    'redirect'   => 'https://example.test/admin.php',
                    'message'    => $validator->get_first_error_message(),
                    'message_type' => true,
                    'flash_data' => array(
                        'errors'        => array_combine( $validator->err_flds, $validator->err_codes ),
                        'error_context' => array_combine( $validator->err_flds, $validator->err_context ),
                    ),
                )
            )
        );
    }

    public function test_duplicate_field_keeps_context_aligned_with_its_error(): void {
        $store = $this->createMock( Admin_Flash_Message_Store::class );
        $store->expects( self::once() )->method( 'set' )->with(
            'Event already exists',
            true,
            array(
                'errors' => array(
                    'name'     => 'Event already exists',
                    'date_end' => 'End date must be after Start date',
                ),
            )
        );
        $redirector = $this->createMock( Admin_Redirector_Interface::class );
        $redirector->expects( self::once() )->method( 'redirect' );
        $adapter = new Admin_Action_Adapter( new Admin_Message_Service( $store ), $redirector, new Wp_Http_Request(), new Admin_Flash_Error_Mapper() );

        self::assertTrue(
            $adapter->deliver_redirect(
                array(
                    'redirect'     => 'https://example.test/admin.php',
                    'message'      => 'event_already_exists',
                    'message_type' => true,
                    'flash_data'   => array(
                        'errors'        => array( 'name' => 'event_already_exists', 'date_end' => 'date_order' ),
                        'error_context' => array(
                            'name'     => array(),
                            'date_end' => array( 'type' => 'End', 'prev_type' => 'Start' ),
                        ),
                    ),
                )
            )
        );
    }

    public function test_redirect_without_message_does_not_store_flash(): void {
        $store      = $this->createMock( Admin_Flash_Message_Store::class );
        $redirector = $this->createMock( Admin_Redirector_Interface::class );
        $store->expects( self::never() )->method( 'set' );
        $redirector->expects( self::once() )->method( 'redirect' );

        $adapter = new Admin_Action_Adapter( new Admin_Message_Service( $store ), $redirector, new Wp_Http_Request(), new Admin_Flash_Error_Mapper() );

        self::assertTrue( $adapter->deliver_redirect( array( 'redirect' => 'https://example.test/' ) ) );
    }

    public function test_post_only_redirect_is_ignored_for_get_requests(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $store                     = $this->createMock( Admin_Flash_Message_Store::class );
        $redirector                = $this->createMock( Admin_Redirector_Interface::class );
        $store->expects( self::never() )->method( 'set' );
        $redirector->expects( self::never() )->method( 'redirect' );

        $adapter = new Admin_Action_Adapter( new Admin_Message_Service( $store ), $redirector, new Wp_Http_Request(), new Admin_Flash_Error_Mapper() );

        self::assertFalse( $adapter->deliver_redirect( array( 'redirect' => 'https://example.test/', 'message' => 'x' ), true ) );
    }

    public function test_post_only_redirect_is_delivered_for_post_requests(): void {
        $_SERVER['REQUEST_METHOD'] = 'post';
        $store                     = $this->createMock( Admin_Flash_Message_Store::class );
        $redirector                = $this->createMock( Admin_Redirector_Interface::class );
        $redirector->expects( self::once() )->method( 'redirect' )->with( 'https://example.test/' );

        $adapter = new Admin_Action_Adapter( new Admin_Message_Service( $store ), $redirector, new Wp_Http_Request(), new Admin_Flash_Error_Mapper() );

        self::assertTrue( $adapter->is_post_request() );
        self::assertTrue( $adapter->deliver_redirect( array( 'redirect' => 'https://example.test/' ), true ) );
    }

    public function test_query_delegates_to_request_source(): void {
        $store      = $this->createMock( Admin_Flash_Message_Store::class );
        $redirector = $this->createMock( Admin_Redirector_Interface::class );
        $request    = $this->create_request_stub( query: array( 'page' => 'racketmanager' ) );

        $adapter = new Admin_Action_Adapter( new Admin_Message_Service( $store ), $redirector, $request, new Admin_Flash_Error_Mapper() );

        self::assertSame( array( 'page' => 'racketmanager' ), $adapter->query() );
    }

    public function test_post_delegates_to_request_source(): void {
        $store      = $this->createMock( Admin_Flash_Message_Store::class );
        $redirector = $this->createMock( Admin_Redirector_Interface::class );
        $request    = $this->create_request_stub( post: array( 'submit' => '1' ) );

        $adapter = new Admin_Action_Adapter( new Admin_Message_Service( $store ), $redirector, $request, new Admin_Flash_Error_Mapper() );

        self::assertSame( array( 'submit' => '1' ), $adapter->post() );
    }

    public function test_files_delegates_to_request_source(): void {
        $store      = $this->createMock( Admin_Flash_Message_Store::class );
        $redirector = $this->createMock( Admin_Redirector_Interface::class );
        $request    = $this->create_request_stub( files: array( 'import' => array( 'name' => 'test.csv' ) ) );

        $adapter = new Admin_Action_Adapter( new Admin_Message_Service( $store ), $redirector, $request, new Admin_Flash_Error_Mapper() );

        self::assertSame( array( 'import' => array( 'name' => 'test.csv' ) ), $adapter->files() );
    }

    public function test_is_post_request_delegates_to_request_source(): void {
        $store      = $this->createMock( Admin_Flash_Message_Store::class );
        $redirector = $this->createMock( Admin_Redirector_Interface::class );
        $request    = $this->create_request_stub( is_post: true );

        $adapter = new Admin_Action_Adapter( new Admin_Message_Service( $store ), $redirector, $request, new Admin_Flash_Error_Mapper() );

        self::assertTrue( $adapter->is_post_request() );
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $files
     */
    private function create_request_stub(
        array $query = array(),
        array $post = array(),
        array $files = array(),
        bool $is_post = false,
    ): Http_Request_Interface {
        return new class( $query, $post, $files, $is_post ) implements Http_Request_Interface {
            /**
             * @param array<string, mixed> $query
             * @param array<string, mixed> $post
             * @param array<string, mixed> $files
             * @param bool                 $is_post
             */
            public function __construct(
                private array $query,
                private array $post,
                private array $files,
                private bool $is_post,
            ) {
            }

            public function query(): array {
                return $this->query;
            }

            public function post(): array {
                return $this->post;
            }

            public function input(): array {
                return array_merge( $this->query, $this->post );
            }

            public function request(): array {
                return array();
            }

            public function files(): array {
                return $this->files;
            }

            public function server(): array {
                return array();
            }

            public function query_value( string $key ): mixed {
                return $this->query[ $key ] ?? null;
            }

            public function server_value( string $key ): ?string {
                return null;
            }

            public function method(): string {
                return $this->is_post ? 'POST' : 'GET';
            }

            public function is_post(): bool {
                return $this->is_post;
            }
        };
    }
}
