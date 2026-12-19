<?php
declare( strict_types=1 );

namespace Racketmanager\Presentation\Presenters;

use Racketmanager\Application\Fixture\DTO\Fixture_Presentation_Row;
use Racketmanager\Domain\DTO\Fixture\Fixture_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Presentation\View_Models\Team_Match_Row_View_Model;
use Racketmanager\Presentation\View_Models\Tournament_Match_Card_View_Model;
use Racketmanager\Presentation\View_Models\Team_Matches_Group_View_Model;
use Racketmanager\Infrastructure\Wordpress\Messages\Match_Status_Lookup;
use Racketmanager\Domain\Competition\Final_Round_Lookup;
use InvalidArgumentException;
use Throwable;
use function __;
use function esc_html;
use function get_debug_type;
use function method_exists;
use function mysql2date;
use function rtrim;
use function sprintf;

/**
 * Presents fixture data as team match row view models for rendering match lists.
 *
 * Converts supported fixture sources into a normalised presentation model, resolving
 * related league, club, team, link, permission, date, time, score, status, selection,
 * and highlighting information required by the match row UI.
 *
 * The presenter uses configured date and time formats when explicit formats are not
 * supplied in the presentation options, and returns an existing view model unchanged
 * when one is provided.
 */
final readonly class Team_Match_Row_Presenter {
    /**
     * Initialises the fixture row presenter with the option gateway.
     *
     * @param Option_Gateway_Interface $option_gateway Gateway used to access stored options.
     *
     * @return void
     */
    public function __construct(
        private Option_Gateway_Interface $option_gateway
    ) {}

    /**
     * Get the configured date format, falling back to the default format when unavailable.
     *
     * @return string
     */
    public function get_date_format(): string {
        $format = $this->option_gateway->get_option( 'date_format', 'Y-m-d' );
        return is_string( $format ) && '' !== $format ? $format : 'Y-m-d';
    }

    /**
     * Retrieves the configured time format, falling back to the default format when unavailable.
     *
     * @return string The time format string.
     */
    public function get_time_format(): string {
        $format = $this->option_gateway->get_option( 'time_format', 'H:i' );
        return is_string( $format ) && '' !== $format ? $format : 'H:i';
    }

    /**
     * Presents a match as a team match row view model, returning existing view models unchanged.
     *
     * @param mixed $match The match source to present, or an existing team match row view model.
     * @param array $options Presentation options used to control context, formatting, visibility, selection, and update permissions.
     *
     * @return Team_Match_Row_View_Model The prepared team match row view model.
     * @throws Throwable When an error occurs during presentation.
     */
    public function present( mixed $match, array $options = [] ): Team_Match_Row_View_Model {
        if ( $match instanceof Team_Match_Row_View_Model ) {
            return $match;
        }

        $current_club  = $options['current_club'] ?? null;
        $current_team  = $options['current_team'] ?? null;
        $matches_key   = $options['matches_key'] ?? null;
        $show_header   = $options['show_header'] ?? ( 'league' !== $matches_key );
        $by_date       = $options['by_date'] ?? false;
        $date_format   = $options['date_format'] ?? $this->get_date_format();
        $time_format   = $options['time_format'] ?? $this->get_time_format();
        $allow_update  = $options['allow_user_update'] ?? true;
        $is_tournament = (bool) ( $options['is_tournament'] ?? false );

        $source = $this->extract( $match );
        /** @var Fixture $fixture */
        $fixture        = $source['fixture'];
        $dto            = $source['dto'];
        $league         = $source['league'];
        $link           = $source['link'];
        $home_team_id   = $fixture->get_home_team();
        $away_team_id   = $fixture->get_away_team();
        $home_name      = $source['home_name'];
        $away_name      = $source['away_name'];
        $home_withdrawn = $source['home_withdrawn'];
        $away_withdrawn = $source['away_withdrawn'];
        $home_club_id   = $source['home_club_id'];
        $away_club_id   = $source['away_club_id'];

        $id          = $fixture->get_id();
        $raw_date    = $fixture->get_date();
        $start_time  = $fixture->get_start_time();
        $match_day   = $fixture->get_match_day();
        $leg         = $fixture->get_leg();
        $winner_id   = $fixture->get_winner_id();
        $loser_id    = $fixture->get_loser_id();
        $home_points = $fixture->get_home_points();
        $away_points = $fixture->get_away_points();
        $status      = (int) $fixture->get_status();

        $league_name = $this->league_name( $league );

        $final_round = $fixture->get_final();
        if ( Final_Round_Lookup::name( $final_round, '__' ) ) {
            $final_name = $final_round ? ( Final_Round_Lookup::name( $final_round, '__' ) ) : null;
        } else {
            $final_name = $final_round ?: null;
        }

        // Translators: %d is the match day number.
        $match_day_text = ( null !== $match_day && $match_day > 0 ) ? sprintf( __( 'Match Day %d', 'racketmanager' ), $match_day ) : null;
        // Translators: %d is the leg number.
        $leg_text = ( null !== $leg && $leg > 0 ) ? sprintf( __( 'Leg %d', 'racketmanager' ), $leg ) : null;

        $formatted_date = ! empty( $raw_date ) ? (string) mysql2date( $date_format, $raw_date ) : null;

        $status_message = $status > 0 ? Match_Status_Lookup::label( $status ) : null;

        $is_pending = empty( $winner_id ) && '-1' !== (string) $loser_id && ( null === $home_points || '' === $home_points ) && ( null === $away_points || '' === $away_points );

        if ( $is_pending ) {
            $score_class = 'is-not-played';
            $score_text  = ( ! empty( $start_time ) && '00:00:00' !== $start_time ) ? (string) mysql2date( $time_format, $start_time ) : __( 'vs', 'racketmanager' );
        } else {
            $score_class = '';
            $score_text  = null;
        }

        $formatted_home_points = $this->format_points( $home_points );
        $formatted_away_points = $this->format_points( $away_points );

        $is_highlighted = false;
        $status_class   = null;
        $status_text    = null;
        $subject_id     = null;

        if ( null !== $current_club && ( (int) $current_club === (int) $home_club_id || (int) $current_club === (int) $away_club_id ) ) {
            $is_highlighted = true;
            $subject_id     = ( (int) $current_club === (int) $home_club_id ) ? $home_team_id : $away_team_id;
        } elseif ( null !== $current_team && ( (int) $current_team === (int) $home_team_id || (int) $current_team === (int) $away_team_id ) ) {
            $is_highlighted = true;
            $subject_id     = $current_team;
        }

        if ( $is_highlighted && ! $is_pending && null !== $subject_id ) {
            if ( (int) $winner_id === (int) $subject_id ) {
                $status_class = 'winner';
                $status_text  = 'W';
            } elseif ( '-1' === (string) $winner_id || '-1' === (string) $loser_id ) {
                $status_class = 'tie';
                $status_text  = 'T';
            } elseif ( ! empty( $winner_id ) ) {
                $status_class = 'loser';
                $status_text  = 'L';
            }
        }

        if ( isset( $options['is_selected'] ) ) {
            $is_selected = (bool) $options['is_selected'];
        } elseif ( ! $is_highlighted ) {
            $is_selected = (bool) ( $source['player_in_either_club'] ?? false );
        } else {
            $is_selected = false;
        }

        $user_can_update = false;
        if ( $allow_update ) {
            $permission      = $source['permission'] ?? (object) array( 'user_can_update' => false );
            $user_can_update = ! empty( $permission->user_can_update );
        }

        $update_link     = ( $user_can_update && ! empty( $link ) ) ? rtrim( (string) $link, '/' ) . '/result/' : null;
        $pencil_icon_url = RACKETMANAGER_URL . 'assets/icons/bootstrap-icons.svg#pencil';

        return new Team_Match_Row_View_Model(
            id: $id,
            is_selected: $is_selected,
            show_header: $show_header,
            league_name: $league_name,
            match_link: $link ? (string) $link : null,
            final_name: $final_name,
            match_day: $match_day ?: null,
            match_day_text: $match_day_text,
            leg: $leg ?: null,
            leg_text: $leg_text,
            show_date: ! $by_date,
            date: $raw_date ?: null,
            formatted_date: $formatted_date,
            status_message: $status_message,
            is_highlighted: $is_highlighted,
            status_class: $status_class,
            status_text: $status_text,
            is_pending: $is_pending,
            score_class: $score_class,
            score_text: $score_text,
            home_name: $home_name,
            home_is_withdrawn: $home_withdrawn,
            // Translators: %s is the home team name.
            home_withdrawn_title: $home_withdrawn ? sprintf( __( '%s has withdrawn', 'racketmanager' ), $home_name ) : null,
            home_points: $formatted_home_points,
            away_name: $away_name,
            away_is_withdrawn: $away_withdrawn,
            // Translators: %s is the away team name.
            away_withdrawn_title: $away_withdrawn ? sprintf( __( '%s has withdrawn', 'racketmanager' ), $away_name ) : null,
            away_points: $formatted_away_points,
            user_can_update: $user_can_update,
            update_link: $update_link,
            pencil_icon_url: $pencil_icon_url,
            is_tournament: $is_tournament,
            dto: $dto,
            match: $match
        );
    }

    /**
     * Formats a points value as a compact numeric string.
     *
     * @param mixed $points Points value to format.
     *
     * @return string|null Formatted points value, or null when no points are provided.
     */
    private function format_points( mixed $points ): ?string {
        if ( null === $points || '' === (string) $points ) {
            return null;
        }
        return sprintf( '%g', (float) $points );
    }

    /**
     * Extracts normalised fixture presentation data from a supported match source.
     *
     * @param mixed $match Fixture presentation row, fixture details DTO, or fixture presentation adapter to normalize.
     *
     * @return array Normalized fixture data including fixture, league, team names, withdrawal flags, club identifiers, link, and permission state.
     * @throws InvalidArgumentException | Throwable When the match source is not supported.
     */
    private function extract( mixed $match ): array {
        if ( $match instanceof Fixture_Presentation_Row ) {
            $fixture      = $match->fixture;
            $home_details = $match->home_team_details;
            $away_details = $match->away_team_details;
            $home_team    = $home_details?->team;
            $away_team    = $away_details?->team;

            return array(
                'fixture'               => $fixture,
                'dto'                   => null,
                'league'                => $match->league,
                'home_name'             => $home_team ? $home_team->get_name() : $this->team_name( null, $fixture->get_home_team(), null ),
                'away_name'             => $away_team ? $away_team->get_name() : $this->team_name( null, $fixture->get_away_team(), null ),
                'home_withdrawn'        => (bool) ( $home_details?->is_withdrawn ?? false ),
                'away_withdrawn'        => (bool) ( $away_details?->is_withdrawn ?? false ),
                'home_club_id'          => $home_details?->club ? $home_details->club->get_id() : null,
                'away_club_id'          => $away_details?->club ? $away_details->club->get_id() : null,
                'link'                  => $match->link,
                'permission'            => $match->is_update_allowed,
                'player_in_either_club' => $match->player_in_either_club,
            );
        }
        if ( $match instanceof Fixture_Details_DTO ) {
            $fixture = $match->fixture;
            $home    = $match->home_team;
            $away    = $match->away_team;

            return array(
                'fixture'               => $fixture,
                'dto'                   => $match,
                'league'                => $match->league,
                'home_name'             => $home?->team ? $home->team->get_name() : $this->team_name( null, $fixture->get_home_team(), $match->prev_home_fixture_title ?? null ),
                'away_name'             => $away?->team ? $away->team->get_name() : $this->team_name( null, $fixture->get_away_team(), $match->prev_away_fixture_title ?? null ),
                'home_withdrawn'        => $home?->is_withdrawn ?? false,
                'away_withdrawn'        => $away?->is_withdrawn ?? false,
                'home_club_id'          => $home?->club ? $home->club->get_id() : null,
                'away_club_id'          => $away?->club ? $away->club->get_id() : null,
                'link'                  => (string) ( $match->link ?? $fixture->get_link() ?? '' ),
                'permission'            => $match->is_update_allowed,
                'player_in_either_club' => false,
            );
        }
        if ( $match instanceof Fixture_Presentation_Adapter ) {
            $fixture = $match->fixture;
            $teams   = $match->teams;
            $home    = $teams['home'] ?? null;
            $away    = $teams['away'] ?? null;

            return array(
                'fixture'               => $fixture,
                'dto'                   => null,
                'league'                => $match->league,
                'home_name'             => $this->team_name( $home, $fixture->get_home_team(), null ),
                'away_name'             => $this->team_name( $away, $fixture->get_away_team(), null ),
                'home_withdrawn'        => (bool) ( $home?->is_withdrawn ?? false ),
                'away_withdrawn'        => (bool) ( $away?->is_withdrawn ?? false ),
                'home_club_id'          => $home?->club?->id ?? null,
                'away_club_id'          => $away?->club?->id ?? null,
                'link'                  => (string) $match->link,
                'permission'            => $match->is_update_allowed,
                'player_in_either_club' => $match->player_in_either_club,
            );
        }

        throw new InvalidArgumentException(
            sprintf(
                'Team_Match_Row_Presenter cannot present %s; expected Fixture_Presentation_Row, Fixture_Details_DTO or Fixture_Presentation_Adapter.',
                esc_html( get_debug_type( $match ) )
            )
        );
    }

    /**
     * Resolves the display name for a team.
     *
     * @param object|null     $team Team object that may contain a name or title.
     * @param int|string|null $team_id Team identifier used to detect a bye.
     * @param string|null     $fallback_title Fallback title to use when no team name is available.
     *
     * @return string Team display name.
     */
    private function team_name( ?object $team, int|string|null $team_id, ?string $fallback_title ): string {
        $name = $team?->name ?? $team?->title ?? null;
        if ( null !== $name && '' !== $name ) {
            return (string) $name;
        }
        if ( '-1' === (string) $team_id ) {
            return __( 'Bye', 'racketmanager' );
        }
        return $fallback_title ?? __( 'Unknown', 'racketmanager' );
    }

    /**
     * Retrieves the league name from the provided league object.
     *
     * @param object|null $league The league object to read the name from, or null when unavailable.
     *
     * @return string The league name, or an empty string when no name is available.
     */
    private function league_name( ?object $league ): string {
        if ( null === $league ) {
            return '';
        }
        $name = method_exists( $league, 'get_name' ) ? (string) $league->get_name() : '';
        if ( '' === $name ) {
            $name = (string) ( $league->title ?? $league->name ?? '' );
        }
        return $name;
    }

    /**
     * Presents multiple matches as tournament match card view models.
     *
     * @param iterable $matches Matches or existing tournament match card view models to present.
     * @param array    $options Options passed to the presenter for matches that require presentation.
     *
     * @return array Tournament match card view models.
     * @throws Throwable When an error occurs during presentation.
     */
    public function present_many( iterable $matches, array $options = [] ): array {
        return array_map(
            function ( $match ) use ( $options ) {
                return $match instanceof Tournament_Match_Card_View_Model ? $match : $this->present( $match, $options );
            },
            (array) $matches
        );
    }

    /**
     * Builds a view model for a grouped set of team matches.
     *
     * @param string|int  $key Group key used as the model key and, when needed, to derive the header text.
     * @param iterable    $matches Matches to convert into view models for the group.
     * @param string|null $header Optional header text. When null, the header is derived from the key and options.
     * @param array       $options Options used when deriving the header and presenting matches.
     *
     * @return Team_Matches_Group_View_Model Group view model containing the group key, header, and presented matches.
     * @throws Throwable When an error occurs during presentation.
     */
    public function present_group( string|int $key, iterable $matches, ?string $header = null, array $options = [] ): Team_Matches_Group_View_Model {
        if ( null === $header ) {
            $date_format = $options['date_format'] ?? $this->get_date_format();
            $matches_key = $options['matches_key'] ?? null;
            if ( 'match_day' === $matches_key ) {
                // Translators: %s is the match day number.
                $header_text = sprintf( __( 'Match Day %s', 'racketmanager' ), (string) $key );
            } elseif ( ! empty( $options['by_date'] ) || ( is_string( $key ) && preg_match( '/^\d{4}-\d{2}-\d{2}/', $key ) ) ) {
                $header_text = false !== strtotime( (string) $key ) ? (string) mysql2date( $date_format, (string) $key ) : (string) $key;
            } else {
                $header_text = (string) $key;
            }
        } else {
            $header_text = $header;
        }

        return new Team_Matches_Group_View_Model(
            key: (string) $key,
            header: $header_text,
            matches: $this->present_many( $matches, $options )
        );
    }
}
