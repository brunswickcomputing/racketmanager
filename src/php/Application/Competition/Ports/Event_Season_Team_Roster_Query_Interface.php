<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Ports;

/**
 * Combined event query port for one use case.
 */
interface Event_Season_Team_Roster_Query_Interface extends Event_Season_Selector_Interface, Event_Match_Reader_Interface, Event_Player_Reader_Interface, Event_Team_Reader_Interface {
}
