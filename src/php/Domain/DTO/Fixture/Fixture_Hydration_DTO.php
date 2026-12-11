<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\DTO\Fixture;

use InvalidArgumentException;
use Racketmanager\Domain\Fixture\Fixture_Date;
use Racketmanager\Domain\Fixture\Fixture_Time_Parser;
use Racketmanager\Domain\Scoring\Set_Normalizer;
use Racketmanager\Domain\Value_Objects\Match_Day;
use Racketmanager\Domain\Value_Objects\Points;
use Racketmanager\Domain\Value_Objects\Season_Identifier;
use Racketmanager\Domain\Value_Objects\Team_Slot;
use Racketmanager\Domain\Shared\Json_Column;
use Throwable;

/**
 * Data Transfer Object for hydrating a Fixture entity from a raw database row or array.
 */
readonly class Fixture_Hydration_DTO {
    public ?string $start_time;
    public ?Team_Slot $home_team_slot;
    public ?Team_Slot $away_team_slot;
    public ?Points $home_points_value;
    public ?Points $away_points_value;
    public ?Points $home_tie_points_value;
    public ?Points $away_tie_points_value;
    public ?Fixture_Date $fixture_date;
    public ?Fixture_Date $original_fixture_date;
    public ?Season_Identifier $season_vo;
    public ?Match_Day $match_day_vo;
    private const string LEGACY_COMMENTS_KEY = 'legacy';

    /**
     * Constructs a fixture data object and initialises derived team, points, date, and start time values.
     *
     * @param ?int    $id Fixture identifier.
     * @param ?string $fixture_title Fixture title.
     * @param ?string $link Fixture link.
     * @param ?string $group Fixture group.
     * @param ?string $date Fixture date or datetime string.
     * @param ?string $date_original Original fixture date or datetime string.
     * @param ?string $home_team Home team value.
     * @param ?string $away_team Away team value.
     * @param ?int    $match_day Match day number.
     * @param ?string $location Fixture location.
     * @param ?string $host Fixture host.
     * @param ?int    $league_id League identifier.
     * @param ?string $season Season value.
     * @param ?string $home_points Home team points value.
     * @param ?string $away_points Away team points value.
     * @param ?int    $winner_id Winning team identifier.
     * @param ?int    $loser_id Losing team identifier.
     * @param ?int    $status Fixture status.
     * @param ?int    $linked_fixture Linked fixture identifier.
     * @param ?int    $leg Fixture leg number.
     * @param ?int    $winner_id_tie Tie-winning team identifier.
     * @param ?int    $loser_id_tie Tie-losing team identifier.
     * @param ?float  $home_points_tie Home team tie points value.
     * @param ?float  $away_points_tie Away team tie points value.
     * @param ?int    $post_id Related post identifier.
     * @param ?string $final Final result indicator.
     * @param ?array  $custom Custom fixture data.
     * @param ?int    $updated_user Identifier of the user who last updated the fixture.
     * @param ?string $updated Last updated date or datetime string.
     * @param ?string $date_result_entered Date or datetime when the result was entered.
     * @param ?string $date_result_confirmed Date or datetime when the result was confirmed.
     * @param ?string $confirmed Confirmation status.
     * @param ?int    $home_captain Home captain identifier.
     * @param ?int    $away_captain Away captain identifier.
     * @param ?array  $comments Fixture comments.
     * @param ?string $updated_by Name or identifier of the updater.
     * @param ?string $start_time Explicit fixture start time.
     * @param ?array  $rubbers Fixture rubbers data.
     * @param bool    $has_explicit_start_time Whether the fixture has an explicit start time.
     *
     * @return void
     * @throws InvalidArgumentException If a supplied team, points, or date value cannot be converted to its domain representation.
     */
    public function __construct(
        public ?int $id = null,
        public ?string $fixture_title = null,
        public ?string $link = null,
        public ?string $group = null,
        public ?string $date = null,
        public ?string $date_original = null,
        public ?string $home_team = null,
        public ?string $away_team = null,
        public ?int $match_day = null,
        public ?string $location = null,
        public ?string $host = null,
        public ?int $league_id = null,
        public ?string $season = null,
        public ?string $home_points = null,
        public ?string $away_points = null,
        public ?int $winner_id = null,
        public ?int $loser_id = null,
        public ?int $status = null,
        public ?int $linked_fixture = null,
        public ?int $leg = null,
        public ?int $winner_id_tie = null,
        public ?int $loser_id_tie = null,
        public ?float $home_points_tie = null,
        public ?float $away_points_tie = null,
        public ?int $post_id = null,
        public ?string $final = null, // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.finalFound
        public ?array $custom = null,
        public ?int $updated_user = null,
        public ?string $updated = null,
        public ?string $date_result_entered = null,
        public ?string $date_result_confirmed = null,
        public ?string $confirmed = null,
        public ?int $home_captain = null,
        public ?int $away_captain = null,
        public ?array $comments = null,
        public ?string $updated_by = null,
        ?string $start_time = null,
        public ?array $rubbers = null,
        public bool $has_explicit_start_time = false
    ) {
        $this->home_team_slot        = null !== $home_team ? Team_Slot::from_value( $home_team ) : null;
        $this->away_team_slot        = null !== $away_team ? Team_Slot::from_value( $away_team ) : null;
        $this->home_points_value     = null !== $home_points ? Points::from_value( $home_points ) : null;
        $this->away_points_value     = null !== $away_points ? Points::from_value( $away_points ) : null;
        $this->home_tie_points_value = null !== $home_points_tie ? Points::from_value( $home_points_tie ) : null;
        $this->away_tie_points_value = null !== $away_points_tie ? Points::from_value( $away_points_tie ) : null;
        $this->fixture_date          = null !== $date ? Fixture_Date::from_string( $date ) : null;
        $this->original_fixture_date = null !== $date_original ? Fixture_Date::from_string( $date_original ) : null;
        $this->season_vo             = null !== $season && '' !== trim( $season ) ? Season_Identifier::from_string( $season ) : null;
        $this->match_day_vo          = null !== $match_day ? Match_Day::from_stored_int( $match_day ) : null;
        $this->start_time            = $this->resolve_input_start_time( $start_time );
    }

    /**
     * Creates an instance from a data object, normalising legacy and serialized fields.
     *
     * @param object $data Source object containing fixture properties to map onto the instance.
     *
     * @return self
     * @throws InvalidArgumentException|Throwable If a required serialized value cannot be unserialized or normalized.
     */
    public static function from_object( object $data ): self {
        $has_explicit_start_time = false;
        $start_time              = self::resolve_start_time( $data, $has_explicit_start_time );

        return new self(
            id: self::int_or_null( $data, 'id' ),
            fixture_title: self::string_or_null( $data, 'fixture_title', 'title' ),
            link: self::string_or_null( $data, 'link' ),
            group: self::string_or_null( $data, 'group' ),
            date: self::string_or_null( $data, 'date' ),
            date_original: self::string_or_null( $data, 'date_original' ),
            home_team: self::string_or_null( $data, 'home_team' ),
            away_team: self::string_or_null( $data, 'away_team' ),
            match_day: self::int_or_null( $data, 'match_day' ),
            location: self::string_or_null( $data, 'location' ),
            host: self::string_or_null( $data, 'host' ),
            league_id: self::int_or_null( $data, 'league_id' ),
            season: self::string_or_null( $data, 'season' ),
            home_points: self::string_or_null( $data, 'home_points' ),
            away_points: self::string_or_null( $data, 'away_points' ),
            winner_id: self::int_or_null( $data, 'winner_id' ),
            loser_id: self::int_or_null( $data, 'loser_id' ),
            status: self::int_or_null( $data, 'status' ),
            linked_fixture: self::int_or_null( $data, 'linked_match', 'linked_fixture' ),
            leg: self::int_or_null( $data, 'leg' ),
            winner_id_tie: self::int_or_null( $data, 'winner_id_tie' ),
            loser_id_tie: self::int_or_null( $data, 'loser_id_tie' ),
            home_points_tie: self::float_or_null( $data, 'home_points_tie' ),
            away_points_tie: self::float_or_null( $data, 'away_points_tie' ),
            post_id: self::int_or_null( $data, 'post_id' ),
            final: self::string_or_null( $data, 'final', 'final_round' ),
            custom: self::resolve_custom( $data ),
            updated_user: self::int_or_null( $data, 'updated_user' ),
            updated: self::string_or_null( $data, 'updated' ),
            date_result_entered: self::string_or_null( $data, 'date_result_entered' ),
            date_result_confirmed: self::string_or_null( $data, 'date_result_confirmed' ),
            confirmed: self::string_or_null( $data, 'confirmed' ),
            home_captain: self::int_or_null( $data, 'home_captain' ),
            away_captain: self::int_or_null( $data, 'away_captain' ),
            comments: self::resolve_comments( $data ),
            updated_by: self::string_or_null( $data, 'updated_by' ),
            start_time: $start_time,
            rubbers: self::resolve_rubbers( $data ),
            has_explicit_start_time: $has_explicit_start_time
        );
    }

    /**
     * Returns the first set property value from the given object.
     *
     * Uses isset(), so properties with null values are treated as unset.
     *
     * @param object $data Object to inspect.
     * @param string ...$properties Property names to check in order.
     *
     * @return mixed First set property value, or null when none of the properties are set.
     */
    private static function first_set( object $data, string ...$properties ): mixed {
        foreach ( $properties as $property ) {
            if ( isset( $data->$property ) ) {
                return $data->$property;
            }
        }
        return null;
    }

    /**
     * Returns the first set property value as an integer, or null when none is set.
     *
     * @param object $data Source object to inspect.
     * @param string ...$properties Property names to check in order.
     *
     * @return ?int First set property value cast to an integer, or null when no property is set.
     * @throws Throwable If resolving the first set property fails.
     */
    private static function int_or_null( object $data, string ...$properties ): ?int {
        $value = self::first_set( $data, ...$properties );
        return null === $value ? null : (int) $value;
    }

    /**
     * Returns the first set property value as a string, or null when no value exists.
     *
     * @param object $data Object to inspect for the requested properties.
     * @param string ...$properties Property names to check in order.
     *
     * @return string|null The first set property value cast to a string, or null if none is found.
     *
     * @throws Throwable If resolving the first set property fails.
     */
    private static function string_or_null( object $data, string ...$properties ): ?string {
        $value = self::first_set( $data, ...$properties );
        return null === $value ? null : (string) $value;
    }

    /**
     * Returns the first set property value as a float, or null when none is set.
     *
     * @param object $data Object to inspect for the requested properties.
     * @param string ...$properties Property names to check in order.
     *
     * @return float|null The first set property value cast to float, or null if no value is found.
     */
    private static function float_or_null( object $data, string ...$properties ): ?float {
        $value = self::first_set( $data, ...$properties );
        return null === $value ? null : (float) $value;
    }

    /**
     * Resolves the object's custom value into a normalised array or null.
     *
     * @param object $data Object containing the optional custom value to decode and normalize.
     *
     * @return array|null The normalized custom value, an empty array for blank strings, or null when no custom value exists.
     *
     * @throws Throwable If decoding or normalizing the custom value fails.
     */
    private static function resolve_custom( object $data ): ?array {
        $custom = self::decode_value( $data->custom ?? null );
        if ( is_string( $custom ) && '' === trim( $custom ) ) {
            $custom = array();
        }
        $custom = Set_Normalizer::normalize_custom( $custom );
        if ( null !== $custom && ! is_array( $custom ) ) {
            $custom = (array) $custom;
        }
        return $custom;
    }

    /**
     * Resolves decoded comments from the data object.
     *
     * Non-array legacy comment values are wrapped under the legacy comments key.
     *
     * @param object $data Object containing the raw comments value.
     *
     * @return array|null Decoded comments, or null when no comments value exists.
     *
     * @throws Throwable If the comments value is not an array.
     */
    private static function resolve_comments( object $data ): ?array {
        $comments = self::decode_value( $data->comments ?? null );
        if ( null !== $comments && ! is_array( $comments ) ) {
            $comments = array( self::LEGACY_COMMENTS_KEY => $comments );
        }
        return $comments;
    }

    /**
     * Resolves the rubbers array from the given data object when available.
     *
     * @param object $data Object containing optional rubbers data.
     *
     * @return array|null The rubbers array if the property exists and is an array, or null otherwise.
     */
    private static function resolve_rubbers( object $data ): ?array {
        return isset( $data->rubbers ) && is_array( $data->rubbers ) ? $data->rubbers : null;
    }

    /**
     * Resolve the fixture start time from an explicit start_time value or the date field.
     *
     * @param object $data Fixture data containing optional start_time and date properties.
     * @param bool   &$has_explicit_start_time Indicates whether a valid explicit start_time was found.
     *
     * @return ?string Normalized start time, extracted date time, or null when explicitly set to null.
     * @throws InvalidArgumentException Not thrown by this method because malformed explicit start times are handled by falling back to the date field.
     */
    private static function resolve_start_time( object $data, bool &$has_explicit_start_time = false ): ?string {
        if ( property_exists( $data, 'start_time' ) ) {
            $has_explicit_start_time = true;
            if ( null === $data->start_time ) {
                return null;
            }
            try {
                $response = Fixture_Time_Parser::normalize_start_time( (string) $data->start_time );
            } catch ( InvalidArgumentException ) {
                // Lenient on hydration: if explicit start_time is malformed (e.g. '7pm'), fall back to date's time.
                $has_explicit_start_time = false;
                $raw_date                = isset( $data->date ) ? (string) $data->date : null;
                $response                = Fixture_Time_Parser::extract_time_from_datetime( $raw_date );
            }
            return $response;
        }

        $has_explicit_start_time = false;
        $raw_date                = isset( $data->date ) ? (string) $data->date : null;
        return Fixture_Time_Parser::extract_time_from_datetime( $raw_date );
    }

    /**
     * Decodes a JSON-encoded string value for a fixture hydration field, rejecting PHP-serialized strings.
     *
     * @param mixed $value The value to inspect and decode.
     *
     * @return mixed The decoded value, original non-string value, or null if serialized/empty/invalid.
     */
    private static function decode_value( mixed $value ): mixed {
        if ( ! is_string( $value ) ) {
            return $value;
        }

        $normalized = trim( $value );
        if ( '' === $normalized || Json_Column::is_serialized( $normalized ) ) {
            return null;
        }

        return Json_Column::decode( $value ) ?? $value;
    }

    /**
     * Creates an instance from an associative array of data.
     *
     * @param array $data The array data used to create the instance.
     *
     * @return self The created instance.
     * @throws Throwable If converting the array through the object factory fails.
     */
    public static function from_array( array $data ): self {
        return self::from_object( (object) $data );
    }

    /**
     * Resolves the fixture start time from an explicit input value or the fixture date.
     *
     * When no explicit start time is available, this falls back to extracting a time from the fixture date; invalid
     * explicit input is also treated as a fallback to the fixture date.
     *
     * @param ?string $start_time Start time input to normalize, or null to derive it from the fixture date when possible.
     *
     * @return ?string Normalized start time, extracted fixture date time, or null when no time can be resolved.
     *
     * @throws InvalidArgumentException If extracting the time from the fixture date fails.
     */
    private function resolve_input_start_time( ?string $start_time ): ?string {
        if ( ! $this->has_explicit_start_time && null === $start_time && null !== $this->date ) {
            $response = Fixture_Time_Parser::extract_time_from_datetime( $this->date );
        } elseif ( null !== $start_time ) {
            try {
                $response = Fixture_Time_Parser::normalize_start_time( $start_time );
            } catch ( InvalidArgumentException ) {
                $response = Fixture_Time_Parser::extract_time_from_datetime( $this->date );
            }
        } else {
            $response = null;
        }
        return $response;
    }
}
