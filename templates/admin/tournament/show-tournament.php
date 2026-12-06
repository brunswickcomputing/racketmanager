<?php
/**
 * Tournament view administration panel
 *
 * @package Racketmanager/Admin/Templates
 */

namespace Racketmanager;

use Racketmanager\Admin\View_Models\Tournament_Overview_Page_View_Model;
use Racketmanager\Application\Ports\View_Renderer_Interface;

// Preferred input.
$vm = isset( $vm ) && ( $vm instanceof Tournament_Overview_Page_View_Model ) ? $vm : null;

// BC fallback: allow legacy locals if $vm isn't provided.
if ( $vm ) {
    $tab               = $vm->tab;
    $tournament        = $vm->tournament;
    $overview          = $vm->overview;
    $events            = $vm->events;
    $confirmed_entries = $vm->confirmed_entries;
    $unpaid_entries    = $vm->unpaid_entries;
    $pending_entries   = $vm->pending_entries;
    $withdrawn_entries = $vm->withdrawn_entries;
}

/** @var string $tab */
/** @var object $tournament */
/** @var View_Renderer_Interface $renderer */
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
    <div class='row justify-content-end'>
        <div class='col-auto racketmanager_breadcrumb'>
            <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'tournaments' ) ); ?>"><?php esc_html_e( 'RacketManager Tournaments', 'racketmanager' ); ?></a> &raquo; <?php echo esc_html( $tournament->name ); ?>
        </div>
    </div>
    <h1><?php echo esc_html( $tournament->name ); ?></h1>
    <div class="row mb-3">
        <nav class="navbar navbar-expand-lg bg-body-tertiary">
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarTournament" aria-controls="navbarTournament" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarTournament">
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
                    <?php
                    if ( $tournament->is_active ) {
                        ?>
                        <li class="nav-item">
                            <a class="nav-link" id="plan-tab" href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'tournaments', 'plan', [ 'tournament' => (string) $tournament->id ] ) ); ?>" type="button" role="tab"><?php esc_html_e( 'Plan', 'racketmanager' ); ?></a>
                        </li>
                        <?php
                    }
                    ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'tournaments', 'setup', [ 'tournament' => (string) $tournament->id, 'season' => (string) $tournament->season ] ) ); ?>" type="button" role="tab"><?php esc_html_e( 'Setup', 'racketmanager' ); ?></a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'tournaments', 'config', [ 'competition_id' => (string) $tournament->competition_id, 'tournament' => (string) $tournament->id ] ) ); ?>" type="button" role="tab"><?php esc_html_e( 'Config', 'racketmanager' ); ?></a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" id="contact-tab" href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'tournaments', 'contact', [ 'tournament' => (string) $tournament->id ] ) ); ?>" type="button" role="tab"><?php esc_html_e( 'Contact', 'racketmanager' ); ?></a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" id="information-tab" href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'tournaments', 'information', [ 'tournament' => (string) $tournament->id ] ) ); ?>" type="button" role="tab"><?php esc_html_e( 'Information', 'racketmanager' ); ?></a>
                    </li>
                </ul>
            </div>
        </nav>
    </div>
    <div class="tab-content">
        <div class="tab-pane" id="overview" role="tabpanel" aria-labelledby="overview-tab">
            <h2><?php esc_html_e( 'Overview', 'racketmanager' ); ?></h2>
            <?php $renderer->render( 'admin/tournament/overview', $vm ); ?>
        </div>
        <div class="tab-pane" id="events" role="tabpanel" aria-labelledby="events-tab">
            <h2><?php esc_html_e( 'Events', 'racketmanager' ); ?></h2>
            <?php $renderer->render( 'admin/tournament/events', $vm ); ?>
        </div>
        <div class="tab-pane" id="entries" role="tabpanel" aria-labelledby="entries-tab">
            <h2><?php esc_html_e( 'Entries', 'racketmanager' ); ?></h2>
            <?php $renderer->render( 'admin/tournament/entries', $vm ); ?>
        </div>
    </div>
