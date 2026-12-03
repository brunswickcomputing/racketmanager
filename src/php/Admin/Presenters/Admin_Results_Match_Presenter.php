<?php
/**
 * Admin results match presenter
 *
 * @package RacketManager
 * @subpackage Admin/Presenters
 */

declare( strict_types=1 );

namespace Racketmanager\Admin\Presenters;

use Exception;
use Racketmanager\Admin\View_Models\Admin_Results_Match_View_Model;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\DTO\Admin\Results\Admin_Results_Match_DTO;
use Throwable;

/**
 * Presents match-like objects as admin results match view models.
 *
 * Resolves league data, formats dates, builds match and result links, and prepares display values for admin results rows.
 */
final class Admin_Results_Match_Presenter {
    /** @var array<int, ?League> */
    private array $league_cache = array();

    /**
     * Initialises the service with date presentation and league repository dependencies.
     *
     * @param Admin_Date_Presenter        $date_presenter Handles formatting and presentation of administrative dates.
     * @param League_Repository_Interface $league_repository Provides access to league data storage and retrieval.
     *
     * @return void
     */
    public function __construct(
        private readonly Admin_Date_Presenter $date_presenter,
        private readonly League_Repository_Interface $league_repository,
    ) {
    }

    /**
     * Presents a collection of match objects as rows.
     *
     * @param array  $matches Collection of potential match objects to present.
     * @param string $referrer Referrer value to pass to each presented match.
     * @param bool   $include_result_path Whether to include the result path when presenting each match.
     * @param string $default_tooltip Default tooltip value to use when presenting each match.
     * @param mixed  $result_pending Pending result value to pass when presenting each match.
     *
     * @return array Presented rows for each valid match object.
     * @throws Throwable Not thrown directly by this method.
     */
    public function present_collection( array $matches, string $referrer, bool $include_result_path = true, string $default_tooltip = '', mixed $result_pending = null ): array {
        $rows = array();
        foreach ( $matches as $match ) {
            if ( ! is_object( $match ) ) {
                continue;
            }
            $rows[] = $this->present( $match, $referrer, $include_result_path, $default_tooltip, $result_pending );
        }

        return $rows;
    }

    /**
     * Presents a match object as an admin results match view model.
     *
     * @param object $match Match DTO or raw object used to build the view model.
     * @param string $referrer Referrer value to append to generated links.
     * @param bool   $include_result_path Whether to append the result path to the result link.
     * @param string $default_tooltip Default tooltip text to use when match-specific tooltip data is unavailable.
     * @param mixed  $result_pending Value used to determine or display pending result tooltip information.
     *
     * @return Admin_Results_Match_View_Model The populated admin results match view model.
     * @throws Throwable Not thrown directly by this method.
     */
    public function present( object $match, string $referrer, bool $include_result_path = true, string $default_tooltip = '', mixed $result_pending = null ): Admin_Results_Match_View_Model {
        $dto = $match instanceof Admin_Results_Match_DTO
            ? $match
            : Admin_Results_Match_DTO::from_match( $match, $result_pending );

        $league      = $this->resolve_league( $dto );
        $league_name = ( null !== $dto->league_name && '' !== $dto->league_name )
            ? $dto->league_name
            : $this->league_name( $league );

        $league_id = $dto->league_id ?? $league?->get_id();

        return new Admin_Results_Match_View_Model(
            league_id: (int) ( $league_id ?? 0 ),
            league_name: $league_name,
            formatted_date: $this->date_presenter->format_date( $dto->date, 'Y-m-d' ),
            match_title: $dto->match_title,
            match_link: $this->build_link( $dto->link, $referrer, false ),
            result_link: $this->build_link( $dto->link, $referrer, $include_result_path ),
            confirmed_display: $dto->confirmed_display,
            score: $dto->score,
            tooltip: $this->tooltip( $dto, $default_tooltip, $result_pending ),
        );
    }

    /**
     * Resolves the league entity associated with the given match DTO.
     *
     * @param Admin_Results_Match_DTO $dto Match DTO that may contain a league entity or a league identifier.
     *
     * @return League|null The resolved league entity, or null when no league can be found.
     * @throws Exception If the league repository throws an exception while looking up the league by ID.
     */
    private function resolve_league( Admin_Results_Match_DTO $dto ): ?League {
        if ( $dto->league instanceof League ) {
            return $dto->league;
        }

        $league_id = $dto->league_id ?? 0;
        if ( $league_id > 0 ) {
            if ( ! array_key_exists( $league_id, $this->league_cache ) ) {
                $this->league_cache[ $league_id ] = $this->league_repository->find_by_id( $league_id );
            }
            return $this->league_cache[ $league_id ];
        }

        return null;
    }

    /**
     * Retrieves the league name from a League entity.
     *
     * @param ?League $league League entity to read the name from, or null.
     *
     * @return string The resolved league name, or an empty string when unavailable.
     */
    private function league_name( ?League $league ): string {
        return $league?->get_name() ?? '';
    }

    /**
     * Builds a link with an optional result path and referrer query parameter.
     *
     * @param string $link Base link to modify.
     * @param string $referrer Referrer value to append as a query parameter.
     * @param bool   $include_result_path Whether to append the result path to the link.
     *
     * @return string The generated link, or an empty string when the provided link is empty.
     * @throws Throwable Not thrown directly by this method.
     */
    private function build_link( string $link, string $referrer, bool $include_result_path ): string {
        if ( '' === $link ) {
            return '';
        }

        $url = $include_result_path ? rtrim( $link, '/' ) . '/result/' : $link;
        if ( function_exists( 'add_query_arg' ) ) {
            return add_query_arg( 'referrer', $referrer, $url );
        }

        $separator = str_contains( $url, '?' ) ? '&' : '?';

        return $url . $separator . 'referrer=' . rawurlencode( $referrer );
    }

    /**
     * Builds the tooltip text for a match result based on overdue status.
     *
     * @param Admin_Results_Match_DTO $dto Match DTO containing result overdue date and overdue time data.
     * @param string                  $default_tooltip Default tooltip text to return when no overdue result applies.
     * @param mixed                   $result_pending Value indicating whether the match result is pending.
     *
     * @return string Tooltip text for the match result status.
     * @throws Exception If date creation fails due to an invalid date/time value.
     */
    private function tooltip( Admin_Results_Match_DTO $dto, string $default_tooltip, mixed $result_pending ): string {
        $tooltip = $default_tooltip;
        if ( empty( $result_pending ) ) {
            return $tooltip;
        }

        $overdue_date = $dto->result_overdue_date;
        if ( empty( $overdue_date ) ) {
            return $tooltip;
        }

        $now          = date_create();
        $date_overdue = date_create( (string) $overdue_date );
        if ( $now && $date_overdue && $date_overdue < $now ) {
            $overdue_time = $dto->overdue_time ?? 0.0;
            /* translators: %d: days overdue */
            $tooltip = sprintf( __( 'Result overdue by %d days', 'racketmanager' ), (int) ceil( (float) $overdue_time ) );
        }

        return $tooltip;
    }
}
