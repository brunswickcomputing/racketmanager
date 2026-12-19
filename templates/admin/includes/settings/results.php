<?php
declare( strict_types=1 );
/**
 * Results administration panel
 *
 * @package Racketmanager/Templates
 */

namespace Racketmanager;

use Racketmanager\Admin\View_Models\Options_Page_View_Model;
use Racketmanager\Infrastructure\Wordpress\Messages\Competition_Type_Lookup;
use stdClass;

/** @var Options_Page_View_Model|stdClass $vm */
$options = $options ?? ( $vm->options ?? array() );

?>
<div class="container">
    <!-- Nav tabs -->
    <ul class="nav nav-tabs mb-3" id="myTab" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="competitions-cup-tab" data-bs-toggle="tab" data-bs-target="#competitions-cup" type="button" role="tab" aria-controls="competitions-cup" aria-selected="true"><?php esc_html_e( 'Cups', 'racketmanager' ); ?></button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="competitions-tab" data-bs-toggle="tab" data-bs-target="#competitions-league" type="button" role="tab" aria-controls="competitions-league" aria-selected="false"><?php esc_html_e( 'Leagues', 'racketmanager' ); ?></button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="competitions-tournament-tab" data-bs-toggle="tab" data-bs-target="#competitions-tournament" type="button" role="tab" aria-controls="competitions-tournament" aria-selected="false"><?php esc_html_e( 'Tournaments', 'racketmanager' ); ?></button>
        </li>
    </ul>
    <!-- Tab panes -->
    <div class="tab-content">
        <?php
        $competition_types = Competition_Type_Lookup::all();
        $i                 = 0;
        foreach ( $competition_types as $competition_type ) {
            ++$i;
            ?>
            <div id="competitions-<?php echo esc_html( $competition_type ); ?>" class="tab-pane fade <?php echo ( 1 === $i ) ? ' active show' : null; ?>" role="tabpanel" aria-labelledby="competitions-<?php echo esc_html( $competition_type ); ?>-tab">
                <div class="form-control">
                    <div class="row gx-3 mb-3">
                        <div class="col-md-3 mb-3 mb-md-0">
                            <div class="form-floating">
                                <select class="form-select" name="<?php echo esc_html( $competition_type ); ?>[matchCapability]" id="<?php echo esc_html( $competition_type ); ?>-matchCapability">
                                    <option value="none" <?php selected( 'none', $options[ $competition_type ]['matchCapability'] ?? null ); ?>><?php esc_html_e( 'None', 'racketmanager' ); ?></option>
                                    <option value="captain" <?php selected( 'captain', $options[ $competition_type ]['matchCapability'] ?? null ); ?>><?php esc_html_e( 'Captain', 'racketmanager' ); ?></option>
                                    <option value="player"<?php selected( 'player', $options[ $competition_type ]['matchCapability'] ?? null ); ?>><?php esc_html_e( 'Player', 'racketmanager' ); ?></option>
                                </select>
                                <label for="<?php echo esc_html( $competition_type ); ?>-matchCapability"><?php esc_html_e( 'Minimum level to update results', 'racketmanager' ); ?></label>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3 mb-md-0">
                        </div>
                    </div>
                    <div class="row gx-3 mb-3">
                        <div class="col-md-3 mb-3 mb-md-0">
                            <div class="form-floating">
                                <select class="form-select" id="<?php echo esc_html( $competition_type ); ?>-resultEntry" name="<?php echo esc_html( $competition_type ); ?>[resultEntry]">
                                    <option value="none" <?php selected( 'none', $options[ $competition_type ]['resultEntry'] ?? null ); ?>><?php esc_html_e( 'None', 'racketmanager' ); ?></option>
                                    <option value="home" <?php selected( 'home', $options[ $competition_type ]['resultEntry'] ?? null ); ?>><?php esc_html_e( 'Home', 'racketmanager' ); ?></option>
                                    <option value="either" <?php selected( 'either', $options[ $competition_type ]['resultEntry'] ?? null ); ?>><?php esc_html_e( 'Either', 'racketmanager' ); ?></option>
                                </select>
                                <label for="<?php echo esc_html( $competition_type ); ?>-resultEntry"><?php esc_html_e( 'Result Entry', 'racketmanager' ); ?></label>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3 mb-md-0">
                            <div class="form-floating">
                                <select class="form-select" id="<?php echo esc_html( $competition_type ); ?>-resultConfirmation" name="<?php echo esc_html( $competition_type ); ?>[resultConfirmation]">
                                    <option value="none" <?php selected( 'none', $options[ $competition_type ]['resultConfirmation'] ?? null ); ?>><?php esc_html_e( 'None', 'racketmanager' ); ?></option>
                                    <option value="auto" <?php selected( 'auto', $options[ $competition_type ]['resultConfirmation'] ?? null ); ?>><?php esc_html_e( 'Automatic', 'racketmanager' ); ?></option>
                                </select>
                                <label for="<?php echo esc_html( $competition_type ); ?>-resultConfirmation"><?php esc_html_e( 'Result Confirmation', 'racketmanager' ); ?></label>
                            </div>
                        </div>
                    </div>
                    <fieldset class="row gx-3 mb-3">
                        <legend class=""><?php esc_html_e( 'Result notification', 'racketmanager' ); ?></legend>
                        <div class="col-md-3 mb-3 mb-md-0">
                            <div class="form-floating">
                                <input type="email" class="form-control" name="<?php echo esc_html( $competition_type ); ?>[resultConfirmationEmail]" id="<?php echo esc_html( $competition_type ); ?>-resultConfirmationEmail" value='<?php echo isset( $options[ $competition_type ]['resultConfirmationEmail'] ) ? esc_html( $options[ $competition_type ]['resultConfirmationEmail'] ) : ''; ?>' />
                                <label for="<?php echo esc_html( $competition_type ); ?>-resultConfirmationEmail"><?php esc_html_e( 'Notification Email Address', 'racketmanager' ); ?></label>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3 mb-md-0">
                            <div class="form-floating">
                                <select class="form-select" id="<?php echo esc_html( $competition_type ); ?>-resultNotification" name="<?php echo esc_html( $competition_type ); ?>[resultNotification]">
                                    <option value="none" <?php selected( 'none', $options[ $competition_type ]['resultNotification'] ?? null ); ?>><?php esc_html_e( 'None', 'racketmanager' ); ?></option>
                                    <option value="captain" <?php selected( 'captain', $options[ $competition_type ]['resultNotification'] ?? null ); ?>><?php esc_html_e( 'Captain', 'racketmanager' ); ?></option>
                                    <option value="secretary" <?php selected( 'secretary', $options[ $competition_type ]['resultNotification'] ?? null ); ?>><?php esc_html_e( 'Match Secretary', 'racketmanager' ); ?></option>
                                </select>
                                <label for="<?php echo esc_html( $competition_type ); ?>-resultNotification"><?php esc_html_e( 'Result Notification User', 'racketmanager' ); ?></label>
                            </div>
                        </div>
                    </fieldset>
                    <fieldset class="row gx-3 mb-3">
                        <legend class=""><?php esc_html_e( 'Result entry', 'racketmanager' ); ?></legend>
                        <div class="col-md-3 mb-3 mb-md-0">
                            <div class="form-floating">
                                <input type="number" class="form-control" name='<?php echo esc_html( $competition_type ); ?>[resultPending]' id="<?php echo esc_html( $competition_type ); ?>-resultPending" value='<?php echo isset( $options[ $competition_type ]['resultPending'] ) ? esc_html( $options[ $competition_type ]['resultPending'] ) : ''; ?>' />
                                <label for='<?php echo esc_html( $competition_type ); ?>-resultPending'><?php esc_html_e( 'Chasing pending result (hours)', 'racketmanager' ); ?></label>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3 mb-md-0">
                            <div class="form-floating">
                                <input type="number" class="form-control" name='<?php echo esc_html( $competition_type ); ?>[resultTimeout]' id="<?php echo esc_html( $competition_type ); ?>-resultTimeout" value='<?php echo isset( $options[ $competition_type ]['resultTimeout'] ) ? esc_html( $options[ $competition_type ]['resultTimeout'] ) : ''; ?>' />
                                <label for="<?php echo esc_html( $competition_type ); ?>-resultTimeout"><?php esc_html_e( 'Result timeout (hours)', 'racketmanager' ); ?></label>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3 mb-md-0">
                            <div class="form-floating">
                                <input type="number" class="form-control" name="<?php echo esc_html( $competition_type ); ?>[resultPenalty]" id="<?php echo esc_html( $competition_type ); ?>-resultPenalty" value="<?php echo isset( $options[ $competition_type ]['resultPenalty'] ) ? esc_html( $options[ $competition_type ]['resultPenalty'] ) : ''; ?>" />
                                <label for='<?php echo esc_html( $competition_type ); ?>-resultPenalty'><?php esc_html_e( 'Result penalty', 'racketmanager' ); ?></label>
                            </div>
                        </div>
                    </fieldset>
                    <fieldset class="row gx-3 mb-3">
                        <legend class=""><?php esc_html_e( 'Result confirmation', 'racketmanager' ); ?></legend>
                        <div class="col-md-3 mb-3 mb-md-0">
                            <div class="form-floating">
                                <input type="number" class="form-control" name='<?php echo esc_html( $competition_type ); ?>[confirmationPending]' id="<?php echo esc_html( $competition_type ); ?>-confirmationPending" value='<?php echo isset( $options[ $competition_type ]['confirmationPending'] ) ? esc_html( $options[ $competition_type ]['confirmationPending'] ) : ''; ?>' />
                                <label for='<?php echo esc_html( $competition_type ); ?>-confirmationPending'><?php esc_html_e( 'Chase result confirmation (hours)', 'racketmanager' ); ?></label>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3 mb-md-0">
                            <div class="form-floating">
                                <input type="number" class="form-control" name="<?php echo esc_html( $competition_type ); ?>[confirmationTimeout]" id="<?php echo esc_html( $competition_type ); ?>-confirmationTimeout" value="<?php echo isset( $options[ $competition_type ]['confirmationTimeout'] ) ? esc_html( $options[ $competition_type ]['confirmationTimeout'] ) : ''; ?>" />
                                <label for='<?php echo esc_html( $competition_type ); ?>-confirmationTimeout'><?php esc_html_e( 'Result confirmation timeout (hours)', 'racketmanager' ); ?></label>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3 mb-md-0">
                            <div class="form-floating">
                                <input type="number" class="form-control" name="<?php echo esc_html( $competition_type ); ?>[confirmationPenalty]" id="<?php echo esc_html( $competition_type ); ?>-confirmationPenalty" value="<?php echo isset( $options[ $competition_type ]['confirmationPenalty'] ) ? esc_html( $options[ $competition_type ]['confirmationPenalty'] ) : ''; ?>" />
                                <label for='<?php echo esc_html( $competition_type ); ?>-confirmationPenalty'><?php esc_html_e( 'Result confirmation penalty', 'racketmanager' ); ?></label>
                            </div>
                        </div>
                        <div class="col-md-3 mb-3 mb-md-0">
                            <div class="form-check form-check-inline">
                                <input type="checkbox" class="form-check-input" name="<?php echo esc_html( $competition_type ); ?>[confirmationRequired]" id="<?php echo esc_html( $competition_type ); ?>-confirmationRequired" value="true" <?php echo empty( $options[ $competition_type ]['confirmationRequired'] ) ? null : 'checked'; ?> />
                                <label class="form-check-label" for="<?php echo esc_html( $competition_type ); ?>-confirmationRequired"><?php esc_html_e( 'Confirmation required', 'racketmanager' ); ?></label>
                            </div>
                        </div>
                    </fieldset>
                </div>
            </div>
            <?php
        }
        ?>
    </div>
</div>
