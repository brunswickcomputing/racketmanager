<?php
/**
 * RacketManager Admin player page
 *
 * @author Paul Moffat
 * @package Racketmanager_admin
 */

namespace Racketmanager;

use Racketmanager\Admin\View_Models\Error_Bag;
use Racketmanager\Infrastructure\Wordpress\Messages\Match_Type_Lookup;
/** @var object|null $vm */
/** @var object $player */
/** @var array $error_fields */
/** @var string $page_referrer */
/** @var string $msg */
$player        = $player ?? $vm->player ?? null;
$errors        = $errors ?? $vm->errors ?? null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
$form_valid    = $form_valid ?? $vm->form_valid ?? true;
$player_id     = $player_id ?? $vm->player_id ?? null;
$club_id       = $club_id ?? $vm->club_id ?? null;
$page_referrer = $page_referrer ?? $vm->page_referrer ?? null;

if ( ! isset( $error_fields ) || ! is_array( $error_fields ) ) {
    $error_fields = array();
}
if ( ! isset( $error_messages ) || ! is_array( $error_messages ) ) {
    $error_messages = array();
}
if ( isset( $errors ) && $errors instanceof Error_Bag ) {
    foreach ( $errors->all() as $err_fld => $err_msg ) {
        $error_fields[]   = (string) $err_fld;
        $error_messages[] = $err_msg;
    }
}
$is_invalid = false;
if ( $club_id || isset( $club->id ) ) {
    $cid               = (string) ( isset( $club_id ) ? $club_id : $club->id );
    $player_action_url = $player_id ? \Racketmanager\Public_Api::manage_url(
        'clubs',
        'player',
        array(
            'club_id'   => $cid,
            'player_id' => (string) $player_id,
        )
    ) : \Racketmanager\Public_Api::manage_url( 'clubs', 'players', array( 'club_id' => $cid ) );
} elseif ( $player_id ) {
    $player_action_url = \Racketmanager\Public_Api::manage_url( 'players', 'player', array( 'player_id' => (string) $player_id ) );
} else {
    $player_action_url = \Racketmanager\Public_Api::manage_url( 'players', 'players' );
}
?>
<form action="<?php echo esc_url( $player_action_url ); ?>" method="post">
    <?php wp_nonce_field( 'racketmanager_manage-player', 'racketmanager_nonce' ); ?>
    <fieldset class="border rounded-3 p-3 mb-4">
        <legend class="float-none w-auto px-2 fs-5 fw-semibold"><?php esc_html_e( 'Personal details', 'racketmanager' ); ?></legend>
        <div class="row gx-3">
            <div class="col-md-6">
                <div class="form-floating mb-3">
                    <?php
                    if ( isset( $form_valid ) && ! $form_valid && is_numeric( array_search( 'firstname', $error_fields, true ) ) ) {
                        $is_invalid = true;
                        $msg_id     = array_search( 'firstname', $error_fields, true );
                        $msg        = $error_messages[ $msg_id ] ?? null;
                    }
                    ?>
                    <input class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" placeholder="<?php esc_html_e( 'Enter first name', 'racketmanager' ); ?>" type="text" name="firstname" id="firstname" value="<?php echo isset( $player->firstname ) ? esc_html( $player->firstname ) : null; ?>" />
                    <label for="firstname"><?php esc_html_e( 'First Name', 'racketmanager' ); ?></label>
                    <?php
                    if ( $is_invalid ) {
                        ?>
                        <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                        <?php
                        $is_invalid = false;
                        $msg        = null;
                    }
                    ?>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-floating mb-3">
                    <?php
                    if ( isset( $form_valid ) && ! $form_valid && is_numeric( array_search( 'surname', $error_fields, true ) ) ) {
                        $is_invalid = true;
                        $msg_id     = array_search( 'surname', $error_fields, true );
                        $msg        = $error_messages[ $msg_id ] ?? null;
                    }
                    ?>
                    <input class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" placeholder="<?php esc_html_e( 'Enter surname', 'racketmanager' ); ?>" type="text" name="surname" id="surname" value="<?php echo isset( $player->surname ) ? esc_html( $player->surname ) : null; ?>" />
                    <label for="surname"><?php esc_html_e( 'Surname', 'racketmanager' ); ?></label>
                    <?php
                    if ( $is_invalid ) {
                        ?>
                        <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                        <?php
                        $is_invalid = false;
                        $msg        = null;
                    }
                    ?>
                </div>
            </div>
        </div>
        <div class="row g-3">
            <div class="col-md-6 mb-3">
                <fieldset>
                    <?php
                    if ( isset( $form_valid ) && ! $form_valid && is_numeric( array_search( 'gender', $error_fields, true ) ) ) {
                        $is_invalid = true;
                        $msg_id     = array_search( 'gender', $error_fields, true );
                        $msg        = $error_messages[ $msg_id ] ?? null;
                    }
                    ?>
                    <legend id="gender" class="col-form-label pt-0 <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>"><?php esc_html_e( 'Gender', 'racketmanager' ); ?></legend>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" type="radio" name="gender" id="gender_male" value="M" <?php echo isset( $player->gender ) && 'M' === $player->gender ? ' ' . esc_html( RACKETMANAGER_CHECKED ) : null; ?>/>
                        <label for="gender_male" class="form-check-label"><?php esc_html_e( 'Male', 'racketmanager' ); ?></label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" type="radio" name="gender" id="gender_female" value="F" <?php echo isset( $player->gender ) && 'F' === $player->gender ? ' ' . esc_html( RACKETMANAGER_CHECKED ) : null; ?>/>
                        <label for="gender_female" class="form-check-label"><?php esc_html_e( 'Female', 'racketmanager' ); ?></label>
                    </div>
                    <?php
                    if ( $is_invalid ) {
                        ?>
                        <div class="invalid-feedback d-block"><?php echo esc_html( $msg ); ?></div>
                        <?php
                        $is_invalid = false;
                        $msg        = null;
                    }
                    ?>
                </fieldset>
            </div>
        </div>
        <div class="row gx-3">
            <div class="col-md-6">
                <div class="form-floating mb-3">
                    <?php
                    if ( isset( $form_valid ) && ! $form_valid && is_numeric( array_search( 'btm', $error_fields, true ) ) ) {
                        $is_invalid = true;
                        $msg_id     = array_search( 'btm', $error_fields, true );
                        $msg        = $error_messages[ $msg_id ] ?? null;
                    }
                    ?>
                    <input type="number" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" placeholder="<?php esc_html_e( 'Enter LTA Tennis Number', 'racketmanager' ); ?>" name="btm" id="btm" value="<?php echo isset( $player->btm ) ? esc_html( $player->btm ) : null; ?>" />
                    <label for="btm"><?php esc_html_e( 'LTA Tennis Number', 'racketmanager' ); ?></label>
                    <?php
                    if ( $is_invalid ) {
                        ?>
                        <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                        <?php
                        $is_invalid = false;
                        $msg        = null;
                    }
                    ?>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-floating mb-3">
                    <?php
                    if ( isset( $form_valid ) && ! $form_valid && is_numeric( array_search( 'year_of_birth', $error_fields, true ) ) ) {
                        $is_invalid = true;
                        $msg_id     = array_search( 'year_of_birth', $error_fields, true );
                        $msg        = $error_messages[ $msg_id ] ?? null;
                    }
                    ?>
                    <select class="form-select <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" name="year_of_birth" id="year_of_birth">
                        <option disabled <?php selected( null, $player->year_of_birth ?? null ); ?>><?php esc_html_e( 'Enter year of birth', 'racketmanager' ); ?></option>
                        <?php
                        $current_year = gmdate( 'Y' );
                        $start_year   = $current_year - 5;
                        $end_year     = $start_year - 100;
                        for ( $i = $start_year; $i > $end_year; $i-- ) {
                            ?>
                            <option value="<?php echo esc_attr( $i ); ?>" <?php selected( $i, $player->year_of_birth ?? null ); ?>><?php echo esc_html( $i ); ?></option>
                            <?php
                        }
                        ?>
                    </select>
                    <label for="year_of_birth"><?php esc_html_e( 'Year of birth', 'racketmanager' ); ?></label>
                    <?php
                    if ( $is_invalid ) {
                        ?>
                        <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                        <?php
                        $is_invalid = false;
                        $msg        = null;
                    }
                    ?>
                </div>
            </div>
        </div>
    </fieldset>
    <?php
    if ( isset( $player->wtn ) ) {
        $match_types = Match_Type_Lookup::all();
        ?>
        <div class="border rounded-3 p-3 mb-4">
            <h2 class="fs-5 fw-semibold mb-3"><?php esc_html_e( 'Ratings', 'racketmanager' ); ?></h2>
            <div class="row gx-3">
                <div class="col-md-6">
                    <div class="mb-3">
                        <span class="form-label d-block text-muted small fw-semibold mb-1"><?php esc_html_e( 'WTN', 'racketmanager' ); ?></span>
                        <?php
                        $wtn         = $player->wtn;
                        $wtn_display = '';
                        foreach ( $match_types as $match_type => $description ) {
                            if ( ! empty( $wtn_display ) ) {
                                $wtn_display .= ' - ';
                            }
                            $wtn_display .= '[' . $wtn[ $match_type ] . ']';
                        }
                        ?>
                        <div class="form-control-plaintext fs-6"><?php echo esc_html( $wtn_display ); ?></div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    ?>
    <fieldset class="border rounded-3 p-3 mb-4">
        <legend class="float-none w-auto px-2 fs-5 fw-semibold"><?php esc_html_e( 'Contact details', 'racketmanager' ); ?></legend>
        <div class="row gx-3">
            <div class="col-md-6">
                <div class="form-floating mb-3">
                    <?php
                    if ( isset( $form_valid ) && ! $form_valid && is_numeric( array_search( 'contactemail', $error_fields, true ) ) ) {
                        $is_invalid = true;
                        $msg_id     = array_search( 'contactemail', $error_fields, true );
                        $msg        = $error_messages[ $msg_id ] ?? null;
                    }
                    ?>
                    <input type="email" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" autocomplete="off" placeholder="<?php esc_html_e( 'Enter email address', 'racketmanager' ); ?>" name="email" id="contactemail" value="<?php echo isset( $player->email ) ? esc_html( $player->email ) : null; ?>" />
                    <label for="contactemail"><?php esc_html_e( 'Email address', 'racketmanager' ); ?></label>
                    <?php
                    if ( $is_invalid ) {
                        ?>
                        <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                        <?php
                        $is_invalid = false;
                        $msg        = null;
                    }
                    ?>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-floating mb-3">
                    <?php
                    if ( isset( $form_valid ) && ! $form_valid && is_numeric( array_search( 'contactno', $error_fields, true ) ) ) {
                        $is_invalid = true;
                        $msg_id     = array_search( 'contactno', $error_fields, true );
                        $msg        = $error_messages[ $msg_id ] ?? null;
                    }
                    ?>
                    <input type="tel" class="form-control <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" placeholder="<?php esc_html_e( 'Enter telephone number', 'racketmanager' ); ?>" name="contactno" id="contactno" <?php echo isset( $player->contactno ) ? ' value = "' . esc_html( $player->contactno ) . '" ' : null; ?>/>
                    <label for="contactno"><?php esc_html_e( 'Telephone number', 'racketmanager' ); ?></label>
                    <?php
                    if ( $is_invalid ) {
                        ?>
                        <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                        <?php
                        $is_invalid = false;
                        $msg        = null;
                    }
                    ?>
                </div>
            </div>
        </div>
    </fieldset>
    <?php
    if ( isset( $player_id ) ) {
        ?>
        <fieldset class="border rounded-3 p-3 mb-4">
            <legend class="float-none w-auto px-2 fs-5 fw-semibold"><?php esc_html_e( 'System details', 'racketmanager' ); ?></legend>
            <div class="row gx-3">
                <div class="col-md-6">
                    <div class="form-check">
                        <?php
                        if ( isset( $form_valid ) && ! $form_valid && is_numeric( array_search( 'locked', $error_fields, true ) ) ) {
                            $is_invalid = true;
                            $msg_id     = array_search( 'locked', $error_fields, true );
                            $msg        = $error_messages[ $msg_id ] ?? null;
                        }
                        ?>
                        <input class="form-check-input <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" type="checkbox" name="locked" id="locked" value="Locked" <?php echo empty( $player->locked ) ? null : esc_html( RACKETMANAGER_CHECKED ); ?>>
                        <label for="locked" class="form-check-label"><?php esc_html_e( 'Locked', 'racketmanager' ); ?></label>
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
        <input type="hidden" name="page_referrer" value="<?php echo isset( $page_referrer ) ? esc_attr( $page_referrer ) : null; ?>" />
        <?php
    }
    if ( isset( $club_id ) ) {
        ?>
        <input type="hidden" name="club_Id" id="club_Id" value="<?php echo esc_html( $club_id ); ?>" />
        <?php
    }
    if ( isset( $player_id ) ) {
        ?>
        <input type="hidden" name="playerId" id="playerId" value="<?php echo esc_html( $player_id ); ?>" />
        <input type="submit" name="updatePlayer" value="<?php esc_html_e( 'Update Player', 'racketmanager' ); ?>" class="btn btn-primary" />
        <input type="submit" name="setWTN" value="<?php esc_html_e( 'Set WTN', 'racketmanager' ); ?>" class="btn btn-secondary" />
        <?php
    } else {
        ?>
        <input type="submit" name="addPlayer" value="<?php esc_html_e( 'Add Player', 'racketmanager' ); ?>" class="btn btn-primary" />
        <?php
    }
    ?>
</form>
