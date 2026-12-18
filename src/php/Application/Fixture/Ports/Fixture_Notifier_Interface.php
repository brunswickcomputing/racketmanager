<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Ports;

use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Result\Results_Checker;

/**
 * Port for sending fixture schedule and chase notifications.
 */
interface Fixture_Notifier_Interface {

    /**
     * Notify teams of their next fixture.
     *
     * @param Fixture $fixture Fixture.
     * @return bool True when sent.
     */
    public function send_next_fixture( Fixture $fixture ): bool;

    /**
     * Notify of a fixture date change.
     *
     * @param Fixture $fixture Fixture.
     * @return void
     */
    public function send_date_change( Fixture $fixture ): void;

    /**
     * Chase a missing result.
     *
     * @param Fixture $fixture Fixture.
     * @param array   $args    Chase arguments (time_period, timeout, penalty, from_email).
     * @return void
     */
    public function send_chase_result( Fixture $fixture, array $args ): void;

    /**
     * Chase approval of a result.
     *
     * @param Fixture $fixture Fixture.
     * @param array   $args    Chase arguments (time_period, timeout, penalty, from_email, msg_end).
     * @return void
     */
    public function send_chase_approval( Fixture $fixture, array $args ): void;

    /**
     * Notify of a team withdrawal from a fixture.
     *
     * @param Fixture $fixture Fixture.
     * @param int     $team_id Withdrawing team ID.
     * @param string  $actor_name Display name used in the From header.
     * @return void
     */
    public function send_team_withdrawal( Fixture $fixture, int $team_id, string $actor_name = '' ): void;

    /**
     * Send the result notification emails.
     *
     * @param Fixture      $fixture     Fixture.
     * @param string       $status      Result status code.
     * @param string       $message     Status message.
     * @param string|false $actioned_by Actioning side or false.
     * @return void
     */
    public function send_result( Fixture $fixture, string $status, string $message, string|false $actioned_by = false ): void;

    /**
     * Send the result error notification emails.
     *
     * @param Results_Checker $checker Results checker.
     * @param Fixture         $fixture Fixture.
     * @param float           $penalty Penalty points.
     * @return void
     */
    public function send_result_error( Results_Checker $checker, Fixture $fixture, float $penalty ): void;
}
