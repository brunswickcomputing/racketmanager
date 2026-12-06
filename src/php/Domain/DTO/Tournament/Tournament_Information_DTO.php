<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\DTO\Tournament;

use JsonSerializable;

/**
 * Data Transfer Object representing tournament information/metadata.
 *
 * Strictly encapsulates known tournament information fields while preserving
 * forward-compatibility with dynamic or extra metadata via an explicit $extra array.
 */
class Tournament_Information_DTO implements JsonSerializable {

    /**
     * @var array<int>|null
     */
    public ?array $entry_events = null;

    public ?string $parking      = null;
    public ?string $catering     = null;
    public ?string $photography  = null;
    public ?string $spectators   = null;
    public ?string $referee      = null;
    public ?string $match_format = null;

    /**
     * Additional unstructured metadata.
     *
     * @var array<string, mixed>
     */
    public array $extra = [];

    /**
     * Create an instance from optional object or array data.
     *
     * When data is provided, the constructor hydrates the instance by passing each public object property or array item to __set().
     *
     * @param object|array<string|int, mixed>|null $data Initial data used to populate the instance.
     *
     * @return void
     */
    public function __construct( object|array|null $data = null ) {
        if ( null === $data ) {
            return;
        }

        $items = is_object( $data ) ? get_object_vars( $data ) : $data;

        foreach ( $items as $key => $value ) {
            $this->__set( (string) $key, $value );
        }
    }

    /**
     * Set a dynamic property value.
     *
     * Normalises known property values before assignment and stores unknown properties in the extra data array.
     *
     * @param string $name Property name to set.
     * @param mixed  $value Property value to assign.
     *
     * @return void
     */
    public function __set( string $name, mixed $value ): void {
        switch ( $name ) {
            case 'entry_events':
                $this->entry_events = is_array( $value )
                    ? array_values( array_unique( array_map( 'intval', $value ) ) )
                    : ( null === $value ? null : [] );
                break;
            case 'parking':
                $this->parking = null !== $value ? (string) $value : null;
                break;
            case 'catering':
                $this->catering = null !== $value ? (string) $value : null;
                break;
            case 'photography':
                $this->photography = null !== $value ? (string) $value : null;
                break;
            case 'spectators':
                $this->spectators = null !== $value ? (string) $value : null;
                break;
            case 'referee':
                $this->referee = null !== $value ? (string) $value : null;
                break;
            case 'match_format':
            case 'matchFormat':
                $this->match_format = null !== $value ? (string) $value : null;
                break;
            case 'extra':
                if ( is_array( $value ) ) {
                    $this->extra = $value;
                }
                break;
            default:
                $this->extra[ $name ] = $value;
                break;
        }
    }

    /**
     * Retrieves a dynamic property value by name.
     *
     * Resolves the `matchFormat` alias to the stored match format value; otherwise returns the matching extra value or null when absent.
     *
     * @param string $name The dynamic property name to retrieve.
     *
     * @return mixed The resolved property value, or null if no value exists.
     */
    public function __get( string $name ): mixed {
        if ( 'matchFormat' === $name ) {
            return $this->match_format;
        }

        return $this->extra[ $name ] ?? null;
    }

    /**
     * Determine whether a dynamic property is set.
     *
     * @param string $name Dynamic property name to check.
     *
     * @return bool True when the dynamic property exists and is not null.
     */
    public function __isset( string $name ): bool {
        if ( 'matchFormat' === $name ) {
            return null !== $this->match_format;
        }

        return isset( $this->extra[ $name ] );
    }

    /**
     * Factory method from mixed object/array.
     *
     * @param object|array|null $data Source data.
     * @return self|null
     */
    public static function from( object|array|null $data ): ?self {
        if ( null === $data ) {
            return null;
        }

        if ( $data instanceof self ) {
            return $data;
        }

        return new self( $data );
    }

    /**
     * Specify data which should be serialized to JSON.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array {
        $data = [
            'entry_events' => $this->entry_events,
            'parking'      => $this->parking,
            'catering'     => $this->catering,
            'photography'  => $this->photography,
            'spectators'   => $this->spectators,
            'referee'      => $this->referee,
            'match_format' => $this->match_format,
        ];

        $data = array_filter( $data, static fn( mixed $v ): bool => null !== $v );

        foreach ( $this->extra as $k => $v ) {
            if ( null !== $v ) {
                $data[ $k ] = $v;
            }
        }

        return $data;
    }
}
