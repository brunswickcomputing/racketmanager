<?php
/**
 * Club Players main page administration panel
 *
 * @package Racketmanager/Admin/Templates
 */

namespace Racketmanager;

use Racketmanager\Admin\View_Models\Club_Players_Page_View_Model;
use Racketmanager\Infrastructure\Wordpress\Messages\Match_Type_Lookup;

/** @var Club_Players_Page_View_Model $vm */
$club    = $vm->club;
$players = $vm->players;
$active  = $vm->active;
$gender  = $vm->gender;
$club_id = $vm->club_id;
?>
<div class="container">
    <div class="row justify-content-end">
        <div class="col-auto racketmanager_breadcrumb">
            <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'clubs' ) ); ?>"><?php esc_html_e( 'Clubs', 'racketmanager' ); ?></a> &raquo; <?php echo esc_html( $club->shortcode ); ?>  &raquo;  <?php esc_html_e( 'Players', 'racketmanager' ); ?>
        </div>
    </div>
    <h1><?php esc_html_e( 'Players', 'racketmanager' ); ?> - <?php echo esc_html( $club->name ); ?></h1>

    <!-- Add player -->
    <div class="mb-3">
        <!-- Add Player -->
        <h2><?php esc_html_e( 'Add Player', 'racketmanager' ); ?></h2>
        <?php require_once RACKETMANAGER_PATH . 'templates/admin/includes/player.php'; ?>
    </div>

    <div class="mb-3">
        <h2><?php esc_html_e( 'View Players', 'racketmanager' ); ?></h2>
        <form id="players-filter" method="get" action="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'clubs', 'players' ) ); ?>" class="form-control mb-3">
            <?php if ( ! \Racketmanager\Public_Api::is_manage_portal_context() ) : ?>
                <input type="hidden" name="page" value="<?php echo esc_html( 'racketmanager-clubs' ); ?>" />
                <input type="hidden" name="view" value="<?php echo esc_html( 'players' ); ?>" />
            <?php endif; ?>
            <input type="hidden" name="club_id" value="<?php echo esc_html( $club->id ); ?>" />
            <label for="activeFilter" class="visually-hidden"><?php esc_html_e( 'Player type', 'racketmanager' ); ?></label><select class="" name="active" id="activeFilter">
                <option value="" <?php selected( '', $active ); ?>><?php esc_html_e( 'All players', 'racketmanager' ); ?></option>
                <option value="true" <?php selected( 'true', $active ); ?>><?php esc_html_e( 'Active', 'racketmanager' ); ?></option>
            </select>
            <label for="genderFilter" class="visually-hidden"><?php esc_html_e( 'Gender', 'racketmanager' ); ?></label><select class="" name="gender" id="genderFilter">
                <option value="" <?php selected( '', $gender ); ?>><?php esc_html_e( 'All genders', 'racketmanager' ); ?></option>
                <option value="F" <?php selected( 'F', $gender ); ?>><?php esc_html_e( 'Female', 'racketmanager' ); ?></option>
                <option value="M" <?php selected( 'M', $gender ); ?>><?php esc_html_e( 'Male', 'racketmanager' ); ?></option>
            </select>
            <button class="btn btn-secondary"><?php esc_html_e( 'Filter', 'racketmanager' ); ?></button>
        </form>
        <form id="players-action" method="post" action="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'clubs', 'players', [ 'club_id' => (string) $club->id ] ) ); ?>" class="form-control">
            <?php wp_nonce_field( 'racketmanager_club-players-bulk', 'racketmanager_nonce' ); ?>
            <div class="row gx-3 mb-3 align-items-center">
                <!-- Bulk Actions -->
                <div class="col-auto">
                    <label>
                        <select class="form-select" name="action">
                            <option value="-1" selected="selected"><?php esc_html_e( 'Bulk Actions', 'racketmanager' ); ?></option>
                            <option value="delete"><?php esc_html_e( 'Remove', 'racketmanager' ); ?></option>
                        </select>
                    </label>
                </div>
                <div class="col-auto">
                    <input type="hidden" name="club_id" value="<?php echo esc_html( $club->id ); ?>" />
                    <button name="doClubPlayerDel" id="doClubPlayerDel" class="btn btn-primary"><?php esc_html_e( 'Apply', 'racketmanager' ); ?></button>
                    <button name="doPlayerRatings" id="doPlayerRatings" class="btn btn-secondary"><?php esc_html_e( 'Player Ratings', 'racketmanager' ); ?></button>
                </div>
            </div>
            <table class="table table-striped">
                <thead class="table-dark">
                    <tr>
                        <th class="col-1 col-md-1 check-column"><label for="checkAll" class="visually-hidden"><?php esc_html_e( 'Check all', 'racketmanager' ); ?></label><input type="checkbox" id="checkAll" data-action="check-all" data-target="players-action" /></th>
                        <th class="col-4 col-md-2"><?php esc_html_e( 'Name', 'racketmanager' ); ?></th>
                        <th class="col-4 col-md-2"><?php esc_html_e( 'Rating', 'racketmanager' ); ?></th>
                        <th class="col-2 col-md-1"><?php esc_html_e( 'LTA Tennis Number', 'racketmanager' ); ?></th>
                    </tr>
                </thead>
                <?php
                if ( $players ) {
                    ?>
                    <tbody>
                    <?php
                    foreach ( $players as $player ) {
                        ?>
                        <tr class="">
                            <td class="col-1 col-md-1 check-column">
                                <?php
                                if ( ! isset( $player->removal_date ) ) {
                                    ?>
                                    <label for="clubPlayer-<?php echo esc_html( $player->registration_id ); ?>" class="visually-hidden"><?php esc_html_e( 'Check', 'racketmanager' ); ?></label><input type="checkbox" value="<?php echo esc_html( $player->registration_id ); ?>" name="clubPlayer[<?php echo esc_html( $player->registration_id ); ?>]" id="clubPlayer-<?php echo esc_html( $player->registration_id ); ?>" />
                                    <?php
                                }
                                ?>
                            </td>
                            <td class="col-4 col-md-2">
                                <?php
                                if ( ! isset( $player->removal_date ) ) {
                                    echo '<a href="' . esc_url(
                                        \Racketmanager\Public_Api::manage_url(
                                            'clubs',
                                            'player',
                                            [
                                                'club_id' => (string) $club->id,
                                                'player_id' => (string) $player->user_id,
                                            ]
                                        )
                                    ) . '">';
                                }
                                echo esc_html( $player->display_name );
                                if ( ! isset( $player->removal_date ) ) {
                                    echo '</a>';
                                }
                                ?>
                            </td>
                            <td class="col-4 col-md-2">
                                <?php
                                $match_types = Match_Type_Lookup::all();
                                $wtn         = $player->wtn ?? array();
                                $wtn_display = '';
                                foreach ( $match_types as $match_type => $description ) {
                                    if ( ! empty( $wtn_display ) ) {
                                        $wtn_display .= ' - ';
                                    }
                                    if ( ! empty( $wtn[ $match_type ] ) ) {
                                        $wtn_display .= '[' . $wtn[ $match_type ] . ']';
                                    }
                                }
                                echo esc_html( $wtn_display );
                                ?>
                            </td>
                            <td class="col-2 col-md-1"><?php echo esc_html( $player->btm ); ?></td>
                        </tr>
                        <?php
                    }
                    ?>
                    </tbody>
                    <?php
                }
                ?>
            </table>
        </form>
    </div>
</div>
