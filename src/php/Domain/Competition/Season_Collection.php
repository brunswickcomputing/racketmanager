<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition;

use Racketmanager\Domain\Value_Objects\Json_Encoder;

/**
 * Value object representing a collection of competition seasons.
 */
final class Season_Collection {
    /**
     * @var array
     */
    private array $seasons;

    /**
     * Constructor
     *
     * @param array $seasons Seasons array.
     */
    public function __construct( array $seasons ) {
        $this->seasons = $seasons;
    }

    /**
     * Get all seasons.
     *
     * @return array
     */
    public function all(): array {
        return $this->seasons;
    }

    /**
     * Get a season by name.
     *
     * @param string|int $name Season name.
     * @return array|null
     */
    public function get( string|int $name ): ?array {
        return $this->seasons[ $name ] ?? ( $this->seasons[ (string) $name ] ?? null );
    }

    /**
     * Get the latest season.
     *
     * @return array|null
     */
    public function latest(): ?array {
        if ( empty( $this->seasons ) ) {
            return null;
        }
        $tmp = $this->seasons;
        return end( $tmp );
    }

    /**
     * Get seasons in reverse order.
     *
     * @return array
     */
    public function reverse(): array {
        return array_reverse( $this->seasons );
    }

    /**
     * Check if a season exists.
     *
     * @param string|int $name Season name.
     * @return bool
     */
    public function has( string|int $name ): bool {
        return isset( $this->seasons[ $name ] ) || isset( $this->seasons[ (string) $name ] );
    }

    /**
     * Get count of seasons.
     *
     * @return int
     */
    public function count(): int {
        return count( $this->seasons );
    }

    /**
     * Check if collection is empty.
     *
     * @return bool
     */
    public function is_empty(): bool {
        return empty( $this->seasons );
    }

    /**
     * Convert collection to JSON string.
     *
     * @return string
     */
    public function to_json(): string {
        return (string) Json_Encoder::encode( $this->seasons );
    }

    /**
     * Find a season by name (checking associative key and 'name' subkey).
     *
     * @param string|int $name Season name or key.
     * @return array|null
     */
    public function find_by_name( string|int $name ): ?array {
        if ( isset( $this->seasons[ $name ] ) && is_array( $this->seasons[ $name ] ) ) {
            return $this->seasons[ $name ];
        }
        $name_str = (string) $name;
        if ( isset( $this->seasons[ $name_str ] ) && is_array( $this->seasons[ $name_str ] ) ) {
            return $this->seasons[ $name_str ];
        }
        foreach ( $this->seasons as $season ) {
            if ( is_array( $season ) && isset( $season['name'] ) && (string) $season['name'] === $name_str ) {
                return $season;
            }
        }
        return null;
    }
}
