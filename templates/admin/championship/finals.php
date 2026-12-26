<?php
/**
 * Finals administration panel
 *
 * @package Racketmanager_admin
 */

namespace Racketmanager;

use Racketmanager\Admin\View_Models\Cup_Draw_Page_View_Model;
use Racketmanager\Admin\View_Models\League_Standings_Page_View_Model;
use Racketmanager\Application\Admin\DTO\Tournament_Draw_Page_View_Model;
use Racketmanager\Domain\Scoring\Set_Score;
use stdClass;

/** @var Tournament_Draw_Page_View_Model|Cup_Draw_Page_View_Model|League_Standings_Page_View_Model|stdClass $vm */
// Read page and view generically from $vm or $vars before narrowing $vm.
$page = $vm->page ?? null; //phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
$view = $vm->view ?? null;

// Preferred input (when included from tournament draw): $vm.
$draw_vm = isset( $vm ) && ( $vm instanceof Tournament_Draw_Page_View_Model ) ? $vm : null;

// BC fallback: if $draw_vm isn't present, rely on locals set by the parent template or properties on $vm.
if ( $draw_vm ) {
    $league     = $draw_vm->league;
    $tournament = $draw_vm->tournament;
    $season     = $draw_vm->season;
} else {
    $league     = $league ?? ( $vm->league ?? null );
    $tournament = $tournament ?? ( $vm->tournament ?? null );
    $season     = $season ?? ( $vm->season ?? null );
}
$finals_season = ( null !== $season && '' !== (string) $season ) ? (string) $season : (string) ( $league->current_season['name'] ?? '' );

// Presented finals: from the draw view model, or supplied as $finals by the cup/league admin screens.
if ( ! empty( $draw_vm ) ) {
    $finals_list = $draw_vm->finals;
} elseif ( ! empty( $vm->finals ) ) {
    $finals_list = $vm->finals;
} elseif ( ! empty( $finals ) && is_array( $finals ) ) {
    $finals_list = $finals;
} else {
    $finals_list = array();
}

/** @var object $league */
/** @var object $tournament */
/** @var string|null $season */
/** @var string|null $page */
/** @var string|null $view */
?>
<?php
$finals_section = 'cups';
if ( ! empty( $tournament ) || 'racketmanager-tournaments' === $page ) {
    $finals_section = 'tournaments';
} elseif ( ! empty( $league->event->competition->is_league ) ) {
    $finals_section = 'leagues';
}
?>
<div class="championship-block">
    <div class="row justify-content-start gx-3 mb-3">
        <div class="col-auto mb-3 mb-md-0">
            <form action="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $finals_section, $view ?? 'draw' ) ); ?>" method="get" class="form-control">
                <?php if ( ! \Racketmanager\Public_Api::is_manage_portal_context() ) : ?>
                    <input type="hidden" name="page" value="<?php echo esc_html( $page ); ?>" />
                    <input type="hidden" name="view" value="<?php echo esc_html( $view ); ?>" />
                <?php endif; ?>
                <?php
                if ( empty( $tournament ) ) {
                    ?>
                    <input type="hidden" name="competition_id" value="<?php echo esc_attr( $league->event->competition->id ); ?>" />
                    <input type="hidden" name="league" value="<?php echo esc_html( $league->id ); ?>" />
                    <?php
                } else {
                    ?>
                    <input type="hidden" name="tournament" value="<?php echo esc_attr( $tournament->id ); ?>" />
                    <input type="hidden" name="league" value="<?php echo esc_html( $league->id ); ?>" />
                    <?php
                }
                ?>
                <input type="hidden" name="season" value="<?php echo esc_html( $finals_season ); ?>" />

                <label for="final" class="visually-hidden"><?php esc_html_e( 'Round', 'racketmanager' ); ?></label><select size="1" name="final" id="final">
                    <?php
                    foreach ( $finals_list as $final ) {
                        $final = (array) $final;
                        ?>
                        <option value="<?php echo esc_html( $final['key'] ); ?>" <?php selected( $league->championship->get_current_final_key(), $final['key'] ); ?>><?php echo esc_html( $final['name'] ); ?></option>
                        <?php
                    }
                    ?>
                </select>
                <input type="hidden" name="tab" value="fixtures" />
                <input type="submit" class="btn btn-secondary" value="<?php esc_html_e( 'Show', 'racketmanager' ); ?>" />
            </form>
        </div>
        <div class="col-12 col-md-auto">
            <form action="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $finals_section, 'fixtures' ) ); ?>" method="get" class="form-control">
                <?php if ( ! \Racketmanager\Public_Api::is_manage_portal_context() ) : ?>
                    <input type="hidden" name="page" value="<?php echo esc_html( $page ); ?>" />
                    <input type="hidden" name="view" value="fixtures" />
                <?php endif; ?>
                <?php
                if ( empty( $tournament ) ) {
                    ?>
                    <input type="hidden" name="competition_id" value="<?php echo esc_attr( $league->event->competition->id ); ?>" />
                    <?php
                } else {
                    ?>
                    <input type="hidden" name="tournament" value="<?php echo esc_attr( $tournament->id ); ?>" />
                    <?php
                }
                ?>
                <input type="hidden" name="league_id" value="<?php echo esc_html( $league->id ); ?>" />
                <input type="hidden" name="season" value="<?php echo esc_html( $finals_season ); ?>" />

                <!-- Bulk Actions -->
                <label>
                    <select name="mode" size="1">
                        <option value="-1" selected="selected"><?php esc_html_e( 'Actions', 'racketmanager' ); ?></option>
                        <option value="edit"><?php esc_html_e( 'Edit fixtures', 'racketmanager' ); ?></option>
                    </select>
                </label>

                <label for="final1" class="visually-hidden"><?php esc_html_e( 'Round', 'racketmanager' ); ?></label><select size="1" name="final" id="final1">
                    <?php
                    foreach ( $finals_list as $final ) {
                        $final = (array) $final;
                        ?>
                        <option value="<?php echo esc_html( $final['key'] ); ?>"><?php echo esc_html( $final['name'] ); ?></option>
                        <?php
                    }
                    ?>
                </select>
                <input type="hidden" name="tab" value="fixtures" />
                <input type="submit" class="btn btn-secondary" value="<?php esc_html_e( 'Go', 'racketmanager' ); ?>" />
            </form>
        </div>
    </div>
    <?php
    $final             = array();
    $current_final_key = $league->championship->get_current_final_key();
    foreach ( $finals_list as $f ) {
        if ( is_object( $f ) && $f->key === $current_final_key ) {
            $final = (array) $f;
            break;
        } elseif ( is_array( $f ) && ( $f['key'] ?? '' ) === $current_final_key ) {
            $final = $f;
            break;
        }
    }
    ?>
    <?php
    $fixtures         = $final['fixtures'] ?? array();
    $finals_post_args = [
        'league_id' => (string) $league->id,
        'season'    => $finals_season,
    ];
    if ( 'tournaments' === $finals_section && ! empty( $tournament ) ) {
        $finals_post_args['tournament'] = (string) $tournament->id;
        $finals_post_args['league']     = (string) $league->id;
    } elseif ( 'cups' === $finals_section && isset( $league->event->competition->id ) ) {
        $finals_post_args['competition_id'] = (string) $league->event->competition->id;
        $finals_post_args['league']         = (string) $league->id;
    }
    ?>

    <form method="post" action="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $finals_section, $view ?? 'draw', $finals_post_args ) ); ?>">
        <?php wp_nonce_field( 'racketmanager_update-finals', 'racketmanager_nonce' ); ?>
        <input type="hidden" name="league_id" value="<?php echo esc_html( $league->id ); ?>" />
        <input type="hidden" name="season" value="<?php echo esc_html( $finals_season ); ?>" />
        <input type="hidden" name="round" value="<?php echo empty( $final['round'] ) ? null : esc_html( $final['round'] ); ?>" />
        <input type="hidden" name="tab" value="fixtures" />
        <input type="hidden" name="action" value="updateFinalResults" />

        <?php
        if ( $fixtures ) {
            ?>
            <table class="table table-striped table-borderless" aria-describedby="<?php esc_html_e( 'Finals', 'racketmanager' ); ?>">
                <thead>
                    <tr>
                        <th><?php esc_html_e( '#', 'racketmanager' ); ?></th>
                        <th><?php esc_html_e( 'ID', 'racketmanager' ); ?></th>
                        <th><?php esc_html_e( 'Date', 'racketmanager' ); ?></th>
                        <th style="text-align: center;"><?php esc_html_e( 'Fixture', 'racketmanager' ); ?></th>
                        <th><?php esc_html_e( 'Location', 'racketmanager' ); ?></th>
                        <?php
                        if ( $league->event->competition->is_team_entry ) {
                            ?>
                            <th><?php esc_html_e( 'Begin', 'racketmanager' ); ?></th>
                            <?php
                        }
                        if ( isset( $league->num_rubbers ) && $league->num_rubbers > 0 ) {
                            ?>
                            <th><?php echo esc_html__( 'Rubbers', 'racketmanager' ); ?></th>
                            <?php
                        } else {
                            ?>
                            <th colspan="<?php echo esc_html( $league->num_sets ); ?>" style="text-align: center;"><?php echo esc_html__( 'Sets', 'racketmanager' ); ?></th>
                            <?php
                        }
                        ?>
                        <th class="score"><?php esc_html_e( 'Score', 'racketmanager' ); ?></th>
                    </tr>
                </thead>
                <tbody id="the-list-<?php echo isset( $final['key'] ) ? esc_html( $final['key'] ) : ''; ?>" class="lm-form-table">
                    <?php
                    $m = 1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
                    foreach ( $fixtures as $fixture_details ) {
                        $match              = $fixture_details->fixture;
                        $league             = $fixture_details->league;
                        $event              = $fixture_details->event;
                        $competition        = $fixture_details->competition;
                        $home_team          = $fixture_details->home_team;
                        $away_team          = $fixture_details->away_team;
                        $match_link         = $fixture_details->match_link ?? '#';
                        $formatted_date     = $fixture_details->formatted_date ?? 'N/A';
                        $formatted_time     = $fixture_details->formatted_time ?? 'N/A';
                        $formatted_location = $fixture_details->formatted_location ?? 'N/A';
                        $teams_label        = $fixture_details->teams_label ?? '';
                        ?>
                        <tr class="">
                            <td>
                                <?php echo esc_html( $m ); ?><input type="hidden" name="fixtures[<?php echo esc_html( $match->id ); ?>]" value="<?php echo esc_html( $match->id ); ?>" /><input type="hidden" name="home_team[<?php echo esc_html( $match->id ); ?>]" value="<?php echo esc_html( $match->home_team ); ?>" /><input type="hidden" name="away_team[<?php echo esc_html( $match->id ); ?>]" value="<?php echo esc_html( $match->away_team ); ?>" />
                            </td>
                            <td>
                                <?php echo esc_html( $match->id ); ?>
                            </td>
                            <td>
                                <?php echo esc_html( $formatted_date ); ?>
                            </td>
                            <td class="match-title">
                                <a href="<?php echo esc_html( $match_link ); ?>">
                                    <?php echo esc_html( $teams_label ); ?>
                                </a>
                            </td>
                            <td class="match-location">
                                <?php echo esc_html( $formatted_location ); ?>
                            </td>
                            <?php
                            if ( $league->event->competition->is_team_entry ) {
                                ?>
                                <td>
                                    <?php echo esc_html( $formatted_time ); ?>
                                </td>
                                <?php
                            }
                            if ( ! empty( $league->num_rubbers ) ) {
                                ?>
                                <td>
                                    <?php
                                    if ( is_numeric( $match->home_team ) && is_numeric( $match->away_team ) && '-1' !== $match->home_team && '-1' !== $match->away_team ) {
                                        ?>
                                        <a class="btn btn-secondary" href="<?php echo esc_attr( $match->link ); ?>result/"><?php esc_html_e( 'View match', 'racketmanager' ); ?></a>
                                        <?php
                                    }
                                    ?>
                                </td>
                                <?php
                            } else {
                                $sets = empty( $match->custom['sets'] ) ? array() : $match->custom['sets'];
                                for ( $i = 1; $i <= $league->num_sets; $i++ ) {
                                    $set   = $sets[ $i ] ?? array();
                                    $p1    = '';
                                    $p2    = '';
                                    $tb    = '';
                                    $score = Set_Score::from( $set );
                                    if ( $score instanceof Set_Score ) {
                                        $p1 = $score->get_home_games();
                                        $p2 = $score->get_away_games();
                                        $tb = $score->get_home_tiebreak() ?? $score->get_away_tiebreak() ?? '';
                                    } elseif ( is_array( $set ) ) {
                                        $p1 = $set['player1'] ?? '';
                                        $p2 = $set['player2'] ?? '';
                                        $tb = $set['tiebreak'] ?? '';
                                    }
                                    ?>
                                    <td>
                                        <label for="set_<?php echo esc_html( $match->id ); ?>_<?php echo esc_html( $i ); ?>_player1" class="visually-hidden"><?php esc_html_e( 'Player 1 games', 'racketmanager' ); ?></label><input class="points" type="text" size="2" id="set_<?php echo esc_html( $match->id ); ?>_<?php echo esc_html( $i ); ?>_player1" name="custom[<?php echo esc_html( $match->id ); ?>][sets][<?php echo esc_html( $i ); ?>][player1]" value="<?php echo esc_html( $p1 ); ?>" />
                                        <span>:</span>
                                        <label for="set_<?php echo esc_html( $match->id ); ?>_<?php echo esc_html( $i ); ?>_player2" class="visually-hidden"><?php esc_html_e( 'Player 2 games', 'racketmanager' ); ?></label><input class="points" type="text" size="2" id="set_<?php echo esc_html( $match->id ); ?>_<?php echo esc_html( $i ); ?>_player2" name="custom[<?php echo esc_html( $match->id ); ?>][sets][<?php echo esc_html( $i ); ?>][player2]" value="<?php echo esc_html( $p2 ); ?>" />
                                        <br>
                                        <label for="set_<?php echo esc_html( $match->id ); ?>_<?php echo esc_html( $i ); ?>_tiebreak" class="visually-hidden"><?php esc_html_e( 'Tiebreak', 'racketmanager' ); ?></label><input class="points tie-break" type="text" size="2" id="set_<?php echo esc_html( $match->id ); ?>_<?php echo esc_html( $i ); ?>_tiebreak" name="custom[<?php echo esc_html( $match->id ); ?>][sets][<?php echo esc_html( $i ); ?>][tiebreak]" value="<?php echo esc_html( $tb ); ?>" />
                                    </td>
                                    <?php
                                }
                            }
                            ?>
                            <td class="score">
                                <label for="home_points-<?php echo esc_html( $match->id ); ?>" class="visually-hidden"><?php esc_html_e( 'Player 1 score', 'racketmanager' ); ?></label><input class="points" type="text" size="2" style="text-align: center;" id="home_points-<?php echo esc_html( $match->id ); ?>" name="home_points[<?php echo esc_html( $match->id ); ?>]" value="<?php echo ( isset( $match->home_points ) ) ? esc_html( sprintf( '%g', $match->home_points ) ) : ''; ?>" /> :
                                <label for="away_points-<?php echo esc_html( $match->id ); ?>" class="visually-hidden"><?php esc_html_e( 'Player 2 score', 'racketmanager' ); ?></label><input class="points" type="text" size="2" style="text-align: center;" id="away_points-<?php echo esc_html( $match->id ); ?>" name="away_points[<?php echo esc_html( $match->id ); ?>]" value="<?php echo ( isset( $match->away_points ) ) ? esc_html( sprintf( '%g', $match->away_points ) ) : ''; ?>" />
                            </td>
                        </tr>
                        <?php
                        ++$m;
                    }
                    ?>
                </tbody>
            </table>
            <button class="btn btn-primary"><?php esc_html_e( 'Save Results', 'racketmanager' ); ?></button>
            <?php
        }
        ?>
    </form>
</div>
