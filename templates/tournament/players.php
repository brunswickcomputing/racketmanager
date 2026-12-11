<?php
/**
 * Template for tournament players
 *
 * @package Racketmanager/Templates
 */

namespace Racketmanager;

use Racketmanager\Domain\Tournament\Tournament;

/** @var Tournament $tournament */
/** @var array $tournament_players */
$tournament = $tournament ?? $vm->tournament ?? null;
if ( ! $tournament ) {
    return;
}
$tournament_player = $tournament_player ?? $vm->tournament_player ?? null;
$player_link        = $player_link ?? $vm->player_link ?? '';
$player_links       = $player_links ?? $vm->player_links ?? [];
$player_presenter   = $player_presenter ?? $vm->player_presenter ?? null;
$tournament_players = $tournament_players ?? $vm->tournament_players ?? array();
?>
<div class="container">
    <?php
    if ( empty( $tournament_player ) ) {
        if ( ! empty( $tournament_players ) ) {
            $player_list = $tournament_players;
            ( static function ( object $vm ): void {
                require RACKETMANAGER_PATH . 'templates/includes/player-list-names.php';
            } )(
                (object) array(
                    'player_list'      => $player_list,
                    'player_link'      => $player_link,
                    'player_links'     => $player_links,
                    'player_presenter' => $player_presenter,
                    'tournament'       => $tournament ?? null,
                    'competition'      => $competition ?? null,
                    'event'            => $event ?? null,
                )
            );
        }
    } else {
        require 'player.php';
    }
    ?>
</div>
