<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Exceptions;

use InvalidArgumentException;
use Racketmanager\Application\Admin\DTO\Admin_Message_List;

/** Invalid match dates with structured error lines for the outer layer. */
final class Invalid_Match_Dates_Exception extends InvalidArgumentException {
    /**
     * Constructor.
     *
     * @param Admin_Message_List $messages Structured error lines.
     */
    public function __construct( public readonly Admin_Message_List $messages ) {
        parent::__construct();
    }
}
