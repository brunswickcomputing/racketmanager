<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition;

/**
 * Domain lookup and helper for league standing statuses.
 *
 * Provides status codes, canonical descriptions, and UI presentation indicators.
 *
 * @package RacketManager
 * @subpackage Domain\Competition
 */
class Standing_Status {

    /**
     * Map of status codes to canonical status descriptions.
     *
     * @var array<string, string>
     */
    private const array STATUSES = [
        'C'  => 'Champions',
        'P1' => 'Promoted in first place',
        'P2' => 'Promoted in second place',
        'P3' => 'Promoted in third place',
        'P4' => 'Promoted in fourth place',
        'W1' => 'League winners but league locked',
        'W2' => 'Second place but league locked',
        'W3' => 'Third place but league locked',
        'RB' => 'Relegated in bottom place',
        'R2' => 'Relegated in second bottom place',
        'RQ' => 'Relegated by request',
        'RT' => 'Relegated as team in division above',
        'BT' => 'Finished bottom but not relegated',
        'NT' => 'New team',
        'W'  => 'Withdrawn',
        '+'  => 'Move up',
        '-'  => 'Move down',
        '='  => 'No movement',
    ];

    /**
     * Get all standing statuses.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        return self::STATUSES;
    }

    /**
     * Get the canonical label for a standing status code.
     *
     * @param string|null $status Status code.
     * @return string Status description or 'Unknown'.
     */
    public static function label( ?string $status = null ): string {
        if ( null === $status || '' === $status ) {
            return 'Unknown';
        }

        return self::STATUSES[ $status ] ?? 'Unknown';
    }

    /**
     * Get the presentation icon name for a standing status code.
     *
     * @param string|null $status Status code.
     * @return string Icon identifier ('arrow-up', 'arrow-down', 'dot', or empty string).
     */
    public static function icon( ?string $status ): string {
        return match ( $status ) {
            '+'     => 'arrow-up',
            '-'     => 'arrow-down',
            '='     => 'dot',
            default => '',
        };
    }

    /**
     * Check whether a status code indicates that the team is withdrawn.
     *
     * @param string|null $status Status code.
     * @return bool True if withdrawn, false otherwise.
     */
    public static function is_withdrawn( ?string $status ): bool {
        return 'W' === $status;
    }
}
