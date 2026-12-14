<?php
/**
 * Rewrite tag registrar
 *
 * @package RacketManager
 * @subpackage Infrastructure/Wordpress/Rewrite
 */

declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Rewrite;

/**
 * Registers the plugin's WordPress rewrite tags on `init`.
 */
final class Rewrite_Tag_Registrar {

    /**
     * Rewrite tags in registration order: tag => regex.
     *
     * @var array<string, string>
     */
    public const array TAGS = [
        '%competition_name%' => '(.+?)',
        '%competition_type%' => '(.+?)',
        '%round%'            => '(.+?)',
        '%league_name%'      => '(.+?)',
        '%league_id%'        => '([^/]*)',
        '%match_id%'         => '([^/]*)',
        '%season%'           => '([0-9]{4})',
        '%match_day%'        => '([0-9]{1,2})',
        '%team%'             => '(.+?)',
        '%teamHome%'         => '(.+?)',
        '%teamAway%'         => '(.+?)',
        '%club_name%'        => '(.+?)',
        '%match_date%'       => '(.+?)',
        '%type%'             => '(.+?)',
        '%tournament%'       => '(.+?)',
        '%player_id%'        => '(.+?)',
        '%id%'               => '(.+?)',
        '%days%'             => '([0-9]{1,3})',
        '%event%'            => '(.+?)',
        '%draw%'             => '(.+?)',
        '%tab%'              => '(.+?)',
        '%player%'           => '(.+?)',
        '%leg%'              => '([0-9]{1})',
        '%action%'           => '(.+?)',
        '%competition%'      => '(.+?)',
        '%btm%'              => '([0-9]+)',
        '%invoice%'          => '([0-9]+)',
        '%age_group%'        => '(.+?)',
    ];

    /**
     * Hook the registrar on `init`.
     */
    public function register(): void {
        add_action( 'init', [ $this, 'register_tags' ] );
    }

    /**
     * Register every rewrite tag.
     */
    public function register_tags(): void {
        foreach ( self::TAGS as $tag => $regex ) {
            add_rewrite_tag( $tag, $regex );
        }
    }
}
