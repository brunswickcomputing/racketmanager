<?php
/**
 *
 * Template page to show roles for a club
 *
 * @package Racketmanager/Templates
 *
 * The following variables are usable:
 *
 *  $club: club object
 */

namespace Racketmanager;

use Racketmanager\Infrastructure\Wordpress\Messages\Club_Role_Lookup;

/** @var object $club */
/** @var array $roles */
$club         = $club ?? $vm->club ?? null;
$roles        = $roles ?? $vm->roles ?? [];
$header_level = 1;
require RACKETMANAGER_PATH . 'templates/includes/club-header.php';
?>
<div class="module module--card">
    <div class="module__banner">
        <h3 class="module__title"><?php esc_html_e( 'Roles', 'racketmanager' ); ?></h3>
    </div>
    <div id="rolesResponse" class="alert_rm alert--danger" style="display: none;">
        <div class="alert__body">
            <div class="alert__body-inner">
                <span id="rolesResponseText"></span>
            </div>
        </div>
    </div>
    <div class="module__content">
        <div class="module-container">
            <div class="module">
                <div class="row mb-2 row-header">
                    <div class="col-2 col-md-2">
                        <span><?php esc_html_e( 'Role', 'racketmanager' ); ?></span>
                    </div>
                    <div class="col-6 col-md-3">
                        <span><?php esc_html_e( 'User', 'racketmanager' ); ?></span>
                    </div>
                    <div class="col-6 col-md-3">
                        <span><?php esc_html_e( 'Email', 'racketmanager' ); ?></span>
                    </div>
                    <div class="col-6 col-md-2">
                        <span><?php esc_html_e( 'Telephone', 'racketmanager' ); ?></span>
                    </div>
                </div>
                <?php
                foreach ( $roles as $club_assignment ) {
                    $role_details = Club_Role_Lookup::role( (string) ( $club_assignment->role_id ?? '' ) );
                    $role_label   = is_object( $role_details ) ? $role_details->desc : (string) ( $club_assignment->role->desc ?? '' );
                    ?>
                    <div class="row mb-2 row-list">
                        <div class="col-2 col-md-2"><?php echo esc_html( $role_label ); ?></div>
                        <div class="col-6 col-md-3">
                            <a href="#" class="club-role" data-action="open-club-role-modal" data-club-role-id="<?php echo esc_attr( $club_assignment->id ); ?>"><span><?php echo esc_html( $club_assignment->user->display_name ); ?></span></a>
                        </div>
                        <?php
                        if ( is_user_logged_in() ) {
                            ?>
                            <div class="col-6 col-md-3">
                                <span class=""><?php echo empty( $club_assignment->user->email ) ? null : esc_html( $club_assignment->user->email ); ?></span>
                            </div>
                            <div class="col-6 col-md-2">
                                <span class=""><?php echo empty( $club_assignment->user->contactno ) ? null : esc_html( $club_assignment->user->contactno ); ?></span>
                            </div>
                            <?php
                        }
                        ?>
                    </div>
                    <?php
                }
                ?>
            </div>
        </div>
    </div>
</div>
<?php require RACKETMANAGER_PATH . 'templates/includes/modal-loading.php'; ?>
<div class="modal" id="clubRoleModal"></div>
