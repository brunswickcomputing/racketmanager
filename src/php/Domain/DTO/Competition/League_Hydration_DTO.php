<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\DTO\Competition;

use InvalidArgumentException;
use Racketmanager\Domain\Shared\Serialized_Column;

/**
 * Data Transfer Object for hydrating a League entity from raw data.
 */
class League_Hydration_DTO {
    /**
     * Backward-compatible property hook for legacy title access.
     *
     * @var string
     */
    public string $title {
    final get => $this->name;
    }

    public readonly string $name;

    /**
     * Initialises a league instance and validates the provided identifiers.
     *
     * @param int|null    $id League identifier, or null when not assigned.
     * @param string      $name League name.
     * @param int|null    $event_id Related event identifier, or null when not assigned.
     * @param string|null $sequence League sequence value, or null when not assigned.
     * @param array       $settings League settings.
     * @param array       $seasons League seasons.
     * @param string|null $title Fallback title used when the name is empty.
     *
     * @return void
     *
     * @throws InvalidArgumentException When the league id is negative.
     * @throws InvalidArgumentException When the event id is not a positive integer.
     */
    public function __construct(
        public readonly ?int $id = null,
        string $name = '',
        public readonly ?int $event_id = null,
        public readonly ?string $sequence = null,
        public readonly array $settings = [],
        public readonly array $seasons = [],
        ?string $title = null
    ) {
        $this->name = '' !== $name ? $name : ( $title ?? '' );

        if ( null !== $this->id && $this->id < 0 ) {
            throw new InvalidArgumentException( 'League id must be non-negative.' );
        }
        if ( null !== $this->event_id && $this->event_id <= 0 ) {
            throw new InvalidArgumentException( 'League event_id must be a positive integer.' );
        }
    }

    /**
     * Creates an instance from a generic data object, normalising serialized or JSON-encoded settings and seasons.
     *
     * @param object $data Source object containing league data.
     *
     * @return self New instance populated from the provided object.
     *
     * @throws InvalidArgumentException When the resolved identifier is negative.
     */
    public static function from_object( object $data ): self {
        $seasons = $data->seasons ?? [];
        if ( is_string( $seasons ) ) {
            $decoded = Serialized_Column::decode_json_first( $seasons );
            $seasons = is_array( $decoded ) ? $decoded : [];
        }

        $settings = $data->settings ?? [];
        if ( is_string( $settings ) ) {
            $decoded_settings = Serialized_Column::decode_json_first( $settings );
            $settings         = is_array( $decoded_settings ) ? $decoded_settings : [];
        }

        $name = (string) ( $data->name ?? ( $data->title ?? '' ) );

        return new self(
            id: isset( $data->id ) && '' !== (string) $data->id ? (int) $data->id : null,
            name: $name,
            event_id: isset( $data->event_id ) && '' !== (string) $data->event_id && (int) $data->event_id > 0 ? (int) $data->event_id : null,
            sequence: isset( $data->sequence ) ? (string) $data->sequence : null,
            settings: (array) $settings,
            seasons: (array) $seasons
        );
    }

    /**
     * Creates an instance from an associative array of data.
     *
     * @param array $data Source data used to create the instance.
     *
     * @return self Created instance.
     */
    public static function from_array( array $data ): self {
        return self::from_object( (object) $data );
    }
}
