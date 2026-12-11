<?php
declare( strict_types=1 );
/**
 * Event matches administration panel
 *
 * @package Racketmanager/Admin/Templates
 */

namespace Racketmanager;

use Racketmanager\Admin\View_Models\League_Matches_Page_View_Model;
use stdClass;

/** @var array $matches */
/** @var League_Matches_Page_View_Model|stdClass $vm */
$matches = $matches ?? $vm->matches;
?>
<div class="container">
    <table class="table table-striped">
        <thead class="table-dark">
        <tr>
            <th><?php esc_html_e( 'Date', 'racketmanager' ); ?></th>
            <th><?php esc_html_e( 'Match', 'racketmanager' ); ?></th>
            <th><?php esc_html_e( 'League', 'racketmanager' ); ?></th>
        </tr>
    <?php
    if ( $matches ) {
        ?>
        <tbody class="table table-striped">
        <?php
        $match_day = '';
        foreach ( $matches as $match ) {
            if ( $match->match_day !== $match_day ) {
                $match_day = $match->match_day;
                ?>
                <tr>
                    <th colspan="3"><?php echo esc_html__( 'Match Day', 'racketmanager' ) . ' ' . esc_html( $match_day ); ?></th>
                </tr>
                <?php
            }
            ?>
            <tr>
                <td><?php echo esc_html( $match->date ); ?></td>
                <td><?php echo esc_html( $match->match_title ); ?></td>
                <td><?php echo esc_html( ( isset( $match->league->name ) ? $match->league->name : $match->league->title ) ?? '' ); ?></td>
            </tr>
            <?php
        }
        ?>
        </tbody>
        <?php
    }
    ?>
    </table>
</div>
