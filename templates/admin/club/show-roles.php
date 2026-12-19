<?php
/**
 * Club roles main page administration panel
 *
 * @package Racketmanager/Templates/Admin
 */

namespace Racketmanager;

use Racketmanager\Admin\View_Models\Club_Roles_Page_View_Model;
use Racketmanager\Infrastructure\Wordpress\Messages\Club_Role_Lookup;

/** @var Club_Roles_Page_View_Model $vm */
$club         = $vm->club;
$roles        = $vm->roles;
$club_players = $vm->club_players;
$club_id      = $vm->club_id;
?>
<div class="container">
    <div class="row justify-content-end">
        <div class="col-auto racketmanager_breadcrumb">
            <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'clubs' ) ); ?>"><?php esc_html_e( 'Clubs', 'racketmanager' ); ?></a> &raquo; <?php echo esc_html( $club->shortcode ); ?>  &raquo; <?php esc_html_e( 'Roles', 'racketmanager' ); ?>
        </div>
    </div>
    <h1><?php esc_html_e( 'Roles', 'racketmanager' ); ?> - <?php echo esc_html( $club->name ); ?></h1>

    <!-- View Roles -->
    <div class="mb-3">
        <form id="roles-filter" method="post" action="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'clubs', 'roles', [ 'club_id' => (string) $club->id ] ) ); ?>" class="form-control">
            <?php wp_nonce_field( 'racketmanager_roles-bulk', 'racketmanager_nonce' ); ?>
            <div class="row gx-3 mb-3 align-items-center">
                <!-- Bulk Actions -->
                <div class="col-auto">
                    <label>
                        <select class="form-select" name="action">
                            <option value="-1" selected="selected"><?php esc_html_e( 'Bulk Actions', 'racketmanager' ); ?></option>
                            <option value="delete"><?php esc_html_e( 'Delete', 'racketmanager' ); ?></option>
                        </select>
                    </label>
                </div>
                <div class="col-auto">
                    <button name="delRole" id="delRole" class="btn btn-secondary"><?php esc_html_e( 'Apply', 'racketmanager' ); ?></button>
                </div>
            </div>
            <table class="table table-striped">
                <thead class="table-dark">
                    <tr>
                        <th class="col-1 check-column"><label for="selectAll" class="visually-hidden"><?php esc_html_e( 'Check all', 'racketmanager' ); ?></label><input type="checkbox" name="selectAll" id="selectAll" data-action="check-all" data-target="roles-filter" /></th>
                        <th class="col-1 column-num">ID</th>
                        <th class="col-3"><?php esc_html_e( 'Role', 'racketmanager' ); ?></th>
                        <th class="col-3"><?php esc_html_e( 'User', 'racketmanager' ); ?></th>
                    </tr>
                </thead>
                <?php
                if ( $roles ) {
                    ?>
                    <tbody>
                        <?php
                        foreach ( $roles as $club_assignment ) {
                            $role_details = Club_Role_Lookup::role( (string) ( $club_assignment->role_id ?? '' ) );
                            $role_label   = is_object( $role_details ) ? $role_details->desc : (string) ( $club_assignment->role->desc ?? '' );
                            ?>
                            <tr>
                                <td class="col-1 check-column">
                                    <label for="role-<?php echo esc_html( $club_assignment->id ); ?>" class="visually-hidden"><?php esc_html_e( 'Check', 'racketmanager' ); ?></label><input type="checkbox" value="<?php echo esc_html( $club_assignment->id ); ?>" name="role[<?php echo esc_html( $club_assignment->id ); ?>]" id="role-<?php echo esc_html( $club_assignment->id ); ?>" />
                                </td>
                                <td class="col-1 column-num"><?php echo esc_html( $club_assignment->id ); ?></td>
                                <td class="col-3 team-name"><?php echo esc_html( $role_label ); ?></td>
                                <td class="col-3"><?php echo esc_html( $club_assignment->user->display_name ); ?></td>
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
    <!-- Add New Role -->
    <div class="mb-3">
        <h3><?php esc_html_e( 'Add Role', 'racketmanager' ); ?></h3>
        <form action="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'clubs', 'roles', [ 'club_id' => (string) $club->id ] ) ); ?>" method="post" class="form-control">
            <?php wp_nonce_field( 'racketmanager_add-club-role', 'racketmanager_nonce' ); ?>
            <div class="row">
                <div class="col-md-6">
                    <div class="form-floating mb-3">
                        <select class="form-select" size='1' required="required" name='role_id' id='role_id'>
                            <option disabled selected><?php esc_html_e( 'Select role', 'racketmanager' ); ?></option>
                            <?php
                            $club_roles = Club_Role_Lookup::roles();
                            foreach ( $club_roles as $key => $club_role ) {
                                ?>
                                <option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $club_role->desc ); ?></option>
                                <?php
                            }
                            ?>
                        </select>
                        <label for="role_id"><?php esc_html_e( 'Role', 'racketmanager' ); ?></label>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-floating mb-3">
                        <select class="form-select" size='1' required="required" name='user_id' id='user_id'>
                            <option disabled selected><?php esc_html_e( 'Select user', 'racketmanager' ); ?></option>
                            <?php
                            foreach ( $club_players as $player ) {
                                ?>
                                <option value="<?php echo esc_attr( $player->user_id ); ?>"><?php echo esc_html( $player->display_name ); ?></option>
                                <?php
                            }
                            ?>
                        </select>
                        <label for="user_id"><?php esc_html_e( 'User', 'racketmanager' ); ?></label>
                    </div>
                </div>
            </div>
            <input type="hidden" name="club_id" value=<?php echo esc_html( $club->id ); ?> />
            <input type="hidden" name="addRole" value="role" />
            <input type="submit" name="addRole" value="<?php esc_html_e( 'Add Role', 'racketmanager' ); ?>" class="btn btn-primary" />

        </form>
    </div>
</div>
