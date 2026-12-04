<?php
declare( strict_types=1 );
/**
 * Tournament_Request_DTO API: Tournament_Request_DTO class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Infrastructure/Wordpress/Request
 */

namespace Racketmanager\Infrastructure\Wordpress\Request\Tournament;

use Racketmanager\Domain\DTO\Tournament\Tournament_Update_DTO;
use stdClass;

/**
 * Class to implement the Tournament Request Data Transfer Object
 */
readonly class Tournament_Request_DTO {
    public ?int $id;
    public ?int $competition_id;
    public ?string $season;
    public ?string $name;
    public ?int $venue;
    public ?string $date_open;
    public ?string $date_closing;
    public ?string $date_withdrawal;
    public ?string $date_start;
    public ?string $date_end;
    public ?string $start_time;
    public ?string $competition_code;
    public ?string $grade;
    public ?int $num_entries;
    public ?array $entry_events;
    public stdClass $fees;

    /**
     * Tournament_Request_DTO constructor.
     *
     * @param array $data Request payload containing tournament and fee fields.
     */
    public function __construct( array $data ) {
        $this->id               = isset( $data['tournament_id'] ) ? absint( $data['tournament_id'] ) : null;
        $this->name             = isset( $data['tournamentName'] ) ? sanitize_text_field( wp_unslash( $data['tournamentName'] ) ) : null;
        $this->competition_id   = isset( $data['competition_id'] ) ? absint( $data['competition_id'] ) : null;
        $this->season           = isset( $data['season'] ) ? sanitize_text_field( wp_unslash( $data['season'] ) ) : null;
        $this->venue            = isset( $data['venue'] ) ? absint( $data['venue'] ) : null;
        $this->date_open        = isset( $data['dateOpen'] ) ? sanitize_text_field( wp_unslash( $data['dateOpen'] ) ) : null;
        $this->date_closing     = isset( $data['dateClose'] ) ? sanitize_text_field( wp_unslash( $data['dateClose'] ) ) : null;
        $this->date_withdrawal  = isset( $data['dateWithdraw'] ) ? sanitize_text_field( wp_unslash( $data['dateWithdraw'] ) ) : null;
        $this->date_start       = isset( $data['dateStart'] ) ? sanitize_text_field( wp_unslash( $data['dateStart'] ) ) : null;
        $this->date_end         = isset( $data['dateEnd'] ) ? sanitize_text_field( wp_unslash( $data['dateEnd'] ) ) : null;
        $this->start_time       = isset( $data['start_time'] ) ? sanitize_text_field( wp_unslash( $data['start_time'] ) ) : null;
        $this->competition_code = isset( $data['competition_code'] ) ? sanitize_text_field( wp_unslash( $data['competition_code'] ) ) : null;
        $this->grade            = isset( $data['grade'] ) ? sanitize_text_field( wp_unslash( $data['grade'] ) ) : null;
        $this->num_entries      = isset( $data['num_entries'] ) ? intval( $data['num_entries'] ) : null;
        $this->entry_events     = $this->get_entry_events_data( $data );
        $this->fees             = $this->get_fees_data( $data );
    }

    /**
     * Parse submitted entry event allowlist.
     *
     * Returns null when the fieldset was not submitted (absent), or an array of unique integer IDs
     * (empty array if the fieldset was submitted with no events selected).
     *
     * @param array $data Request data containing the marker and submitted event IDs.
     *
     * @return array|null
     */
    private function get_entry_events_data( array $data ): ?array {
        if ( ! isset( $data['tournament_entry_events_set'] ) ) {
            return null;
        }

        if ( isset( $data['tournament_entry_events'] ) && is_array( $data['tournament_entry_events'] ) ) {
            $raw_events = wp_unslash( $data['tournament_entry_events'] );

            return array_values(
                array_unique(
                    array_map(
                        static function ( mixed $event_id ): int {
                            if ( is_int( $event_id ) && $event_id >= 0 ) {
                                return $event_id;
                            }

                            if ( is_string( $event_id ) && ctype_digit( $event_id ) ) {
                                return (int) $event_id;
                            }

                            return 0;
                        },
                        $raw_events
                    )
                )
            );
        }

        if ( array_key_exists( 'tournament_entry_events', $data ) ) {
            return array( 0 );
        }

        return array();
    }

    /**
     * Pure domain view of the sanitised attributes for Tournament::update_from_request().
     *
     * @return Tournament_Update_DTO
     */
    public function to_update_dto(): Tournament_Update_DTO {
        return new Tournament_Update_DTO(
            name: $this->name,
            competition_id: $this->competition_id,
            season: $this->season,
            venue: $this->venue,
            date_open: $this->date_open,
            date_closing: $this->date_closing,
            date_withdrawal: $this->date_withdrawal,
            date_start: $this->date_start,
            date_end: $this->date_end,
            competition_code: $this->competition_code,
            grade: $this->grade,
            num_entries: $this->num_entries,
            entry_events: $this->entry_events
        );
    }

    /**
     * Get fees data from input
     *
     * @param array $data
     *
     * @return stdClass
     */
    private function get_fees_data( array $data ): stdClass {
        $fees              = new stdClass();
        $fees->competition = isset( $data['feeCompetition'] ) ? floatval( $data['feeCompetition'] ) : null;
        $fees->event       = isset( $data['feeEvent'] ) ? floatval( $data['feeEvent'] ) : null;
        $fees->id          = isset( $data['feeId'] ) ? intval( $data['feeId'] ) : null;
        return $fees;
    }

}
