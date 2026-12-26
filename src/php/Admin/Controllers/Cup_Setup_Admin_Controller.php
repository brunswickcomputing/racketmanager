<?php
declare( strict_types=1 );
/**
 * Cup Setup Admin Controller
 *
 * Handles display and actions for cup competition round setup view.
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Exception;
use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Setup_Page_View_Model;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Season\Exceptions\Season_Not_Found_Exception;
use Racketmanager\Application\Admin\Ports\Cup_Setup_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Domain\Shared\Date_Util;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Throwable;

/**
 * Cup Setup Admin Controller.
 */
final readonly class Cup_Setup_Admin_Controller {

    private const string CAPABILITY = 'edit_matches';

    private const int DEFAULT_ROUND_LENGTH = 7;

    /**
     * Construct.
     *
     * @param Competition_Lookup_Interface          $competition_lookup Competition lookup.
     * @param Action_Guard_Interface                $action_guard Action guard.
     * @param Cup_Setup_Action_Dispatcher_Interface $cup_setup_dispatcher Cup setup dispatcher.
     */
    public function __construct(
        private Competition_Lookup_Interface $competition_lookup,
        private Action_Guard_Interface $action_guard,
        private Cup_Setup_Action_Dispatcher_Interface $cup_setup_dispatcher,
    ) {
    }

    /**
     * Builds setup page response data for a competition season.
     *
     * Asserts the required capability, delegates CUP POST actions to the POST handler, and derives default match dates from season and competition final-round settings when no match dates are configured.
     *
     * @param array<string, mixed> $query Current request query parameters containing the competition and season identifiers.
     * @param array<string, mixed> $post Submitted POST data used to detect and process CUP actions.
     *
     * @return array{view_model: Setup_Page_View_Model}|array{
     *     redirect: string,
     *     message: string,
     *     message_type: string,
     *     flash_data: mixed
     * } Setup page view model data for GET requests, or redirect and flash message data for handled POST requests.
     *
     * @throws Season_Not_Found_Exception | Throwable If the season is missing, invalid, or cannot be found for the competition.
     */
    public function setup_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( self::CAPABILITY );
        if ( $this->is_cup_action( $post ) ) {
            return $this->handle_post_request( $query, $post );
        }
        $season      = $this->int_param( array( array( $query, 'season' ) ) );
        $competition = $this->resolve_competition( $this->int_param( array( array( $query, 'competition_id' ) ) ) );
        $season_data = $this->get_season_data( $competition, $season );
        $match_dates = $season_data['match_dates'] ?? array();
        if ( empty( $match_dates ) ) {
            $match_dates = $this->calculate_default_match_dates( $competition, $season_data );
        }
        return array(
            'view_model' => new Setup_Page_View_Model(
                competition: $competition,
                season: (string) $season,
                current_season: $season_data,
                event: null,
                league: null,
                match_count: 0,
                match_dates: $match_dates,
            ),
        );
    }

    /**
     * Retrieves season data from a competition by season name.
     *
     * @param object   $competition Competition object used to look up the season.
     * @param int|null $season Season value to resolve.
     *
     * @return array Season data for the requested season.
     * @throws Season_Not_Found_Exception If the season is missing or no matching season data is found.
     */
    private function get_season_data( object $competition, ?int $season ): array {
        if ( ! $season ) {
            throw new Season_Not_Found_Exception( __( 'Season is required', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $season_data = $competition->get_season_by_name( (string) $season );
        if ( ! $season_data ) {
            throw new Season_Not_Found_Exception( __( 'Season not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        return $season_data;
    }

    /**
     * Calculates default match dates for each competition final round.
     *
     * The calculation works backward from the season end date, optionally honouring fixed match dates and the configured round length.
     *
     * @param object                                                                   $competition Competition object containing finals and settings data.
     * @param array{date_start?: string, date_end?: string, round_length?: int|string} $season_data Season date and round-length data.
     *
     * @return array<int, string> Match dates keyed by zero-based round index.
     * @throws Exception If last-round date resolution or date amendment fails.
     */
    private function calculate_default_match_dates( object $competition, array $season_data ): array {
        $season_end   = (string) ( $season_data['date_end'] ?? '' );
        $round_length = (int) ( $season_data['round_length'] ?? self::DEFAULT_ROUND_LENGTH );
        $fixed_dates  = ! empty( $competition->settings['fixed_match_dates'] );
        $match_dates  = array();
        $match_date   = null;
        $position     = 0;
        foreach ( $competition->finals ?? array() as $final ) {
            $round_index = $final['round'] - 1;
            if ( 0 === $position ) {
                $match_date = $season_end;
            } elseif ( 1 === $position ) {
                $match_date = $fixed_dates
                    ? Date_Util::amend_date( $this->get_last_round_date( $season_end ), $round_length, '-' )
                    : Date_Util::amend_date( $season_end, self::DEFAULT_ROUND_LENGTH );
            } elseif ( 0 === $round_index && $fixed_dates ) {
                $match_date = $season_data['date_start'] ?? '';
            } else {
                $match_date = Date_Util::amend_date( (string) $match_date, $round_length, '-' );
            }
            $match_dates[ $round_index ] = $match_date;
            ++$position;
        }
        return $match_dates;
    }

    /**
     * Gets the date of the final round for the season end week.
     *
     * @param string $season_end Season end date to use as the reference date.
     *
     * @return string Final round date adjusted to the start of the season end week.
     */
    private function get_last_round_date( string $season_end ): string {
        $date_end   = date_create( $season_end );
        $day_adjust = ( $date_end ? (int) date_format( $date_end, 'N' ) : 1 ) - 1;
        return Date_Util::amend_date( $season_end, $day_adjust, '-' );
    }

    /**
     * Determine whether the submitted data represents a cup action.
     *
     * @param array<string, mixed> $post Submitted post data.
     *
     * @return bool True when the post data contains a cup action or rank value.
     */
    private function is_cup_action( array $post ): bool {
        return isset( $post['action'] ) || isset( $post['rank'] );
    }

    /**
     * Handles a setup POST request and returns redirect and flash message data.
     *
     * Converts invalid status failures into an error result, merges dispatcher-provided query parameters into the setup redirect URL, and maps the message type to the legacy admin format.
     *
     * @param array<string, mixed> $query Current request query parameters used to build the redirect URL.
     * @param array<string, mixed> $post Submitted POST data to dispatch.
     *
     * @return array{
     *     redirect: string,
     *     message: string,
     *     message_type: string,
     *     flash_data: mixed
     * } Redirect and message payload for the admin response.
     *
     * @throws Throwable If the dispatcher, redirect URL builder, or message mapper throws an exception other than Invalid_Status_Exception.
     */
    private function handle_post_request( array $query, array $post ): array {
        try {
            $result = $this->cup_setup_dispatcher->handle( $query, $post );
        } catch ( Invalid_Status_Exception $e ) {
            $result = new Action_Result_DTO( $e->getMessage(), Admin_Message_Type::ERROR );
        }

        $extra_args = array(
            'view' => 'setup',
        );
        if ( null !== $result->tab_override && '' !== $result->tab_override ) {
            $extra_args['tab'] = $result->tab_override;
        }
        $extra_args = array_merge( $extra_args, $result->query_params );
        $redirect   = Admin_Redirect_Url_Builder::cup_screen( $query, $extra_args );

        return array(
            'redirect'     => $redirect,
            'message'      => $result->message,
            'message_type' => Admin_Message_Mapper::to_legacy( $result->message_type ),
            'flash_data'   => $result->flash_data,
        );
    }

    /**
     * Resolves a competition by its identifier.
     *
     * @param int|null $competition_id Competition ID to resolve.
     *
     * @return object Resolved competition.
     * @throws Competition_Not_Found_Exception If the competition ID is null or no matching competition is found.
     */
    private function resolve_competition( ?int $competition_id ): object {
        $competition = $competition_id ? $this->competition_lookup->get_by_id( $competition_id ) : null;
        if ( ! $competition ) {
            throw new Competition_Not_Found_Exception( esc_html__( 'Competition not found', 'racketmanager' ) );
        }
        return $competition;
    }

    /**
     * Returns the first available integer parameter from the provided sources.
     *
     * @param array<int, array{0: array, 1: int|string}> $sources Ordered source and key pairs to inspect.
     *
     * @return int|null First matching value cast to an integer, or null when no value exists.
     */
    private function int_param( array $sources ): ?int {
        foreach ( $sources as [ $source, $key ] ) {
            if ( isset( $source[ $key ] ) ) {
                return intval( $source[ $key ] );
            }
        }
        return null;
    }
}
