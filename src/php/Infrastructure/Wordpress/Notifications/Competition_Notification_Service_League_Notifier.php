<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Notifications;

use Racketmanager\Application\League\Ports\League_Notifier_Interface;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Services\Competition\Competition_Notification_Service;

/**
 * Adapter delegating league notifications to the legacy Competition_Notification_Service.
 */
final readonly class Competition_Notification_Service_League_Notifier implements League_Notifier_Interface {

    /**
     * @param Competition_Notification_Service $notification_service Legacy notification service.
     */
    public function __construct( private Competition_Notification_Service $notification_service ) {
    }

    /**
     * Delegate to the notification service.
     *
     * @param League $league  League.
     * @param int    $team_id Withdrawn team ID.
     * @param string $season  Season.
     * @return bool True when sent.
     */
    public function send_team_withdrawn( League $league, int $team_id, string $season ): bool {
        return $this->notification_service->notify_withdrawn_team( $league, $team_id, $season );
    }
}
