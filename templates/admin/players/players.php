<?php
/**
 * Players main page administration panel
 *
 * @package Racketmanager/Admin/Templates
 */

namespace Racketmanager;

use Racketmanager\Admin\View_Models\Players_Page_View_Model;

/** @var Players_Page_View_Model $vm */
$players        = $vm->players;
$player         = $vm->player;
$errors         = $vm->errors;
$form_valid     = $vm->form_valid;
$error_fields   = array();
$error_messages = array();
foreach ( $errors->all() as $err_fld => $err_msg ) {
    $error_fields[]   = (string) $err_fld;
    $error_messages[] = $err_msg;
}
?>
<!-- Add Player -->
<div class="mb-3">
    <?php require RACKETMANAGER_PATH . 'templates/admin/includes/player.php'; ?>
</div>
<div class="mb-3">
    <form id="player-filter" method="get" action="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'players', 'players' ) ); ?>">
        <?php if ( ! \Racketmanager\Public_Api::is_manage_portal_context() ) : ?>
            <input type="hidden" name="page" value="racketmanager-players" />
            <input type="hidden" name="view" value="players" />
        <?php endif; ?>
        <div class="row g-3 mb-3 align-items-center">
            <div class="col-auto">
                <div class="form-floating">
                    <input placeholder="<?php esc_html_e( 'Enter search', 'racketmanager' ); ?>" type="text" name="name" id="name" size="30" class="form-control" />
                    <label for="name"><?php esc_html_e( 'Search by name', 'racketmanager' ); ?></label>
                </div>
            </div>
            <div class="col-auto">
            <button class="btn btn-primary" name="doPlayerSearch" id="doPlayerSearch" data-toggle="tooltip" data-placement="left" title="Tooltip on left" data-html="true"><?php esc_html_e( 'Filter', 'racketmanager' ); ?></button>
            </div>
        </div>
    </form>
    <form id="player-action" method="post" action="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'players', 'players' ) ); ?>" class="form-control">
        <?php wp_nonce_field( 'racketmanager_player-bulk', 'racketmanager_nonce' ); ?>
        <div class="row g-3 mb-3 align-items-center">
            <!-- Bulk Actions -->
            <div class="col-auto">
                <div class="form-floating">
                    <select class="form-select" name="action" id="action" size="1">
                        <option value="-1"><?php esc_html_e( 'Select', 'racketmanager' ); ?></option>
                        <option value="delete"><?php esc_html_e( 'Delete player', 'racketmanager' ); ?></option>
                    </select>
                    <label for="action"><?php esc_html_e( 'Bulk Action', 'racketmanager' ); ?></label>
                </div>
            </div>
            <div class="col-auto">
                <input type="submit" value="<?php esc_html_e( 'Apply', 'racketmanager' ); ?>" name="doPlayerDel" id="dorPlayerDel" class="btn btn-secondary action" />
            </div>
        </div>

        <div class="container">
            <div id="notifyMessage"></div>
            <div class="row table-header">
                <div class="col-2 col-md-1 check-column"><label for="checkAll" class="visually-hidden"><?php esc_html_e( 'Check all', 'racketmanager' ); ?></label><input type="checkbox" name="checkAll" id="checkAll" data-action="check-all" data-target="player-action" /></div>
                <div class="col-2 col-md-1 column-num">ID</div>
                <div class="col-4 col-md-2"><?php esc_html_e( 'Name', 'racketmanager' ); ?></div>
                <div class="col-2 col-md-1"><?php esc_html_e( 'Clubs', 'racketmanager' ); ?></div>
                <div class="col-1"><?php esc_html_e( 'Gender', 'racketmanager' ); ?></div>
                <div class="col-3 col-md-2 col-lg-1"><?php esc_html_e( 'LTA Tennis Number', 'racketmanager' ); ?></div>
                <div class="col-auto"><?php esc_html_e( 'Created', 'racketmanager' ); ?></div>
                <div class="col-auto"><?php esc_html_e( 'Removed', 'racketmanager' ); ?></div>
            </div>
            <?php
            if ( $players ) {
                $class = '';
                foreach ( $players as $player ) {
                    $class = ( 'alternate' === $class ) ? '' : 'alternate';
                    ?>
                    <div class="row table-row <?php echo esc_html( $class ); ?>">
                        <div class="col-2 col-md-1 check-column">
                            <?php if ( empty( $player->removed_date ) ) { ?>
                                <label for="player-<?php echo esc_html( $player->id ); ?>" class="visually-hidden"><?php esc_html_e( 'Check', 'racketmanager' ); ?></label><input type="checkbox" value="<?php echo esc_html( $player->id ); ?>" name="player[<?php echo esc_html( $player->id ); ?>]" id="player-<?php echo esc_html( $player->id ); ?>" />
                            <?php } ?>
                        </div>
                        <div class="col-2 col-md-1 column-num"><?php echo esc_html( $player->id ); ?></div>
                        <div class="col-4 col-md-2"><a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'players', 'player', array( 'player_id' => (string) $player->id ) ) ); ?>"><?php echo esc_html( $player->fullname ); ?></a></div>
                        <div class="col-2 col-md-1">
                            <button type="button" class="btn btn-secondary player-clubs" id="linkedClubs_<?php echo esc_html( $player->id ); ?>" data-bs-toggle="popover" data-bs-placement="left" data-bs-html="true">
                                <svg width="16" height="16" class="icon icon-white" aria-label="club-link">
                                    <use xlink:href="<?php echo esc_url( RACKETMANAGER_URL . 'assets/icons/bootstrap-icons.svg#link-45deg' ); ?>"></use>
                                </svg>
                            </button>
                        </div>
                        <div class="col-1"><?php echo esc_html( $player->gender ); ?></div>
                        <div class="col-3 col-md-2 col-lg-1"><?php echo esc_html( $player->btm ); ?></div>
                        <div class="col-auto"><?php echo esc_html( substr( $player->user_registered, 0, 10 ) ); ?></div>
                        <div class="col-auto">
                        <?php
                        if ( isset( $player->removed_date ) ) {
                            echo esc_html( $player->removed_date );
                        }
                        ?>
                        </div>
                    </div>
                <?php } ?>
            <?php } ?>
        </div>
    </form>
</div>
