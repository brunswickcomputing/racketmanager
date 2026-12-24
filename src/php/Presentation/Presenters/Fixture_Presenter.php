<?php
declare( strict_types=1 );

namespace Racketmanager\Presentation\Presenters;

use LogicException;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Final_Round_Lookup;
use Racketmanager\Infrastructure\Wordpress\View\Exceptions\Template_Not_Found_Exception;
use Racketmanager\Application\Fixture\DTOs\Fixture_Date_Update_Read_Model;
use Racketmanager\Application\Fixture\DTOs\Fixture_Detail_Read_Model;
use Racketmanager\Application\Fixture\DTOs\Fixture_Details_DTO as Application_Fixture_Details_DTO;
use Racketmanager\Application\Fixture\DTOs\Fixture_Header_Read_Model;
use Racketmanager\Application\Fixture\DTOs\Fixture_Leg_List_Read_Model;
use Racketmanager\Application\Fixture\DTOs\Fixture_Result_Read_Model;
use Racketmanager\Application\Fixture\DTOs\Fixture_Status_Read_Model;
use Racketmanager\Application\Fixture\DTOs\Fixture_Switch_Teams_Read_Model;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Date_Update_Request;
use Racketmanager\Domain\DTO\Fixture\Fixture_Details_DTO;
use Racketmanager\Application\Fixture\DTO\Fixture_Result_Update_Request;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Status_Update_Request;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Switch_Teams_Request;
use Racketmanager\Domain\DTO\Fixture\Fixture_Update_Response;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Option_Request;
use Racketmanager\Domain\Enums\Fixture\Fixture_Update_Status;
use Racketmanager\Domain\Enums\Fixture_Reset_Status;
use Racketmanager\Domain\Enums\Fixture_Status;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Fixture_Result_Status;
use Racketmanager\Domain\Scoring\Set_Score;
use Racketmanager\Domain\Match\Set_Type_Rules;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Presentation\View_Models\Team_Match_Row_View_Model;
use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;
use Racketmanager\Infrastructure\Wordpress\Messages\Match_Status_Lookup;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use stdClass;

use Throwable;
use ValueError;
use function __;
use function is_object;
use function is_string;
use function mysql2date;

/**
 * Presents fixture data and prepares fixture-related view models and option lists.
 */
readonly class Fixture_Presenter {

    private const string HOME          = 'home';
    private const string AWAY          = 'away';
    private const string TIE_WINNER_ID = '-1';
    private const string EMPTY_DATE    = '0000-00-00';
    private const string EMPTY_SCORE   = '0 - 0';

    private const array OPPONENTS        = [ self::HOME, self::AWAY ];
    private const string EDIT_URL_SUFFIX = 'result/';

    private const int HEADER_STATUS_WALKOVER       = 1;
    private const int HEADER_STATUS_RESCHEDULED    = 5;
    private const string ORIGINAL_DATE_FORMAT      = 'j F Y H:i';
    private const string ICONS_SPRITE_PATH         = 'assets/icons/bootstrap-icons.svg';
    private const string USER_TYPE_ADMIN           = 'admin';
    private const string USER_TYPE_MATCH_SECRETARY = 'matchsecretary';
    private const string USER_TYPE_CAPTAIN         = 'captain';
    private const string USER_TEAM_BOTH            = 'both';
    private const string CONFIRMED_PENDING         = 'P';
    private const string NEXT_MATCH_LABEL          = 'Next Match: ';
    private const string SEPARATOR                 = ' - ';
    private const string TOOLTIP_TITLE_FIELD       = 'tooltip_title';
    private const array DEFAULT_MENU_PERMISSIONS   = [
        'allow_schedule_match'       => false,
        'allow_switch_match'         => false,
        'allow_amend_score'          => false,
        'allow_reset_fixture_result' => false,
        'show_menu'                  => false,
    ];
    /**
     * Initialise the fixture block with required services.
     *
     * @param Fixture_Link_Service_Interface $link_service Fixture link service.
     * @param Option_Gateway_Interface       $option_gateway Option gateway.
     * @param View_Renderer_Interface        $view_renderer View renderer.
     * @param Team_Match_Row_Presenter|null  $team_match_row_presenter Team match row presenter.
     *
     * @return void
     */
    public function __construct(
        private Fixture_Link_Service_Interface $link_service,
        private Option_Gateway_Interface $option_gateway,
        private View_Renderer_Interface $view_renderer,
        private ?Team_Match_Row_Presenter $team_match_row_presenter = null
    ) {
    }

    /**
     * Get the configured date format.
     *
     * @return string Date format string, or the default format when unavailable.
     */
    public function get_date_format(): string {
        $format = $this->option_gateway->get_option( 'date_format', 'Y-m-d' );
        return is_string( $format ) && '' !== $format ? $format : 'Y-m-d';
    }

    /**
     * Get the configured time format.
     *
     * @return string Time format, or the default format when the configured value is empty or invalid.
     */
    public function get_time_format(): string {
        $format = $this->option_gateway->get_option( 'time_format', 'H:i' );
        return is_string( $format ) && '' !== $format ? $format : 'H:i';
    }

    /**
     * Map a fixture status update request to a fixture status read model.
     *
     * @param Fixture                       $fixture Fixture being updated.
     * @param Fixture_Status_Update_Request $request Status update request data.
     * @param int                           $num_rubbers Number of rubbers associated with the fixture.
     *
     * @return Fixture_Status_Read_Model Fixture status read model.
     */
    public function map_to_status_read_model(
        Fixture $fixture,
        Fixture_Status_Update_Request $request,
        int $num_rubbers = 0
    ): Fixture_Status_Read_Model {
        $form_status = Fixture_Result_Status::from_form_value( $request->match_status )->to_form_value() ?? '';
        $status_dtls = $this->get_status_details( $form_status, (int) $fixture->get_home_team(), (int) $fixture->get_away_team() );

        return new Fixture_Status_Read_Model( (int) $fixture->get_id(), $status_dtls->status, $status_dtls->message, $status_dtls->class, $request->modal, $num_rubbers, $request->rubber_number );
    }

    /**
     * Function to set match or rubber status details
     *
     * @param string $status status value.
     * @param int    $home_team home team id.
     * @param int    $away_team away_team id.
     */
    public function get_status_details( string $status, int $home_team, int $away_team ): object {
        $status_message = array();
        $status_class   = array();
        $status_values  = explode( '_', $status );
        $status_value   = $status_values[0];
        $player_ref     = $status_values[1] ?? null;
        $winner         = null;
        $loser          = null;
        $score_message  = null;
        switch ( $status_value ) {
            case 'walkover':
                $score_message = __( 'Walkover', 'racketmanager' );
                if ( 'player2' === $player_ref ) {
                    $winner = $away_team;
                    $loser  = $home_team;
                } elseif ( 'player1' === $player_ref ) {
                    $winner = $home_team;
                    $loser  = $away_team;
                }
                break;
            case 'retired':
                $score_message = __( 'Retired', 'racketmanager' );
                if ( 'player1' === $player_ref ) {
                    $winner = $away_team;
                    $loser  = $home_team;
                } elseif ( 'player2' === $player_ref ) {
                    $winner = $home_team;
                    $loser  = $away_team;
                }
                break;
            case 'invalid':
                $score_message = __( 'Invalid player', 'racketmanager' );
                if ( 'player1' === $player_ref ) {
                    $winner = $away_team;
                    $loser  = $home_team;
                } elseif ( 'player2' === $player_ref ) {
                    $winner = $home_team;
                    $loser  = $away_team;
                }
                break;
            case 'share':
                $score_message = __( 'Not played', 'racketmanager' );
                break;
            case 'abandoned':
                $score_message = __( 'Abandoned', 'racketmanager' );
                break;
            case 'cancelled':
                $score_message = __( 'Cancelled', 'racketmanager' );
                break;
            case 'none':
                $status = '';
                break;
            default:
                break;
        }
        if ( $winner ) {
            $status_message[ $winner ] = '';
            $status_message[ $loser ]  = $score_message;
            $status_class[ $winner ]   = 'winner';
            $status_class[ $loser ]    = 'loser';
        } elseif ( 'share' === $status_value || 'cancelled' === $status_value || 'invalid' === $status_value ) {
            $status_message[ $home_team ] = $score_message;
            $status_message[ $away_team ] = $score_message;
            $status_class[ $home_team ]   = 'tie';
            $status_class[ $away_team ]   = 'tie';
        } elseif ( 'abandoned' === $status_value ) {
            $status_message[ $home_team ] = $score_message;
            $status_message[ $away_team ] = $score_message;
            $status_class[ $home_team ]   = '';
            $status_class[ $away_team ]   = '';
        } else {
            $status_message[ $home_team ] = '';
            $status_message[ $away_team ] = '';
            $status_class[ $home_team ]   = '';
            $status_class[ $away_team ]   = '';
        }
        $status_dtls          = new stdClass();
        $status_dtls->message = $status_message;
        $status_dtls->class   = $status_class;
        $status_dtls->status  = $status;

        return $status_dtls;
    }

    /**
     * Map fixture details to status option view data.
     *
     * @param Fixture_Details_DTO $dto Fixture details data transfer object.
     * @param string|null         $status Selected status, or null to resolve from the fixture.
     * @param string|null         $modal Modal identifier or state.
     *
     * @return array Status option view data.
     */
    public function map_to_status_options( Fixture_Details_DTO $dto, ?string $status, ?string $modal ): array {
        $match = $dto->fixture;
        if ( empty( $status ) ) {
            $status = $this->resolve_match_status( $match );
        }

        $select = $this->build_status_options( $dto );

        return [
            'dto'    => $dto,
            'match'  => $match,
            'status' => $status,
            'modal'  => $modal,
            'select' => $select,
        ];
    }

    /**
     * Resolve the status key for a match outcome.
     *
     * @param Fixture $match Match fixture.
     *
     * @return string|null Match status key, or null when no special status applies.
     */
    private function resolve_match_status( Fixture $match ): ?string {
        return $this->stored_form_value(
            $match->get_status(),
            $match->get_custom(),
            $this->winner_side( $match->get_winner_id(), $match->get_home_team(), $match->get_away_team() )
        );
    }

    /**
     * Side that won, derived from the winner team id.
     *
     * @param mixed $winner_id Winner team id.
     * @param mixed $home_id Home team id.
     * @param mixed $away_id Away team id.
     *
     * @return string|null 'home', 'away' or null when it cannot be determined.
     */
    private function winner_side( mixed $winner_id, mixed $home_id, mixed $away_id ): ?string {
        if ( empty( $winner_id ) ) {
            return null;
        }
        return match ( true ) {
            null !== $home_id && (string) $winner_id === (string) $home_id => self::HOME,
            null !== $away_id && (string) $winner_id === (string) $away_id => self::AWAY,
            default                                                        => null,
        };
    }

    /**
     * Form value for a stored status code and custom data.
     *
     * A legacy walkover/retired row without a stored side takes its side from the winner
     * (domain rule). With no known winner the side stays null and the bare value is returned,
     * so a re-save awards nothing.
     *
     * @param mixed       $code Stored status code.
     * @param mixed       $custom Stored custom data.
     * @param string|null $winner_side Winning side, when known.
     *
     * @return string|null
     */
    private function stored_form_value( mixed $code, mixed $custom, ?string $winner_side = null ): ?string {
        return Fixture_Result_Status::from_stored(
            is_numeric( $code ) ? (int) $code : null,
            is_array( $custom ) ? $custom : null,
            $winner_side
        )->to_form_value();
    }

    /**
     * Build status selection options for a fixture.
     *
     * @param Fixture_Details_DTO $dto Fixture details data.
     *
     * @return array Status option definitions.
     */
    private function build_status_options( Fixture_Details_DTO $dto ): array {
        $select                    = [];
        [ $home_name, $away_name ] = $this->get_team_names( $dto );

        $this->add_walkover_options( $select, $home_name, $away_name );

        // Retired options.
        if ( $dto->competition->is_player_entry ) {
            $this->add_retired_options( $select, $home_name, $away_name );
        }

        // Standard options.
        $select[] = $this->create_option( 'cancelled', __( 'Cancelled', 'racketmanager' ) );
        $select[] = $this->create_option( 'share', __( 'Not played', 'racketmanager' ) );

        if ( $dto->competition->is_team_entry ) {
            $select[] = $this->create_option( 'abandoned', __( 'Abandoned', 'racketmanager' ) );
        }

        // Reset option.
        $select[] = $this->create_option( 'none', __( 'Reset', 'racketmanager' ) );

        return $select;
    }

    /**
     * Get the home and away team names for a fixture.
     *
     * @param Fixture_Details_DTO $dto Fixture details data.
     *
     * @return array Home and away team names.
     */
    private function get_team_names( Fixture_Details_DTO $dto ): array {
        $home_name = $dto->home_team ? $dto->home_team->team->get_name() : ( $dto->prev_home_fixture_title ?? '' );
        $away_name = $dto->away_team ? $dto->away_team->team->get_name() : ( $dto->prev_away_fixture_title ?? '' );

        return [ $home_name, $away_name ];
    }

    /**
     * Add walkover options for a match that was not played.
     *
     * @param array  $select Select option list to append to.
     * @param string $home_name Home player or team name.
     * @param string $away_name Away player or team name.
     *
     * @return void
     */
    private function add_walkover_options( array &$select, string $home_name, string $away_name ): void {
        // Translators: %s is the home player or team name.
        $select[] = $this->create_option( 'walkover_player2', sprintf( __( 'Match not played - %s did not show', 'racketmanager' ), $home_name ) );
        // Translators: %s is the away player or team name.
        $select[] = $this->create_option( 'walkover_player1', sprintf( __( 'Match not played - %s did not show', 'racketmanager' ), $away_name ) );
    }

    /**
     * Create an option object.
     *
     * @param string $value Option value.
     * @param string $desc Option description.
     *
     * @return stdClass Option object.
     */
    private function create_option( string $value, string $desc ): stdClass {
        $option         = new stdClass();
        $option->value  = $value;
        $option->select = $value;
        $option->desc   = $desc;

        return $option;
    }

    /**
     * Add retired player options to the selection list.
     *
     * @param array  $select Selection options to update.
     * @param string $home_name Home player name.
     * @param string $away_name Away player name.
     *
     * @return void
     */
    private function add_retired_options( array &$select, string $home_name, string $away_name ): void {
        // Translators: %s is the home team or player name.
        $select[] = $this->create_option( 'retired_player1', sprintf( __( 'Retired - %s', 'racketmanager' ), $home_name ) );
        // Translators: %s is the away team or player name.
        $select[] = $this->create_option( 'retired_player2', sprintf( __( 'Retired - %s', 'racketmanager' ), $away_name ) );
    }

    /**
     * Map fixture and rubber data to status option view data.
     *
     * @param Fixture_Details_DTO $dto Fixture details data transfer object.
     * @param object              $rubber Rubber data.
     * @param string|null         $status Current rubber status.
     * @param string|null         $modal Modal identifier or context.
     *
     * @return array Status option view data.
     */
    public function map_to_rubber_status_options(
        Fixture_Details_DTO $dto,
        object $rubber,
        ?string $status,
        ?string $modal
    ): array {
        $select                    = [];
        [ $home_name, $away_name ] = $this->get_team_names( $dto );

        $this->add_walkover_options( $select, $home_name, $away_name );
        $this->add_retired_options( $select, $home_name, $away_name );

        // Standard options.
        $select[] = $this->create_option( 'abandoned', __( 'Abandoned', 'racketmanager' ) );
        $select[] = $this->create_option( 'share', __( 'Not played', 'racketmanager' ) );

        // Reset option.
        $select[] = $this->create_option( 'none', __( 'Reset', 'racketmanager' ) );

        // Invalid player options.
        // Translators: $s is the home team or player name.
        $select[] = $this->create_option( 'invalid_player1', sprintf( __( 'Invalid player - %s', 'racketmanager' ), $home_name ) );
        // Translators: $s is the away team or player name.
        $select[] = $this->create_option( 'invalid_player2', sprintf( __( 'Invalid player - %s', 'racketmanager' ), $away_name ) );
        $select[] = $this->create_option( 'invalid_players', __( 'Invalid player on both teams', 'racketmanager' ) );

        return [
            'dto'        => $dto,
            'match'      => $dto->fixture,
            'status'     => $status,
            'modal'      => $modal,
            'select'     => $select,
            'rubber'     => $rubber,
            'not_played' => __( 'Not played', 'racketmanager' ),
        ];
    }

    /**
     * Map a message and type to an alert array.
     *
     * @param string $message Alert message.
     * @param string $type Alert type or class.
     *
     * @return array Alert data.
     */
    public function map_to_alert( string $message, string $type ): array {
        return [
            'msg'   => $message,
            'class' => $type,
        ];
    }

    /**
     * Build the tooltip text for one of the last five matches.
     *
     * @param mixed       $match Match data as an object or array.
     * @param string|null $home_team_title Optional home team title override.
     * @param string|null $away_team_title Optional away team title override.
     *
     * @return string Tooltip text, or an empty string when no match data is provided.
     * @throws Throwable If match data is invalid.
     */
    public function present_last_5_tooltip( mixed $match, ?string $home_team_title = null, ?string $away_team_title = null ): string {
        if ( empty( $match ) ) {
            return '';
        }

        $tooltip_title = (string) $this->read_match_field( $match, self::TOOLTIP_TITLE_FIELD );
        if ( '' !== $tooltip_title ) {
            return $tooltip_title;
        }

        [ $home, $away ] = $this->resolve_team_titles( $match, $home_team_title, $away_team_title );
        $home_points     = $this->resolve_match_value( $match, 'get_home_points', 'home_points' );
        $away_points     = $this->resolve_match_value( $match, 'get_away_points', 'away_points' );

        if ( $this->is_upcoming_match( $match, $home_points, $away_points ) ) {
            $label = $this->build_upcoming_label( $home, $away );
        } else {
            $label = $this->build_fixture_label( $match )
                     ?? $this->build_result_label( $home_points, $away_points, $home, $away );
        }

        return $label . $this->format_date_suffix( $match );
    }

    /**
     * Build the label for an upcoming match matchup.
     *
     * @param string $home Home competitor name.
     * @param string $away Away competitor name.
     *
     * @return string Upcoming match label.
     */
    private function build_upcoming_label( string $home, string $away ): string {
        return self::NEXT_MATCH_LABEL . $this->format_matchup( $home, $away );
    }

    /**
     * Build a display label from the resolved fixture title.
     *
     * @param mixed $match Match data used to resolve the fixture title.
     *
     * @return string|null Fixture label, or null when no title is available.
     */
    private function build_fixture_label( mixed $match ): ?string {
        $fixture_title = $this->resolve_fixture_title( $match );

        return empty( $fixture_title ) ? null : stripslashes( (string) $fixture_title );
    }

    /**
     * Build a result label from the score and matchup details.
     *
     * @param mixed  $home_points Home points to format.
     * @param mixed  $away_points Away points to format.
     * @param string $home Home participant name.
     * @param string $away Away participant name.
     *
     * @return string Formatted result label.
     */
    private function build_result_label( mixed $home_points, mixed $away_points, string $home, string $away ): string {
        return $this->format_score( $home_points, $away_points ) . self::SEPARATOR . $this->format_matchup( $home, $away );
    }

    /**
     * Format a match date as a bracketed suffix.
     *
     * @param mixed $match Match data passed to the date formatter.
     *
     * @return string Bracketed match date suffix.
     *
     * @throws Throwable If formatting the match date fails.
     */
    private function format_date_suffix( mixed $match ): string {
        return ' [' . $this->format_match_date( $match ) . ']';
    }

    /**
     * Determine whether a match has not yet been played.
     *
     * @param mixed $match Match data, typically an object containing a winner identifier.
     * @param mixed $home_points Home points value to evaluate.
     * @param mixed $away_points Away points value to evaluate.
     *
     * @return bool True when the match is pending or has no recorded points and no winner.
     * @throws Throwable If formatting the match date fails.
     */
    private function is_upcoming_match( mixed $match, mixed $home_points, mixed $away_points ): bool {
        if ( $this->is_match_pending( $match, $home_points, $away_points ) ) {
            return true;
        }
        $winner_id = is_object( $match ) ? ( $match->winner_id ?? null ) : null;

        return empty( $home_points ) && empty( $away_points ) && empty( $winner_id );
    }

    /**
     * Format home and away names as a matchup string.
     *
     * @param string $home Home competitor name.
     * @param string $away Away competitor name.
     *
     * @return string Formatted matchup string.
     */
    private function format_matchup( string $home, string $away ): string {
        return $home . self::SEPARATOR . $away;
    }

    /**
     * Formats home and away points as a score string.
     *
     * @param mixed $home_points Home points to cast to a numeric score, defaulting null to zero.
     * @param mixed $away_points Away points to cast to a numeric score, defaulting null to zero.
     *
     * @return string Formatted score string.
     */
    private function format_score( mixed $home_points, mixed $away_points ): string {
        return sprintf( '%g - %g', (float) ( $home_points ?? 0 ), (float) ( $away_points ?? 0 ) );
    }

    /**
     * Read a named field from an array or object match value.
     *
     * @param mixed  $match Match data to inspect.
     * @param string $key Field name to read.
     *
     * @return mixed Field value when present, or null when unavailable.
     */
    private function read_match_field( mixed $match, string $key ): mixed {
        if ( is_object( $match ) ) {
            return $match->$key ?? null;
        }
        return is_array( $match ) ? ( $match[ $key ] ?? null ) : null;
    }

    /**
     * Resolve a match value from an accessor method or fallback field key.
     *
     * @param mixed  $match Match data source.
     * @param string $method Accessor method name to call when available.
     * @param string $key Field key to read when no accessor method is available.
     *
     * @return mixed Resolved match value.
     * @throws Throwable If the accessor method or field reader throws.
     */
    private function resolve_match_value( mixed $match, string $method, string $key ): mixed {
        if ( is_object( $match ) && method_exists( $match, $method ) ) {
            return $match->$method();
        }
        return $this->read_match_field( $match, $key );
    }

    /**
     * Extract the team title from an object or array.
     *
     * @param mixed $team Team data to inspect.
     *
     * @return string Team title or name, or an empty string when unavailable.
     */
    private function extract_team_title( mixed $team ): string {
        if ( is_object( $team ) ) {
            return $team->title ?? $team->name ?? '';
        }
        return is_array( $team ) ? (string) ( $team['title'] ?? $team['name'] ?? '' ) : '';
    }

    /**
     * Resolve home and away team titles for a match.
     *
     * Uses explicit titles first, then falls back to team data exposed by the match, and finally to legacy
     * object properties when available.
     *
     * @param mixed       $match Match data source.
     * @param string|null $home_team_title Explicit home team title, or null to resolve it from the match.
     * @param string|null $away_team_title Explicit away team title, or null to resolve it from the match.
     *
     * @return array{0:string,1:string} Home and away team titles.
     */
    private function resolve_team_titles( mixed $match, ?string $home_team_title, ?string $away_team_title ): array {
        $home = $home_team_title ?? '';
        $away = $away_team_title ?? '';
        if ( ( null === $home_team_title || null === $away_team_title ) && is_object( $match ) && method_exists( $match, 'get_teams' ) ) {
            $teams = $match instanceof Fixture
                ? $match->get_teams( __( 'Bye', 'racketmanager' ), __( 'Unknown', 'racketmanager' ) )
                : $match->get_teams();
            $home  = $home_team_title ?? $this->extract_team_title( $teams['home'] ?? null );
            $away  = $away_team_title ?? $this->extract_team_title( $teams['away'] ?? null );
        } else {
            $teams = $this->read_match_field( $match, 'teams' );
            if ( is_array( $teams ) ) {
                $home = $this->extract_team_title( $teams['home'] ?? null );
                $away = $this->extract_team_title( $teams['away'] ?? null );
            }
        }
        if ( '' === $home && is_object( $match ) && isset( $match->home_team_name ) ) {
            $home = (string) $match->home_team_name;
        }
        if ( '' === $away && is_object( $match ) && isset( $match->away_team_name ) ) {
            $away = (string) $match->away_team_name;
        }
        return [ $home, $away ];
    }

    /**
     * Format the match date for display.
     *
     * @param mixed $match Match object or data source containing a date value.
     *
     * @return string Formatted match date, raw match date fallback, or "N/A" when unavailable.
     * @throws Throwable If the match object's get_date() method throws.
     */
    private function format_match_date( mixed $match ): string {
        $raw_date = $this->resolve_match_value( $match, 'get_date', 'date' );
        if ( ! empty( $raw_date ) && ! str_starts_with( (string) $raw_date, self::EMPTY_DATE ) ) {
            return (string) mysql2date( $this->get_date_format(), (string) $raw_date );
        }
        return is_object( $match ) && isset( $match->match_date ) ? (string) $match->match_date : 'N/A';
    }

    /**
     * Determine whether a match is pending.
     *
     * @param mixed $match Match data or object that may expose an is_pending() method.
     * @param mixed $home_points Home points value.
     * @param mixed $away_points Away points value.
     *
     * @return bool Whether the match is pending.
     * @throws Throwable If the match object's is_pending() method throws.
     */
    private function is_match_pending( mixed $match, mixed $home_points, mixed $away_points ): bool {
        if ( is_object( $match ) && method_exists( $match, 'is_pending' ) ) {
            return (bool) $match->is_pending();
        }
        return ( null === $home_points || '' === (string) $home_points ) && ( null === $away_points || '' === (string) $away_points );
    }

    /**
     * Resolve the fixture title from a match object or array.
     *
     * @param mixed $match Match data as an object or array.
     *
     * @return mixed Fixture title when available, or null when unresolved.
     */
    private function resolve_fixture_title( mixed $match ): mixed {
        if ( is_object( $match ) ) {
            return method_exists( $match, 'get_fixture_title' )
                ? $match->get_fixture_title()
                : ( $match->title ?? $match->fixture_title ?? null );
        }
        return $match['title'] ?? null;
    }

    /**
     * Present a team match row view model.
     *
     * @param mixed $match Match data to present.
     * @param array $options Presentation options.
     *
     * @return Team_Match_Row_View_Model Presented team match row view model.
     * @throws LogicException | Throwable When a Team_Match_Row_Presenter is not available.
     */
    public function present_team_match_row( mixed $match, array $options = [] ): Team_Match_Row_View_Model {
        $options['date_format'] = $options['date_format'] ?? $this->get_date_format();
        if ( null === $this->team_match_row_presenter ) {
            throw new LogicException( 'Fixture_Presenter requires a Team_Match_Row_Presenter to present team match rows.' );
        }
        return $this->team_match_row_presenter->present( $match, $options );
    }

    /**
     * Map fixture details and request data to fixture option view variables.
     *
     * @param Fixture_Details_DTO    $dto Fixture details data.
     * @param Fixture_Option_Request $request Fixture option request data.
     * @param string                 $title View title.
     * @param string                 $button Button label.
     * @param string                 $action Form action.
     * @param bool                   $is_selected Whether the viewer belongs to either team club.
     *
     * @return array Fixture option view variables.
     * @throws Throwable If fixture details or request data is invalid.
     */
    public function map_to_fixture_option_vars(
        Fixture_Details_DTO $dto,
        Fixture_Option_Request $request,
        string $title,
        string $button,
        string $action,
        bool $is_selected = false
    ): array {
        $match           = $dto->fixture;
        $date_input_type = 'date';
        $date_input      = '';
        if ( $match ) {
            $raw_date      = $match->get_date();
            $start_time    = $match->get_start_time();
            $is_valid_date = ! empty( $raw_date ) && ! str_starts_with( $raw_date, self::EMPTY_DATE );

            if ( empty( $start_time ) ) {
                $date_input_type = 'date';
                $date_input      = $is_valid_date ? substr( (string) $raw_date, 0, 10 ) : '';
            } else {
                $date_input_type = 'datetime-local';
                $date_input      = $is_valid_date ? (string) $raw_date : '';
            }
        }

        return array(
            'dto'             => $dto,
            'match'           => $dto->fixture,
            'match_row'       => $this->present_team_match_row(
                $dto,
                [
                    'show_header'       => true,
                    'allow_user_update' => false,
                    'is_selected'       => $is_selected,
                ]
            ),
            'title'           => $title,
            'modal'           => $request->modal,
            'option'          => $request->option,
            'action'          => $action,
            'button'          => $button,
            'date_input_type' => $date_input_type,
            'date_input'      => $date_input,
        );
    }

    /**
     * Map fixture details to match card view variables.
     *
     * @param Fixture_Details_DTO $dto Fixture details data transfer object.
     * @param Fixture|null        $match Optional fixture override.
     * @param string              $sponsor_html Sponsor markup to include in the card.
     *
     * @return array Match card view variables.
     */
    public function map_to_match_card_vars(
        Fixture_Details_DTO $dto,
        ?Fixture $match = null,
        string $sponsor_html = ''
    ): array {
        $fixture      = $match ?? $dto->fixture;
        $date_display = '';
        if ( $fixture ) {
            $raw_date = $fixture->get_date();
            if ( ! empty( $raw_date ) && ! str_starts_with( $raw_date, self::EMPTY_DATE ) ) {
                $date_display = substr( $raw_date, 0, 10 );
            }
        }

        return array(
            'dto'          => $dto,
            'match'        => $fixture,
            'sponsor_html' => $sponsor_html,
            'date_display' => $date_display,
        );
    }

    /**
     * Map a fixture update response and result update request to a fixture result read model.
     *
     * @param Fixture                       $fixture Fixture containing the updated result data.
     * @param Fixture_Update_Response       $response Response returned from the fixture update operation.
     * @param Fixture_Result_Update_Request $request Request containing the submitted result details.
     *
     * @return Fixture_Result_Read_Model Fixture result read model.
     */
    public function map_to_result_read_model(
        Fixture $fixture,
        Fixture_Update_Response $response,
        Fixture_Result_Update_Request $request
    ): Fixture_Result_Read_Model {
        $home_points = $fixture->get_home_points();
        $away_points = $fixture->get_away_points();
        return new Fixture_Result_Read_Model(
            $this->get_update_message( $response ),
            null === $home_points ? null : (int) $home_points,
            null === $away_points ? null : (int) $away_points,
            $fixture->get_winner_id(),
            $request->sets
        );
    }

    /**
     * Get the result update confirmation message.
     *
     * @param Fixture_Update_Response $response Fixture update response.
     *
     * @return string Update confirmation message.
     */
    public function get_update_message( Fixture_Update_Response $response ): string {
        if ( $response->has_outcome( Fixture_Update_Status::PROGRESSED ) ) {
            return __( 'Result saved and draw updated', 'racketmanager' );
        }

        if ( $response->has_outcome( Fixture_Update_Status::TABLE_UPDATED ) ) {
            return __( 'Result saved and league table updated', 'racketmanager' );
        }

        return __( 'Result saved', 'racketmanager' );
    }

    /**
     * Get the reset status message for a fixture.
     *
     * @param Fixture_Reset_Status $status Fixture reset status.
     *
     * @return string Localized reset status message.
     */
    public function get_reset_message( Fixture_Reset_Status $status ): string {
        return match ( $status ) {
            Fixture_Reset_Status::SUCCESS_DIVISION_RESET => __( 'Fixture result reset', 'racketmanager' ),
            Fixture_Reset_Status::SUCCESS_KNOCKOUT_RESET => __( 'Knockout result and progression reset', 'racketmanager' ),
            Fixture_Reset_Status::ERROR_NOT_FOUND => __( 'Fixture not found', 'racketmanager' ),
        };
    }

    /**
     * Map a fixture date update request to a read model.
     *
     * @param Fixture_Date_Update_Request $request Fixture date update request.
     * @param string                      $formatted_date Formatted schedule date.
     *
     * @return Fixture_Date_Update_Read_Model Fixture date update read model.
     */
    public function map_to_date_update_read_model(
        Fixture_Date_Update_Request $request,
        string $formatted_date
    ): Fixture_Date_Update_Read_Model {
        return new Fixture_Date_Update_Read_Model( msg: __( 'Match schedule updated', 'racketmanager' ), match_id: $request->match_id, schedule_date: (string) $request->schedule_date, schedule_date_formated: $formatted_date, modal: $request->modal );
    }

    /**
     * Map fixture switch teams data to a read model.
     *
     * @param Fixture                      $fixture Fixture being updated.
     * @param Fixture_Switch_Teams_Request $request Switch teams request data.
     * @param Fixture_Details_DTO          $details Fixture details used to build the fixture link.
     *
     * @return Fixture_Switch_Teams_Read_Model Switch teams read model.
     */
    public function map_to_switch_teams_read_model( Fixture $fixture, Fixture_Switch_Teams_Request $request, Fixture_Details_DTO $details ): Fixture_Switch_Teams_Read_Model {
        return new Fixture_Switch_Teams_Read_Model( msg: __( 'Home and away teams switched', 'racketmanager' ), match_id: $fixture->get_id(), link: $this->link_service->get_fixture_link( $fixture, $details->league, $details->home_team, $details->away_team ), modal: $request->modal );
    }

    /**
     * Render fixture header fragment.
     *
     * @param Fixture_Header_Read_Model $model Header read model.
     * @return string Rendered HTML.
     */
    public function render_header( Fixture_Header_Read_Model $model ): string {
        return $this->render( 'match/fragments/header', [ 'model' => $model ] );
    }

    /**
     * Render the list of legs for a tie.
     *
     * @param Application_Fixture_Details_DTO[] $legs   Enriched legs.
     * @param string                            $action Current action suffix for the leg links.
     * @return string Rendered HTML.
     */
    public function render_leg_list( array $legs, string $action = '' ): string {
        $first   = $legs[0];
        $fixture = $first->fixture;
        $comp    = $this->resolve_header_competition_type( $first->competition );
        $format  = $this->get_date_format();
        $heading = null;

        $league    = $first->league ?? (object) [ 'title' => '' ];
        $home_name = $this->resolve_header_team_name( $first, self::HOME );
        $away_name = $this->resolve_header_team_name( $first, self::AWAY );

        if ( $fixture->get_final() ) {
            $heading = Final_Round_Lookup::name( $fixture->get_final(), '__' );
        } elseif ( $fixture->get_match_day() ) {
            /* translators: %d: match day */
            $heading = sprintf( __( 'Match Day %d', 'racketmanager' ), (int) $fixture->get_match_day() );
        }
        $rows = array();
        foreach ( $legs as $leg ) {
            $url    = (string) $leg->link;
            $rows[] = array(
                'leg'  => (int) $leg->fixture->get_leg(),
                'date' => (string) mysql2date( $format, (string) $leg->fixture->get_date() ),
                'url'  => $action ? $url . $action . '/' : $url,
            );
        }
        $model = new Fixture_Leg_List_Read_Model(
            event_name: (string) ( $first->event->name ?? '' ),
            event_url: '/' . $comp . 's/' . Seo_Slug::encode( (string) ( $first->event->name ?? '' ) ) . '/' . $fixture->get_season() . '/',
            heading: $heading,
            home_team: $home_name,
            home_team_url: $this->build_header_team_url( $comp, $league, $fixture->get_season(), $home_name ),
            away_team: $away_name,
            away_team_url: $this->build_header_team_url( $comp, $league, $fixture->get_season(), $away_name ),
            legs: $rows
        );
        return $this->render( 'match/fragments/leg-list', array( 'model' => $model ) );
    }

    /**
     * Render fixture detail fragment.
     *
     * @param Fixture_Detail_Read_Model $model Detail read model.
     * @return string Rendered HTML.
     */
    public function render_detail( Fixture_Detail_Read_Model $model ): string {
        $template = $model->is_editing ? 'match/fragments/result-form' : 'match/fragments/detail';
        return $this->render( $template, [ 'model' => $model ] );
    }

    /**
     * Render a template fragment.
     *
     * @param string $template Template name.
     * @param array  $args     Template arguments.
     * @return string Rendered HTML.
     */
    private function render( string $template, array $args ): string {
        $vm = $args['vm'] ?? $args['model'] ?? [];
        if ( ! $this->view_renderer->template_exists( $template ) ) {
            return '';
        }
        try {
            return $this->view_renderer->render_to_string( $template, $vm, $args );
        } catch ( Template_Not_Found_Exception ) {
            return '';
        }
    }

    /**
     * Map fixture details data to a fixture header read model.
     *
     * @param Application_Fixture_Details_DTO|Fixture_Details_DTO $dto Fixture details data transfer object.
     * @param bool                                                $edit_mode Whether the fixture is being viewed in edit mode.
     * @param bool                                                $is_shortcode Whether the header is being rendered in a shortcode context.
     *
     * @return Fixture_Header_Read_Model Fixture header read model.
     */
    public function map_to_header_read_model( Application_Fixture_Details_DTO|Fixture_Details_DTO $dto, bool $edit_mode = false, bool $is_shortcode = false ): Fixture_Header_Read_Model {
        $fixture = $dto->fixture;

        $is_update_allowed = $dto->is_update_allowed ?? (object) [
            'user_can_update'     => false,
            'match_approval_mode' => false,
            'user_type'           => '',
        ];
        $event             = $dto->event ?? (object) [ 'name' => '' ];
        $competition       = $dto->competition ?? (object) [ 'type' => 'league' ];
        $league            = $dto->league ?? (object) [ 'title' => '' ];
        $home_team_dto     = $dto->home_team ?? null;
        $away_team_dto     = $dto->away_team ?? null;
        $link              = $dto->link ?? '';

        $permissions = $this->resolve_header_menu_permissions( $fixture, $is_update_allowed, $event, $edit_mode );

        [ $status_message, $status_description ] = $this->resolve_header_status( $fixture, $home_team_dto, $away_team_dto );

        $home_name = $this->resolve_header_team_name( $dto, self::HOME );
        $away_name = $this->resolve_header_team_name( $dto, self::AWAY );

        $comp_type = $this->resolve_header_competition_type( $competition );

        $date_format = (string) $this->option_gateway->get_option( 'date_format', 'Y-m-d' );
        $time_format = (string) $this->option_gateway->get_option( 'time_format', 'H:i' );

        $match_time = (string) mysql2date( $time_format, $fixture->get_date() );
        $start_time = $fixture->get_start_time();

        return new Fixture_Header_Read_Model(
            id: (int) $fixture->get_id(),
            event_name: $event->name,
            event_url: '/' . $comp_type . 's/' . Seo_Slug::encode( $event->name ) . '/' . $fixture->get_season() . '/',
            league_name: ( 'cup' === $comp_type ) ? '' : ( $league->name ?? $league->title ?? '' ),
            league_url: '/' . $comp_type . '/' . Seo_Slug::encode( $league->title ?? '' ) . '/' . $fixture->get_season() . '/',
            season: $fixture->get_season(),
            round_name: $fixture->get_final() ? Final_Round_Lookup::name( $fixture->get_final(), '__' ) : null,
            match_day: $fixture->get_match_day() ? (int) $fixture->get_match_day() : null,
            leg: $fixture->get_leg() ? (int) $fixture->get_leg() : null,
            fixture_date: $fixture->get_date(),
            formatted_date: (string) mysql2date( $date_format, $fixture->get_date() ),
            original_date_formatted: $fixture->get_date_original() ? (string) mysql2date( self::ORIGINAL_DATE_FORMAT, $fixture->get_date_original() ) : null,
            home_team_name: $home_name,
            home_team_url: $this->build_header_team_url( $comp_type, $league, $fixture->get_season(), $home_name ),
            home_team_withdrawn: $home_team_dto->is_withdrawn ?? false,
            away_team_name: $away_name,
            away_team_url: $this->build_header_team_url( $comp_type, $league, $fixture->get_season(), $away_name ),
            away_team_withdrawn: $away_team_dto->is_withdrawn ?? false,
            is_pending: $fixture->is_pending(),
            score_class: $fixture->is_pending() ? 'is-not-played' : '',
            home_points: sprintf( '%g', $fixture->get_home_points() ),
            away_points: sprintf( '%g', $fixture->get_away_points() ),
            match_time: $match_time,
            status_message: $status_message,
            status_description: $status_description,
            show_menu: $is_shortcode ? ( is_user_logged_in() && $permissions['show_menu'] ) : $permissions['show_menu'],
            allow_amend_score: $permissions['allow_amend_score'],
            allow_schedule_match: $permissions['allow_schedule_match'],
            allow_switch_match: $permissions['allow_switch_match'],
            allow_reset_fixture_result: $permissions['allow_reset_fixture_result'],
            amend_score_label: $fixture->is_pending() ? __( 'Enter result', 'racketmanager' ) : __( 'Adjust team score', 'racketmanager' ),
            match_link: $link,
            rubbers_score: $this->format_header_stat_score( $fixture, 'rubbers' ),
            sets_score: $this->format_header_stat_score( $fixture, 'sets' ),
            games_score: $this->format_header_stat_score( $fixture, 'games' ),
            edit_mode: $edit_mode,
            user_can_update: (bool) ( $is_update_allowed->user_can_update ?? false ),
            match_approval_mode: (bool) ( $is_update_allowed->match_approval_mode ?? false ),
            is_shortcode: $is_shortcode,
            show_home_away_labels: empty( $fixture->get_host() ),
            start_time_display: '00:00' === $start_time ? '' : (string) $start_time,
            pencil_icon_url: RACKETMANAGER_URL . self::ICONS_SPRITE_PATH . '#pencil-fill',
            plus_icon_url: RACKETMANAGER_URL . self::ICONS_SPRITE_PATH . '#plus-lg'
        );
    }

    /**
     * Resolve the header menu permissions for a fixture.
     *
     * @param object $fixture Fixture.
     * @param object $user_access User access.
     * @param object $event Event (season lookup only performed when authorised).
     * @param bool   $edit_mode Whether the fixture is being viewed in edit mode.
     *
     * @return array{allow_schedule_match: bool, allow_switch_match: bool, allow_amend_score: bool, allow_reset_fixture_result: bool, show_menu: bool} Menu permissions.
     */
    private function resolve_header_menu_permissions( object $fixture, object $user_access, object $event, bool $edit_mode ): array {
        if ( $fixture->is_pending() ) {
            $permissions = $this->resolve_pending_permissions( $fixture, $user_access, $event, $edit_mode );
        } elseif ( $edit_mode ) {
            $permissions = $this->resolve_edit_mode_permissions( $user_access );
        } else {
            $permissions = $this->resolve_result_permissions( $fixture, $user_access );
        }
        $permissions['show_menu'] = $permissions['allow_amend_score'] || $permissions['allow_reset_fixture_result'];
        return $permissions;
    }

    /**
     * Resolve pending fixture menu permissions for a user.
     *
     * @param object $fixture Fixture data used to determine switch-match permission.
     * @param object $user_access User access data containing update and scheduling capabilities.
     * @param object $event Event data used to determine switch-match permission.
     * @param bool   $edit_mode Whether the fixture is currently being edited.
     *
     * @return array Menu permission flags for the pending fixture state.
     */
    private function resolve_pending_permissions( object $fixture, object $user_access, object $event, bool $edit_mode ): array {
        $permissions = self::DEFAULT_MENU_PERMISSIONS;
        if ( $edit_mode || ! $user_access->user_can_update ) {
            return $permissions;
        }
        $permissions['allow_amend_score']    = true;
        $permissions['allow_schedule_match'] = $this->can_schedule_match( $user_access );
        $permissions['allow_switch_match']   = $this->can_switch_match( $fixture, $user_access, $event );
        return $permissions;
    }

    /**
     * Resolve menu permissions for a fixture result.
     *
     * @param object $fixture Fixture data used to evaluate result permissions.
     * @param object $user_access User access context used to evaluate result permissions.
     *
     * @return array Result menu permissions with the amend-score permission applied.
     */
    private function resolve_result_permissions( object $fixture, object $user_access ): array {
        $permissions                      = self::DEFAULT_MENU_PERMISSIONS;
        $permissions['allow_amend_score'] = $this->can_amend_result( $fixture, $user_access );
        return $permissions;
    }

    /**
     * Resolve edit mode menu permissions for the given user access context.
     *
     * @param object $user_access User access context used to determine admin-only permissions.
     *
     * @return array Edit mode menu permissions.
     */
    private function resolve_edit_mode_permissions( object $user_access ): array {
        $permissions                               = self::DEFAULT_MENU_PERMISSIONS;
        $permissions['allow_reset_fixture_result'] = $this->is_admin( $user_access );
        return $permissions;
    }

    /**
     * Determine whether the user can schedule a match.
     *
     * @param object $user_access User access details containing the user type and side information.
     *
     * @return bool True when the user is an admin or a home-side match secretary or captain; otherwise false.
     */
    private function can_schedule_match( object $user_access ): bool {
        if ( $this->is_admin( $user_access ) ) {
            return true;
        }
        $is_team_official = in_array( $user_access->user_type, [ self::USER_TYPE_MATCH_SECRETARY, self::USER_TYPE_CAPTAIN ], true );
        return $is_team_official && $this->is_home_side( $user_access );
    }

    /**
     * Determine whether the current user can switch the fixture match.
     *
     * Allows switching only for administrators or home-side match secretaries, and only when the fixture season supports home/away switching.
     *
     * @param object $fixture Fixture object that provides the season name.
     * @param object $user_access User access context used to evaluate permissions.
     * @param object $event Event object used to resolve season configuration.
     *
     * @return bool True when the match can be switched, false otherwise.
     */
    private function can_switch_match( object $fixture, object $user_access, object $event ): bool {
        $is_authorised = $this->is_admin( $user_access )
                         || ( self::USER_TYPE_MATCH_SECRETARY === $user_access->user_type && $this->is_home_side( $user_access ) );
        if ( ! $is_authorised ) {
            return false;
        }
        $season = $event->get_season_by_name( $fixture->get_season() );
        return ! empty( $season['home_away'] );
    }

    /**
     * Determine whether the user can amend the fixture result.
     *
     * Administrators can always amend results; other users can amend only pending-confirmed fixtures when they have update access and match approval mode is disabled.
     *
     * @param object $fixture Fixture object that exposes the confirmation status.
     * @param object $user_access User access object containing permission and approval-mode flags.
     *
     * @return bool True when the result can be amended, otherwise false.
     */
    private function can_amend_result( object $fixture, object $user_access ): bool {
        if ( $this->is_admin( $user_access ) ) {
            return true;
        }
        return self::CONFIRMED_PENDING === $fixture->get_confirmed()
               && $user_access->user_can_update
               && ! $user_access->match_approval_mode;
    }

    /**
     * Determine whether the user access record represents an administrator.
     *
     * @param object $user_access User access record containing a user type.
     *
     * @return bool True when the user type is administrator; otherwise false.
     */
    private function is_admin( object $user_access ): bool {
        return self::USER_TYPE_ADMIN === $user_access->user_type;
    }

    /**
     * Determine whether the user has access to the home side.
     *
     * @param object $user_access User access data containing the selected team.
     *
     * @return bool True when the user can access the home side.
     */
    private function is_home_side( object $user_access ): bool {
        return in_array( $user_access->user_team, [ self::USER_TEAM_BOTH, self::HOME ], true );
    }

    /**
     * Resolve the header status message and description for a fixture.
     *
     * @param object      $fixture Fixture.
     * @param object|null $home_team_dto Home team details.
     * @param object|null $away_team_dto Away team details.
     *
     * @return array{0: ?string, 1: ?string} Status message and status description.
     */
    private function resolve_header_status( object $fixture, ?object $home_team_dto, ?object $away_team_dto ): array {
        if ( empty( $fixture->get_status() ) ) {
            return [ null, null ];
        }
        $status         = (int) $fixture->get_status();
        $status_message = Match_Status_Lookup::label( $status );

        $status_description = match ( $status ) {
            self::HEADER_STATUS_WALKOVER    => $this->build_walkover_description( $fixture, $status_message, $home_team_dto, $away_team_dto ),
            self::HEADER_STATUS_RESCHEDULED => $this->build_rescheduled_description( $fixture ),
            default                         => null,
        };

        return [ $status_message, $status_description ];
    }

    /**
     * Build a walkover description for the fixture.
     *
     * @param object      $fixture Fixture object that provides the walkover winner.
     * @param string|null $status_message Status message to prefix the walkover description.
     * @param object|null $home_team_dto Home team DTO containing the team details.
     * @param object|null $away_team_dto Away team DTO containing the team details.
     *
     * @return string|null Walkover description, or null when no walkover or absent team details are available.
     */
    private function build_walkover_description( object $fixture, ?string $status_message, ?object $home_team_dto, ?object $away_team_dto ): ?string {
        $walkover_winner = $fixture->get_walkover();
        if ( ! $walkover_winner ) {
            return null;
        }
        $absent_team = self::HOME === $walkover_winner ? $away_team_dto : $home_team_dto;
        if ( ! $absent_team ) {
            return null;
        }
        return $status_message . ' - ' . $absent_team->team->get_name() . ' ' . __( 'did not show', 'racketmanager' );
    }

    /**
     * Build the localised rescheduled-match description for a fixture.
     *
     * @param object $fixture Fixture object that provides the original match date.
     *
     * @return string|null Rescheduled description, or null when no original date is available.
     */
    private function build_rescheduled_description( object $fixture ): ?string {
        $original_date = $fixture->get_date_original();
        if ( empty( $original_date ) ) {
            return null;
        }
        return __( 'Match rescheduled from', 'racketmanager' ) . ' ' . mysql2date( self::ORIGINAL_DATE_FORMAT, $original_date );
    }

    /**
     * Resolve the competition type used in header URLs.
     *
     * @param mixed $competition Competition entity or fallback object.
     *
     * @return string Competition type.
     */
    private function resolve_header_competition_type( mixed $competition ): string {
        $comp_type = 'league';
        if ( $competition instanceof Competition ) {
            $comp_type = $competition->get_type();
        } elseif ( is_object( $competition ) && method_exists( $competition, 'get_type' ) ) {
            $comp_type = $competition->get_type();
        } elseif ( is_object( $competition ) && isset( $competition->type ) ) {
            $comp_type = ( method_exists( $competition->type, 'value' ) ? $competition->type->value : (string) $competition->type );
        }

        return $comp_type;
    }

    /**
     * Resolve the team name for the header, falling back to the previous fixture title.
     *
     * @param Application_Fixture_Details_DTO|Fixture_Details_DTO $dto Fixture details data transfer object.
     * @param string                                              $side Team side (home or away).
     *
     * @return string Team name.
     */
    private function resolve_header_team_name( Application_Fixture_Details_DTO|Fixture_Details_DTO $dto, string $side ): string {
        if ( self::HOME === $side ) {
            $team_dto = $dto->home_team ?? null;
            return $team_dto ? $team_dto->team->get_name() : ( $dto->prev_home_fixture_title ?? $dto->enriched_data['prev_home_fixture_title'] ?? '' );
        }
        $team_dto = $dto->away_team ?? null;
        return $team_dto ? $team_dto->team->get_name() : ( $dto->prev_away_fixture_title ?? $dto->enriched_data['prev_away_fixture_title'] ?? '' );
    }

    /**
     * Build the team URL for the header.
     *
     * @param string      $comp_type Competition type.
     * @param object      $league League.
     * @param string|null $season Season.
     * @param string      $team_name Team name.
     *
     * @return string Team URL.
     */
    private function build_header_team_url( string $comp_type, object $league, ?string $season, string $team_name ): string {
        return '/' . $comp_type . '/' . Seo_Slug::encode( $league->title ?? '' ) . '/' . $season . '/team/' . Seo_Slug::encode( $team_name ) . '/';
    }

    /**
     * Format a header statistic score from fixture custom stats.
     *
     * @param object $fixture Fixture.
     * @param string $stat Statistic key (rubbers, sets or games).
     *
     * @return string Formatted score.
     */
    private function format_header_stat_score( object $fixture, string $stat ): string {
        return isset( $fixture->get_custom()['stats'][ $stat ] ) ? $fixture->get_custom()['stats'][ $stat ][ self::HOME ] . ' - ' . $fixture->get_custom()['stats'][ $stat ][ self::AWAY ] : self::EMPTY_SCORE;
    }

    /**
     * Map fixture details data to a fixture detail read model.
     *
     * @param Application_Fixture_Details_DTO $dto Fixture details data transfer object.
     * @param bool                            $is_standalone Whether the read model is for standalone display.
     * @param bool                            $is_editing Whether the fixture is currently being edited.
     *
     * @return Fixture_Detail_Read_Model Fixture detail read model.
     */
    public function map_to_detail_read_model( Application_Fixture_Details_DTO $dto, bool $is_standalone = false, bool $is_editing = false ): Fixture_Detail_Read_Model {
        $fixture     = $dto->fixture;
        $comments    = $fixture->get_comments();
        $permissions = $this->resolve_detail_permissions( $dto );

        return new Fixture_Detail_Read_Model(
            rubbers: $this->map_rubbers( $dto ),
            approvals: $this->build_approvals( $dto, $comments ),
            general_comments: $comments['result'] ?? null,
            is_standalone: $is_standalone,
            location: $this->build_location( $dto ),
            teams: $this->build_teams( $dto ),
            show_print_button: ! $is_editing && ! $fixture->get_winner_id(),
            show_edit_button: ! $is_editing && $permissions['user_can_update'],
            match_id: (int) $fixture->get_id(),
            edit_url: $dto->link ? $dto->link . self::EDIT_URL_SUFFIX : '',
            is_editing: $is_editing,
            club_players: $dto->club_players,
            match_status: $this->resolve_detail_match_status( $fixture ),
            permissions: $permissions,
            num_sets: $this->resolve_num_sets( $dto ),
            scoring_info: $this->get_match_scoring_info( $dto )
        );
    }

    /**
     * Map all rubbers of a fixture to rubber view data.
     *
     * @param Application_Fixture_Details_DTO $dto Fixture details data.
     *
     * @return array<int, mixed> Mapped rubbers.
     */
    private function map_rubbers( Application_Fixture_Details_DTO $dto ): array {
        $rubbers = [];
        foreach ( $dto->rubbers as $rubber ) {
            $rubbers[] = $this->map_rubber( $rubber, $dto );
        }
        return $rubbers;
    }

    /**
     * Build the result approval details for each fixture side.
     *
     * @param Application_Fixture_Details_DTO $dto Fixture details data.
     * @param array|null                      $comments Fixture comments keyed by side.
     *
     * @return array<string, array{team_name: string, approver_name: mixed, comment: mixed}> Approvals keyed by side.
     */
    private function build_approvals( Application_Fixture_Details_DTO $dto, ?array $comments ): array {
        $approvals = [];
        foreach ( self::OPPONENTS as $opponent ) {
            $team                   = $this->get_team_for( $dto, $opponent );
            $approvals[ $opponent ] = [
                'team_name'     => $team ? $team->team->get_name() : '',
                'approver_name' => $this->get_dto_field_for( $dto, $opponent, 'approver_name' ),
                'comment'       => $comments[ $opponent ] ?? null,
            ];
        }
        return $approvals;
    }

    /**
     * Build the fixture location details from the hosting team's club.
     *
     * @param Application_Fixture_Details_DTO $dto Fixture details data.
     *
     * @return array<string, mixed>|null Location details, or null when no host club is available.
     */
    private function build_location( Application_Fixture_Details_DTO $dto ): ?array {
        $host_key      = empty( $dto->fixture->get_host() ) ? self::HOME : $dto->fixture->get_host();
        $host_team_dto = $this->get_team_for( $dto, $host_key );
        if ( ! $host_team_dto || ! $host_team_dto->club ) {
            return null;
        }
        $secretary = $host_team_dto->match_secretary;
        return [
            'club_name'                 => $host_team_dto->club->get_name(),
            'address'                   => $host_team_dto->club->get_address(),
            'match_secretary_name'      => $secretary ? $secretary->get_fullname() : '',
            'match_secretary_contactno' => $secretary ? $secretary->get_contactno() : '',
            'match_secretary_email'     => $secretary ? $secretary->get_email() : '',
            'website'                   => $host_team_dto->club->get_website(),
        ];
    }

    /**
     * Resolve the user's update permissions for the fixture detail view.
     *
     * @param Application_Fixture_Details_DTO $dto Fixture details data.
     *
     * @return array{user_can_update: bool, match_approval_mode: bool, user_type: mixed, user_team: mixed, match_update: mixed} Permissions.
     */
    private function resolve_detail_permissions( Application_Fixture_Details_DTO $dto ): array {
        $is_update_allowed = $dto->is_update_allowed ?? (object) [
            'user_can_update'     => false,
            'match_approval_mode' => false,
            'user_type'           => '',
        ];
        return [
            'user_can_update'     => (bool) $is_update_allowed->user_can_update,
            'match_approval_mode' => (bool) $is_update_allowed->match_approval_mode,
            'user_type'           => $is_update_allowed->user_type ?? '',
            'user_team'           => $is_update_allowed->user_team ?? '',
            'match_update'        => $is_update_allowed->match_update ?? false,
        ];
    }

    /**
     * Resolve the special match status for the fixture detail view.
     *
     * Checks walkover, shared, retired and abandoned in that order.
     *
     * @param object $fixture Fixture.
     *
     * @return string|null Match status, or null when none applies.
     */
    private function resolve_detail_match_status( object $fixture ): ?string {
        $form_value = $this->stored_form_value(
            $fixture->get_status(),
            $fixture->get_custom(),
            $this->winner_side( $fixture->get_winner_id(), $fixture->get_home_team(), $fixture->get_away_team() )
        );
        if ( null === $form_value && method_exists( $fixture, 'is_abandoned' ) && $fixture->is_abandoned() ) {
            return Fixture_Status::ABANDONED->to_form_value();
        }
        return $form_value;
    }

    /**
     * Build the team and captain details for each assigned fixture side.
     *
     * @param Application_Fixture_Details_DTO $dto Fixture details data.
     *
     * @return array<string, array{captain_name: mixed, team_name: string, contactno: mixed, contactemail: mixed}> Teams keyed by side.
     */
    private function build_teams( Application_Fixture_Details_DTO $dto ): array {
        $teams = [];
        foreach ( self::OPPONENTS as $opponent ) {
            $team_dto = $this->get_team_for( $dto, $opponent );
            if ( ! $team_dto ) {
                continue;
            }
            $teams[ $opponent ] = [
                'captain_name' => $this->get_dto_field_for( $dto, $opponent, 'captain_name' ),
                'team_name'    => $team_dto->team->get_name(),
                'contactno'    => $this->get_dto_field_for( $dto, $opponent, 'captain_contactno' ),
                'contactemail' => $this->get_dto_field_for( $dto, $opponent, 'captain_email' ),
            ];
        }
        return $teams;
    }

    /**
     * Get scoring rules for each rubber and set in the fixture.
     *
     * @param Application_Fixture_Details_DTO $dto Fixture details data.
     *
     * @return array Scoring information keyed by rubber number and set number.
     */
    private function get_match_scoring_info( Application_Fixture_Details_DTO $dto ): array {
        $scoring_info = [];
        $num_sets     = $dto->event ? $dto->event->get_num_sets() : 3;
        $scoring      = $dto->event->scoring ?? '';
        foreach ( $dto->rubbers as $rubber ) {
            $rubber_scoring = [];
            for ( $i = 1; $i <= $num_sets; $i++ ) {
                $set_type             = Set_Type_Rules::type( $scoring, $dto->fixture->final, $num_sets, $i, $rubber->rubber_number, $dto->event->num_rubbers, $dto->fixture->leg );
                $set_info             = Set_Type_Rules::info( $set_type );
                $rubber_scoring[ $i ] = [
                    'set_type'     => $set_type,
                    'max_win'      => $set_info->max_win,
                    'max_loss'     => $set_info->max_loss,
                    'min_win'      => $set_info->min_win,
                    'min_loss'     => $set_info->min_loss,
                    'tiebreak_set' => $set_info->tiebreak_set,
                ];
            }
            $scoring_info[ $rubber->rubber_number ] = $rubber_scoring;
        }
        return $scoring_info;
    }

    /**
     * Map rubber details into a normalised array for fixture display.
     *
     * @param object                          $rubber Rubber data containing players, scores, winner, and status flags.
     * @param Application_Fixture_Details_DTO $dto Fixture details used to resolve teams, competition, event, and season context.
     *
     * @return array Normalized rubber data including opponents, players, scores, winner status, and display metadata.
     */
    private function map_rubber( object $rubber, Application_Fixture_Details_DTO $dto ): array {
        $winner          = $this->determine_winner( $rubber, $dto );
        $rubber_type     = strtoupper( (string) ( $rubber->type ?? '' ) );
        $rubber_title    = strtoupper( (string) ( $rubber->title ?? ( $rubber_type . ( $rubber->rubber_number ?? '' ) ) ) );
        $rubber_prefixes = [ substr( $rubber_type, 0, 1 ), substr( $rubber_title, 0, 1 ) ];

        $mapped_opponents = [];
        foreach ( [ self::HOME, self::AWAY ] as $side ) {
            $mapped_opponents[ $side ] = $this->map_opponent( $rubber, $dto, $side, $winner, $rubber_type, $rubber_prefixes );
        }

        return [
            'id'         => $rubber->id,
            'number'     => $rubber->rubber_number,
            'type'       => $rubber->type,
            'status_key' => $this->stored_form_value( $rubber->status ?? null, $rubber->custom ?? null, $winner ),
            'title'      => $rubber->type . $rubber->rubber_number,
            'opponents'  => $mapped_opponents,
            'sets'       => $this->map_sets( $rubber, $dto ),
        ];
    }

    /**
     * Determine whether the home or away team won the rubber.
     *
     * @param object                          $rubber Rubber data containing a winner ID.
     * @param Application_Fixture_Details_DTO $dto Fixture details used to compare team IDs.
     *
     * @return string|null Home or away winner indicator, or null when no matching winner exists.
     */
    private function determine_winner( object $rubber, Application_Fixture_Details_DTO $dto ): ?string {
        $winner_id = $rubber->winner_id ?? null;
        if ( empty( $winner_id ) ) {
            return null;
        }

        $fixture = $dto->fixture;

        return $this->winner_side( $winner_id, $fixture->get_home_team(), $fixture->get_away_team() );
    }

    /**
     * Map one opponent side of a rubber to fixture display data.
     *
     * @param object                          $rubber Rubber data containing players keyed by side.
     * @param Application_Fixture_Details_DTO $dto Fixture details used to resolve team data.
     * @param string                          $side Opponent side identifier.
     * @param string|null                     $winner Winning side identifier, or null when undecided.
     * @param string                          $rubber_type Rubber type used to resolve opponent gender.
     * @param array<string, mixed>            $rubber_prefixes Rubber prefix metadata used when mapping players.
     *
     * @return array{team_id:mixed, team_name:mixed, players:array<int, mixed>, message:mixed, status_text:mixed, status_class:mixed, is_winner:bool, gender:mixed} Opponent display data.
     */
    private function map_opponent( object $rubber, Application_Fixture_Details_DTO $dto, string $side, ?string $winner, string $rubber_type, array $rubber_prefixes ): array {
        $players          = [];
        $opponent_players = $rubber->players[ $side ] ?? [];
        foreach ( $opponent_players as $player_key => $player_detail ) {
            $players[] = $this->map_player( $player_detail, $player_key, $opponent_players, count( $players ), $rubber_prefixes, $dto );
        }

        [ $status_text, $status_class, $message ] = $this->resolve_status( $rubber, $side, $winner );

        return [
            'team_id'      => self::HOME === $side ? $dto->fixture->get_home_team() : $dto->fixture->get_away_team(),
            'team_name'    => $this->resolve_team_name( $dto, $side ),
            'players'      => $players,
            'message'      => $message,
            'status_text'  => $status_text,
            'status_class' => $status_class,
            'is_winner'    => $winner === $side,
            'gender'       => $this->opponent_gender( $players, $rubber_type ),
        ];
    }

    /**
     * Map raw player details to a normalised fixture player array.
     *
     * @param array|object                    $player_detail Raw player detail data.
     * @param int|string                      $player_key Player key used to resolve the slot.
     * @param array                           $opponent_players Opponent player data used for slot resolution.
     * @param int                             $mapped_count Number of players already mapped.
     * @param array                           $rubber_prefixes Rubber prefixes used to infer a default gender.
     * @param Application_Fixture_Details_DTO $dto Fixture details used to build player URLs.
     *
     * @return array Normalized player data.
     */
    private function map_player( array|object $player_detail, int|string $player_key, array $opponent_players, int $mapped_count, array $rubber_prefixes, Application_Fixture_Details_DTO $dto ): array {
        $slot             = $this->resolve_slot( $player_detail, $player_key, $opponent_players, $mapped_count );
        $gender           = $this->player_value( $player_detail, 'gender' );
        $name             = $this->player_value( $player_detail, 'display_name' )
                            ?? ( is_array( $player_detail ) ? ( $player_detail['name'] ?? '' ) : '' );
        $is_system_record = ! empty( $this->player_value( $player_detail, 'system_record' ) );

        return [
            'id'               => $this->resolve_player_id( $player_detail ),
            'slot'             => $slot,
            'gender'           => ! empty( $gender ) ? $gender : $this->default_gender_for_slot( $rubber_prefixes, $slot ),
            'name'             => $name,
            'url'              => $is_system_record ? null : $this->build_player_url( $dto, $name ),
            'class'            => $this->player_value( $player_detail, 'class', '' ),
            'description'      => $this->player_value( $player_detail, 'description', '' ),
            'is_system_record' => $is_system_record,
        ];
    }

    /**
     * Get a player detail value by key.
     *
     * @param array|object $player_detail Player detail data.
     * @param string       $key Detail key to retrieve.
     * @param mixed        $default_value Value to return when the key is not present.
     *
     * @return mixed Player detail value, or the default value when missing.
     */
    private function player_value( array|object $player_detail, string $key, mixed $default_value = null ): mixed {
        return is_object( $player_detail ) ? ( $player_detail->$key ?? $default_value ) : ( $player_detail[ $key ] ?? $default_value );
    }

    /**
     * Resolve the player identifier used for selection.
     *
     * Prefers the player's registration ID to keep dropdown selection values consistent, falling back to the player ID when no registration ID is available.
     *
     * @param array|object $player_detail Player detail data.
     *
     * @return int|string Resolved player identifier.
     */
    private function resolve_player_id( array|object $player_detail ): int|string {
        // Use registration_id for dropdown selection consistency.
        $registration_id = $this->player_value( $player_detail, 'registration_id' );
        if ( ! empty( $registration_id ) ) {
            return (int) $registration_id;
        }
        $id = $this->player_value( $player_detail, 'id', 0 );
        return ! empty( $id ) ? (int) $id : $id;
    }

    /**
     * Resolve a player slot from player details, key, and opponent mapping state.
     *
     * @param array|object $player_detail Player detail data containing an optional player reference.
     * @param int|string   $player_key Player key used to infer the slot when no player reference exists.
     * @param array        $opponent_players Opponent player list used to disambiguate inferred slots.
     * @param int          $mapped_count Number of players already mapped.
     *
     * @return int Resolved player slot.
     */
    private function resolve_slot( array|object $player_detail, int|string $player_key, array $opponent_players, int $mapped_count ): int {
        $player_ref = $this->player_value( $player_detail, 'player_ref' );
        if ( ! empty( $player_ref ) ) {
            return (int) $player_ref;
        }
        return match ( (string) $player_key ) {
            '2'     => 2,
            '1'     => isset( $opponent_players[0] ) ? 2 : 1,
            '0'     => 1,
            default => $mapped_count + 1,
        };
    }

    /**
     * Determine the default gender for a player slot.
     *
     * For rubber prefixes containing "X", the second slot defaults to female and all other slots to male; prefixes "W" or "G" always default to female.
     *
     * @param array<int, string> $rubber_prefixes Rubber type prefixes used to infer gender.
     * @param int                $slot Player slot number.
     *
     * @return string Default gender code.
     */
    private function default_gender_for_slot( array $rubber_prefixes, int $slot ): string {
        if ( in_array( 'X', $rubber_prefixes, true ) ) {
            return 2 === $slot ? 'f' : 'm';
        }
        if ( array_intersect( [ 'W', 'G' ], $rubber_prefixes ) ) {
            return 'f';
        }
        return 'm';
    }

    /**
     * Determine the opponent gender from players or rubber type.
     *
     * Uses the first player's gender when available; otherwise infers female for rubber types starting with "W" or "G" and male for all others.
     *
     * @param array<int, array{gender: string}> $players Player records.
     * @param string                            $rubber_type Rubber type code.
     *
     * @return string Opponent gender code.
     */
    private function opponent_gender( array $players, string $rubber_type ): string {
        if ( ! empty( $players ) ) {
            return $players[0]['gender'];
        }
        // Determine gender from rubber type if no players present.
        return in_array( substr( $rubber_type, 0, 1 ), [ 'W', 'G' ], true ) ? 'f' : 'm';
    }

    /**
     * Build the player detail URL for a fixture.
     *
     * @param Application_Fixture_Details_DTO $dto Fixture details used to derive competition, event, and season segments.
     * @param string                          $name Player name to encode in the URL.
     *
     * @return string Player detail URL path.
     */
    private function build_player_url( Application_Fixture_Details_DTO $dto, string $name ): string {
        $event       = $dto->event ?? (object) [ 'name' => '' ];
        $competition = $dto->competition ?? (object) [ 'type' => 'league' ];
        return '/' . $competition->get_type() . 's/' . Seo_Slug::encode( $event->name ) . '/' . $dto->fixture->get_season() . '/player/' . Seo_Slug::encode( $name ) . '/';
    }

    /**
     * Resolve the rubber status tuple for a side.
     *
     * @param object      $rubber Rubber record containing winner and status flag fields.
     * @param string      $side Side identifier to evaluate.
     * @param string|null $winner Winning side identifier, or null when no winner is resolved.
     *
     * @return array{0:'W'|'L'|'T'|null,1:'winner'|'loser'|'tie'|null,2:string|null} Status code, status class, and optional flag message.
     */
    private const array STATUS_WIN   = [ 'W', 'winner' ];
    private const array STATUS_LOSS  = [ 'L', 'loser' ];
    private const array STATUS_TIE   = [ 'T', 'tie' ];
    private const array EMPTY_STATUS = [ null, null, null ];

    /**
     * Resolve the match status for a rubber side.
     *
     * @param object      $rubber Rubber data used to derive status flags.
     * @param string      $side Side identifier to compare against the winner.
     * @param string|null $winner Winning side identifier, or null when no winner is set.
     *
     * @return array Resolved status data.
     */
    private function resolve_status( object $rubber, string $side, ?string $winner ): array {
        if ( $this->is_tie( $rubber ) ) {
            $status = $this->build_status( $rubber, self::STATUS_TIE, [ 'is_walkover', 'is_invalid', 'is_shared', 'is_abandoned' ] );
        } elseif ( $winner === $side ) {
            $status = $this->build_status( $rubber, self::STATUS_WIN, [ 'is_abandoned' ] );
        } elseif ( $winner ) {
            $status = $this->build_status( $rubber, self::STATUS_LOSS, [ 'is_walkover', 'is_invalid', 'is_retired', 'is_abandoned' ] );
        }
        return $status ?? self::EMPTY_STATUS;
    }

    /**
     * Determine whether the rubber is marked as a tie.
     *
     * @param object $rubber Rubber data object.
     *
     * @return bool True if the rubber winner indicates a tie.
     */
    private function is_tie( object $rubber ): bool {
        $winner_id = $rubber->winner_id ?? null;
        return null !== $winner_id && self::TIE_WINNER_ID === (string) $winner_id;
    }

    /**
     * Build a status tuple with the first matching flag message.
     *
     * @param object                 $rubber Rubber object used to resolve flag messages.
     * @param array{0:mixed,1:mixed} $status Status tuple containing the code and CSS class.
     * @param array<array-key,mixed> $flags Flags used to determine the first status message.
     *
     * @return array{0:mixed,1:mixed,2:mixed} Status tuple containing the code, CSS class, and first flag message.
     */
    private function build_status( object $rubber, array $status, array $flags ): array {
        [ $code, $class ] = $status;
        return [ $code, $class, $this->first_flag_message( $rubber, $this->flags_with_labels( $flags ) ) ];
    }

    /**
     * Map status flags to their labels.
     *
     * @param array $flags Status flag identifiers.
     *
     * @return array Labels keyed by status flag identifier.
     */
    private function flags_with_labels( array $flags ): array {
        $labels = $this->status_flag_labels();
        $result = [];
        foreach ( $flags as $flag ) {
            $result[ $flag ] = $labels[ $flag ];
        }
        return $result;
    }

    /**
     * Return localised labels for status flags.
     *
     * @return array{is_walkover: string, is_invalid: string, is_retired: string, is_shared: string, is_abandoned: string} Status flag labels keyed by flag name.
     */
    private function status_flag_labels(): array {
        return [
            'is_walkover'  => __( 'Walkover', 'racketmanager' ),
            'is_invalid'   => __( 'Invalid player', 'racketmanager' ),
            'is_retired'   => __( 'Retired', 'racketmanager' ),
            'is_shared'    => __( 'Not played', 'racketmanager' ),
            'is_abandoned' => __( 'Abandoned', 'racketmanager' ),
        ];
    }

    /**
     * Return the translated message for the first enabled flag on a rubber.
     *
     * @param object               $rubber Rubber object containing flag properties.
     * @param array<string,string> $flag_messages Map of flag property names to message strings.
     *
     * @return string|null Translated flag message, or null when no matching flag is enabled.
     */
    private function first_flag_message( object $rubber, array $flag_messages ): ?string {
        return array_find( $flag_messages, fn( $message, $flag ) => ! empty( $rubber->$flag ) );
    }

    /**
     * Resolve the team name for a fixture side using fallback fixture title data.
     *
     * @param Application_Fixture_Details_DTO $dto Fixture details data.
     * @param string                          $side Fixture side to resolve.
     *
     * @return string Resolved team name or fallback fixture title.
     */
    private function resolve_team_name( Application_Fixture_Details_DTO $dto, string $side ): string {
        $team = $this->get_team_for( $dto, $side );
        if ( $team ) {
            return $team->team->get_name();
        }
        $key = 'prev_' . $side . '_fixture_title';
        return $dto->$key ?? $dto->enriched_data[ $key ] ?? '';
    }

    /**
     * Get the team details for a fixture side.
     *
     * @param Application_Fixture_Details_DTO $dto Fixture details data.
     * @param string                          $side Fixture side (home or away).
     *
     * @return object|null Team details for the side, or null when no team is assigned.
     */
    private function get_team_for( Application_Fixture_Details_DTO $dto, string $side ): ?object {
        return self::HOME === $side ? ( $dto->home_team ?? null ) : ( $dto->away_team ?? null );
    }

    /**
     * Get a side-prefixed field value from the fixture details.
     *
     * Reads the property named "{side}_{field}" (for example home_captain_name).
     *
     * @param Application_Fixture_Details_DTO $dto Fixture details data.
     * @param string                          $side Fixture side (home or away).
     * @param string                          $field Field name without the side prefix.
     *
     * @return mixed Field value, or null when the property is not set.
     */
    private function get_dto_field_for( Application_Fixture_Details_DTO $dto, string $side, string $field ): mixed {
        $key = ( self::HOME === $side ? self::HOME : self::AWAY ) . '_' . $field;
        return $dto->$key ?? null;
    }

    /**
     * Map rubber set scores into indexed set result data.
     *
     * Returns empty set placeholders based on the fixture format when no scored sets are available.
     *
     * @param object                          $rubber Rubber data containing optional set scores.
     * @param Application_Fixture_Details_DTO $dto Fixture details used to resolve the expected number of sets.
     *
     * @return array<int, array{home: mixed, away: mixed, tiebreak: mixed, home_won: bool, away_won: bool}> Mapped set result data.
     */
    private function map_sets( object $rubber, Application_Fixture_Details_DTO $dto ): array {
        $sets       = [];
        $set_number = 1;
        foreach ( $rubber->sets ?? [] as $set_score ) {
            [ $home_games, $away_games, $tiebreak ] = $this->extract_set_values( $set_score );
            if ( empty( $home_games ) && empty( $away_games ) ) {
                continue;
            }
            $sets[ $set_number++ ] = [
                'home'     => $home_games,
                'away'     => $away_games,
                'tiebreak' => $tiebreak,
                'home_won' => (int) $home_games > (int) $away_games,
                'away_won' => (int) $away_games > (int) $home_games,
            ];
        }
        return ! empty( $sets ) ? $sets : $this->empty_sets( $this->resolve_num_sets( $dto ) );
    }

    /**
     * Extract home, away, and tiebreak values from a set score.
     *
     * @param mixed $set_score Raw set score value or array representation.
     *
     * @return array{0:mixed, 1:mixed, 2:mixed} Home games, away games, and tiebreak value.
     * @throws ValueError If the set score cannot be converted by Set_Score::from().
     */
    private function extract_set_values( mixed $set_score ): array {
        $score = Set_Score::from( $set_score );
        if ( $score instanceof Set_Score ) {
            return [ $score->get_home_games(), $score->get_away_games(), $score->get_home_tiebreak() ?? $score->get_away_tiebreak() ?? '' ];
        }
        if ( is_array( $set_score ) ) {
            return [ $set_score['player1'] ?? '', $set_score['player2'] ?? '', $set_score['tiebreak'] ?? '' ];
        }
        return [ null, null, null ];
    }

    /**
     * Resolve the number of sets for a fixture.
     *
     * Uses the event-specific set count when available and falls back to three sets.
     *
     * @param Application_Fixture_Details_DTO $dto Fixture details containing the optional event.
     *
     * @return int Number of sets for the fixture.
     */
    private function resolve_num_sets( Application_Fixture_Details_DTO $dto ): int {
        if ( ! $dto->event ) {
            return 3;
        }
        if ( method_exists( $dto->event, 'get_num_sets' ) ) {
            return $dto->event->get_num_sets();
        }
        return $dto->event->num_sets ?? 3;
    }

    /**
     * Create empty match set score entries.
     *
     * @param int $num_sets Number of sets to create.
     *
     * @return array<int, array{home: string, away: string, tiebreak: string, home_won: bool, away_won: bool}> Empty set score data keyed by set number.
     */
    private function empty_sets( int $num_sets ): array {
        return array_fill(
            1,
            $num_sets - 1 + 1,
            [
                'home'     => '',
                'away'     => '',
                'tiebreak' => '',
                'home_won' => false,
                'away_won' => false,
            ]
        );
    }
}
