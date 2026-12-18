<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Notifications;

use Racketmanager\Application\Fixture\Ports\Fixture_Notifier_Interface;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Result\Results_Checker;
use Racketmanager\Services\Notification\Notification_Service;

/**
 * Adapter delegating fixture notifications to the legacy Notification_Service.
 */
final readonly class Notification_Service_Fixture_Notifier implements Fixture_Notifier_Interface {

    /**
     * @param Notification_Service $notification_service Legacy notification service.
     */
    public function __construct( private Notification_Service $notification_service ) {
    }

    /**
     * Delegate to the notification service.
     *
     * @param Fixture $fixture Fixture.
     * @return bool True when sent.
     */
    public function send_next_fixture( Fixture $fixture ): bool {
        return $this->notification_service->send_next_fixture_notification( $fixture );
    }

    /**
     * Delegate to the notification service.
     *
     * @param Fixture $fixture Fixture.
     * @return void
     */
    public function send_date_change( Fixture $fixture ): void {
        $this->notification_service->send_date_change_notification( $fixture );
    }

    /**
     * Delegate to the notification service.
     *
     * @param Fixture $fixture Fixture.
     * @param array   $args    Chase arguments.
     * @return void
     */
    public function send_chase_result( Fixture $fixture, array $args ): void {
        $this->notification_service->send_chase_result_notification( $fixture, $args );
    }

    /**
     * Delegate to the notification service.
     *
     * @param Fixture $fixture Fixture.
     * @param array   $args    Chase arguments.
     * @return void
     */
    public function send_chase_approval( Fixture $fixture, array $args ): void {
        $this->notification_service->send_chase_approval_notification( $fixture, $args );
    }

    /**
     * Delegate to the notification service.
     *
     * @param Fixture $fixture Fixture.
     * @param int     $team_id Withdrawing team ID.
     * @param string  $actor_name Display name used in the From header.
     * @return void
     */
    public function send_team_withdrawal( Fixture $fixture, int $team_id, string $actor_name = '' ): void {
        $this->notification_service->notify_team_withdrawal( $fixture, $team_id, $actor_name );
    }

    /**
     * Delegate to the notification service.
     *
     * @param Fixture      $fixture     Fixture.
     * @param string       $status      Result status code.
     * @param string       $message     Status message.
     * @param string|false $actioned_by Actioning side or false.
     * @return void
     */
    public function send_result( Fixture $fixture, string $status, string $message, string|false $actioned_by = false ): void {
        $this->notification_service->send_result_notification( $fixture, $status, $message, $actioned_by );
    }

    /**
     * Delegate to the notification service.
     *
     * @param Results_Checker $checker Results checker.
     * @param Fixture         $fixture Fixture.
     * @param float           $penalty Penalty points.
     * @return void
     */
    public function send_result_error( Results_Checker $checker, Fixture $fixture, float $penalty ): void {
        $this->notification_service->send_result_error_notification( $checker, $fixture, $penalty );
    }
}
