<?php
/**
 * Template for event (cup) teams
 *
 * @package Racketmanager/Templates
 */

namespace Racketmanager;

$team_rows_html = $vm->team_rows_html ?? [];
?>
<div class="module module--card">
    <div class="module__banner">
        <h3 class="module__title"><?php esc_html_e( 'Teams', 'racketmanager' ); ?></h3>
    </div>
    <div class="module__content">
        <div class="module-container">
            <?php
            if ( ! empty( $team_rows_html ) ) {
                ?>
                <ol class="list list--bordered">
                    <?php
                    foreach ( $team_rows_html as $team_html ) {
                        ?>
                        <li class="list__item">
                            <?php echo $team_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered by the team template. ?>
                        </li>
                        <?php
                    }
                    ?>
                </ol>
                <?php
            } else {
                esc_html_e( 'No teams found', 'racketmanager' );
            }
            ?>
        </div>
    </div>
</div>
