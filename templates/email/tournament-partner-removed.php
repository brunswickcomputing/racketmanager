<?php
/**
 * Tournament partner removed email body
 *
 * @package Racketmanager/Templates/Email
 */

namespace Racketmanager;

use Racketmanager\Presentation\Formatters\Currency_Formatter;
use Racketmanager\Presentation\View_Models\Tournament_Date_View_Model;

/** @var string $tournament_name */
/** @var object $tournament */
/** @var string $tournament_url */
/** @var string $tournament_link */
/** @var string $partner_name */
/** @var string $player_name */
/** @var array $event_names */
/** @var float $refund_amount */
/** @var array $remaining_events */
/** @var Tournament_Date_View_Model $tournament_dates */
/** @var string $action_url */
/** @var string $contact_email */
/** @var string $email_subject */
/** @var string $title */
/** @var string $salutation */
/** @var string $paragraph */
/** @var string $hr */
/** @var string $contact */
/** @var string $closing */
/** @var array $vars */
/** @var object|null $vm */
$tournament_name  = $vm->tournament_name ?? '';
$tournament       = $vm->tournament ?? null;
$tournament_url   = $vm->tournament_url ?? '';
$tournament_link  = '<a href="' . esc_url( $tournament_url ) . '" style="text-decoration: none; color: #006800;">' . esc_html( $tournament_name ) . '</a>';
$partner_name     = $vm->partner_name ?? '';
$player_name      = $vm->player_name ?? '';
$event_names      = $vm->event_names ?? array();
$refund_amount    = $vm->refund_amount ?? 0.0;
$remaining_events = $vm->remaining_events ?? array();
$tournament_dates = $vm->tournament_dates ?? null;
$action_url       = $vm->action_url ?? '';
$contact_email    = $vm->contact_email ?? '';
$email_subject    = $vm->email_subject ?? ( __( 'Tournament Partner Update', 'racketmanager' ) . ' - ' . ucfirst( $tournament_name ) );

require 'email-header.php';
$title_text  = __( 'Partner update', 'racketmanager' );
$title_level = '1';
require $title;

$salutation_link = $partner_name;
require $salutation;

$events_list = ! empty( $event_names ) ? implode( ', ', $event_names ) : __( 'doubles', 'racketmanager' );

$paragraph_text = sprintf(
    /* translators: 1: player name, 2: event name(s), 3: tournament link */
    __( '%1$s has removed you as their partner for %2$s in the %3$s tournament.', 'racketmanager' ),
    $player_name,
    $events_list,
    $tournament_link
);
$paragraph_imbed = true;
require $paragraph;
$paragraph_imbed = false;

if ( ! empty( $remaining_events ) ) {
    $remaining_list = implode( ', ', $remaining_events );
    /* translators: %s: remaining event names */
    $paragraph_text = sprintf( __( 'You are still entered in: %s.', 'racketmanager' ), $remaining_list );
} else {
    $paragraph_text = __( 'As you have no other events, your entry for this tournament has been withdrawn.', 'racketmanager' );
}
require $paragraph;

if ( $refund_amount > 0 ) {
    $formatted_refund = Currency_Formatter::format_currency( $refund_amount );

    $paragraph_text = sprintf(
        /* translators: %s: formatted refund amount */
        __( 'A refund of %s has been processed for the withdrawn event(s).', 'racketmanager' ),
        $formatted_refund
    );
    require $paragraph;
}

if ( ! empty( $tournament ) && ( ! empty( $tournament->is_open ) || ( method_exists( $tournament, 'is_open' ) && $tournament->is_open() ) ) ) {
    if ( ! empty( $tournament_dates->date_closing_display ) ) {
        $closing_date = ! empty( $tournament->date_closing_display )
            ? $tournament->date_closing_display
            : ( $tournament_dates->date_closing_display );
    } else {
        $closing_date = ! empty( $tournament->date_closing_display )
            ? $tournament->date_closing_display
            : ( '' );
    }
    if ( ! empty( $closing_date ) ) {
        $paragraph_text = sprintf(
        /* translators: %s: tournament closing date */
            __( 'If you would like to enter the tournament again with a different partner, please do so before the entry deadline of %s.', 'racketmanager' ),
            $closing_date
        );
    } else {
        $paragraph_text = __( 'If you would like to enter the tournament again with a different partner, please submit a new entry before the deadline.', 'racketmanager' );
    }
    $paragraph_imbed = true;
    require $paragraph;
    $paragraph_imbed  = false;
    $action_link_text = __( 'Entry form', 'racketmanager' );
    require 'components/action-link.php';
}

require 'components/hr.php';
if ( ! empty( $contact_email ) ) {
    require $contact;
}
require $closing;
require 'email-footer.php';
