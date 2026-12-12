<?php
/**
 * Tournament Overview Query Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Tournament\Ports;

use Racketmanager\Domain\DTO\Tournament\Tournament_Overview_DTO;
use Racketmanager\Domain\Tournament\Tournament;
use stdClass;

/**
 * Tournament Overview Query Interface.
 */
interface Tournament_Overview_Query_Interface {
    /**
     * Get tournament overview.
     *
     * @param int $tournament_id Tournament ID.
     * @return Tournament_Overview_DTO|null
     */
    public function get_tournament_overview( int $tournament_id ): ?Tournament_Overview_DTO;

    /**
     * Get tournament and fees.
     *
     * @param int|null $tournament_id Tournament ID.
     * @return array
     */
    public function get_tournament_and_fees( ?int $tournament_id ): array;

    /**
     * Get tournament fees.
     *
     * @param int|null $tournament_id Tournament ID.
     * @return stdClass
     */
    public function get_fees( ?int $tournament_id ): stdClass;

    /**
     * Get contact preview.
     *
     * @param int|null $tournament_id Tournament ID.
     * @param string   $season        Season string.
     * @param string   $email_title   Email title.
     * @param string   $email_intro   Email intro.
     * @param array    $email_body    Email body lines.
     * @param string   $email_close   Email closing text.
     * @return string
     */
    public function get_contact_preview( ?int $tournament_id, string $season, string $email_title, string $email_intro, array $email_body, string $email_close ): string;
}
