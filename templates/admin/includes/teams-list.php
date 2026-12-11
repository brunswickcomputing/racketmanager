<?php
/**
 * Team list administration panel
 *
 * @package Racketmanager_admin
 */

namespace Racketmanager;

use BackedEnum;
use Racketmanager\Admin\View_Models\Teams_List_Page_View_Model;

/** @var Teams_List_Page_View_Model $vm */
$league        = $vm->league;
$league_id     = $vm->league_id;
$season        = $vm->season;
$tournament_id = $vm->tournament_id ?? 0;
$tournament    = $vm->tournament;
$teams         = $vm->teams;
$action_type   = $vm->type;

/** @var object $league */
/** @var int $league_id */
/** @var string $season */
/** @var int $tournament_id */
/** @var object $tournament */
/** @var array $teams */
/** @var string $action_type */
$competition_type = $league->event->competition->type instanceof BackedEnum ? $league->event->competition->type->value : (string) ( $league->event->competition->type ?? '' );
if ( 'constitution' === $action_type ) {
    $page_title = __( 'Add Teams to Constitution', 'racketmanager' );
    $page_link  = $league->event->name;
    $breadcrumb = 'show-event&amp;event_id=' . $league->event_id;
    $link_ref   = \Racketmanager\Public_Api::manage_url( 'leagues', 'constitution', [ 'event_id' => (string) $league->event_id, 'season' => (string) $season ] );
} else {
    $page_title = __( 'Add Teams to League', 'racketmanager' );
    $page_link  = ( isset( $league->name ) ? $league->name : $league->title ) ?? '';
    $breadcrumb = 'show-league&amp;league_id=' . $league->id;
    $link_ref   = match ( $competition_type ) {
        'cup' => \Racketmanager\Public_Api::manage_url( 'cups', 'draw', [ 'competition_id' => (string) $league->event->competition->id, 'league' => (string) $league->id, 'season' => (string) $season ] ),
        'tournament' => \Racketmanager\Public_Api::manage_url( 'tournaments', 'draw', [ 'tournament' => (string) $tournament_id, 'league' => (string) $league->id, 'season' => (string) $season ] ),
        default => \Racketmanager\Public_Api::manage_url( 'leagues', 'league', [ 'league_id' => (string) $league->id, 'season' => (string) $season ] ),
    };
}
$main_title = $page_link . ' - ' . $page_title;
?>
<div class="container">
    <div class="row justify-content-end">
        <div class="col-auto racketmanager_breadcrumb">
            <?php
            switch ( $competition_type ) {
                case 'cup':
                    ?>
                    <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'cups' ) ); ?>"><?php esc_html_e( 'Cups', 'racketmanager' ); ?></a> &raquo; <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'cups', 'draw', [ 'competition_id' => (string) $league->event->competition->id, 'league' => (string) $league->id, 'season' => (string) $season ] ) ); ?>"><?php echo esc_html( $page_link ); ?></a> &raquo; <?php echo esc_html( $page_title ); ?>
                    <?php
                    break;
                case 'tournament':
                    ?>
                    <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'tournaments' ) ); ?>"><?php esc_html_e( 'Tournaments', 'racketmanager' ); ?></a> &raquo; <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'tournaments', 'tournament', [ 'tournament' => (string) $tournament->id, 'season' => (string) $tournament->season ] ) ); ?>"><?php echo esc_html( $tournament->name ); ?></a> &raquo; <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'tournaments', 'draw', [ 'tournament' => (string) $tournament->id, 'season' => (string) $tournament->season, 'league' => (string) $league->id ] ) ); ?>"><?php echo esc_html( ( isset( $league->name ) ? $league->name : $league->title ) ?? '' ); ?></a> &raquo; <?php echo esc_html( $page_title ); ?>
                    <?php
                    break;
                default:
                    ?>
                    <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $competition_type . 's' ) ); ?>"><?php echo esc_html( ucfirst( $competition_type ) ); ?>s</a> &raquo; <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $competition_type . 's', 'seasons', [ 'competition_id' => (string) $league->event->competition->id ] ) ); ?>"><?php echo esc_html( $league->event->competition->name ); ?></a> &raquo; <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $competition_type . 's', 'overview', [ 'competition_id' => (string) $league->event->competition->id, 'season' => (string) $season ] ) ); ?>"><?php echo esc_html( $season ); ?></a> &raquo; <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $competition_type . 's', 'constitution', [ 'event_id' => (string) $league->event_id, 'season' => (string) $season ] ) ); ?>"><?php echo esc_html( $league->event->name ); ?></a> &raquo; <?php echo esc_html( $page_title ); ?>
                    <?php
                    break;
            }
            ?>
        </div>
    </div>
    <h1><?php echo esc_html( $main_title ); ?></h1>
    <form id="teams-filter" action="<?php echo esc_url( $link_ref ); ?>" method="post" enctype="multipart/form-data" name="teams_add">
        <?php wp_nonce_field( 'racketmanager_add-teams-bulk', 'racketmanager_nonce' ); ?>
        <input type="hidden" name="event_id" value="<?php echo esc_html( $league->event->id ); ?>" />
        <input type="hidden" name="league_id" value="<?php echo esc_html( $league_id ); ?>" />
        <input type="hidden" name="season" value="<?php echo esc_html( $season ); ?>" />
        <fieldset>
            <legend><?php esc_html_e( 'Select Teams to Add', 'racketmanager' ); ?></legend>
            <div class="row gx-3 mb-3 align-items-center">
                <!-- Bulk Actions -->
                <div class="col-auto">
                    <label>
                        <select class="form-select" name="action">
                            <option value="addTeamsToLeague"><?php esc_html_e( 'Add', 'racketmanager' ); ?></option>
                        </select>
                    </label>
                </div>
                <div class="col-auto">
                    <button name="doAddTeamToLeague" id="doAddTeamToLeague" class="btn btn-primary"><?php esc_html_e( 'Apply', 'racketmanager' ); ?></button>
                </div>
            </div>
            <div class="container">
                <div class="row table-header">
                    <div class="col-1 check-column"><label for="checkAll" class="visually-hidden"><?php esc_html_e( 'Check all', 'racketmanager' ); ?></label><input type="checkbox" id="checkAll" data-action="check-all" data-target="teams-filter" /></div>
                    <div class="col-1 column-num">ID</div>
                    <div class="col-3"><?php esc_html_e( 'Title', 'racketmanager' ); ?></div>
                    <div class="col-3"><?php esc_html_e( 'Affiliated Club', 'racketmanager' ); ?></div>
                    <div class="col-3"><?php esc_html_e( 'Stadium', 'racketmanager' ); ?></div>
                </div>
                <?php
                if ( $teams ) {
                    $class = '';
                    foreach ( $teams as $team ) {
                        $club_name = $team->club->shortcode ?? null;
                        ?>
                        <?php $class = ( 'alternate' === $class ) ? '' : 'alternate'; ?>
                        <div class="row table-row <?php echo esc_html( $class ); ?>">
                            <div class="col-1 check-column">
                                <label for="team-<?php echo esc_html( $team->id ); ?>" class="visually-hidden"><?php esc_html_e( 'Check', 'racketmanager' ); ?></label><input type="checkbox" value="<?php echo esc_html( $team->id ); ?>" name="team[<?php echo esc_html( $team->id ); ?>]" id="team-<?php echo esc_html( $team->id ); ?>" />
                            </div>
                            <div class="col-1 column-num"><?php echo esc_html( $team->id ); ?></div>
                            <div class="col-3"><?php echo esc_html( $team->title ); ?></div>
                            <div class="col-3"><?php echo esc_html( $club_name ); ?></div>
                            <div class="col-3"><?php echo esc_html( $team->stadium ); ?></div>
                        </div>
                        <?php
                    }
                }
                ?>
            </div>
        </fieldset>
    </form>
</div>
