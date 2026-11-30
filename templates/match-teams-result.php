<?php
/**
 * Template for match for teams
 *
 * @deprecated 10.0.0 Orphan template (no caller in plugin source). Retained ONLY as a legacy
 * compatibility exception for custom themes; scheduled for removal in 11.0.0.
 *
 * @package Racketmanager/Templates
 */

namespace Racketmanager;

if ( function_exists( '_deprecated_file' ) ) {
    _deprecated_file( __FILE__, '10.0.0', null, 'Orphan template retained for custom theme backward compatibility; scheduled for removal in 11.0.0.' );
}

use Racketmanager\Domain\Scoring\Set_Score;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Domain\Match\Set_Type_Rules;
use Racketmanager\Domain\Shared\Seo_Slug;
use function get_userdata;

/** @var object $match */
/** @var string $match_type */
/** @var object $is_update_allowed */
$tournament             = $vars['tournament'] ?? $vm->tournament ?? $tournament ?? null;
$match                  = $vars['match'] ?? $vm->match ?? $match ?? null;
$match_type             = $vars['match_type'] ?? $vm->match_type ?? $match_type ?? '';
$is_update_allowed      = $vars['is_update_allowed'] ?? $vm->is_update_allowed ?? $is_update_allowed ?? (object) [
    'user_can_update'     => false,
    'user_type'           => '',
    'user_team'           => '',
    'match_approval_mode' => false,
    'match_update'        => false,
];
$home_club_player       = $vars['home_club_player'] ?? $vm->home_club_player ?? $home_club_player ?? [];
$away_club_player       = $vars['away_club_player'] ?? $vm->away_club_player ?? $away_club_player ?? [];
$club_players           = $vars['club_players'] ?? $vm->club_players ?? $club_players ?? [];
$approval_captain_names = $vars['approval_captain_names'] ?? ( isset( $vm ) ? ( $vm->approval_captain_names ?? null ) : null ) ?? $approval_captain_names ?? [];
if ( ! is_array( $approval_captain_names ) ) {
    $approval_captain_names = [];
}
if ( ! $match ) {
    return;
}
$resolve_user_display_name = static function ( mixed $user_id ): string {
    if ( empty( $user_id ) || ! function_exists( 'get_userdata' ) ) {
        return '';
    }
    $user = get_userdata( (int) $user_id );
    return ( is_object( $user ) && isset( $user->display_name ) ) ? $user->display_name : '';
};
$tournament_link           = empty( $tournament ) ? null : new Tournament_Presenter()->get_link( $tournament );
$league_slug               = Seo_Slug::encode( (string) ( $match->league->name ?? $match->league->title ?? '' ) );
$event_slug                = Seo_Slug::encode( (string) ( $match->league->event->name ?? '' ) );
$user_can_update           = $is_update_allowed->user_can_update ?? false;
$user_type                 = $is_update_allowed->user_type ?? '';
$user_team                 = $is_update_allowed->user_team ?? '';
$match_approval_mode       = $is_update_allowed->match_approval_mode ?? false;
$match_update              = $is_update_allowed->match_update ?? false;
$match_editable            = false;
if ( $user_can_update && ! $match_approval_mode ) {
    $match_editable = 'is-editable';
}
$opponents        = array( 'home', 'away' );
$opponent_players = array( 'player1', 'player2' );
$winner_set       = null;
if ( ! empty( $home_club_player['m'] ) ) {
    $club_players['home']['m'] = $home_club_player['m'];
} else {
    $club_players['home']['m'] = array();
}
if ( ! empty( $home_club_player['f'] ) ) {
    $club_players['home']['f'] = $home_club_player['f'];
} else {
    $club_players['home']['f'] = array();
}
if ( ! empty( $away_club_player['m'] ) ) {
    $club_players['away']['m'] = $away_club_player['m'];
} else {
    $club_players['away']['m'] = array();
}
if ( ! empty( $away_club_player['f'] ) ) {
    $club_players['away']['f'] = $away_club_player['f'];
} else {
    $club_players['away']['f'] = array();
}
$rubbers      = $match->get_rubbers();
$team         = null;
$team_status  = null;
$match_status = null;
if ( $match->is_walkover ) {
    if ( 'home' === $match->walkover ) {
        $match_status = 'walkover_player1';
    } else {
        $match_status = 'walkover_player2';
    }
} elseif ( $match->is_shared ) {
    $match_status = 'share';
} elseif ( $match->is_retired ) {
    if ( 'home' === $match->retired ) {
        $match_status = 'retired_player1';
    } else {
        $match_status = 'retired_player2';
    }
}
?>
    <div id="match-header" class="team-match-header module module--dark module--card">
        <?php echo match_header( $match->id, array( 'edit' => true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </div>
    <div class="page-content row">
        <div class="page-content__sidebar col-12 col-lg-4">
            <div class="row">
                <div class="col-12">
                    <div class="module module--card">
                        <div class="module__banner">
                            <h3 class="module__title">
                                <?php esc_html_e( 'How does it work?', 'racketmanager' ); ?>
                            </h3>
                        </div>
                        <div class="module__content">
                            <div class="module-container">
                                <h5 class="subheading">
                                    <?php esc_html_e( 'Results', 'racketmanager' ); ?>
                                </h5>
                                <ul class="list list--naked small-txt">
                                    <li class="list__item"><?php esc_html_e( "Only valid results are allowed. In the case of a non-played match, you can edit the status via the 'match status' button.", 'racketmanager' ); ?></li>
                                    <li class="list__item"><?php esc_html_e( 'You can also mark a rubber as walkover, retired or not played.', 'racketmanager' ); ?></li>
                                </ul>
                            </div>
                            <div class="module-container">
                                <h5 class="subheading">
                                    <?php esc_html_e( 'Players', 'racketmanager' ); ?>
                                </h5>
                                <ul class="list list--naked small-txt">
                                    <li class="list__item"><?php esc_html_e( 'You can add players to a match by choosing from the select list.', 'racketmanager' ); ?></li>
                                    <li class="list__item"><?php esc_html_e( "When the player is not yet in the list, you can choose the '* Unregistered player' and add the name of the missing player in the comments.", 'racketmanager' ); ?></li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="page-content__main col-12 col-lg-8">
            <div class="module module--card">
                <div class="module__banner">
                    <h3 class="module__title">
                        <?php esc_html_e( 'Rubber results', 'racketmanager' ); ?>
                    </h3>
                </div>
                <div class="module__content">
                    <div class="module-container">
                        <div id="viewMatchRubbers">
                            <?php require_once RACKETMANAGER_PATH . 'templates/includes/loading.php'; ?>
                            <div id="showMatchRubbers">
                                <div id="matchRubbers">
                                    <form id="form-match-<?php echo esc_attr( $match->id ); ?>" class="team-match-result" method="post">
                                        <?php wp_nonce_field( 'rubbers-match', 'racketmanager_nonce' ); ?>
                                        <input type="hidden" name="updated_form" value="new" />
                                        <input type="hidden" name="current_match_id" id="current_match_id" value="<?php echo esc_html( $match->id ); ?>" />
                                        <input type="hidden" name="new_match_status" id="match_status" value="<?php echo esc_html( $match_status ); ?>" />
                                        <div class="alert_rm" id="matchAlert" style="display:none;">
                                            <div class="alert__body">
                                                <div class="alert__body-inner" id="matchAlertResponse">
                                                </div>
                                            </div>
                                        </div>
                                        <?php
                                        if ( $match_editable || $match_approval_mode ) {
                                            if ( $match_approval_mode ) {
                                                $update_rubber = 'confirm';
                                                $action_text   = __( 'Confirm Result', 'racketmanager' );
                                            } elseif ( $match_update ) {
                                                $update_rubber = 'results';
                                                $action_text   = __( 'Update Result', 'racketmanager' );
                                            } else {
                                                $update_rubber = 'results';
                                                $action_text   = __( 'Save Result', 'racketmanager' );
                                            }
                                            $page_referrer = wp_get_referer();
                                            if ( ! $page_referrer ) {
                                                $comp_type     = isset( $match->league->event->competition ) && method_exists( $match->league->event->competition, 'get_type' ) ? $match->league->event->competition->get_type() : ( $match->league->event->competition->type ?? 'league' );
                                                $page_referrer = $comp_type . '/' . $league_slug . '/' . ( $match->season ?? '' ) . '/';
                                                if ( ! empty( $tournament ) ) {
                                                    $page_referrer = $tournament_link . 'matches/';
                                                }
                                            }
                                            ?>
                                            <div class="row mb-3">
                                                <div class="col-12 match__buttons">
                                                    <input type="hidden" name="updateRubber" id="updateRubber" value="<?php echo esc_html( $update_rubber ); ?>" />
                                                    <a tabindex="-1" class="btn btn-plain" type="button" id="cancelResultsTop" href="<?php echo esc_html( $page_referrer ); ?>"><?php esc_html_e( 'Cancel', 'racketmanager' ); ?></a>
                                                    <button tabindex="-1" class="btn btn-primary" type="button" id="updateRubberResultsTop" data-action="update-team-result"><?php echo esc_html( $action_text ); ?></button>
                                                </div>
                                            </div>
                                            <?php
                                        } else {
                                            ?>
                                            <div class="mb-3">
                                                <div class="alert_rm alert--warning">
                                                    <div class="alert__body">
                                                        <div class="alert__body-inner">
                                                            <span><?php esc_html_e( 'Unable to update match', 'racketmanager' ); ?></span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php
                                        }
                                        ?>
                                        <?php
                                        if ( ! empty( $match->home_captain ) || ! empty( $match->away_captain ) ) {
                                            ?>
                                            <div class="mt-3" id="approvals">
                                                <div class="match <?php echo esc_attr( $match_editable ); ?>">
                                                    <div class="match__header">
                                                        <ul class="match__header-title">
                                                            <li class="match__header-title-item">
                                                                <span class="nav-link__value"><?php esc_html_e( 'Approvals', 'racketmanager' ); ?></span>
                                                            </li>
                                                        </ul>
                                                    </div>
                                                    <div class="match__body">
                                                        <div class="match__row-wrapper">
                                                            <?php
                                                            foreach ( $opponents as $opponent ) {
                                                                ?>
                                                                <div class="match__row">
                                                                    <div class="match__row-title">
                                                                        <div class="match__row-title-header">
                                                                            <?php echo esc_html( $match->teams[ $opponent ]->title ); ?>
                                                                        </div>
                                                                        <div class="match__row-title-value">
                                                                            <?php
                                                                            $approval_captain = $opponent . '_captain';
                                                                            if ( isset( $match->$approval_captain ) ) {
                                                                                $captain_name = $approval_captain_names[ $opponent ]
                                                                                    ?? ( $match->captain_names[ $opponent ] ?? null )
                                                                                    ?? ( $match->approver_names[ $opponent ] ?? null )
                                                                                    ?? $resolve_user_display_name( $match->$approval_captain );
                                                                                ?>
                                                                                <span class="match__row-title-value-content">
                                                                                    <span class="nav-link__value"><?php echo esc_html( $captain_name ); ?></span>
                                                                                </span>
                                                                                <?php
                                                                            } else {
                                                                                if ( 'admin' !== $user_type && ( $opponent === $user_team || 'both' === $user_team ) ) {
                                                                                    $approval_options = array(
                                                                                        'resultConfirm'   => array(
                                                                                            'value' => 'A',
                                                                                            'label' => __( 'Confirm', 'racketmanager' ),
                                                                                        ),
                                                                                        'resultChallenge' => array(
                                                                                            'value' => 'C',
                                                                                            'label' => __( 'Challenge', 'racketmanager' ),
                                                                                        ),
                                                                                    );
                                                                                    ?>
                                                                                    <div class="approval-check">
                                                                                        <input type="hidden" name="result_<?php echo esc_attr( $opponent ); ?>" />
                                                                                        <?php foreach ( $approval_options as $option_id => $option ) { ?>
                                                                                            <div class="form-check">
                                                                                                <input class="form-check-input" type="radio" name="resultConfirm" id="<?php echo esc_attr( $option_id ); ?>" value="<?php echo esc_attr( $option['value'] ); ?>" required />
                                                                                                <label class="form-check-label" for="<?php echo esc_attr( $option_id ); ?>"><?php echo esc_html( $option['label'] ); ?></label>
                                                                                                <div id="<?php echo esc_attr( $option_id ); ?>Feedback" class="invalid-feedback"></div>
                                                                                            </div>
                                                                                        <?php } ?>
                                                                                    </div>
                                                                                    <?php
                                                                                }
                                                                                ?>
                                                                                <?php
                                                                            }
                                                                            ?>
                                                                        </div>
                                                                    </div>
                                                                    <?php
                                                                    if ( isset( $match->$approval_captain ) ) {
                                                                        if ( $match_update && 'admin' !== $user_type ) {
                                                                            ?>
                                                                            <div class="match-comments form-floating">
                                                                                <textarea class="form-control result-comments" placeholder="Leave a comment here" name="matchComments[<?php echo esc_attr( $opponent ); ?>]" id="matchComments-<?php echo esc_attr( $opponent ); ?>"><?php echo esc_html( $match->comments[ $opponent ] ?? '' ); ?></textarea>
                                                                                <label for="matchComments-<?php echo esc_attr( $opponent ); ?>"><?php esc_html_e( 'Comments', 'racketmanager' ); ?></label>
                                                                            </div>
                                                                            <?php
                                                                        } elseif ( ! empty( $match->comments ) ) {
                                                                            ?>
                                                                            <div class="match-comments">
                                                                                <span class="nav-link__value match-comments" title="<?php esc_attr_e( 'Match comments', 'racketmanager' ); ?>"><?php echo esc_html( $match->comments[ $opponent ] ?? '' ); ?></span>
                                                                            </div>
                                                                            <?php
                                                                        }
                                                                        ?>
                                                                        <?php
                                                                    } elseif ( 'admin' !== $user_type && ( $opponent === $user_team || 'both' === $user_team ) ) {
                                                                        ?>
                                                                        <div class="match-comments form-floating">
                                                                            <textarea class="form-control result-comments" placeholder="Leave a comment here" name="resultConfirmComments" id="resultConfirmComments"></textarea>
                                                                            <label for="resultConfirmComments"><?php esc_html_e( 'Challenge comments', 'racketmanager' ); ?></label>
                                                                        </div>
                                                                        <?php
                                                                    }
                                                                    ?>
                                                                </div>
                                                                <?php
                                                            }
                                                            ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php
                                        }
                                        ?>
                                        <ul class="match-group">
                                            <?php
                                            $tab_base = 0;
                                            foreach ( $rubbers as $rubber ) {
                                                $winner = null;
                                                $loser  = null;
                                                $is_tie = false;
                                                if ( ! empty( $rubber->winner_id ) ) {
                                                    if ( $rubber->winner_id === $match->home_team ) {
                                                        $winner = 'home';
                                                        $loser  = 'away';
                                                    } elseif ( $rubber->winner_id === $match->away_team ) {
                                                        $winner = 'away';
                                                        $loser  = 'home';
                                                    } elseif ( '-1' === $rubber->winner_id ) {
                                                        $is_tie = true;
                                                    }
                                                }
                                                $r            = $rubber->rubber_number;
                                                $rubber_title = $rubber->type . $rubber->rubber_number;
                                                if ( 'D' === substr( $rubber->type, 1, 1 ) ) {
                                                    $rubber_players = array(
                                                        '1' => array(),
                                                        '2' => array(),
                                                    );
                                                    $doubles        = true;
                                                } else {
                                                    $rubber_players = array( '1' => array() );
                                                    $doubles        = false;
                                                }
                                                if ( str_starts_with( $rubber->type, 'M' ) || str_starts_with( $rubber->type, 'B' ) ) {
                                                    foreach ( $rubber_players as $p => $player ) {
                                                        $rubber_players[ $p ]['gender'] = 'm';
                                                    }
                                                } elseif ( str_starts_with( $rubber->type, 'W' ) || str_starts_with( $rubber->type, 'G' ) ) {
                                                    foreach ( $rubber_players as $p => $player ) {
                                                        $rubber_players[ $p ]['gender'] = 'f';
                                                    }
                                                } elseif ( str_starts_with( $rubber->type, 'X' ) ) {
                                                    $rubber_players['1']['gender'] = 'm';
                                                    $rubber_players['2']['gender'] = 'f';
                                                }
                                                ?>
                                                <input type="hidden" name="id[<?php echo esc_attr( $rubber->rubber_number ); ?>]" value="<?php echo esc_html( $rubber->id ); ?>" />
                                                <input type="hidden" name="type[<?php echo esc_attr( $rubber->rubber_number ); ?>]" value="<?php echo esc_html( $rubber->type ); ?>" />
                                                <li class="match-group__item">
                                                    <div class="match <?php echo esc_attr( $match_editable ); ?>" id="rubber-<?php echo esc_attr( $rubber->id ); ?>">
                                                        <div class="match__header">
                                                            <ul class="match__header-title">
                                                                <li class="match__header-title-item">
                                                                    <span title="<?php echo esc_attr( $rubber_title ); ?>" class="nav--link">
                                                                        <span class="nav-link__value"><?php echo esc_html( $rubber_title ); ?></span>
                                                                    </span>
                                                                </li>
                                                            </ul>
                                                            <?php
                                                            if ( $match_editable && is_user_logged_in() ) {
                                                                ?>
                                                                <div class="match__header-aside text-uppercase">
                                                                    <div class="match__header-aside-block">
                                                                        <a class="nav__link" role="button" data-action="open-rubber-status-modal" data-rubber-id="<?php echo esc_attr( $rubber->id ); ?>" data-rubber-number="<?php echo esc_attr( $rubber->rubber_number ); ?>">
                                                                            <svg width="16" height="16" class="icon-plus nav-link__prefix" aria-label="<?php esc_attr_e( 'Add score status', 'racketmanager' ); ?>">
                                                                                <use xlink:href="<?php echo esc_url( RACKETMANAGER_URL . 'assets/icons/bootstrap-icons.svg#plus-lg' ); ?>"></use>
                                                                            </svg>
                                                                            <span class="nav-link__value"><?php esc_html_e( 'Score status', 'racketmanager' ); ?></span>
                                                                        </a>
                                                                    </div>
                                                                </div>
                                                                <?php
                                                            }
                                                            ?>
                                                        </div>
                                                        <div class="match__body">
                                                            <div class="match__row-wrapper">
                                                                <?php
                                                                foreach ( $opponents as $opponent ) {
                                                                    if ( $winner === $opponent ) {
                                                                        $is_winner    = true;
                                                                        $winner_class = ' winner';
                                                                    } else {
                                                                        $is_winner    = false;
                                                                        $winner_class = '';
                                                                    }
                                                                    if ( $loser === $opponent ) {
                                                                        $is_loser = true;
                                                                    } else {
                                                                        $is_loser = false;
                                                                    }
                                                                    ?>
                                                                    <div class="match__row">
                                                                        <div class="match__row-title">
                                                                            <div class="match__row-title-header">
                                                                                <?php echo esc_html( $match->teams[ $opponent ]->title ); ?>
                                                                            </div>
                                                                            <?php
                                                                            foreach ( $rubber_players as $player_number => $player ) {
                                                                                $player_ref = $opponent . '_player' . $player_number;
                                                                                ?>
                                                                                <div class="match__row-title-value">
                                                                                    <span class="match__row-title-value-content">
                                                                                        <span class="nav-link__value <?php echo esc_html( $winner_class ); ?>">
                                                                                            <?php
                                                                                            if ( $match_editable ) {
                                                                                                $player_id_link = 'players_' . $rubber->rubber_number . '_' . $opponent . '_' . $player_number;
                                                                                                $player_label   = __( 'Rubber', 'racketmanager' ) . ' ' . $rubber->rubber_number . ' ' . $opponent . ' ' . __( 'Player', 'racketmanager' ) . ' ' . $player_number;
                                                                                                ?>
                                                                                                <select class="form-select <?php echo empty( $rubber->players[ $opponent ][ $player_number ]->class ) ? null : 'is-invalid'; ?>" name="players[<?php echo esc_attr( $rubber->rubber_number ); ?>][<?php echo esc_attr( $opponent ); ?>][<?php echo esc_attr( $player_number ); ?>]" id="<?php echo esc_attr( $player_id_link ); ?>">
                                                                                                    <option value="0">&nbsp;</option>
                                                                                                    <?php
                                                                                                    foreach ( $club_players[ $opponent ][ $player['gender'] ] as $player_option ) {
                                                                                                        if ( ! empty( $player_option->removed_date ) ) {
                                                                                                            $disabled = 'disabled';
                                                                                                        } else {
                                                                                                            $disabled = '';
                                                                                                        }
                                                                                                        $player_display = $player_option->display_name;
                                                                                                        if ( ! empty( $player_option->btm ) ) {
                                                                                                            $player_display .= ' - ' . $player_option->btm;
                                                                                                        }
                                                                                                        ?>
                                                                                                        <option value="<?php echo esc_attr( $player_option->registration_id ); ?>" <?php selected( $player_option->registration_id, $rubber->players[ $opponent ][ $player_number ]->registration_id ?? null ); ?> <?php echo esc_html( $disabled ); ?>>
                                                                                                            <?php echo esc_html( $player_display ); ?>
                                                                                                        </option>
                                                                                                        <?php
                                                                                                    }
                                                                                                    ?>
                                                                                                </select>
                                                                                                <label class="visually-hidden" for="<?php echo esc_attr( $player_id_link ); ?>"><?php echo esc_html( $player_label ); ?></label>
                                                                                                <div id="<?php echo esc_attr( $player_id_link ); ?>Feedback" class="invalid-feedback"><?php echo empty( $rubber->players[ $opponent ][ $player_number ]->description ) ? null : esc_html( $rubber->players[ $opponent ][ $player_number ]->description ); ?></div>
                                                                                                <?php
                                                                                            } elseif ( ! empty( $rubber->players[ $opponent ][ $player_number ] ) ) {
                                                                                                $player_detail = $rubber->players[ $opponent ][ $player_number ];
                                                                                                if ( empty( $player_detail->system_record ) ) {
                                                                                                    $profile_url = $player_detail->profile_url ?? ( '/' . $match->league->event->competition->get_type() . 's/' . $event_slug . '/' . $match->season . '/player/' . Seo_Slug::encode( (string) $player_detail->display_name ) . '/' );
                                                                                                    ?>
                                                                                                    <a href="<?php echo esc_attr( $profile_url ); ?>">
                                                                                                    <?php
                                                                                                }
                                                                                                ?>
                                                                                                <span class="<?php echo esc_attr( $player_detail->class ); ?>"
                                                                                                <?php
                                                                                                if ( ! empty( $player_detail->class ) ) {
                                                                                                    ?>
                                                                                                    data-bs-toggle="tooltip" data-bs-placement="top" data-bs-title="<?php echo esc_attr( $player_detail->description ); ?>"
                                                                                                    <?php
                                                                                                }
                                                                                                ?>
                                                                                                ><?php echo esc_html( $player_detail->display_name ); ?></span>
                                                                                                <?php
                                                                                                if ( empty( $player_detail->system_record ) ) {
                                                                                                    ?>
                                                                                                    </a>
                                                                                                    <?php
                                                                                                }
                                                                                                ?>
                                                                                                <?php
                                                                                            }
                                                                                            ?>
                                                                                        </span>
                                                                                    </span>
                                                                                </div>
                                                                                <?php
                                                                            }
                                                                            ?>
                                                                        </div>
                                                                        <?php
                                                                        $match_message_class = null;
                                                                        $match_message_text  = null;
                                                                        $match_status_class  = null;
                                                                        $match_status_text   = null;
                                                                        if ( $is_winner ) {
                                                                            $match_status_class = 'winner';
                                                                            $match_status_text  = 'W';
                                                                            if ( $rubber->is_abandoned ) {
                                                                                $match_message_class = 'match-warning';
                                                                                $match_message_text  = __( 'Abandoned', 'racketmanager' );
                                                                            }
                                                                        } elseif ( $is_loser ) {
                                                                            $match_status_class = 'loser';
                                                                            $match_status_text  = 'L';
                                                                            if ( $rubber->is_walkover ) {
                                                                                $match_message_class = 'match-warning';
                                                                                $match_message_text  = __( 'Walkover', 'racketmanager' );
                                                                            } elseif ( $rubber->is_retired ) {
                                                                                $match_message_class = 'match-warning';
                                                                                $match_message_text  = __( 'Retired', 'racketmanager' );
                                                                            } elseif ( $rubber->is_abandoned ) {
                                                                                $match_message_class = 'match-warning';
                                                                                $match_message_text  = __( 'Abandoned', 'racketmanager' );
                                                                            } elseif ( $rubber->is_invalid ) {
                                                                                $match_message_class = 'match-warning';
                                                                                $match_message_text  = __( 'Invalid player', 'racketmanager' );
                                                                            }
                                                                        } elseif ( $is_tie ) {
                                                                            if ( $rubber->is_walkover ) {
                                                                                $match_message_class = 'match-warning';
                                                                                $match_message_text  = __( 'Walkover', 'racketmanager' );
                                                                                $match_status_class  = 'd-none';
                                                                                $match_status_text   = '';
                                                                            } elseif ( $rubber->is_invalid ) {
                                                                                $match_message_class = 'match-warning';
                                                                                $match_message_text  = __( 'Invalid player', 'racketmanager' );
                                                                                $match_status_class  = 'd-none';
                                                                                $match_status_text   = '';
                                                                            } elseif ( $rubber->is_shared ) {
                                                                                $match_status_class  = 'tie';
                                                                                $match_message_class = 'match-warning';
                                                                                $match_status_text   = 'T';
                                                                                $match_message_text  = __( 'Not played', 'racketmanager' );
                                                                            } elseif ( $rubber->is_abandoned ) {
                                                                                $match_status_class  = 'tie';
                                                                                $match_message_class = 'match-warning';
                                                                                $match_status_text   = 'T';
                                                                                $match_message_text  = __( 'Abandoned', 'racketmanager' );
                                                                            }
                                                                        }
                                                                        ?>
                                                                        <span class="match__message <?php echo esc_attr( $match_message_class ); ?> <?php echo empty( $match_message_text ) ? 'd-none' : ''; ?>" id="match-message-<?php echo esc_attr( $rubber->rubber_number ); ?>-<?php echo esc_attr( $match->teams[ $opponent ]->id ); ?>">
                                                                                <?php echo esc_html( $match_message_text ); ?>
                                                                        </span>
                                                                        <span class="match__status <?php echo esc_attr( $match_status_class ); ?>" id="match-status-<?php echo esc_attr( $rubber->rubber_number ); ?>-<?php echo esc_attr( $match->teams[ $opponent ]->id ); ?>">
                                                                                <?php echo esc_html( $match_status_text ); ?>
                                                                        </span>
                                                                    </div>
                                                                    <?php
                                                                }
                                                                ?>
                                                                <?php
                                                                $rubber_status = null;
                                                                if ( $rubber->is_walkover ) {
                                                                    if ( 'home' === $rubber->walkover ) {
                                                                        $rubber_status = 'walkover_player1';
                                                                    } else {
                                                                        $rubber_status = 'walkover_player2';
                                                                    }
                                                                } elseif ( $rubber->is_shared ) {
                                                                    $rubber_status = 'share';
                                                                } elseif ( $rubber->is_abandoned ) {
                                                                    $rubber_status = 'abandoned';
                                                                } elseif ( $rubber->is_retired ) {
                                                                    if ( 'home' === $rubber->retired ) {
                                                                        $rubber_status = 'retired_player1';
                                                                    } else {
                                                                        $rubber_status = 'retired_player2';
                                                                    }
                                                                } elseif ( $rubber->is_invalid ) {
                                                                    if ( 'home' === $rubber->invalid ) {
                                                                        $rubber_status = 'invalid_player1';
                                                                    } elseif ( 'away' === $rubber->invalid ) {
                                                                        $rubber_status = 'invalid_player2';
                                                                    } else {
                                                                        $rubber_status = 'invalid_players';
                                                                    }
                                                                }
                                                                $match_status_label = __( 'Rubber status', 'racketmanager' ) . ' ' . $rubber->rubber_number;
                                                                ?>
                                                                <label for="match_status_<?php echo esc_attr( $rubber->rubber_number ); ?>" class="visually-hidden"><?php echo esc_html( $match_status_label ); ?></label><input type="text" class="d-none" id="match_status_<?php echo esc_attr( $rubber->rubber_number ); ?>" name="match_status[<?php echo esc_attr( $rubber->rubber_number ); ?>]" value="<?php echo esc_html( $rubber_status ); ?>" />
                                                            </div>
                                                            <div class="match__result">
                                                                <?php
                                                                $sets = $rubber->sets ?? array();
                                                                for ( $i = 1; $i <= $match->league->num_sets; $i++ ) {
                                                                    $set = $rubber->sets[ $i ] ?? array();
                                                                    if ( $set instanceof Set_Score ) {
                                                                        $player1_games = $set->get_home_games();
                                                                        $player2_games = $set->get_away_games();
                                                                        if ( $player1_games > $player2_games ) {
                                                                            $winner_set = 'player1';
                                                                        } elseif ( $player1_games < $player2_games ) {
                                                                            $winner_set = 'player2';
                                                                        } else {
                                                                            $winner_set = null;
                                                                        }
                                                                    } elseif ( is_array( $set ) && isset( $set['player1'] ) && isset( $set['player2'] ) ) {
                                                                        if ( $set['player1'] > $set['player2'] ) {
                                                                            $winner_set = 'player1';
                                                                        } elseif ( $set['player1'] < $set['player2'] ) {
                                                                            $winner_set = 'player2';
                                                                        } else {
                                                                            $winner_set = null;
                                                                        }
                                                                    } else {
                                                                        $winner_set = null;
                                                                    }
                                                                    $set_type = Set_Type_Rules::type( $match->league->scoring, $match->final_round, $match->league->num_sets, $i, $r, $match->num_rubbers, $match->leg );
                                                                    $set_info = Set_Type_Rules::info( $set_type );
                                                                    ?>
                                                                    <ul class="match-points set-points" id="set_<?php echo esc_html( $r ); ?>_<?php echo esc_html( $i ); ?>" data-settype="<?php echo esc_attr( $set_type ); ?>" data-maxwin="<?php echo esc_attr( $set_info->max_win ); ?>" data-maxloss="<?php echo esc_attr( $set_info->max_loss ); ?>" data-minwin="<?php echo esc_attr( $set_info->min_win ); ?>" data-minloss="<?php echo esc_attr( $set_info->min_loss ); ?>" data-tiebreakset="<?php echo esc_attr( $set_info->tiebreak_set ); ?>">
                                                                        <?php
                                                                        foreach ( $opponent_players as $opponent ) {
                                                                            if ( $winner_set === $opponent ) {
                                                                                $winner_class = ' match-points__cell-input--won';
                                                                            } else {
                                                                                $winner_class = '';
                                                                            }
                                                                            ?>
                                                                            <li class="match-points__cell">
                                                                                <?php
                                                                                $val = '';
                                                                                if ( $match_editable ) {
                                                                                    if ( $set instanceof Set_Score ) {
                                                                                        $val = 'player1' === $opponent ? $set->get_home_games() : $set->get_away_games();
                                                                                    } elseif ( is_array( $set ) && isset( $set[ $opponent ] ) ) {
                                                                                        $val = $set[ $opponent ];
                                                                                    }
                                                                                    $set_score_label = __( 'Rubber', 'racketmanager' ) . ' ' . $r . ' ' . __( 'Set', 'racketmanager' ) . ' ' . $i . ' ' . $opponent;
                                                                                    ?>
                                                                                    <label for="set_<?php echo esc_html( $r ); ?>_<?php echo esc_html( $i ); ?>_<?php echo esc_attr( $opponent ); ?>"><?php echo esc_html( $set_score_label ); ?></label> class="points match-points__cell-input <?php echo esc_html( $winner_class ); ?>" type="number" id="set_<?php echo esc_html( $r ); ?>_<?php echo esc_html( $i ); ?>_<?php echo esc_attr( $opponent ); ?>" name="sets[<?php echo esc_html( $r ); ?>][<?php echo esc_html( $i ); ?>][<?php echo esc_attr( $opponent ); ?>]" value="<?php echo esc_html( $val ); ?>" data-action="set-calculator" />
                                                                                    <?php
                                                                                } else {
                                                                                    $tb = null;
                                                                                    if ( $set instanceof Set_Score ) {
                                                                                        $val = 'player1' === $opponent ? $set->get_home_games() : $set->get_away_games();
                                                                                        $tb  = 'player1' === $opponent ? $set->get_home_tiebreak() : $set->get_away_tiebreak();
                                                                                    } elseif ( is_array( $set ) ) {
                                                                                        $val = $set[ $opponent ] ?? '';
                                                                                        $tb  = $set['tiebreak'] ?? null;
                                                                                    }
                                                                                    echo esc_html( $val );
                                                                                    if ( ! empty( $tb ) && ! empty( $winner_class ) ) {
                                                                                        ?>
                                                                                        <span class="player-row__tie-break"><?php echo esc_html( $tb ); ?></span>
                                                                                        <?php
                                                                                    }
                                                                                }
                                                                                ?>
                                                                            </li>
                                                                            <?php
                                                                        }
                                                                        ?>
                                                                    </ul>
                                                                    <?php
                                                                    if ( $match_editable ) {
                                                                        $tb = '';
                                                                        if ( $set instanceof Set_Score ) {
                                                                            $tb = $set->get_home_tiebreak() ?? $set->get_away_tiebreak() ?? '';
                                                                        } elseif ( is_array( $set ) ) {
                                                                            $tb = $set['tiebreak'] ?? '';
                                                                        }
                                                                        ?>
                                                                        <div id="set_<?php echo esc_html( $r ); ?>_<?php echo esc_html( $i ); ?>_tiebreak_wrapper" class="match-points set-points tie-break"
                                                                            <?php
                                                                            if ( empty( $tb ) ) {
                                                                                echo 'style="display:none;"';
                                                                            }
                                                                            ?>
                                                                            >
                                                                            <label for="set_<?php echo esc_html( $r ); ?>_<?php echo esc_html( $i ); ?>_tiebreak" class="visually-hidden"><?php esc_html_e( 'Tie break', 'racketmanager' ); ?></label>
                                                                            <input class="points match-points__cell-input" type="number" min="0" id="set_<?php echo esc_html( $r ); ?>_<?php echo esc_html( $i ); ?>_tiebreak" name="sets[<?php echo esc_html( $r ); ?>][<?php echo esc_html( $i ); ?>][tiebreak]" value="<?php echo esc_html( $tb ); ?>" data-action="set-calculator-tiebreak" />
                                                                        </div>
                                                                        <?php
                                                                    }
                                                                    ?>
                                                                    <?php
                                                                }
                                                                ?>
                                                            </div>
                                                        </div>
                                                        <?php
                                                        if ( $match_editable ) {
                                                            ?>
                                                            <div class="match__footer">
                                                                <ul class="match__footer-title">
                                                                </ul>
                                                                <div class="match__footer-aside text-uppercase">
                                                                    <button type="button" class="match__footer-action" data-action="reset-match-scores" data-rubber-id="<?php echo esc_attr( $rubber->id ); ?>">
                                                                        <?php esc_html_e( 'Reset scores', 'racketmanager' ); ?>
                                                                    </button>
                                                                </div>
                                                            </div>
                                                            <?php
                                                        }
                                                        ?>
                                                    </div>
                                                </li>
                                                <?php
                                                $tab_base += 100;
                                                ++$r;
                                            }
                                            ?>
                                        </ul>
                                        <div class="row mt-3 mb-3">
                                            <div class="form-floating">
                                                <textarea class="form-control result-comments" placeholder="Leave a comment here" name="matchComments[result]" id="matchComments"><?php echo isset( $match->comments['result'] ) ? esc_html( $match->comments['result'] ) : null; ?></textarea>
                                                <label for="matchComments"><?php esc_html_e( 'Match Comments', 'racketmanager' ); ?></label>
                                            </div>
                                        </div>
                                        <?php
                                        if ( $match_editable || $match_approval_mode ) {
                                            ?>
                                            <div class="row mb-3">
                                                <div class="col-12 match__buttons">
                                                    <a class="btn btn-plain" type="button" id="cancelResults" href="<?php echo esc_html( $page_referrer ); ?>"><?php esc_html_e( 'Cancel', 'racketmanager' ); ?></a>
                                                    <button class="btn btn-primary" type="button" id="updateRubberResults" data-action="update-team-result"><?php echo esc_html( $action_text ); ?></button>
                                                </div>
                                            </div>
                                            <?php
                                        }
                                        ?>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php require_once RACKETMANAGER_PATH . 'templates/includes/modal-score.php'; ?>
    <?php require_once 'includes/match-modal.php'; ?>
