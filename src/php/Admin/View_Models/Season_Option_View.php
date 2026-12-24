<?php
/**
 * Display state of a single select option on the season form.
 *
 * @package RacketManager
 * @subpackage Admin/View_Models
 */

declare( strict_types=1 );

namespace Racketmanager\Admin\View_Models;

/**
 * Immutable select option.
 */
final readonly class Season_Option_View {
    /**
     * Initialises the option.
     *
     * @param string $value Option value.
     * @param string $label Option label.
     * @param bool   $selected Whether the option is selected.
     * @param bool   $disabled Whether the option is disabled.
     */
    public function __construct(
        public string $value,
        public string $label,
        public bool $selected = false,
        public bool $disabled = false,
    ) {
    }
}
