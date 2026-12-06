<?php
/**
 * League main page administration panel
 *
 * @package Racketmanager/Templates
 */

namespace Racketmanager;

use Racketmanager\Admin\View_Models\League_Standings_Page_View_Model;

/** @var League_Standings_Page_View_Model $vm */
$tab              = $vm->tab;
$league           = $vm->league;
$season           = $vm->season;
$seasons          = $vm->seasons;
$group            = $vm->group;
$league_mode      = $vm->league_mode;
$teams            = $vm->teams;
$cup              = $vm->cup;
$finals           = $vm->finals;
$matches          = $vm->matches;
$pagination_matches = $vm->pagination_matches;
$crosstable_teams = $vm->crosstable_teams;
$crosstable_cells = $vm->crosstable_cells;
$match_day        = $vm->match_day;
$team_id          = $vm->team_id;
$options          = $vm->options;
$menu             = $vm->menu;

/** @var string $tab */
/** @var object $league */
/** @var string $season */
/** @var array  $seasons */
/** @var string $group */
/** @var string $league_mode */
$competition_type = $league->event->competition->type instanceof \BackedEnum ? $league->event->competition->type->value : (string) ( $league->event->competition->type ?? '' );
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
<div class="container">
    <div class="row justify-content-end">
        <div class="col-auto racketmanager_breadcrumb">
            <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $competition_type . 's' ) ); ?>"><?php echo esc_html( ucfirst( $competition_type ) ); ?>s</a> &raquo; <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $competition_type . 's', 'seasons', [ 'competition_id' => (string) $league->event->competition->id ] ) ); ?>"><?php echo esc_html( $league->event->competition->name ); ?></a> &raquo; <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $competition_type . 's', 'overview', [ 'competition_id' => (string) $league->event->competition->id, 'season' => (string) $season ] ) ); ?>"><?php echo esc_html( $season ); ?></a> &raquo; <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $competition_type . 's', 'event', [ 'event_id' => (string) $league->event->id, 'season' => (string) $league->current_season['name'] ] ) ); ?>"><?php echo esc_html( $league->event->name ); ?></a> &raquo; <?php echo esc_html( $league->name ?? $league->title ?? '' ); ?>
        </div>
    </div>
    <h1><?php echo esc_html( $league->name ?? $league->title ?? '' ); ?></h1>
    <!-- League Menu -->
    <div>
        <div class="row justify-content-between">
            <div class="col-auto">
                <?php
                foreach ( $menu as $key => $menu_item ) {
                    if ( isset( $menu_item['show'] ) && $menu_item['show'] ) {
                        ?>
                        <a class="btn btn-secondary" href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $competition_type . 's', (string) $key, [ 'league_id' => (string) $league->id, 'season' => (string) $season, 'group' => (string) $group ] ) ); ?>"><?php echo esc_html( $menu_item['title'] ); ?></a>
                        <?php
                    }
                }
                ?>
            </div>
            <?php
            if ( ! empty( $seasons ) ) {
                ?>
                <!-- Season Dropdown -->
                <div class="col-auto">
                    <form action="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $competition_type . 's', 'league' ) ); ?>" method="get" class="form-control">
                        <?php if ( ! \Racketmanager\Public_Api::is_manage_portal_context() ) : ?>
                            <input type="hidden" name="page" value="racketmanager-<?php echo esc_attr( $competition_type ); ?>s" />
                            <input type="hidden" name="view" value="league" />
                        <?php endif; ?>
                        <input type="hidden" name="league_id" value="<?php echo esc_html( $league->id ); ?>" />
                        <label for="season" style="vertical-align: middle;"><?php esc_html_e( 'Season', 'racketmanager' ); ?></label>
                        <select size="1" name="season" id="season">
                            <?php
                            foreach ( $seasons as $season_entry ) {
                                ?>
                                <option value="<?php echo esc_html( $season_entry['name'] ); ?>"
                                <?php
                                if ( strval( $season_entry['name'] ) === $season ) {
                                    echo ' selected="selected"';
                                }
                                ?>
                                >
                                <?php echo esc_html( $season_entry['name'] ); ?>
                                </option>
                                <?php
                            }
                            ?>
                        </select>
                        <button class="btn btn-secondary" type="submit">
                            <?php esc_html_e( 'Show', 'racketmanager' ); ?>
                        </button>
                    </form>
                </div>
                <?php
            }
            ?>
        </div>
    </div>

    <?php
    if ( 'championship' === $league_mode ) {
        require RACKETMANAGER_PATH . 'templates/admin/championship.php';
    } else {
        ?>
        <div>
            <!-- Nav tabs -->
            <ul class="nav nav-tabs" id="myTab" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="standings-tab" data-bs-toggle="tab" data-bs-target="#standings" type="button" role="tab" aria-controls="standings" aria-selected="true"><?php esc_html_e( 'Standings', 'racketmanager' ); ?></button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="crosstable-tab" data-bs-toggle="tab" data-bs-target="#crosstable" type="button" role="tab" aria-controls="crosstable" aria-selected="false"><?php esc_html_e( 'Crosstable', 'racketmanager' ); ?></button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="matches-tab" data-bs-toggle="tab" data-bs-target="#matches" type="button" role="tab" aria-controls="matches" aria-selected="false"><?php esc_html_e( 'Match Plan', 'racketmanager' ); ?></button>
                </li>
            </ul>
            <!-- Tab panes -->
            <div class="tab-content">
                <div class="tab-pane fade" id="standings" role="tabpanel" aria-labelledby="standings-tab">
                    <h2><?php esc_html_e( 'Standings', 'racketmanager' ); ?></h2>
                    <?php require_once RACKETMANAGER_PATH . 'templates/admin/league/standings.php'; ?>
                </div>
                <div class="tab-pane fade" id="crosstable" role="tabpanel" aria-labelledby="crosstable-tab">
                    <h2><?php esc_html_e( 'Crosstable', 'racketmanager' ); ?></h2>
                    <?php require_once RACKETMANAGER_PATH . 'templates/admin/league/crosstable.php'; ?>
                </div>
                <div class="tab-pane fade" id="matches" role="tabpanel" aria-labelledby="matches-tab">
                    <h2><?php esc_html_e( 'Matches', 'racketmanager' ); ?></h2>
                    <?php require_once RACKETMANAGER_PATH . 'templates/admin/league/matches.php'; ?>
                </div>
            </div>
        </div>
        <?php
        }
    ?>
</div>
