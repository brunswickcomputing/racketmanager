<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Ports;

/**
 * Combined event query port for one use case.
 */
interface Event_Club_Team_Query_Interface extends Event_Club_Reader_Interface, Event_Team_Reader_Interface {
}
