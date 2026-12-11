<?php
/**
 * Template for event constitution
 *
 * @package Racketmanager/Templates
 */

namespace Racketmanager;

use Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher;

/** @var object $event */
/** @var string|null $site_url */
/** @var array<int|string, string> $league_urls */
$event         = $event ?? $vm->event ?? null;
$site_url      = $site_url ?? $vm->site_url ?? ( function_exists( 'site_url' ) ? site_url() : '' );
$league_urls   = $league_urls ?? $vm->league_urls ?? [];
$email_subject = $event?->name ?? '';
require RACKETMANAGER_PATH . 'templates/email/email-header.php';
require RACKETMANAGER_PATH . 'templates/email/div-top.php';
?>
<div id="leagues">
    <h1><?php echo esc_html( $event->name ) . ' - ' . esc_html( $event->current_season['name'] ); ?></h1>
    <?php
    foreach ( $event->leagues as $league ) {
        $href = $league_urls[ $league->id ] ?? ( isset( $league_urls[ (string) $league->id ] ) ? $league_urls[ (string) $league->id ] : '' );
        ?>
        <div class="standings-archive">
            <h2 class="header">
                <?php if ( '' !== $href ) : ?>
                    <a href="<?php echo esc_url( $href ); ?>">
                        <?php echo esc_html( $league->name ?? ( isset( $league->title ) ? $league->title : '' ) ); ?>
                    </a>
                <?php else : ?>
                    <?php echo esc_html( $league->name ?? ( isset( $league->title ) ? $league->title : '' ) ); ?>
                <?php endif; ?>
            </h2>
            <?php
            echo Template_Tag_Dispatcher::render(
                'standings',
                [
                    'league_id' => $league->id,
                    'season'    => $event->current_season['name'],
                    'template'  => 'constitution',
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
<?php
require RACKETMANAGER_PATH . 'templates/email/div-bottom.php';
require RACKETMANAGER_PATH . 'templates/email/email-footer.php';
