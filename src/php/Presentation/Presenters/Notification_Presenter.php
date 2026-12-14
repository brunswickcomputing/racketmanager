<?php
declare( strict_types=1 );

namespace Racketmanager\Presentation\Presenters;

use Racketmanager\Domain\DTO\Fixture\Fixture_Details_DTO;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Presentation\Formatters\Email_Date_Formatter;
use Racketmanager\Presentation\View_Models\Send_Fixtures_Match_Row_View_Model;
use Racketmanager\Application\Notification\Ports\Notification_Presenter_Interface;
use Racketmanager\Application\Notification\DTO\Notification_Fixture_Data;
use stdClass;
use function __;
use function sanitize_title;

/**
 * Notification Presenter.
 */
readonly class Notification_Presenter implements Notification_Presenter_Interface {

    /**
     * Construct.
     *
     * @param string                   $site_url       Site url.
     * @param string                   $site_name      Site name.
     * @param Option_Gateway_Interface $option_gateway Option gateway.
     */
    public function __construct(
        private string $site_url,
        private string $site_name,
        private Option_Gateway_Interface $option_gateway,
    ) {
    }

    /**
     * Prepare variables for the match-notification template.
     *
     * Mirrors logic in Email_Shortcode_Adapter::show_match_notification
     *
     * @param Fixture                   $fixture Fixture.
     * @param Notification_Fixture_Data $data Read model.
     * @param array                     $args Args.
     */
    public function present_match_notification( Fixture $fixture, Notification_Fixture_Data $data, array $args ): array {
        $row               = $data->presentation_row;
        $league            = $row->league;
        $event             = $row->event;
        $competition_obj   = $row->competition;
        $home_team_dtls    = $row->home_team_details;
        $away_team_dtls    = $row->away_team_details;
        $is_update_allowed = $row->is_update_allowed;
        $link              = $row->link;
        $competition_type  = $this->normalize_competition_type( $args['competition_type'] ?? '' );
        $is_tournament     = 'tournament' === $competition_type;

        $prev_home_fixture_title = null;
        $prev_away_fixture_title = null;

        if ( $is_tournament ) {
            if ( ! is_numeric( $fixture->get_home_team() ) ) {
                $prev_home_fixture_title = $this->resolve_placeholder_title( (string) $fixture->get_home_team(), $fixture->get_final(), $data );
            }

            if ( ! is_numeric( $fixture->get_away_team() ) ) {
                $prev_away_fixture_title = $this->resolve_placeholder_title( (string) $fixture->get_away_team(), $fixture->get_final(), $data );
            }
        }

        $fixture_title = $this->generate_fixture_title( $home_team_dtls, $away_team_dtls, $prev_home_fixture_title, $prev_away_fixture_title );

        $fixture_details = new Fixture_Details_DTO( $fixture, $league, $event, $competition_obj, $home_team_dtls, $away_team_dtls, $prev_home_fixture_title, $prev_away_fixture_title, $is_update_allowed, $link, null, [], $fixture_title );

        $competition_data = $this->prepare_competition_data( $fixture, $fixture_details, $args, $data );
        $team_data        = $this->prepare_team_data( $fixture, $fixture_details, $data );
        $match_adapter    = Fixture_Presentation_Adapter::from_row( $row, $this->option_gateway, $prev_home_fixture_title, $prev_away_fixture_title );

        $formatter   = $this->date_formatter();
        $league_name = ( is_object( $match_adapter->league ?? null ) && method_exists( $match_adapter->league, 'get_name' ) ) ? $match_adapter->league->get_name() : ( $match_adapter->league->name ?? $match_adapter->league->title ?? '' );
        $comp_name   = ( $args['competition'] ?? '' ) ?: (string) $league_name;
        $match_date  = $formatter->date( $fixture->get_date() );
        $match_time  = $formatter->time( $fixture->get_date() );

        return array_merge(
            array(
                'fixture_details'  => $fixture_details,
                'match'            => $match_adapter,
                'organisation'     => $this->site_name,
                'site_url'         => $this->site_url,
                'email_from'       => $args['email_from'] ?? ( $args['emailfrom'] ?? '' ),
                'round'            => $args['round'] ?? '',
                'competition'      => $comp_name,
                'competition_name' => $comp_name,
                'match_date'       => $match_date,
                'match_time'       => $match_time,
            ),
            $competition_data,
            $team_data
        );
    }

    /**
     * Resolve placeholder title for fixtures
     *
     * @param string                    $team_ref Team ref.
     * @param ?string                   $fixture_final Fixture final.
     * @param Notification_Fixture_Data $data Read model.
     */
    private function resolve_placeholder_title( string $team_ref, ?string $fixture_final, Notification_Fixture_Data $data ): ?string {
        $team  = explode( '_', $team_ref );
        $final = $team[1] ?? null;
        if ( empty( $final ) ) {
            return null;
        }

        if ( 'final' !== $fixture_final ) {
            return $this->build_standard_placeholder_title( $team );
        }

        return $this->resolve_final_placeholder_title( $team, $data );
    }

    /**
     * Build the standard placeholder title.
     *
     * @param array $team Team.
     */
    private function build_standard_placeholder_title( array $team ): string {
        $group_name = '';
        if ( ! empty( $team[0] ) ) {
            $group_name = str_replace( '-', ' ', $team[0] );
            $group_name = ( 'group' === $group_name ) ? '' : $group_name . ' ';
        }
        $position        = (int) $team[1];
        $position_suffix = match ( $position ) {
            1 => 'st',
            2 => 'nd',
            3 => 'rd',
            default => 'th',
        };

        // translators: %1$s is the group name, %2$d the team position, %3$s the position suffix.
        return sprintf( __( '%1$s%2$d%3$s in Group', 'racketmanager' ), ucfirst( $group_name ), $team[1], $position_suffix );
    }

    /**
     * Resolve the final placeholder title.
     *
     * @param array                     $team Team.
     * @param Notification_Fixture_Data $data Read model.
     */
    private function resolve_final_placeholder_title( array $team, Notification_Fixture_Data $data ): ?string {
        if ( empty( $data->league_fixtures ) ) {
            return null;
        }

        return $this->resolve_placeholder_from_previous_fixture( $team, $data->league_fixtures, $data->placeholder_team_details );
    }

    /**
     * Resolve placeholder from previous fixture.
     *
     * @param array $team Team.
     * @param array $prev_fixtures Prev fixtures.
     * @param array $placeholder_team_details Team details keyed by team reference.
     * @phpstan-param array<string, Team_Details_DTO|null> $placeholder_team_details
     */
    private function resolve_placeholder_from_previous_fixture( array $team, array $prev_fixtures, array $placeholder_team_details ): ?string {
        foreach ( $prev_fixtures as $fixture ) {
            if ( $fixture->get_final() === $team[1] ) {
                $home_team = $placeholder_team_details[ (string) $fixture->get_home_team() ] ?? null;
                $away_team = $placeholder_team_details[ (string) $fixture->get_away_team() ] ?? null;

                // translators: %1$s and %2$s are team names.
                return sprintf( __( 'Winner of %1$s v %2$s', 'racketmanager' ), $home_team->team->get_name(), $away_team->team->get_name() );
            }
        }

        return null;
    }

    /**
     * Generate fixture title.
     *
     * @param ?Team_Details_DTO $home_team Home team.
     * @param ?Team_Details_DTO $away_team Away team.
     * @param ?string           $prev_home_title Prev home title.
     * @param ?string           $prev_away_title Prev away title.
     */
    private function generate_fixture_title( ?Team_Details_DTO $home_team, ?Team_Details_DTO $away_team, ?string $prev_home_title, ?string $prev_away_title ): string {
        $home_title = $home_team ? $home_team->team->get_name() : ( $prev_home_title ?? '' );
        $away_title = $away_team ? $away_team->team->get_name() : ( $prev_away_title ?? '' );

        return $home_title . ' v ' . $away_title;
    }

    /**
     * Prepare competition-specific data.
     *
     * @param Fixture                   $fixture Fixture.
     * @param Fixture_Details_DTO       $fixture_details Fixture details.
     * @param array                     $args Args.
     * @param Notification_Fixture_Data $data Read model.
     */
    private function prepare_competition_data( Fixture $fixture, Fixture_Details_DTO $fixture_details, array $args, Notification_Fixture_Data $data ): array {
        $competition_type = $this->normalize_competition_type( $args['competition_type'] ?? '' );
        $result           = array(
            'tournament'      => null,
            'tournament_link' => '',
            'draw_link'       => '',
            'action_url'      => '',
            'cup_link'        => '',
            'rules_link'      => $this->site_url . '/rules/' . $competition_type . '-rules/',
            'template'        => $args['template'] ?? '',
            'home_dtls'       => array(),
            'away_dtls'       => array(),
        );

        if ( 'tournament' === $competition_type ) {
            $tournament = $data->tournament;
            if ( $tournament ) {
                $result['tournament']      = $tournament;
                $tournament_path           = ( new Tournament_Presenter() )->get_link( (object) $tournament );
                $result['tournament_link'] = '<a href="' . $this->site_url . $tournament_path . '">' . $tournament->name . '</a>';
                $result['draw_link']       = '<a href="' . $this->site_url . $tournament_path . 'draw/' . Seo_Slug::encode( $fixture_details->event->get_name() ) . '/">' . $fixture_details->event->get_name() . '</a>';
                $result['action_url']      = $this->site_url . $tournament_path . 'match/' . Seo_Slug::encode( $fixture_details->league->get_name() ) . '/' . Seo_Slug::encode( $fixture_details->home_team->team->get_name() ) . '-vs-' . Seo_Slug::encode( $fixture_details->away_team->team->get_name() ) . '/' . $fixture->get_id() . '/';
            }

            $suffix                       = str_contains( $fixture_details->event->get_type() ?? '', 'D' ) ? ' Players' : ' Player';
            $result['home_dtls']['title'] = 'Home' . $suffix;
            $result['away_dtls']['title'] = 'Away' . $suffix;
        } elseif ( 'cup' === $competition_type ) {
            $result['cup_link']           = '<a href="' . $this->site_url . '/cups/' . Seo_Slug::encode( $fixture_details->league->get_name() ) . '/' . $fixture->get_season() . '/">' . $fixture_details->league->get_name() . '</a>';
            $result['action_url']         = $fixture_details->link;
            $result['template']           = 'match-notification-cup';
            $result['home_dtls']['title'] = 'Home Team';
            $result['away_dtls']['title'] = 'Away Team';
        }

        if ( ! $result['tournament'] ) {
            $result['tournament']       = new stdClass();
            $result['tournament']->name = ( $args['competition'] ?? '' ) ? : ( $fixture_details->league->get_name() ?? '' );
            $result['tournament']->link = '';
        }

        return $result;
    }

    /**
     * Prepare team-specific data.
     *
     * @param Fixture                   $fixture Fixture.
     * @param Fixture_Details_DTO       $fixture_details Fixture details.
     * @param Notification_Fixture_Data $data Read model.
     */
    private function prepare_team_data( Fixture $fixture, Fixture_Details_DTO $fixture_details, Notification_Fixture_Data $data ): array {
        $home_team_obj = $data->home_team;
        $away_team_obj = $data->away_team;

        $teams = array(
            'home' => new stdClass(),
            'away' => new stdClass(),
        );

        $host       = $fixture->get_host() ? : 'home';
        $team_1_key = 'home' === $host ? 'home' : 'away';
        $team_2_key = 'home' === $host ? 'away' : 'home';

        $teams[ $team_1_key ]->name  = $fixture_details->home_team?->team?->get_name() ?? '';
        $teams[ $team_1_key ]->title = $teams[ $team_1_key ]->name;
        $teams[ $team_2_key ]->name  = $fixture_details->away_team?->team?->get_name() ?? '';
        $teams[ $team_2_key ]->title = $teams[ $team_2_key ]->name;

        $teams['home']->club = $data->home_club_shortcode ?? __( 'Unknown', 'racketmanager' );
        $teams['away']->club = $data->away_club_shortcode ?? __( 'Unknown', 'racketmanager' );

        if ( $home_team_obj && 'P' === ( $home_team_obj->team_type ?? '' ) ) {
            $teams['home']->player = $fixture_details->home_team->players ?? array();
            $teams['away']->player = $fixture_details->away_team->players ?? array();
        } else {
            $this->populate_captain_info( $teams['home'], $home_team_obj );
            $this->populate_captain_info( $teams['away'], $away_team_obj );
        }

        return array( 'teams' => $teams );
    }

    /**
     * Populate captain info for a team.
     *
     * @param stdClass $team Team.
     * @param mixed    $team_obj Team obj.
     */
    private function populate_captain_info( stdClass $team, $team_obj ): void {
        $team->captain       = $team_obj->captain ?? '';
        $team->captain_email = $team_obj->contactemail ?? '';
        $team->captain_tel   = $team_obj->contactno ?? '';
        $team->matchDay      = $team_obj->match_day ?? ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
        $team->matchTime     = $team_obj->match_time ?? ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
    }

    /**
     * Prepare variables for the result-notification template.
     *
     * @param Fixture                   $fixture Fixture.
     * @param Notification_Fixture_Data $data Read model.
     * @param array                     $message_args Message args.
     */
    public function present_result_notification( Fixture $fixture, Notification_Fixture_Data $data, array $message_args ): array {
        $match_adapter = $this->present_fixture( $data );
        $action_url    = $this->site_url;

        if ( $match_adapter->league->event->competition->is_championship ) {
            $action_url .= $this->build_championship_action_url( $match_adapter );
        } else {
            $action_url .= $this->build_standard_action_url( $match_adapter );
        }
        $action_url .= 'result/';

        return array_merge(
            $message_args,
            array(
                'match'        => $match_adapter,
                'organisation' => $this->site_name,
                'site_url'     => $this->site_url,
                'action_url'   => $action_url,
            )
        );
    }

    /**
     * Prepare variables for captain result approval notification.
     *
     * @param Fixture                   $fixture Fixture.
     * @param Notification_Fixture_Data $data Read model.
     * @param array                     $args Args.
     */
    public function present_captain_result_approval_notification( Fixture $fixture, Notification_Fixture_Data $data, array $args ): array {
        $match_adapter = $this->present_fixture( $data );
        $action_url    = $this->site_url;

        if ( $match_adapter->league->event->competition->is_championship ) {
            $action_url .= $this->build_championship_action_url( $match_adapter );
        } else {
            $action_url .= $this->build_standard_action_url( $match_adapter );
        }
        $action_url .= 'result/';

        return array_merge(
            $args,
            array(
                'match'        => $match_adapter,
                'organisation' => $this->site_name,
                'action_url'   => $action_url,
            )
        );
    }

    /**
     * Build championship action URL.
     *
     * @param Fixture_Presentation_Adapter $match Match.
     */
    private function build_championship_action_url( Fixture_Presentation_Adapter $match ): string {
        $league_name = ( is_object( $match->league ?? null ) && method_exists( $match->league, 'get_name' ) ) ? $match->league->get_name() : ( $match->league->name ?? $match->league->title ?? '' );
        $url         = '/' . __( 'match', 'racketmanager' ) . '/' . sanitize_title( (string) $league_name ) . '/' . $match->league->current_season['name'] . '/' . $match->final_round . '/' . sanitize_title( $match->teams['home']->title ) . '-vs-' . sanitize_title( $match->teams['away']->title ) . '/';
        if ( ! empty( $match->leg ) ) {
            $url .= 'leg-' . $match->leg . '/';
        }

        return $url;
    }

    /**
     * Build standard action URL.
     *
     * @param Fixture_Presentation_Adapter $match Match.
     */
    private function build_standard_action_url( Fixture_Presentation_Adapter $match ): string {
        $league_name = ( is_object( $match->league ?? null ) && method_exists( $match->league, 'get_name' ) ) ? $match->league->get_name() : ( $match->league->name ?? $match->league->title ?? '' );
        return '/' . __( 'match', 'racketmanager' ) . '/' . sanitize_title( (string) $league_name ) . '/' . $match->league->current_season['name'] . '/day' . $match->match_day . '/' . sanitize_title( $match->teams['home']->title ) . '-vs-' . sanitize_title( $match->teams['away']->title ) . '/';
    }

    /**
     * Prepare variables for the date-change-notification template.
     *
     * @param Fixture                   $fixture Fixture.
     * @param Notification_Fixture_Data $data Read model.
     * @param array                     $message_args Message args.
     */
    public function present_date_change_notification( Fixture $fixture, Notification_Fixture_Data $data, array $message_args ): array {
        $match_adapter    = $this->present_fixture( $data );
        $competition_type = $this->normalize_competition_type( $message_args['competition_type'] ?? '' );
        $tournament_id    = $message_args['tournament'] ?? false;
        $tournament_link  = '';
        $competition_link = '';
        $draw_link        = '';
        $match_link       = '';
        $rules_link       = $this->site_url . '/rules/' . $competition_type . '-rules/';

        $league_name = (string) ( ( is_object( $match_adapter->league ?? null ) && method_exists( $match_adapter->league, 'get_name' ) ) ? $match_adapter->league->get_name() : ( $match_adapter->league->name ?? $match_adapter->league->title ?? '' ) );

        if ( 'tournament' === $competition_type && $tournament_id ) {
            $tournament = $data->tournament;
            if ( $tournament ) {
                $tournament_path = ( new Tournament_Presenter() )->get_link( (object) $tournament );
                $tournament_link = '<a href="' . $this->site_url . $tournament_path . '">' . $tournament->name . '</a>';
                $draw_link       = '<a href="' . $this->site_url . $tournament_path . 'draw/' . Seo_Slug::encode( $match_adapter->league->event->name ?? '' ) . '/">' . ( $match_adapter->league->event->name ?? '' ) . '</a>';
                $match_link      = $this->site_url . $tournament_path . 'match/' . Seo_Slug::encode( $league_name ) . '/' . Seo_Slug::encode( $match_adapter->teams['home']->title ?? '' ) . '-vs-' . Seo_Slug::encode( $match_adapter->teams['away']->title ?? '' ) . '/' . $fixture->get_id() . '/';
            }
        } elseif ( 'cup' === $competition_type ) {
            $competition_link = '<a href="' . $this->site_url . '/cups/' . Seo_Slug::encode( $league_name ) . '/' . $match_adapter->season . '/">' . $league_name . '</a>';
            $match_link       = $this->site_url . $match_adapter->link;
            if ( ! empty( $match_adapter->leg ) ) {
                $match_link .= 'leg-' . $match_adapter->leg . '/';
            }
        } elseif ( 'league' === $competition_type ) {
            $competition_link = '<a href="' . $this->site_url . '/leagues/' . Seo_Slug::encode( $match_adapter->league->event->name ?? '' ) . '/' . $match_adapter->season . '/">' . $league_name . '</a>';
            $match_link       = $this->site_url . $match_adapter->link;
        }

        // Producers pass raw MySQL datetimes in new_date/original_date; always format them here.
        $formatter     = $this->date_formatter();
        $raw_new_date  = ! empty( $message_args['new_date'] ) ? (string) $message_args['new_date'] : $fixture->get_date();
        $raw_orig_date = ! empty( $message_args['original_date'] ) ? (string) $message_args['original_date'] : $fixture->get_date_original();
        $match_date    = $formatter->date_change( $raw_new_date );
        $original_date = $formatter->date_change( $raw_orig_date );
        $comp_name     = ( $message_args['competition'] ?? '' ) ?: $league_name;

        return array_merge(
            $message_args,
            array(
                'match'            => $match_adapter,
                'competition_name' => $comp_name,
                'match_date'       => $match_date,
                'new_date'         => $match_date,
                'original_date'    => $original_date,
                'organisation'     => $this->site_name,
                'site_url'         => $this->site_url,
                'tournament_link'  => $tournament_link,
                'competition_link' => $competition_link,
                'draw_link'        => $draw_link,
                'action_url'       => $match_link,
                'rules_link'       => $rules_link,
                'email_from'       => $message_args['emailfrom'] ?? ( $message_args['email_from'] ?? '' ),
                'from_email'       => $message_args['emailfrom'] ?? ( $message_args['email_from'] ?? '' ),
            )
        );
    }

    /**
     * Prepare a single match row for the send-fixtures email.
     *
     * Accepts the domain Fixture returned by League::get_matches() (or a legacy match object/array) and
     * maps it to an immutable row view model, so no presentation state is written onto the aggregate.
     * Team ids are compared as integers (Fixture stores them as strings, League_Team ids are ints) and
     * team titles fall back to the supplied titles when the fixture has no team details loaded.
     *
     * @param object|array $fixture Fixture.
     * @param int|string   $team_id Team id.
     * @param array        $team_titles Team titles keyed by team id, used when the fixture has no team details.
     */
    public function present_send_fixtures_match( object|array $fixture, int|string $team_id, array $team_titles = array() ): Send_Fixtures_Match_Row_View_Model {
        $formatter  = $this->date_formatter();
        $match_day  = $this->read_match_field( $fixture, 'match_day' );
        $date_val   = $this->read_match_field( $fixture, 'date' );
        $start_time = $this->read_match_field( $fixture, 'start_time' );
        $home_team  = $this->read_match_field( $fixture, 'home_team' );
        $away_team  = $this->read_match_field( $fixture, 'away_team' );
        $id         = $this->read_match_field( $fixture, 'id' );
        $teams      = $this->read_match_field( $fixture, 'teams' );

        $home_team_title = $this->resolve_send_fixtures_team_title( $teams, 'home', $home_team, $team_titles );
        $away_team_title = $this->resolve_send_fixtures_team_title( $teams, 'away', $away_team, $team_titles );
        $team_id         = (int) $team_id;

        return new Send_Fixtures_Match_Row_View_Model(
            round_display: null !== $match_day ? (string) $match_day : '',
            date_display: $formatter->date( null !== $date_val ? (string) $date_val : null, Email_Date_Formatter::FIXTURE_LIST_DATE_FORMAT ),
            day_display: $formatter->date( null !== $date_val ? (string) $date_val : null, Email_Date_Formatter::FIXTURE_LIST_DAY_FORMAT ),
            time_display: $formatter->start_time( null !== $start_time ? (string) $start_time : null ),
            home_team_title: $home_team_title,
            away_team_title: $away_team_title,
            is_home: is_numeric( $home_team ) && (int) $home_team === $team_id,
            is_away: is_numeric( $away_team ) && (int) $away_team === $team_id,
            id: is_numeric( $id ) ? (int) $id : null,
            match_day: is_numeric( $match_day ) ? (int) $match_day : null,
            date: null !== $date_val ? (string) $date_val : null,
            start_time: null !== $start_time ? (string) $start_time : null,
            home_team: is_int( $home_team ) || is_string( $home_team ) ? $home_team : null,
            away_team: is_int( $away_team ) || is_string( $away_team ) ? $away_team : null,
            teams: [
                'home' => (object) [
                    'title' => $home_team_title,
                    'name'  => $home_team_title,
                ],
                'away' => (object) [
                    'title' => $away_team_title,
                    'name'  => $away_team_title,
                ],
            ],
        );
    }

    /**
     * Read match field.
     *
     * @param object|array $match Match.
     * @param string       $field Field.
     *
     * @return mixed
     */
    private function read_match_field( object|array $match, string $field ): mixed {
        if ( is_array( $match ) ) {
            return $match[ $field ] ?? null;
        }

        return $match->$field ?? null;
    }

    /**
     * Resolve send fixtures team title.
     *
     * @param mixed  $teams Teams.
     * @param string $side Side.
     * @param mixed  $team_id Team id.
     * @param array  $team_titles Team titles keyed by team id.
     *
     * @return string
     */
    private function resolve_send_fixtures_team_title( mixed $teams, string $side, mixed $team_id, array $team_titles ): string {
        $team = null;
        if ( is_array( $teams ) ) {
            $team = $teams[ $side ] ?? null;
        } elseif ( is_object( $teams ) ) {
            $team = $teams->$side ?? null;
        }
        if ( is_array( $team ) ) {
            $team = (object) $team;
        }
        $title = is_object( $team ) ? (string) ( $team->title ?? ( $team->name ?? '' ) ) : '';
        if ( '' !== $title || ! is_numeric( $team_id ) ) {
            return $title;
        }
        if ( -1 === (int) $team_id ) {
            return __( 'Bye', 'racketmanager' );
        }
        return (string) ( $team_titles[ (int) $team_id ] ?? '' );
    }

    /**
     * Date formatter.
     *
     * @return Email_Date_Formatter
     */
    private function date_formatter(): Email_Date_Formatter {
        return new Email_Date_Formatter( $this->option_gateway );
    }

    /**
     * Prepare variables for club player notification template.
     *
     * @param array $args Args.
     */
    public function present_club_player_notification( array $args ): array {
        $club       = (string) ( $args['club'] ?? '' );
        $player     = (string) ( $args['player'] ?? '' );
        $action_url = $this->site_url . '/clubs/' . Seo_Slug::encode( $club ) . '/' . Seo_Slug::encode( $player ) . '/';

        return array_merge(
            $args,
            array(
                'action'        => $args['action'] ?? false,
                'club'          => $club,
                'player'        => $player,
                'organisation'  => $this->site_name,
                'action_url'    => $action_url,
                'requestor'     => $args['requestor'] ?? false,
                'btm'           => $args['btm'] ?? false,
                'email_subject' => $this->site_name . ' - ' . __( 'Club Player Request', 'racketmanager' ) . ' - ' . $club,
            )
        );
    }

    /**
     * Prepare variables for team withdrawn email template.
     *
     * @param object $team Team.
     * @param object $league League.
     * @param string $season Season.
     * @param array  $args Args.
     */
    public function present_team_withdrawn_email( object $team, object $league, string $season, array $args ): array {
        return array_merge(
            $args,
            array(
                'team'          => $team,
                'league'        => $league,
                'season'        => $season,
                'organisation'  => $this->site_name,
                'email_subject' => $args['subject'] ?? false,
                'email_from'    => $args['from'] ?? false,
            )
        );
    }

    /**
     * Prepare variables for withdrawn team match template.
     *
     * @param array $args Args.
     */
    public function present_withdrawn_team_match( array $args ): array {
        return array_merge(
            $args,
            array(
                'is_tournament' => $args['is_tournament'] ?? false,
                'event'         => $args['event'] ?? '',
                'round'         => $args['round'] ?? '',
                'organisation'  => $this->site_name,
                'email_from'    => $args['emailfrom'] ?? '',
                'email_subject' => $args['subject'] ?? null,
            )
        );
    }

    /**
     * Prepare variables for event constitution template.
     *
     * @param object  $event Event.
     * @param ?string $season Season.
     */
    public function present_event_constitution( object $event, ?string $season = null ): array {
        $league_urls = [];
        if ( isset( $event->leagues ) && is_iterable( $event->leagues ) ) {
            $league_urls = Competition_Shortcode_Presenter::present_event_league_urls( $event, $event->leagues, $season, $this->site_url );
        }

        return array(
            'event'        => $event,
            'organisation' => $this->site_name,
            'site_url'     => $this->site_url,
            'league_urls'  => $league_urls,
        );
    }

    /**
     * Prepare variables for the team-withdrawn-notification template.
     *
     * @param Fixture                   $fixture Fixture.
     * @param Notification_Fixture_Data $data Read model.
     * @param array                     $message_args Message args.
     */
    public function present_team_withdrawn_notification( Fixture $fixture, Notification_Fixture_Data $data, array $message_args ): array {
        $match_adapter = $this->present_fixture( $data );

        return array_merge(
            $message_args,
            array(
                'match'        => $match_adapter,
                'organisation' => $this->site_name,
                'site_url'     => $this->site_url,
            )
        );
    }

    /**
     * Prepare variables for the result-outstanding-notification template.
     *
     * @param Fixture                   $fixture Fixture.
     * @param Notification_Fixture_Data $data Read model.
     * @param array                     $args Args.
     */
    public function present_result_outstanding_notification( Fixture $fixture, Notification_Fixture_Data $data, array $args ): array {
        $match_adapter = $this->present_fixture( $data );
        $action_url    = $args['action_url'] ?? $this->site_url;

        if ( $this->site_url === $action_url ) {
            if ( $match_adapter->league->event->competition->is_championship ) {
                $action_url .= $this->build_championship_action_url( $match_adapter );
            } else {
                $action_url .= $this->build_standard_action_url( $match_adapter );
            }
            $action_url .= 'result/';
        }

        return array_merge(
            $args,
            array(
                'match'        => $match_adapter,
                'organisation' => $this->site_name,
                'action_url'   => $action_url,
            )
        );
    }

    /**
     * Present fixture.
     *
     * @param Notification_Fixture_Data $data Notification fixture data.
     *
     * @return Fixture_Presentation_Adapter
     */
    private function present_fixture( Notification_Fixture_Data $data ): Fixture_Presentation_Adapter {
        return Fixture_Presentation_Adapter::from_row( $data->presentation_row );
    }

    /**
     * Normalise competition type to string value.
     *
     * @param mixed $type Competition type.
     * @return string
     */
    private function normalize_competition_type( mixed $type ): string {
        if ( $type instanceof \BackedEnum ) {
            return (string) $type->value;
        }

        return (string) ( $type ?? '' );
    }
}
