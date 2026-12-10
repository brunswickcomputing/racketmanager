<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition\Scheduling;

/**
 * Parameters for applying a replacement match for a pair of bye candidates.
 */
final readonly class Bye_Match_Params {
    /**
     * @param int|string        $div_id    Division ID.
     * @param int               $match_idx Match index in schedule for the replacement match.
     * @param Schedule_Team_DTO $home      Home team.
     * @param Schedule_Team_DTO $away      Away team.
     * @param string            $home_res  Home court resource.
     * @param string            $pair_key  Meeting pair key.
     */
    public function __construct(
        public int|string $div_id,
        public int $match_idx,
        public Schedule_Team_DTO $home,
        public Schedule_Team_DTO $away,
        public string $home_res,
        public string $pair_key,
    ) {
    }
}
