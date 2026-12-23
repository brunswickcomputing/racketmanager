<?php
declare( strict_types=1 );
/**
 * Fixture_Result_Request_Factory API: builds fixture result request DTOs from raw request data
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Infrastructure/Wordpress/Request
 */

namespace Racketmanager\Infrastructure\Wordpress\Request\Fixture;

use Racketmanager\Application\Fixture\DTO\Fixture_Result_Update_Request;
use Racketmanager\Application\Fixture\DTO\Team_Result_Confirmation_Request;
use Racketmanager\Application\Fixture\DTO\Team_Result_Update_Request;
use Racketmanager\Domain\Fixture\Fixture_Result_Status;

/**
 * Parses and sanitises raw fixture result request data into Application DTOs.
 */
final class Fixture_Result_Request_Factory {

    /**
     * Build a single fixture result update request.
     *
     * @param array $post Raw request data.
     */
    public static function fixture_result_update( array $post ): Fixture_Result_Update_Request {
        return new Fixture_Result_Update_Request(
            fixture_id: isset( $post['current_match_id'] ) ? (int) $post['current_match_id'] : 0,
            sets: $post['sets'] ?? null,
            match_status: isset( $post['match_status'] ) ? sanitize_text_field( wp_unslash( $post['match_status'] ) ) : null,
            confirmed: isset( $post['confirmed'] ) ? sanitize_text_field( wp_unslash( $post['confirmed'] ) ) : null,
            match_result_status: isset( $post['match_status'] ) ? Fixture_Result_Status::from_form_value( sanitize_text_field( wp_unslash( $post['match_status'] ) ) ) : null
        );
    }

    /**
     * Build a team result update request.
     *
     * @param array $post Raw request data.
     */
    public static function team_result_update( array $post ): Team_Result_Update_Request {
        return new Team_Result_Update_Request(
            match_id: isset( $post['current_match_id'] ) ? (int) $post['current_match_id'] : 0,
            match_status: isset( $post['new_match_status'] ) ? sanitize_text_field( wp_unslash( $post['new_match_status'] ) ) : null,
            match_result_status: isset( $post['new_match_status'] ) ? Fixture_Result_Status::from_form_value( sanitize_text_field( wp_unslash( $post['new_match_status'] ) ) ) : null,
            rubber_statuses: $post['match_status'] ?? null,
            match_comments: isset( $post['matchComments'] ) ? [ $post['matchComments'] ] : null,
            rubber_ids: $post['id'] ?? null,
            rubber_types: $post['type'] ?? null,
            players: $post['players'] ?? array(),
            sets: $post['sets'] ?? array()
        );
    }

    /**
     * Build a team result confirmation request.
     *
     * @param array $post Raw request data.
     */
    public static function team_result_confirmation( array $post ): Team_Result_Confirmation_Request {
        return new Team_Result_Confirmation_Request(
            match_id: isset( $post['current_match_id'] ) ? (int) $post['current_match_id'] : 0,
            result_confirm: isset( $post['resultConfirm'] ) ? sanitize_text_field( wp_unslash( $post['resultConfirm'] ) ) : null,
            confirm_comments: isset( $post['resultConfirmComments'] ) ? sanitize_text_field( wp_unslash( $post['resultConfirmComments'] ) ) : '',
            result_home: isset( $post['result_home'] ) ? true : null,
            result_away: isset( $post['result_away'] ) ? true : null
        );
    }
}
