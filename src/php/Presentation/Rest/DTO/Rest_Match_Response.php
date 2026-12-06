<?php
/**
 * REST match response DTO
 *
 * @package RacketManager
 * @subpackage Presentation/Rest/DTO
 */

declare( strict_types=1 );

namespace Racketmanager\Presentation\Rest\DTO;

use stdClass;

/**
 * Typed, immutable response DTO for a single item of the REST fixtures / results collections.
 *
 * Serialises to the legacy JSON shape: league, home_team, away_team, match_date, match_time
 * and, only when the match has a result (winner set), score and status.
 */
final class Rest_Match_Response {

    public function __construct(
        public readonly string $league,
        public readonly string $home_team,
        public readonly string $away_team,
        public readonly string $match_date,
        public readonly int|float|string|bool|null $match_time,
        public readonly bool $has_result = false,
        public readonly ?string $score = null,
        public readonly ?string $status = null,
    ) {
    }

    /**
     * Canonical league name accessor.
     */
    public string $league_name {
        final get => $this->league;
    }

    /**
     * Legacy league title accessor.
     */
    public string $league_title {
        final get => $this->league;
    }

    /**
     * Serialise to an associative array preserving the legacy key order and optional keys.
     *
     * @return array<string, mixed>
     */
    public function to_array(): array {
        $data = array(
            'league'     => $this->league,
            'home_team'  => $this->home_team,
            'away_team'  => $this->away_team,
            'match_date' => $this->match_date,
            'match_time' => $this->match_time,
        );
        if ( $this->has_result ) {
            $data['score']  = $this->score;
            $data['status'] = $this->status;
        }

        return $data;
    }

    /**
     * Serialise to the legacy stdClass representation used in WP_REST_Response data.
     *
     * @return stdClass
     */
    public function to_object(): stdClass {
        return (object) $this->to_array();
    }
}
