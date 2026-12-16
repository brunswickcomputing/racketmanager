<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Ports;

use Racketmanager\Domain\Fixture\Fixture;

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
}
