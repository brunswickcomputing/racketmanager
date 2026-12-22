<?php
/**
 * Template for the list of legs of a tie
 *
 * @package Racketmanager/Templates
 */

namespace Racketmanager;

use Racketmanager\Application\Fixture\DTOs\Fixture_Leg_List_Read_Model;

/** @var Fixture_Leg_List_Read_Model $vm */
?>
<div id="match-header" class="team-match-header module module--dark module--card">
    <div class="module__content">
        <div class="module-container">
            <div class="text-center">
                <a href="<?php echo esc_url( $vm->event_url ); ?>">
                    <span class="nav-link__value"><?php echo esc_html( $vm->event_name ); ?></span>
                </a>
                <?php
                if ( $vm->heading ) {
                    ?>
                    <div class="text-center mb-3">
                        <span><?php echo esc_html( $vm->heading ); ?></span>
                    </div>
                    <?php
                }
                ?>
            </div>
            <div class="team-match">
                <div class="media no-score">
                    <div class="media__wrapper">
                        <div class="media__content">
                            <h2 class="team-match__name is-team-1">
                                <a href="<?php echo esc_url( $vm->home_team_url ); ?>" class="nav--link">
                                    <span class="nav-link__value"><?php echo esc_html( $vm->home_team ); ?></span>
                                </a>
                            </h2>
                        </div>
                    </div>
                </div>
                <div class="media media--reverse no-score">
                    <div class="media__wrapper">
                        <div class="media__content">
                            <h2 class="team-match__name is-team-2">
                                <a href="<?php echo esc_url( $vm->away_team_url ); ?>" class="nav--link">
                                    <span class="nav-link__value"><?php echo esc_html( $vm->away_team ); ?></span>
                                </a>
                            </h2>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<div class="module module--card">
    <div class="module__banner">
        <h3 class="module__title"><?php esc_html_e( 'Matches', 'racketmanager' ); ?></h3>
    </div>
    <div class="module__content">
        <div class="module-container">
            <?php
            foreach ( $vm->legs as $leg ) {
                ?>
                <div class="match-row row justify-content-center">
                    <div class="col-6 col-md-2"><?php echo esc_html( $leg['date'] ); ?></div>
                    <div class="col-6 col-md-2">
                        <a style="display: flex;" href="<?php echo esc_url( $leg['url'] ); ?>">
                            <?php echo $leg['leg'] ? esc_html__( 'Leg', 'racketmanager' ) . ' ' . esc_html( (string) $leg['leg'] ) : esc_html__( 'Match', 'racketmanager' ); ?>
                        </a>
                    </div>
                </div>
                <?php
            }
            ?>
        </div>
    </div>
</div>
