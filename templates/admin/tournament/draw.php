<?php
/**
 * Tournament draw administration panel
 *
 * @package Racketmanager/Admin/Templates
 */

namespace Racketmanager;

use Racketmanager\Application\Admin\DTO\Tournament_Draw_Page_View_Model;
use Racketmanager\Application\Ports\View_Renderer_Interface;

// Preferred input.
$vm = isset( $vm ) && ( $vm instanceof Tournament_Draw_Page_View_Model ) ? $vm : null;

// BC fallback.
if ( $vm ) {
    $tab        = $vm->tab; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- template-scoped variable.
    $tournament = $vm->tournament;
    $league     = $vm->league;
    $season     = $vm->season;
}

$tournament_url = \Racketmanager\Public_Api::manage_url(
    'tournaments',
    'tournament',
    [
        'tournament' => (string) $tournament->id,
        'season'     => (string) $tournament->season,
    ]
);

/** @var string $tab */
/** @var object $tournament */
/** @var object $league */
/** @var string $season */
/** @var View_Renderer_Interface $renderer */
?>
<?php if ( ! empty( $tab ) ) : ?>
<div hidden data-action="activate-tab" data-tabid="<?php echo esc_attr( $tab ); ?>"></div>
<?php endif; ?>
<div class="container">
    <div class='row justify-content-end'>
        <div class='col-auto racketmanager_breadcrumb'>
            <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'tournaments' ) ); ?>"><?php esc_html_e( 'RacketManager Tournaments', 'racketmanager' ); ?></a> &raquo; <a href="<?php echo esc_url( $tournament_url ); ?>"><?php echo esc_html( $tournament->name ); ?></a> &raquo; <?php echo esc_html( $league->name ?? ( isset( $league->title ) ? $league->title : '' ) ); ?>
        </div>
    </div>
    <h1><?php echo esc_html( $league->name ?? ( isset( $league->title ) ? $league->title : '' ) ); ?> - <?php echo esc_html( $tournament->name ); ?></h1>
    <?php $renderer->render( 'admin/includes/championship-tabs', $vm ); ?>
</div>
