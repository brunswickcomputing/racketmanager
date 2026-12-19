<?php
/**
 * Standings table template
 *
 * @package Racketmanager/Templates
 */

namespace Racketmanager;

use Racketmanager\Infrastructure\Wordpress\Messages\Standing_Status_Lookup;
use Racketmanager\Presentation\Presenters\League_Standings_Presenter;
use Racketmanager\Presentation\View_Models\League_Standings_View_Model;

/** @var object $league */
/** @var array $teams */
/** @var array<int|string, string> $team_links */
/** @var League_Standings_View_Model|null $vm */
$league            = $league ?? $vm->league ?? null;
$teams             = $teams ?? $vm->teams ?? [];
$team_links        = $team_links ?? $vm->team_links ?? [];
$is_column_visible = fn( string $key ): bool => isset( $vm ) && $vm instanceof League_Standings_View_Model ? $vm->show_column( $key ) : League_Standings_Presenter::is_column_visible( $league, $key );
?>
<div class="module module--card">
    <div class="module__banner">
        <h3 class="module__title"><?php esc_html_e( 'Standings', 'racketmanager' ); ?></h3>
    </div>
    <div class="module__content">
        <div class="module-container">
            <?php
            if ( ! empty( $teams ) ) {
                ?>
                <div class="table-responsive">
                    <table class="table table-striped table-borderless align-middle" aria-describedby="<?php echo esc_html__( 'Standings table', 'racketmanager' ) . ' ' . esc_html( ( isset( $league->name ) ? $league->name : ( $league->title ?? '' ) ) ); ?>">
                        <thead class="">
                            <tr>
                                <th class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="<?php esc_attr_e( 'Position', 'racketmanager' ); ?>">
                                    <?php esc_html_e( 'Pos', 'racketmanager' ); ?>
                                </th>
                                <?php
                                if ( $is_column_visible( 'status' ) ) {
                                    ?>
                                    <th class="num d-none d-md-table-cell">
                                        &#160;
                                    </th>
                                    <?php
                                }
                                ?>
                                <th class="team">
                                    <?php esc_html_e( 'Team', 'racketmanager' ); ?>
                                </th>
                                <?php
                                if ( $is_column_visible( 'pld' ) ) {
                                    ?>
                                    <th class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="<?php esc_attr_e( 'Played', 'racketmanager' ); ?>">
                                        <?php esc_html_e( 'Pld', 'racketmanager' ); ?>
                                    </th>
                                    <?php
                                }
                                ?>
                                <?php
                                if ( $is_column_visible( 'won' ) ) {
                                    ?>
                                    <th class="num d-none d-md-table-cell" data-bs-toggle="tooltip" data-bs-placement="top" title="<?php esc_attr_e( 'Won', 'racketmanager' ); ?>">
                                        <?php esc_html_e( 'W', 'racketmanager' ); ?>
                                    </th>
                                    <?php
                                }
                                ?>
                                <?php
                                if ( $is_column_visible( 'tie' ) ) {
                                    ?>
                                    <th class="num d-none d-md-table-cell" data-bs-toggle="tooltip" data-bs-placement="top" title="<?php esc_attr_e( 'Drawn', 'racketmanager' ); ?>">
                                        <?php esc_html_e( 'T', 'racketmanager' ); ?>
                                    </th>
                                    <?php
                                }
                                ?>
                                <?php
                                if ( $is_column_visible( 'lost' ) ) {
                                    ?>
                                    <th class="num d-none d-md-table-cell" data-bs-toggle="tooltip" data-bs-placement="top" title="<?php esc_attr_e( 'Lost', 'racketmanager' ); ?>">
                                        <?php esc_html_e( 'L', 'racketmanager' ); ?>
                                    </th>
                                    <?php
                                }
                                ?>
                                <?php
                                if ( $is_column_visible( 'winPercent' ) ) {
                                    ?>
                                    <th class="num d-none d-md-table-cell" data-bs-toggle="tooltip" data-bs-placement="top" title="<?php esc_attr_e( 'Win Percentage', 'racketmanager' ); ?>">
                                        <?php esc_html_e( 'PCT', 'racketmanager' ); ?>
                                    </th>
                                    <?php
                                }
                                ?>
                                <?php
                                if ( $is_column_visible( 'sets' ) ) {
                                    ?>
                                    <th class='num' data-bs-toggle="tooltip" data-bs-placement="top" title="<?php esc_attr_e( 'Sets', 'racketmanager' ); ?>">
                                        <?php esc_html_e( 'S', 'racketmanager' ); ?>
                                    </th>
                                    <?php
                                }
                                ?>
                                <?php
                                if ( $is_column_visible( 'games' ) ) {
                                    ?>
                                    <th class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="<?php esc_attr_e( 'Games', 'racketmanager' ); ?>">
                                        <?php esc_html_e( 'G', 'racketmanager' ); ?>
                                    </th>
                                    <?php
                                }
                                ?>
                                <th class="num d-none d-md-table-cell" data-bs-toggle="tooltip" data-bs-placement="top" title="<?php esc_attr_e( 'Adjusted Points', 'racketmanager' ); ?>">
                                    <?php esc_html_e( '+/-', 'racketmanager' ); ?>
                                </th>
                                <th class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="<?php esc_attr_e( 'Points', 'racketmanager' ); ?>">
                                    <?php esc_html_e( 'Pts', 'racketmanager' ); ?>
                                </th>
                                <?php
                                if ( $is_column_visible( 'last5' ) ) {
                                    ?>
                                    <th class="d-none d-md-table-cell" data-bs-toggle="tooltip" data-bs-placement="top" title="<?php esc_attr_e( 'History', 'racketmanager' ); ?>">
                                        <?php esc_html_e( 'Last 5', 'racketmanager' ); ?>
                                    </th>
                                    <?php
                                }
                                ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            foreach ( $teams as $team ) {
                                ?>
                                <tr class="">
                                    <td class='num'>
                                        <span class="rank">
                                            <?php echo esc_html( $team->rank ); ?>
                                        </span>
                                    </td>
                                    <?php
                                    if ( $is_column_visible( 'status' ) ) {
                                        ?>
                                        <td class="num d-none d-md-table-cell" title="<?php echo esc_html( ! empty( $team->status ) ? Standing_Status_Lookup::label( (string) $team->status ) : (string) ( $team->status_text ?? '' ) ); ?>">
                                            <svg width="32" height="32" class="icon " aria-label="<?php esc_attr_e( 'Status', 'racketmanager' ); ?>">
                                                <use xlink:href="<?php echo esc_url( RACKETMANAGER_URL . 'assets/icons/bootstrap-icons.svg#' . $team->status_icon ); ?>"></use>
                                            </svg>
                                        </td>
                                        <?php
                                    }
                                    ?>
                                    <td>
                                        <?php
                                        if ( $team->is_withdrawn ) {
                                            $title_text = $team->title . ' ' . __( 'has withdrawn', 'racketmanager' );
                                            ?>
                                            <s aria-label="<?php echo esc_attr( $title_text ); ?>" data-bs-toggle="tooltip" data-bs-placement="top" title="<?php echo esc_attr( $title_text ); ?>">
                                            <?php
                                        }
                                        $current_season_name = is_array( $league->current_season ?? null ) ? ( $league->current_season['name'] ?? '' ) : (string) ( $league->current_season ?? '' );
                                        $team_id_val         = ( isset( $team->id ) ? $team->id : ( $team->table_id ?? '' ) );
                                        $team_link           = $vm->team_links[ (string) $team_id_val ] ?? ( $vm->team_links[ (string) ( $team->title ?? '' ) ] ?? '' );
                                        ?>
                                        <?php if ( '' !== $team_link ) : ?>
                                            <a href="<?php echo esc_attr( $team_link ); ?>" class="tabDataLink" data-type="league" data-type-id="<?php echo esc_attr( (string) $league->id ); ?>" data-season="<?php echo esc_attr( (string) $current_season_name ); ?>" data-link="<?php echo esc_attr( $team_link ); ?>" data-link-id="<?php echo esc_attr( (string) ( $team->id ?? '' ) ); ?>" data-link-type="teams">
                                                <?php echo esc_html( $team->title ); ?>
                                            </a>
                                        <?php else : ?>
                                            <?php echo esc_html( $team->title ); ?>
                                        <?php endif; ?>
                                        <?php
                                        if ( $team->is_withdrawn ) {
                                            ?>
                                            </s>
                                            <?php
                                        }
                                        ?>
                                    </td>
                                    <?php
                                    if ( $is_column_visible( 'pld' ) ) {
                                        ?>
                                        <td class='num'>
                                            <?php echo esc_html( $team->done_matches ?? 0 ); ?>
                                        </td>
                                        <?php
                                    }
                                    ?>
                                    <?php
                                    if ( $is_column_visible( 'won' ) ) {
                                        ?>
                                        <td class='num d-none d-md-table-cell'>
                                            <?php echo esc_html( $team->won_matches ?? 0 ); ?>
                                        </td>
                                        <?php
                                    }
                                    ?>
                                    <?php
                                    if ( $is_column_visible( 'tie' ) ) {
                                        ?>
                                        <td class='num d-none d-md-table-cell'>
                                            <?php echo esc_html( $team->draw_matches ?? 0 ); ?>
                                        </td>
                                        <?php
                                    }
                                    ?>
                                    <?php
                                    if ( $is_column_visible( 'lost' ) ) {
                                        ?>
                                        <td class='num d-none d-md-table-cell'>
                                            <?php echo esc_html( $team->lost_matches ?? 0 ) ?>
                                        </td>
                                        <?php
                                    }
                                    ?>
                                    <?php
                                    if ( $is_column_visible( 'winPercent' ) ) {
                                        ?>
                                        <td class="num d-none d-md-table-cell">
                                            <?php echo esc_html( $team->win_percent ?? 0 ); ?>
                                        </td>
                                        <?php
                                    }
                                    ?>
                                    <?php
                                    if ( $is_column_visible( 'sets' ) ) {
                                        ?>
                                        <td class='num'>
                                            <?php echo esc_html( ( $team->sets_won ?? 0 ) . '-' . ( $team->sets_allowed ?? 0 ) ); ?>
                                        </td>
                                        <?php
                                    }
                                    ?>
                                    <?php
                                    if ( $is_column_visible( 'games' ) ) {
                                        ?>
                                        <td class='num'>
                                            <?php echo esc_html( ( $team->games_won ?? 0 ) . '-' . ( $team->games_allowed ?? 0 ) ); ?>
                                        </td>
                                        <?php
                                    }
                                    ?>
                                    <td class='num d-none d-md-table-cell'>
                                        <?php echo esc_html( $team->add_points ?? 0 ); ?>
                                    </td>
                                    <td class='num'>
                                        <?php echo esc_html( is_array( $team->points_formatted ?? null ) ? ( ( isset( $team->points_formatted['primary'] ) ? $team->points_formatted['primary'] : ( $team->points_plus ?? 0 ) ) ) : ( $team->points_plus ?? 0 ) ); ?>
                                    </td>
                                    <?php
                                    if ( $is_column_visible( 'last5' ) ) {
                                        ?>
                                        <td class="standing-form d-none d-md-table-cell">
                                            <?php
                                            echo \Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher::render(
                                                'last-5',
                                                [
                                                    'id'      => $league->id,
                                                    'team_id' => $team->id,
                                                ]
                                            );
                                            ?>
                                        </td>
                                        <?php
                                    }
                                    ?>
                                </tr>
                                <?php
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
                <?php
            } else {
                esc_html_e( 'No teams found', 'racketmanager' );
            }
            ?>
        </div>
    </div>
</div>
