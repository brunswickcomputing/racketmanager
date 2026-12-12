<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Ports;

/**
 * Combined event query port for one use case.
 */
interface Event_League_Club_Query_Interface extends Event_League_Reader_Interface, Event_Club_Reader_Interface {
}
