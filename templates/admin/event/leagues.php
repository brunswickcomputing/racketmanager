<?php
/**
 * Event leagues administration panel
 *
 * @package Racketmanager/Admin/Templates
 */

namespace Racketmanager;

use BackedEnum;

/** @var object $event */
/** @var string $season */
/** @var int    $league_id */
/** @var int    $event_id */
/** @var object $league_edit */
/** @var string $league_name */
/** @var array  $leagues */
/** @var array  $league_matches_map */
$event = $event ?? ( isset( $vm ) ? ( $vm->event ?? null ) : null );
if ( empty( $event ) ) {
    return;
}
$season             = $season ?? ( isset( $vm ) ? ( $vm->season ?? '' ) : '' );
$competition_type   = $event->competition->type instanceof BackedEnum ? $event->competition->type->value : (string) ( $event->competition->type ?? '' );
$leagues            = $leagues ?? ( isset( $vm ) ? ( $vm->leagues ?? array() ) : array() );
$league_matches_map = $league_matches_map ?? ( isset( $vm ) ? ( $vm->league_matches_map ?? array() ) : array() );
$entry_counts_map   = isset( $vm ) ? ( $vm->entry_counts ?? array() ) : array();
$league_name        = $league_name ?? ( isset( $vm->league_name ) ? $vm->league_name : $vm->league_title ) ?? '';
$league_id          = $league_id ?? ( isset( $vm ) ? ( $vm->league_id ?? null ) : null );
$event_id           = $event_id ?? ( isset( $vm ) ? ( isset( $vm->event_id ) ? $vm->event_id : ( $event->id ?? null ) ) : ( $event->id ?? null ) );
$league_edit        = $league_edit ?? ( isset( $vm ) ? ( $vm->league_edit ?? null ) : null );
$tournament         = $tournament ?? ( isset( $vm ) ? ( $vm->tournament ?? null ) : null );
?>
<div class>
    <div class="row gx-3 align-items-center mb-3">
        <form id="leagues-filter" method="post" action="
        <?php
        echo esc_url(
            \Racketmanager\Public_Api::manage_url(
                $competition_type . 's',
                'event',
                [
                    'event_id'       => (string) ( $event->id ?? '' ),
                    'competition_id' => (string) ( $event->competition->id ?? '' ),
                    'season'         => $season,
                ]
            )
        );
        ?>
        " class="form-control">
            <?php wp_nonce_field( 'leagues-bulk', 'racketmanager_nonce' ); ?>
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
                    <button name="doActionLeague" id="doActionLeague" class="btn btn-secondary"><?php esc_html_e( 'Apply', 'racketmanager' ); ?></button>
                </div>
            </div>
            <table class="table table-striped">
                <thead class="table-dark">
                    <tr>
                        <th class="check-column"><label for="checkAll" class="visually-hidden"><?php esc_html_e( 'Check all', 'racketmanager' ); ?></label><input type="checkbox" id="checkAll" data-action="check-all" data-target="leagues-filter" /></th>
                        <th class="">
                            <?php
                            if ( $event->is_championship ) {
                                esc_html_e( 'Draw', 'racketmanager' );
                            } else {
                                esc_html_e( 'League', 'racketmanager' );
                            }
                            ?>
                        </th>
                        <th class="">
                            <?php
                            if ( $event->is_championship ) {
                                esc_html_e( 'Entries', 'racketmanager' );
                            } else {
                                esc_html_e( 'Teams', 'racketmanager' );
                            }
                            ?>
                        </th>
                        <th class="">
                            <?php
                            if ( $event->is_championship ) {
                                esc_html_e( 'Draw Size', 'racketmanager' );
                            } else {
                                esc_html_e( 'Matches', 'racketmanager' );
                            }
                            ?>
                        </th>
                        <th></th>
                    </tr>
                </thead>
                <?php
                if ( $leagues ) {
                    ?>
                    <tbody>
                        <?php
                        foreach ( $leagues as $league ) {
                            ?>
                            <tr>
                                <td class="check-column">
                                    <label for="league-<?php echo esc_html( $league->id ); ?>" class="visually-hidden"><?php esc_html_e( 'Check', 'racketmanager' ); ?></label><input type="checkbox" value="<?php echo esc_html( $league->id ); ?>" name="league[<?php echo esc_html( $league->id ); ?>]" id="league-<?php echo esc_html( $league->id ); ?>" />
                                </td>
                                <td class="">
                                    <a href="
                                    <?php
                                    echo esc_url(
                                        \Racketmanager\Public_Api::manage_url(
                                            $competition_type . 's',
                                            'league',
                                            [
                                                'league_id' => (string) $league->id,
                                                'season' => $season,
                                            ]
                                        )
                                    );
                                    ?>
                                                "><?php echo esc_html( ( isset( $league->name ) ? $league->name : $league->title ) ?? '' ); ?></a>
                                </td>
                                <td class="">
                                    <?php echo esc_html( (string) ( $entry_counts_map[ $league->id ] ?? '' ) ); ?>
                                </td>
                                <td class="">
                                    <?php
                                    if ( $league->is_championship && isset( $league->championship ) ) {
                                        $first_round = method_exists( $league->championship, 'num_teams_first_round' )
                                            ? $league->championship->num_teams_first_round()
                                            : ( $league->championship->num_teams_first_round ?? '' );
                                        echo esc_html( $first_round );
                                    } else {
                                        $num_matches = isset( $league_matches_map[ $league->id ] ) ? $league_matches_map[ $league->id ] : ( $league->num_matches_total ?? 0 );
                                        echo esc_html( $num_matches );
                                    }
                                    ?>
                                </td>
                                <td class="">
                                    <a href="
                                    <?php
                                    echo esc_url(
                                        \Racketmanager\Public_Api::manage_url(
                                            $competition_type . 's',
                                            'event',
                                            [
                                                'event_id' => (string) ( $event->id ?? '' ),
                                                'competition_id' => (string) ( $event->competition->id ?? '' ),
                                                'season'   => $season,
                                                'edit_league' => (string) $league->id,
                                            ]
                                        )
                                    );
                                    ?>
                                                "><?php esc_html_e( 'Edit', 'racketmanager' ); ?></a>
                                </td>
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
    <?php
    if ( empty( $tournament ) ) {
        ?>
        <!-- Add New League -->
            <?php
            if ( ! $league_id ) {
                $form_action = __( 'Add League', 'racketmanager' );
            } else {
                $form_action = __( 'Update League', 'racketmanager' );
            }
            ?>
        <h3><?php echo esc_html( $form_action ); ?></h3>
        <?php
        $add_league_args = [
            'event_id'       => (string) $event_id,
            'competition_id' => (string) ( $event->competition->id ?? '' ),
            'season'         => $season,
        ];
        if ( $league_id ) {
            $add_league_args['edit_league'] = (string) $league_id;
        }
        ?>
        <form action="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $competition_type . 's', 'event', $add_league_args ) ); ?>" method="post" class="form-control">
            <?php wp_nonce_field( 'racketmanager_add-league', 'racketmanager_nonce' ); ?>
            <input type="hidden" name="event_id" value="<?php echo esc_html( $event_id ); ?>" />
            <input type="hidden" name="league_id" value="<?php echo esc_html( $league_id ); ?>" />
            <?php
            if ( $event->competition->is_league ) {
                if ( $league_id ) {
                    ?>
                    <div class="form-floating mb-3">
                        <input type="hidden" name="league_title" value="<?php echo esc_html( $league_name ); ?>" />
                        <input type="text" class="form-control" required="required" placeholder="<?php esc_html_e( 'Enter new league name', 'racketmanager' ); ?>" name="sequence" id="sequence" value="<?php echo esc_html( $league_edit->sequence ); ?>" />
                        <label for="sequence"><?php esc_html_e( 'League sequence', 'racketmanager' ); ?></label>
                    </div>
                    <?php
                } else {
                    ?>
                    <?php
                }
                ?>
                <?php
            } else {
                ?>
                <div class="form-floating mb-3">
                    <input type="text" class="form-control" required="required" placeholder="<?php esc_html_e( 'Enter new league name', 'racketmanager' ); ?>" name="league_title" id="league_title" value="<?php echo esc_html( $league_name ); ?>" />
                    <label for="league_title"><?php esc_html_e( 'League name', 'racketmanager' ); ?></label>
                </div>
                <?php
            }
            ?>
            <div class="">
                <input type="submit" name="addLeague" value="<?php echo esc_html( $form_action ); ?>" class="btn btn-primary" />
            </div>
        </form>
        <?php
    }
    ?>
</div>
