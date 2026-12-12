<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Ports;

/**
 * Combined event query port for one use case.
 */
interface Event_Constitution_Query_Interface extends Event_Constitution_Interface, Event_League_Reader_Interface, Event_Team_Reader_Interface {
}
