<?php
/**
 * Admin screen for tournament entries player lists.
 *
 * @package Racketmanager/Templates/Admin
 */

namespace Racketmanager;

// Input: a child $vm built by admin/tournament/entries (tournament, player_list, player_entry_urls, entered).

$tournament        = $vm->tournament ?? null;
$player_entry_urls = $vm->player_entry_urls ?? array();
$player_list       = $vm->player_list ?? array();

/** @var array  $player_list */
/** @var object $tournament */
foreach ( $player_list as $players ) {
    foreach ( $players as $player ) {
        $display_name = is_object( $player ) ? (string) ( $player->display_name ?? '' ) : (string) ( $player['display_name'] ?? '' );
        $player_key   = $display_name ?: (string) ( is_object( $player ) ? ( $player->id ?? ( isset( $player->ID ) ? $player->ID : '' ) ) : ( $player['id'] ?? '' ) );
        $player_id    = (string) ( is_object( $player ) ? ( $player->id ?? ( isset( $player->ID ) ? $player->ID : '' ) ) : ( $player['id'] ?? '' ) );
        $entry_url    = $player_entry_urls[ $player_key ] ?? ( isset( $player_entry_urls[ $player_id ] ) ? $player_entry_urls[ $player_id ] : '' );
        ?>
        <tr>
            <td>
                <?php if ( '' !== $entry_url ) : ?>
                    <a href="<?php echo esc_url( $entry_url ); ?>"><?php echo esc_html( $display_name ); ?></a>
                <?php else : ?>
                    <?php echo esc_html( $display_name ); ?>
                <?php endif; ?>
            </td>
        </tr>
        <?php
    }
}
