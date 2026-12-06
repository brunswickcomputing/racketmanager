<?php
/**
 * Players tabs administration panel
 *
 * @package Racketmanager_admin
 */

namespace Racketmanager;

/** @var \Racketmanager\Admin\View_Models\Player_Errors_Page_View_Model|\Racketmanager\Admin\View_Models\Player_Requests_Page_View_Model|\Racketmanager\Admin\View_Models\Players_Page_View_Model $vm */
$racketmanager_tab = $vm->racketmanager_tab ?? 'errors';
$tab_title         = $vm->tab_title ?? '';
?>
    <div class="row justify-content-end">
        <div class="col-auto racketmanager_breadcrumb">
            <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'players' ) ); ?>"><?php esc_html_e( 'RacketManager Players', 'racketmanager' ); ?></a> &raquo; <?php echo esc_html( $tab_title ); ?>
        </div>
    </div>
    <h1><?php echo esc_html( $tab_title ); ?></h1>
    <div class="row">
        <div class="container">
            <!-- Nav tabs -->
            <ul class="nav nav-tabs" id="myTab" role="tablist">
                <li class="nav-item" role="presentation">
                    <?php
                    if ( 'errors' === $racketmanager_tab ) {
                        ?>
                        <button class="nav-link active" id="errors-tab" type="button" role="tab" aria-selected="true"><?php esc_html_e( 'Errors', 'racketmanager' ); ?></button>
                        <?php
                    } else {
                        ?>
                        <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'players', 'errors' ) ); ?>" class="nav-link" id="errors-tab" type="button" role="tab" aria-selected="false"><?php esc_html_e( 'Errors', 'racketmanager' ); ?></a>
                        <?php
                    }
                    ?>
                </li>
                <li class="nav-item" role="presentation">
                    <?php
                    if ( 'requests' === $racketmanager_tab ) {
                        ?>
                        <button class="nav-link active" id="requests-tab" type="button" role="tab" aria-selected="true"><?php esc_html_e( 'Requests', 'racketmanager' ); ?></button>
                        <?php
                    } else {
                        ?>
                        <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'players', 'requests' ) ); ?>" class="nav-link" id="requests-tab" type="button" role="tab" aria-selected="false"><?php esc_html_e( 'Requests', 'racketmanager' ); ?></a>
                        <?php
                    }
                    ?>
                </li>
                <li class="nav-item" role="presentation">
                    <?php
                    if ( 'players' === $racketmanager_tab ) {
                        ?>
                        <button class="nav-link active" id="players-tab" type="button" role="tab" aria-selected="true"><?php esc_html_e( 'Players', 'racketmanager' ); ?></button>
                        <?php
                    } else {
                        ?>
                        <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'players', 'players' ) ); ?>" class="nav-link" id="players-tab" type="button" role="tab" aria-selected="false"><?php esc_html_e( 'Players', 'racketmanager' ); ?></a>
                        <?php
                    }
                    ?>
                </li>
            </ul>
        </div>
    </div>
