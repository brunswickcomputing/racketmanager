<?php
/**
 * Child-process runner for testing real template-tags.php helper functions.
 *
 * Loads the real template-tags.php without tests/wp-stubs.php and runs test cases
 * against real functions (is_lta_number_required, manage_url, is_manage_portal_context).
 *
 * Usage: php template_tags_helper_runner.php <scenario_json>
 * Output: JSON encoded result of execution.
 */

declare( strict_types=1 );

require dirname( __DIR__, 6 ) . '/vendor/autoload.php';

use Racketmanager\Application\Player\Ports\Player_Roster_Policy_Interface;
use Racketmanager\Application\Ports\Manage_Url_Resolver_Interface;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Infrastructure\Wordpress\Bootstrap\Plugin_Bootstrap;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Route_Mapper;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Url_Resolver;
use Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher;
use Racketmanager\Public_Api;
use Racketmanager\Services\Container\Simple_Container;

// Define minimal WP URL functions if not loaded.
if ( ! function_exists( 'admin_url' ) ) {
    function admin_url( $path = '', $scheme = 'admin' ): string {
        return 'http://example.com/wp-admin/' . ltrim( (string) $path, '/' );
    }
}
if ( ! function_exists( 'home_url' ) ) {
    function home_url( $path = '', $scheme = null ): string {
        return 'http://example.com/' . ltrim( (string) $path, '/' );
    }
}
if ( ! function_exists( 'add_query_arg' ) ) {
    function add_query_arg( ...$args ): string {
        if ( is_array( $args[0] ) ) {
            $query_args = $args[0];
            $url        = $args[1] ?? '';
        } else {
            $query_args = array( $args[0] => $args[1] );
            $url        = $args[2] ?? '';
        }
        $parts = explode( '?', $url, 2 );
        $base  = $parts[0];
        $query = array();
        if ( isset( $parts[1] ) ) {
            parse_str( $parts[1], $query );
        }
        $query = array_merge( $query, $query_args );
        return $base . '?' . http_build_query( $query );
    }
}

require dirname( __DIR__, 6 ) . '/src/php/Public_Api.php';
require dirname( __DIR__, 6 ) . '/tests/Support/Test_Lifecycle_Resetter.php';

use Racketmanager\Tests\Support\Test_Lifecycle_Resetter;

$input = json_decode( (string) ( $argv[1] ?? '{}' ), true, 512, JSON_THROW_ON_ERROR );
$scenario = $input['scenario'] ?? '';

// Reset all static states.
Template_Tag_Dispatcher::set_container( null );
Plugin_Bootstrap::reset();
Test_Lifecycle_Resetter::reset_public_api();
$GLOBALS['racketmanager'] = null;

$output = array();

switch ( $scenario ) {
    case 'no_container_no_global':
        $output['is_lta_required'] = Public_Api::is_lta_number_required();
        $output['is_portal_context'] = Public_Api::is_manage_portal_context();
        $output['manage_url'] = Public_Api::manage_url( 'clubs', 'club', array( 'club_id' => 10 ) );
        break;

    case 'bootstrap_container_policy':
        $policy = new class implements Player_Roster_Policy_Interface {
            public function is_lta_number_required(): bool {
                return true;
            }
        };
        $container = new Simple_Container();
        $container->set( Player_Roster_Policy_Interface::class, fn() => $policy );
        Plugin_Bootstrap::set_container( $container );

        $output['is_lta_required'] = Public_Api::is_lta_number_required();
        break;

    case 'bootstrap_container_option_service':
        $gateway = new class implements Option_Gateway_Interface {
            public function get_option( string $option, mixed $default = null ): mixed {
                if ( 'racketmanager' === $option ) {
                    return array( 'rosters' => array( 'btm' => '1' ) );
                }
                return $default;
            }
            public function update_option( string $option, mixed $value, mixed $autoload = null ): bool {
                return true;
            }
            public function delete_option( string $option ): bool {
                return true;
            }
        };
        $option_service = new Option_Service( $gateway );
        $container = new Simple_Container();
        $container->set( Option_Service::class, fn() => $option_service );
        Plugin_Bootstrap::set_container( $container );

        $output['is_lta_required'] = Public_Api::is_lta_number_required();
        break;

    case 'policy_takes_precedence_over_option_service':
        $policy = new class implements Player_Roster_Policy_Interface {
            public function is_lta_number_required(): bool {
                return true;
            }
        };
        $gateway = new class implements Option_Gateway_Interface {
            public function get_option( string $option, mixed $default = null ): mixed {
                if ( 'racketmanager' === $option ) {
                    return array( 'rosters' => array( 'btm' => '' ) );
                }
                return $default;
            }
            public function update_option( string $option, mixed $value, mixed $autoload = null ): bool {
                return true;
            }
            public function delete_option( string $option ): bool {
                return true;
            }
        };
        $option_service = new Option_Service( $gateway );
        $container = new Simple_Container();
        $container->set( Player_Roster_Policy_Interface::class, fn() => $policy );
        $container->set( Option_Service::class, fn() => $option_service );
        Plugin_Bootstrap::set_container( $container );

        $output['is_lta_required'] = Public_Api::is_lta_number_required();
        break;

    case 'public_api_container_resolution':
        $container = new Simple_Container();
        $resolver = new Manage_Url_Resolver(
            new Manage_Route_Mapper(),
            force_portal_context: true
        );
        $container->set( Manage_Url_Resolver_Interface::class, fn() => $resolver );
        Public_Api::init( $container );

        $output['is_portal_context'] = Public_Api::is_manage_portal_context();
        $output['manage_url'] = Public_Api::manage_url( 'competitions' );
        break;

    case 'dispatcher_container_override':
        $container = new Simple_Container();
        $resolver = new Manage_Url_Resolver(
            new Manage_Route_Mapper(),
            force_portal_context: true
        );
        $container->set( Manage_Url_Resolver_Interface::class, fn() => $resolver );
        Plugin_Bootstrap::set_container( $container );

        $output['is_portal_context'] = Public_Api::is_manage_portal_context();
        $output['manage_url'] = Public_Api::manage_url( 'clubs', 'club', array( 'club_id' => 99 ) );
        break;

    case 'absent_services_in_container':
        $container = new Simple_Container();
        Plugin_Bootstrap::set_container( $container );

        $output['is_lta_required'] = Public_Api::is_lta_number_required();
        $output['is_portal_context'] = Public_Api::is_manage_portal_context();
        $output['manage_url'] = Public_Api::manage_url( 'clubs' );
        break;

    case 'global_racketmanager_ignored':
        // Assert that even if legacy global $racketmanager is present with valid services that would
        // have caused old implementation to return true and portal URLs, production functions ignore it.
        $gateway = new class implements Option_Gateway_Interface {
            public function get_option( string $option, mixed $default = null ): mixed {
                if ( 'racketmanager' === $option ) {
                    return array( 'rosters' => array( 'btm' => '1' ) );
                }
                return $default;
            }
            public function update_option( string $option, mixed $value, mixed $autoload = null ): bool {
                return true;
            }
            public function delete_option( string $option ): bool {
                return true;
            }
        };
        $legacy_container = new Simple_Container();
        $legacy_resolver = new Manage_Url_Resolver(
            new Manage_Route_Mapper(),
            force_portal_context: true
        );
        $legacy_container->set( Manage_Url_Resolver_Interface::class, fn() => $legacy_resolver );

        $GLOBALS['racketmanager'] = (object) array(
            'option_service' => new Option_Service( $gateway ),
            'container'      => $legacy_container,
        );

        // Production functions must NOT consult $GLOBALS['racketmanager'] and should return fallback defaults.
        $output['is_lta_required']   = Public_Api::is_lta_number_required();
        $output['is_portal_context'] = Public_Api::is_manage_portal_context();
        $output['manage_url']        = Public_Api::manage_url( 'clubs' );
        break;

    default:
        $output['error'] = 'Unknown scenario: ' . $scenario;
}

echo json_encode( $output, JSON_THROW_ON_ERROR );
