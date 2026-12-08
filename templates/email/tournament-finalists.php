<?php
/**
 * Contact tournament finalists email body
 *
 * @package Racketmanager/Templates/Email
 */

namespace Racketmanager;

/** @var string $addressee */
/** @var string $salutation */
/** @var string $closing */
/** @var string $paragraph */
/** @var string $contact */
/** @var string $organisation */
/** @var object $tournament */
/** @var array $rounds */
/** @var array $vars */
/** @var object|null $vm */
$addressee     = $vars['addressee'] ?? $vm->addressee ?? $addressee ?? '';
$organisation  = $vars['organisation'] ?? $vm->organisation ?? $organisation ?? '';
$tournament    = $vars['tournament'] ?? $vm->tournament ?? $tournament ?? null;
$rounds        = $vars['rounds'] ?? $vm->rounds ?? $rounds ?? [];
$from_email    = $vars['from_email'] ?? $vm->from_email ?? $from_email ?? '';
$contact_email = $vars['contact_email'] ?? $vm->contact_email ?? $contact_email ?? $from_email;
$action_url    = $vars['action_url'] ?? $vm->action_url ?? $action_url ?? '';
$email_subject = $vars['email_subject'] ?? $vm->email_subject ?? $email_subject ?? ( __( 'Tournament Finalists', 'racketmanager' ) . ( ! empty( $tournament->name ) ? ' - ' . ucfirst( (string) $tournament->name ) : '' ) );
require 'email-header.php';
$salutation_link = $addressee;
require $salutation;
// Translators: %1$s is the organisation name, %2$s is the tournament name.
$paragraph_text = sprintf( __( 'Congratulations on reaching the final of the %1$s %2$s Tournament.', 'racketmanager' ), $organisation, $tournament->name );
require $paragraph;
$paragraph_text = __( 'The order of play is now available to view.', 'racketmanager' );
require $paragraph;
$action_link_text = __( 'Order of play', 'racketmanager' );
require 'components/action-link.php';
$paragraph_text = __( 'If you are playing doubles, please ensure that your playing partner is also aware of the start times of matches.', 'racketmanager' );
require $paragraph;
// Translators: %1$d is the number of rounds, %2$s is the start time of the first round, %3$s is the start time of the last round.
$paragraph_text = sprintf( __( 'There are %1$d rounds of matches scheduled, starting at %2$s with the last round scheduled for %3$s.', 'racketmanager' ), count( $rounds ), reset( $rounds ), end( $rounds ) );
require $paragraph;
if ( ! empty( $tournament->information->referee ) ) {
    $referee = ', ' . $tournament->information->referee . ', ';
} else {
    $referee = '';
}
// Translators: %s is the name of the tournament referee.
$paragraph_text = sprintf( __( 'Please arrange to arrive at least 15 minutes prior to your scheduled match time. Report to the tournament referee %s when you arrive.', 'racketmanager' ), $referee );
require $paragraph;
if ( ! empty( $tournament->information->match_format ) ) {
    $paragraph_text = $tournament->information->match_format;
    require $paragraph;
}
if ( ! empty( $tournament->information->photography ) ) {
    $paragraph_text = $tournament->information->photography;
    require $paragraph;
}
if ( ! empty( $tournament->information->parking ) ) {
    $paragraph_text = $tournament->information->parking;
    require $paragraph;
}
if ( ! empty( $tournament->information->catering ) ) {
    $paragraph_text = $tournament->information->catering;
    require $paragraph;
}
if ( ! empty( $tournament->information->spectatora ) ) {
    $paragraph_text = $tournament->information->spectatora;
    require $paragraph;
}
if ( ! empty( $contact_email ) ) {
    require $contact;
}
require $closing;
require 'components/link-text.php';
require 'email-footer.php';
