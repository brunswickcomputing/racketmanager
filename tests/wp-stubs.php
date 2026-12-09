<?php
declare(strict_types=1);

namespace Racketmanager {
    if ( ! function_exists( 'Racketmanager\show_alert' ) ) {
        function show_alert( string $message, string $type = 'info', ?string $template = null ): string {
            return sprintf( "<div class='alert alert-%s'>%s</div>", $type, $message );
        }
    }

    if ( ! function_exists( 'Racketmanager\the_match_time' ) ) {
        function the_match_time( $start_time ): void {
            if ( '00:00' === $start_time ) {
                echo '';
            } else {
                echo (string) $start_time;
            }
        }
    }

    if ( ! function_exists( 'Racketmanager\get_currency_amount' ) ) {
        function get_currency_amount( $amount ): string {
            if ( null !== $amount && '' !== $amount ) {
                return '£' . (string) $amount;
            }
            return '';
        }
    }

    if ( ! function_exists( 'Racketmanager\the_currency_amount' ) ) {
        function the_currency_amount( $amount ): void {
            if ( null !== $amount && '' !== $amount ) {
                echo '£' . (string) $amount;
            }
        }
    }

    if ( ! function_exists( 'Racketmanager\latest_results' ) ) {
        function latest_results( int $club_id = 0, array $args = array() ): void {}
    }

    if ( ! function_exists( 'Racketmanager\daily_matches' ) ) {
        function daily_matches( array $args = array() ): void {}
    }

    if ( ! function_exists( 'Racketmanager\upcoming_matches' ) ) {
        function upcoming_matches( int $club_id = 0, array $args = array() ): void {}
    }

    if ( ! function_exists( 'Racketmanager\show_score' ) ) {
        function show_score( int $match_id, array $args = array() ): string {
            $args['id'] = $match_id;
            $shortcode  = '[score';
            foreach ( $args as $key => $value ) {
                $shortcode .= ' ' . $key . "='" . $value . "'";
            }
            return do_shortcode( $shortcode . ']' );
        }
    }


    if ( ! function_exists( 'Racketmanager\player_search' ) ) {
        function player_search( string $search_string, array $args = [] ): string {
            return "<div>Player search for: $search_string</div>";
        }
    }

    if ( ! function_exists( 'Racketmanager\event_dropdown' ) ) {
        function event_dropdown( int $competition_id, array $args = array() ): string {
            return "<select name='event_id'></select>";
        }
    }

    if ( ! function_exists( 'Racketmanager\league_dropdown' ) ) {
        function league_dropdown( int $event_id, array $args = array() ): string {
            return "<select name='league_id'></select>";
        }
    }

    if ( ! function_exists( 'Racketmanager\season_dropdown' ) ) {
        function season_dropdown( int $league_id, array $args = array() ): string {
            return "<select name='season'></select>";
        }
    }

    if ( ! function_exists( 'Racketmanager\league_standings' ) ) {
        function league_standings( int $league_id, array $args = array() ): void {
            $defaults          = array(
                'season'   => false,
                'template' => 'last5',
                'group'    => false,
                'home'     => 0,
            );
            $args              = array_merge( $defaults, $args );
            $args['league_id'] = $league_id;

            $shortcode = '[standings';
            foreach ( $args as $key => $value ) {
                $shortcode .= ' ' . $key . "='" . $value . "'";
            }
            $shortcode .= ']';
            echo do_shortcode( $shortcode );
        }
    }

    if ( ! function_exists( 'Racketmanager\league_matches' ) ) {
        function league_matches( int $league_id, array $args = array() ): void {
            $defaults          = array(
                'season'                   => '',
                'template'                 => '',
                'mode'                     => '',
                'limit'                    => 'true',
                'match_day'                => 'current',
                'group'                    => false,
                'order'                    => false,
                'show_match_day_selection' => '',
                'time'                     => '',
                'team'                     => 0,
                'home_only'                => 'false',
                'match_date'               => false,
                'dateformat'               => '',
            );
            $args              = array_merge( $defaults, $args );
            $args['league_id'] = $league_id;

            $shortcode = '[matches';
            foreach ( $args as $key => $value ) {
                $shortcode .= ' ' . $key . "='" . $value . "'";
            }
            $shortcode .= ']';
            echo do_shortcode( $shortcode );
        }
    }

    if ( ! function_exists( 'Racketmanager\league_crosstable' ) ) {
        function league_crosstable( int $league_id, array $args = array() ): void {
            $defaults          = array(
                'season'   => false,
                'group'    => '',
                'template' => '',
                'mode'     => '',
            );
            $args              = array_merge( $defaults, $args );
            $args['league_id'] = $league_id;

            $shortcode = '[crosstable';
            foreach ( $args as $key => $value ) {
                $shortcode .= ' ' . $key . "='" . $value . "'";
            }
            $shortcode .= ']';
            echo do_shortcode( $shortcode );
        }
    }

    if ( ! function_exists( 'Racketmanager\league_teams' ) ) {
        function league_teams( int $league_id, array $args = array() ): void {
            $defaults          = array(
                'season'   => false,
                'template' => '',
                'group'    => false,
            );
            $args              = array_merge( $defaults, $args );
            $args['league_id'] = $league_id;

            $shortcode = '[teams';
            foreach ( $args as $key => $value ) {
                $shortcode .= ' ' . $key . "='" . $value . "'";
            }
            $shortcode .= ']';
            echo do_shortcode( $shortcode );
        }
    }

    if ( ! function_exists( 'Racketmanager\league_players' ) ) {
        function league_players( int|string $league_id, array $args = array() ): void {
            $defaults          = array(
                'season'   => false,
                'template' => '',
                'group'    => false,
            );
            $args              = array_merge( $defaults, $args );
            $args['league_id'] = intval( $league_id );

            $shortcode = '[league-players';
            foreach ( $args as $key => $value ) {
                $shortcode .= ' ' . $key . "='" . $value . "'";
            }
            $shortcode .= ']';
            echo do_shortcode( $shortcode );
        }
    }

    if ( ! function_exists( 'Racketmanager\get_league_template' ) ) {
        function get_league_template( string $template = '', ?\Racketmanager\Application\League\DTOs\League_View_State $view_state = null ): string {
            return $view_state?->get_template( $template ) ?? '';
        }
    }

    if ( ! function_exists( 'Racketmanager\match_dropdown' ) ) {
        function match_dropdown( int $league_id, array $args = array() ): string {
            return "<select name='match_id'></select>";
        }
    }

    if ( ! function_exists( 'Racketmanager\team_order_players' ) ) {
        function team_order_players( int $event_id, array $args = array() ): string {
            return "<div class='team-order-players'></div>";
        }
    }

    if ( ! function_exists( 'Racketmanager\event_team_match_dropdown' ) ) {
        function event_team_match_dropdown( int $event_id, array $args = array() ): string {
            return "<select name='team_matches'></select>";
        }
    }

    if ( ! function_exists( 'Racketmanager\show_team_edit_modal' ) ) {
        function show_team_edit_modal( int $team_id, array $args = array() ): string {
            return "<div class='modal-team-edit'></div>";
        }
    }

    if ( ! function_exists( 'Racketmanager\last_5_matches' ) ) {
        function last_5_matches( int $league_id, array $args = array() ): string {
            return "<div class='last-5-matches'></div>";
        }
    }

    if ( ! function_exists( 'Racketmanager\is_lta_number_required' ) ) {
        function is_lta_number_required(): bool {
            $container = \Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher::container();
            if ( null !== $container ) {
                if ( $container->is_registered( \Racketmanager\Application\Player\Ports\Player_Roster_Policy_Interface::class ) ) {
                    $policy = $container->get( \Racketmanager\Application\Player\Ports\Player_Roster_Policy_Interface::class );
                    if ( $policy instanceof \Racketmanager\Application\Player\Ports\Player_Roster_Policy_Interface ) {
                        return $policy->is_lta_number_required();
                    }
                }
                if ( $container->is_registered( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class ) ) {
                    $service = $container->get( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class );
                    if ( $service instanceof \Racketmanager\Infrastructure\Wordpress\Options\Option_Service ) {
                        return $service->is_lta_number_required();
                    }
                }

                return false;
            }

            return (bool) ( $GLOBALS['wp_stubs_is_lta_number_required'] ?? false );
        }
    }

    if ( ! function_exists( 'Racketmanager\do_action' ) ) {
        function do_action( string $hook_name, ...$arg ): void {
            if ( isset( $GLOBALS['wp_stubs_do_action_callback'] ) && is_callable( $GLOBALS['wp_stubs_do_action_callback'] ) ) {
                ( $GLOBALS['wp_stubs_do_action_callback'] )( $hook_name, ...$arg );
            }
        }
    }

    if ( ! function_exists( 'Racketmanager\constitution_notification' ) ) {
        function constitution_notification( int $event_id, array $args = [] ): string {
            return "Constitution notification for event $event_id";
        }
    }

    if ( ! function_exists( 'Racketmanager\withdrawn_team_email' ) ) {
        function withdrawn_team_email( array $args = [] ): string {
            return 'Withdrawn team notification';
        }
    }

    if ( ! function_exists( 'Racketmanager\manage_url' ) ) {
        function manage_url( string $section, string $view = '', array $query_args = [] ): string {
            $container = \Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher::container();
            if ( null !== $container && $container->is_registered( \Racketmanager\Application\Ports\Manage_Url_Resolver_Interface::class ) ) {
                $resolver = $container->get( \Racketmanager\Application\Ports\Manage_Url_Resolver_Interface::class );
                if ( $resolver instanceof \Racketmanager\Application\Ports\Manage_Url_Resolver_Interface ) {
                    return $resolver->get_url( $section, $view, $query_args );
                }
            }

            $route_mapper = new \Racketmanager\Infrastructure\Wordpress\Routing\Manage_Route_Mapper();
            $admin_page   = $route_mapper->section_to_admin_page( $section );
            $query        = [ 'page' => $admin_page ];
            if ( '' !== $view ) {
                $query['view'] = $view;
            }
            $query = array_merge( $query, $query_args );

            return admin_url( 'admin.php?' . http_build_query( $query ) );
        }
    }

    if ( ! function_exists( 'Racketmanager\is_manage_portal_context' ) ) {
        function is_manage_portal_context(): bool {
            $container = \Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher::container();
            if ( null !== $container && $container->is_registered( \Racketmanager\Application\Ports\Manage_Url_Resolver_Interface::class ) ) {
                $resolver = $container->get( \Racketmanager\Application\Ports\Manage_Url_Resolver_Interface::class );
                if ( $resolver instanceof \Racketmanager\Application\Ports\Manage_Url_Resolver_Interface ) {
                    return $resolver->is_portal_context();
                }
            }

            return false;
        }
    }

    if ( ! class_exists( 'Racketmanager\RacketManager' ) ) {
        eval(
            '
            class RacketManager {
                public static $container;
                public $shortcodes;
                public array $options = [];

                public function __construct() {
                    $this->shortcodes = new class {
                        public function load_template( string $slug, array $args = [], string $sub_directory = "" ): string {
                            return "Template: " . $slug;
                        }
                    };
                    self::$container  = new class {
                        public function has( string $id ): bool {
                            return in_array( $id, [
                                "competition_service",
                                "club_service",
                                "player_service",
                                "registration_service",
                                "event_service",
                                "league_service",
                                "fixture_service",
                                "team_service"
                            ], true );
                        }
                        public function get( string $id ): object {
                            try {
                                switch ( $id ) {
                                    case "competition_service":
                                        return (new \ReflectionClass( "Racketmanager\Services\Competition_Service" ))->newInstanceWithoutConstructor();
                                    case "club_service":
                                        return (new \ReflectionClass( "Racketmanager\Services\Club_Service" ))->newInstanceWithoutConstructor();
                                    case "player_service":
                                        return (new \ReflectionClass( "Racketmanager\Services\Player_Service" ))->newInstanceWithoutConstructor();
                                    case "registration_service":
                                        return (new \ReflectionClass( "Racketmanager\Services\Registration_Service" ))->newInstanceWithoutConstructor();
                                    case "event_service":
                                        return (new \ReflectionClass( "Racketmanager\Services\Event_Service" ))->newInstanceWithoutConstructor();
                                    case "league_service":
                                        return (new \ReflectionClass( "Racketmanager\Services\League_Service" ))->newInstanceWithoutConstructor();
                                    case "fixture_service":
                                        return (new \ReflectionClass( "Racketmanager\Services\Fixture_Service" ))->newInstanceWithoutConstructor();
                                    case "team_service":
                                        return (new \ReflectionClass( "Racketmanager\Services\Team_Service" ))->newInstanceWithoutConstructor();
                                }
                            } catch ( \ReflectionException $e ) {
                            }
                            return new \stdClass();
                        }
                    };
                }

                public function get_options(): array {
                    return [
                        "league"     => [
                            "resultConfirmation" => "manual",
                        ],
                        "tournament" => [
                            "resultConfirmation" => "manual",
                        ],
                    ];
                }

                public function get_confirmation_email( string $type ): string {
                    return "admin@example.test";
                }

                public function set_message( string $message ): void {}
                public function is_user_favourite( $type = null, $id = null ): bool { return false; }
                public function load_options(): void {
                    $this->options = [];
                    $this->date_format = "Y-m-d";
                }
            }
        '
        );
    }
}

namespace {

    use JetBrains\PhpStorm\NoReturn;

    function maybe_unserialize( $data ) {
        if ( is_string( $data ) && preg_match( '/^([adObis]):/', $data ) ) {
            return unserialize( $data );
        }
        return $data;
    }

    if ( ! function_exists( 'stripslashes_deep' ) ) {
        function stripslashes_deep( $value ) {
            return $value;
        }
    }

    if ( ! function_exists( 'apply_filters' ) ) {
        function apply_filters( $hook_name, $value, ...$args ) {
            if ( ! empty( $GLOBALS['wp_stubs_added_filters'][ $hook_name ] ) ) {
                foreach ( $GLOBALS['wp_stubs_added_filters'][ $hook_name ] as $hook ) {
                    $value = ( $hook['callback'] )( $value, ...$args );
                }
            }
            return $value;
        }
    }

    if ( ! function_exists( 'do_action' ) ) {
        function do_action( string $hook_name, ...$arg ): void {
            if ( isset( $GLOBALS['wp_stubs_do_action_callback'] ) && is_callable( $GLOBALS['wp_stubs_do_action_callback'] ) ) {
                ( $GLOBALS['wp_stubs_do_action_callback'] )( $hook_name, ...$arg );
            }
        }
    }

    if ( ! function_exists( 'home_url' ) ) {
        function home_url( string $path = '', ?string $scheme = null ): string {
            return 'https://example.test' . ( $path ? '/' . ltrim( $path, '/' ) : '' );
        }
    }

    if ( ! function_exists( 'trailingslashit' ) ) {
        function trailingslashit( string $value ): string {
            return rtrim( $value, '/\\' ) . '/';
        }
    }

    if ( ! function_exists( 'shortcode_atts' ) ) {
        function shortcode_atts( array $pairs, $atts, string $shortcode = '' ): array {
            $atts = (array) $atts;
            $out  = array();
            foreach ( $pairs as $name => $default ) {
                if ( array_key_exists( $name, $atts ) ) {
                    $out[ $name ] = $atts[ $name ];
                } else {
                    $out[ $name ] = $default;
                }
            }
            return $out;
        }
    }

    if ( ! function_exists( 'get_stylesheet_directory' ) ) {
        function get_stylesheet_directory(): string {
            return $GLOBALS['wp_stubs_stylesheet_directory'] ?? '';
        }
    }

    if ( ! function_exists( 'get_template_directory' ) ) {
        function get_template_directory(): string {
            return $GLOBALS['wp_stubs_template_directory'] ?? '';
        }
    }

    if ( ! function_exists( 'wp_nonce_field' ) ) {
        function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ): string {
            $html = '<input type="hidden" name="' . htmlspecialchars( (string) $name ) . '" value="test_nonce" data-action="' . htmlspecialchars( (string) $action ) . '" />';
            if ( $referer ) {
                $html .= '<input type="hidden" name="_wp_http_referer" value="/test" />';
            }
            if ( $echo ) {
                echo $html;
            }
            return $html;
        }
    }

    if ( ! function_exists( 'retrieve_password' ) ) {
        function retrieve_password( string $user_login = '' ) {
            if ( isset( $GLOBALS['wp_stubs_retrieve_password_callback'] ) ) {
                return ( $GLOBALS['wp_stubs_retrieve_password_callback'] )( $user_login );
            }
            if ( $user_login === 'error@example.test' ) {
                return new WP_Error( 'invalid_email', 'Invalid email' );
            }
            return true;
        }
    }

    if ( ! function_exists( 'get_option' ) ) {
        function get_option( $option, $default = false ) {
            if ( isset( $GLOBALS['wp_stubs_options'] ) && array_key_exists( $option, $GLOBALS['wp_stubs_options'] ) ) {
                return $GLOBALS['wp_stubs_options'][ $option ];
            }
            if ( $option === 'racketmanager_options' ) {
                return is_array( $default ) ? $default : array();
            }
            if ( $option === 'racketmanager_settings' ) {
                return [
                    'date_format' => 'Y-m-d',
                    'league' => [
                        'resultConfirmation' => 'manual',
                    ],
                    'tournament' => [
                        'resultConfirmation' => 'manual',
                    ],
                ];
            }
            return $default;
        }
    }

    if ( ! function_exists( 'update_option' ) ) {
        function update_option( $option, $value, $autoload = null ) {
            $GLOBALS['wp_stubs_updated_options'][ $option ] = $value;
            if ( isset( $GLOBALS['wp_stubs_update_option'] ) && is_callable( $GLOBALS['wp_stubs_update_option'] ) ) {
                return ( $GLOBALS['wp_stubs_update_option'] )( $option, $value, $autoload );
            }
            $GLOBALS['wp_stubs_options'][ $option ] = $value;
            return true;
        }
    }

    if ( ! function_exists( 'is_page' ) ) {
        function is_page( $page = '' ) {
            if ( isset( $GLOBALS['wp_stubs_is_page'] ) && is_callable( $GLOBALS['wp_stubs_is_page'] ) ) {
                return ( $GLOBALS['wp_stubs_is_page'] )( $page );
            }
            return $GLOBALS['wp_stubs_is_page'] ?? false;
        }
    }

    if ( ! function_exists( 'wp_insert_post' ) ) {
        function wp_insert_post( $postarr, $wp_error = false ) {
            $GLOBALS['wp_stubs_wp_insert_post_calls'][] = $postarr;
            if ( isset( $GLOBALS['wp_stubs_wp_insert_post'] ) && is_callable( $GLOBALS['wp_stubs_wp_insert_post'] ) ) {
                return ( $GLOBALS['wp_stubs_wp_insert_post'] )( $postarr, $wp_error );
            }
            return $GLOBALS['wp_stubs_insert_post_id'] ?? 123;
        }
    }

    if ( ! function_exists( 'sanitize_title_with_dashes' ) ) {
        function sanitize_title_with_dashes( $title ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
            $title = strip_tags( (string) $title );
            $title = preg_replace( '|%([a-fA-F0-9][a-fA-F0-9])|', '---$1---', $title );
            $title = str_replace( '%', '', $title );
            $title = preg_replace( '/&.+?;/', '', $title );
            $title = strtolower( $title );
            $title = preg_replace( '/\s+/', '-', $title );
            $title = preg_replace( '|-+|', '-', $title );
            return trim( $title, '-' );
        }
    }

    if ( ! class_exists( 'wpdb' ) ) {
        eval(
            '
        #[\AllowDynamicProperties]
        class wpdb {
            public $prefix = "wp_";
            public $racketmanager = "wp_racketmanager_leagues";
            public $racketmanager_leagues = "wp_racketmanager_leagues";
            public $racketmanager_league_teams = "wp_racketmanager_league_teams";
            public $racketmanager_teams = "wp_racketmanager_teams";
            public $racketmanager_matches = "wp_racketmanager_matches";
            public $racketmanager_rubbers = "wp_racketmanager_rubbers";
            public $racketmanager_club_players = "wp_racketmanager_club_players";
            public $racketmanager_competitions = "wp_racketmanager_competitions";
            public $racketmanager_team_events = "wp_racketmanager_team_events";
            public $racketmanager_clubs = "wp_racketmanager_clubs";
            public $racketmanager_seasons = "wp_racketmanager_seasons";
            public $racketmanager_competitions_seasons = "wp_racketmanager_competitions_seasons";
            public $racketmanager_results_checker = "wp_racketmanager_results_checker";
            public $racketmanager_tournaments = "wp_racketmanager_tournaments";
            public $racketmanager_charges = "wp_racketmanager_charges";
            public $racketmanager_invoices = "wp_racketmanager_invoices";
            public $racketmanager_events = "wp_racketmanager_events";
            public $racketmanager_rubber_players = "wp_racketmanager_rubber_players";
            public $racketmanager_results_report = "wp_racketmanager_results_report";
            public $racketmanager_messages = "wp_racketmanager_messages";
            public $racketmanager_team_players = "wp_racketmanager_team_players";
            public $racketmanager_tournament_entries = "wp_racketmanager_tournament_entries";
            public $racketmanager_player_errors = "wp_racketmanager_player_errors";
            public $racketmanager_club_roles = "wp_racketmanager_club_roles";
            public $get_results_callback;
            public $get_row_callback;
            public $update_callback;
            public $last_query;
            public $last_error = "";
            public $insert_id = 0;
            private $data = [];
            private $last_id = 0;

            public function __construct( $dbuser, $dbpassword, $dbname, $dbhost ) {
            }

            public function prepare( $query, ...$args ) {
                if ( empty($args) ) return $query;
                if ( is_array($args[0]) && count($args) === 1 ) $args = $args[0];
                
                $prepared_args = [];
                foreach ($args as $arg) {
                    if (is_string($arg)) {
                        $prepared_args[] = "\'" . addslashes($arg) . "\'";
                    } else {
                        $prepared_args[] = $arg;
                    }
                }

                $query = str_replace( "\'%s\'", "%s", $query );
                $query = str_replace( "%d", "%s", $query );
                $query = str_replace( "%f", "%s", $query );
                
                try {
                    return vsprintf( $query, $prepared_args );
                } catch (\Throwable $e) {
                    return $query;
                }
            }
            public function get_row( $query, $output = "OBJECT" ) { 
                if ( $this->get_row_callback ) return ($this->get_row_callback)($query);
                $results = $this->get_results($query, $output);
                return !empty($results) ? $results[0] : null;
            }
            public function get_results( $query, $output = "OBJECT" ) { 
                if ( $this->get_results_callback ) return ($this->get_results_callback)($query);
                
                // Very simple mock query parser for tests
                if (preg_match("/SELECT \* FROM (\w+) WHERE `id` = (\d+)/", $query, $matches)) {
                    $table = $matches[1];
                    $id = (int)$matches[2];
                    $found = array_filter($this->data[$table] ?? [], fn($row) => $row->id == $id);
                    return array_values($found);
                }
                if (preg_match("/SELECT \* FROM (\w+) WHERE `match_id` = (\d+)/", $query, $matches)) {
                    $table = $matches[1];
                    $match_id = (int)$matches[2];
                    $found = array_filter($this->data[$table] ?? [], fn($row) => ($row->match_id ?? null) == $match_id);
                    return array_values($found);
                }
                
                return array(); 
            }
            public function get_var( $query, $x = 0, $y = 0 ) { 
                if (preg_match("/SELECT count\(\*\) FROM (\w+) WHERE match_id = (\d+)/", $query, $matches)) {
                    $table = $matches[1];
                    $match_id = (int)$matches[2];
                    return count(array_filter($this->data[$table] ?? [], fn($row) => ($row->match_id ?? null) == $match_id));
                }
                if (preg_match("/SELECT count\(\*\) FROM (\w+) WHERE `match_id` = (\d+)/", $query, $matches)) {
                    $table = $matches[1];
                    $match_id = (int)$matches[2];
                    return count(array_filter($this->data[$table] ?? [], fn($row) => ($row->match_id ?? null) == $match_id));
                }
                return null; 
            }
            public function get_col( $query = null, $x = 0 ) {
                $results = $this->get_results( $query );
                $column  = array();
                foreach ( (array) $results as $row ) {
                    $values   = array_values( (array) $row );
                    $column[] = $values[ $x ] ?? null;
                }
                return $column;
            }
            public function insert( $table, $data, $format = null ) { 
                $this->last_id++;
                $this->insert_id = $this->last_id;
                $row = (object)$data;
                $row->id = $this->insert_id;
                $this->data[$table][] = $row;
                return true; 
            }
            public function update( $table, $data, $where, $format = null, $where_format = null ) { 
                if ( $this->update_callback ) return ($this->update_callback)($table, $data, $where);
                if (isset($where["id"])) {
                    foreach ($this->data[$table] ?? [] as $row) {
                        if ($row->id == $where["id"]) {
                            foreach ($data as $k => $v) $row->$k = $v;
                        }
                    }
                }
                return true; 
            }
            public function delete( $table, $where, $where_format = null ) { 
                if (isset($where["match_id"])) {
                    $this->data[$table] = array_filter($this->data[$table] ?? [], fn($row) => ($row->match_id ?? null) != $where["match_id"]);
                }
                return true; 
            }
            public function query( $query ) { $this->last_query = $query; return true; }
            public function show_errors() {}
            public function hide_errors() {}
        }
        '
        );
    }

    if ( ! isset( $GLOBALS['wpdb'] ) ) {
        $GLOBALS['wpdb'] = new wpdb( 'user', 'password', 'dbname', 'localhost' );
    }

    if ( ! defined( 'ABSPATH' ) ) {
        define( 'ABSPATH', __DIR__ . '/' );
    }

    if ( ! function_exists( 'add_action' ) ) {
        function add_action( $tag, $function_to_add, $priority = 10, $accepted_args = 1 ) {
            if ( isset( $GLOBALS['wp_action_hooks'] ) ) {
                $GLOBALS['wp_action_hooks'][ $tag ][] = $function_to_add;
            }
            if ( ! isset( $GLOBALS['wp_stubs_added_actions'] ) ) {
                $GLOBALS['wp_stubs_added_actions'] = array();
            }
            $GLOBALS['wp_stubs_added_actions'][ $tag ][] = array(
                'callback'      => $function_to_add,
                'priority'      => $priority,
                'accepted_args' => $accepted_args,
            );
            return true;
        }
    }

    if ( ! function_exists( 'has_action' ) ) {
        function has_action( $tag, $function_to_check = false ) {
            if ( empty( $GLOBALS['wp_stubs_added_actions'][ $tag ] ) ) {
                return false;
            }
            if ( false === $function_to_check ) {
                return true;
            }
            foreach ( $GLOBALS['wp_stubs_added_actions'][ $tag ] as $entry ) {
                if ( $entry['callback'] === $function_to_check ) {
                    return $entry['priority'];
                }
            }
            return false;
        }
    }

    if ( ! function_exists( 'add_filter' ) ) {
        function add_filter( $tag, $function_to_add, $priority = 10, $accepted_args = 1 ) {
            $GLOBALS['wp_stubs_added_filters'][ $tag ][] = array(
                'callback'      => $function_to_add,
                'priority'      => $priority,
                'accepted_args' => $accepted_args,
            );
            return true;
        }
    }

    if ( ! function_exists( 'has_filter' ) ) {
        function has_filter( $tag, $function_to_check = false ) {
            if ( empty( $GLOBALS['wp_stubs_added_filters'][ $tag ] ) ) {
                return false;
            }
            if ( false === $function_to_check ) {
                return true;
            }
            foreach ( $GLOBALS['wp_stubs_added_filters'][ $tag ] as $entry ) {
                if ( $entry['callback'] === $function_to_check ) {
                    return $entry['priority'];
                }
            }
            return false;
        }
    }

    if ( ! function_exists( 'remove_filter' ) ) {
        function remove_filter( $tag, $function_to_remove, $priority = 10 ) {
            if ( empty( $GLOBALS['wp_stubs_added_filters'][ $tag ] ) ) {
                return false;
            }
            foreach ( $GLOBALS['wp_stubs_added_filters'][ $tag ] as $idx => $entry ) {
                if ( $entry['callback'] === $function_to_remove && $entry['priority'] === $priority ) {
                    unset( $GLOBALS['wp_stubs_added_filters'][ $tag ][ $idx ] );
                    return true;
                }
            }
            return false;
        }
    }

    if ( ! function_exists( 'add_rewrite_tag' ) ) {
        function add_rewrite_tag( $tag, $regex, $query = '' ) {
            return true;
        }
    }

    if ( ! function_exists( 'add_rewrite_rule' ) ) {
        function add_rewrite_rule( $regex, $query, $after = 'bottom' ) {
            $GLOBALS['wp_rewrite_rules_added'][] = array(
                'regex' => $regex,
                'query' => $query,
                'after' => $after,
            );
            return true;
        }
    }

    if ( ! function_exists( 'flush_rewrite_rules' ) ) {
        function flush_rewrite_rules( bool $hard = true ): void {
            $GLOBALS['wp_stubs_flushed_rewrite_rules']      = true;
            $GLOBALS['wp_stubs_flushed_rewrite_rules_hard'] = $hard;
        }
    }

    if ( ! function_exists( 'absint' ) ) {
        function absint( $x ) {
            return abs( intval( $x ) );
        }
    }

    if ( ! function_exists( 'wp_unslash' ) ) {
        function wp_unslash( $value ) {
            if ( is_array( $value ) ) {
                return array_map( 'wp_unslash', $value );
            }
            return is_string( $value ) ? stripslashes( $value ) : $value;
        }
    }
    if ( ! function_exists( 'wp_strip_all_tags' ) ) {
        function wp_strip_all_tags( $value ) {
            return strip_tags( $value );
        }
    }

    if ( ! function_exists( 'sanitize_text_field' ) ) {
        function sanitize_text_field( $value ) {
            return is_string( $value ) ? trim( strip_tags( $value ) ) : $value;
        }
    }

    if ( ! function_exists( 'sanitize_key' ) ) {
        function sanitize_key( $key ) {
            return is_string( $key ) ? (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ) : '';
        }
    }

    if ( ! function_exists( 'is_email' ) ) {
        function is_email( $email ) {
            if ( ! is_string( $email ) ) {
                return false;
            }
            $email = trim( $email );
            return filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
        }
    }

    if ( ! function_exists( 'sanitize_email' ) ) {
        function sanitize_email( $email ) {
            if ( ! is_string( $email ) ) {
                return '';
            }
            $email = trim( $email );
            if ( strlen( $email ) < 6 || strpos( $email, '@', 1 ) === false ) {
                return '';
            }
            list( $local, $domain ) = explode( '@', $email, 2 );
            $local = preg_replace( '/[^a-zA-Z0-9!#$%&\'*+\/=?^_`{|}~\.-]/', '', $local );
            if ( '' === $local ) {
                return '';
            }
            $domain = preg_replace( '/\.{2,}/', '', $domain );
            $domain = preg_replace( '/[^a-zA-Z0-9\.\-]/', '', $domain );
            if ( '' === $domain || strpos( $domain, '.' ) === false || str_ends_with( $domain, '.' ) ) {
                return '';
            }
            $sanitized = $local . '@' . $domain;
            return is_email( $sanitized ) ? $sanitized : '';
        }
    }

    if ( ! function_exists( 'get_locale' ) ) {
        function get_locale(): string {
            return $GLOBALS['wp_stubs_locale'] ?? 'en_GB';
        }
    }

    if ( ! function_exists( 'sanitize_textarea_field' ) ) {
        function sanitize_textarea_field( $value ) {
            return is_string( $value ) ? trim( $value ) : $value;
        }
    }

    if ( ! function_exists( 'admin_url' ) ) {
        function admin_url( string $path = '' ): string {
            return 'https://example.test/wp-admin/' . ltrim( $path, '/' );
        }
    }

    if ( ! function_exists( 'add_query_arg' ) ) {
        function add_query_arg( array|string $arg1, mixed $arg2 = '', string $arg3 = '' ): string {
            if ( is_array( $arg1 ) ) {
                $args = $arg1;
                $url  = is_string( $arg2 ) ? $arg2 : '';
            } else {
                $args = array(
                    $arg1 => $arg2,
                );
                $url = $arg3;
            }

            $pairs = array();
            foreach ( $args as $k => $v ) {
                if ( null === $v || '' === $v ) {
                    continue;
                }
                $pairs[] = rawurlencode( $k ) . '=' . rawurlencode( (string) $v );
            }
            $qs = implode( '&', $pairs );

            return $url . ( $qs ? ( str_contains( $url, '?' ) ? '&' : '?' ) . $qs : '' );
        }
    }

    if ( ! function_exists( 'mysql2date' ) ) {
        function mysql2date( string $format, string $date_string, bool $translate = true ): string|int|false {
            $timestamp = strtotime( $date_string );
            return $timestamp ? date( $format, $timestamp ) : false;
        }
    }

    if ( ! function_exists( 'rest_do_request' ) ) {
        function rest_do_request( $request ) {
            $GLOBALS['wp_stubs_last_rest_request'] = $request;
            if ( isset( $GLOBALS['wp_stubs_rest_do_request_callback'] ) && is_callable( $GLOBALS['wp_stubs_rest_do_request_callback'] ) ) {
                return ( $GLOBALS['wp_stubs_rest_do_request_callback'] )( $request );
            }
            return $GLOBALS['wp_stubs_rest_do_request_return'] ?? new WP_REST_Response();
        }
    }

    if ( ! function_exists( 'rest_url' ) ) {
        function rest_url( string $path = '' ): string {
            return 'https://example.test/wp-json/' . ltrim( $path, '/' );
        }
    }

    if ( ! function_exists( 'current_time' ) ) {
        function current_time( string $type, $gmt = 0 ): string {
            if ( isset( $GLOBALS['racketmanager_test_current_time'] ) ) {
                return (string) $GLOBALS['racketmanager_test_current_time'];
            }
            return date( 'Y-m-d H:i:s' );
        }
    }

    if ( ! function_exists( 'wp_timezone' ) ) {
        function wp_timezone(): DateTimeZone {
            return new DateTimeZone( date_default_timezone_get() );
        }
    }

    if ( ! function_exists( 'show_alert' ) ) {
        function show_alert( string $message, string $type = 'info', ?string $template = null ): void {
        }
    }

    if ( ! function_exists( 'is_user_logged_in' ) ) {
        function is_user_logged_in(): bool {
            if ( isset( $GLOBALS['wp_stubs_is_user_logged_in'] ) ) {
                return (bool) $GLOBALS['wp_stubs_is_user_logged_in'];
            }
            return ( $GLOBALS['wp_stubs_get_current_user_id'] ?? 1 ) > 0;
        }
    }

    if ( ! function_exists( 'get_current_user_id' ) ) {
        function get_current_user_id(): int {
            return $GLOBALS['wp_stubs_get_current_user_id'] ?? $GLOBALS['wp_stubs_current_user_id'] ?? 1;
        }
    }

    if ( ! function_exists( 'wp_get_current_user' ) ) {
        function wp_get_current_user() {
            if ( isset( $GLOBALS['wp_stubs_current_user'] ) ) {
                return $GLOBALS['wp_stubs_current_user'];
            }
            return (object) [
                'ID'           => $GLOBALS['wp_stubs_get_current_user_id'] ?? 1,
                'display_name' => $GLOBALS['wp_stubs_current_user_display_name'] ?? 'Test User',
            ];
        }
    }

    if ( ! function_exists( 'wp_logout_url' ) ) {
        function wp_logout_url( $redirect = '' ): string {
            return 'http://example.com/wp-login.php?action=logout';
        }
    }

    if ( ! function_exists( 'maybe_serialize' ) ) {
        function maybe_serialize( $data ) {
            if ( is_array( $data ) || is_object( $data ) ) {
                return serialize( $data );
            }
            return $data;
        }
    }

    if ( ! function_exists( 'wp_cache_get' ) ) {
        function wp_cache_get( $id, $group = '' ) {
            if ( ! empty( $GLOBALS['wp_stubs_cache_enabled'] ) ) {
                $group = $group ?: 'default';
                if ( isset( $GLOBALS['wp_stubs_cache'][ $group ][ (string) $id ] ) ) {
                    $item = $GLOBALS['wp_stubs_cache'][ $group ][ (string) $id ];
                    if ( 'serialize' === ( $GLOBALS['wp_stubs_cache_mode'] ?? 'clone' ) ) {
                        return is_object( $item ) || is_array( $item ) ? unserialize( serialize( $item ) ) : $item;
                    }
                    return is_object( $item ) ? clone $item : $item;
                }
            }
            return false;
        }
    }

    if ( ! function_exists( 'wp_cache_set' ) ) {
        function wp_cache_set( $id, $data, $group = '', $expire = 0 ) {
            if ( ! empty( $GLOBALS['wp_stubs_cache_enabled'] ) ) {
                $group = $group ?: 'default';
                if ( 'serialize' === ( $GLOBALS['wp_stubs_cache_mode'] ?? 'clone' ) ) {
                    $GLOBALS['wp_stubs_cache'][ $group ][ (string) $id ] = is_object( $data ) || is_array( $data ) ? unserialize( serialize( $data ) ) : $data;
                } else {
                    $GLOBALS['wp_stubs_cache'][ $group ][ (string) $id ] = is_object( $data ) ? clone $data : $data;
                }
            }
            return true;
        }
    }

    if ( ! function_exists( 'wp_verify_nonce' ) ) {
        function wp_verify_nonce( $nonce, $action = -1 ) {
            $GLOBALS['wp_stubs_wp_verify_nonce_calls'][] = [
                'nonce'  => $nonce,
                'action' => $action,
            ];
            if ( isset( $GLOBALS['wp_stubs_valid_nonce_actions'] ) && is_array( $GLOBALS['wp_stubs_valid_nonce_actions'] ) ) {
                return in_array( $action, $GLOBALS['wp_stubs_valid_nonce_actions'], true );
            }
            return $GLOBALS['wp_stubs_wp_verify_nonce_return'] ?? true;
        }
    }

    if ( ! function_exists( 'wp_remote_post' ) ) {
        function wp_remote_post( $url, $args = array() ) {
            return $GLOBALS['wp_stubs_wp_remote_post_return'] ?? array( 'body' => '{"success":true}' );
        }
    }

    if ( ! function_exists( 'check_password_reset_key' ) ) {
        function check_password_reset_key( $key, $login ) {
            if ( array_key_exists( 'wp_stubs_check_password_reset_key_return', $GLOBALS ) ) {
                return $GLOBALS['wp_stubs_check_password_reset_key_return'];
            }
            if ( empty( $key ) || empty( $login ) ) {
                return new WP_Error( 'invalid_key', 'Invalid key' );
            }
            $user = new stdClass();
            $user->ID = 1;
            $user->user_login = $login;
            return $user;
        }
    }

    if ( ! function_exists( 'wp_create_nonce' ) ) {
        function wp_create_nonce( $action = -1 ): string {
            return 'stub-nonce-' . (string) $action;
        }
    }

    if ( ! function_exists( 'wp_die' ) ) {
        function wp_die( mixed $message = '', string|int $title = '', array|int|string $args = [] ): mixed {
            $GLOBALS['wp_stubs_last_wp_die'] = [
                'message' => $message,
                'title'   => $title,
                'args'    => $args,
            ];

            if ( isset( $GLOBALS['wp_stubs_wp_die_handler'] ) && is_callable( $GLOBALS['wp_stubs_wp_die_handler'] ) ) {
                return ( $GLOBALS['wp_stubs_wp_die_handler'] )( $message, $title, $args );
            }

            if ( ! empty( $GLOBALS['wp_stubs_throw_on_wp_die'] ) ) {
                $status = match ( true ) {
                    is_array( $args ) && isset( $args['response'] ) && is_numeric( $args['response'] ) => (int) $args['response'],
                    is_numeric( $args ) => (int) $args,
                    default => 500,
                };

                $errorMessage = match ( true ) {
                    $message instanceof \WP_Error || ( is_object( $message ) && method_exists( $message, 'get_error_message' ) ) => $message->get_error_message(),
                    is_scalar( $message ) || ( is_object( $message ) && method_exists( $message, '__toString' ) ) => (string) $message,
                    default => 'wp_die called',
                };

                throw new \RuntimeException( $errorMessage, $status );
            }

            return null;
        }
    }

    if ( ! function_exists( 'status_header' ) ) {
        function status_header( $code, $description = '' ) {
            $GLOBALS['wp_stubs_last_status_header'] = (int) $code;
        }
    }

    if ( ! function_exists( 'wp_send_json_success' ) ) {
        #[NoReturn]
        function wp_send_json_success( $data = null, $status_code = null, $options = 0 ) {
            header( 'Content-Type: application/json; charset=utf-8' );
            echo json_encode( array( 'success' => true, 'data' => $data ) );
            die();
        }
    }

    if ( ! function_exists( 'wp_send_json_error' ) ) {
        #[NoReturn]
        function wp_send_json_error( $data = null, $status_code = null, $options = 0 ) {
            header( 'Content-Type: application/json; charset=utf-8' );
            echo json_encode( array( 'success' => false, 'data' => $data ) );
            die();
        }
    }

    if ( ! function_exists( 'stripslashes' ) ) {
        function stripslashes( $value ) {
            return is_string( $value ) ? str_replace( '\\', '', $value ) : $value;
        }
    }

    if ( ! function_exists( 'is_admin' ) ) {
        function is_admin(): bool {
            return (bool) ( $GLOBALS['wp_stubs_is_admin'] ?? false );
        }
    }

    if ( ! function_exists( 'paginate_links' ) ) {
        function paginate_links( $args = '' ) {
            $GLOBALS['paginate_links_last_args'] = $args;
            return '';
        }
    }
}

namespace Racketmanager\Util {
    if ( ! function_exists( 'Racketmanager\Util\get_users' ) ) {
        function get_users( $args = [] ) {
            if ( isset( $GLOBALS['wp_stubs_get_users'] ) ) {
                return is_callable( $GLOBALS['wp_stubs_get_users'] )
                    ? ( $GLOBALS['wp_stubs_get_users'] )( $args )
                    : (array) $GLOBALS['wp_stubs_get_users'];
            }
            return [];
        }
    }
}

namespace {
    if ( ! function_exists( 'is_serialized' ) ) {
        function is_serialized( $data ): bool {
            return is_string( $data ) && preg_match( '/^([adObis]):/', $data );
        }
    }

    if ( ! function_exists( 'wp_register_script' ) ) {
        function wp_register_script( $handle, $src, $deps = array(), $ver = false, $in_footer = false ): bool {
            $GLOBALS['wp_stubs_registered_scripts'][ $handle ] = compact( 'handle', 'src', 'deps', 'ver', 'in_footer' );
            return true;
        }
    }

    if ( ! function_exists( 'wp_enqueue_script' ) ) {
        function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ): void {
            if ( ! empty( $src ) || ! empty( $deps ) || false !== $ver ) {
                $GLOBALS['wp_stubs_enqueued_scripts'][ $handle ] = compact( 'handle', 'src', 'deps', 'ver', 'in_footer' );
            } elseif ( isset( $GLOBALS['wp_stubs_registered_scripts'][ $handle ] ) ) {
                $GLOBALS['wp_stubs_enqueued_scripts'][ $handle ] = $GLOBALS['wp_stubs_registered_scripts'][ $handle ];
            } else {
                $GLOBALS['wp_stubs_enqueued_scripts'][ $handle ] = compact( 'handle', 'src', 'deps', 'ver', 'in_footer' );
            }
            $GLOBALS['wp_stubs_enqueued_scripts_order'][] = $handle;
        }
    }

    if ( ! function_exists( 'wp_register_style' ) ) {
        function wp_register_style( $handle, $src, $deps = array(), $ver = false, $media = 'all' ): bool {
            $GLOBALS['wp_stubs_registered_styles'][ $handle ] = compact( 'handle', 'src', 'deps', 'ver', 'media' );
            return true;
        }
    }

    if ( ! function_exists( 'wp_enqueue_style' ) ) {
        function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false, $media = 'all' ): void {
            $GLOBALS['wp_stubs_enqueued_styles'][ $handle ] = compact( 'handle', 'src', 'deps', 'ver', 'media' );
        }
    }

    if ( ! function_exists( 'wp_add_inline_script' ) ) {
        function wp_add_inline_script( $handle, $data, $position = 'after' ): bool {
            $GLOBALS['wp_stubs_inline_scripts'][ $handle ][] = compact( 'data', 'position' );
            return true;
        }
    }

    if ( ! function_exists( 'wp_localize_script' ) ) {
        function wp_localize_script( $handle, $object_name, $l10n ): bool {
            $GLOBALS['wp_stubs_localized_scripts'][ $handle ][ $object_name ] = $l10n;
            return true;
        }
    }

    if ( ! function_exists( 'wp_register_script_module' ) ) {
        function wp_register_script_module( $id, $src, $deps = array(), $version = false ): bool {
            $GLOBALS['wp_stubs_registered_script_modules'][ $id ] = compact( 'id', 'src', 'deps', 'version' );
            return true;
        }
    }

    if ( ! function_exists( 'wp_enqueue_script_module' ) ) {
        function wp_enqueue_script_module( $id ): void {
            $GLOBALS['wp_stubs_enqueued_script_modules'][ $id ] = true;
        }
    }

    if ( ! function_exists( 'bloginfo' ) ) {
        function bloginfo( $show = '' ): void {
            echo 'https://example.com';
        }
    }

    if ( ! function_exists( 'language_attributes' ) ) {
        function language_attributes( $doctype = 'html' ): void {
            echo 'lang="en-GB"';
        }
    }

    if ( ! function_exists( 'wp_head' ) ) {
        function wp_head(): void {}
    }

    if ( ! function_exists( 'body_class' ) ) {
        function body_class( $class = '' ): void {
            $classes = is_array( $class ) ? implode( ' ', $class ) : (string) $class;
            echo 'class="' . ( $classes ? esc_attr( $classes ) : '' ) . '"';
        }
    }

    if ( ! function_exists( 'wp_body_open' ) ) {
        function wp_body_open(): void {}
    }

    if ( ! function_exists( 'wp_footer' ) ) {
        function wp_footer(): void {}
    }

    if ( ! function_exists( 'get_current_screen' ) ) {
        function get_current_screen() {
            return $GLOBALS['wp_stubs_current_screen'] ?? null;
        }
    }

    if ( ! function_exists( 'plugins_url' ) ) {
        function plugins_url( $path = '', $plugin = '' ): string {
            return 'https://example.com/wp-content/plugins/' . ltrim( $path, '/' );
        }
    }

    if ( ! function_exists( 'wp_cache_add' ) ) {
        function wp_cache_add( $id, $data, $group = '', $expire = 0 ) {
            $GLOBALS['wp_stubs_cache_added'][] = array( $id, $data, $group, $expire );
            if ( ! empty( $GLOBALS['wp_stubs_cache_enabled'] ) ) {
                $group = $group ?: 'default';
                $GLOBALS['wp_stubs_cache'][ $group ][ (string) $id ] = $data;
            }
            return true;
        }
    }

    if ( ! function_exists( 'wp_get_theme' ) ) {
        function wp_get_theme() {
            return new class() {
                public function get_page_templates(): array {
                    return $GLOBALS['wp_stubs_theme_page_templates'] ?? [];
                }
            };
        }
    }

    if ( ! function_exists( 'get_theme_root' ) ) {
        function get_theme_root(): string {
            return $GLOBALS['wp_stubs_theme_root'] ?? '/var/www/wp-content/themes';
        }
    }

    if ( ! function_exists( 'get_stylesheet' ) ) {
        function get_stylesheet(): string {
            return $GLOBALS['wp_stubs_stylesheet'] ?? 'my-theme';
        }
    }

    if ( ! function_exists( 'get_post_meta' ) ) {
        function get_post_meta( int $post_id, string $key = '', bool $single = false ) {
            $meta = $GLOBALS['wp_stubs_post_meta'][ $post_id ][ $key ] ?? null;
            if ( null === $meta ) {
                return $single ? '' : [];
            }
            if ( $single ) {
                return is_array( $meta ) ? ( $meta[0] ?? '' ) : $meta;
            }
            return is_array( $meta ) ? $meta : [ $meta ];
        }
    }

    if ( ! function_exists( 'get_post_field' ) ) {
        function get_post_field( string $field, $post = null, string $context = 'display' ): string {
            if ( null === $post && isset( $GLOBALS['post'] ) && is_object( $GLOBALS['post'] ) ) {
                return (string) ( $GLOBALS['post']->$field ?? '' );
            }
            if ( is_object( $post ) ) {
                return (string) ( $post->$field ?? '' );
            }
            return '';
        }
    }

    if ( ! function_exists( 'get_the_ID' ) ) {
        function get_the_ID() {
            if ( array_key_exists( 'wp_stubs_the_ID', $GLOBALS ) ) {
                return $GLOBALS['wp_stubs_the_ID'];
            }
            if ( isset( $GLOBALS['post'] ) && is_object( $GLOBALS['post'] ) && isset( $GLOBALS['post']->ID ) ) {
                return $GLOBALS['post']->ID;
            }
            return false;
        }
    }

    if ( ! function_exists( 'is_category' ) ) {
        function is_category( $category = '' ): bool {
            $current = $GLOBALS['wp_stubs_is_category'] ?? false;
            if ( empty( $category ) ) {
                return (bool) $current;
            }
            if ( is_array( $current ) ) {
                return in_array( $category, $current, true );
            }
            return $current === $category;
        }
    }

    if ( ! function_exists( 'wp_cache_delete' ) ) {
        function wp_cache_delete( $id, $group = '' ) {
            $GLOBALS['wp_stubs_cache_deleted'][] = array( $id, $group );
            if ( ! empty( $GLOBALS['wp_stubs_cache_enabled'] ) ) {
                $group = $group ?: 'default';
                unset( $GLOBALS['wp_stubs_cache'][ $group ][ (string) $id ] );
            }
            return true;
        }
    }

    if ( ! function_exists( 'wp_cache_flush' ) ) {
        function wp_cache_flush(): bool {
            $GLOBALS['wp_stubs_cache_flush_calls'] = ( $GLOBALS['wp_stubs_cache_flush_calls'] ?? 0 ) + 1;
            $GLOBALS['wp_stubs_cache'] = [];
            return true;
        }
    }

    if ( ! function_exists( 'wp_cache_supports' ) ) {
        function wp_cache_supports( string $feature ): bool {
            return 'flush_group' === $feature && ( $GLOBALS['wp_stubs_cache_supports_flush_group'] ?? true );
        }
    }

    if ( ! function_exists( 'wp_cache_flush_group' ) ) {
        function wp_cache_flush_group( string $group ): bool {
            $GLOBALS['wp_stubs_cache_flushed_groups'][] = $group;
            if ( ! wp_cache_supports( 'flush_group' ) ) {
                return false;
            }
            if ( ! empty( $GLOBALS['wp_stubs_cache_enabled'] ) ) {
                unset( $GLOBALS['wp_stubs_cache'][ $group ] );
            }
            return true;
        }
    }

    if ( ! function_exists( 'selected' ) ) {
        function selected( $selected, $current = true, $echo = true ) {
            $result = ( (string) $selected === (string) $current ) ? ' selected="selected"' : '';
            if ( $echo ) {
                echo $result;
            }
            return $result;
        }
    }

    if ( ! function_exists( 'checked' ) ) {
        function checked( $checked, $current = true, $echo = true ) {
            $result = ( (string) $checked === (string) $current ) ? ' checked="checked"' : '';
            if ( $echo ) {
                echo $result;
            }
            return $result;
        }
    }

    if ( ! function_exists( 'disabled' ) ) {
        function disabled( $disabled, $current = true, $echo = true ) {
            $result = ( (string) $disabled === (string) $current ) ? ' disabled="disabled"' : '';
            if ( $echo ) {
                echo $result;
            }
            return $result;
        }
    }

    if ( ! function_exists( 'get_permalink' ) ) {
        function get_permalink( $post = 0, $leavename = false ) {
            return 'https://example.test/page/' . ( is_object( $post ) ? ( $post->ID ?? 0 ) : $post );
        }
    }

    if ( ! function_exists( 'sanitize_url' ) ) {
        function sanitize_url( string $url, array $protocols = array( 'http', 'https', 'ftp', 'ftps', 'mailto', 'news', 'irc', 'gopher', 'nntp', 'feed', 'telnet', 'mms', 'rtsp', 'svn', 'tel', 'fax', 'xmpp', 'webcal', 'urn' ) ): string {
            return filter_var( $url, FILTER_SANITIZE_URL ) ?: '';
        }
    }

    if ( ! function_exists( 'wp_validate_redirect' ) ) {
        function wp_validate_redirect( string $location, string $default = '' ): string {
            return $location ?: $default;
        }
    }

    if ( ! function_exists( 'wp_signon' ) ) {
        function wp_signon( array $credentials = array(), $secure_cookie = '' ) {
            $GLOBALS['wp_stubs_last_signon_args'] = $credentials;
            if ( isset( $GLOBALS['wp_stubs_signon_error'] ) ) {
                return $GLOBALS['wp_stubs_signon_error'];
            }
            return (object) array( 'ID' => 1, 'user_login' => $credentials['user_login'] ?? 'user' );
        }
    }

    if ( ! function_exists( 'get_user_meta' ) ) {
        function get_user_meta( int $user_id, string $key = '', bool $single = false ) {
            $user_meta = $GLOBALS['wp_stubs_user_meta'][ $user_id ][ $key ] ?? array();
            if ( $single ) {
                return is_array( $user_meta ) ? ( $user_meta[0] ?? '' ) : $user_meta;
            }
            return is_array( $user_meta ) ? $user_meta : array( $user_meta );
        }
    }

    if ( ! function_exists( 'add_user_meta' ) ) {
        function add_user_meta( int $user_id, string $meta_key, $meta_value, bool $unique = false ): bool {
            if ( ! isset( $GLOBALS['wp_stubs_user_meta'][ $user_id ][ $meta_key ] ) ) {
                $GLOBALS['wp_stubs_user_meta'][ $user_id ][ $meta_key ] = array();
            }
            $GLOBALS['wp_stubs_user_meta'][ $user_id ][ $meta_key ][] = (string) $meta_value;
            return true;
        }
    }

    if ( ! function_exists( 'delete_user_meta' ) ) {
        function delete_user_meta( int $user_id, string $meta_key, $meta_value = '' ): bool {
            if ( isset( $GLOBALS['wp_stubs_user_meta'][ $user_id ][ $meta_key ] ) ) {
                if ( $meta_value !== '' ) {
                    $GLOBALS['wp_stubs_user_meta'][ $user_id ][ $meta_key ] = array_values(
                        array_filter(
                            $GLOBALS['wp_stubs_user_meta'][ $user_id ][ $meta_key ],
                            fn( $val ) => (string) $val !== (string) $meta_value
                        )
                    );
                } else {
                    unset( $GLOBALS['wp_stubs_user_meta'][ $user_id ][ $meta_key ] );
                }
            }
            return true;
        }
    }

    if ( ! function_exists( 'update_user_meta' ) ) {
        function update_user_meta( $user_id, $meta_key, $meta_value, $prev_value = '' ) {
            $GLOBALS['wp_stubs_update_user_meta'][] = array( (int) $user_id, (string) $meta_key, $meta_value );
            $GLOBALS['wp_stubs_user_meta'][ (int) $user_id ][ (string) $meta_key ] = is_array( $meta_value ) ? $meta_value : array( $meta_value );
            return true;
        }
    }

    if ( ! function_exists( 'wp_update_user' ) ) {
        function wp_update_user( $userdata ) {
            $GLOBALS['wp_stubs_wp_update_user'][] = $userdata;
            if ( isset( $GLOBALS['wp_stubs_wp_update_user_callback'] ) && is_callable( $GLOBALS['wp_stubs_wp_update_user_callback'] ) ) {
                return $GLOBALS['wp_stubs_wp_update_user_callback']( $userdata );
            }
            if ( ! empty( $GLOBALS['wp_stubs_wp_update_user_error'] ) ) {
                $message = is_string( $GLOBALS['wp_stubs_wp_update_user_error'] )
                    ? $GLOBALS['wp_stubs_wp_update_user_error']
                    : 'Unable to update user';
                return new WP_Error( 'update_failed', $message );
            }
            return (int) ( $userdata['ID'] ?? 0 );
        }
    }

    if ( ! function_exists( 'wp_set_password' ) ) {
        function wp_set_password( $password, $user_id ) {
            $GLOBALS['wp_stubs_wp_set_password'][] = array( $password, (int) $user_id );
        }
    }

    if ( ! function_exists( 'wp_set_auth_cookie' ) ) {
        function wp_set_auth_cookie( $user_id, $remember = false, $secure = '' ) {
            $GLOBALS['wp_stubs_wp_set_auth_cookie'][] = array( (int) $user_id, $remember, $secure );
        }
    }

    if ( ! function_exists( 'esc_url_raw' ) ) {
        function esc_url_raw( $url ) {
            $url = str_replace( ' ', '%20', (string) $url );
            return preg_replace( '|[^a-z0-9-~+_.?#=!&;,/:%@$\\|*\'()\\[\\]\\x80-\\xff]|i', '', $url ) ?: '';
        }
    }

    if ( ! function_exists( 'esc_url' ) ) {
        function sanitize_title( $title ) {
            return strtolower( str_replace( ' ', '-', $title ) );
        }

        function esc_url( $url ) {
            return $url;
        }
    }

    if ( ! function_exists( 'esc_attr' ) ) {
        function esc_attr( $text ) {
            return $text;
        }
    }

    if ( ! function_exists( 'wp_json_encode' ) ) {
        function wp_json_encode( $data ) {
            return json_encode( $data );
        }
    }

    if ( ! function_exists( 'wp_next_scheduled' ) ) {
        function wp_next_scheduled( $hook, $args = [] ) {
            if ( isset( $GLOBALS['wp_stubs_next_scheduled_callback'] ) ) {
                return $GLOBALS['wp_stubs_next_scheduled_callback']( $hook, $args );
            }
            return false;
        }
    }

    if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) {
        function wp_clear_scheduled_hook( $hook, $args = [] ) {
            if ( isset( $GLOBALS['wp_stubs_clear_scheduled_hook_callback'] ) ) {
                return $GLOBALS['wp_stubs_clear_scheduled_hook_callback']( $hook, $args );
            }
            return 0;
        }
    }

    if ( ! isset( $GLOBALS['wp_scheduled_events'] ) ) {
        $GLOBALS['wp_scheduled_events'] = [];
    }

    if ( ! function_exists( 'wp_schedule_single_event' ) ) {
        function wp_schedule_single_event( $timestamp, $hook, $args = [], $wp_error = false ) {
            if ( isset( $GLOBALS['wp_stubs_schedule_single_event_callback'] ) ) {
                return $GLOBALS['wp_stubs_schedule_single_event_callback']( $timestamp, $hook, $args, $wp_error );
            }
            $GLOBALS['wp_scheduled_events'][] = [
                'timestamp' => $timestamp,
                'hook'      => $hook,
                'args'      => $args,
                'wp_error'  => $wp_error,
            ];
            return true;
        }
    }

    if ( ! function_exists( 'as_enqueue_async_action' ) ) {
        /**
         * Stubs Action Scheduler async enqueue function.
         *
         * @param string               $hook Action hook name.
         * @param array<string, mixed> $args Arguments.
         * @param string               $group Group name.
         * @return int Action ID.
         */
        function as_enqueue_async_action( string $hook, array $args = [], string $group = '' ): int {
            if ( isset( $GLOBALS['wp_stubs_as_enqueue_async_action_callback'] ) ) {
                return (int) $GLOBALS['wp_stubs_as_enqueue_async_action_callback']( $hook, $args, $group );
            }
            $GLOBALS['as_enqueued_async_actions'][] = [
                'hook'  => $hook,
                'args'  => $args,
                'group' => $group,
            ];
            return 1;
        }
    }

    if ( ! function_exists( 'as_schedule_single_action' ) ) {
        /**
         * Stubs Action Scheduler single action schedule function.
         *
         * @param int                  $timestamp Execution timestamp.
         * @param string               $hook Action hook name.
         * @param array<string, mixed> $args Arguments.
         * @param string               $group Group name.
         * @return int Action ID.
         */
        function as_schedule_single_action( int $timestamp, string $hook, array $args = [], string $group = '' ): int {
            if ( isset( $GLOBALS['wp_stubs_as_schedule_single_action_callback'] ) ) {
                return (int) $GLOBALS['wp_stubs_as_schedule_single_action_callback']( $timestamp, $hook, $args, $group );
            }
            $GLOBALS['as_scheduled_single_actions'][] = [
                'timestamp' => $timestamp,
                'hook'      => $hook,
                'args'      => $args,
                'group'     => $group,
            ];
            return 1;
        }
    }

    if ( ! function_exists( 'wp_schedule_event' ) ) {
        function wp_schedule_event( $timestamp, $recurrence, $hook, $args = [], $wp_error = false ) {
            if ( isset( $GLOBALS['wp_stubs_schedule_event_callback'] ) ) {
                return $GLOBALS['wp_stubs_schedule_event_callback']( $timestamp, $recurrence, $hook, $args, $wp_error );
            }
            $GLOBALS['wp_recurring_events'][] = [
                'timestamp'  => $timestamp,
                'recurrence' => $recurrence,
                'hook'       => $hook,
                'args'       => $args,
            ];
            return true;
        }
    }

    if ( ! function_exists( '__' ) ) {
        function __( string $text, string $domain = '' ): string {
            if ( isset( $GLOBALS['wp_stubs_translate_callback'] ) ) {
                return $GLOBALS['wp_stubs_translate_callback']( $text, $domain );
            }
            return $text;
        }
    }

    if ( ! function_exists( '_e' ) ) {
        function _e( string $text, string $domain = '' ): void {
            echo $text;
        }
    }

    if ( ! function_exists( '_n' ) ) {
        function _n( string $single, string $plural, $number, string $domain = '' ): string {
            return $number == 1 ? $single : $plural;
        }
    }

    if ( ! isset( $GLOBALS['wp'] ) ) {
        $GLOBALS['wp'] = new class() {
            public function set_query_var( $key, $value ) {}
        };
    }

    if ( ! isset( $GLOBALS['racketmanager'] ) ) {
        $GLOBALS['racketmanager'] = new class() {
            public $container;
            public string $date_format = 'Y-m-d';
            public string $site_url = 'https://example.test';
            public string $site_name = 'RacketManager';
            public $shortcodes;

            public function __construct() {
                $this->shortcodes = new class() {
                    public function load_template( string $slug, array $args = [], string $sub_directory = '' ): string {
                        return 'Template: ' . $slug;
                    }
                };
                $this->container = new class() {
                    public function has( string $id ): bool {
                        return in_array(
                            $id,
                            [
                                'competition_service',
                                'club_service',
                                'player_service',
                                'registration_service',
                            ],
                            true
                        );
                    }
                    public function get( string $id ): object {
                        $reflection = null;
                        try {
                            switch ( $id ) {
                                case 'competition_service':
                                    $reflection = new ReflectionClass( 'Racketmanager\Services\Competition_Service' );
                                    break;
                                case 'club_service':
                                    $reflection = new ReflectionClass( 'Racketmanager\Services\Club_Service' );
                                    break;
                                case 'player_service':
                                    $reflection = new ReflectionClass( 'Racketmanager\Services\Player_Service' );
                                    break;
                                case 'registration_service':
                                    $reflection = new ReflectionClass( 'Racketmanager\Services\Registration_Service' );
                                    break;
                            }
                        } catch ( Exception ) {
                            return new stdClass();
                        }

                        if ( $reflection ) {
                            return $reflection->newInstanceWithoutConstructor();
                        }

                        return new stdClass();
                    }
                };
            }

            public function get_options(): array {
                return [
                    'league' => [
                        'resultConfirmation' => 'manual',
                    ],
                    'tournament' => [
                        'resultConfirmation' => 'manual',
                    ],
                ];
            }

            public function get_confirmation_email( string $type ): string {
                return 'admin@example.test';
            }
        };
    }

    if ( ! function_exists( 'get_userdata' ) ) {
        function get_userdata( $user_id ) {
            $user_id = (int) $user_id;
            if ( ! empty( $GLOBALS['wp_stubs_users_not_found'][ $user_id ] ) ) {
                return false;
            }
            if ( isset( $GLOBALS['wp_stubs_userdata'][ $user_id ] ) ) {
                return $GLOBALS['wp_stubs_userdata'][ $user_id ];
            }
            $data = (object) [
                'ID'           => $user_id,
                'display_name' => 'User ' . $user_id,
                'user_email'   => 'user' . $user_id . '@example.test',
            ];
            return (object) [
                'data'         => $data,
                'ID'           => $user_id,
                'display_name' => 'User ' . $user_id,
                'user_email'   => 'user' . $user_id . '@example.test',
            ];
        }
    }

    if ( ! function_exists( 'get_user_by' ) ) {
        function get_user_by( $field, $value ) {
            if ( isset( $GLOBALS['wp_stubs_users'][ $field ][ $value ] ) ) {
                return $GLOBALS['wp_stubs_users'][ $field ][ $value ];
            }
            if ( 'id' === $field && isset( $GLOBALS['wp_stubs_users'][ $value ] ) ) {
                return $GLOBALS['wp_stubs_users'][ $value ];
            }
            return false;
        }
    }

    if ( ! function_exists( 'get_users' ) ) {
        function get_users( $args = [] ) {
            if ( isset( $GLOBALS['wp_stubs_get_users'] ) ) {
                return is_callable( $GLOBALS['wp_stubs_get_users'] )
                    ? ( $GLOBALS['wp_stubs_get_users'] )( $args )
                    : (array) $GLOBALS['wp_stubs_get_users'];
            }
            return [];
        }
    }

    if ( ! function_exists( 'add_shortcode' ) ) {
        function add_shortcode( string $tag, $callback ): void {
            $GLOBALS['shortcode_tags'][ $tag ] = $callback;
            $GLOBALS['wp_stubs_added_shortcodes'][ $tag ] = $callback;
        }
    }

    if ( ! function_exists( 'remove_shortcode' ) ) {
        function remove_shortcode( string $tag ): void {
            unset( $GLOBALS['shortcode_tags'][ $tag ] );
        }
    }

    if ( ! function_exists( 'shortcode_exists' ) ) {
        function shortcode_exists( string $tag ): bool {
            return isset( $GLOBALS['shortcode_tags'] )
                && is_array( $GLOBALS['shortcode_tags'] )
                && array_key_exists( $tag, $GLOBALS['shortcode_tags'] );
        }
    }

    if ( ! function_exists( 'do_shortcode' ) ) {
        function do_shortcode( string $content, bool $ignore_html = false ): string {
            if ( preg_match( '/^\[([a-zA-Z0-9_\-]+)(?:\s+([^\]]*))?\]$/', $content, $matches ) ) {
                $tag      = $matches[1];
                $raw_atts = $matches[2] ?? '';

                $atts     = [];
                if ( '' !== trim( $raw_atts ) ) {
                    preg_match_all( '/([a-zA-Z0-9_\-]+)=(?:[\'"]([^\'"]*)[\'"]|(\S+))/', $raw_atts, $attr_matches, PREG_SET_ORDER );
                    foreach ( $attr_matches as $m ) {
                        $atts[ $m[1] ] = $m[2] ?? ( $m[3] ?? '' );
                    }
                }

                $pre = apply_filters( 'pre_do_shortcode_tag', false, $tag, $atts, [ $content ] );
                if ( false !== $pre ) {
                    return (string) $pre;
                }

                $callback = $GLOBALS['shortcode_tags'][ $tag ] ?? null;
                if ( null !== $callback && is_callable( $callback ) ) {
                    $output = (string) call_user_func( $callback, $atts, '', $tag );
                } elseif ( 'season-dropdown' === $tag ) {
                    $output = "<select name='season'></select>";
                } elseif ( 'match-dropdown' === $tag ) {
                    $output = "<select name='match_id'></select>";
                } elseif ( 'event-dropdown' === $tag ) {
                    $output = "<select name='event_id'></select>";
                } elseif ( 'league-dropdown' === $tag ) {
                    $output = "<select name='league_id'></select>";
                } else {
                    $output = $content;
                }

                return (string) apply_filters( 'do_shortcode_tag', $output, $tag, $atts, [ $content ] );
            }

            return $content;
        }
    }

    if ( ! function_exists( 'get_query_var' ) ) {
        function get_query_var( $var, $default = '' ) {
            if ( isset( $GLOBALS['wp_query'] ) && is_object( $GLOBALS['wp_query'] ) && method_exists( $GLOBALS['wp_query'], 'get' ) ) {
                return $GLOBALS['wp_query']->get( $var, $default );
            }
            if ( isset( $GLOBALS['wp_query']->query_vars[ $var ] ) ) {
                return $GLOBALS['wp_query']->query_vars[ $var ];
            }
            return $GLOBALS['query_vars'][ $var ] ?? $default;
        }
    }

    if ( ! function_exists( 'set_query_var' ) ) {
        function set_query_var( $var, $value ) {
            if ( isset( $GLOBALS['wp_query'] ) && is_object( $GLOBALS['wp_query'] ) && method_exists( $GLOBALS['wp_query'], 'set' ) ) {
                $GLOBALS['wp_query']->set( $var, $value );
            } elseif ( isset( $GLOBALS['wp_query'] ) && is_object( $GLOBALS['wp_query'] ) ) {
                $GLOBALS['wp_query']->query_vars[ $var ] = $value;
            }
            $GLOBALS['query_vars'][ $var ] = $value;
        }
    }

    if ( ! function_exists( 'is_user_logged_in' ) ) {
        function is_user_logged_in(): bool {
            return $GLOBALS['wp_stubs_is_user_logged_in'] ?? false;
        }
    }

    if ( ! function_exists( 'get_current_user_id' ) ) {
        function get_current_user_id(): int {
            return $GLOBALS['wp_stubs_current_user_id'] ?? 0;
        }
    }

    if ( ! function_exists( 'wp_get_current_user' ) ) {
        function wp_get_current_user() {
            $user_id = get_current_user_id();
            return (object) [
                'ID' => $user_id,
                'display_name' => 'User ' . $user_id,
                'user_email' => 'user' . $user_id . '@example.test',
            ];
        }
    }

    if ( ! function_exists( 'home_url' ) ) {
        function home_url( $path = '' ): string {
            return 'https://example.test' . ( $path ? '/' . ltrim( $path, '/' ) : '' );
        }
    }

    if ( ! function_exists( 'wp_mail' ) ) {
        function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
            $GLOBALS['wp_mail_calls'][] = array(
                'to'          => $to,
                'subject'     => $subject,
                'message'     => $message,
                'headers'     => $headers,
                'attachments' => $attachments,
            );
            return true;
        }
    }

    if ( ! defined( 'RACKETMANAGER_PATH' ) ) {
        define( 'RACKETMANAGER_PATH', dirname( __DIR__ ) . '/' );
    }

    if ( ! defined( 'RACKETMANAGER_URL' ) ) {
        define( 'RACKETMANAGER_URL', 'https://example.test/wp-content/plugins/racketmanager/' );
    }

    if ( ! defined( 'RACKETMANAGER_IS_INVALID' ) ) {
        define( 'RACKETMANAGER_IS_INVALID', 'is-invalid' );
    }

    if ( ! defined( 'RACKETMANAGER_CHECKED' ) ) {
        define( 'RACKETMANAGER_CHECKED', 'checked' );
    }

    if ( ! defined( 'RACKETMANAGER_FROM_EMAIL' ) ) {
        define( 'RACKETMANAGER_FROM_EMAIL', 'From: ' );
    }

    if ( ! defined( 'RACKETMANAGER_CC_EMAIL' ) ) {
        define( 'RACKETMANAGER_CC_EMAIL', 'Cc: ' );
    }

    if ( ! defined( 'RACKETMANAGER_BCC_EMAIL' ) ) {
        define( 'RACKETMANAGER_BCC_EMAIL', 'Bcc: ' );
    }

    if ( ! function_exists( 'current_user_can' ) ) {
        function current_user_can( $capability, ...$args ) {
            $GLOBALS['wp_stubs_current_user_can_calls'][] = [
                'capability' => $capability,
                'args'       => $args,
            ];
            if ( isset( $GLOBALS['wp_stubs_current_user_can_callback'] ) && is_callable( $GLOBALS['wp_stubs_current_user_can_callback'] ) ) {
                return (bool) call_user_func( $GLOBALS['wp_stubs_current_user_can_callback'], $capability, ...$args );
            }
            return $GLOBALS['wp_stubs_current_user_can'] ?? false;
        }
    }

    if ( ! class_exists( 'WP_Error' ) ) {
        eval(
            '
        class WP_Error {
            public array $errors = array();
            public array $error_data = array();

            public function __construct( $code = "", $message = "", $data = "" ) {
                if ( ! empty( $code ) ) {
                    $this->add( $code, $message, $data );
                }
            }

            public function add( $code, $message, $data = "" ): void {
                $this->errors[ $code ][] = $message;
                if ( ! empty( $data ) ) {
                    $this->error_data[ $code ] = $data;
                }
            }

            public function add_data( $data, $code = "" ): void {
                if ( empty( $code ) ) {
                    $code = $this->get_error_code();
                }
                $this->error_data[ $code ] = $data;
            }

            public function get_error_code(): string|int {
                $codes = $this->get_error_codes();
                return $codes[0] ?? "";
            }

            public function get_error_messages( $code = "" ) {
                if ( empty( $code ) ) {
                    $all = array();
                    foreach ( $this->errors as $messages ) {
                        $all = array_merge( $all, $messages );
                    }
                    return $all;
                }
                return $this->errors[ $code ] ?? array();
            }

            public function get_error_codes(): array {
                return array_keys( $this->errors );
            }

            public function get_error_message( $code = "" ): mixed {
                $messages = $this->get_error_messages( $code );
                return $messages[0] ?? "";
            }

            public function get_error_data( $code = "" ) {
                if ( empty( $code ) ) {
                    $code = $this->get_error_code();
                }
                return $this->error_data[ $code ] ?? null;
            }
        }
        '
        );
    }

    if ( ! function_exists( 'is_wp_error' ) ) {
        function is_wp_error( $thing ): bool {
            return $thing instanceof WP_Error;
        }
    }

    if ( ! function_exists( 'esc_html' ) ) {
        function esc_html( $text ) {
            if ( isset( $GLOBALS['wp_stubs_esc_html_callback'] ) && is_callable( $GLOBALS['wp_stubs_esc_html_callback'] ) ) {
                return ( $GLOBALS['wp_stubs_esc_html_callback'] )( $text );
            }
            return $text;
        }
    }

    if ( ! function_exists( 'esc_html_e' ) ) {
        function esc_html_e( $text, $domain = 'default' ) {
            echo esc_html( $text );
        }
    }

    if ( ! function_exists( 'esc_html__' ) ) {
        function esc_html__( $text, $domain = 'default' ) {
            return esc_html( $text );
        }
    }

    if ( ! function_exists( 'wp_specialchars_decode' ) ) {
        function wp_specialchars_decode( $string, $quote_style = ENT_NOQUOTES ) {
            $string = (string) $string;
            if ( 0 === strlen( $string ) ) {
                return '';
            }
            if ( false === strpos( $string, '&' ) ) {
                return $string;
            }
            return htmlspecialchars_decode( $string, $quote_style );
        }
    }

    if ( ! function_exists( 'esc_attr_e' ) ) {
        function esc_attr_e( $text, $domain = 'default' ) {
            echo esc_attr( $text );
        }
    }

    if ( ! function_exists( 'esc_attr__' ) ) {
        function esc_attr__( $text, $domain = 'default' ) {
            return esc_attr( $text );
        }
    }

    if ( ! function_exists( '__' ) ) {
        function __( $text, $domain = 'default' ) {
            return $text;
        }
    }

    if ( ! class_exists( 'WP_REST_Request' ) ) {
        eval(
            '
        class WP_REST_Request implements ArrayAccess {
            private $method;
            private $route;
            private $params = [];
            private $body = "";
            private $headers = [];

            public function __construct( $method = "", $route = "", $params = [] ) {
                $this->method = $method;
                $this->route  = $route;
                $this->params = $params;
            }

            public function set_param( $key, $value ) {
                $this->params[ $key ] = $value;
            }

            public function get_param( $key ) {
                return $this->params[ $key ] ?? null;
            }

            public function set_query_params( $params ) {
                $this->params = array_merge( $this->params, $params );
            }

            public function get_route() {
                return $this->route;
            }

            public function set_route( $route ) {
                $this->route = $route;
            }

            public function set_body( $body ) {
                $this->body = (string) $body;
            }

            public function get_body() {
                return $this->body;
            }

            public function set_header( $key, $value ) {
                $this->headers[ strtolower( $key ) ] = $value;
            }

            public function get_header( $key ) {
                return $this->headers[ strtolower( $key ) ] ?? null;
            }

            public function offsetExists( $offset ): bool {
                return isset( $this->params[ $offset ] );
            }

            public function offsetGet( $offset ): mixed {
                return $this->params[ $offset ] ?? null;
            }

            public function offsetSet( $offset, $value ): void {
                $this->params[ $offset ] = $value;
            }

            public function offsetUnset( $offset ): void {
                unset( $this->params[ $offset ] );
            }

            public function get_attributes() {
                return [];
            }
        }
        '
        );
    }

    if ( ! class_exists( 'WP_REST_Response' ) ) {
        eval(
            '
        class WP_REST_Response {
            private $data;
            private $status;
            private $headers = [];

            public function __construct( $data = null, $status = 200, $headers = [] ) {
                $this->data    = $data;
                $this->status  = $status;
                $this->headers = $headers;
            }

            public function header( $key, $value ) {
                $this->headers[ $key ] = $value;
            }

            public function get_status() {
                return $this->status;
            }

            public function get_data() {
                return $this->data;
            }

            public function get_headers() {
                return $this->headers;
            }

            public function is_error() {
                return $this->get_status() >= 400;
            }
        }
        '
        );
    }

    if ( ! function_exists( 'register_rest_route' ) ) {
        function register_rest_route( string $namespace, string $route, array $args = array(), bool $override = false ): bool {
            $GLOBALS['wp_stubs_registered_rest_routes'][ $namespace ][ $route ] = $args;
            return true;
        }
    }

    if ( ! class_exists( 'WP_REST_Controller' ) ) {
        eval(
            '
        class WP_REST_Controller {
            public function prepare_response_for_collection( $response ) {
                return $response;
            }
        }
        '
        );
    }

    if ( ! class_exists( 'WP_REST_Server' ) ) {
        eval(
            '
        class WP_REST_Server {
            const READABLE = "GET";
            const CREATABLE = "POST";
            const EDITABLE = "POST, PUT, PATCH";
            const DELETABLE = "DELETE";
            const ALLMETHODS = "GET, POST, PUT, PATCH, DELETE";

            public function send_header( $key, $value ) {}
            public function send_headers( $headers ) {}
            public function serve_request( $path = null ) {}
        }
        '
        );
    }

    if ( ! class_exists( 'WP_Widget' ) ) {
        eval(
            '
        class WP_Widget {
            public $id_base;
            public $name;
            public $widget_options;
            public $control_options;
            public $id;

            public function __construct( $id_base = "", $name = "", $widget_options = array(), $control_options = array() ) {
                $this->id_base         = $id_base;
                $this->name            = $name;
                $this->widget_options  = $widget_options;
                $this->control_options = $control_options;
                $this->id              = $id_base;
            }

            public function is_preview(): bool {
                return false;
            }

            public function widget( $args, $instance ) {}
            public function update( $new_instance, $old_instance ) { return $new_instance; }
            public function form( $instance ) {}
            public function get_field_id( $field_name ) {
                return "widget-" . $this->id_base . "-" . $field_name;
            }
            public function get_field_name( $field_name ) {
                return "widget-" . $this->id_base . "[" . $field_name . "]";
            }
        }
        '
        );
    }

    if ( ! class_exists( 'WP_User' ) ) {
        eval(
            '
        class WP_User {
            public int $ID = 0;
            public string $user_login = "";
            public string $user_email = "";
            public string $display_name = "";
            public array $roles = array();
            public array $caps = array();
            public ?object $data = null;

            public function __construct( $id = 0, $name = "" ) {
                $this->ID         = (int) $id;
                $this->user_login = (string) $name;
                $this->data       = (object) array(
                    "ID"           => (int) $id,
                    "user_login"   => (string) $name,
                    "user_email"   => "",
                    "display_name" => "",
                );
            }

            public function has_cap( $cap ): bool {
                return in_array( $cap, $this->caps, true ) || ( "manage_options" === $cap && in_array( "administrator", $this->roles, true ) );
            }

            public function set_role( $role ): void {
                $this->roles = array( $role );
            }
        }
        '
        );
    }

    if ( ! function_exists( 'register_widget' ) ) {
        function register_widget( $widget ): void {
            $GLOBALS['wp_stubs_registered_widgets'][] = $widget;
        }
    }

    if ( ! function_exists( 'wp_reset_postdata' ) ) {
        function wp_reset_postdata(): void {}
    }
}

namespace Racketmanager {

    if ( ! function_exists( 'Racketmanager\show_club_role_modal' ) ) {
        function show_club_role_modal( $club_role_id, array $args = array() ): string {
            return 'club-role-modal:' . (int) $club_role_id . ':' . ( $args['modal'] ?? '' );
        }
    }

    if ( ! function_exists( 'Racketmanager\show_purchase_order_modal' ) ) {
        function show_purchase_order_modal( $invoice_id, array $args = array() ): string {
            return 'purchase-order-modal:' . (int) $invoice_id;
        }
    }

    if ( ! function_exists( 'Racketmanager\show_invoice' ) ) {
        function show_invoice( $invoice_id, array $args = array() ): string {
            return 'invoice:' . (int) $invoice_id;
        }
    }

    if ( ! function_exists( 'Racketmanager\show_message' ) ) {
        function show_message( $message_id ): string {
            return 'message-content:' . (int) $message_id;
        }
    }

    if ( ! function_exists( 'Racketmanager\tournament_withdrawal_modal' ) ) {
        function tournament_withdrawal_modal( $tournament_id, array $args = array() ): string {
            return 'tournament-withdrawal-modal:' . (int) $tournament_id;
        }
    }

    if ( ! function_exists( 'Racketmanager\event_partner_modal' ) ) {
        function event_partner_modal( $event_id, array $args = array() ): string {
            if ( isset( $GLOBALS['racketmanager_event_partner_modal_callback'] ) ) {
                return ( $GLOBALS['racketmanager_event_partner_modal_callback'] )( $event_id, $args );
            }
            return 'event-partner-modal:' . (int) $event_id;
        }
    }

    if ( ! function_exists( 'Racketmanager\result_notification' ) ) {
        function result_notification( $match_id, $args = array() ) {
            return 'Result notification for match ' . $match_id;
        }
    }

    if ( ! function_exists( 'Racketmanager\captain_result_notification' ) ) {
        function captain_result_notification( $match_id, $args = array() ) {
            return 'Captain result notification for match ' . $match_id;
        }
    }

    if ( ! function_exists( 'Racketmanager\match_team_withdrawn_notification' ) ) {
        function match_team_withdrawn_notification( $match_id, $args = array() ) {
            return 'Team withdrawn notification for match ' . $match_id;
        }
    }

    if ( ! function_exists( 'Racketmanager\show_standings' ) ) {
        function show_standings( string $key ): bool {
            global $league;
            if ( isset( $league->standings[ $key ] ) && 1 === (int) $league->standings[ $key ] ) {
                return true;
            }
            return false;
        }
    }
}

namespace Racketmanager {

    if ( ! function_exists( 'Racketmanager\match_header' ) ) {
        function match_header( int $match_id, array $args = array() ): string {
            return 'match header content';
        }
    }

    if ( ! function_exists( 'Racketmanager\match_detail' ) ) {
        function match_detail( int $match_id, array $args = array() ): string {
            return 'match detail content';
        }
    }
}

namespace {
    if ( ! function_exists( 'wp_stubs_reset_export_rest_globals' ) ) {
        /**
         * Reset global state tracked by export / REST / admin-referer stubs so tests are order-independent.
         */
        function wp_stubs_reset_export_rest_globals(): void {
            unset(
                $GLOBALS['wp_stubs_last_rest_request'],
                $GLOBALS['wp_stubs_rest_do_request_return'],
                $GLOBALS['wp_stubs_rest_do_request_callback'],
                $GLOBALS['wp_stubs_is_admin'],
                $GLOBALS['wp_stubs_last_check_admin_referer'],
                $GLOBALS['wp_stubs_check_admin_referer_return'],
                $GLOBALS['wp_stubs_last_wp_die'],
                $GLOBALS['wp_stubs_current_user_can']
            );
        }
    }
    if ( ! function_exists( 'check_admin_referer' ) ) {
        function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) {
            $GLOBALS['wp_stubs_last_check_admin_referer'] = array(
                'action'    => $action,
                'query_arg' => $query_arg,
            );
            if ( isset( $GLOBALS['wp_stubs_check_admin_referer_return'] ) ) {
                return $GLOBALS['wp_stubs_check_admin_referer_return'];
            }
            return 1;
        }
    }
    if ( ! function_exists( 'wp_register_script' ) ) {
        function wp_register_script( $handle, $src, $deps = array(), $ver = false, $args = array() ) {}
    }
    if ( ! function_exists( 'wp_enqueue_script' ) ) {
        function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $args = array() ) {}
    }
    if ( ! function_exists( 'plugins_url' ) ) {
        function plugins_url( $path = '', $plugin = '' ) {
            return 'https://test.local/plugins/' . $path; }
    }
    if ( ! function_exists( 'site_url' ) ) {
        function site_url( $path = '', $scheme = null ) {
            return 'https://example.com' . ( $path ? '/' . ltrim( (string) $path, '/' ) : '' );
        }
    }
    if ( ! function_exists( 'wp_login_url' ) ) {
        function wp_login_url( $redirect = '', $force_reauth = false ) {
            $login_url = 'https://example.com/wp-login.php';
            if ( ! empty( $redirect ) ) {
                $login_url .= '?redirect_to=' . urlencode( (string) $redirect );
            }
            return $login_url;
        }
    }
    if ( ! function_exists( 'wp_get_current_url' ) ) {
        function wp_get_current_url(): string {
            return 'https://example.com/current-url';
        }
    }
    if ( ! function_exists( 'wp_registration_url' ) ) {
        function wp_registration_url() {
            return 'https://example.com/wp-login.php?action=register';
        }
    }
    if ( ! function_exists( 'wp_lostpassword_url' ) ) {
        function wp_lostpassword_url( $redirect = '' ) {
            $url = 'https://example.com/wp-login.php?action=lostpassword';
            if ( ! empty( $redirect ) ) {
                $url .= '&redirect_to=' . urlencode( (string) $redirect );
            }
            return $url;
        }
    }
    if ( ! function_exists( 'wp_get_password_hint' ) ) {
        function wp_get_password_hint() {
            return 'Hint: The password should be at least twelve characters long.';
        }
    }
    if ( ! function_exists( 'wp_kses' ) ) {
        function wp_kses( $string, $allowed_html, $allowed_protocols = array() ) {
            return (string) $string;
        }
    }
    if ( ! function_exists( 'wp_kses_post' ) ) {
        function wp_kses_post( $data ) {
            return wp_kses( $data, 'post' );
        }
    }
    if ( ! function_exists( 'get_filesystem_method' ) ) {
        function get_filesystem_method( $args = array(), $context = '', $allow_relaxed_file_ownership = false ) {
            return $GLOBALS['wp_stubs_filesystem_method'] ?? 'direct';
        }
    }
    if ( ! function_exists( 'request_filesystem_credentials' ) ) {
        function request_filesystem_credentials( $form_post, $type = '', $error = false, $context = '', $extra_fields = null, $allow_relaxed_file_ownership = false ) {
            return $GLOBALS['wp_stubs_filesystem_credentials'] ?? true;
        }
    }
    if ( ! function_exists( 'WP_Filesystem' ) ) {
        function WP_Filesystem( $args = false, $context = false, $allow_relaxed_file_ownership = false ) {
            return $GLOBALS['wp_stubs_wp_filesystem_return'] ?? true;
        }
    }
    if ( ! function_exists( 'wp_remote_get' ) ) {
        function wp_remote_get( $url, $args = array() ) {
            if ( isset( $GLOBALS['wp_stubs_remote_get_callback'] ) && is_callable( $GLOBALS['wp_stubs_remote_get_callback'] ) ) {
                return ( $GLOBALS['wp_stubs_remote_get_callback'] )( $url, $args );
            }
            if ( isset( $GLOBALS['wp_stubs_remote_get_return'][ $url ] ) ) {
                return $GLOBALS['wp_stubs_remote_get_return'][ $url ];
            }
            return $GLOBALS['wp_stubs_remote_get_default'] ?? array( 'response' => array( 'code' => 200 ), 'body' => '', 'cookies' => array() );
        }
    }
    if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
        function wp_remote_retrieve_response_code( $response ) {
            if ( is_wp_error( $response ) || ! is_array( $response ) ) {
                return '';
            }
            return $response['response']['code'] ?? 200;
        }
    }
    if ( ! function_exists( 'wp_remote_retrieve_cookies' ) ) {
        function wp_remote_retrieve_cookies( $response ) {
            if ( is_wp_error( $response ) || ! is_array( $response ) ) {
                return array();
            }
            return $response['cookies'] ?? array();
        }
    }
    if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
        function wp_remote_retrieve_body( $response ) {
            if ( is_wp_error( $response ) || ! is_array( $response ) ) {
                return '';
            }
            return $response['body'] ?? '';
        }
    }
    if ( ! function_exists( 'wp_get_referer' ) ) {
        function wp_get_referer() {
            return $GLOBALS['wp_stubs_wp_get_referer'] ?? false;
        }
    }
    if ( ! function_exists( '_deprecated_file' ) ) {
        function _deprecated_file( $file, $version, $replacement = null, $message = '' ) {
            $GLOBALS['wp_stubs_deprecated_files'][] = array(
                'file'        => $file,
                'version'     => $version,
                'replacement' => $replacement,
                'message'     => $message,
            );
        }
    }
    if ( ! function_exists( 'wp_safe_redirect' ) ) {
        function wp_safe_redirect( string $location, int $status = 302 ): bool {
            $GLOBALS['wp_stubs_last_safe_redirect'] = array(
                'location' => $location,
                'status'   => $status,
            );
            return true;
        }
    }
    if ( ! function_exists( 'wp_redirect' ) ) {
        function wp_redirect( string $location, int $status = 302 ): bool {
            $GLOBALS['wp_stubs_last_redirect'] = array(
                'location' => $location,
                'status'   => $status,
            );
            return true;
        }
    }
    if ( ! function_exists( 'wp_doing_ajax' ) ) {
        function wp_doing_ajax(): bool {
            return (bool) ( $GLOBALS['wp_stubs_doing_ajax'] ?? false );
        }
    }
    if ( ! function_exists( 'user_can' ) ) {
        function user_can( $user, $capability, ...$args ): bool {
            if ( isset( $GLOBALS['wp_stubs_user_can_callback'] ) && is_callable( $GLOBALS['wp_stubs_user_can_callback'] ) ) {
                return (bool) ( $GLOBALS['wp_stubs_user_can_callback'] )( $user, $capability, ...$args );
            }
            if ( isset( $GLOBALS['wp_stubs_user_can_return'] ) ) {
                return (bool) $GLOBALS['wp_stubs_user_can_return'];
            }
            if ( is_object( $user ) && method_exists( $user, 'has_cap' ) ) {
                return $user->has_cap( $capability, ...$args );
            }
            return false;
        }
    }
    if ( ! function_exists( 'username_exists' ) ) {
        function username_exists( string $username ) {
            return $GLOBALS['wp_stubs_username_exists_return'][ $username ] ?? false;
        }
    }
    if ( ! function_exists( 'email_exists' ) ) {
        function email_exists( string $email ) {
            return $GLOBALS['wp_stubs_email_exists_return'][ $email ] ?? false;
        }
    }
    if ( ! function_exists( 'wp_generate_password' ) ) {
        function wp_generate_password( int $length = 12, bool $special_chars = true, bool $extra_special_chars = false ): string {
            return $GLOBALS['wp_stubs_generate_password_return'] ?? 'generated_password_123';
        }
    }
    if ( ! function_exists( 'wp_insert_user' ) ) {
        function wp_insert_user( $userdata ) {
            if ( isset( $GLOBALS['wp_stubs_insert_user_error'] ) ) {
                return $GLOBALS['wp_stubs_insert_user_error'];
            }
            $GLOBALS['wp_stubs_last_inserted_user'] = $userdata;
            return $GLOBALS['wp_stubs_insert_user_return'] ?? 42;
        }
    }
    if ( ! function_exists( 'wp_new_user_notification' ) ) {
        function wp_new_user_notification( $user_id, $deprecated = null, $notify = '' ): void {
            $GLOBALS['wp_stubs_new_user_notifications'][] = array(
                'user_id' => $user_id,
                'notify'  => $notify,
            );
        }
    }
    if ( ! function_exists( 'count_users' ) ) {
        function count_users( $strategy = 'time', $site_id = null ): array {
            return $GLOBALS['wp_stubs_count_users_return'] ?? array(
                'total_users' => 10,
                'avail_roles' => array( 'subscriber' => 9, 'administrator' => 1 ),
            );
        }
    }
    if ( ! function_exists( 'get_password_reset_key' ) ) {
        function get_password_reset_key( $user ) {
            return $GLOBALS['wp_stubs_password_reset_key_return'] ?? 'mock_reset_key';
        }
    }
    if ( ! function_exists( 'reset_password' ) ) {
        function reset_password( $user, $new_pass ): bool {
            $GLOBALS['wp_stubs_last_reset_password'] = array(
                'user'     => $user,
                'password' => $new_pass,
            );
            return true;
        }
    }
    if ( ! defined( 'ARRAY_A' ) ) {
        define( 'ARRAY_A', 'ARRAY_A' );
    }
    if ( ! defined( 'ARRAY_N' ) ) {
        define( 'ARRAY_N', 'ARRAY_N' );
    }
    if ( ! defined( 'OBJECT' ) ) {
        define( 'OBJECT', 'OBJECT' );
    }
    if ( ! defined( 'OBJECT_K' ) ) {
        define( 'OBJECT_K', 'OBJECT_K' );
    }
    if ( ! defined( 'RACKETMANAGER_VERSION' ) ) {
        define( 'RACKETMANAGER_VERSION', '1.0.0' );
    }
    if ( ! defined( 'RACKETMANAGER_DBVERSION' ) ) {
        define( 'RACKETMANAGER_DBVERSION', '10.0.23' );
    }
    if ( ! defined( 'WP_CONTENT_DIR' ) ) {
        define( 'WP_CONTENT_DIR', sys_get_temp_dir() . '/wp-content' );
    }
    if ( ! defined( 'ABSPATH' ) ) {
        define( 'ABSPATH', sys_get_temp_dir() . '/wordpress/' );
    }
    if ( ! class_exists( 'WP_CLI' ) ) {
        // phpcs:ignore Squiz.PHP.Eval.Discouraged
        eval(
            'class WP_CLI {
                public static array $logs = [];
                public static array $errors = [];
                public static array $warnings = [];
                public static array $successes = [];

                public static function log( $msg ): void {
                    self::$logs[] = $msg;
                }

                public static function error( $msg ): void {
                    self::$errors[] = $msg;
                }

                public static function warning( $msg ): void {
                    self::$warnings[] = $msg;
                }

                public static function success( $msg ): void {
                    self::$successes[] = $msg;
                }

                public static function add_command( $name, $callback, $args = [] ): void {}

                public static function reset(): void {
                    self::$logs = [];
                    self::$errors = [];
                    self::$warnings = [];
                    self::$successes = [];
                }
            }'
        );
    }
}
