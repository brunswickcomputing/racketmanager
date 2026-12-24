<?php
/**
 * Display state of a single entry-event checkbox on the season form.
 *
 * @package RacketManager
 * @subpackage Admin/View_Models
 */

declare( strict_types=1 );

namespace Racketmanager\Admin\View_Models;

/**
 * Immutable event checkbox.
 */
final readonly class Season_Event_Option_View {
    /**
     * Initialises the checkbox.
     *
     * @param string $id Event id.
     * @param string $name Event name.
     * @param bool   $checked Whether the checkbox is checked.
     */
    public function __construct(
        public string $id,
        public string $name,
        public bool $checked,
    ) {
    }
}
