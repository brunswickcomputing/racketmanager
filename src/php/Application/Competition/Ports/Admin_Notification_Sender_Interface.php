<?php
declare( strict_types=1 );
/**
 * Port for synchronous, admin-triggered notification sends.
 *
 * @package RacketManager
 * @subpackage Application/Competition/Ports
 */

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Fixture\Fixture;

/**
 * Interactive sends whose outcome is needed by the admin UI, so they stay synchronous.
 */
interface Admin_Notification_Sender_Interface {

    /**
     * Email the constitution of an event.
     *
     * @param Event $event  Event.
     * @param array $season Season details.
     */
    public function send_constitution( Event $event, array $season ): void;

    /**
     * Email next-fixture details of every fixture of an event to captains.
     *
     * @param Event $event Event.
     * @return bool True if at least one email was sent.
     */
    public function send_event_fixtures( Event $event ): bool;

    /**
     * Email next-fixture notification for a single fixture.
     *
     * @param Fixture $fixture Fixture.
     * @return bool True when sent.
     */
    public function send_next_fixture( Fixture $fixture ): bool;

    /**
     * Contact the teams of a competition.
     *
     * @param Competition $competition  Competition.
     * @param string      $season       Season.
     * @param string      $email_message Message.
     * @return bool True when sent.
     */
    public function contact_teams( Competition $competition, string $season, string $email_message ): bool;

    /**
     * Contact the teams of a league.
     *
     * @param League $league        League.
     * @param string $season        Season.
     * @param string $email_message Message.
     * @return bool True when sent.
     */
    public function contact_league_teams( League $league, string $season, string $email_message ): bool;
}
