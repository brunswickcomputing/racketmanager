<?php
declare( strict_types=1 );
/**
 * League Event Page View Model
 *
 * View model for admin league event screen.
 *
 * @package RacketManager
 * @subpackage Admin/View_Models
 */

namespace Racketmanager\Admin\View_Models;

/** View model for the admin league event leagues screen. */
final class League_Event_Page_View_Model {

    public readonly string $league_name;

    /**
     * Backward-compatible property hook for legacy callers reading $vm->league_title.
     *
     * @var string
     */
    public string $league_title {
    get => $this->league_name;
    }

    /**
     * @param object          $event Event being displayed.
     * @param string          $season Season being displayed.
     * @param array           $leagues Leagues in the event.
     * @param array<int, int> $league_matches_map Match counts keyed by league ID.
     * @param int|null        $league_id ID of the league being edited.
     * @param string          $league_name Display name of the league being edited.
     * @param object|null     $league_edit League being edited.
     * @param string          $tab Active admin tab.
     * @param string|null     $league_title Legacy league title.
     * @param array<int, int> $entry_counts Season entry counts keyed by league id.
     */
    public function __construct(
        public readonly object $event,
        public readonly string $season,
        public readonly array $leagues = array(),
        public readonly array $league_matches_map = array(),
        public readonly ?int $league_id = null,
        string $league_name = '',
        public readonly ?object $league_edit = null,
        public readonly string $tab = 'leagues',
        ?string $league_title = null,
        public readonly array $entry_counts = array(),
    ) {
        $this->league_name = '' !== $league_name ? $league_name : (string) ( $league_title ?? '' );
    }
}
