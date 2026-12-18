<?php
/**
 * Tournament unpaid entry email body
 *
 * @package Racketmanager/Templates/Email
 */

namespace Racketmanager;

/** @var string $tournament_name */
/** @var object $player */
/** @var string $tournament_url */
/** @var string $tournament_link */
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
$contact_email   = $vm->contact_email ?? '';
$action_url      = $vm->action_url ?? '';
$email_subject   = $vm->email_subject ?? ( __( 'Tournament Entry Payment Required', 'racketmanager' ) . ' - ' . ucfirst( $tournament_name ) );

require 'email-header.php';
$title_text  = __( 'Tournament Entry Payment Required', 'racketmanager' );
$title_level = '1';
require $title;

$salutation_link = is_object( $player ) && method_exists( $player, 'get_fullname' ) ? $player->get_fullname() : ( isset( $player->display_name ) ? $player->display_name : '' );
require $salutation;

$paragraph_text = sprintf(
/* translators: %s: tournament link */
    __( 'You have entered the %s tournament but have not yet completed payment for your entry.', 'racketmanager' ),
    $tournament_link
);
$paragraph_imbed = true;
require $paragraph;
$paragraph_imbed = false;

$paragraph_text = __( 'Please complete your payment to confirm your place in the tournament.', 'racketmanager' );
require $paragraph;

$action_link_text = __( 'Complete payment', 'racketmanager' );
require 'components/action-link.php';

require $hr;
if ( ! empty( $contact_email ) ) {
    require $contact;
}
require $closing;
require 'email-footer.php';
