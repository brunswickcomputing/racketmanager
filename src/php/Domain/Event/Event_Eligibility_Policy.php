<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Event;

/**
 * Pure domain policy to verify player eligibility for a tournament event.
 */
final class Event_Eligibility_Policy {
    /**
     * Check whether a player is eligible to enter an event.
     *
     * @param object $player              Player object with gender and year_of_birth.
     * @param object $event               Event object with type, age_limit, and age_offset.
     * @param int    $tournament_end_year Year the tournament ends.
     *
     * @return Event_Eligibility_Result
     */
    public static function check( object $player, object $event, int $tournament_end_year ): Event_Eligibility_Result {
        $gender     = (string) self::get_property( $player, 'gender', 'get_gender', '' );
        $event_type = (string) self::get_property( $event, 'type', 'get_type', '' );

        if ( ! self::is_gender_eligible( $gender, $event_type ) ) {
            return new Event_Eligibility_Result( false, Event_Eligibility_Result::REASON_GENDER_INVALID );
        }

        $age_limit = self::get_property( $event, 'age_limit', 'get_age_limit' );
        if ( empty( $age_limit ) || 'open' === $age_limit ) {
            return new Event_Eligibility_Result( true, '' );
        }

        return self::check_age_eligibility( $player, $gender, (int) $age_limit, $event, $tournament_end_year );
    }

    /**
     * Determines whether the specified gender is eligible for the given event type.
     *
     * @param string $gender Participant gender code.
     * @param string $event_type Event type code to evaluate.
     *
     * @return bool True if the gender is eligible for the event type, false otherwise.
     */
    private static function is_gender_eligible( string $gender, string $event_type ): bool {
        return match ( $gender ) {
            'M'     => ! str_starts_with( $event_type, 'W' ) && ! str_starts_with( $event_type, 'G' ),
            'F'     => ! str_starts_with( $event_type, 'M' ) && ! str_starts_with( $event_type, 'B' ),
            default => false,
        };
    }

    /**
     * Checks whether a player satisfies the age eligibility requirements for an event.
     *
     * @param object $player Player object containing the year of birth.
     * @param string $gender Player gender used by the age validator.
     * @param int    $age_limit Age limit to validate against.
     * @param object $event Event object that may provide an age offset.
     * @param int    $tournament_end_year Tournament end year used to calculate the player's age.
     *
     * @return Event_Eligibility_Result Eligibility result indicating whether the player is age eligible and, if not, the reason.
     */
    private static function check_age_eligibility(
        object $player,
        string $gender,
        int $age_limit,
        object $event,
        int $tournament_end_year
    ): Event_Eligibility_Result {
        if ( $tournament_end_year <= 0 ) {
            return new Event_Eligibility_Result( false, Event_Eligibility_Result::REASON_MISSING_TOURNAMENT_YEAR );
        }

        $yob = (int) self::get_property( $player, 'year_of_birth', 'get_year_of_birth', 0 );
        if ( empty( $yob ) ) {
            return new Event_Eligibility_Result( false, Event_Eligibility_Result::REASON_NO_AGE_SPECIFIED );
        }

        $player_age = $tournament_end_year - $yob;
        $age_offset = (int) self::get_property( $event, 'age_offset', 'get_age_offset', 0 );
        $offset     = ! empty( $age_offset ) ? $age_offset : null;

        $age_check = Age_Validator::check( $player_age, $age_limit, $gender, $offset );
        if ( ! $age_check->valid ) {
            $reason = match ( $age_check->reason ) {
                Age_Validator::REASON_LESS_THAN_LIMIT => Event_Eligibility_Result::REASON_TOO_YOUNG,
                Age_Validator::REASON_GREATER_THAN_LIMIT => Event_Eligibility_Result::REASON_TOO_OLD,
                default => Event_Eligibility_Result::REASON_NO_AGE_SPECIFIED,
            };

            $result = new Event_Eligibility_Result( false, $reason );
        }

        return $result ?? new Event_Eligibility_Result( true, '' );
    }

    /**
     * Retrieves a property value from an object, falling back to a getter method or default value.
     *
     * @param object $target_object Object to read from.
     * @param string $property Property name to check.
     * @param string $getter Getter method name to call if the property is not set.
     * @param mixed  $default_value Default value to return if neither the property nor getter is available.
     *
     * @return mixed Property value, getter return value, or default value.
     */
    private static function get_property( object $target_object, string $property, string $getter, mixed $default_value = null ): mixed {
        if ( isset( $target_object->$property ) ) {
            return $target_object->$property;
        }

        if ( method_exists( $target_object, $getter ) ) {
            return $target_object->$getter();
        }

        return $default_value;
    }
}
