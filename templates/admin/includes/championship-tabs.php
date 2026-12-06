<?php
/**
 * Championship admin page
 *
 * @package Racketmanager/Templates
 */

namespace Racketmanager;

use Racketmanager\Admin\View_Models\Cup_Draw_Page_View_Model;
use Racketmanager\Admin\View_Models\League_Standings_Page_View_Model;
use Racketmanager\Admin\View_Models\Tournament_Draw_Page_View_Model;
use Racketmanager\Domain\Competition\Final_Round_Lookup;
use stdClass;

/** @var Tournament_Draw_Page_View_Model|Cup_Draw_Page_View_Model|League_Standings_Page_View_Model|stdClass $vm */
// Read page and view generically from $vm, $vars, or parent locals.
$page = $vm->page ?? ( $page ?? ( $vars['page'] ?? null ) ); //phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
$view = $vm->view ?? ( $view ?? ( $vars['view'] ?? null ) );

// Preferred input (when included from draw template).
$draw_vm = isset( $vm ) && ( $vm instanceof Tournament_Draw_Page_View_Model ) ? $vm : null;

// BC fallback.
if ( $draw_vm ) {
    $league     = $draw_vm->league;
    $season     = $draw_vm->season;
    $tournament = $draw_vm->tournament;
} else {
    $league     = $league ?? ( $vm->league ?? null );
    $season     = $season ?? ( $vm->season ?? null );
    $tournament = $tournament ?? ( $vm->tournament ?? null );
}

/** @var object $league */
/** @var string $season */
/** @var object|null $tournament */
?>
<!-- Nav tabs -->
    <ul class="nav nav-pills" id="myTab" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="draw-tab" data-bs-toggle="pill" data-bs-target="#draw" type="button" role="tab" aria-controls="draw" aria-selected="true"><?php esc_html_e( 'Draw', 'racketmanager' ); ?></button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="fixtures-tab" data-bs-toggle="pill" data-bs-target="#fixtures" type="button" role="tab" aria-controls="fixtures" aria-selected="false"><?php esc_html_e( 'Fixtures', 'racketmanager' ); ?></button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="preliminary-tab" data-bs-toggle="pill" data-bs-target="#preliminary" type="button" role="tab" aria-controls="preliminary" aria-selected="false"><?php esc_html_e( 'Teams', 'racketmanager' ); ?></button>
        </li>
        <?php
        if ( $league->event->competition->is_tournament && ! empty( $tournament ) ) {
            ?>
            <li class="nav-item">
                <a class="nav-link" href="
                <?php
                echo esc_url(
                    \Racketmanager\Public_Api::manage_url(
                        'tournaments',
                        'setup-event',
                        [
                            'tournament' => (string) $tournament->id,
                            'league'     => (string) $league->id,
                            'season'     => (string) $tournament->season,
                        ]
                    )
                );
                ?>
                                            " type="button" role="tab"><?php esc_html_e( 'Setup', 'racketmanager' ); ?></a>
            </li>
            <?php
        } elseif ( $league->event->competition->is_cup ) {
            ?>
            <li class="nav-item">
                <a class="nav-link" href="
                <?php
                echo esc_url(
                    \Racketmanager\Public_Api::manage_url(
                        'cups',
                        'setup-event',
                        [
                            'competition_id' => (string) $league->event->competition->id,
                            'league'         => (string) $league->id,
                            'season'         => $season,
                        ]
                    )
                );
                ?>
                                            " type="button" role="tab"><?php esc_html_e( 'Setup', 'racketmanager' ); ?></a>
            </li>
            <?php
        }
        ?>
    </ul>
    <!-- Tab panes -->
    <div class="tab-content">
        <div class="tab-pane fade" id="draw" role="tabpanel" aria-labelledby="draw-tab">
            <h2><?php esc_html_e( 'Final Results', 'racketmanager' ); ?></h2>
            <?php require RACKETMANAGER_PATH . 'templates/admin/championship/final-results.php'; ?>
        </div>
        <div class="tab-pane fade" id="fixtures" role="tabpanel" aria-labelledby="fixtures-tab">
            <h2><?php echo esc_html( (string) Final_Round_Lookup::name( false, '__' ) ); ?></h2>
            <?php require RACKETMANAGER_PATH . 'templates/admin/championship/finals.php'; ?>
        </div>
        <div class="tab-pane fade" id="preliminary" role="tabpanel" aria-labelledby="preliminary-tab">
            <h2><?php esc_html_e( 'Teams', 'racketmanager' ); ?></h2>
            <?php require RACKETMANAGER_PATH . 'templates/admin/championship/preliminary.php'; ?>
        </div>
    </div>
