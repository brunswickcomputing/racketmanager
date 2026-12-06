<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\DTO\Competition;

/**
 * Class to represent event configuration data transfer object.
 */
readonly class Event_Config_DTO {

    /**
     * Event_Config_DTO constructor.
     *
     * @param string|null          $name Event name.
     * @param string|null          $type Event type.
     * @param string|null          $age_limit Age limit.
     * @param string|null          $age_offset Age offset.
     * @param string|null          $scoring Scoring system.
     * @param int|null             $num_sets Number of sets.
     * @param int|null             $num_rubbers Number of rubbers.
     * @param int|string|bool|null $reverse_rubbers Reverse rubbers flag.
     * @param array|null           $match_days_allowed Match days allowed.
     * @param int|string|null      $offset Offset.
     * @param int|null             $primary_league Primary league ID.
     */
    public function __construct(
        public ?string $name = null,
        public ?string $type = null,
        public ?string $age_limit = null,
        public ?string $age_offset = null,
        public ?string $scoring = null,
        public ?int $num_sets = null,
        public ?int $num_rubbers = null,
        public int|string|bool|null $reverse_rubbers = null,
        public ?array $match_days_allowed = null,
        public int|string|null $offset = null,
        public ?int $primary_league = null,
    ) {}

    /**
     * Create from object or array.
     *
     * @param object|array $data Data.
     * @return self
     */
    public static function from( object|array $data ): self {
        if ( $data instanceof self ) {
            return $data;
        }

        if ( is_array( $data ) ) {
            $data = (object) $data;
        }

        return new self(
            name: isset( $data->name ) ? (string) $data->name : null,
            type: isset( $data->type ) ? (string) $data->type : null,
            age_limit: isset( $data->age_limit ) ? (string) $data->age_limit : null,
            age_offset: isset( $data->age_offset ) ? (string) $data->age_offset : null,
            scoring: isset( $data->scoring ) ? (string) $data->scoring : null,
            num_sets: isset( $data->num_sets ) ? (int) $data->num_sets : null,
            num_rubbers: isset( $data->num_rubbers ) ? (int) $data->num_rubbers : null,
            reverse_rubbers: $data->reverse_rubbers ?? null,
            match_days_allowed: isset( $data->match_days_allowed ) && is_array( $data->match_days_allowed ) ? $data->match_days_allowed : null,
            offset: $data->offset ?? null,
            primary_league: isset( $data->primary_league ) ? (int) $data->primary_league : null,
        );
    }
}
