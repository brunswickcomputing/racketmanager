<?php
/**
 * Display state of a single season form field.
 *
 * @package RacketManager
 * @subpackage Admin/View_Models
 */

declare( strict_types=1 );

namespace Racketmanager\Admin\View_Models;

/**
 * Immutable field state: current value, validity and error message.
 */
final readonly class Season_Form_Field_View {
    /**
     * Initialises the field view.
     *
     * @param mixed       $value Current field value.
     * @param bool        $is_invalid Whether the field has a validation error.
     * @param string|null $message Validation message, if any.
     */
    public function __construct(
        public mixed $value = null,
        public bool $is_invalid = false,
        public ?string $message = null,
    ) {
    }
}
