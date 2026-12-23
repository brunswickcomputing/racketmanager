<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Fixture;

use Racketmanager\Domain\Enums\Fixture_Status;

/**
 * Pure domain policy governing player eligibility and selection invariants within a fixture's rubbers.
 */
final class Player_Selection_Policy {
    /**
     * Whether player selection is required for the given result status.
     *
     * @param Fixture_Result_Status $status Typed result status.
     *
     * @return bool
     */
    public static function requires_players( Fixture_Result_Status $status ): bool {
        return ! in_array( $status->status, [ Fixture_Status::SHARED, Fixture_Status::WITHDRAWN, Fixture_Status::CANCELLED ], true );
    }

    /**
     * Check whether a player reference is non-empty and valid.
     *
     * @param mixed $player_ref Player identifier or string ref.
     *
     * @return bool
     */
    public static function is_valid_player_ref( mixed $player_ref ): bool {
        return ! empty( $player_ref ) && 'NaN' !== (string) $player_ref;
    }

    /**
     * Check whether player selection meets invariants given previous appearance.
     *
     * @param bool $is_already_selected Whether player has already played in the match/type.
     * @param bool $is_playoff          Whether this is a playoff rubber.
     * @param bool $is_reverse_rubber   Whether this is a reverse rubber.
     *
     * @return Player_Selection_Result
     */
    public static function check_eligibility(
        bool $is_already_selected,
        bool $is_playoff,
        bool $is_reverse_rubber
    ): Player_Selection_Result {
        if ( ! $is_already_selected ) {
            if ( $is_playoff ) {
                $result = Player_Selection_Result::invalid( Player_Selection_Result::REASON_PLAYOFF_MUST_HAVE_PLAYED );
            }
            if ( $is_reverse_rubber ) {
                $result = Player_Selection_Result::invalid( Player_Selection_Result::REASON_REVERSE_RUBBER_MUST_HAVE_PLAYED );
            }
            return $result ?? Player_Selection_Result::valid();
        }

        if ( ! $is_playoff && ! $is_reverse_rubber ) {
            return Player_Selection_Result::invalid( Player_Selection_Result::REASON_ALREADY_SELECTED );
        }

        return Player_Selection_Result::valid();
    }
}
