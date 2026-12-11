<?php
/**
 * Standings table by status template
 *
 * @package Racketmanager/Templates
 */

namespace Racketmanager;

use Racketmanager\Application\Common\Standing_Status_Lookup;
/** @var object $league */
/** @var array  $teams */
$league = $league ?? $vm->league ?? ( is_array( $vars ?? null ) ? ( $vars['league'] ?? null ) : null );
$teams  = $teams ?? $vm->teams ?? ( is_array( $vars ?? null ) ? ( $vars['teams'] ?? [] ) : [] );
if ( ! empty( $teams ) ) {
    ?>
    <table class="table table-striped table-borderless" aria-describedby="<?php esc_html_e( 'Standing table', 'racketmanager' ); ?>" title="<?php echo esc_html__( 'Standings', 'racketmanager' ) . ' ' . esc_html( ( isset( $league->name ) ? $league->name : ( $league->title ?? '' ) ) ); ?>">
        <thead class="">
        <tr>
            <th><?php esc_html_e( 'Team', 'racketmanager' ); ?></th>
            <th><?php esc_html_e( 'Status', 'racketmanager' ); ?></th>
        </tr>
        </thead>
        <tbody>
            <?php
            foreach ( $teams as $team ) {
                ?>
                <tr class="table-dark">
                    <td>
                        <?php
                        if ( $team->is_withdrawn ) {
                            ?>
                            <s>
                            <?php
                        }
                        ?>
                        <?php echo esc_html( $team->title ); ?>
                        <?php
                        if ( $team->is_withdrawn ) {
                            ?>
                            </s>
                            <?php
                        }
                        ?>
                    </td>
                    <td class="num">
                        <?php echo esc_html( ! empty( $team->status ) ? Standing_Status_Lookup::label( (string) $team->status ) : (string) ( $team->status_text ?? '' ) ); ?>
                    </td>
                </tr>
                <?php
            }
            ?>
        </tbody>
    </table>
    <?php
}
?>
