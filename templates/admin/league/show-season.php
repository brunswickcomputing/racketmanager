<?php
/**
 * Season view administration panel
 *
 * @package Racketmanager/Admin/Templates
 */

namespace Racketmanager;

use Racketmanager\Admin\View_Models\League_Overview_Page_View_Model;

/** @var League_Overview_Page_View_Model $vm */
$competition          = $vm->competition;
$season               = $vm->season;
$competition_overview = $vm->competition_overview;
$competition_events   = $vm->competition_events;
$current_season       = $vm->current_season;
$entry_urls           = $vm->entry_urls;
$tab                  = $vm->tab; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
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
<div class='container'>
    <div class="row justify-content-end">
        <div class="col-auto racketmanager_breadcrumb">
            <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $competition->get_type() . 's' ) ); ?>"><?php echo esc_html( ucfirst( $competition->get_type() ) ); ?>s</a> &raquo; <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $competition->get_type() . 's', 'seasons', [ 'competition_id' => (string) $competition->id ] ) ); ?>"><?php echo esc_html( $competition->name ); ?></a> &raquo; <?php echo esc_html( $season ); ?>
        </div>
    </div>
    <h1><?php echo esc_html( $competition->name ); ?> - <?php echo esc_html( $season ); ?></h1>
    <div class="row mb-3">
        <nav class="navbar navbar-expand-lg bg-body-tertiary">
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbar<?php echo esc_attr( $competition->get_type() ); ?>" aria-controls="navbar<?php echo esc_attr( $competition->get_type() ); ?>" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbar<?php echo esc_attr( $competition->get_type() ); ?>">
                <ul class="nav nav-pills">
                    <li class="nav-item">
                        <button class="nav-link" id="overview-tab" data-bs-toggle="tab" data-bs-target="#overview" type="button" role="tab" aria-controls="overview" aria-selected="true"><?php esc_html_e( 'Overview', 'racketmanager' ); ?></button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" id="events-tab" data-bs-toggle="tab" data-bs-target="#events" type="button" role="tab" aria-controls="events" aria-selected="true"><?php esc_html_e( 'Events', 'racketmanager' ); ?></button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" id="entries-tab" data-bs-toggle="tab" data-bs-target="#entries" type="button" role="tab" aria-controls="entries" aria-selected="true"><?php esc_html_e( 'Entries', 'racketmanager' ); ?></button>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" id="plan-tab" href="
                        <?php
                        echo esc_url(
                            \Racketmanager\Public_Api::manage_url(
                                $competition->get_type() . 's',
                                'plan',
                                [
                                    'competition_id' => (string) $competition->id,
                                    'season'         => $season,
                                ]
                            )
                        );
                        ?>
                        " type="button" role="tab"><?php esc_html_e( 'Schedule', 'racketmanager' ); ?></a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="
                        <?php
                        echo esc_url(
                            \Racketmanager\Public_Api::manage_url(
                                $competition->get_type() . 's',
                                'setup',
                                [
                                    'competition_id' => (string) $competition->id,
                                    'season'         => $season,
                                ]
                            )
                        );
                        ?>
                        " type="button" role="tab"><?php esc_html_e( 'Setup', 'racketmanager' ); ?></a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="
                        <?php
                        echo esc_url(
                            \Racketmanager\Public_Api::manage_url(
                                $competition->get_type() . 's',
                                'contact',
                                [
                                    'competition_id' => (string) $competition->id,
                                    'season'         => $season,
                                ]
                            )
                        );
                        ?>
                        " type="button" role="tab"><?php esc_html_e( 'Contact', 'racketmanager' ); ?></a>
                    </li>
                </ul>
            </div>
        </nav>
    </div>
    <div class="tab-content">
        <div class="tab-pane" id="overview" role="tabpanel" aria-labelledby="overview-tab">
            <h2><?php esc_html_e( 'Overview', 'racketmanager' ); ?></h2>
            <?php require RACKETMANAGER_PATH . 'templates/admin/includes/overview.php'; ?>
        </div>
        <div class="tab-pane" id="events" role="tabpanel" aria-labelledby="events-tab">
            <h2><?php esc_html_e( 'Events', 'racketmanager' ); ?></h2>
            <?php require 'events.php'; ?>
        </div>
        <div class="tab-pane" id="entries" role="tabpanel" aria-labelledby="entries-tab">
            <h2><?php esc_html_e( 'Entries', 'racketmanager' ); ?></h2>
            <?php require RACKETMANAGER_PATH . 'templates/admin/includes/entries.php'; ?>
        </div>
    </div>
