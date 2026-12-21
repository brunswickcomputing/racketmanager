<?php
/**
 * League Contact administration panel
 *
 * @package Racketmanager_admin
 */

namespace Racketmanager;

use Racketmanager\Admin\View_Models\Contact_Page_View_Model;

/** @var string $tab */
/** @var object $league */
/** @var Contact_Page_View_Model $vm */
/** @var object $competition */
/** @var object $tournament */
/** @var string $object_name */
/** @var int    $object_id */
/** @var string $season */
/** @var string $email_title */
/** @var string $email_intro */
/** @var string $email_close */
/** @var string $email_message */
if ( isset( $vm ) && $vm instanceof Contact_Page_View_Model ) {
    $league      = $vm->league;
    $competition = $vm->competition;
    $tournament  = $vm->tournament;
    $object_name = $vm->object_name;
    $object_id   = $vm->object_id;
    $season      = $vm->season;
}
if ( ! empty( $league ) ) {
    $entry_type   = $league->event->competition->entry_type;
    $comp_type    = $league->event->competition->get_type() . 's';
    $action_link  = \Racketmanager\Public_Api::manage_url(
        $comp_type,
        'league',
        [
            $object_name => (string) $object_id,
            'season'     => (string) $season,
        ]
    );
    $preview_link = \Racketmanager\Public_Api::manage_url(
        $comp_type,
        'contact',
        [
            $object_name => (string) $object_id,
            'season'     => (string) $season,
        ]
    );
} elseif ( ! empty( $vm->tournament ) ) {
    $entry_type   = 'player';
    $action_link  = \Racketmanager\Public_Api::manage_url( 'tournaments', 'contact', [ $vm->object_name => (string) $vm->object_id ] );
    $preview_link = $action_link;
} else {
    $entry_type   = $competition->entry_type;
    $comp_type    = $competition->get_type() . 's';
    $action_link  = \Racketmanager\Public_Api::manage_url(
        $comp_type,
        'overview',
        [
            $object_name => (string) $object_id,
            'season'     => (string) $season,
        ]
    );
    $preview_link = \Racketmanager\Public_Api::manage_url(
        $comp_type,
        'contact',
        [
            $object_name => (string) $object_id,
            'season'     => (string) $season,
        ]
    );
}
?>
<?php if ( ! empty( $vm->tab ) ) : ?>
<div hidden data-action="activate-tab" data-tabid="<?php echo esc_attr( $vm->tab ); ?>"></div>
<?php endif; ?>
<div class="container">
    <div class="row justify-content-end">
        <div class="col-auto racketmanager_breadcrumb">
            <?php
            if ( ! empty( $league ) ) {
                $comp_type   = $league->event->competition->get_type() . 's';
                $crumb_url_1 = \Racketmanager\Public_Api::manage_url(
                    $comp_type,
                    'overview',
                    [
                        'competition_id' => (string) $league->event->competition->id,
                        'season'         => (string) $season,
                    ]
                );
                $crumb_url_2 = \Racketmanager\Public_Api::manage_url(
                    $comp_type,
                    'event',
                    [
                        'event_id' => (string) $league->event->id,
                        'season'   => (string) $league->current_season['name'],
                    ]
                );
                ?>
                <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $comp_type ) ); ?>"><?php echo esc_html( ucfirst( $league->event->competition->get_type() ) ); ?>s</a> &raquo; <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $comp_type, 'seasons', [ 'competition_id' => (string) $league->event->competition->id ] ) ); ?>"><?php echo esc_html( $league->event->competition->name ); ?></a>
                &raquo; <a href="<?php echo esc_url( $crumb_url_1 ); ?>"><?php echo esc_html( $season ); ?></a>
                &raquo; <a href="<?php echo esc_url( $crumb_url_2 ); ?>"><?php echo esc_html( $league->event->name ); ?></a>
                &raquo; <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $comp_type, 'league', [ 'league_id' => (string) $league->id ] ) ); ?>"><?php echo esc_html( ( isset( $league->name ) ? $league->name : $league->title ) ?? '' ); ?></a>
                &raquo; <?php esc_html_e( 'Contact', 'racketmanager' ); ?>
                <?php
            } elseif ( ! empty( $vm->tournament ) ) {
                ?>
                <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'tournaments' ) ); ?>"><?php esc_html_e( 'Tournaments', 'racketmanager' ); ?></a> &raquo; <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'tournaments', 'tournament', [ 'tournament' => (string) $vm->tournament->id ] ) ); ?>"><?php echo esc_html( $vm->tournament->name ); ?></a> &raquo; <?php esc_html_e( 'Contact', 'racketmanager' ); ?>
                <?php
            } else {
                $comp_type   = $competition->get_type() . 's';
                $crumb_url_3 = \Racketmanager\Public_Api::manage_url(
                    $comp_type,
                    'overview',
                    [
                        'competition_id' => (string) $competition->id,
                        'season'         => (string) $season,
                    ]
                );
                ?>
                <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $comp_type ) ); ?>"><?php echo esc_html( ucfirst( $competition->get_type() ) ); ?>s</a> &raquo; <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $comp_type, 'seasons', [ 'competition_id' => (string) $competition->id ] ) ); ?>"><?php echo esc_html( $competition->name ); ?></a> &raquo; <a href="<?php echo esc_url( $crumb_url_3 ); ?>"><?php echo esc_html( $season ); ?></a> &raquo; <?php esc_html_e( 'Contact', 'racketmanager' ); ?>
                <?php
            }
            ?>
        </div>
    </div>
    <?php
    if ( 'player' === $entry_type ) {
        $form_title = __( 'Contact players', 'racketmanager' );
    } else {
        $form_title = __( 'Contact clubs', 'racketmanager' );
    }
    ?>
    <h1><?php echo esc_html( $form_title ); ?></h1>
    <!-- Nav tabs -->
    <ul class="nav nav-tabs" id="myTab" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="compose-tab" data-bs-toggle="tab" data-bs-target="#compose" type="button" role="tab" aria-controls="compose" aria-selected="true">
                <?php esc_html_e( 'Compose', 'racketmanager' ); ?>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="preview-tab" data-bs-toggle="tab" data-bs-target="#preview" type="button" role="tab" aria-controls="preview" aria-selected="false">
                <?php esc_html_e( 'Preview', 'racketmanager' ); ?>
            </button>
        </li>
    </ul>
    <!-- Tab panes -->
    <div class="tab-content">
        <div id="compose" class="tab-pane table-pane active show fade" role="tabpanel" aria-labelledby="compose">
            <form class="g-3 mt-3 form-control" action="<?php echo esc_attr( $preview_link ); ?>" method="post" enctype="multipart/form-data" name="teams_contact">
                <?php wp_nonce_field( 'racketmanager_contact-teams', 'racketmanager_nonce' ); ?>
                <input type="hidden" name="<?php echo esc_attr( $vm->object_name ); ?>" value="<?php echo esc_html( $vm->object_id ); ?>" />
                <input type="hidden" name="season" value="<?php echo esc_html( $vm->season ); ?>" />
                <div class="col-12 form-floating mb-3">
                    <input type="text" class="form-control" name="contactTitle" id="contactTitle" placeholder="Enter title" value="<?php echo esc_html( $vm->email_title ); ?>" />
                    <label for="contactTitle"><?php esc_html_e( 'Email title', 'racketmanager' ); ?></label>
                </div>
                <div class="col-12 mb-3">
                    <label for="contactIntro"><?php esc_html_e( 'Email introduction', 'racketmanager' ); ?></label>
                    <textarea class="form-control contactText" rows="3" name="contactIntro" id="contactIntro" placeholder="Enter intro"><?php echo esc_html( $vm->email_intro ); ?></textarea>
                </div>
                <?php
                for ( $i = 1; $i <= 10; $i++ ) {
                    ?>
                    <div class="col-12 mb-3">
                        <label for="contactBody-<?php echo esc_html( $i ); ?>"><?php esc_html_e( 'Paragraph', 'racketmanager' ); ?> <?php echo esc_html( $i ); ?></label>
                        <textarea class="form-control contactBody" rows="3" name="contactBody[<?php echo esc_html( $i ); ?>]" id="contactBody-<?php echo esc_html( $i ); ?>" placeholder="Enter email text"><?php echo empty( $vm->email_body[ $i ] ) ? null : esc_html( $vm->email_body[ $i ] ); ?></textarea>
                    </div>
                    <?php
                }
                ?>
                <div class="col-12 mb-3">
                    <label for="contactClose"><?php esc_html_e( 'Email closing', 'racketmanager' ); ?></label>
                    <textarea class="form-control contactText" rows="3" name="contactClose" id="contactClose" placeholder="<?php esc_html_e( 'Closing text', 'racketmanager' ); ?>"><?php echo esc_html( $vm->email_close ); ?></textarea>
                </div>
                <div class="col-12">
                    <button class="btn btn-primary" name="contactTeamPreview">
                        <?php esc_html_e( 'Preview', 'racketmanager' ); ?>
                    </button>
                    <a href="<?php echo esc_attr( $preview_link ); ?>" class="btn btn-secondary"><?php esc_html_e( 'Cancel', 'racketmanager' ); ?></a>
                </div>
            </form>
        </div>
        <div id="preview" class="tab-pane table-pane
            <?php
            if ( $vm->email_message ) {
                echo ' show active ';
            }
            ?>
            fade" role="tabpanel" aria-labelledby="preview">
            <?php
            if ( $vm->email_message ) {
                ?>
                <iframe id="iframeMsg" title="<?php esc_html_e( 'Email message', 'racketmanager' ); ?>" data-action="set-iframe-height" style="height:200px;width:100%;border:none;overflow:hidden;" srcdoc='<?php echo $vm->email_message; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>'></iframe>
                <?php
            } else {
                ?>
                <div class="mt-3 mb-3">
                    <?php esc_html_e( 'No message to preview', 'racketmanager' ); ?>
                </div>
                <?php
            }
            ?>
            <form class="g-3 form-control" action="<?php echo esc_attr( $action_link ); ?>" method="post" enctype="multipart/form-data" name="teams_contact">
                <?php wp_nonce_field( 'racketmanager_contact-teams-preview', 'racketmanager_nonce' ); ?>
                <input type="hidden" name="<?php echo esc_html( $vm->object_name ); ?>" value="<?php echo esc_html( $vm->object_id ); ?>" />
                <input type="hidden" name="season" value="<?php echo esc_html( $vm->season ); ?>" />
                <input type="hidden" name="emailMessage" value='<?php echo htmlspecialchars( $vm->email_message ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>' />
                <div class="col-12">
                    <button class="btn btn-primary" name="contactTeam"><?php esc_html_e( 'Send', 'racketmanager' ); ?></button>
                    <?php
                    if ( ! empty( $vm->tournament ) ) {
                        ?>
                        <button class="btn btn-primary" name="contactTeamActive"><?php esc_html_e( 'Send active', 'racketmanager' ); ?></button>
                        <button class="btn btn-secondary" name="contactTeamPending"><?php esc_html_e( 'Send pending', 'racketmanager' ); ?></button>
                        <?php
                    }
                    ?>
                    <button class="btn btn-secondary"><?php esc_html_e( 'Cancel', 'racketmanager' ); ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
