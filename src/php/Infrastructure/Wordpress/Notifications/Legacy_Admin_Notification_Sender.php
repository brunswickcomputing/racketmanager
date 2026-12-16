<?php
declare( strict_types=1 );
/**
 * Adapter for synchronous admin notification sends.
 *
 * @package RacketManager
 * @subpackage Infrastructure/Wordpress/Notifications
 */

namespace Racketmanager\Infrastructure\Wordpress\Notifications;

use Racketmanager\Application\Competition\Ports\Admin_Notification_Sender_Interface;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Services\Competition\Competition_Notification_Service;
use Racketmanager\Services\Notification\Notification_Service;

/**
 * Delegates interactive sends to the legacy notification services.
 */
final readonly class Legacy_Admin_Notification_Sender implements Admin_Notification_Sender_Interface {

    /**
     * @param Notification_Service             $notification_service             Legacy fixture notifications.
     * @param Competition_Notification_Service $competition_notification_service Legacy competition notifications.
     */
    public function __construct(
        private Notification_Service $notification_service,
        private Competition_Notification_Service $competition_notification_service,
    ) {
    }

    /**
     * Email the constitution of an event.
     *
     * @param Event $event  Event.
     * @param array $season Season details.
     */
    public function send_constitution( Event $event, array $season ): void {
        $this->competition_notification_service->send_constitution( $event, $season );
    }

    /**
     * Email next-fixture details of every fixture of an event.
     *
     * @param Event $event Event.
     * @return bool True if at least one email was sent.
     */
    public function send_event_fixtures( Event $event ): bool {
        return $this->notification_service->send_event_fixtures( $event );
    }

    /**
     * Email the next-fixture notification of a fixture.
     *
     * @param Fixture $fixture Fixture.
     * @return bool True when sent.
     */
    public function send_next_fixture( Fixture $fixture ): bool {
        return $this->notification_service->send_next_fixture_notification( $fixture );
    }

    /**
     * Contact the teams of a competition.
     *
     * @param Competition $competition  Competition.
     * @param string      $season        Season.
     * @param string      $email_message Message.
     * @return bool True when sent.
     */
    public function contact_teams( Competition $competition, string $season, string $email_message ): bool {
        return $this->competition_notification_service->contact_teams( $competition, $season, $email_message );
    }

    /**
     * Contact the teams of a league.
     *
     * @param League $league        League.
     * @param string $season        Season.
     * @param string $email_message Message.
     * @return bool True when sent.
     */
    public function contact_league_teams( League $league, string $season, string $email_message ): bool {
        return $this->competition_notification_service->contact_league_teams( $league, $season, $email_message );
    }
}
