<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Team;

use Racketmanager\Domain\Ports\Fixture_Lookup_Interface;

/**
 * Domain service for generating placeholder team names and resolving fixture match outcomes.
 *
 * @package RacketManager
 * @subpackage Domain\Team
 */
class Team_Naming {

    /**
     * Set of fixture IDs currently being resolved to prevent cycles.
     *
     * @var array<int, bool>
     */
    private static array $resolving_fixture_ids = [];

    /**
     * Format placeholder role label.
     *
     * @param Team_Placeholder_Ref $placeholder Placeholder reference.
     * @param callable|null        $translator Optional translator callback (e.g. '__').
     * @return string Role label.
     */
    public static function format_placeholder_label( Team_Placeholder_Ref $placeholder, ?callable $translator = null ): string {
        if ( null !== $translator ) {
            return $placeholder->is_winner()
                ? (string) $translator( 'Winner of', 'racketmanager' )
                : (string) $translator( 'Loser of', 'racketmanager' );
        }

        return $placeholder->default_label();
    }

    /**
     * Extract placeholder role label from slot title (e.g. '1_semi_1' -> 'Winner of').
     *
     * @param string        $title Title string.
     * @param callable|null $translator Optional translator callback.
     * @return string|null Placeholder role label or null if not a placeholder title.
     */
    public static function get_placeholder_team_title( string $title, ?callable $translator = null ): ?string {
        $placeholder = Team_Placeholder_Ref::parse( $title );
        if ( null === $placeholder ) {
            return null;
        }

        return self::format_placeholder_label( $placeholder, $translator );
    }

    /**
     * Generate team name for winner/loser of previous match.
     *
     * @param string                   $title Title string.
     * @param Fixture_Lookup_Interface $fixture_lookup Fixture lookup port.
     * @param callable|null            $translator Optional translator callback.
     * @return string|null Generated team name or null if invalid placeholder.
     */
    public static function generate_name(
        string $title,
        Fixture_Lookup_Interface $fixture_lookup,
        ?callable $translator = null
    ): ?string {
        $placeholder = Team_Placeholder_Ref::parse( $title );
        if ( null === $placeholder ) {
            return null;
        }

        $team_name = self::format_placeholder_label( $placeholder, $translator );
        if ( null !== $placeholder->fixture_id ) {
            if ( isset( self::$resolving_fixture_ids[ $placeholder->fixture_id ] ) ) {
                return $team_name;
            }

            self::$resolving_fixture_ids[ $placeholder->fixture_id ] = true;
            try {
                $match = $fixture_lookup->find_by_id_with_relations( $placeholder->fixture_id );
                if ( $match ) {
                    $home_title = isset( $match->teams['home']->title ) ? trim( (string) $match->teams['home']->title ) : '';
                    $away_title = isset( $match->teams['away']->title ) ? trim( (string) $match->teams['away']->title ) : '';
                    if ( '' !== $home_title || '' !== $away_title ) {
                        $vs_label   = null !== $translator ? (string) $translator( 'vs', 'racketmanager' ) : 'vs';
                        $team_name .= ' ' . trim( $home_title . ' ' . $vs_label . ' ' . $away_title );
                    }
                }
            } finally {
                unset( self::$resolving_fixture_ids[ $placeholder->fixture_id ] );
            }
        }

        return $team_name;
    }
}
