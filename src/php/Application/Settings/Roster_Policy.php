<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Settings;

/**
 * Roster settings value object.
 */
final readonly class Roster_Policy {
    /**
     * Constructor.
     *
     * @param bool   $lta_number_required Value.
     * @param string $roster_entry Value.
     * @param string $roster_confirmation Value.
     * @param string $roster_confirmation_email Value.
     * @param string $age_limit_check Value.
     */
    public function __construct(
        public bool $lta_number_required = false,
        public string $roster_entry = '',
        public string $roster_confirmation = '',
        public string $roster_confirmation_email = '',
        public string $age_limit_check = ''
    ) {
    }
}
