<?php
/**
 * Competition Overview Query Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\DTO\Competition\Competition_Overview_DTO;

/**
 * Competition Overview Query Interface.
 */
interface Competition_Overview_Query_Interface {
    /**
     * Get competition overview DTO.
     *
     * @param int|null $competition_id Competition ID.
     * @param int|null $season         Season identifier.
     * @param int      $min_fixtures   Minimum fixtures count.
     * @return Competition_Overview_DTO|null
     */
    public function get_competition_overview( ?int $competition_id, ?int $season, int $min_fixtures = 1 ): ?Competition_Overview_DTO;

    /**
     * Get clubs for a competition.
     *
     * @param int|null $competition_id Competition ID.
     * @param int|null $season         Season identifier.
     * @return array
     */
    public function get_clubs_for_competition( ?int $competition_id, ?int $season = null ): array;

    /**
     * Get club details for a competition.
     *
     * @param int|null $competition_id Competition ID.
     * @param int|null $season         Season identifier.
     * @return array
     */
    public function get_club_details_for_competition( ?int $competition_id, ?int $season = null ): array;

    /**
     * Get winners for a competition.
     *
     * @param int|null $competition_id Competition ID.
     * @param int|null $season         Season identifier.
     * @return array
     */
    public function get_winners_for_competition( ?int $competition_id, ?int $season ): array;

    /**
     * Check if a season is valid for a competition.
     *
     * @param Competition $competition Competition entity.
     * @param int         $season      Season identifier.
     * @return array
     */
    public function is_season_valid_for_competition( Competition $competition, int $season ): array;

    /**
     * Get rules options by competition type.
     *
     * @param string $type Competition type.
     * @return array
     */
    public function get_rules_options( string $type ): array;

    /**
     * Get contact preview HTML.
     *
     * @param Competition $competition Competition entity.
     * @param string      $season      Season identifier.
     * @param string      $email_title Email title.
     * @param string      $email_intro Email intro.
     * @param array       $email_body  Email body.
     * @param string      $email_close Email closing text.
     * @return string
     */
    public function get_contact_preview( Competition $competition, string $season, string $email_title, string $email_intro, array $email_body, string $email_close ): string;
}
