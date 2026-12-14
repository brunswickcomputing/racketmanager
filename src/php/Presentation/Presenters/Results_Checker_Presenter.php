<?php
declare( strict_types=1 );

namespace Racketmanager\Presentation\Presenters;

use Racketmanager\Domain\Enums\Results_Checker_Status;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Presentation\View_Models\Results_Checker_View_Model;
use Racketmanager\Application\Result\DTO\Results_Checker_Row;

/**
 * Presenter for Results Checker
 */
readonly class Results_Checker_Presenter {

    /**
     * Map a collection of rows
     *
     * @param Results_Checker_Row[] $rows Read models.
     * @param string                $current_filter Current filter.
     *
     * @return Results_Checker_View_Model[]
     */
    public function present_collection( array $rows, string $current_filter ): array {
        return array_map( fn( Results_Checker_Row $row ) => $this->present( $row, $current_filter ), $rows );
    }

    /**
     * Map a results checker row to View Model
     *
     * @param Results_Checker_Row $row Read model.
     * @param string              $current_filter Current filter.
     *
     * @return Results_Checker_View_Model
     */
    public function present( Results_Checker_Row $row, string $current_filter ): Results_Checker_View_Model {
        $checker = $row->checker;
        $player  = $row->player;
        $team    = $row->team;

        return new Results_Checker_View_Model( id: $checker->id, formatted_date: $this->get_formatted_date( $row->match_date ?? '' ), match_link: $row->match_link, match_title: $row->match_title, team_title: $team->title ?? '', player_link: $this->get_player_link( $player->display_name ?? '', $team->club->shortcode ?? '' ), player_name: $player->display_name ?? '', description: $checker->description ?? '', status_desc: $this->get_status_description( $checker->status ), tooltip: $this->get_tooltip( $checker->updated_user, $checker->updated_date ), show_status: 'outstanding' !== $current_filter );
    }

    /**
     * Format match date
     *
     * @param string|null $raw_date Raw date.
     *
     * @return string
     */
    private function get_formatted_date( ?string $raw_date ): string {
        if ( empty( $raw_date ) ) {
            return '';
        }

        return ( function_exists( 'mysql2date' ) ) ? mysql2date( 'Y-m-d', $raw_date ) : $raw_date;
    }

    /**
     * Get player link
     *
     * @param string $player_name Player name.
     * @param string $shortcode Club shortcode.
     *
     * @return string
     */
    private function get_player_link( string $player_name, string $shortcode ): string {
        if ( empty( $player_name ) || empty( $shortcode ) ) {
            return '';
        }

        return $this->format_player_link( $player_name, $shortcode );
    }

    /**
     * Format player link
     *
     * @param string $player_name Player name.
     * @param string $shortcode Club shortcode.
     *
     * @return string
     */
    private function format_player_link( string $player_name, string $shortcode ): string {
        return '/clubs/' . Seo_Slug::encode( $shortcode ) . '/players/' . Seo_Slug::encode( $player_name ) . '/';
    }

    /**
     * Get status description
     *
     * @param int|null $status Status code.
     *
     * @return string
     */
    private function get_status_description( ?int $status ): string {
        return match ( $status ) {
            Results_Checker_Status::APPROVED->value => __( 'Approved', 'racketmanager' ),
            Results_Checker_Status::HANDLED->value => __( 'Handled', 'racketmanager' ),
            default => '',
        };
    }

    /**
     * Get tooltip
     *
     * @param int|null    $updated_user User ID.
     * @param string|null $updated_date Updated date.
     *
     * @return string
     */
    private function get_tooltip( ?int $updated_user, ?string $updated_date ): string {
        $updated_user_name = '';
        if ( $updated_user ) {
            $user              = get_userdata( $updated_user );
            $updated_user_name = $user->display_name ?? '';
        }

        $on_text = function_exists( '__' ) ? __( 'on', 'racketmanager' ) : 'on';

        return sprintf( '%s %s %s', $updated_user_name, $on_text, $updated_date ?? '' );
    }
}
