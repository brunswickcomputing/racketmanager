<?php
declare( strict_types=1 );
/**
 * League_Standings_DTO API: League_Standings_DTO class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Domain
 */

namespace Racketmanager\Domain\DTO\League;

use Racketmanager\Domain\Enums\Team_Profile;
use Racketmanager\Domain\Shared\Serialized_Column;

/**
 * Class to implement the League Standings Data Transfer Object
 */
readonly class League_Standings_DTO {

    /**
     * Initialises a team standing record with league, season, performance, ranking, profile, and detailed metrics.
     *
     * @param int          $id Identifier.
     * @param int          $league_id League Identifier.
     * @param int          $team_id Team Identifier.
     * @param string       $team_name Team Name.
     * @param int          $season Season.
     * @param float        $points Points.
     * @param int          $done_matches Number of matches played.
     * @param int          $won_matches Number of matches won.
     * @param int          $lost_matches Number of matches lost.
     * @param int          $drawn_matches Number of matches drawn.
     * @param int          $rank Ranking.
     * @param float        $rating Rating.
     * @param Team_Profile $profile Team Profile.
     * @param string       $status Status.
     * @param int          $sets_won Number of sets won.
     * @param int          $sets_allowed Number of sets allowed.
     * @param int          $games_won Number of games won.
     * @param int          $games_allowed Number of games allowed.
     * @param string|null  $sets_shared Shared sets value.
     * @param array|null   $straight_set Straight-set statistics.
     * @param array|null   $split_set Split-set statistics.
     * @param string|null  $no_team No-team marker or message.
     * @param string|null  $no_player No-player marker or message.
     * @param int|null     $rubbers_won Number of rubbers won.
     * @param int|null     $rubbers_shared Number of rubbers shared.
     * @param int|null     $matches_won Number of matches won.
     * @param int|null     $matches_shared Number of matches shared.
     * @param array        $custom Custom decoded data.
     */
    public function __construct(
        public int $id,
        public int $league_id,
        public int $team_id,
        public string $team_name,
        public int $season,
        public float $points,
        public int $done_matches,
        public int $won_matches,
        public int $lost_matches,
        public int $drawn_matches,
        public int $rank,
        public float $rating,
        public Team_Profile $profile,
        public string $status,
        public int $sets_won = 0,
        public int $sets_allowed = 0,
        public int $games_won = 0,
        public int $games_allowed = 0,
        public ?string $sets_shared = null,
        public ?array $straight_set = null,
        public ?array $split_set = null,
        public ?string $no_team = null,
        public ?string $no_player = null,
        public ?int $rubbers_won = null,
        public ?int $rubbers_shared = null,
        public ?int $matches_won = null,
        public ?int $matches_shared = null,
        public array $custom = [],
    ) {}

    /**
     * Creates an instance from an object or array, normalising keys and decoding custom standings metrics.
     *
     * @param object|array $data Source data object or array.
     *
     * @return self Hydrated standings instance.
     */
    public static function from_object( object|array $data ): self {
        $row     = (array) $data;
        $custom  = self::extract_custom( $row );
        $stats   = array_merge( $row, $custom );
        $points  = self::resolve_points( $row );
        $profile = self::resolve_profile( $row['profile'] ?? null );

        return new self(
            id: (int) ( $row['id'] ?? 0 ),
            league_id: (int) ( $row['league_id'] ?? 0 ),
            team_id: (int) ( $row['team_id'] ?? 0 ),
            team_name: (string) ( $row['team_name'] ?? $row['title'] ?? '' ),
            season: (int) ( $row['season'] ?? 0 ),
            points: $points,
            done_matches: self::to_int( $row['done_matches'] ?? null ),
            won_matches: self::to_int( $row['won_matches'] ?? null ),
            lost_matches: self::to_int( $row['lost_matches'] ?? null ),
            drawn_matches: self::to_int( $row['drawn_matches'] ?? $row['draw_matches'] ?? null ),
            rank: self::to_int( $row['rank'] ?? null ),
            rating: isset( $row['rating'] ) && is_numeric( $row['rating'] ) ? (float) $row['rating'] : 0.0,
            profile: $profile,
            status: isset( $row['status'] ) && is_scalar( $row['status'] ) ? (string) $row['status'] : '',
            sets_won: self::to_int( $stats['sets_won'] ?? null ),
            sets_allowed: self::to_int( $stats['sets_allowed'] ?? null ),
            games_won: self::to_int( $stats['games_won'] ?? null ),
            games_allowed: self::to_int( $stats['games_allowed'] ?? null ),
            sets_shared: self::to_nullable_string( $stats['sets_shared'] ?? null ),
            straight_set: self::to_nullable_array( $stats['straight_set'] ?? null ),
            split_set: self::to_nullable_array( $stats['split_set'] ?? null ),
            no_team: self::to_nullable_string( $stats['no_team'] ?? null ),
            no_player: self::to_nullable_string( $stats['no_player'] ?? null ),
            rubbers_won: self::to_nullable_int( $stats['rubbers_won'] ?? null ),
            rubbers_shared: self::to_nullable_int( $stats['rubbers_shared'] ?? null ),
            matches_won: self::to_nullable_int( $stats['matches_won'] ?? null ),
            matches_shared: self::to_nullable_int( $stats['matches_shared'] ?? null ),
            custom: $custom,
        );
    }

    /**
     * Extracts and normalises custom standings data from raw row input.
     *
     * @param array $row Raw row array.
     *
     * @return array Decoded custom attributes.
     */
    private static function extract_custom( array $row ): array {
        $raw_custom = $row['custom'] ?? $row['additional_info'] ?? null;
        if ( empty( $raw_custom ) ) {
            return array();
        }

        if ( is_array( $raw_custom ) ) {
            $custom = $raw_custom;
        } elseif ( is_object( $raw_custom ) ) {
            $custom = (array) $raw_custom;
        } else {
            $decoded = Serialized_Column::decode_array( $raw_custom );
            $custom  = is_string( $raw_custom ) && ( array( $raw_custom ) === $decoded || array( trim( $raw_custom ) ) === $decoded )
                ? array()
                : $decoded;
        }

        return Serialized_Column::unslash( $custom );
    }

    /**
     * Resolves points value from explicit points or accumulated points columns.
     *
     * @param array $row Raw row array.
     *
     * @return float Calculated points value.
     */
    private static function resolve_points( array $row ): float {
        if ( isset( $row['points'] ) && is_numeric( $row['points'] ) ) {
            return (float) $row['points'];
        }

        $points_plus = isset( $row['points_plus'] ) && is_numeric( $row['points_plus'] ) ? (float) $row['points_plus'] : 0.0;
        $add_points  = isset( $row['add_points'] ) && is_numeric( $row['add_points'] ) ? (float) $row['add_points'] : 0.0;

        return $points_plus + $add_points;
    }

    /**
     * Resolves team profile enum from enum instance, string name, or integer value.
     *
     * @param mixed $raw_profile Raw profile value.
     *
     * @return Team_Profile Resolved team profile enum.
     */
    private static function resolve_profile( mixed $raw_profile ): Team_Profile {
        if ( $raw_profile instanceof Team_Profile ) {
            return $raw_profile;
        }

        if ( is_string( $raw_profile ) && ! is_numeric( $raw_profile ) && '' !== $raw_profile ) {
            return match ( strtoupper( $raw_profile ) ) {
                'PENDING'   => Team_Profile::PENDING,
                'NEW'       => Team_Profile::NEW,
                'WITHDRAWN' => Team_Profile::WITHDRAWN,
                default     => Team_Profile::ACTIVE,
            };
        }

        return Team_Profile::tryFrom( (int) ( $raw_profile ?? 0 ) ) ?? Team_Profile::ACTIVE;
    }

    /**
     * Creates an instance from an associative array.
     *
     * @param array $data Source data array.
     *
     * @return self Hydrated standings instance.
     */
    public static function from_array( array $data ): self {
        return self::from_object( $data );
    }

    /**
     * Backward-compatible property accessor for legacy dynamic properties.
     *
     * @param string $name Property name being accessed.
     *
     * @return array|null Decoded custom metrics when requesting additional_info, or null.
     */
    public function __get( string $name ): ?array {
        if ( 'additional_info' === $name ) {
            return $this->custom;
        }

        return null;
    }

    /**
     * Backward-compatible property existence check for legacy dynamic properties.
     *
     * @param string $name Property name being checked.
     *
     * @return bool True if additional_info is requested and custom data is non-empty.
     */
    public function __isset( string $name ): bool {
        return 'additional_info' === $name && ! empty( $this->custom );
    }

    /**
     * Coerces a value to an integer with a fallback.
     *
     * @param mixed $value Value to normalize.
     * @param int   $fallback Fallback integer.
     *
     * @return int Normalized integer.
     */
    private static function to_int( mixed $value, int $fallback = 0 ): int {
        if ( '' === $value || ! is_numeric( $value ) ) {
            return $fallback;
        }

        return (int) $value;
    }

    /**
     * Coerces a value to a nullable integer.
     *
     * @param mixed $value Value to normalize.
     *
     * @return int|null Normalized integer or null.
     */
    private static function to_nullable_int( mixed $value ): ?int {
        if ( '' === $value || ! is_numeric( $value ) ) {
            return null;
        }

        return (int) $value;
    }

    /**
     * Coerces a value to a nullable string.
     *
     * @param mixed $value Value to normalize.
     *
     * @return string|null Normalized string or null.
     */
    private static function to_nullable_string( mixed $value ): ?string {
        if ( '' === $value || ! is_scalar( $value ) ) {
            return null;
        }

        return (string) $value;
    }

    /**
     * Coerces a value to a nullable array.
     *
     * @param mixed $value Value to normalize.
     *
     * @return array|null Normalized array or null.
     */
    private static function to_nullable_array( mixed $value ): ?array {
        if ( null === $value || '' === $value ) {
            $response = null;
        } elseif ( is_array( $value ) ) {
            $response = $value;
        } elseif ( is_object( $value ) ) {
            $response = (array) $value;
        }

        return $response ?? null;
    }
}
