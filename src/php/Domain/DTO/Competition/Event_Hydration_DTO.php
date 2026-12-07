<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\DTO\Competition;

use InvalidArgumentException;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Shared\Serialized_Column;

/**
 * Data Transfer Object for hydrating an Event entity from raw data.
 *
 * Note: Fields $matches, $stages, $rounds, $champion, $runner_up, $parent_league, $draw,
 * and $status represent in-memory domain and test state; they are not persisted to the database.
 */
readonly class Event_Hydration_DTO {
    /**
     * Constructor.
     *
     * @param int|null     $id             Event ID.
     * @param string       $name           Event name.
     * @param string       $type           Event type.
     * @param int|null     $num_sets       Number of sets.
     * @param int|null     $num_rubbers    Number of rubbers.
     * @param int|null     $competition_id Competition ID.
     * @param array        $settings       Event settings.
     * @param array|string $seasons        Seasons data.
     * @param array        $matches        In-memory event matches (not persisted).
     * @param array        $stages         In-memory event stages (not persisted).
     * @param array        $rounds         In-memory event rounds (not persisted).
     * @param int|null     $champion       In-memory champion player/team ID (not persisted).
     * @param int|null     $runner_up      In-memory runner-up player/team ID (not persisted).
     * @param League|null  $parent_league  In-memory parent league entity (not persisted).
     *                                     Only accepts a League instance; scalar IDs are explicitly ignored
     *                                     and must not be passed here (league IDs belong in $primary_league or settings).
     * @param string|null  $draw           In-memory draw data (not persisted).
     * @param string       $status         In-memory event status (not persisted).
     * @param int|null     $primary_league Primary league ID.
     * @throws InvalidArgumentException    When ID or competition ID is invalid.
     */
    public function __construct(
        public ?int $id = null,
        public string $name = '',
        public string $type = '',
        public ?int $num_sets = null,
        public ?int $num_rubbers = null,
        public ?int $competition_id = null,
        public array $settings = [],
        public array|string $seasons = [],
        public array $matches = [],
        public array $stages = [],
        public array $rounds = [],
        public ?int $champion = null,
        public ?int $runner_up = null,
        public ?League $parent_league = null,
        public ?string $draw = null,
        public string $status = '',
        public ?int $primary_league = null
    ) {
        if ( null !== $this->id && $this->id < 0 ) {
            throw new InvalidArgumentException( 'Event id must be non-negative.' );
        }
        if ( null !== $this->competition_id && $this->competition_id <= 0 ) {
            throw new InvalidArgumentException( 'Event competition_id must be a positive integer.' );
        }
    }

    /**
     * Create from a database row or generic object.
     *
     * @param object $data Row data.
     * @return self
     */
    public static function from_object( object $data ): self {
        return new self(
            id: self::nullable_int( $data->id ?? null ),
            name: self::scalar_string( $data->name ?? ( $data->title ?? '' ) ),
            type: self::scalar_string( $data->type ?? ( $data->event_type ?? '' ) ),
            num_sets: self::nullable_int( $data->num_sets ?? null ),
            num_rubbers: self::nullable_int( $data->num_rubbers ?? null ),
            competition_id: self::positive_int( $data->competition_id ?? null ),
            settings: self::decode_serialized_array( $data->settings ?? [] ),
            seasons: self::decode_serialized_seasons( $data->seasons ?? [] ),
            matches: self::array( $data->matches ?? null ),
            stages: self::array( $data->stages ?? null ),
            rounds: self::array( $data->rounds ?? null ),
            champion: self::nullable_int( $data->champion ?? null ),
            runner_up: self::nullable_int( $data->runner_up ?? null ),
            parent_league: self::parent_league( $data->parent_league ?? null ),
            draw: self::nullable_string( $data->draw ?? null ),
            status: self::scalar_string( $data->status ?? '' ),
            primary_league: self::nullable_int( $data->primary_league ?? null )
        );
    }

    /**
     * Create from an associative array.
     *
     * @param array $data Row data.
     * @return self
     */
    public static function from_array( array $data ): self {
        return self::from_object( (object) $data );
    }

    /**
     * Decodes a string, array, or object into an array.
     *
     * @param mixed $value Value to decode.
     * @return array
     */
    private static function decode_serialized_array( mixed $value ): array {
        if ( is_string( $value ) ) {
            $decoded = Serialized_Column::decode_json_first( $value );
            return is_array( $decoded ) ? $decoded : [];
        }
        return is_array( $value ) ? $value : [];
    }

    /**
     * Decodes seasons data, decoding serialized/JSON strings if possible, otherwise retaining the raw value.
     *
     * @param mixed $value Seasons value.
     * @return array|string
     */
    private static function decode_serialized_seasons( mixed $value ): array|string {
        if ( is_string( $value ) ) {
            $decoded = Serialized_Column::decode_json_first( $value );
            if ( is_array( $decoded ) ) {
                return $decoded;
            }
            return $value;
        }
        return is_array( $value ) ? $value : [];
    }

    /**
     * Converts a numeric value to an integer, or returns null.
     *
     * @param mixed $value Value to convert.
     * @return int|null
     */
    private static function nullable_int( mixed $value ): ?int {
        return is_numeric( $value ) ? (int) $value : null;
    }

    /**
     * Converts a numeric value to a positive integer, or returns null.
     *
     * @param mixed $value Value to convert.
     * @return int|null
     */
    private static function positive_int( mixed $value ): ?int {
        return is_numeric( $value ) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * Converts a scalar value to a string, or returns a default string.
     *
     * @param mixed  $value Value to convert.
     * @param string $default_value Default value.
     *
     * @return string
     */
    private static function scalar_string( mixed $value, string $default_value = '' ): string {
        return is_scalar( $value ) ? (string) $value : $default_value;
    }

    /**
     * Converts a scalar value to a string, or returns null.
     *
     * @param mixed $value Value to convert.
     * @return string|null
     */
    private static function nullable_string( mixed $value ): ?string {
        return is_scalar( $value ) ? (string) $value : null;
    }

    /**
     * Validates that a value is an array, or returns an empty array.
     *
     * @param mixed $value Value to validate.
     * @return array
     */
    private static function array( mixed $value ): array {
        return is_array( $value ) ? $value : [];
    }

    /**
     * Validates that a value is a League instance, or returns null.
     *
     * In-memory parent league association is object-only. Scalar league IDs (integers, numeric strings)
     * are explicitly ignored and do not populate parent_league (they must not be conflated with primary_league).
     *
     * @param mixed $value Value to validate.
     * @return League|null
     */
    private static function parent_league( mixed $value ): ?League {
        return $value instanceof League ? $value : null;
    }
}
