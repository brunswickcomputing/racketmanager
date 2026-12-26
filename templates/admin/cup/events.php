<?php
/**
 * Tournament events administration panel
 *
 * @package Racketmanager/Admin/Templates
 */

namespace Racketmanager;

/** @var object $competition */
/** @var string $season */
/** @var array $competition_events */
/** @var array<int|string, string> $draw_sizes */

$competition_events = $competition_events ?? ( isset( $vm ) ? ( $vm->competition_events ?? array() ) : array() );
$competition        = $competition ?? ( isset( $vm ) ? ( $vm->competition ?? null ) : null );
$season             = $season ?? ( isset( $vm ) ? ( $vm->season ?? '' ) : '' );
$draw_sizes_map     = $draw_sizes ?? ( isset( $vm ) ? ( $vm->draw_sizes ?? array() ) : array() );
$entry_counts_map   = isset( $vm ) ? ( $vm->entry_counts ?? array() ) : array();
?>
    <div class="row">
        <div class="col-12 col-md-6">
            <table class="table table-striped">
                <thead class="table-dark">
                    <tr>
                        <th><?php esc_html_e( 'Draw', 'racketmanager' ); ?></th>
                        <th>
                            <?php
                                esc_html_e( 'Entries', 'racketmanager' );
                            ?>
                        </th>
                        <th>
                            <?php
                                esc_html_e( 'Draw Size', 'racketmanager' );
                            ?>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    foreach ( $competition_events as $event ) {
                        if ( empty( $event->leagues ) ) {
                            continue;
                        }
                        foreach ( $event->leagues as $league ) {
                            $league_id = $league->id ?? '';
                            $draw_url  = \Racketmanager\Public_Api::manage_url(
                                'cups',
                                'draw',
                                array(
                                    'competition_id' => $competition->id ?? '',
                                    'league'         => $league_id,
                                    'season'         => $season,
                                )
                            );
                            ?>
                            <tr>
                                <td><a href="<?php echo esc_url( $draw_url ); ?>"><?php echo esc_html( $league->name ?? ( isset( $league->title ) ? $league->title : '' ) ); ?></a></td>
                                <td><?php echo esc_html( (string) ( $entry_counts_map[ $league_id ] ?? '' ) ); ?></td>
                                <td><?php echo esc_html( (string) ( $draw_sizes_map[ $league_id ] ?? ( isset( $league->draw_size ) ? $league->draw_size : '' ) ) ); ?></td>
                            </tr>
                            <?php
                        }
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>
