<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition;

/**
 * Value object representing competition age groups.
 */
enum Age_Group: string {
    case OPEN   = 'open';
    case JUNIOR = 'junior';
    case SENIOR = 'senior';
}
