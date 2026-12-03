<?php
declare( strict_types=1 );
/**
 * Admin Results Match DTO
 *
 * Strongly-typed immutable data transfer object holding all attributes
 * required for admin results presentation.
 *
 * @package RacketManager
 * @subpackage Domain/DTO/Admin/Results
 */

namespace Racketmanager\Domain\DTO\Admin\Results;

use DateTimeImmutable;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Scoring\Score;
use Throwable;

/**
 * Class Admin_Results_Match_DTO
 */
final readonly class Admin_Results_Match_DTO {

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
     * Note: This factory performs explicit field extraction. It does not synthesize
     * localized display labels or reconstruct canonical URLs from bare fixtures.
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

        // Do not synthesize unlocalized display labels for confirmed status in domain DTO.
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
        $id = null;
        if ( isset( $row->id ) && is_numeric( $row->id ) ) {
            $id = (int) $row->id;
        }

        $league = isset( $row->league ) && is_object( $row->league ) ? $row->league : null;

        $league_id = null;
        if ( isset( $row->league_id ) && is_numeric( $row->league_id ) ) {
            $league_id = (int) $row->league_id;
        } elseif ( null !== $league && isset( $league->id ) && is_numeric( $league->id ) ) {
            $league_id = (int) $league->id;
        }

        $league_name = null;
        if ( isset( $row->league_name ) && '' !== (string) $row->league_name ) {
            $league_name = (string) $row->league_name;
        } elseif ( isset( $row->league_title ) && '' !== (string) $row->league_title ) {
            $league_name = (string) $row->league_title;
        } elseif ( null !== $league ) {
            $league_name = self::extract_league_name_from_object( $league );
        }

        $date = isset( $row->date ) && null !== $row->date ? (string) $row->date : null;

        $match_title = '';
        if ( isset( $row->match_title ) && '' !== (string) $row->match_title ) {
            $match_title = (string) $row->match_title;
        } elseif ( isset( $row->fixture_title ) && '' !== (string) $row->fixture_title ) {
            $match_title = (string) $row->fixture_title;
        } elseif ( isset( $row->title ) && '' !== (string) $row->title ) {
            $match_title = (string) $row->title;
        }

        $link = isset( $row->link ) && '' !== (string) $row->link ? (string) $row->link : '';

        $score = '';
        if ( isset( $row->score ) && '' !== (string) $row->score ) {
            $score = self::normalize_score_string( (string) $row->score );
        } elseif ( isset( $row->home_points, $row->away_points ) && '' !== (string) $row->home_points && '' !== (string) $row->away_points ) {
            $home_str = self::format_point_value( $row->home_points );
            $away_str = self::format_point_value( $row->away_points );
            if ( '' !== $home_str && '' !== $away_str ) {
                $score = sprintf( '%s - %s', $home_str, $away_str );
            }
        }

        $confirmed_display = isset( $row->confirmed_display ) && '' !== (string) $row->confirmed_display
            ? (string) $row->confirmed_display
            : '';

        $existing_overdue_date = isset( $row->result_overdue_date ) && '' !== (string) $row->result_overdue_date
            ? (string) $row->result_overdue_date
            : null;

        $existing_overdue_time = isset( $row->overdue_time ) && null !== $row->overdue_time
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

        $home = $fixture->get_home_points();
        $away = $fixture->get_away_points();
        if ( null !== $home && null !== $away && '' !== (string) $home && '' !== (string) $away ) {
            $home_str = self::format_point_value( $home );
            $away_str = self::format_point_value( $away );
            if ( '' !== $home_str && '' !== $away_str ) {
                return sprintf( '%s - %s', $home_str, $away_str );
            }
        }

        return '';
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
            return (string) $league->get_name();
        }
        if ( isset( $league->name ) && '' !== (string) $league->name ) {
            return (string) $league->name;
        }
        if ( isset( $league->title ) && '' !== (string) $league->title ) {
            return (string) $league->title;
        }

        return null;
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
        $overdue_date = $existing_date;
        $overdue_time = $existing_time;

        if ( ( null === $overdue_date || null === $overdue_time ) && ! empty( $result_pending ) && null !== $date && '' !== trim( $date ) ) {
            $hours = (int) $result_pending;
            if ( $hours > 0 ) {
                try {
                    $date_obj    = new DateTimeImmutable( $date );
                    $overdue_obj = $date_obj->modify( "+{$hours} hours" );

                    if ( null === $overdue_date ) {
                        $overdue_date = $overdue_obj->format( 'Y-m-d H:i:s' );
                    }
                    if ( null === $overdue_time ) {
                        $now          = $reference_time ?? new DateTimeImmutable();
                        $diff_hours   = ( $now->getTimestamp() - $overdue_obj->getTimestamp() ) / 3600.0;
                        $overdue_time = max( 0.0, $diff_hours / 24.0 );
                    }
                } catch ( Throwable ) { //phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
                    // Invalid date format or calculation failure; keep as null.
                }
            }
        }

        return array( $overdue_date, $overdue_time );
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

        if ( is_int( $point ) ) {
            return (string) $point;
        }

        if ( is_float( $point ) ) {
            return Score::format_point( $point );
        }

        $str = trim( (string) $point );
        if ( '' === $str ) {
            return '';
        }

        if ( ! is_numeric( $str ) ) {
            return $str;
        }

        if ( preg_match( '/^[+-]?0(?:\.0+)?$/', $str ) ) {
            return '0';
        }

        if ( ! str_contains( $str, '.' ) ) {
            return $str;
        }

        [ $int_part, $frac_part ] = explode( '.', $str, 2 );
        $trimmed_frac             = rtrim( $frac_part, '0' );

        return '' === $trimmed_frac ? $int_part : $int_part . '.' . $trimmed_frac;
    }

    /**
     * Normalizes a score string to strip redundant decimal zeros from points while preserving tennis sets and statuses.
     *
     * @param string $score Raw score string.
     *
     * @return string Normalized score string.
     */
    public static function normalize_score_string( string $score ): string {
        $trimmed = trim( $score );
        if ( '' === $trimmed ) {
            return '';
        }

        if ( preg_match( '/^[+-]?\d+(?:\.\d+)?$/', $trimmed ) ) {
            return self::format_point_value( $trimmed );
        }

        // Match spaced point scores like "6.00 - 3.00", "4.0 - 2.0", "3.5 - 1.5", "6.00 : 3.00".
        // Also match decimal unspaced scores like "6.00-3.00" or "4.0:2.0" where at least one side has a decimal point.
        // Plain integer unspaced scores like "4-2" or "6-4" are tennis set scores and must be preserved as-is.
        if (
            preg_match( '/^(\d+(?:\.\d+)?)\s+[-:]\s+(\d+(?:\.\d+)?)$/', $trimmed, $matches )
            || preg_match( '/^(\d+\.\d+)\s*[-:]\s*(\d+(?:\.\d+)?)$/', $trimmed, $matches )
            || preg_match( '/^(\d+(?:\.\d+)?)\s*[-:]\s*(\d+\.\d+)$/', $trimmed, $matches )
        ) {
            $home = self::format_point_value( $matches[1] );
            $away = self::format_point_value( $matches[2] );
            return sprintf( '%s - %s', $home, $away );
        }

        return $score;
    }
}
