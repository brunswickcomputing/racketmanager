<?php
/**
 * Tournament administration panel
 *
 * @package Racketmanager/Admin/Templates
 */

namespace Racketmanager;

use Racketmanager\Admin\View_Models\Tournament_Modify_Page_View_Model;
use Racketmanager\Application\Common\Event_Grade_Lookup;

// Preferred input.
$vm = isset( $vm ) && ( $vm instanceof Tournament_Modify_Page_View_Model ) ? $vm : null;

// BC fallback: allow legacy locals if $vm isn't provided.
if ( $vm ) {
    $form_title               = $vm->form_title;
    $edit                     = $vm->edit;
    $competitions             = $vm->competitions;
    $clubs                    = $vm->clubs;
    $form_action              = $vm->form_action;
    $tournament               = $vm->tournament;
    $seasons                  = $vm->seasons;
    $fees                     = $vm->fees;
    $form_values              = $vm->form_values;
    $err_flds                 = $vm->err_flds;
    $err_msgs                 = $vm->err_msgs;
    $available_events         = $vm->available_events;
    $selected_entry_event_ids = $vm->selected_entry_event_ids;
} else {
    $form_values              = $form_values ?? ( $vars['form_values'] ?? array() );
    $err_flds                 = $err_flds ?? ( $vars['err_flds'] ?? array() );
    $err_msgs                 = $err_msgs ?? ( $vars['err_msgs'] ?? array() );
    $available_events         = $available_events ?? ( $vars['available_events'] ?? array() );
    $selected_entry_event_ids = $selected_entry_event_ids ?? ( $vars['selected_entry_event_ids'] ?? array_column( $available_events, 'id' ) );
}

/** @var string  $form_title */
/** @var boolean $edit */
/** @var array   $competitions */
/** @var array   $clubs */
/** @var string  $form_action */
/** @var object  $tournament */
/** @var array   $seasons */
?>
<div class='container'>
    <div class='row justify-content-end'>
        <div class='col-auto racketmanager_breadcrumb'>
            <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'tournaments' ) ); ?>"><?php esc_html_e( 'RacketManager Tournaments', 'racketmanager' ); ?></a> &raquo&nbsp;
            <?php
            echo empty( $edit ) ? '' : '<a href="' . esc_url(
                \Racketmanager\Public_Api::manage_url(
                    'tournaments',
                    'tournament',
                    [
                        'tournament' => (string) $tournament->get_id(),
                        'season'     => (string) $tournament->get_season(),
                    ]
                )
            ) . '">' . esc_html( $tournament->get_name() ) . '</a> &raquo; ';
            ?>
            <?php echo esc_html( $form_title ); ?>
        </div>
    </div>
    <h1><?php echo esc_html( $form_title ); ?></h1>
    <?php
    $action_form_args = array();
    if ( ! empty( $tournament->get_id() ) ) {
        $action_form_args['tournament'] = (string) $tournament->get_id();
    }
    $action_form = \Racketmanager\Public_Api::manage_url( 'tournaments', 'modify', $action_form_args );
    ?>
    <form action="<?php echo esc_url( $action_form ); ?>" method='post' enctype='multipart/form-data' name='tournament_edit'>
        <?php
        if ( $edit ) {
            wp_nonce_field( 'racketmanager_manage-tournament', 'racketmanager_nonce' );
        } else {
            wp_nonce_field( 'racketmanager_add-tournament', 'racketmanager_nonce' );
        }
        ?>
        <fieldset class="form-control mb-3">
            <legend><?php esc_html_e( 'Details', 'racketmanager' ); ?></legend>
            <div class="row">
                <div class="form-floating mb-3">
                    <?php
                    $is_invalid = false;
                    $msg        = null;
                    if ( ! empty( $err_flds ) && is_numeric( array_search( 'tournamentName', $err_flds, true ) ) ) {
                        $is_invalid = true;
                        $msg_id     = array_search( 'tournamentName', $err_flds, true );
                        $msg        = $err_msgs[ $msg_id ] ?? null;
                    }
                    $tournament_name = $form_values['tournamentName'] ?? $tournament->get_name() ?? null;
                    ?>
                    <input type="text" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" id="tournamentName" name="tournamentName" value="<?php echo esc_html( $tournament_name ); ?>" placeholder="<?php esc_html_e( 'Add tournament', 'racketmanager' ); ?>" />
                    <label class="form-label" for="tournamentName"><?php esc_html_e( 'Name', 'racketmanager' ); ?></label>
                    <?php
                    if ( $is_invalid ) {
                        ?>
                        <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                        <?php
                    }
                    ?>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="form-floating mb-3">
                        <?php
                        $is_invalid = false;
                        $msg        = null;
                        if ( ! empty( $err_flds ) && is_numeric( array_search( 'competition', $err_flds, true ) ) ) {
                            $is_invalid = true;
                            $msg_id     = array_search( 'competition', $err_flds, true );
                            $msg        = $err_msgs[ $msg_id ] ?? null;
                        }
                        $competition_id = $form_values['competition_id'] ?? $tournament->get_competition_id() ?? null;
                        ?>
                        <select class="form-select <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="competition_id" id="competition_id" >
                            <option disabled <?php selected( null, $competition_id ); ?>><?php esc_html_e( 'Select competition', 'racketmanager' ); ?></option>
                            <?php
                            foreach ( $competitions as $competition ) {
                                ?>
                                <option value="<?php echo esc_attr( $competition->id ); ?>" <?php selected( $competition->id, $competition_id ); ?>><?php echo esc_html( $competition->name ); ?></option>
                                <?php
                            }
                            ?>
                        </select>
                        <label for="competition_id" class="form-label"><?php esc_html_e( 'Competition', 'racketmanager' ); ?></label>
                        <?php
                        if ( $is_invalid ) {
                            ?>
                            <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                            <?php
                        }
                        ?>
                        <div class="form-text"><a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'tournaments', 'competitions' ) ); ?>"><?php esc_html_e( '+ Add tournament competition', 'racketmanager' ); ?></a></div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-floating mb-3">
                        <?php
                        $is_invalid = false;
                        $msg        = null;
                        if ( ! empty( $err_flds ) && is_numeric( array_search( 'season', $err_flds, true ) ) ) {
                            $is_invalid = true;
                            $msg_id     = array_search( 'season', $err_flds, true );
                            $msg        = $err_msgs[ $msg_id ] ?? null;
                        }
                        $tournament_season = $form_values['season'] ?? $tournament->get_season() ?? null;
                        ?>
                        <select class="form-select <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="season" id="season" >
                            <option disabled <?php selected( null, $tournament_season ); ?>><?php esc_html_e( 'Select season', 'racketmanager' ); ?></option>
                            <?php
                            foreach ( $seasons as $season ) {
                                ?>
                                <option value="<?php echo esc_html( $season->name ); ?>" <?php selected( $season->name, $tournament_season ); ?>><?php echo esc_html( $season->name ); ?></option>
                                <?php
                            }
                            ?>
                        </select>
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
            </div>
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="form-floating mb-3">
                        <?php
                        $is_invalid = false;
                        $msg        = null;
                        if ( ! empty( $err_flds ) && is_numeric( array_search( 'venue', $err_flds, true ) ) ) {
                            $is_invalid = true;
                            $msg_id     = array_search( 'venue', $err_flds, true );
                            $msg        = $err_msgs[ $msg_id ] ?? null;
                        }
                        $tournament_venue = $form_values['venue'] ?? $tournament->get_venue() ?? null;
                        ?>
                        <select class="form-select <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="venue" id="venue" >
                            <option disabled <?php selected( null, $tournament_venue ); ?>><?php esc_html_e( 'Select venue', 'racketmanager' ); ?></option>
                            <?php
                            foreach ( $clubs as $club ) {
                                ?>
                                <option value="<?php echo esc_html( $club->id ); ?>" <?php selected( $club->id, $tournament_venue ); ?>><?php echo esc_html( $club->shortcode ); ?></option>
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
                <div class="col-md-4">
                    <div class="form-floating mb-3">
                        <?php
                        $is_invalid = false;
                        $msg        = null;
                        if ( ! empty( $err_flds ) && is_numeric( array_search( 'competition_code', $err_flds, true ) ) ) {
                            $is_invalid = true;
                            $msg_id     = array_search( 'competition_code', $err_flds, true );
                            $msg        = $err_msgs[ $msg_id ] ?? null;
                        }
                        $competition_code = $form_values['competition_code'] ?? $tournament->get_competition_code() ?? null;
                        ?>
                        <input type="text" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="competition_code" id="competition_code" value="<?php echo esc_html( $competition_code ); ?>" />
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
                <div class="col-md-4">
                    <div class="form-floating mb-3">
                        <?php
                        $is_invalid = false;
                        $msg        = null;
                        $grades     = Event_Grade_Lookup::all();
                        if ( ! empty( $err_flds ) && is_numeric( array_search( 'grade', $err_flds, true ) ) ) {
                            $is_invalid = true;
                            $msg_id     = array_search( 'grade', $err_flds, true );
                            $msg        = $err_msgs[ $msg_id ] ?? null;
                        }
                        $tournament_grade = $form_values['grade'] ?? $tournament->get_grade() ?? null;
                        ?>
                        <select class="form-select <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="grade" id="grade" >
                            <option disabled <?php selected( null, $tournament_grade ); ?>><?php esc_html_e( 'Select grade', 'racketmanager' ); ?></option>
                            <?php
                            foreach ( $grades as $grade => $grade_desc ) {
                                ?>
                                <option value="<?php echo esc_html( $grade ); ?>" <?php selected( $grade, $tournament_grade ); ?>><?php echo esc_html__( 'Grade', 'racketmanager' ) . ' ' . esc_html( $grade ); ?></option>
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
            </div>
        </fieldset>
        <?php
        if ( $edit ) {
            $entry_events_selected = $form_values['tournament_entry_events'] ?? $selected_entry_event_ids;
            $event_error_index     = array_search( 'tournament_entry_events', $err_flds, true );
            $event_error           = false !== $event_error_index;
            $event_error_message   = $event_error ? ( $err_msgs[ $event_error_index ] ?? null ) : null;
            ?>
            <fieldset class="form-control mb-3 <?php echo $event_error ? 'is-invalid' : ''; ?>">
                <legend><?php esc_html_e( 'Events available for entry', 'racketmanager' ); ?></legend>
                <input type="hidden" name="tournament_entry_events_set" value="1" />
                <?php
                if ( empty( $available_events ) ) {
                    ?>
                    <p><?php esc_html_e( 'No events are associated with this tournament season.', 'racketmanager' ); ?></p>
                    <?php
                } else {
                    ?>
                    <div class="row g-3">
                        <?php
                        foreach ( $available_events as $event ) {
                            $is_checked = in_array( (int) $event->id, (array) $entry_events_selected, true );
                            ?>
                            <div class="col-md-6 col-lg-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="tournament_entry_events[]" id="tournament-entry-event-<?php echo esc_attr( (string) $event->id ); ?>" value="<?php echo esc_attr( (string) $event->id ); ?>" <?php checked( $is_checked ); ?> />
                                    <label class="form-check-label" for="tournament-entry-event-<?php echo esc_attr( (string) $event->id ); ?>"><?php echo esc_html( $event->name ); ?></label>
                                </div>
                            </div>
                            <?php
                        }
                        ?>
                    </div>
                    <?php
                }
                ?>
                <?php
                if ( $event_error ) {
                    ?>
                    <div class="invalid-feedback d-block"><?php echo esc_html( $event_error_message ); ?></div>
                    <?php
                }
                ?>
            </fieldset>
            <?php
        }
        ?>
        <fieldset class="form-control mb-3">
            <legend><?php esc_html_e( 'Fees', 'racketmanager' ); ?></legend>
            <input type="hidden" name="feeId" value="<?php echo empty( $fees->id ) ? null : esc_attr( $fees->id ); ?>" />
            <div class="row mb-3 g-3">
                <div class="col-md-6 mb-3 mb-md-0">
                    <div class="form-floating">
                        <?php
                        $is_invalid = false;
                        $msg        = null;
                        if ( ! empty( $err_flds ) && is_numeric( array_search( 'feeCompetition', $err_flds, true ) ) ) {
                            $is_invalid = true;
                            $msg_id     = array_search( 'feeCompetition', $err_flds, true );
                            $msg        = $err_msgs[ $msg_id ] ?? null;
                        }
                        $fee_competition = $form_values['feeCompetition'] ?? $fees->competition ?? null;
                        ?>
                        <input type="number" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="feeCompetition" id="feeCompetition" value="<?php echo esc_html( $fee_competition ); ?>" <?php echo ( ! empty( $fees->status ) && 'final' === $fees->status ) ? 'readonly' : null; ?> />
                        <label for="feeCompetition"><?php esc_html_e( 'Tournament Fee', 'racketmanager' ); ?></label>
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
                    <div class="form-floating">
                        <?php
                        $is_invalid = false;
                        $msg        = null;
                        if ( ! empty( $err_flds ) && is_numeric( array_search( 'feeEvent', $err_flds, true ) ) ) {
                            $is_invalid = true;
                            $msg_id     = array_search( 'feeEvent', $err_flds, true );
                            $msg        = $err_msgs[ $msg_id ] ?? null;
                        }
                        $fee_event = $form_values['feeEvent'] ?? $fees->event ?? null;
                        ?>
                        <input type="number" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="feeEvent" id="feeEvent" value="<?php echo esc_html( $fee_event ); ?>" <?php echo ( ! empty( $fees->status ) && 'final' === $fees->status ) ? 'readonly' : null; ?> />
                        <label for="feeEvent"><?php esc_html_e( 'Event Fee', 'racketmanager' ); ?></label>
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
            <legend><?php esc_html_e( 'Entries', 'racketmanager' ); ?></legend>
            <div class="row mb-3 g-3">
                <div class="col-md-4 mb-3 mb-md-0">
                    <div class="form-floating">
                        <?php
                        $is_invalid             = false;
                        $msg                    = null;
                        $tournament_num_entries = $form_values['num_entries'] ?? $tournament->get_num_entries() ?? null;
                        if ( ! empty( $err_flds ) && is_numeric( array_search( 'num_entries', $err_flds, true ) ) ) {
                            $is_invalid = true;
                            $msg_id     = array_search( 'num_entries', $err_flds, true );
                            $msg        = $err_msgs[ $msg_id ] ?? null;
                        }
                        ?>
                        <input type="number" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="num_entries" id="num_entries" value="<?php echo esc_html( $tournament_num_entries ); ?>" />
                        <label for="num_entries"><?php esc_html_e( 'Maximum number of entries', 'racketmanager' ); ?></label>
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
                        $is_invalid = false;
                        $msg        = null;
                        if ( ! empty( $err_flds ) && is_numeric( array_search( 'date_start', $err_flds, true ) ) ) {
                            $is_invalid = true;
                            $msg_id     = array_search( 'date_start', $err_flds, true );
                            $msg        = $err_msgs[ $msg_id ] ?? null;
                        }
                        $date_start = $form_values['dateStart'] ?? $tournament->get_start_date() ?? null;
                        ?>
                        <input type="date" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="dateStart" id="dateStart" value="<?php echo esc_html( $date_start ); ?>" data-action="set-tournament-open-date" />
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
                        $is_invalid = false;
                        $msg        = null;
                        if ( ! empty( $err_flds ) && is_numeric( array_search( 'date_end', $err_flds, true ) ) ) {
                            $is_invalid = true;
                            $msg_id     = array_search( 'date_end', $err_flds, true );
                            $msg        = $err_msgs[ $msg_id ] ?? null;
                        }
                        $date_end = $form_values['dateEnd'] ?? $tournament->get_end_date() ?? null;
                        ?>
                        <input type="date" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="dateEnd" id="dateEnd" value="<?php echo esc_html( $date_end ); ?>" />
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
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="form-floating mb-3">
                        <?php
                        $is_invalid = false;
                        $msg        = null;
                        if ( ! empty( $err_flds ) && is_numeric( array_search( 'date_open', $err_flds, true ) ) ) {
                            $is_invalid = true;
                            $msg_id     = array_search( 'date_open', $err_flds, true );
                            $msg        = $err_msgs[ $msg_id ] ?? null;
                        }
                        $date_open = $form_values['dateOpen'] ?? $tournament->get_open_date() ?? null;
                        ?>
                        <input type="date" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="dateOpen" id="dateOpen" value="<?php echo esc_html( $date_open ); ?>" readonly />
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
                <div class="col-md-4">
                    <div class="form-floating mb-3">
                        <?php
                        $is_invalid = false;
                        $msg        = null;
                        if ( ! empty( $err_flds ) && is_numeric( array_search( 'date_closing', $err_flds, true ) ) ) {
                            $is_invalid = true;
                            $msg_id     = array_search( 'date_closing', $err_flds, true );
                            $msg        = $err_msgs[ $msg_id ] ?? null;
                        }
                        $date_closing = $form_values['dateClose'] ?? $tournament->get_closing_date() ?? null;
                        ?>
                        <input type="date" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="dateClose" id="dateClose" value="<?php echo esc_html( $date_closing ); ?>" readonly />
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
                <div class="col-md-4">
                    <div class="form-floating mb-3">
                        <?php
                        $is_invalid = false;
                        $msg        = null;
                        if ( ! empty( $err_flds ) && is_numeric( array_search( 'date_withdrawal', $err_flds, true ) ) ) {
                            $is_invalid = true;
                            $msg_id     = array_search( 'date_withdrawal', $err_flds, true );
                            $msg        = $err_msgs[ $msg_id ] ?? null;
                        }
                        $date_withdrawal = $form_values['dateWithdraw'] ?? $tournament->get_withdrawal_date() ?? null;
                        ?>
                        <input type="date" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="dateWithdraw" id="dateWithdraw" value="<?php echo esc_html( $date_withdrawal ); ?>" readonly />
                        <label for="dateWithdraw" class="form-label"><?php esc_html_e( 'Withdrawal Date', 'racketmanager' ); ?></label>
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
            <div class="alert_rm" id="alert-dates" style="display:none;">
                <div class="alert__body">
                    <div class="alert__body-inner" id="alert-dates-response">
                    </div>
                </div>
            </div>
        </fieldset>
        <?php do_action( 'racketmanager_tournament_edit_form', $tournament ); ?>

        <input type="hidden" name="tournament_id" id="tournament_id" value="<?php echo empty( $tournament->get_id() ) ? null : esc_html( $tournament->get_id() ); ?>" />
        <input type="hidden" name="updateLeague" value="tournament" />

        <?php
        if ( $edit ) {
            ?>
            <input type="hidden" name="editTournament" value="tournament" />
            <?php
        } else {
            ?>
            <input type="hidden" name="addTournament" value="tournament" />
            <?php
        }
        ?>
        <input type="submit" name="action" value="<?php echo esc_html( $form_action ); ?>" class="btn btn-primary" />
    </form>

</div>
