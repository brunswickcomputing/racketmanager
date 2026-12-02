<?php
declare( strict_types=1 );

namespace Racketmanager\Presentation\Presenters;

use LogicException;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Final_Round_Lookup;
use Racketmanager\Exceptions\Template_Not_Found_Exception;
use Racketmanager\Application\Fixture\DTOs\Fixture_Date_Update_Read_Model;
use Racketmanager\Application\Fixture\DTOs\Fixture_Detail_Read_Model;
use Racketmanager\Application\Fixture\DTOs\Fixture_Details_DTO as Application_Fixture_Details_DTO;
use Racketmanager\Application\Fixture\DTOs\Fixture_Header_Read_Model;
use Racketmanager\Application\Fixture\DTOs\Fixture_Result_Read_Model;
use Racketmanager\Application\Fixture\DTOs\Fixture_Status_Read_Model;
use Racketmanager\Application\Fixture\DTOs\Fixture_Switch_Teams_Read_Model;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Date_Update_Request;
use Racketmanager\Domain\DTO\Fixture\Fixture_Details_DTO;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Result_Update_Request;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Status_Update_Request;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Switch_Teams_Request;
use Racketmanager\Domain\DTO\Fixture\Fixture_Update_Response;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Option_Request;
use Racketmanager\Domain\Enums\Fixture\Fixture_Update_Status;
use Racketmanager\Domain\Enums\Fixture_Reset_Status;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Scoring\Set_Score;
use Racketmanager\Domain\Match\Set_Type_Rules;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Presentation\View_Models\Team_Match_Row_View_Model;
use Racketmanager\Services\Fixture\Fixture_Link_Service;
use Racketmanager\Application\Common\Match_Status_Lookup;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use stdClass;

use function __;
use function is_object;
use function is_string;
use function mysql2date;

/**
 * Presents fixture data and prepares fixture-related view models and option lists.
 */
readonly class Fixture_Presenter {

    /**
     * Initialise the fixture block with required services.
     *
     * @param Fixture_Link_Service          $link_service Fixture link service.
     * @param Option_Gateway_Interface      $option_gateway Option gateway.
     * @param View_Renderer_Interface       $view_renderer View renderer.
     * @param Team_Match_Row_Presenter|null $team_match_row_presenter Team match row presenter.
     *
     * @return void
     */
    public function __construct(
        private Fixture_Link_Service $link_service,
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
        $status_dtls = $this->get_status_details( (string) $request->match_status, (int) $fixture->get_home_team(), (int) $fixture->get_away_team() );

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
        return match ( true ) {
            $match->is_walkover() => 'home' === $match->get_walkover() ? 'walkover_player1' : 'walkover_player2',
            $match->is_retired() => 'home' === $match->get_retired() ? 'retired_player1' : 'retired_player2',
            $match->is_shared() => 'share',
            default => null,
        };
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
     */
    public function present_last_5_tooltip( mixed $match, ?string $home_team_title = null, ?string $away_team_title = null ): string {
        if ( empty( $match ) ) {
            return '';
        }

        if ( is_object( $match ) && isset( $match->tooltip_title ) && '' !== (string) $match->tooltip_title ) {
            return (string) $match->tooltip_title;
        }
        if ( is_array( $match ) && isset( $match['tooltip_title'] ) && '' !== (string) $match['tooltip_title'] ) {
            return (string) $match['tooltip_title'];
        }

        $home_title = $home_team_title ?? '';
        $away_title = $away_team_title ?? '';
        if ( ( null === $home_team_title || null === $away_team_title ) && is_object( $match ) && method_exists( $match, 'get_teams' ) ) {
            $teams      = $match instanceof Fixture ? $match->get_teams( __( 'Bye', 'racketmanager' ), __( 'Unknown', 'racketmanager' ) ) : $match->get_teams();
            $home       = $teams['home'] ?? null;
            $away       = $teams['away'] ?? null;
            $home_title = $home_team_title ?? ( is_object( $home ) ? ( $home->title ?? $home->name ?? '' ) : ( $home['title'] ?? $home['name'] ?? '' ) );
            $away_title = $away_team_title ?? ( is_object( $away ) ? ( $away->title ?? $away->name ?? '' ) : ( $away['title'] ?? $away['name'] ?? '' ) );
        } elseif ( is_object( $match ) && isset( $match->teams ) && is_array( $match->teams ) ) {
            $home       = $match->teams['home'] ?? null;
            $away       = $match->teams['away'] ?? null;
            $home_title = is_object( $home ) ? ( $home->title ?? $home->name ?? '' ) : ( $home['title'] ?? $home['name'] ?? '' );
            $away_title = is_object( $away ) ? ( $away->title ?? $away->name ?? '' ) : ( $away['title'] ?? $away['name'] ?? '' );
        } elseif ( is_array( $match ) && isset( $match['teams'] ) && is_array( $match['teams'] ) ) {
            $home       = $match['teams']['home'] ?? null;
            $away       = $match['teams']['away'] ?? null;
            $home_title = is_object( $home ) ? ( $home->title ?? $home->name ?? '' ) : ( $home['title'] ?? $home['name'] ?? '' );
            $away_title = is_object( $away ) ? ( $away->title ?? $away->name ?? '' ) : ( $away['title'] ?? $away['name'] ?? '' );
        }

        if ( '' === $home_title && is_object( $match ) && isset( $match->home_team_name ) ) {
            $home_title = (string) $match->home_team_name;
        }
        if ( '' === $away_title && is_object( $match ) && isset( $match->away_team_name ) ) {
            $away_title = (string) $match->away_team_name;
        }

        $date_format = $this->get_date_format();
        $raw_date    = is_object( $match ) && method_exists( $match, 'get_date' ) ? $match->get_date() : ( is_object( $match ) ? ( $match->date ?? null ) : ( $match['date'] ?? null ) );
        if ( ! empty( $raw_date ) && ! str_starts_with( (string) $raw_date, '0000-00-00' ) ) {
            $formatted_date = (string) mysql2date( $date_format, (string) $raw_date );
        } else {
            $formatted_date = is_object( $match ) && isset( $match->match_date ) ? (string) $match->match_date : 'N/A';
        }

        $home_points = is_object( $match ) && method_exists( $match, 'get_home_points' ) ? $match->get_home_points() : ( is_object( $match ) ? ( $match->home_points ?? null ) : ( $match['home_points'] ?? null ) );
        $away_points = is_object( $match ) && method_exists( $match, 'get_away_points' ) ? $match->get_away_points() : ( is_object( $match ) ? ( $match->away_points ?? null ) : ( $match['away_points'] ?? null ) );

        $title = is_object( $match ) && method_exists( $match, 'get_fixture_title' ) ? $match->get_fixture_title() : ( is_object( $match ) ? ( $match->title ?? $match->fixture_title ?? null ) : ( $match['title'] ?? null ) );

        $is_pending = ( null === $home_points || '' === (string) $home_points ) && ( null === $away_points || '' === (string) $away_points );
        if ( is_object( $match ) && method_exists( $match, 'is_pending' ) ) {
            $is_pending = $match->is_pending();
        }

        if ( $is_pending || ( empty( $home_points ) && empty( $away_points ) && empty( $match->winner_id ?? null ) ) ) {
            return 'Next Match: ' . $home_title . ' - ' . $away_title . ' [' . $formatted_date . ']';
        }

        if ( ! empty( $title ) ) {
            return stripslashes( (string) $title ) . ' [' . $formatted_date . ']';
        }

        $score = sprintf( '%g - %g', (float) ( $home_points ?? 0 ), (float) ( $away_points ?? 0 ) );
        return $score . ' - ' . $home_title . ' - ' . $away_title . ' [' . $formatted_date . ']';
    }

    /**
     * Present a team match row view model.
     *
     * @param mixed $match Match data to present.
     * @param array $options Presentation options.
     *
     * @return Team_Match_Row_View_Model Presented team match row view model.
     * @throws LogicException When a Team_Match_Row_Presenter is not available.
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
     *
     * @return array Fixture option view variables.
     */
    public function map_to_fixture_option_vars(
        Fixture_Details_DTO $dto,
        Fixture_Option_Request $request,
        string $title,
        string $button,
        string $action
    ): array {
        $match           = $dto->fixture;
        $date_input_type = 'date';
        $date_input      = '';
        if ( $match ) {
            $raw_date      = $match->get_date();
            $start_time    = $match->get_start_time();
            $is_valid_date = ! empty( $raw_date ) && ! str_starts_with( $raw_date, '0000-00-00' );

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
            'vm'              => $this->present_team_match_row(
                $dto,
                [
                    'show_header'       => true,
                    'allow_user_update' => false,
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
            if ( ! empty( $raw_date ) && ! str_starts_with( $raw_date, '0000-00-00' ) ) {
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

        $allow_schedule_match     = false;
        $allow_switch_match       = false;
        $allow_amend_score        = false;
        $allow_reset_match_result = false;
        $show_menu                = false;

        if ( $fixture->is_pending() ) {
            if ( ! $edit_mode && $is_update_allowed->user_can_update ) {
                $allow_amend_score = true;
                $show_menu         = true;
                if ( ( 'admin' === $is_update_allowed->user_type || 'matchsecretary' === $is_update_allowed->user_type || 'captain' === $is_update_allowed->user_type ) && ( 'admin' === $is_update_allowed->user_type || 'both' === $is_update_allowed->user_team || 'home' === $is_update_allowed->user_team ) ) {
                    $allow_schedule_match = true;
                }
                if ( ( 'admin' === $is_update_allowed->user_type || ( 'matchsecretary' === $is_update_allowed->user_type && ( 'both' === $is_update_allowed->user_team || 'home' === $is_update_allowed->user_team ) ) ) && ( ! empty( $event->get_season_by_name( $fixture->get_season() )['home_away'] ) ) ) {
                    $allow_switch_match = true;
                }
            }
        } elseif ( ! $edit_mode ) {
            if ( 'admin' === $is_update_allowed->user_type ) {
                $allow_amend_score = true;
                $show_menu         = true;
            } elseif ( 'P' === $fixture->get_confirmed() ) {
                if ( $is_update_allowed->user_can_update && ! $is_update_allowed->match_approval_mode ) {
                    $allow_amend_score = true;
                    $show_menu         = true;
                }
            }
        } elseif ( 'admin' === $is_update_allowed->user_type ) {
            $allow_reset_match_result = true;
            $show_menu                = true;
        }

        $status_message     = null;
        $status_description = null;
        if ( ! empty( $fixture->get_status() ) ) {
            $status_message = Match_Status_Lookup::label( (int) $fixture->get_status() );
            if ( 1 === (int) $fixture->get_status() ) {
                $team_ref_alt = $fixture->get_walkover();
                if ( $team_ref_alt ) {
                    $team_ref = 'home' === $team_ref_alt ? 'away' : 'home';
                    $team     = 'home' === $team_ref ? $home_team_dto : $away_team_dto;
                    if ( $team ) {
                        $status_description = $status_message . ' - ' . $team->team->get_name() . ' ' . __( 'did not show', 'racketmanager' );
                    }
                }
            } elseif ( 5 === (int) $fixture->get_status() && ! empty( $fixture->get_date_original() ) ) {
                $status_description = __( 'Match rescheduled from', 'racketmanager' ) . ' ' . mysql2date( 'j F Y H:i', $fixture->get_date_original() );
            }
        }

        $home_name = $home_team_dto ? $home_team_dto->team->get_name() : ( $dto->prev_home_fixture_title ?? $dto->enriched_data['prev_home_fixture_title'] ?? '' );
        $away_name = $away_team_dto ? $away_team_dto->team->get_name() : ( $dto->prev_away_fixture_title ?? $dto->enriched_data['prev_away_fixture_title'] ?? '' );

        $comp_type = 'league';
        if ( $competition instanceof Competition ) {
            $comp_type = $competition->get_type();
        } elseif ( is_object( $competition ) && method_exists( $competition, 'get_type' ) ) {
            $comp_type = $competition->get_type();
        } elseif ( is_object( $competition ) && isset( $competition->type ) ) {
            $comp_type = ( method_exists( $competition->type, 'value' ) ? $competition->type->value : (string) $competition->type );
        }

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
            original_date_formatted: $fixture->get_date_original() ? (string) mysql2date( 'j F Y H:i', $fixture->get_date_original() ) : null,
            home_team_name: $home_name,
            home_team_url: '/' . $comp_type . '/' . Seo_Slug::encode( $league->title ?? '' ) . '/' . $fixture->get_season() . '/team/' . Seo_Slug::encode( $home_name ) . '/',
            home_team_withdrawn: $home_team_dto->is_withdrawn ?? false,
            away_team_name: $away_name,
            away_team_url: '/' . $comp_type . '/' . Seo_Slug::encode( $league->title ?? '' ) . '/' . $fixture->get_season() . '/team/' . Seo_Slug::encode( $away_name ) . '/',
            away_team_withdrawn: $away_team_dto->is_withdrawn ?? false,
            is_pending: $fixture->is_pending(),
            score_class: $fixture->is_pending() ? 'is-not-played' : '',
            home_points: sprintf( '%g', $fixture->get_home_points() ),
            away_points: sprintf( '%g', $fixture->get_away_points() ),
            match_time: $match_time,
            status_message: $status_message,
            status_description: $status_description,
            show_menu: $is_shortcode ? ( is_user_logged_in() && $show_menu ) : $show_menu,
            allow_amend_score: $allow_amend_score,
            allow_schedule_match: $allow_schedule_match,
            allow_switch_match: $allow_switch_match,
            allow_reset_match_result: $allow_reset_match_result,
            amend_score_label: $fixture->is_pending() ? __( 'Enter result', 'racketmanager' ) : __( 'Adjust team score', 'racketmanager' ),
            match_link: $link,
            rubbers_score: isset( $fixture->get_custom()['stats']['rubbers'] ) ? $fixture->get_custom()['stats']['rubbers']['home'] . ' - ' . $fixture->get_custom()['stats']['rubbers']['away'] : '0 - 0',
            sets_score: isset( $fixture->get_custom()['stats']['sets'] ) ? $fixture->get_custom()['stats']['sets']['home'] . ' - ' . $fixture->get_custom()['stats']['sets']['away'] : '0 - 0',
            games_score: isset( $fixture->get_custom()['stats']['games'] ) ? $fixture->get_custom()['stats']['games']['home'] . ' - ' . $fixture->get_custom()['stats']['games']['away'] : '0 - 0',
            edit_mode: $edit_mode,
            user_can_update: (bool) ( $is_update_allowed->user_can_update ?? false ),
            match_approval_mode: (bool) ( $is_update_allowed->match_approval_mode ?? false ),
            is_shortcode: $is_shortcode,
            show_home_away_labels: empty( $fixture->get_host() ),
            start_time_display: '00:00' === $start_time ? '' : (string) $start_time,
            pencil_icon_url: RACKETMANAGER_URL . 'assets/icons/bootstrap-icons.svg#pencil-fill',
            plus_icon_url: RACKETMANAGER_URL . 'assets/icons/bootstrap-icons.svg#plus-lg'
        );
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
        $fixture       = $dto->fixture;
        $home_team_dto = $dto->home_team ?? null;
        $away_team_dto = $dto->away_team ?? null;

        $rubbers = [];

        foreach ( $dto->rubbers as $rubber ) {
            $rubbers[] = $this->map_rubber( $rubber, $dto );
        }

        $comments = $fixture->get_comments();

        $approvals = [];
        $opponents = [ 'home', 'away' ];
        foreach ( $opponents as $opponent ) {
            $team                   = 'home' === $opponent ? $home_team_dto : $away_team_dto;
            $approver_name          = 'home' === $opponent ? $dto->home_approver_name : $dto->away_approver_name;
            $approvals[ $opponent ] = [
                'team_name'     => $team ? $team->team->get_name() : '',
                'approver_name' => $approver_name,
                'comment'       => $comments[ $opponent ] ?? null,
            ];
        }

        $location      = null;
        $host_key      = empty( $fixture->get_host() ) ? 'home' : $fixture->get_host();
        $host_team_dto = 'home' === $host_key ? $home_team_dto : $away_team_dto;

        if ( $host_team_dto && $host_team_dto->club ) {
            $location = [
                'club_name'                 => $host_team_dto->club->get_name(),
                'address'                   => $host_team_dto->club->get_address(),
                'match_secretary_name'      => $host_team_dto->match_secretary ? $host_team_dto->match_secretary->get_fullname() : '',
                'match_secretary_contactno' => $host_team_dto->match_secretary ? $host_team_dto->match_secretary->get_contactno() : '',
                'match_secretary_email'     => $host_team_dto->match_secretary ? $host_team_dto->match_secretary->get_email() : '',
                'website'                   => $host_team_dto->club->get_website(),
            ];
        }

        $is_update_allowed = $dto->is_update_allowed ?? (object) [
            'user_can_update'     => false,
            'match_approval_mode' => false,
            'user_type'           => '',
        ];

        $match_status = null;
        if ( ! empty( $fixture->get_walkover() ) ) {
            $match_status = 'home' === $fixture->get_walkover() ? 'walkover_player1' : 'walkover_player2';
        } elseif ( ! empty( $fixture->get_shared() ) ) {
            $match_status = 'share';
        } elseif ( ! empty( $fixture->get_retired() ) ) {
            $match_status = 'home' === $fixture->get_retired() ? 'retired_player1' : 'retired_player2';
        } elseif ( method_exists( $fixture, 'is_abandoned' ) && $fixture->is_abandoned() ) {
            $match_status = 'abandoned';
        }

        $teams = [];
        foreach ( $opponents as $opponent ) {
            $team_dto = 'home' === $opponent ? $home_team_dto : $away_team_dto;
            if ( $team_dto ) {
                $captain_name = 'home' === $opponent ? $dto->home_captain_name : $dto->away_captain_name;
                $contactno    = 'home' === $opponent ? $dto->home_captain_contactno : $dto->away_captain_contactno;
                $contactemail = 'home' === $opponent ? $dto->home_captain_email : $dto->away_captain_email;

                $teams[ $opponent ] = [
                    'captain_name' => $captain_name,
                    'team_name'    => $team_dto->team->get_name(),
                    'contactno'    => $contactno,
                    'contactemail' => $contactemail,
                ];
            }
        }

        return new Fixture_Detail_Read_Model(
            rubbers: $rubbers,
            approvals: $approvals,
            general_comments: $comments['result'] ?? null,
            is_standalone: $is_standalone,
            location: $location,
            teams: $teams,
            show_print_button: ! $is_editing && ! $fixture->get_winner_id(),
            show_edit_button: ! $is_editing && $is_update_allowed->user_can_update,
            match_id: (int) $fixture->get_id(),
            edit_url: $dto->link ? $dto->link . 'result/' : '',
            is_editing: $is_editing,
            club_players: $dto->club_players,
            match_status: $match_status,
            permissions: [
                'user_can_update'     => (bool) $is_update_allowed->user_can_update,
                'match_approval_mode' => (bool) $is_update_allowed->match_approval_mode,
                'user_type'           => $is_update_allowed->user_type ?? '',
                'user_team'           => $is_update_allowed->user_team ?? '',
                'match_update'        => $is_update_allowed->match_update ?? false,
            ],
            num_sets: $dto->event ? $dto->event->get_num_sets() : 3,
            scoring_info: $this->get_match_scoring_info( $dto )
        );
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
        $home_team_dto = $dto->home_team ?? null;
        $away_team_dto = $dto->away_team ?? null;
        $event         = $dto->event ?? (object) [ 'name' => '' ];
        $competition   = $dto->competition ?? (object) [ 'type' => 'league' ];

        $winner = null;
        if ( ! empty( $rubber->winner_id ) ) {
            if ( $rubber->winner_id === $dto->fixture->get_home_team() ) {
                $winner = 'home';
            } elseif ( $rubber->winner_id === $dto->fixture->get_away_team() ) {
                $winner = 'away';
            }
        }

        $opponents        = [ 'home', 'away' ];
        $mapped_opponents = [];
        $rubber_type      = strtoupper( (string) ( $rubber->type ?? '' ) );
        $rubber_title     = strtoupper( (string) ( $rubber->title ?? ( $rubber_type . ( $rubber->rubber_number ?? '' ) ) ) );

        foreach ( $opponents as $opponent ) {
            $team             = 'home' === $opponent ? $home_team_dto : $away_team_dto;
            $players          = [];
            $opponent_players = $rubber->players[ $opponent ] ?? [];
            foreach ( $opponent_players as $player_key => $player_detail ) {
                $is_obj = is_object( $player_detail );
                $p_id   = $is_obj ? ( $player_detail->id ?? 0 ) : ( $player_detail['id'] ?? 0 );
                // Use registration_id for dropdown selection consistency.
                $reg_id = $is_obj ? ( $player_detail->registration_id ?? null ) : ( $player_detail['registration_id'] ?? null );
                if ( ! empty( $reg_id ) ) {
                    $p_id = (int) $reg_id;
                } elseif ( ! empty( $p_id ) ) {
                    $p_id = (int) $p_id;
                }

                $slot_num = count( $players ) + 1;
                $pref     = $is_obj ? ( $player_detail->player_ref ?? null ) : ( $player_detail['player_ref'] ?? null );
                if ( ! empty( $pref ) ) {
                    $slot_num = (int) $pref;
                } elseif ( 2 === $player_key || '2' === $player_key ) {
                    $slot_num = 2;
                } elseif ( 1 === $player_key || '1' === $player_key ) {
                    $slot_num = isset( $opponent_players[0] ) ? 2 : 1;
                } elseif ( 0 === $player_key || '0' === $player_key ) {
                    $slot_num = 1;
                }

                $default_gender = 'm';
                if ( str_starts_with( $rubber_type, 'X' ) || str_starts_with( $rubber_title, 'X' ) ) {
                    $default_gender = ( 2 === $slot_num ) ? 'f' : 'm';
                } elseif ( str_starts_with( $rubber_type, 'W' ) || str_starts_with( $rubber_type, 'G' ) || str_starts_with( $rubber_title, 'W' ) || str_starts_with( $rubber_title, 'G' ) ) {
                    $default_gender = 'f';
                } elseif ( str_starts_with( $rubber_type, 'M' ) || str_starts_with( $rubber_type, 'B' ) || str_starts_with( $rubber_title, 'M' ) || str_starts_with( $rubber_title, 'B' ) ) {
                    $default_gender = 'm';
                }

                $p_gender  = $is_obj ? ( $player_detail->gender ?? null ) : ( $player_detail['gender'] ?? null );
                $p_name    = $is_obj ? ( $player_detail->display_name ?? '' ) : ( $player_detail['display_name'] ?? ( $player_detail['name'] ?? '' ) );
                $p_sys_rec = $is_obj ? ( ! empty( $player_detail->system_record ) ) : ( ! empty( $player_detail['system_record'] ) );
                $p_class   = $is_obj ? ( $player_detail->class ?? '' ) : ( $player_detail['class'] ?? '' );
                $p_desc    = $is_obj ? ( $player_detail->description ?? '' ) : ( $player_detail['description'] ?? '' );

                $players[] = [
                    'id'               => $p_id,
                    'slot'             => $slot_num,
                    'gender'           => ! empty( $p_gender ) ? $p_gender : $default_gender,
                    'name'             => $p_name,
                    'url'              => empty( $p_sys_rec ) ? '/' . $competition->get_type() . 's/' . Seo_Slug::encode( $event->name ) . '/' . $dto->fixture->get_season() . '/player/' . Seo_Slug::encode( $p_name ) . '/' : null,
                    'class'            => $p_class,
                    'description'      => $p_desc,
                    'is_system_record' => $p_sys_rec,
                ];
            }

            $gender_short = 'm';
            if ( ! empty( $players ) ) {
                $gender_short = $players[0]['gender'];
            } else {
                // Determine gender from rubber type if no players present.
                $type_char = substr( $rubber_type, 0, 1 );
                if ( in_array( $type_char, [ 'W', 'G' ], true ) ) {
                    $gender_short = 'f';
                }
            }

            $message      = null;
            $status_text  = null;
            $status_class = null;

            if ( $winner === $opponent ) {
                $status_text  = 'W';
                $status_class = 'winner';
                if ( ! empty( $rubber->is_abandoned ) ) {
                    $message = __( 'Abandoned', 'racketmanager' );
                }
            } elseif ( $winner ) {
                $status_text  = 'L';
                $status_class = 'loser';
                if ( ! empty( $rubber->is_walkover ) ) {
                    $message = __( 'Walkover', 'racketmanager' );
                } elseif ( ! empty( $rubber->is_invalid ) ) {
                    $message = __( 'Invalid player', 'racketmanager' );
                } elseif ( ! empty( $rubber->is_retired ) ) {
                    $message = __( 'Retired', 'racketmanager' );
                } elseif ( ! empty( $rubber->is_abandoned ) ) {
                    $message = __( 'Abandoned', 'racketmanager' );
                }
            } elseif ( ! empty( $rubber->winner_id ) && '-1' == $rubber->winner_id ) {
                $status_text  = 'T';
                $status_class = 'tie';
                if ( ! empty( $rubber->is_walkover ) ) {
                    $message = __( 'Walkover', 'racketmanager' );
                } elseif ( ! empty( $rubber->is_invalid ) ) {
                    $message = __( 'Invalid player', 'racketmanager' );
                } elseif ( ! empty( $rubber->is_shared ) ) {
                    $message = __( 'Not played', 'racketmanager' );
                } elseif ( ! empty( $rubber->is_abandoned ) ) {
                    $message = __( 'Abandoned', 'racketmanager' );
                }
            }

            if ( $team ) {
                $team_name = $team->team->get_name();
            } elseif ( 'home' === $opponent ) {
                    $team_name = $dto->prev_home_fixture_title ?? $dto->enriched_data['prev_home_fixture_title'] ?? '';
            } else {
                $team_name = $dto->prev_away_fixture_title ?? $dto->enriched_data['prev_away_fixture_title'] ?? '';
            }

            $mapped_opponents[ $opponent ] = [
                'team_id'      => 'home' === $opponent ? $dto->fixture->get_home_team() : $dto->fixture->get_away_team(),
                'team_name'    => $team_name,
                'players'      => $players,
                'message'      => $message,
                'status_text'  => $status_text,
                'status_class' => $status_class,
                'is_winner'    => $winner === $opponent,
                'gender'       => $gender_short,
            ];
        }

        $sets = [];
        if ( ! empty( $rubber->sets ) ) {
            $s_count = 1;
            foreach ( $rubber->sets as $set_score ) {
                $p1 = null;
                $p2 = null;
                $tb = null;
                $score = Set_Score::from( $set_score );
                if ( $score instanceof Set_Score ) {
                    $p1 = $score->get_home_games();
                    $p2 = $score->get_away_games();
                    $tb = $score->get_home_tiebreak() ?? $score->get_away_tiebreak() ?? '';
                } elseif ( is_array( $set_score ) ) {
                    $p1 = $set_score['player1'] ?? '';
                    $p2 = $set_score['player2'] ?? '';
                    $tb = $set_score['tiebreak'] ?? '';
                }

                if ( ! empty( $p1 ) || ! empty( $p2 ) ) {
                    $sets[ $s_count ] = [
                        'home'     => $p1,
                        'away'     => $p2,
                        'tiebreak' => $tb,
                        'home_won' => (int) $p1 > (int) $p2,
                        'away_won' => (int) $p2 > (int) $p1,
                    ];
                    ++$s_count;
                }
            }
        }

        $num_sets = 3;
        if ( $dto->event ) {
            if ( method_exists( $dto->event, 'get_num_sets' ) ) {
                $num_sets = $dto->event->get_num_sets();
            } elseif ( isset( $dto->event->num_sets ) ) {
                $num_sets = $dto->event->num_sets;
            }
        }
        if ( empty( $sets ) ) {
            for ( $i = 1; $i <= $num_sets; $i++ ) {
                $sets[ $i ] = [
                    'home'     => '',
                    'away'     => '',
                    'tiebreak' => '',
                    'home_won' => false,
                    'away_won' => false,
                ];
            }
        }

        return [
            'id'         => $rubber->id,
            'number'     => $rubber->rubber_number,
            'type'       => $rubber->type,
            'status_key' => $rubber->status ?? null,
            'title'      => $rubber->type . $rubber->rubber_number,
            'opponents'  => $mapped_opponents,
            'sets'       => $sets,
        ];
    }
}
