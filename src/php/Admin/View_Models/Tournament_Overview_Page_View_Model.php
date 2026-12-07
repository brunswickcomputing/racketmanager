<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\View_Models;

/**
 * Provides immutable tournament overview data for rendering the admin tournament page.
 */
final readonly class Tournament_Overview_Page_View_Model {

    /**
     * Creates a tournament overview data object.
     *
     * @param object $tournament Tournament data.
     * @param object $overview Overview data.
     * @param array  $events Event data.
     * @param string $tab Active tab identifier.
     * @param array  $confirmed_entries Confirmed entry data.
     * @param array  $unpaid_entries Unpaid entry data.
     * @param array  $pending_entries Pending entry data.
     * @param array  $withdrawn_entries Withdrawn entry data.
     * @param array  $player_entry_urls Player entry URL data.
     * @param array  $refund_entries Refund entry data.
     *
     * @return void
     */
    public function __construct(
        public object $tournament,
        public object $overview,
        public array $events,
        public string $tab,
        public array $confirmed_entries,
        public array $unpaid_entries,
        public array $pending_entries,
        public array $withdrawn_entries,
        public array $player_entry_urls = array(),
        public array $refund_entries = array(),
    ) {
    }
}
