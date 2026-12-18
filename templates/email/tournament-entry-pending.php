<?php
/**
 * Tournament pending entry email body
 *
 * @package Racketmanager/Templates/Email
 */

namespace Racketmanager;

/** @var string $tournament_name */
/** @var object $player */
/** @var string $tournament_url */
/** @var string $tournament_link */
/** @var string $partner_name */
/** @var string $action_url */
/** @var string $contact_email */
/** @var string $email_subject */
/** @var string $title */
/** @var string $paragraph */
/** @var string $hr */
/** @var string $salutation */
/** @var string $contact */
/** @var string $closing */
/** @var array $vars */
/** @var object|null $vm */
$tournament_name = $vm->tournament_name ?? '';
$player          = $vm->player ?? null;
$tournament_url  = $vm->tournament_url ?? '';
$tournament_link = '<a href="' . esc_url( $tournament_url ) . '" style="text-decoration: none; color: #006800;">' . esc_html( $tournament_name ) . '</a>';
$partner_name    = $vm->partner_name ?? '';
$contact_email   = $vm->contact_email ?? '';
$action_url      = $vm->action_url ?? '';
$email_subject   = $vm->email_subject ?? ( __( 'Tournament Entry Pending', 'racketmanager' ) . ' - ' . ucfirst( $tournament_name ) );

require 'email-header.php';
$title_text  = __( 'Entry Confirmation Pending', 'racketmanager' );
$title_level = '1';
require $title;

$salutation_link = is_object( $player ) && method_exists( $player, 'get_fullname' ) ? $player->get_fullname() : ( isset( $player->display_name ) ? $player->display_name : '' );
require $salutation;

if ( ! empty( $partner_name ) ) {
    $paragraph_text = sprintf(
        /* translators: 1: partner name, 2: tournament link */
        __( 'Your partner %1$s does not have a registered email address to confirm their entry for the %2$s tournament.', 'racketmanager' ),
        $partner_name,
        $tournament_link
    );
    $paragraph_imbed = true;
    require $paragraph;
    $paragraph_imbed = false;

    $paragraph_text = __( 'Please ask them to register on the website and confirm their entry, or contact the tournament organiser.', 'racketmanager' );
    require $paragraph;

    $action_link_text = __( 'View Tournament', 'racketmanager' );
} else {
    $paragraph_text = sprintf(
        /* translators: %s: tournament link */
        __( 'You have been entered as a partner for the %s tournament. Please confirm your entry by clicking the link below.', 'racketmanager' ),
        $tournament_link
    );
    $paragraph_imbed = true;
    require $paragraph;
    $paragraph_imbed = false;

    $action_link_text = __( 'Confirm Entry', 'racketmanager' );
}
require 'components/action-link.php';

require $hr;
if ( ! empty( $contact_email ) ) {
    require $contact;
}
require $closing;
require 'email-footer.php';
