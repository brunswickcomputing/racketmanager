<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Ports;

use Racketmanager\Domain\Fixture\Fixture;

/**
 * Port for sending fixture result notifications to favourited users and subscribers.
 */
interface Fixture_Result_Notifier_Interface {

    /**
     * Notify users who have favourited the teams, league, or competition.
     *
     * @param Fixture $fixture Persisted fixture entity with recorded result.
     * @return void
     */
    public function notify_favourites( Fixture $fixture ): void;
}
