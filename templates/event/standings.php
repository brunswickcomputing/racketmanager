<?php
/**
 * Template for event standings
 *
 * @package Racketmanager/Templates
 */

namespace Racketmanager;

use Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher;

/** @var object $event */
/** @var array<int, string> $league_links */
$event        = $event ?? ( $vars['event'] ?? ( $vm->event ?? null ) );
$league_links = $league_links ?? ( $vars['league_links'] ?? ( $vm->league_links ?? [] ) );
if ( ! $event ) {
    return;
}
?>
<div class="module module--card">
    <div class="module__banner">
        <h3 class="module__title"><?php esc_html_e( 'Standings', 'racketmanager' ); ?></h3>
    </div>
    <div class="module__content">
        <div class="module-container">
            <div id="leagues">
                <?php
                foreach ( $event->leagues as $league ) {
                    $league_id = is_object( $league ) ? (int) ( $league->id ?? 0 ) : (int) ( $league['id'] ?? 0 );
                    $href      = $league_links[ $league_id ] ?? '';
                    ?>
                    <!-- Standings Table -->
                    <div id="standings-archive">
                        <h4 class="header">
                            <?php if ( '' !== $href ) : ?>
                                <a href="<?php echo esc_url( $href ); ?>">
                                    <?php echo esc_html( $league->name ?? $league->title ?? '' ); ?>
                                </a>
                            <?php else : ?>
                                <?php echo esc_html( $league->name ?? $league->title ?? '' ); ?>
                            <?php endif; ?>
                            <?php
                            $favourite_type = 'league';
                            $favourite_id   = $league->id;
                            require RACKETMANAGER_PATH . 'templates/includes/favourite.php';
                            ?>
                        </h4>
                        <?php
                        echo Template_Tag_Dispatcher::render(
                            'standings',
                            [
                                'league_id' => $league->id,
                                'season'    => $event->current_season['name'],
                                'template'  => '',
                                'group'     => false,
                                'home'      => 0,
                            ]
                        );
                        ?>
                    </div>
                    <?php
                }
                ?>
            </div>
        </div>
    </div>
</div>
