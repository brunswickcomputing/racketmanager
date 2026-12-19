<?php
declare( strict_types=1 );

namespace Racketmanager\Presentation\Presenters;

use Racketmanager\Domain\DTO\Club\Club_Player_DTO;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Presentation\View_Models\Club_Competition_View_Model;
use Racketmanager\Presentation\View_Models\Club_Event_View_Model;
use Racketmanager\Presentation\View_Models\Club_Roster_Player_View_Model;
use Racketmanager\Infrastructure\Wordpress\Messages\Match_Type_Lookup;
use Racketmanager\Presentation\View_Models\Club_View_Model;

/**
 * Converts club domain objects and related data transfer objects into immutable view models.
 *
 * Provides presentation helpers for club profile pages, roster rows, competition cards,
 * event summaries, navigation links, headings, map URLs, display names, initials, and
 * player rating output. The presenter accepts flexible object shapes by reading supported
 * public properties or accessor methods, allowing it to work with multiple club, event,
 * competition, season, contact, and registration representations.
 *
 * The generated links use SEO-safe slugs derived from club shortcodes, competition names,
 * event names, and player display names. Missing optional source data is normalised to
 * empty strings, null values, empty arrays, or safe placeholders according to the target
 * view model requirements.
 */
readonly class Club_Presenter {
    private const string CLUB_BASE_PATH       = '/clubs/';
    private const string SUBPAGE_ROLES        = 'roles';
    private const string SUBPAGE_COMPETITIONS = 'competitions';
    private const string SUBPAGE_PLAYERS      = 'players';
    private const string EVENT_PATH           = '/event/';
    private const string CLUB_PATH            = '/club/';

    /**
     * Build a view model containing presentation data for a club.
     *
     * @param object      $club Club data source.
     * @param bool        $standalone Whether the club view is rendered as a standalone view.
     * @param string|null $google_maps_key Google Maps API key used when generating map data.
     * @param bool        $user_can_update_club Whether the current user can update the club.
     * @param int|null    $header_level Optional heading level to use for the rendered title.
     * @param string      $template Template identifier for the club view.
     *
     * @return Club_View_Model Club presentation view model.
     */
    public function present(
        object $club,
        bool $standalone = true,
        ?string $google_maps_key = null,
        bool $user_can_update_club = false,
        ?int $header_level = null,
        string $template = 'club'
    ): Club_View_Model {
        $shortcode = $this->resolve_shortcode( $club );
        $secretary = $this->resolve_match_secretary_contact( $this->read( $club, 'match_secretary', 'get_match_secretary' ) );

        return new Club_View_Model(
            template: $template,
            id: (int) ( $this->read( $club, 'id', 'get_id' ) ?? 0 ),
            name: $this->get_display_name( $club ),
            shortcode: $shortcode,
            slug: Seo_Slug::encode( $shortcode ),
            address: $this->read_string( $club, 'address', 'get_address' ),
            link: $this->get_link( $club ),
            subpage_links: $this->get_subpage_links( $club ),
            map_url: $this->get_map_url( $club, $google_maps_key ),
            initials: $this->get_initials( $shortcode ),
            heading_tag: $this->get_heading_tag( $standalone, $header_level ),
            roles: $this->read_array( $club, 'roles' ),
            teams: $this->read_array( $club, 'teams' ),
            google_maps_key: $google_maps_key ?? '',
            user_can_update_club: $user_can_update_club,
            standalone: $standalone,
            match_secretary_name: $secretary['name'],
            match_secretary_id: $secretary['id'],
            match_secretary_email: $secretary['email'],
            match_secretary_contact_no: $secretary['contact_no'],
            contact_no: $this->read_string( $club, 'contact_no', 'get_contact_no' ),
            website: $this->read_string( $club, 'website', 'get_website' ),
            founded: $this->read_string( $club, 'founded', 'get_founded' ),
            facilities: $this->read_string( $club, 'facilities', 'get_facilities' ),
            club: $club
        );
    }

    /**
     * Get the initials from a club shortcode.
     *
     * @param object|string $club_or_shortcode Club object or shortcode to resolve.
     *
     * @return string Initials derived from the resolved shortcode.
     */
    public function get_initials( object|string $club_or_shortcode ): string {
        $shortcode = $this->resolve_shortcode( $club_or_shortcode );

        $words    = explode( ' ', $shortcode );
        $initials = '';
        foreach ( $words as $w ) {
            if ( '' !== $w ) {
                $initials .= $w[0];
            }
        }

        return $initials;
    }

    /**
     * Get the club link, optionally including a subpage path.
     *
     * @param object      $club Club object used to resolve the link slug.
     * @param string|null $subpage Optional subpage path to append to the club link.
     *
     * @return string Club link path.
     */
    public function get_link( object $club, ?string $subpage = null ): string {
        $slug = Seo_Slug::encode( $this->resolve_shortcode( $club ) );

        if ( ! empty( $subpage ) ) {
            return self::CLUB_BASE_PATH . $slug . '/' . trim( $subpage, '/' ) . '/';
        }

        return self::CLUB_BASE_PATH . $slug . '/';
    }

    /**
     * Gets the display name for a club object.
     *
     * @param object $club Club object to read the display name from.
     *
     * @return string Display name, or an empty string when no name is available.
     */
    public function get_display_name( object $club ): string {
        $name = $this->read( $club, 'name' );
        if ( null === $name ) {
            $name = $this->read( $club, 'club_name', 'get_name' );
        }

        return (string) ( $name ?? '' );
    }

    /**
     * Gets the heading tag name based on the provided header level or standalone context.
     *
     * @param bool     $standalone Whether the heading is used in a standalone context.
     * @param int|null $header_level Optional heading level to use when provided.
     *
     * @return string Heading tag name.
     */
    public function get_heading_tag( bool $standalone = false, ?int $header_level = null ): string {
        if ( ! empty( $header_level ) ) {
            return 'h' . $header_level;
        }

        return $standalone ? 'h1' : 'h2';
    }

    /**
     * Gets a Google Maps embed URL for a club address.
     *
     * @param object      $club Club object to read the address from.
     * @param string|null $google_maps_key Google Maps API key used to build the embed URL.
     *
     * @return string|null Google Maps embed URL, or null when the address or API key is unavailable.
     */
    public function get_map_url( object $club, ?string $google_maps_key = null ): ?string {
        $address = (string) ( $this->read( $club, 'address', 'get_address' ) ?? '' );
        if ( empty( $address ) || empty( $google_maps_key ) ) {
            return null;
        }

        return 'https://www.google.com/maps/embed/v1/search?key=' . rawurlencode( $google_maps_key ) . '&zoom=15&maptype=roadmap&q=' . rawurlencode( $address );
    }

    /**
     * Gets links for the club subpages.
     *
     * @param object $club Club object to build subpage links for.
     *
     * @return array Subpage links keyed by subpage identifier.
     */
    public function get_subpage_links( object $club ): array {
        return array(
            self::SUBPAGE_ROLES        => $this->get_link( $club, self::SUBPAGE_ROLES ),
            self::SUBPAGE_COMPETITIONS => $this->get_link( $club, self::SUBPAGE_COMPETITIONS ),
            self::SUBPAGE_PLAYERS      => $this->get_link( $club, self::SUBPAGE_PLAYERS ),
        );
    }

    /**
     * Formats rating values for all match types into a display string.
     *
     * @param array $rating Rating values keyed by match type.
     *
     * @return string Formatted rating display string.
     */
    public function format_rating_display( array $rating ): string {
        $parts = [];
        foreach ( array_keys( Match_Type_Lookup::all() ) as $match_type ) {
            if ( ! empty( $rating[ $match_type ] ) ) {
                $parts[] = '[' . $match_type . ':' . $rating[ $match_type ] . ']';
            }
        }

        return implode( ' - ', $parts );
    }

    /**
     * Presents a club player as a roster player view model.
     *
     * @param Club_Player_DTO $club_player Player data transfer object containing roster player details.
     * @param object          $club Club object used to build the player URL.
     * @param bool            $use_wtn Whether to use the player's WTN values for the rating display.
     *
     * @return Club_Roster_Player_View_Model Roster player view model populated with display and link data.
     */
    public function present_roster_player( Club_Player_DTO $club_player, object $club, bool $use_wtn = false ): Club_Roster_Player_View_Model {
        $display_name = (string) $club_player->display_name;
        $slug         = Seo_Slug::encode( $display_name );

        return new Club_Roster_Player_View_Model(
            registration_id: $club_player->registration_id,
            user_id: $club_player->user_id ?? $club_player->id,
            display_name: $display_name,
            gender: (string) $club_player->gender,
            player_url: '' !== $slug ? $this->get_link( $club, self::SUBPAGE_PLAYERS ) . $slug . '/' : '',
            btm: (string) $club_player->btm,
            rating_display: $this->format_rating_display( $use_wtn ? $club_player->wtn : [] ),
        );
    }

    /**
     * Creates a view model for a club event.
     *
     * @param object $event Event object to present.
     * @param object $club Club object used to resolve the event link.
     * @param array  $team_rows Optional team row data to include in the view model.
     *
     * @return Club_Event_View_Model View model containing the event ID, name, URL, and team rows.
     */
    public function present_club_event( object $event, object $club, array $team_rows = [] ): Club_Event_View_Model {
        return new Club_Event_View_Model(
            id: $event->id ?? 0,
            name: $this->resolve_name( $event ),
            url: isset( $event->current_season['name'] ) ? $this->get_club_event_link( $event, $club ) : '',
            team_rows: $team_rows
        );
    }

    /**
     * Builds a view model for a club competition.
     *
     * @param object $competition Competition object used to resolve the name and URL.
     * @param object $club Club object used to generate the competition link.
     * @param array  $events Events associated with the club competition.
     *
     * @return Club_Competition_View_Model View model containing the competition name, URL, and events.
     */
    public function present_club_competition( object $competition, object $club, array $events ): Club_Competition_View_Model {
        return new Club_Competition_View_Model(
            name: $this->resolve_name( $competition ),
            url: $this->get_club_competition_link( $competition, $club ),
            events: array_values( $events )
        );
    }

    /**
     * Gets the club link for a competition and season.
     *
     * @param object|string $competition Competition object or name used to build the competition slug and resolve the season name.
     * @param object|string $club Club object or shortcode used to build the club slug.
     * @param string|null   $season_name Optional season name to use in the link. When null, the season name is resolved from the competition.
     *
     * @return string Club competition link, or an empty string when the competition or club slug cannot be resolved.
     */
    public function get_club_competition_link( object|string $competition, object|string $club, ?string $season_name = null ): string {
        $comp_slug = Seo_Slug::encode( $this->resolve_name( $competition ) );
        $club_slug = Seo_Slug::encode( $this->resolve_shortcode( $club ) );
        $season    = $season_name ?? $this->resolve_season_name( $competition );

        if ( '' === $comp_slug || '' === $club_slug ) {
            return '';
        }

        return '/' . $comp_slug . '/' . $season . self::CLUB_PATH . $club_slug . '/';
    }

    /**
     * Gets the permalink path for a club event.
     *
     * @param object|string $event Event object or identifier used to resolve the event name.
     * @param object|string $club Club object or identifier used to resolve the club shortcode.
     *
     * @return string Club event link path, or an empty string when the club or event slug cannot be resolved.
     */
    public function get_club_event_link( object|string $event, object|string $club ): string {
        $club_slug  = Seo_Slug::encode( $this->resolve_shortcode( $club ) );
        $event_slug = Seo_Slug::encode( $this->resolve_name( $event ) );

        if ( '' === $club_slug || '' === $event_slug ) {
            return '';
        }

        return self::CLUB_BASE_PATH . $club_slug . self::EVENT_PATH . $event_slug . '/';
    }

    /**
     * Reads a value from an object property or an optional getter method.
     *
     * @param object|null $source Source object to read from, or null.
     * @param string      $property Property name to read from the source object.
     * @param string|null $getter Optional getter method to call when the property is not set.
     *
     * @return mixed Property value, getter return value, or null when no value is available.
     */
    private function read( ?object $source, string $property, ?string $getter = null ): mixed {
        return match ( true ) {
            isset( $source->$property ) => $source->$property,
            null !== $source && null !== $getter && method_exists( $source, $getter ) => $source->$getter(),
            default => null,
        };
    }

    /**
     * Reads a value from an object and returns it as a string when available.
     *
     * @param object|null $source Source object to read from, or null when no source is available.
     * @param string      $property Property name to read from the source object.
     * @param string|null $getter Optional getter method name to use when reading the value.
     *
     * @return string|null String value, or null when no value is available.
     */
    private function read_string( ?object $source, string $property, ?string $getter = null ): ?string {
        $value = $this->read( $source, $property, $getter );

        return null === $value ? null : (string) $value;
    }

    /**
     * Reads an array value from an object property.
     *
     * @param object|null $source Source object to read from, or null.
     * @param string      $property Property name to read.
     *
     * @return array Array value when the property contains an array, otherwise an empty array.
     */
    private function read_array( ?object $source, string $property ): array {
        $value = $this->read( $source, $property );

        return is_array( $value ) ? $value : [];
    }

    /**
     * Resolves match secretary contact details from an object source.
     *
     * @param mixed $secretary Secretary value to read contact details from.
     *
     * @return array Contact details containing name, id, email, and contact number.
     */
    private function resolve_match_secretary_contact( mixed $secretary ): array {
        $source = is_object( $secretary ) ? $secretary : null;

        return array(
            'name'       => $this->read( $source, 'display_name', 'get_display_name' ),
            'id'         => $this->read( $source, 'id', 'get_id' ),
            'email'      => $this->read( $source, 'email', 'get_email' ),
            'contact_no' => $this->read( $source, 'contactno', 'get_contactno' ),
        );
    }

    /**
     * Resolves the shortcode for a club value.
     *
     * @param object|string $club Club object to read the shortcode from, or an existing shortcode string.
     *
     * @return string Resolved shortcode, or an empty string when no shortcode is available.
     */
    private function resolve_shortcode( object|string $club ): string {
        if ( ! is_object( $club ) ) {
            return $club;
        }

        return (string) ( $this->read( $club, 'shortcode', 'get_shortcode' ) ?? '' );
    }

    /**
     * Resolves a name from a string or object.
     *
     * @param object|string $subject String name or object to read the name from.
     *
     * @return string Resolved name, or an empty string when no name is available.
     */
    private function resolve_name( object|string $subject ): string {
        if ( ! is_object( $subject ) ) {
            return $subject;
        }

        return (string) ( $this->read( $subject, 'name', 'get_name' ) ?? '' );
    }

    /**
     * Resolves the current season name from a competition object.
     *
     * @param object|string $competition Competition object containing current season data, or another value.
     *
     * @return string Current season name, or an empty string when unavailable.
     */
    private function resolve_season_name( object|string $competition ): string {
        if ( ! is_object( $competition ) ) {
            return '';
        }

        return (string) ( $competition->current_season['name'] ?? '' );
    }
}
