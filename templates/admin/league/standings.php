<?php
declare( strict_types=1 );
/**
 * Competition settings standings administration panel
 *
 * @package Racketmanager_admin
 */

namespace Racketmanager;

use BackedEnum;
use Racketmanager\Admin\View_Models\Cup_Draw_Page_View_Model;
use Racketmanager\Admin\View_Models\League_Standings_Page_View_Model;
use Racketmanager\Admin\View_Models\Tournament_Draw_Page_View_Model;
use Racketmanager\Presentation\Presenters\League_Standings_Presenter;
use stdClass;

/** @var Tournament_Draw_Page_View_Model|Cup_Draw_Page_View_Model|League_Standings_Page_View_Model|stdClass $vm */
if ( isset( $vm ) && $vm instanceof Tournament_Draw_Page_View_Model ) {
    $league     = $vm->league;
    $tournament = $vm->tournament;
    $season     = $vm->season;
} elseif ( isset( $vm ) && $vm instanceof Cup_Draw_Page_View_Model ) {
    $league     = $vm->league;
    $tournament = null;
    $season     = $vm->season;
} else {
    $league     = $league ?? $vars['league'] ?? $vm->league;
    $tournament = $tournament ?? $vars['tournament'] ?? $vm->tournament ?? null;
    $season     = $season ?? $vars['season'] ?? $vm->season;
}
$teams = $teams ?? $vars['teams'] ?? $vm->teams;

/** @var object $league */
/** @var object $tournament */
/** @var string $season */
/** @var array $teams */
?>
<?php
$competition_type      = ( isset( $league->event->competition->type ) && $league->event->competition->type instanceof BackedEnum )
    ? $league->event->competition->type->value
    : (string) ( $league->event->competition->type ?? '' );
$is_draw_context       = ( isset( $vm ) && ( $vm instanceof Tournament_Draw_Page_View_Model || $vm instanceof Cup_Draw_Page_View_Model ) ) || ! empty( $tournament ) || 'draw' === ( $vm->view ?? ( $view ?? '' ) );
$standings_action_args = [];
if ( isset( $season ) ) {
    $standings_action_args['season'] = $season;
}

if ( isset( $tournament ) && ! empty( $tournament->id ) ) {
    $standings_action_args['tournament'] = (string) $tournament->id;
    if ( isset( $league->id ) ) {
        $standings_action_args['league'] = (string) $league->id;
    }
    $standings_action_url = Public_Api::manage_url( 'tournaments', 'draw', $standings_action_args );
} elseif ( $is_draw_context && 'cup' === $competition_type ) {
    if ( isset( $league->event->competition->id ) ) {
        $standings_action_args['competition_id'] = (string) $league->event->competition->id;
    }
    if ( isset( $league->id ) ) {
        $standings_action_args['league'] = (string) $league->id;
    }
    $standings_action_url = Public_Api::manage_url( 'cups', 'draw', $standings_action_args );
} else {
    if ( isset( $league->id ) ) {
        $standings_action_args['league_id'] = (string) $league->id;
    }
    $section              = $competition_type ? $competition_type . 's' : 'leagues';
    $standings_action_url = Public_Api::manage_url( $section, 'league', $standings_action_args );
}
?>
<form id="teams-filter" action="<?php echo esc_url( $standings_action_url ); ?>" method="post" name="standings">
    <input type="hidden" name="js-active" value="0" class="js-active" />
    <input type="hidden" name="tab" value="preliminary" />
    <input type="hidden" name="season" value="<?php echo esc_html( $season ); ?>" />
    <?php wp_nonce_field( 'racketmanager_teams-bulk', 'racketmanager_nonce' ); ?>
    <div class="row gx-3 mb-3 align-items-center">
        <!-- Bulk Actions -->
        <div class="col-auto">
            <label>
                <select class="form-select" name="action">
                    <option value="-1" selected><?php esc_html_e( 'Bulk Actions', 'racketmanager' ); ?></option>
                    <option value="delete"><?php esc_html_e( 'Delete', 'racketmanager' ); ?></option>
                    <option value="withdraw"><?php esc_html_e( 'Withdraw', 'racketmanager' ); ?></option>
                </select>
            </label>
        </div>
        <div class="col-auto">
            <button name="doAction" id="doAction" class="btn btn-secondary"><?php esc_html_e( 'Apply', 'racketmanager' ); ?></button>
        </div>
    </div>
    <table id="standings" class="table table-striped table-borderless" aria-describedby="<?php esc_html_e( 'Standings table', 'racketmanager' ); ?>">
        <thead class="table-dark">
            <tr>
                <th scope="col" class="check-column">
                    <label for="check-all-teams" class="visually-hidden"><?php esc_html_e( 'Check all', 'racketmanager' ); ?></label><input type="checkbox" id="check-all-teams" data-action="check-all" data-target="teams-filter" />
                </th>
                <th class="column-num" scope="col"><?php esc_html_e( 'Rank', 'racketmanager' ); ?></th>
                <?php
                if ( ! $league->event->competition->is_championship ) {
                    ?>
                    <th class="column-num" scope="col">&#160;</th><?php } ?>
                <th scope="col"><?php esc_html_e( 'Team', 'racketmanager' ); ?></th>
                <?php
                if ( $league->event->competition->is_championship ) {
                    ?>
                    <th scope="col"><?php esc_html_e( 'Rating', 'racketmanager' ); ?></th>
                    <?php
                } else {
                    if ( ! empty( $league->groups ) ) {
                        ?>
                        <th class="column-num" scope="col"><?php esc_html_e( 'Group', 'racketmanager' ); ?></th>
                        <?php
                    }
                    if ( isset( $league->standings['pld'] ) && 1 === $league->standings['pld'] ) {
                        ?>
                        <th class="column-num" scope="col"><?php esc_html_e( 'Pld', 'racketmanager' ); ?></th>
                        <?php
                    }
                    if ( isset( $league->standings['won'] ) && 1 === $league->standings['won'] ) {
                        ?>
                        <th class="column-num" scope="col"><?php esc_html_e( 'W', 'racketmanager' ); ?></th>
                        <?php
                    }
                    if ( isset( $league->standings['tie'] ) && 1 === $league->standings['tie'] ) {
                        ?>
                        <th class="column-num" scope="col"><?php esc_html_e( 'T', 'racketmanager' ); ?></th>
                        <?php
                    }
                    if ( isset( $league->standings['lost'] ) && 1 === $league->standings['lost'] ) {
                        ?>
                        <th class="column-num" scope="col"><?php esc_html_e( 'L', 'racketmanager' ); ?></th>
                        <?php
                    }
                    if ( isset( $league->standings['winPercent'] ) && 1 === $league->standings['winPercent'] ) {
                        ?>
                        <th class="column-num" scope="col"><?php esc_html_e( 'PCT', 'racketmanager' ); ?></th>
                        <?php
                    }
                    if ( ! empty( $league->standings['sets'] ) ) {
                        ?>
                        <th class="column-num" scope="col">
                            <?php esc_html_e( 'Sets', 'racketmanager' ); ?>
                        </th>
                        <?php
                    }
                    if ( ! empty( $league->standings['games'] ) ) {
                        ?>
                        <th class="column-num" scope="col">
                            <?php esc_html_e( 'Games', 'racketmanager' ); ?>
                        </th>
                        <?php
                    }
                    ?>
                    <th class="column-num" scope="col"><?php esc_html_e( 'Pts', 'racketmanager' ); ?></th>
                    <th class="column-num" scope="col"><?php esc_html_e( '+/- Points', 'racketmanager' ); ?></th>
                    <th class="column-num" scope="col"><?php esc_html_e( 'ID', 'racketmanager' ); ?></th>
                    <?php
                }
                ?>
            </tr>
        </thead>
        <tbody id="the-list-standings" class="lm-form-table standings-table <?php echo ( 'manual' === $league->event->competition->settings['team_ranking'] ) ? 'sortable' : null; ?>">
            <?php
            $competition_type = $league->event->competition->type instanceof BackedEnum ? $league->event->competition->type->value : (string) ( $league->event->competition->type ?? '' );
            foreach ( $teams as $i => $team ) {
                $class     = null;
                $team_args = [
                    'league_id' => (string) $league->id,
                    'edit'      => (string) $team->id,
                ];
                if ( $league->is_championship ) {
                    if ( $i < $league->championship->num_seeds ) {
                        $class = 'seeded';
                    }
                    if ( $league->event->competition->is_player_entry && isset( $tournament ) && $tournament ) {
                        $team_args['tournament'] = (string) $tournament->id;
                    }
                }
                $team_link = Public_Api::manage_url( $competition_type . 's', 'team', $team_args );
                ?>
                <tr class="<?php echo esc_html( $class ); ?>" id="team_<?php echo esc_html( $team->id ); ?>">
                    <th scope="row" class="check-column">
                        <input type="hidden" name="team_id[<?php echo esc_html( $team->id ); ?>]" value="<?php echo esc_html( $team->id ); ?>" />
                        <label for="team-<?php echo esc_html( $team->id ); ?>" class="visually-hidden"><?php esc_html_e( 'Check', 'racketmanager' ); ?></label><input type="checkbox" value="<?php echo esc_html( $team->id ); ?>" name="team[<?php echo esc_html( $team->id ); ?>]" id="team-<?php echo esc_html( $team->id ); ?>" />
                    </th>
                    <td class="column-num">
                        <?php
                        if ( 'manual' === $league->event->competition->settings['team_ranking'] ) {
                            ?>
                            <label for="rank_<?php echo esc_html( $team->team_id ); ?>" class="visually-hidden"><?php esc_html_e( 'Rank', 'racketmanager' ); ?></label><input type="text" name="rank[<?php echo esc_html( $team->team_id ); ?>]" size="2" id="rank_<?php echo esc_html( $team->team_id ); ?>" class="rank-input" value="<?php echo esc_html( $team->rank ); ?>" /><input type="hidden" name="table_id[<?php echo esc_html( $team->id ); ?>]" value="<?php echo esc_html( $team->id ); ?>" />
                            <?php
                        } else {
                            echo esc_html( $i + 1 );// team rank.
                        }
                        ?>
                    </td>
                    <?php
                    if ( ! $league->event->competition->is_championship ) {
                        ?>
                        <td class="column-num">
                            <?php echo esc_html( $team->status ); ?>
                        </td>
                        <?php
                    }
                    ?>
                    <td>
                        <a href="<?php echo esc_url( $team_link ); ?>">
                            <?php
                            $is_withdrawn = false;
                            if ( method_exists( $team, 'get_profile_enum' ) ) {
                                $is_withdrawn = true === $team->get_profile_enum()?->is_withdrawn();
                            } elseif ( isset( $team->profile ) ) {
                                $is_withdrawn = is_object( $team->profile ) && method_exists( $team->profile, 'is_withdrawn' )
                                    ? $team->profile->is_withdrawn()
                                    : '3' === (string) $team->profile;
                            }
                            if ( $is_withdrawn ) {
                                $title_text = $team->title . ' ' . __( 'has withdrawn', 'racketmanager' );
                                ?>
                                <s aria-label="<?php echo esc_attr( $title_text ); ?>" data-bs-toggle="tooltip" data-bs-placement="right" title="<?php echo esc_attr( $title_text ); ?>">
                                <?php
                            }
                            echo esc_html( $team->team_name ?? $team->title );
                            ?>
                            <?php
                            if ( $is_withdrawn ) {
                                ?>
                                </s>
                                <?php
                            }
                            ?>
                        </a>
                    </td>
                    <?php
                    if ( ! empty( $league->groups ) && $league->event->competition->is_championship ) {
                        ?>
                        <td class="column-num"><?php echo esc_html( $team->group ); ?></td>
                        <?php
                    }
                    if ( $league->event->competition->is_championship ) {
                        ?>
                        <td class="column-num"><?php echo esc_html( $team->rating ); ?></td>
                        <input type="hidden" name="rating_points[<?php echo esc_html( $team->id ); ?>]" value="<?php echo esc_html( $team->rating ); ?>" />
                        <?php
                    }
                    if ( ! $league->event->competition->is_championship ) {
                        if ( 'manual' !== $league->point_rule ) {
                            if ( isset( $league->standings['pld'] ) && 1 === $league->standings['pld'] ) {
                                ?>
                                <td class="column-num"><?php echo esc_html( $team->done_matches ); ?></td>
                                <?php
                            }
                            if ( isset( $league->standings['won'] ) && 1 === $league->standings['won'] ) {
                                ?>
                                <td class="column-num"><?php echo esc_html( $team->won_matches ); ?></td>
                                <?php
                            }
                            if ( isset( $league->standings['tie'] ) && 1 === $league->standings['tie'] ) {
                                ?>
                                <td class="column-num"><?php echo esc_html( $team->draw_matches ); ?></td>
                                <?php
                            }
                            if ( isset( $league->standings['lost'] ) && 1 === $league->standings['lost'] ) {
                                ?>
                                <td class="column-num"><?php echo esc_html( $team->lost_matches ); ?></td>
                                <?php
                            }
                            if ( isset( $league->standings['winPercent'] ) && 1 === $league->standings['winPercent'] ) {
                                ?>
                                <td class="column-num"><?php echo esc_html( $team->win_percent ); ?></td>
                                <?php
                            }
                        } else {
                            ?>
                            <td class="column-num">
                                <?php
                                if ( 1 === $league->standings['pld'] ) {
                                    ?>
                                    <label class="visually-hidden"><?php esc_html_e( 'Played matches', 'racketmanager' ); ?>
                                        <input type="text" size="2" name="num_done_matches[<?php echo esc_html( $team->id ); ?>]" value="<?php echo esc_html( $team->done_matches ); ?>" />
                                    </label>
                                    <?php
                                } else {
                                    ?>
                                    <input type="hidden" name="num_done_matches[<?php echo esc_html( $team->id ); ?>]" value="0" />
                                    <?php
                                }
                                ?>
                            </td>
                            <td class="column-num">
                                <?php
                                if ( 1 === $league->standings['won'] ) {
                                    ?>
                                    <label class="visually-hidden">" <?php esc_html_e( 'Won matches', 'racketmanager' ); ?>
                                        <input type="text" size="2" name="num_won_matches[<?php echo esc_html( $team->id ); ?>]" value="<?php echo esc_html( $team->won_matches ); ?>" />
                                    </label>
                                    <?php
                                } else {
                                    ?>
                                    <input type="hidden" name="num_won_matches[<?php echo esc_html( $team->id ); ?>]" value="0" />
                                    <?php
                                }
                                ?>
                            </td>
                            <td class="column-num">
                                <?php
                                if ( 1 === $league->standings['tie'] ) {
                                    ?>
                                    <label class="visually-hidden">" <?php esc_html_e( 'Drawn matches', 'racketmanager' ); ?>
                                        <input type="text" size="2" name="num_draw_matches[<?php echo esc_html( $team->id ); ?>]" value="<?php echo esc_html( $team->draw_matches ); ?>" />
                                    </label>
                                    <?php
                                } else {
                                    ?>
                                    <input type="hidden" name="num_draw_matches[<?php echo esc_html( $team->id ); ?>]" value="0" />
                                    <?php
                                }
                                ?>
                            </td>
                            <td class="column-num">
                                <?php
                                if ( 1 === $league->standings['lost'] ) {
                                    ?>
                                    <label class="visually-hidden">" <?php esc_html_e( 'Lost matches', 'racketmanager' ); ?>>
                                        <input type="text" size="2" name="num_lost_matches[<?php echo esc_html( $team->id ); ?>]" value="<?php echo esc_html( $team->lost_matches ); ?>" />
                                    </label>
                                    <?php
                                } else {
                                    ?>
                                    <input type="hidden" name="num_lost_matches[<?php echo esc_html( $team->id ); ?>]" value="0" />
                                    <?php
                                }
                                ?>
                            </td>
                            <?php
                        }
                        if ( ! empty( $league->standings['sets'] ) ) {
                            ?>
                            <td class="column-num">
                                <?php echo esc_html( $team->sets_won . '-' . $team->sets_allowed ); ?>
                            </td>
                            <?php
                        }
                        if ( ! empty( $league->standings['games'] ) ) {
                            ?>
                            <td class="column-num">
                                <?php echo esc_html( $team->games_won . '-' . $team->games_allowed ); ?>
                            </td>
                            <?php
                        }
                        ?>
                        <?php do_action( 'racketmanager_standings_columns_' . $league->sport, $team, $league->point_rule ); ?>
                        <?php
                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        echo League_Standings_Presenter::render_custom_standings_columns( $league, $team, $league->point_rule );
                        ?>
                        <td class="column-num">
                            <?php
                            if ( 'manual' !== $league->point_rule ) {
                                ?>
                                <?php echo esc_html( sprintf( $league->point_format, $team->points_plus, $team->points_minus ) ); ?>
                                <?php
                            } else {
                                ?>
                                <label class="visually-hidden">" <?php esc_html_e( 'Points plus', 'racketmanager' ); ?>
                                    <input type="text" size="2" name="points_plus[<?php echo esc_html( $team->id ); ?>]" value="<?php echo esc_html( $team->points_plus ); ?>" />
                                </label> : <label class="visually-hidden">" <?php esc_html_e( 'Points minus', 'racketmanager' ); ?>
                                    <input type="text" size="2" name="points_minus[<?php echo esc_html( $team->id ); ?>]" value="<?php echo esc_html( $team->points_minus ); ?>" />
                                </label>
                                <?php
                            }
                            ?>
                        </td>
                        <td class="column-num">
                            <label for="add_points_<?php echo esc_html( $team->id ); ?>" class="visually-hidden"><?php esc_html_e( 'Add points', 'racketmanager' ); ?></label><input type="text" size="3" style="text-align: center;" id="add_points_<?php echo esc_html( $team->id ); ?>" name="add_points[<?php echo esc_html( $team->id ); ?>]" value="<?php echo esc_html( $team->add_points ); ?>" data-action="save-add-points" data-table-id="<?php echo esc_attr( $team->table_id ); ?>" />
                            <span class="loading" id="loading_<?php echo esc_html( $team->table_id ); ?>"></span>
                            <span id="feedback_<?php echo esc_html( $team->table_id ); ?>"></span>
                        </td>
                        <td class="column-num">
                            <?php echo esc_html( $team->id ); ?>
                        </td>
                        <?php
                    }
                    ?>
                </tr>
                <?php
            }
            ?>
        </tbody>
    </table>
    <?php
    if ( isset( $league->event->competition->settings['team_ranking'] ) && 'manual' === $league->event->competition->settings['team_ranking'] && $league->event->competition->is_championship ) {
        ?>
        <script type='text/javascript'>
        </script>
        <?php
    }
    if ( isset( $league->point_rule ) && 'manual' === $league->point_rule ) {
        ?>
        <input type="hidden" name="updateLeague" value="teams_manual" />
        <input type="submit" value="<?php esc_html_e( 'Save Standings', 'racketmanager' ); ?>" class="btn btn-primary" />
        <?php
    }
    if ( isset( $league->event->competition->settings['team_ranking'] ) && 'manual' === $league->event->competition->settings['team_ranking'] ) {
        ?>
        <div class="mb-3">
            <input type="submit" name="saveRanking" value="<?php esc_html_e( 'Save Ranking', 'racketmanager' ); ?>" class="btn btn-primary" />
        </div>
        <div class="mb-3">
            <input type="submit" name="randomRanking" value="<?php esc_html_e( 'Random Rank', 'racketmanager' ); ?>" class="btn btn-secondary" />
            <input type="submit" name="ratingPointsRanking" value="<?php esc_html_e( 'Rating Points Rank', 'racketmanager' ); ?>" class="btn btn-secondary" />
        </div>
        <?php
    }
    if ( isset( $league->event->competition->settings['team_ranking'] ) && 'manual' !== $league->event->competition->settings['team_ranking'] ) {
        ?>
        <input type="submit" name="updateRanking" value="<?php esc_html_e( 'Update Ranking', 'racketmanager' ); ?>" class="btn btn-primary" />
        <?php
    }
    ?>
</form>
