<?php
declare( strict_types=1 );
/**
 * Fixture_Details_DTO API: Fixture_Details_DTO class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Domain
 */

namespace Racketmanager\Domain\DTO\Fixture;

use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Competition\League;

/**
 * Class to implement the Fixture Details Data Transfer Object
 */
class Fixture_Details_DTO {
    public string $league_name {
        final get => $this->league->name; // phpcs:ignore Generic.WhiteSpace.ScopeIndent.IncorrectExact -- PHP 8.4 property hook body is indented inside its declaration.
    }

    public string $league_title {
        final get => $this->league->title; // phpcs:ignore Generic.WhiteSpace.ScopeIndent.IncorrectExact -- PHP 8.4 property hook body is indented inside its declaration.
    }

    public readonly Fixture $fixture;
    public readonly League $league;
    public readonly Event $event;
    public readonly Competition $competition;
    public readonly ?Team_Details_DTO $home_team;
    public readonly ?Team_Details_DTO $away_team;
    public readonly ?string $prev_home_fixture_title;
    public readonly ?string $prev_away_fixture_title;
    public readonly ?object $is_update_allowed;
    public readonly string $link;
    public readonly ?string $score_display;
    public readonly array $status_flags;
    public readonly string $fixture_title;
    public readonly ?string $tie_link;

    /**
     * Fixture_Details_DTO constructor.
     *
     * @param Fixture               $fixture                 Fixture.
     * @param League                $league                  League.
     * @param Event                 $event                   Event.
     * @param Competition           $competition             Competition.
     * @param Team_Details_DTO|null $home_team              Home team details.
     * @param Team_Details_DTO|null $away_team              Away team details.
     * @param string|null           $prev_home_fixture_title Previous home fixture title.
     * @param string|null           $prev_away_fixture_title Previous away fixture title.
     * @param object|null           $is_update_allowed       Update permission.
     * @param string                $link                    Fixture link.
     * @param string|null           $score_display           Score display.
     * @param array                 $status_flags            Status flags.
     * @param string                $fixture_title           Fixture title.
     * @param string|null           $tie_link                Leg-less tie link for fixtures with a leg.
     */
    public function __construct( Fixture $fixture, League $league, Event $event, Competition $competition, ?Team_Details_DTO $home_team = null, ?Team_Details_DTO $away_team = null, ?string $prev_home_fixture_title = null, ?string $prev_away_fixture_title = null, ?object $is_update_allowed = null, string $link = '', ?string $score_display = null, array $status_flags = array(), string $fixture_title = '', ?string $tie_link = null ) {
        $this->fixture                 = $fixture;
        $this->league                  = $league;
        $this->event                   = $event;
        $this->competition             = $competition;
        $this->home_team               = $home_team;
        $this->away_team               = $away_team;
        $this->prev_home_fixture_title = $prev_home_fixture_title;
        $this->prev_away_fixture_title = $prev_away_fixture_title;
        $this->is_update_allowed       = $is_update_allowed;
        $this->link                    = $link;
        $this->score_display           = $score_display;
        $this->status_flags            = $status_flags;
        $this->fixture_title           = $fixture_title;
        $this->tie_link                = $tie_link;
    }
}
