<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Common;

/**
 * Message-free label codes for query results; text lives in Query_Label_Presenter.
 */
enum Query_Label: string {
    case OVERVIEW                   = 'overview';
    case EVENTS                     = 'events';
    case DRAWS                      = 'draws';
    case MATCHES                    = 'matches';
    case PLAYERS                    = 'players';
    case ORDER_OF_PLAY              = 'order_of_play';
    case WINNERS                    = 'winners';
    case CLUBS                      = 'clubs';
    case TEAMS                      = 'teams';
    case LEAGUES                    = 'leagues';
    case CUPS                       = 'cups';
    case TOURNAMENTS                = 'tournaments';
    case COMPETITIONS               = 'competitions';
    case NEW_TEAM                   = 'new_team';
    case NOT_ENTERED_INTO_ANY_EVENT = 'not_entered_into_any_event';
    case DRAW                       = 'draw';
    case STANDINGS                  = 'standings';
}
