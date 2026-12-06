<?php
/**
 * Competition seasons administration panel
 *
 * @package Racketmanager/Admin/Templates
 */

namespace Racketmanager;

use Racketmanager\Admin\View_Models\Tournament_Competition_Config_Page_View_Model;

/** @var Tournament_Competition_Config_Page_View_Model $vm */
$competition   = $vm->competition;
$tournament    = $vm->tournament;
$rules_options = $vm->rules_options;
$clubs         = $vm->clubs;
$events        = $vm->events;
$tab           = $vm->tab;
$config        = $vm->config;
$title         = $vm->title;
$mode          = $vm->config->mode ?? '';

$validator           = new \stdClass();
$validator->err_flds = array();
$validator->err_msgs = array();
if ( isset( $vm->errors ) && $vm->errors instanceof \Racketmanager\Admin\View_Models\Error_Bag ) {
    foreach ( $vm->errors->all() as $fld => $msg ) {
        $validator->err_flds[] = $fld;
        $validator->err_msgs[] = $msg;
    }
}

$comp_type = $vm->competition->get_type() . 's';
if ( empty( $tournament ) ) {
    $breadcrumb_link = '<a href="' . esc_url( \Racketmanager\Public_Api::manage_url( $comp_type, 'seasons', [ 'competition_id' => (string) $vm->competition->id ] ) ) . '">' . esc_html( $vm->competition->name ) . '</a>';
    $add_link        = '';
} else {
    $breadcrumb_link = '<a href="' . esc_url( \Racketmanager\Public_Api::manage_url( 'tournaments', 'tournament', [ 'tournament' => (string) $tournament->id ] ) ) . '">' . esc_html( $tournament->name ) . '</a>';
    $add_link        = '&amp;tournament=' . $tournament->id;
}
?>
<div>
    <div class="alert_rm" id="alert-season" style="display:none;">
        <div class="alert__body">
            <div class="alert__body-inner" id="alert-season-response">
            </div>
        </div>
    </div>
<div class="container">
    <div class="row justify-content-end">
        <div class="col-auto racketmanager_breadcrumb">
            <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $comp_type ) ); ?>"><?php echo esc_html( ucfirst( $vm->competition->get_type() ) ); ?>s</a> &raquo; <?php echo $breadcrumb_link; ?> &raquo; <?php esc_html_e( 'Configuration', 'racketmanager' ); ?>
        </div>
    </div>
    <div class="row justify-content-between">
        <div class="col-auto">
            <h1><?php echo esc_html( $title ); ?></h1>
        </div>
        <div class="">
            <?php
            $config_action_args = [
                'competition_id' => (string) $vm->competition->id,
            ];
            if ( ! empty( $tournament ) ) {
                $config_action_args['tournament'] = (string) $tournament->id;
                $config_action_url = \Racketmanager\Public_Api::manage_url( 'tournaments', 'config', $config_action_args );
            } else {
                $config_action_url = \Racketmanager\Public_Api::manage_url( $comp_type, 'config', $config_action_args );
            }
            ?>
            <form action="<?php echo esc_url( $config_action_url ); ?>" method="post" class="">
                <?php wp_nonce_field( 'racketmanager_manage-competition-config', 'racketmanager_nonce' ); ?>
                <input type="hidden" class="active-tab" name="active-tab" value="<?php echo esc_attr( $vm->tab ); ?>" />
                <input type="hidden" class="mode" name="mode" value="<?php echo esc_attr( $mode ); ?>" />
                <div class="mb-3">
                    <nav class="navbar navbar-expand-lg bg-body-tertiary">
                        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbar<?php echo esc_attr( $vm->competition->id ); ?>" aria-controls="navbar<?php echo esc_attr( $vm->competition->get_type() ); ?>" aria-expanded="false" aria-label="Toggle navigation">
                            <span class="navbar-toggler-icon"></span>
                        </button>
                        <div class="collapse navbar-collapse" id="navbar<?php echo esc_attr( $vm->competition->id ); ?>">
                            <ul class="nav nav-pills">
                                <li class="nav-item">
                                    <button class="nav-link" id="general-tab" data-bs-toggle="tab" data-bs-target="#general" type="button" role="tab" aria-controls="general" aria-selected="true"><?php esc_html_e( 'General', 'racketmanager' ); ?></button>
                                </li>
                                <li class="nav-item">
                                    <button class="nav-link" id="constitution-tab" data-bs-toggle="tab" data-bs-target="#constitution" type="button" role="tab" aria-controls="constitution" aria-selected="true"><?php esc_html_e( 'Constitution', 'racketmanager' ); ?></button>
                                </li>
                                <li class="nav-item">
                                    <button class="nav-link" id="matches-tab" data-bs-toggle="tab" data-bs-target="#matches" type="button" role="tab" aria-controls="matches" aria-selected="true"><?php esc_html_e( 'Matches', 'racketmanager' ); ?></button>
                                </li>
                                <li class="nav-item">
                                    <button class="nav-link" id="fixtures-tab" data-bs-toggle="tab" data-bs-target="#fixtures" type="button" role="tab" aria-controls="fixtures" aria-selected="true"><?php esc_html_e( 'Fixtures', 'racketmanager' ); ?></button>
                                </li>
                                <li class="nav-item">
                                    <button class="nav-link" id="display-tab" data-bs-toggle="tab" data-bs-target="#display" type="button" role="tab" aria-controls="display" aria-selected="true"><?php esc_html_e( 'Display', 'racketmanager' ); ?></button>
                                </li>
                                <li class="nav-item">
                                    <button class="nav-link" id="events-tab" data-bs-toggle="tab" data-bs-target="#events" type="button" role="tab" aria-controls="events" aria-selected="true"><?php esc_html_e( 'Events', 'racketmanager' ); ?></button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="rules-tab" data-bs-toggle="tab" data-bs-target="#rules" type="button" role="tab" aria-controls="rules" aria-selected="false"><?php esc_html_e( 'Rules', 'racketmanager' ); ?></button>
                                </li>
                                <?php
                                if ( 'league' === $vm->competition->get_type() ) {
                                    ?>
                                    <li class="nav-item">
                                        <button class="nav-link" id="availability-tab" data-bs-toggle="tab" data-bs-target="#availability" type="button" role="tab" aria-controls="availability" aria-selected="true"><?php esc_html_e( 'Availability', 'racketmanager' ); ?></button>
                                    </li>
                                    <?php
                                }
                                ?>
                            </ul>
                        </div>
                    </nav>
                </div>
                <div class="mb-3">
                    <input type="hidden" name="competition_id" value="<?php echo esc_html( $vm->competition->id ); ?>" />
                    <button name="updateCompetitionConfig" class="btn btn-primary"><?php esc_html_e( 'Save Settings', 'racketmanager' ); ?></button>
                </div>
                <div class="tab-content">
                    <div class="tab-pane fade" id="general" role="tabpanel" aria-labelledby="general-tab">
                        <h2><?php esc_html_e( 'General', 'racketmanager' ); ?></h2>
                        <?php require RACKETMANAGER_PATH . 'templates/admin/competition/include/settings/general.php'; ?>
                    </div>
                    <div class="tab-pane fade" id="constitution" role="tabpanel" aria-labelledby="constitution-tab">
                        <h2><?php esc_html_e( 'Constitution', 'racketmanager' ); ?></h2>
                        <?php require RACKETMANAGER_PATH . 'templates/admin/competition/include/settings/constitution.php'; ?>
                    </div>
                    <div class="tab-pane fade" id="matches" role="tabpanel" aria-labelledby="matches-tab">
                        <h2><?php esc_html_e( 'Matches', 'racketmanager' ); ?></h2>
                        <?php require RACKETMANAGER_PATH . 'templates/admin/competition/include/settings/matches.php'; ?>
                    </div>
                    <div class="tab-pane fade" id="fixtures" role="tabpanel" aria-labelledby="fixtures-tab">
                        <h2><?php esc_html_e( 'Fixtures', 'racketmanager' ); ?></h2>
                        <?php require RACKETMANAGER_PATH . 'templates/admin/competition/include/settings/fixtures.php'; ?>
                    </div>
                    <div class="tab-pane fade" id="display" role="tabpanel" aria-labelledby="display-tab">
                        <h2><?php esc_html_e( 'Display', 'racketmanager' ); ?></h2>
                        <?php require RACKETMANAGER_PATH . 'templates/admin/competition/include/settings/display.php'; ?>
                    </div>
                    <div class="tab-pane fade" id="events" role="tabpanel" aria-labelledby="events-tab">
                        <h2><?php esc_html_e( 'Events', 'racketmanager' ); ?></h2>
                        <?php require RACKETMANAGER_PATH . 'templates/admin/competition/include/settings/events.php'; ?>
                    </div>
                    <div class="tab-pane fade" id="rules" role="tabpanel" aria-labelledby="rules-tab">
                        <h2><?php esc_html_e( 'Rules', 'racketmanager' ); ?></h2>
                        <?php require RACKETMANAGER_PATH . 'templates/admin/competition/include/settings/rules.php'; ?>
                    </div>
                    <?php
                    if ( 'league' === $vm->competition->get_type() ) {
                        ?>
                        <div class="tab-pane fade" id="availability" role="tabpanel" aria-labelledby="availability-tab">
                            <h2><?php esc_html_e( 'Availability', 'racketmanager' ); ?></h2>
                            <?php require RACKETMANAGER_PATH . 'templates/admin/competition/include/settings/availability.php'; ?>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </form>
        </div>
        <?php
        if ( ! empty( $error_tab ) ) {
            $tab = $error_tab; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        } else {
            $tab = $vm->tab;
        }
        ?>
        <script type='text/javascript'>
        (function () {
            function init() {
                if (window.Racketmanager && typeof window.Racketmanager.activaTab === 'function') {
                    window.Racketmanager.activaTab('<?php echo esc_html( $tab ); ?>');
                }
            }
            if (document.readyState !== 'loading') {
                init();
            } else {
                document.addEventListener('DOMContentLoaded', init);
            }
        })();
        </script>
    </div>
</div>
