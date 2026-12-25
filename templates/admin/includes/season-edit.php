<?php
/**
 * Season administration panel
 *
 * @package Racketmanager/Admin/Templates
 */

namespace Racketmanager;

use Racketmanager\Admin\View_Models\Season_Modify_Page_View_Model;

/** @var Season_Modify_Page_View_Model $vm */
?>
<div class='container'>
    <div class='row justify-content-end'>
        <div class='col-auto racketmanager_breadcrumb'>
            <?php
            foreach ( $vm->breadcrumb_items as $crumb ) {
                if ( null !== $crumb['url'] ) {
                    ?>
                    <a href="<?php echo esc_url( $crumb['url'] ); ?>"><?php echo esc_html( $crumb['label'] ); ?></a> &raquo;
                    <?php
                } else {
                    echo esc_html( $crumb['label'] );
                }
            }
            ?>
        </div>
    </div>
    <h1><?php echo esc_html( $vm->form_title ); ?></h1>
    <?php
    if ( ! empty( $vm->general_errors ) ) {
        ?>
        <div class="alert alert-danger" role="alert">
            <?php
            foreach ( $vm->general_errors as $general_error ) {
                ?>
                <p class="mb-0"><?php echo esc_html( $general_error ); ?></p>
                <?php
            }
            ?>
        </div>
        <?php
    }
    ?>
    <form action="<?php echo esc_url( $vm->form_action_url ); ?>" method='post' enctype='multipart/form-data' name='season_edit'>
        <?php
        wp_nonce_field( $vm->nonce_action, 'racketmanager_nonce' );
        ?>
        <fieldset class="form-control mb-3">
            <legend><?php esc_html_e( 'Details', 'racketmanager' ); ?></legend>
            <fieldset class="row g-3">
                <div class="col-md-6">
                    <div class="form-floating mb-3">
                        <?php
                        $is_invalid = $vm->fields['season']->is_invalid;
                        $msg        = $vm->fields['season']->message;
                        if ( $vm->edit_mode ) {
                            ?>
                            <input class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="season" id="season" readonly value="<?php echo esc_attr( $vm->fields['season']->value ); ?>" />
                            <?php
                        } else {
                            ?>
                            <select class="form-select <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="season" id="season">
                                <option disabled <?php selected( $vm->season_placeholder_selected ); ?>><?php esc_html_e( 'Select season', 'racketmanager' ); ?></option>
                                <?php
                                foreach ( $vm->season_options as $season_option ) {
                                    ?>
                                    <option value="<?php echo esc_html( $season_option->value ); ?>" <?php selected( $season_option->selected ); ?> <?php disabled( $season_option->disabled ); ?>><?php echo esc_html( $season_option->label ); ?></option>
                                    <?php
                                }
                                ?>
                            </select>
                            <?php
                        }
                        ?>
                        <label for="season" class="form-label"><?php esc_html_e( 'Season', 'racketmanager' ); ?></label>
                        <?php
                        if ( $is_invalid ) {
                            ?>
                            <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                            <?php
                        }
                        ?>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-floating mb-3">
                        <?php
                        $is_invalid = $vm->fields['grade']->is_invalid;
                        $msg        = $vm->fields['grade']->message;
                        ?>
                        <select class="form-select <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="grade" id="grade" >
                            <option disabled <?php selected( $vm->grade_placeholder_selected ); ?>><?php esc_html_e( 'Select grade', 'racketmanager' ); ?></option>
                            <?php
                            foreach ( $vm->grade_options as $grade_option ) {
                                ?>
                                <option value="<?php echo esc_html( $grade_option->value ); ?>" <?php selected( $grade_option->selected ); ?>><?php echo esc_html( $grade_option->label ); ?></option>
                                <?php
                            }
                            ?>
                        </select>
                        <label for="grade" class="form-label"><?php esc_html_e( 'Grade', 'racketmanager' ); ?></label>
                        <?php
                        if ( $is_invalid ) {
                            ?>
                            <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                            <?php
                        }
                        ?>
                    </div>
                </div>
            </fieldset>
            <div class="row g-3">
                <?php
                if ( $vm->show_venue ) {
                    ?>
                    <div class="col-md-6">
                        <div class="form-floating mb-3">
                            <?php
                            $is_invalid = $vm->fields['venue']->is_invalid;
                            $msg        = $vm->fields['venue']->message;
                            ?>
                            <select class="form-select <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="venue" id="venue" >
                                <option disabled <?php selected( $vm->venue_placeholder_selected ); ?>><?php esc_html_e( 'Select venue', 'racketmanager' ); ?></option>
                                <?php
                                foreach ( $vm->venue_options as $venue_option ) {
                                    ?>
                                    <option value="<?php echo esc_html( $venue_option->value ); ?>" <?php selected( $venue_option->selected ); ?>><?php echo esc_html( $venue_option->label ); ?></option>
                                    <?php
                                }
                                ?>
                            </select>
                            <label for="venue" class="form-label"><?php esc_html_e( 'Venue', 'racketmanager' ); ?></label>
                            <?php
                            if ( $is_invalid ) {
                                ?>
                                <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                                <?php
                            }
                            ?>
                        </div>
                    </div>
                    <?php
                }
                ?>
                <div class="col-md-6">
                    <div class="form-floating mb-3">
                        <?php
                        $competition_code = $vm->fields['competition_code']->value;
                        $is_invalid       = $vm->fields['competition_code']->is_invalid;
                        $msg              = $vm->fields['competition_code']->message;
                        ?>
                        <input type="text" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="competition_code" id="competition_code" placeholder="<?php esc_html_e( 'Code', 'racketmanager' ); ?>" value="<?php echo esc_html( (string) $competition_code ); ?>" />
                        <label for="competition_code" class="form-label"><?php esc_html_e( 'Competition code', 'racketmanager' ); ?></label>
                        <?php
                        if ( $is_invalid ) {
                            ?>
                            <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                            <?php
                        }
                        ?>
                    </div>
                </div>
            </div>
        </fieldset>
        <?php
        if ( $vm->is_league ) {
            ?>
            <fieldset class="form-control mb-3">
                <legend><?php esc_html_e( 'Constitution', 'racketmanager' ); ?></legend>
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="form-floating mb-3">
                            <?php
                            $max_teams  = $vm->fields['max_teams']->value;
                            $is_invalid = $vm->fields['max_teams']->is_invalid;
                            $msg        = $vm->fields['max_teams']->message;
                            ?>
                            <input type="number" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="max_teams" id="max_teams" placeholder="<?php esc_html_e( 'Max teams', 'racketmanager' ); ?>" data-action="set-num-match-days" value="<?php echo esc_html( (string) $max_teams ); ?>" />
                            <label for="max_teams" class="form-label"><?php esc_html_e( 'Max teams per league', 'racketmanager' ); ?></label>
                            <?php
                            if ( $is_invalid ) {
                                ?>
                                <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                                <?php
                            }
                            ?>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-floating mb-3">
                            <?php
                            $teams_per_club = $vm->fields['teams_per_club']->value;
                            $is_invalid     = $vm->fields['teams_per_club']->is_invalid;
                            $msg            = $vm->fields['teams_per_club']->message;
                            ?>
                            <input type="number" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="teams_per_club" id="teams_per_club" placeholder="<?php esc_html_e( 'Club teams', 'racketmanager' ); ?>" value="<?php echo esc_html( (string) $teams_per_club ); ?>" />
                            <label for="teams_per_club" class="form-label"><?php esc_html_e( 'Max clubs teams in league', 'racketmanager' ); ?></label>
                            <?php
                            if ( $is_invalid ) {
                                ?>
                                <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                                <?php
                            }
                            ?>
                        </div>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="form-floating mb-3">
                            <?php
                            $teams_prom_relg = $vm->fields['teams_prom_relg']->value;
                            $is_invalid      = $vm->fields['teams_prom_relg']->is_invalid;
                            $msg             = $vm->fields['teams_prom_relg']->message;
                            ?>
                            <input type="number" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="teams_prom_relg" id="teams_prom_relg" placeholder="<?php esc_html_e( 'Promoted/Relegated teams', 'racketmanager' ); ?>" value="<?php echo esc_html( (string) $teams_prom_relg ); ?>" />
                            <label for="teams_prom_relg" class="form-label"><?php esc_html_e( 'Promoted/Relegated teams', 'racketmanager' ); ?></label>
                            <?php
                            if ( $is_invalid ) {
                                ?>
                                <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                                <?php
                            }
                            ?>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-floating mb-3">
                            <?php
                            $lowest_promotion = $vm->fields['lowest_promotion']->value;
                            $is_invalid       = $vm->fields['lowest_promotion']->is_invalid;
                            $msg              = $vm->fields['lowest_promotion']->message;
                            ?>
                            <input type="number" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="lowest_promotion" id="lowest_promotion" placeholder="<?php esc_html_e( 'Lowest promotion', 'racketmanager' ); ?>" value="<?php echo esc_html( (string) $lowest_promotion ); ?>" />
                            <label for="lowest_promotion" class="form-label"><?php esc_html_e( 'Lowest promotion', 'racketmanager' ); ?></label>
                            <?php
                            if ( $is_invalid ) {
                                ?>
                                <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                                <?php
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </fieldset>
            <?php
        }
        ?>
        <fieldset class="form-control mb-3">
            <legend><?php esc_html_e( 'Fixtures', 'racketmanager' ); ?></legend>
            <div class="row g-3">
                <fieldset class="col-md-4">
                    <?php
                    $field_view = $vm->fixed_match_dates_field;
                    $is_invalid = $field_view->is_invalid;
                    $msg        = $field_view->message;
                    ?>
                    <legend class="form-check-label <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>"><?php esc_html_e( 'Fixed match dates', 'racketmanager' ); ?></legend>
                    <?php
                    foreach ( $vm->fixed_match_date_options as $radio_option ) {
                        ?>
                        <div class="form-check form-check-inline">
                            <input type="radio" class="form-check-input <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="fixedMatchDates" id="fixedMatchDates<?php echo esc_attr( ucfirst( $radio_option->value ) ); ?>" value="<?php echo esc_attr( $radio_option->value ); ?>" <?php checked( $radio_option->selected ); ?> />
                            <label class="form-check-label" for="fixedMatchDates<?php echo esc_attr( ucfirst( $radio_option->value ) ); ?>"><?php echo esc_html( $radio_option->label ); ?></label>
                        </div>
                        <?php
                    }
                    ?>
                    <?php
                    if ( $is_invalid ) {
                        ?>
                        <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                        <?php
                    }
                    ?>
                </fieldset>
                <fieldset class="col-md-4">
                    <?php
                    $field_view = $vm->home_away_field;
                    $is_invalid = $field_view->is_invalid;
                    $msg        = $field_view->message;
                    ?>
                    <legend class="form-check-label <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>"><?php esc_html_e( 'Fixtures', 'racketmanager' ); ?></legend>
                    <?php
                    foreach ( $vm->home_away_options as $radio_option ) {
                        ?>
                        <div class="form-check form-check-inline">
                            <input type="radio" class="form-check-input <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="homeAway" id="homeAway<?php echo esc_attr( ucfirst( $radio_option->value ) ); ?>" data-action="set-num-match-days" value="<?php echo esc_attr( $radio_option->value ); ?>" <?php checked( $radio_option->selected ); ?> />
                            <label class="form-check-label" for="homeAway<?php echo esc_attr( ucfirst( $radio_option->value ) ); ?>"><?php echo esc_html( $radio_option->label ); ?></label>
                        </div>
                        <?php
                    }
                    if ( $is_invalid ) {
                        ?>
                        <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                        <?php
                    }
                    ?>
                </fieldset>
                <div class="col-md-4">
                    <div class="form-floating mb-3">
                        <?php
                        $num_match_days = $vm->fields['num_match_days']->value;
                        $is_invalid     = $vm->fields['num_match_days']->is_invalid;
                        $msg            = $vm->fields['num_match_days']->message;
                        ?>
                        <input type="number" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="num_match_days" id="num_match_days" readonly value="<?php echo esc_html( (string) $num_match_days ); ?>" />
                        <label for="num_match_days" class="form-label"><?php esc_html_e( 'Number of match days', 'racketmanager' ); ?></label>
                        <?php
                        if ( $is_invalid ) {
                            ?>
                            <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                            <?php
                        }
                        ?>
                    </div>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="form-floating mb-3">
                        <?php
                        $round_length = $vm->fields['round_length']->value;
                        $is_invalid   = $vm->fields['round_length']->is_invalid;
                        $msg          = $vm->fields['round_length']->message;
                        ?>
                        <input type="number" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="round_length" id="round_length" value="<?php echo esc_html( (string) $round_length ); ?>" data-action="set-end-date" />
                        <label for="round_length" class="form-label"><?php esc_html_e( 'Round length (days)', 'racketmanager' ); ?></label>
                        <?php
                        if ( $is_invalid ) {
                            ?>
                            <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                            <?php
                        }
                        ?>
                    </div>
                </div>
                <?php
                if ( $vm->show_fixture_gap ) {
                    ?>
                    <div class="col-md-4">
                        <div class="form-floating mb-3">
                            <?php
                            $home_away_diff = $vm->fields['home_away_diff']->value;
                            $is_invalid     = $vm->fields['home_away_diff']->is_invalid;
                            $msg            = $vm->fields['home_away_diff']->message;
                            ?>
                            <input type="number" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="home_away_diff" id="home_away_diff" value="<?php echo esc_html( (string) $home_away_diff ); ?>" data-action="set-end-date" />
                            <label for="home_away_diff" class="form-label"><?php esc_html_e( 'Fixture gap (weeks)', 'racketmanager' ); ?></label>
                            <?php
                            if ( $is_invalid ) {
                                ?>
                                <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                                <?php
                            }
                            ?>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-floating mb-3">
                            <?php
                            $filler_weeks = $vm->fields['filler_weeks']->value;
                            $is_invalid   = $vm->fields['filler_weeks']->is_invalid;
                            $msg          = $vm->fields['filler_weeks']->message;
                            ?>
                            <input type="number" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="filler_weeks" id="filler_weeks" value="<?php echo esc_html( (string) $filler_weeks ); ?>" data-action="set-end-date" />
                            <label for="filler_weeks" class="form-label"><?php esc_html_e( 'Filler weeks', 'racketmanager' ); ?></label>
                            <?php
                            if ( $is_invalid ) {
                                ?>
                                <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                                <?php
                            }
                            ?>
                        </div>
                    </div>
                    <?php
                }
                ?>
            </div>
        </fieldset>
        <fieldset class="form-control mb-3">
            <legend><?php esc_html_e( 'Entry Fees', 'racketmanager' ); ?></legend>
            <input type="hidden" name="feeId" value="<?php echo null === $vm->fee_id ? null : esc_attr( $vm->fee_id ); ?>" />
            <div class="row mb-3 g-3">
                <div class="col-md-4 mb-3 mb-md-0">
                    <div class="form-floating">
                        <?php
                        $is_invalid = $vm->fields['feeClub']->is_invalid;
                        $msg        = $vm->fields['feeClub']->message;
                        ?>
                        <input type="number" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="feeClub" id="feeClub" step=".01" value="<?php echo esc_html( (string) $vm->fields['feeClub']->value ); ?>" <?php echo $vm->fees_locked ? 'readonly' : null; ?> />
                        <label for="feeClub"><?php esc_html_e( 'Club Fee', 'racketmanager' ); ?></label>
                        <?php
                        if ( $is_invalid ) {
                            ?>
                            <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                            <?php
                        }
                        ?>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-floating">
                        <?php
                        $is_invalid = $vm->fields['feeTeam']->is_invalid;
                        $msg        = $vm->fields['feeTeam']->message;
                        ?>
                        <input type="number" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="feeTeam" id="feeTeam" step=".01" value="<?php echo esc_html( (string) $vm->fields['feeTeam']->value ); ?>" <?php echo $vm->fees_locked ? 'readonly' : null; ?> />
                        <label for="feeTeam"><?php esc_html_e( 'Team Fee', 'racketmanager' ); ?></label>
                        <?php
                        if ( $is_invalid ) {
                            ?>
                            <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                            <?php
                        }
                        ?>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-floating">
                        <?php
                        $is_invalid = $vm->fields['feeLeadTime']->is_invalid;
                        $msg        = $vm->fields['feeLeadTime']->message;
                        ?>
                        <input type="number" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="feeLeadTime" id="feeLeadTime" value="<?php echo esc_html( (string) $vm->fields['feeLeadTime']->value ); ?>" <?php echo $vm->fees_locked ? 'readonly' : null; ?> />
                        <label for="feeLeadTime"><?php esc_html_e( 'Fee Lead Time (weeks)', 'racketmanager' ); ?></label>
                        <?php
                        if ( $is_invalid ) {
                            ?>
                            <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                            <?php
                        }
                        ?>
                    </div>
                </div>
            </div>
        </fieldset>
        <fieldset class="form-control mb-3">
            <legend><?php esc_html_e( 'Dates', 'racketmanager' ); ?></legend>
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="form-floating mb-3">
                        <?php
                        $is_invalid = $vm->fields['date_open']->is_invalid;
                        $msg        = $vm->fields['date_open']->message;
                        ?>
                        <input type="date" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="dateOpen" id="dateOpen" value="<?php echo esc_html( (string) $vm->fields['date_open']->value ); ?>" />
                        <label for="dateOpen" class="form-label"><?php esc_html_e( 'Opening Date', 'racketmanager' ); ?></label>
                        <?php
                        if ( $is_invalid ) {
                            ?>
                            <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                            <?php
                        }
                        ?>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-floating mb-3">
                        <?php
                        $is_invalid = $vm->fields['date_closing']->is_invalid;
                        $msg        = $vm->fields['date_closing']->message;
                        ?>
                        <input type="date" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="dateClose" id="dateClose" value="<?php echo esc_html( (string) $vm->fields['date_closing']->value ); ?>" />
                        <label for="dateClose" class="form-label"><?php esc_html_e( 'Closing Date', 'racketmanager' ); ?></label>
                        <?php
                        if ( $is_invalid ) {
                            ?>
                            <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                            <?php
                        }
                        ?>
                    </div>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="form-floating mb-3">
                        <?php
                        $is_invalid = $vm->fields['date_start']->is_invalid;
                        $msg        = $vm->fields['date_start']->message;
                        ?>
                        <input type="date" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="dateStart" id="dateStart" value="<?php echo esc_html( (string) $vm->fields['date_start']->value ); ?>" data-action="set-end-date" />
                        <label for="dateStart" class="form-label"><?php esc_html_e( 'Start Date', 'racketmanager' ); ?></label>
                        <?php
                        if ( $is_invalid ) {
                            ?>
                            <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                            <?php
                        }
                        ?>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-floating mb-3">
                        <?php
                        $is_invalid = $vm->fields['date_end']->is_invalid;
                        $msg        = $vm->fields['date_end']->message;
                        ?>
                        <input type="date" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="dateEnd" id="dateEnd" value="<?php echo esc_html( (string) $vm->fields['date_end']->value ); ?>" <?php echo $vm->date_end_readonly ? 'readonly' : null; ?> />
                        <label for="dateEnd" class="form-label"><?php esc_html_e( 'End Date', 'racketmanager' ); ?></label>
                        <?php
                        if ( $is_invalid ) {
                            ?>
                            <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                            <?php
                        }
                        ?>
                    </div>
                </div>
            </div>
        </fieldset>
        <?php
        $entry_events_invalid = $vm->fields['entry_events']->is_invalid;
        $entry_events_msg     = $vm->fields['entry_events']->message;
        ?>
        <fieldset class="form-control mb-3 <?php echo $entry_events_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : ''; ?>">
            <legend><?php esc_html_e( 'Events available for entry', 'racketmanager' ); ?></legend>
            <input type="hidden" name="entry_events_submitted" value="1" />
            <?php
            if ( empty( $vm->event_options ) ) {
                ?>
                <p><?php esc_html_e( 'No events are associated with this season.', 'racketmanager' ); ?></p>
                <?php
            } else {
                ?>
                <div class="row g-3">
                    <?php
                    foreach ( $vm->event_options as $event ) {
                        ?>
                        <div class="col-md-6 col-lg-4">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="entry_events[]" id="entry-event-<?php echo esc_attr( (string) $event->id ); ?>" value="<?php echo esc_attr( (string) $event->id ); ?>" <?php checked( $event->checked ); ?> />
                                <label class="form-check-label" for="entry-event-<?php echo esc_attr( (string) $event->id ); ?>"><?php echo esc_html( $event->name ); ?></label>
                            </div>
                        </div>
                        <?php
                    }
                    ?>
                </div>
                <?php
            }
            if ( $entry_events_invalid && $entry_events_msg ) {
                ?>
                <div class="invalid-feedback d-block"><?php echo esc_html( $entry_events_msg ); ?></div>
                <?php
            }
            ?>
        </fieldset>

        <input type="hidden" name="competition_id" id="competition_id" value="<?php echo esc_html( $vm->competition_id ); ?>" />
        <input type="hidden" name="update<?php echo esc_attr( $vm->competition_type_label ); ?>" value="<?php echo esc_attr( $vm->competition_type ); ?>" />

        <input type="hidden" name="<?php echo esc_attr( $vm->action_field ); ?>" id="competitionType" value="<?php echo esc_attr( $vm->competition_type ); ?>" />
        <input type="submit" name="action" value="<?php echo esc_attr( $vm->submit_label ); ?>" class="btn btn-primary" />
    </form>

</div>
