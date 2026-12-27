<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\DTO\Results;

use DateTimeImmutable;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Scoring\Score;
use Throwable;

/**
 * Carries a read-only request payload for admin results presentation.
 */
final readonly class Admin_Results_Match_DTO {

    private const string SCORE_FORMAT = '%s - %s';

    /**
     * Patterns matching point pairs such as "6.00 - 3.00" or "4.0:2.0" (plain "4-2" set scores are excluded).
     */
    private const array POINT_PAIR_PATTERNS = array(
        '/^(\d+(?:\.\d+)?)\s+[-:]\s+(\d+(?:\.\d+)?)$/',
        '/^(\d+\.\d+)\s*[-:]\s*(\d+(?:\.\d+)?)$/',
        '/^(\d+(?:\.\d+)?)\s*[-:]\s*(\d+\.\d+)$/',
    );

    /**
     * Constructs the match presentation DTO.
     *
     * @param int|null    $id                  Match/fixture ID.
     * @param int|null    $league_id           League ID.
     * @param string|null $league_name         League name.
     * @param string|null $date                Match date string.
     * @param string      $match_title         Match title.
     * @param string      $link                Match link/URL.
     * @param string      $score               Match score.
     * @param string      $confirmed_display   Confirmation status display label.
     * @param string|null $result_overdue_date Overdue date string.
     * @param float|null  $overdue_time        Days overdue.
     * @param object|null $league              League object.
     */
    public function __construct(
        public ?int $id = null,
        public ?int $league_id = null,
        public ?string $league_name = null,
        public ?string $date = null,
        public string $match_title = '',
        public string $link = '',
        public string $score = '',
        public string $confirmed_display = '',
        public ?string $result_overdue_date = null,
        public ?float $overdue_time = null,
        public ?object $league = null,
    ) {
    }

    /**
     * Builds an Admin_Results_Match_DTO instance from a Fixture domain entity or query-row object.
     *
     * Note: This factory performs explicit field extraction. It does not synthesise
     * localised display labels or reconstruct canonical URLs from bare fixtures.
     * Pre-resolved display fields on query rows (e.g. match_title, link, confirmed_display)
     * are preserved; for bare domain fixtures without relation enrichment, display labels
     * should be supplied via the constructor by the Admin layer assembler.
     *
     * @param object                 $match          Raw query row (stdClass) or Fixture domain entity.
     * @param mixed                  $result_pending Optional pending result threshold hours for overdue calculation.
     * @param DateTimeImmutable|null $now            Optional reference time for overdue calculation.
     *
     * @return self
     */
    public static function from_match(
        object $match,
        mixed $result_pending = null,
        ?DateTimeImmutable $now = null,
    ): self {
        if ( $match instanceof Fixture ) {
            return self::from_fixture( $match, $result_pending, $now );
        }

        return self::from_query_row( $match, $result_pending, $now );
    }

    /**
     * Extracts DTO from a typed Fixture domain entity.
     *
     * @param Fixture                $fixture        Fixture domain entity.
     * @param mixed                  $result_pending Optional pending result threshold hours.
     * @param DateTimeImmutable|null $now            Optional reference time.
     *
     * @return self
     */
    private static function from_fixture(
        Fixture $fixture,
        mixed $result_pending = null,
        ?DateTimeImmutable $now = null,
    ): self {
        $id        = $fixture->get_id();
        $league_id = $fixture->get_league_id();
        $league    = $fixture->get_league();

        $league_name = null;
        if ( null !== $league ) {
            $league_name = self::extract_league_name_from_object( $league );
        }

        $date        = $fixture->get_date();
        $match_title = self::extract_fixture_title( $fixture );
        $link        = $fixture->get_link() ?? '';
        $score       = self::extract_fixture_score( $fixture );

        // Do not synthesise unlocalised display labels for confirmed status in domain DTO.
        $confirmed_display = '';

        [ $result_overdue_date, $overdue_time ] = self::calculate_overdue(
            null,
            null,
            $date,
            $result_pending,
            $now,
        );

        return new self(
            id: $id,
            league_id: $league_id,
            league_name: $league_name,
            date: $date,
            match_title: $match_title,
            link: $link,
            score: $score,
            confirmed_display: $confirmed_display,
            result_overdue_date: $result_overdue_date,
            overdue_time: $overdue_time,
            league: $league,
        );
    }

    /**
     * Extracts DTO from a query row (stdClass or untyped object).
     *
     * @param object                 $row            Raw query row.
     * @param mixed                  $result_pending Optional pending result threshold hours.
     * @param DateTimeImmutable|null $now            Optional reference time.
     *
     * @return self
     */
    private static function from_query_row(
        object $row,
        mixed $result_pending = null,
        ?DateTimeImmutable $now = null,
    ): self {
        $league      = isset( $row->league ) && is_object( $row->league ) ? $row->league : null;
        $date        = isset( $row->date ) ? (string) $row->date : null;
        $match_title = self::row_non_empty_string( $row, 'match_title', 'fixture_title', 'title' ) ?? '';

        $existing_overdue_date = self::row_non_empty_string( $row, 'result_overdue_date' );

        $existing_overdue_time = isset( $row->overdue_time )
            ? (float) $row->overdue_time
            : null;

        [ $result_overdue_date, $overdue_time ] = self::calculate_overdue(
            $existing_overdue_date,
            $existing_overdue_time,
            $date,
            $result_pending,
            $now,
        );

        return new self(
            id: self::row_int( $row, 'id' ),
            league_id: self::resolve_league_id( $row, $league ),
            league_name: self::resolve_league_name( $row, $league ),
            date: $date,
            match_title: $match_title,
            link: self::row_non_empty_string( $row, 'link' ) ?? '',
            score: self::resolve_row_score( $row ),
            confirmed_display: self::row_non_empty_string( $row, 'confirmed_display' ) ?? '',
            result_overdue_date: $result_overdue_date,
            overdue_time: $overdue_time,
            league: $league,
        );
    }

    /**
     * Reads a numeric property as int.
     *
     * @param object $row      Source object.
     * @param string $property Property name.
     *
     * @return int|null
     */
    private static function row_int( object $row, string $property ): ?int {
        return isset( $row->$property ) && is_numeric( $row->$property ) ? (int) $row->$property : null;
    }

    /**
     * Returns the first property with a non-empty string value.
     *
     * @param object $row        Source object.
     * @param string ...$properties Property names in priority order.
     *
     * @return string|null
     */
    private static function row_non_empty_string( object $row, string ...$properties ): ?string {
        foreach ( $properties as $property ) {
            if ( isset( $row->$property ) && '' !== (string) $row->$property ) {
                return (string) $row->$property;
            }
        }

        return null;
    }

    /**
     * Resolves league id from row or league object.
     *
     * @param object      $row    Query row.
     * @param object|null $league League object.
     *
     * @return int|null
     */
    private static function resolve_league_id( object $row, ?object $league ): ?int {
        return self::row_int( $row, 'league_id' ) ?? ( null !== $league ? self::row_int( $league, 'id' ) : null );
    }

    /**
     * Resolves league name from row or league object.
     *
     * @param object      $row    Query row.
     * @param object|null $league League object.
     *
     * @return string|null
     */
    private static function resolve_league_name( object $row, ?object $league ): ?string {
        return self::row_non_empty_string( $row, 'league_name', 'league_title' )
            ?? ( null !== $league ? self::extract_league_name_from_object( $league ) : null );
    }

    /**
     * Resolves the score string from a query row.
     *
     * @param object $row Query row.
     *
     * @return string
     */
    private static function resolve_row_score( object $row ): string {
        $score = self::row_non_empty_string( $row, 'score' );
        if ( null !== $score ) {
            return self::normalize_score_string( $score );
        }

        return self::format_points_pair( $row->home_points ?? null, $row->away_points ?? null );
    }

    /**
     * Formats home/away points as a score pair, or empty string when either is missing.
     *
     * @param mixed $home Home points.
     * @param mixed $away Away points.
     *
     * @return string
     */
    private static function format_points_pair( mixed $home, mixed $away ): string {
        $home_str = self::format_point_value( $home );
        $away_str = self::format_point_value( $away );

        return '' !== $home_str && '' !== $away_str ? self::format_score_pair( $home_str, $away_str ) : '';
    }

    /**
     * Extracts fixture title from a Fixture entity without English defaults when teams are missing.
     *
     * @param Fixture $fixture Fixture entity.
     *
     * @return string
     */
    private static function extract_fixture_title( Fixture $fixture ): string {
        // If fixture has fixture_title set or teams resolved, get_title('', '') will return it.
        // If teams are missing and no fixture_title is set, it returns ' - ' (or trims to '-'), avoiding default English 'Bye' / 'Unknown'.
        $generated = trim( $fixture->get_title( '', '' ) );
        if ( '' !== $generated && '-' !== $generated && ' - ' !== $generated ) {
            return $generated;
        }

        return '';
    }

    /**
     * Extracts score string from a Fixture entity.
     *
     * @param Fixture $fixture Fixture entity.
     *
     * @return string
     */
    private static function extract_fixture_score( Fixture $fixture ): string {
        $result_score = $fixture->get_result_score();
        if ( $result_score instanceof Score ) {
            $formatted = $result_score->formatted();
            if ( '' !== $formatted ) {
                return self::normalize_score_string( $formatted );
            }
        }

        return self::format_points_pair( $fixture->get_home_points(), $fixture->get_away_points() );
    }

    /**
     * Extracts league name from league object.
     *
     * @param object $league League object.
     *
     * @return string|null
     */
    private static function extract_league_name_from_object( object $league ): ?string {
        if ( method_exists( $league, 'get_name' ) && '' !== (string) $league->get_name() ) {
            $name = (string) $league->get_name();
        } else {
            $name = null;
            foreach ( array( 'name', 'title' ) as $property ) {
                if ( isset( $league->$property ) && '' !== (string) $league->$property ) {
                    $name = (string) $league->$property;
                    break;
                }
            }
        }

        return $name;
    }

    /**
     * Calculates overdue date and overdue time.
     *
     * @param string|null            $existing_date   Pre-existing overdue date if any.
     * @param float|null             $existing_time   Pre-existing overdue time if any.
     * @param string|null            $date            Match date string.
     * @param mixed                  $result_pending  Pending result threshold hours.
     * @param DateTimeImmutable|null $reference_time  Reference 'now' timestamp.
     *
     * @return array{0: string|null, 1: float|null}
     */
    private static function calculate_overdue(
        ?string $existing_date,
        ?float $existing_time,
        ?string $date,
        mixed $result_pending,
        ?DateTimeImmutable $reference_time = null,
    ): array {
        $complete = null !== $existing_date && null !== $existing_time;
        if ( $complete || empty( $result_pending ) || null === $date || '' === trim( $date ) ) {
            return array( $existing_date, $existing_time );
        }

        $hours = (int) $result_pending;
        if ( $hours <= 0 ) {
            return array( $existing_date, $existing_time );
        }

        return self::compute_overdue( $existing_date, $existing_time, $date, $hours, $reference_time );
    }

    /**
     * Computes missing overdue values; keeps existing values when the date is invalid.
     *
     * @param string|null            $overdue_date   Existing overdue date.
     * @param float|null             $overdue_time   Existing overdue time.
     * @param string                 $date           Match date string.
     * @param int                    $hours          Pending threshold hours (> 0).
     * @param DateTimeImmutable|null $reference_time Reference 'now' timestamp.
     *
     * @return array{0: string|null, 1: float|null}
     */
    private static function compute_overdue(
        ?string $overdue_date,
        ?float $overdue_time,
        string $date,
        int $hours,
        ?DateTimeImmutable $reference_time,
    ): array {
        try {
            $overdue_obj = ( new DateTimeImmutable( $date ) )->modify( "+$hours hours" );
            $now         = $reference_time ?? new DateTimeImmutable();
            $diff_hours  = ( $now->getTimestamp() - $overdue_obj->getTimestamp() ) / 3600.0;

            return array(
                $overdue_date ?? $overdue_obj->format( 'Y-m-d H:i:s' ),
                $overdue_time ?? max( 0.0, $diff_hours / 24.0 ),
            );
        } catch ( Throwable ) {
            return array( $overdue_date, $overdue_time );
        }
    }

    /**
     * Formats a point value (numeric or string) stripping redundant decimals while preserving significant fractions.
     * Non-numeric values are returned as trimmed strings.
     *
     * @param mixed $point Point value.
     *
     * @return string
     */
    public static function format_point_value( mixed $point ): string {
        if ( null === $point ) {
            return '';
        }

        return match ( true ) {
            is_int( $point )   => (string) $point,
            is_float( $point ) => Score::format_point( $point ),
            default            => self::format_numeric_string( trim( (string) $point ) ),
        };
    }

    /**
     * Formats a trimmed string, stripping redundant decimal zeros when numeric.
     *
     * @param string $str Trimmed value.
     *
     * @return string
     */
    private static function format_numeric_string( string $str ): string {
        if ( ! is_numeric( $str ) ) {
            return $str;
        }

        if ( preg_match( '/^[+-]?0(?:\.0+)?$/', $str ) ) {
            return '0';
        }

        [ $int_part, $frac_part ] = array_pad( explode( '.', $str, 2 ), 2, '' );
        $trimmed_frac             = rtrim( $frac_part, '0' );

        return '' === $trimmed_frac ? $int_part : $int_part . '.' . $trimmed_frac;
    }

    /**
     * Normalises a score string to strip redundant decimal zeros from points while preserving tennis sets and statuses.
     *
     * @param string $score Raw score string.
     *
     * @return string Normalized score string.
     */
    public static function normalize_score_string( string $score ): string {
        $trimmed = trim( $score );
        $pair    = self::match_point_pair( $trimmed );
        $result  = $score;
        if ( '' === $trimmed ) {
            $result = '';
        } elseif ( preg_match( '/^[+-]?\d+(?:\.\d+)?$/', $trimmed ) ) {
            $result = self::format_point_value( $trimmed );
        } elseif ( null !== $pair ) {
            $result = self::format_score_pair( self::format_point_value( $pair[0] ), self::format_point_value( $pair[1] ) );
        }

        return $result;
    }

    /**
     * Matches a home/away point pair within a trimmed score string.
     *
     * Plain integer unspaced scores like "4-2" are tennis set scores and do not match.
     *
     * @param string $trimmed Trimmed score string.
     *
     * @return array{0: string, 1: string}|null
     */
    private static function match_point_pair( string $trimmed ): ?array {
        foreach ( self::POINT_PAIR_PATTERNS as $pattern ) {
            if ( preg_match( $pattern, $trimmed, $matches ) ) {
                return array( $matches[1], $matches[2] );
            }
        }

        return null;
    }

    /**
     * Formats a home/away pair using the shared score format.
     *
     * @param string $home Home value.
     * @param string $away Away value.
     *
     * @return string
     */
    private static function format_score_pair( string $home, string $away ): string {
        return sprintf( self::SCORE_FORMAT, $home, $away );
    }
}
