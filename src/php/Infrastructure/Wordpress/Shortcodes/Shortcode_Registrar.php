<?php
/**
 * Shortcode Registrar
 *
 * @package RacketManager
 * @subpackage Infrastructure/Wordpress/Shortcodes
 */

declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Shortcodes;

use Racketmanager\Services\Container\Simple_Container;

/**
 * Registers all WordPress shortcodes and shortcode-related hooks handled by containerised
 * shortcode adapters and controllers.
 */
class Shortcode_Registrar {

    /**
     * Shortcode tag registrations.
     * Format: [ tag, service_class, method ].
     */
    public const array SHORTCODE_DEFINITIONS = [
        [ 'dailymatches', Matches_Shortcode_Adapter::class, 'show_daily_matches' ],
        [ 'latest_results', Matches_Shortcode_Adapter::class, 'show_latest_results' ],
        [ 'players', General_Shortcode_Adapter::class, 'show_players' ],
        [ 'player', General_Shortcode_Adapter::class, 'show_player' ],
        [ 'favourites', General_Shortcode_Adapter::class, 'show_favourites' ],
        [ 'invoice', General_Shortcode_Adapter::class, 'show_invoice' ],
        [ 'purchase-order', General_Shortcode_Adapter::class, 'show_purchase_order' ],
        [ 'memberships', General_Shortcode_Adapter::class, 'show_memberships' ],
        [ 'search-players', General_Shortcode_Adapter::class, 'show_player_search' ],
        [ 'team-order', General_Shortcode_Adapter::class, 'show_team_order' ],
        [ 'show-alert', General_Shortcode_Adapter::class, 'show_alert' ],

        [ 'clubs', Club_Shortcode_Adapter::class, 'show_clubs' ],
        [ 'club', Club_Shortcode_Adapter::class, 'show_club' ],
        [ 'club-players', Club_Shortcode_Adapter::class, 'show_club_players' ],
        [ 'club-roles', Club_Shortcode_Adapter::class, 'show_club_roles' ],
        [ 'club-role-modal', Club_Shortcode_Adapter::class, 'show_club_role_modal' ],
        [ 'club-competitions', Club_Shortcode_Adapter::class, 'show_club_competitions' ],
        [ 'club-event', Club_Shortcode_Adapter::class, 'show_club_event' ],
        [ 'club-team', Club_Shortcode_Adapter::class, 'show_club_team' ],
        [ 'club-invoices', Club_Shortcode_Adapter::class, 'show_club_invoices' ],
        [ 'team-edit', Club_Shortcode_Adapter::class, 'show_team_edit_modal' ],

        [ 'competitions', Competition_Shortcode_Adapter::class, 'show_competitions' ],
        [ 'competition', Competition_Shortcode_Adapter::class, 'show_competition' ],
        [ 'competition-overview', Competition_Shortcode_Adapter::class, 'show_competition_overview' ],
        [ 'competition-events', Competition_Shortcode_Adapter::class, 'show_competition_events' ],
        [ 'competition-teams', Competition_Shortcode_Adapter::class, 'show_competition_teams' ],
        [ 'competition-clubs', Competition_Shortcode_Adapter::class, 'show_competition_clubs' ],
        [ 'competition-players', Competition_Shortcode_Adapter::class, 'show_competition_players' ],
        [ 'competition-winners', Competition_Shortcode_Adapter::class, 'show_competition_winners' ],
        [ 'competition-entry', Competition_Shortcode_Adapter::class, 'show_competition_entry' ],
        [ 'competition-entry-payment', Competition_Shortcode_Adapter::class, 'show_competition_entry_payment' ],
        [ 'competition-entry-payment-complete', Competition_Shortcode_Adapter::class, 'show_competition_entry_payment_complete' ],
        [ 'event-dropdown', Competition_Shortcode_Adapter::class, 'show_dropdown' ],

        [ 'match-notification', Email_Shortcode_Adapter::class, 'show_match_notification' ],
        [ 'result-notification', Email_Shortcode_Adapter::class, 'show_result_notification' ],
        [ 'result-notification-captain', Email_Shortcode_Adapter::class, 'show_captain_result_notification' ],
        [ 'result-outstanding-notification', Email_Shortcode_Adapter::class, 'show_result_outstanding_notification' ],
        [ 'club-player-notification', Email_Shortcode_Adapter::class, 'show_club_player_notification' ],
        [ 'match_date_change_notification', Email_Shortcode_Adapter::class, 'show_match_date_change_notification' ],
        [ 'withdrawn-team', Email_Shortcode_Adapter::class, 'show_team_withdrawn' ],
        [ 'withdrawn-team-match', Email_Shortcode_Adapter::class, 'show_withdrawn_team_match' ],
        [ 'event-constitution', Email_Shortcode_Adapter::class, 'show_event_constitution' ],

        [ 'event', Event_Shortcode_Adapter::class, 'show_event' ],
        [ 'event-standings', Event_Shortcode_Adapter::class, 'show_event_standings' ],
        [ 'event-draw', Event_Shortcode_Adapter::class, 'show_event_draw' ],
        [ 'event-matches', Event_Shortcode_Adapter::class, 'show_event_matches' ],
        [ 'event-clubs', Event_Shortcode_Adapter::class, 'show_event_clubs' ],
        [ 'event-teams', Event_Shortcode_Adapter::class, 'show_event_teams' ],
        [ 'event-players', Event_Shortcode_Adapter::class, 'show_event_players' ],
        [ 'event-partner', Event_Shortcode_Adapter::class, 'show_event_partner' ],
        [ 'event-team-matches', Event_Shortcode_Adapter::class, 'show_event_team_matches' ],
        [ 'team-order-players', Event_Shortcode_Adapter::class, 'show_team_order_players' ],
        [ 'league-dropdown', Event_Shortcode_Adapter::class, 'show_dropdown' ],

        [ 'championship', League_Shortcode_Adapter::class, 'show_championship' ],
        [ 'leaguearchive', League_Shortcode_Adapter::class, 'show_archive' ],
        [ 'standings', League_Shortcode_Adapter::class, 'show_standings' ],
        [ 'crosstable', League_Shortcode_Adapter::class, 'show_crosstable' ],
        [ 'matches', League_Shortcode_Adapter::class, 'show_matches' ],

        [ 'fixture', Fixture_Shortcode_Controller::class, 'handle' ],
        [ 'match', Fixture_Shortcode_Controller::class, 'handle' ],

        [ 'teams', League_Shortcode_Adapter::class, 'show_teams' ],
        [ 'league-players', League_Shortcode_Adapter::class, 'show_league_players' ],
        [ 'season-dropdown', League_Shortcode_Adapter::class, 'show_season_dropdown' ],
        [ 'match-dropdown', League_Shortcode_Adapter::class, 'show_match_dropdown' ],
        [ 'last-5', League_Shortcode_Adapter::class, 'show_last_5' ],

        [ 'custom-login-form', Login_Shortcode_Adapter::class, 'render_login_form' ],
        [ 'login-form', Login_Shortcode_Adapter::class, 'login_form' ],
        [ 'custom-password-lost-form', Login_Shortcode_Adapter::class, 'render_password_lost_form' ],
        [ 'custom-password-reset-form', Login_Shortcode_Adapter::class, 'render_password_reset_form' ],
        [ 'account-info', Login_Shortcode_Adapter::class, 'generate_member_account_form' ],

        [ 'score', Matches_Shortcode_Adapter::class, 'show_score' ],
        [ 'match-header', Matches_Shortcode_Adapter::class, 'show_match_header' ],
        [ 'match-detail', Matches_Shortcode_Adapter::class, 'show_match_detail' ],

        [ 'messages', Message_Shortcode_Adapter::class, 'show_messages' ],
        [ 'show-message', Message_Shortcode_Adapter::class, 'show_message' ],

        [ 'tournament', Tournament_Shortcode_Adapter::class, 'show_tournament' ],
        [ 'tournament-overview', Tournament_Shortcode_Adapter::class, 'show_tournament_overview' ],
        [ 'tournament-events', Tournament_Shortcode_Adapter::class, 'show_tournament_events' ],
        [ 'tournament-draws', Tournament_Shortcode_Adapter::class, 'show_draws' ],
        [ 'tournament-players', Tournament_Shortcode_Adapter::class, 'show_tournament_players' ],
        [ 'tournament-winners', Tournament_Shortcode_Adapter::class, 'show_tournament_winners' ],
        [ 'tournament-matches', Tournament_Shortcode_Adapter::class, 'show_tournament_matches' ],
        [ 'tournament-match', Tournament_Shortcode_Adapter::class, 'show_tournament_match' ],
        [ 'orderofplay', Tournament_Shortcode_Adapter::class, 'show_order_of_play' ],
        [ 'latest-tournament', Tournament_Shortcode_Adapter::class, 'show_latest_tournament' ],
        [ 'tournament-withdrawal', Tournament_Shortcode_Adapter::class, 'show_tournament_withdrawal_modal' ],
    ];

    /**
     * Constructor.
     *
     * @param Simple_Container $container Service container.
     */
    public function __construct(
        private readonly Simple_Container $container
    ) {}

    /**
     * Register all shortcodes and associated hooks in WordPress.
     */
    public function register(): void {
        foreach ( self::SHORTCODE_DEFINITIONS as [ $tag, $service_class, $method ] ) {
            $service = $this->container->get( $service_class );
            add_shortcode( $tag, [ $service, $method ] );
        }

        if ( $this->container->has_definition( Login_Shortcode_Adapter::class ) ) {
            $login = $this->container->get( Login_Shortcode_Adapter::class );
            add_action( 'init', [ $login, 'load_translations' ] );
        }
    }
}
