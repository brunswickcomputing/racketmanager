<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Account\Commands\Login_Command;
use Racketmanager\Application\Player\Queries\Search_Players_Query;
use Racketmanager\Domain\Ports\Rating_Gateway_Interface;
use Racketmanager\Infrastructure\Gateways\Rating\Lta_Wtn_Gateway_Adapter;
use Racketmanager\Infrastructure\Wordpress\Request\Account\Account_Request_Parser;
use Racketmanager\Infrastructure\Wordpress\Rest\Rest_Controller_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Matches_Shortcode_Adapter;
use Racketmanager\Public\Shortcodes;
use Racketmanager\RacketManager;
use Racketmanager\Services\Container\Providers\Fixture_Service_Provider;
use Racketmanager\Services\Container\Simple_Container;

require_once __DIR__ . '/../wp-stubs.php';

final class Deprecated_Symbols_Removal_Test extends TestCase {

    public function test_search_players_command_is_removed_in_favor_of_search_players_query(): void {
        $this->assertFalse(
            class_exists( 'Racketmanager\Infrastructure\Wordpress\Request\Player\Search_Players_Command' ),
            'Deprecated Search_Players_Command class must be removed.'
        );
        $this->assertTrue(
            class_exists( Search_Players_Query::class ),
            'Canonical Search_Players_Query class must exist.'
        );
    }

    public function test_wtn_api_client_subclass_is_removed_in_favor_of_rating_gateway_interface(): void {
        $this->assertFalse(
            class_exists( 'Racketmanager\Services\External\Wtn_Api_Client' ),
            'Deprecated Wtn_Api_Client subclass must be removed.'
        );
        $this->assertTrue(
            interface_exists( Rating_Gateway_Interface::class ),
            'Rating_Gateway_Interface port must exist.'
        );
        $this->assertTrue(
            is_subclass_of( Lta_Wtn_Gateway_Adapter::class, Rating_Gateway_Interface::class ),
            'Lta_Wtn_Gateway_Adapter must implement Rating_Gateway_Interface.'
        );
    }

    public function test_monolithic_validator_hierarchy_is_removed_in_favor_of_typed_input_validators(): void {
        $legacy = array(
            'Validator',
            'Validator_Club',
            'Validator_Config',
            'Validator_Entry_Form',
            'Validator_Finance',
            'Validator_Fixture',
            'Validator_Plan',
            'Validator_Tournament',
        );
        foreach ( $legacy as $short_name ) {
            $this->assertFalse(
                class_exists( 'Racketmanager\Services\Validator\\' . $short_name ),
                $short_name . ' must be removed in favor of typed Application input validators.'
            );
            $this->assertFileDoesNotExist(
                dirname( __DIR__, 2 ) . '/src/php/Services/Validator/' . $short_name . '.php',
                $short_name . '.php must not exist.'
            );
        }

        $replacements = array(
            \Racketmanager\Application\Club\Validators\Club_Input_Validator::class,
            \Racketmanager\Application\Competition\Validators\Competition_Config_Input_Validator::class,
            \Racketmanager\Application\Competition\Validators\Competition_Entry_Input_Validator::class,
            \Racketmanager\Application\Competition\Validators\Plan_Input_Validator::class,
            \Racketmanager\Application\Finance\Validators\Finance_Input_Validator::class,
            \Racketmanager\Application\Fixture\Validators\Fixture_Result_Input_Validator::class,
            \Racketmanager\Application\Player\Validators\Player_Input_Validator::class,
            \Racketmanager\Application\Tournament\Validators\Tournament_Input_Validator::class,
            \Racketmanager\Application\Tournament\Validators\Tournament_Entry_Input_Validator::class,
        );
        foreach ( $replacements as $class_name ) {
            $this->assertTrue( class_exists( $class_name ), $class_name . ' must exist.' );
        }
    }

    public function test_rest_controller_adapter_resolve_league_title_is_removed(): void {
        $this->assertFalse(
            method_exists( Rest_Controller_Adapter::class, 'resolve_league_title' ),
            'Deprecated resolve_league_title() must be removed from Rest_Controller_Adapter.'
        );
        $this->assertTrue(
            method_exists( Rest_Controller_Adapter::class, 'resolve_league_name' ),
            'Canonical resolve_league_name() must exist on Rest_Controller_Adapter.'
        );
    }

    public function test_shortcodes_show_daily_matches_and_latest_results_are_removed(): void {
        $this->assertFalse(
            method_exists( Shortcodes::class, 'show_daily_matches' ),
            'Deprecated show_daily_matches() must be removed from Shortcodes.'
        );
        $this->assertFalse(
            method_exists( Shortcodes::class, 'show_latest_results' ),
            'Deprecated show_latest_results() must be removed from Shortcodes.'
        );
        $this->assertTrue(
            method_exists( Matches_Shortcode_Adapter::class, 'show_daily_matches' ),
            'Matches_Shortcode_Adapter must provide show_daily_matches().'
        );
        $this->assertTrue(
            method_exists( Matches_Shortcode_Adapter::class, 'show_latest_results' ),
            'Matches_Shortcode_Adapter must provide show_latest_results().'
        );
    }

    public function test_racketmanager_read_directory_is_removed(): void {
        $this->assertFalse(
            method_exists( RacketManager::class, 'read_directory' ),
            'Deprecated read_directory() must be removed from RacketManager.'
        );
    }

    public function test_deprecated_orphan_templates_are_removed(): void {
        $templates_dir = dirname( __DIR__, 2 ) . '/templates';

        foreach ( [ 'match.php', 'match-list.php', 'match-teams.php', 'match-teams-result.php' ] as $template ) {
            $this->assertFileDoesNotExist( $templates_dir . '/' . $template, "Deprecated template {$template} must be removed." );
        }
    }

    public function test_login_command_sanitizes_redirect_url_with_esc_url_raw(): void {
        $post = [
            'log'         => 'alice',
            'pwd'         => 'secret123',
            'redirect_to' => 'https://example.test/portal/dashboard?source=login&status=ok',
        ];

        $command = Account_Request_Parser::login( $post );

        $this->assertSame( 'alice', $command->user_login );
        $this->assertSame( 'secret123', $command->user_password );
        $this->assertSame( 'https://example.test/portal/dashboard?source=login&status=ok', $command->redirect_to );

        // Test with raw characters that esc_url_raw cleans
        $dirty_post = [
            'log'         => 'bob',
            'pwd'         => 'pass',
            'redirect_to' => 'http://example.test/page with spaces & "quotes"',
        ];

        $dirty_command = Account_Request_Parser::login( $dirty_post );
        $this->assertSame( 'http://example.test/page%20with%20spaces%20&%20quotes', $dirty_command->redirect_to );
    }

    public function test_service_locator_bags_are_removed(): void {
        $this->assertFalse(
            class_exists( 'Racketmanager\Repositories\Repository_Provider' ),
            'Repository_Provider service locator bag must be removed.'
        );
        $this->assertFalse(
            interface_exists( 'Racketmanager\Repositories\Interfaces\Repository_Provider_Interface' ),
            'Repository_Provider_Interface service locator bag interface must be removed.'
        );
        $this->assertFalse(
            class_exists( 'Racketmanager\Services\Fixture\Service_Provider' ),
            'Fixture Service_Provider service locator bag must be removed.'
        );
        $this->assertFalse(
            class_exists( 'Racketmanager\Services\Validator\Validator_Fixture' ),
            'Deprecated Validator_Fixture class must be removed.'
        );
    }

    public function test_fixture_detail_service_alias_keys_are_not_registered(): void {
        $container = new Simple_Container();
        ( new Fixture_Service_Provider() )->register( $container );

        $this->assertFalse( $container->has( 'application_fixture_detail_service' ) );
        $this->assertFalse( $container->has( 'domain_fixture_detail_service' ) );
    }
}
