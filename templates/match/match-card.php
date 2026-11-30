<?php
/**
 * Match card template
 *
 * @package Racketmanager/Templates
 */

namespace Racketmanager;

use Racketmanager\Domain\Competition\Final_Round_Lookup;
use Racketmanager\Domain\DTO\Fixture\Fixture_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture;

/** @var Fixture_Details_DTO $dto */
/** @var Fixture $match */
/** @var string|null $date_display */
/** @var object|string $sponsor_html */
$dto          = $dto ?? $vars['dto'] ?? $vm->dto ?? null;
$match        = $match ?? $vars['match'] ?? $vm->match ?? $dto?->fixture ?? null;
$date_display = $date_display ?? $vars['date_display'] ?? $vm->date_display ?? null;
$sponsor_html = $sponsor_html ?? $vars['sponsor_html'] ?? $vm->sponsor_html ?? '';
if ( ! $dto || ! $match ) {
    return;
}
?>
<div id="matchRubbers" class="rubber-block">
    <div id="matchHeader">
        <div class="leagueTitle"><?php echo esc_html( $dto->league_name ?? $dto->league->name ?? $dto->league->title ?? '' ); ?></div>
        <div class="matchDate"><?php echo esc_html( (string) ( $date_display ?? '' ) ); ?></div>
        <div class="matchday">
            <?php
            if ( $dto->competition->is_championship ) {
                echo esc_html( (string) Final_Round_Lookup::name( $match->get_final(), '__' ) );
            } else {
                echo 'Week' . esc_html( $match->get_match_day() );
            }
            ?>
        </div>
        <div class="matchTitle">
            <?php
            if ( ! $dto->competition->is_championship ) {
                echo esc_html( $dto->fixture_title );
            }
            ?>
        </div>
    </div>
    <form id="match-view" action="#" method="post">
        <?php wp_nonce_field( 'rubbers-match' ); ?>

        <table class="table table-bordered">
        <caption><?php esc_html_e( 'Match card', 'racketmanager' ); ?></caption>
            <thead class="table-dark">
                <tr>
                    <th style="text-align: center;" colspan="1"><?php esc_html_e( 'Team', 'racketmanager' ); ?></th>
                    <th style="text-align: center;" colspan="<?php echo esc_html( $dto->league->num_sets ); ?>"><?php esc_html_e( 'Sets', 'racketmanager' ); ?></th>
                    <th style="text-align: center;" colspan="1"><?php esc_html_e( 'Team', 'racketmanager' ); ?></th>
                </tr>
            </thead>
            <tbody class="rubber-table" id="the-list-rubbers-<?php echo esc_html( $match->get_id() ); ?>" >

                <tr class="rtr">
                    <td class="rtd">
                        <?php echo esc_html( $dto->home_team ? $dto->home_team->team->get_name() : '' ); ?>
                    </td>

                    <?php for ( $i = 1; $i <= $dto->league->num_sets; $i++ ) { ?>
                        <td class="rtd">
                            <label for="set_<?php echo esc_html( $i ); ?>_player1" class="visually-hidden"><?php esc_html_e( 'Player 1 games', 'racketmanager' ); ?></label><input class="points" type="text" size="2" id="set_<?php echo esc_html( $i ); ?>_player1" name="custom[sets][<?php echo esc_html( $i ); ?>][player1]" />
                            :
                            <label for="set_<?php echo esc_html( $i ); ?>_player2" class="visually-hidden"><?php esc_html_e( 'Player 2 games', 'racketmanager' ); ?></label><input class="points" type="text" size="2" id="set_<?php echo esc_html( $i ); ?>_player2" name="custom[sets][<?php echo esc_html( $i ); ?>][player2]" />
                        </td>
                    <?php } ?>

                    <td class="rtd">
                        <?php echo esc_html( $dto->away_team ? $dto->away_team->team->get_name() : '' ); ?>
                    </td>
                </tr>
                <tr>
                    <td class="rtd">
                        <label for="home_sig" class="visually-hidden"><?php esc_html_e( 'Home signature', 'racketmanager' ); ?></label><input class="player" name="home_sig" id="home_sig" placeholder="Home Captain Signature" />
                    </td>
                    <td colspan="<?php echo intval( $dto->league->num_sets ); ?>" class="rtd" style="text-align: center;">
                        <label for="home_points" class="visually-hidden"><?php esc_html_e( 'Home points', 'racketmanager' ); ?></label><input class="points" type="text" size="2" id="home_points" name="home_points" />
                        :
                        <label for="away_points" class="visually-hidden"><?php esc_html_e( 'Away points', 'racketmanager' ); ?></label><input class="points" type="text" size="2" id="away_points" name="away_points" />
                    </td>
                    <td class="rtd">
                        <label for="away_sig" class="visually-hidden"><?php esc_html_e( 'Home signature', 'racketmanager' ); ?></label><input class="player" name="away_sig" id="away_sig" placeholder="Away Captain Signature" />
                    </td>
                </tr>
            </tbody>
        </table>
    </form>
    <?php echo $sponsor_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
