<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Validator;

use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Player_Selection_Policy;
use Racketmanager\Domain\Fixture\Player_Selection_Result;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\DTO\Result\Results_Checker_Data;
use Racketmanager\Domain\Result\Results_Checker_Factory;
use Racketmanager\Domain\DTO\Player\Validation_Context_DTO;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface;
use Racketmanager\Domain\Event\Age_Check_Result;
use Racketmanager\Domain\Event\Age_Validator;
use Racketmanager\Domain\Player\Exceptions\Registration_Not_Found_Exception;
use Racketmanager\Services\Registration_Service;
use DateTime;
use DateMalformedStringException;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use stdClass;

/**
 * Service for validating player eligibility and handling dummy player assignments.
 */
class Player_Validation_Service {
    private Registration_Service $registration_service;
    private Results_Checker_Repository_Interface $results_checker_repository;
    private Fixture_Repository_Interface $fixture_repository;
    private Player_Repository_Interface $player_repository;
    private Player_Details_Validator $player_details_validator;

    private array $players_involved         = [];
    private array $players_involved_singles = [];
    private array $players_involved_doubles = [];
    private bool $error                     = false;
    private array $err_flds                 = [];
    private array $err_msgs                 = [];

    /**
     * Initialise the service with required registration, repository, and validation dependencies.
     *
     * @param Registration_Service                 $registration_service Registration service used to manage registrations.
     * @param Results_Checker_Repository_Interface $results_checker_repository Repository used to access results checker data.
     * @param Fixture_Repository_Interface         $fixture_repository Repository used to access fixture data.
     * @param Player_Repository_Interface          $player_repository Repository used to access player data.
     * @param Player_Details_Validator             $player_details_validator Validator used to validate player details.
     *
     * @return void
     */
    public function __construct(
        Registration_Service $registration_service,
        Results_Checker_Repository_Interface $results_checker_repository,
        Fixture_Repository_Interface $fixture_repository,
        Player_Repository_Interface $player_repository,
        Player_Details_Validator $player_details_validator
    ) {
        $this->registration_service       = $registration_service;
        $this->results_checker_repository = $results_checker_repository;
        $this->fixture_repository         = $fixture_repository;
        $this->player_repository          = $player_repository;
        $this->player_details_validator   = $player_details_validator;
    }

    /**
     * Map dummy players based on match type and status.
     *
     * @param string                                              $match_type e.g., 'MD', 'WD', 'XD'.
     * @param \Racketmanager\Domain\Fixture\Fixture_Result_Status $status Typed result status.
     * @param array                                               $players Current player assignments.
     * @param array                                               $dummy_players Preloaded dummy players by team and gender.
     *
     * @return array Updated player assignments
     */
    public function apply_dummy_players( string $match_type, \Racketmanager\Domain\Fixture\Fixture_Result_Status $status, array $players, array $dummy_players ): array {
        if ( $status->is_shared() ) {
            return $this->apply_share_dummy_players( $match_type, $players, $dummy_players );
        }
        if ( $status->is_walkover() && null !== $status->side ) {
            return $this->apply_walkover_dummy_players( $status->side, $match_type, $players, $dummy_players );
        }
        return $players;
    }

    /**
     * Apply shared dummy player roster IDs to the home and away player slots for the given match type.
     *
     * @param string $match_type Match type used to determine the required player genders.
     * @param array  $players Current player assignments keyed by team and player slot.
     * @param array  $dummy_players Available dummy players keyed by team, share type, and gender.
     *
     * @return array Updated player assignments with shared dummy roster IDs applied where available.
     */
    private function apply_share_dummy_players( string $match_type, array $players, array $dummy_players ): array {
        $genders = $this->get_genders_for_match_type( $match_type );

        foreach ( [ 'home', 'away' ] as $side ) {
            $players[ $side ]['1'] = $this->dummy_id( $dummy_players[ $side ]['share'][ $genders[0] ] ?? null );
            $players[ $side ]['2'] = $this->dummy_id( $dummy_players[ $side ]['share'][ $genders[1] ] ?? null ) ?: $players[ $side ]['1'];
        }

        return $players;
    }

    /**
     * Get the registration id of a dummy player entity.
     *
     * @param object|null $dummy Dummy player (Club_Player).
     *
     * @return int Registration id, or 0 when missing.
     */
    private function dummy_id( ?object $dummy ): int {
        if ( null === $dummy ) {
            return 0;
        }
        return method_exists( $dummy, 'get_id' ) ? (int) $dummy->get_id() : 0;
    }

    /**
     * Get the expected player genders for a match type.
     *
     * @param string $match_type The match type code.
     *
     * @return array The expected genders for the match type.
     */
    private function get_genders_for_match_type( string $match_type ): array {
        return match ( $match_type ) {
            'MD', 'BD' => [ 'male', 'male' ],
            'WD', 'GD' => [ 'female', 'female' ],
            'XD' => [ 'male', 'female' ],
            default => [ 'unknown', 'unknown' ],
        };
    }

    /**
     * Apply walkover and no-player dummy roster IDs to match player slots.
     *
     * @param string $winner Winning side identifier, either home or away.
     * @param string $match_type Match type used to determine required player genders.
     * @param array  $players Current player assignments grouped by side and slot.
     * @param array  $dummy_players Dummy player records grouped by side, dummy type, and gender.
     *
     * @return array Updated player assignments with applicable dummy roster IDs.
     */
    private function apply_walkover_dummy_players( string $winner, string $match_type, array $players, array $dummy_players ): array {
        $loser   = 'home' === $winner ? 'away' : 'home';
        $genders = $this->get_genders_for_match_type( $match_type );

        // Winner gets walkover dummies if empty; never copy a real player into a missing dummy slot.
        $filled = false;
        if ( empty( $players[ $winner ]['1'] ) ) {
            $players[ $winner ]['1'] = $this->dummy_id( $dummy_players[ $winner ]['walkover'][ $genders[0] ] ?? null );
            $filled                  = true;
        }
        if ( empty( $players[ $winner ]['2'] ) ) {
            $dummy                   = $this->dummy_id( $dummy_players[ $winner ]['walkover'][ $genders[1] ] ?? null );
            $players[ $winner ]['2'] = $dummy ?: ( $filled ? $players[ $winner ]['1'] : 0 );
        }

        // Loser gets noplayer dummies.
        $players[ $loser ]['1'] = $this->dummy_id( $dummy_players[ $loser ]['noplayer'][ $genders[0] ] ?? null );
        $players[ $loser ]['2'] = $this->dummy_id( $dummy_players[ $loser ]['noplayer'][ $genders[1] ] ?? null ) ?: $players[ $loser ]['1'];

        return $players;
    }

    /**
     * Run validation checks for all rubbers in a fixture and record any checker results.
     *
     * @param Fixture $fixture Fixture being checked.
     * @param League  $league League context for fixture rules and event settings.
     * @param array   $rubbers Collection of rubbers to validate.
     * @param array   $options Optional check configuration and runtime settings.
     *
     * @return void
     */
    public function run_fixture_checks( Fixture $fixture, League $league, array $rubbers, array $options = [] ): void {
        $this->results_checker_repository->delete_by_fixture_id( (int) $fixture->get_id() );

        $check_options = $options['checks'] ?? [];
        $prev_wtns     = [];

        foreach ( $rubbers as &$rubber ) {
            $rubber_players = $this->ensure_rubber_players_loaded( $rubber );

            if ( empty( $rubber_players ) ) {
                continue;
            }

            $check_results = $this->run_rubber_player_checks( $fixture, $league, $rubber, $options );

            if ( ! empty( $league->event->competition->rules['wtn_check'] ) && ! empty( $check_options['wtn_check'] ) ) {
                $this->check_wtn_order( $fixture, $rubber, $rubber_players, $check_results['wtns'], $prev_wtns );

                foreach ( $check_results['wtns'] as $opponent => $wtn ) {
                    $prev_wtns[ $opponent ] = $wtn;
                }
            }
        }

        $this->run_result_timeout_check( $fixture, $league, $options );
    }

    /**
     * Ensure the rubber's players are loaded and return them.
     *
     * @param object|array $rubber Rubber object or array passed by reference.
     *
     * @return array Loaded rubber players.
     */
    private function ensure_rubber_players_loaded( object|array &$rubber ): array {
        if ( is_array( $rubber ) ) {
            $this->reload_rubber_array_players( $rubber );

            return $rubber['players'];
        }

        if ( empty( $rubber->players ) ) {
            $rubber->get_players();
        }

        return $rubber->players;
    }

    /**
     * Reload player entries in a rubber array as player objects.
     *
     * @param array $rubber Rubber data containing home and away player entries passed by reference.
     *
     * @return void
     */
    private function reload_rubber_array_players( array &$rubber ): void {
        foreach ( [ 'home', 'away' ] as $opponent ) {
            if ( ! isset( $rubber['players'][ $opponent ] ) ) {
                continue;
            }
            foreach ( $rubber['players'][ $opponent ] as $player_ref => $player ) {
                $rubber['players'][ $opponent ][ $player_ref ] = $this->ensure_player_object( $player );
            }
        }
    }

    /**
     * Ensure the given player value is a player registration object when an identifier is provided.
     *
     * @param mixed $player Player data, registration ID, or object containing an ID.
     *
     * @return mixed Resolved player registration object when possible, or the original player value.
     */
    private function ensure_player_object( mixed $player ): mixed {
        if ( is_numeric( $player ) ) {
            if ( (int) $player <= 0 ) {
                return null;
            }

            return $this->registration_service->get_registration( (int) $player );
        }

        if ( is_object( $player ) && ! isset( $player->wtn ) && isset( $player->id ) && (int) $player->id > 0 ) {
            return $this->registration_service->get_registration( (int) $player->id );
        }

        return $player;
    }

    /**
     * Run validation checks for the home and away players in a rubber.
     *
     * @param Fixture      $fixture Fixture containing season and match context.
     * @param League       $league League containing event and competition context.
     * @param object|array $rubber Rubber data to validate for each opponent.
     * @param array        $options Optional settings used while running player checks.
     *
     * @return array Player WTN values keyed by opponent side.
     */
    private function run_rubber_player_checks( Fixture $fixture, League $league, object|array $rubber, array $options = [] ): array {
        $player_wtns = [
            'home' => 0.0,
            'away' => 0.0,
        ];
        $opponents   = [ 'home', 'away' ];

        $competition_season = $league->event->competition->get_season_by_name( $fixture->get_season() );
        $event_season       = $league->event->get_season_by_name( $fixture->get_season() );

        foreach ( $opponents as $opponent ) {
            $player_wtns[ $opponent ] = $this->run_opponent_player_checks( $fixture, $league, $rubber, $opponent, $competition_season, $event_season, $options );
        }

        return [ 'wtns' => $player_wtns ];
    }

    /**
     * Run validation checks for all opponent players in a rubber and return their combined WTN value.
     *
     * @param Fixture      $fixture Fixture containing the teams and match details.
     * @param League       $league League associated with the fixture.
     * @param object|array $rubber Rubber data containing player entries and an identifier.
     * @param string       $opponent Opponent side to validate, either home or away.
     * @param array|null   $competition_season Competition season data, or null when unavailable.
     * @param array|null   $event_season Event season data, or null when unavailable.
     * @param array        $options Additional validation options.
     *
     * @return float Combined WTN total for all validated opponent players.
     */
    private function run_opponent_player_checks( Fixture $fixture, League $league, object|array $rubber, string $opponent, ?array $competition_season, ?array $event_season, array $options ): float {
        $team_id   = 'home' === $opponent ? (int) $fixture->get_home_team() : (int) $fixture->get_away_team();
        $players   = is_array( $rubber ) ? ( $rubber['players'][ $opponent ] ?? [] ) : ( $rubber->players[ $opponent ] ?? [] );
        $rubber_id = (int) ( is_array( $rubber ) ? ( $rubber['id'] ?? 0 ) : $rubber->get_id() );
        $wtn_sum   = 0.0;

        $context = new Validation_Context_DTO( $fixture, $league, $competition_season, $event_season, $options, $team_id, $rubber_id );

        foreach ( $players as $player ) {
            if ( $player ) {
                $wtn_sum += $this->run_single_player_checks( $player, $context );
            }
        }

        return $wtn_sum;
    }

    /**
     * Runs validation checks for a single player and returns the player's WTN value for the event type.
     *
     * @param object                 $player Player data object to validate.
     * @param Validation_Context_DTO $context Validation context containing league and event information.
     *
     * @return float Player WTN value for the applicable event type, 0.0 for system records, or 40.9 when no WTN value is available.
     */
    private function run_single_player_checks( object $player, Validation_Context_DTO $context ): float {
        if ( $this->check_system_record( $player, $context ) ) {
            return 0.0;
        }

        $this->check_locked_player( $player, $context );
        $this->check_lead_time( $player, $context );
        $this->check_age_limit( $player, $context );
        $this->check_btm_number( $player, $context );
        $this->check_match_day_play( $player, $context );

        $type = substr( $context->league->event->get_type(), 1, 1 );

        return isset( $player->wtn[ $type ] ) ? floatval( $player->wtn[ $type ] ) : 40.9;
    }

    /**
     * Checks whether the player is a system record and records an unregistered player validation result when applicable.
     *
     * @param object                 $player Player data object being checked.
     * @param Validation_Context_DTO $context Validation context containing fixture, team, rubber, and player option data.
     *
     * @return bool True when the player is a system record, false otherwise.
     */
    private function check_system_record( object $player, Validation_Context_DTO $context ): bool {
        if ( empty( $player->system_record ) ) {
            return false;
        }

        $player_options = $context->options['player'] ?? [];
        $gender         = match ( $player->gender ) {
            'M' => 'male',
            'F' => 'female',
            default => 'unknown',
        };

        if ( isset( $player_options['unregistered'][ $gender ] ) && intval( $player->id ) === intval( $player_options['unregistered'][ $gender ] ) ) {
            $error = __( 'Unregistered player', 'racketmanager' );
            $this->add_player_result_check( $context->fixture, $context->team_id, (int) $player->id, $error, $context->rubber_id );
        }

        return true;
    }

    /**
     * Creates and saves a results checker entry for a player-related fixture validation error.
     *
     * @param Fixture $fixture Fixture associated with the result check.
     * @param int     $team_id Team identifier associated with the player.
     * @param int     $player_id Player identifier associated with the validation error.
     * @param string  $error Description of the validation error.
     * @param int     $rubber_id Rubber identifier associated with the result check.
     *
     * @return void
     */
    private function add_player_result_check( Fixture $fixture, int $team_id, int $player_id, string $error, int $rubber_id ): void {
        $data  = new Results_Checker_Data(
            league_id: (int) $fixture->get_league_id(),
            match_id: (int) $fixture->get_id(),
            team_id: $team_id,
            player_id: $player_id,
            rubber_id: $rubber_id,
            description: $error
        );
        $check = Results_Checker_Factory::create_from_dto( $data );

        $this->results_checker_repository->save( $check );
    }

    /**
     * Checks whether a player is locked and records a validation error when applicable.
     *
     * @param object                 $player Player data object to check for locked status.
     * @param Validation_Context_DTO $context Validation context containing fixture, team, and rubber information.
     *
     * @return void
     */
    private function check_locked_player( object $player, Validation_Context_DTO $context ): void {
        if ( ! empty( $player->locked ) ) {
            $error = __( 'locked', 'racketmanager' );
            $this->add_player_result_check( $context->fixture, $context->team_id, (int) $player->id, $error, $context->rubber_id );
        }
    }

    /**
     * Checks whether lead time validation should run for the player and validates the configured roster lead time interval when applicable.
     *
     * @param object                 $player Player data object to validate.
     * @param Validation_Context_DTO $context Validation context containing league details and validation options.
     *
     * @return void
     */
    private function check_lead_time( object $player, Validation_Context_DTO $context ): void {
        $check_options = $context->options['checks'] ?? [];
        if ( ! $this->should_check_lead_time( $context->league, $player, $check_options ) ) {
            return;
        }
        $this->validate_lead_time_interval( $player, (int) $check_options['rosterLeadTime'], $context );
    }

    /**
     * Determines whether lead time validation should be performed for a player in the given league.
     *
     * @param League $league League containing event competition rules used to determine whether lead time checks are enabled.
     * @param object $player Player data object expected to contain an approval date for lead time validation.
     * @param array  $check_options Validation options indicating whether lead time checks and roster lead time are configured.
     *
     * @return bool True when lead time checking is enabled and required data is available, false otherwise.
     */
    private function should_check_lead_time( League $league, object $player, array $check_options ): bool {
        return ! empty( $league->event->competition->rules['leadTimecheck'] )
               && ! empty( $check_options['leadTimecheck'] )
               && isset( $check_options['rosterLeadTime'], $player->approval_date );
    }

    /**
     * Validates that a player was approved by the club at least the required number of hours before the fixture.
     *
     * @param object                 $player Player data object containing the approval date and player ID.
     * @param int                    $required_hours Minimum number of hours required between club approval and fixture date.
     * @param Validation_Context_DTO $context Validation context containing fixture, team, and rubber information.
     *
     * @return void
     */
    private function validate_lead_time_interval( object $player, int $required_hours, Validation_Context_DTO $context ): void {
        try {
            $match_date  = new DateTime( $context->fixture->get_date() );
            $roster_date = new DateTime( $player->approval_date );
            $date_diff   = $roster_date->diff( $match_date );
            $interval    = ( $date_diff->days * 24 ) + $date_diff->h;

            if ( $interval < $required_hours ) {
                // Translators: %d represents the number of hours before the fixture.
                $error = sprintf( __( 'registered with club only %d hours before fixture', 'racketmanager' ), $interval );
                $this->add_player_result_check( $context->fixture, $context->team_id, (int) $player->id, $error, $context->rubber_id );
            } elseif ( $date_diff->invert ) {
                // Translators: %d represents the number of hours after the fixture.
                $error = sprintf( __( 'registered with club %d hours after fixture', 'racketmanager' ), $interval );
                $this->add_player_result_check( $context->fixture, $context->team_id, (int) $player->id, $error, $context->rubber_id );
            }
        } catch ( DateMalformedStringException $e ) {
            $this->add_player_result_check( $context->fixture, $context->team_id, (int) $player->id, $e->getMessage(), $context->rubber_id );
        }
    }

    /**
     * Checks whether a player satisfies the configured age limit for the event and records a validation result when the age is missing or invalid.
     *
     * @param object                 $player Player data object containing age, gender, and identifier information.
     * @param Validation_Context_DTO $context Validation context containing fixture, team, league, event, season, rubber, and check option information.
     *
     * @return void
     */
    private function check_age_limit( object $player, Validation_Context_DTO $context ): void {
        $check_options = $context->options['checks'] ?? [];
        if ( ! $this->should_check_age_limit( $context->league, $check_options ) ) {
            return;
        }

        if ( empty( $player->age ) ) {
            $this->add_player_result_check( $context->fixture, $context->team_id, (int) $player->id, __( 'no age provided', 'racketmanager' ), $context->rubber_id );

            return;
        }

        $player_age = $this->calculate_effective_player_age( $player, $context->competition_season, $context->event_season );
        $age_check  = Age_Validator::check( $player_age, (int) $context->league->event->age_limit, (string) $player->gender, (int) $context->league->event->age_offset );

        if ( ! $age_check->valid ) {
            $msg = $this->format_age_check_message( $age_check );
            if ( $msg ) {
                $this->add_player_result_check( $context->fixture, $context->team_id, (int) $player->id, $msg, $context->rubber_id );
            }
        }
    }

    /**
     * Formats an age validation failure message for the supplied age check result.
     *
     * @param Age_Check_Result $result Age check result containing the failure reason, player age, and effective age limit.
     *
     * @return string|null Formatted age validation message, or null when the result reason does not require a message.
     */
    private function format_age_check_message( Age_Check_Result $result ): ?string {
        if ( Age_Validator::REASON_LESS_THAN_LIMIT === $result->reason ) {
            return sprintf(
                /* translators: 1: player age, 2: event age limit */
                __( 'player age (%1$d) less than event age limit (%2$d)', 'racketmanager' ),
                $result->player_age,
                $result->effective_limit
            );
        }

        if ( Age_Validator::REASON_GREATER_THAN_LIMIT === $result->reason ) {
            return sprintf(
                /* translators: 1: player age, 2: event age limit */
                __( 'player age (%1$d) greater than event age limit (%2$d)', 'racketmanager' ),
                $result->player_age,
                $result->effective_limit
            );
        }

        return null;
    }

    /**
     * Determines whether age limit validation should be performed for the given league.
     *
     * @param League $league League whose event and competition rules are evaluated.
     * @param array  $check_options Validation options indicating which checks are enabled.
     *
     * @return bool True when age limit validation is enabled and applicable, false otherwise.
     */
    private function should_check_age_limit( League $league, array $check_options ): bool {
        return ! empty( $league->event->competition->rules['ageLimitCheck'] )
               && ! empty( $check_options['ageLimitCheck'] )
               && ! empty( $league->event->age_limit )
               && 'open' !== $league->event->age_limit;
    }

    /**
     * Calculates the player's effective age using the season end year and year of birth when available.
     *
     * @param object     $player Player data object containing year of birth or age information.
     * @param array|null $competition_season Competition season data, including an optional date_end value.
     * @param array|null $event_season Event season data, including optional match_dates used when no competition season end date is available.
     *
     * @return int Effective player age, or 0 when no age information is available.
     */
    private function calculate_effective_player_age( object $player, ?array $competition_season, ?array $event_season ): int {
        $date_end = $competition_season['date_end'] ?? ( ! empty( $event_season['match_dates'] ) ? end( $event_season['match_dates'] ) : null );

        if ( $date_end && isset( $player->year_of_birth ) ) {
            return intval( substr( $date_end, 0, 4 ) ) - intval( $player->year_of_birth );
        }

        return (int) ( $player->age ?? 0 );
    }

    /**
     * Checks whether a player has a required LTA tennis number and records a validation error when missing.
     *
     * @param object                 $player Player data object containing registration details.
     * @param Validation_Context_DTO $context Validation context containing roster options, fixture, team, and rubber information.
     *
     * @return void
     */
    private function check_btm_number( object $player, Validation_Context_DTO $context ): void {
        $register_options = $context->options['rosters'] ?? [];
        if ( isset( $register_options['btm'] ) && empty( $player->btm ) ) {
            $error = __( 'LTA tennis number missing', 'racketmanager' );
            $this->add_player_result_check( $context->fixture, $context->team_id, (int) $player->id, $error, $context->rubber_id );
        }
    }

    /**
     * Checks whether a player has already played in another match on the same match day and records a validation error when found.
     *
     * @param object                 $player Player data object containing registration and player identifiers.
     * @param Validation_Context_DTO $context Validation context containing fixture, league, team, and rubber information.
     *
     * @return void
     */
    private function check_match_day_play( object $player, Validation_Context_DTO $context ): void {
        if ( ! $context->fixture->get_match_day() ) {
            return;
        }

        $count = $this->fixture_repository->count_player_matches_on_same_day(
            $context->fixture->get_season(),
            (int) $context->fixture->get_match_day(),
            (int) $context->league->get_id(),
            (int) $player->registration_id
        );

        if ( $count > 0 ) {
            $error = __( 'played in another match on the same match day', 'racketmanager' );
            $this->add_player_result_check( $context->fixture, $context->team_id, (int) $player->id, $error, $context->rubber_id );
        }
    }

    /**
     * Checks whether player WTN values preserve the required order compared with the previous rubber.
     *
     * @param Fixture      $fixture Fixture being validated.
     * @param object|array $rubber Rubber data object or array containing the rubber number.
     * @param array        $rubber_players Players assigned to the current rubber.
     * @param array        $wtns Current rubber WTN values keyed by opponent.
     * @param array        $prev_wtns Previous rubber WTN values keyed by opponent.
     *
     * @return void
     */
    private function check_wtn_order( Fixture $fixture, object|array $rubber, array $rubber_players, array $wtns, array $prev_wtns ): void {
        if ( empty( $prev_wtns ) ) {
            return;
        }

        $rubber_number = is_array( $rubber ) ? ( $rubber['rubber_number'] ?? 0 ) : $rubber->get_rubber_number();

        foreach ( $wtns as $opponent => $wtn ) {
            if ( isset( $prev_wtns[ $opponent ] ) && $wtn < $prev_wtns[ $opponent ] ) {
                $this->add_wtn_order_violations( $fixture, $opponent, $rubber, $rubber_players, $rubber_number, $wtn, $prev_wtns[ $opponent ] );
            }
        }
    }

    /**
     * Adds player result check violations when a rubber's WTN is out of order compared with the previous rubber.
     *
     * @param Fixture      $fixture Fixture containing the teams and match details.
     * @param string       $opponent Opponent side being checked, either home or away.
     * @param object|array $rubber Rubber data used to determine the rubber identifier.
     * @param array        $rubber_players Players grouped by opponent side for the rubber.
     * @param int          $rubber_number Rubber number where the ordering violation was detected.
     * @param float        $wtn WTN value for the current rubber.
     * @param float        $prev_wtn WTN value from the previous rubber.
     *
     * @return void
     */
    private function add_wtn_order_violations( Fixture $fixture, string $opponent, object|array $rubber, array $rubber_players, int $rubber_number, float $wtn, float $prev_wtn ): void {
        $team_id = 'home' === $opponent ? $fixture->get_home_team() : $fixture->get_away_team();
        $message = sprintf(
            // Translators: %1$d represents the rubber number, %2$.1f represents the WTN value for the current rubber, and %3$.1f represents the WTN value from the previous rubber.
            __( 'Players out of order. Rubber %1$d has wtn %2$.1f - previous rubber has wtn %3$.1f', 'racketmanager' ),
            $rubber_number,
            $wtn,
            $prev_wtn
        );

        $players = $rubber_players[ $opponent ] ?? [];
        foreach ( $players as $player ) {
            if ( $player ) {
                $rubber_id = is_array( $rubber ) ? ( $rubber['id'] ?? 0 ) : $rubber->get_id();
                $this->add_player_result_check( $fixture, (int) $team_id, (int) $player->id, $message, (int) $rubber_id );
            }
        }
    }

    /**
     * Checks whether a fixture result was entered within the configured result timeout period.
     *
     * @param Fixture $fixture Fixture whose result entry date should be validated.
     * @param League  $league League containing competition rules used to determine result timeout requirements.
     * @param array   $options Optional settings used when calculating the applicable result timeout.
     *
     * @return void
     */
    private function run_result_timeout_check( Fixture $fixture, League $league, array $options = [] ): void {
        if ( empty( $league->event->competition->rules['resultTimeout'] ) ) {
            return;
        }

        $result_timeout = $this->get_result_timeout( $league, $options );

        if ( $result_timeout && $fixture->get_date_result_entered() ) {
            $this->validate_result_timeout( $fixture, $result_timeout );
        }
    }

    /**
     * Retrieves the configured result timeout for the league competition type.
     *
     * @param League $league League instance containing the event competition type.
     * @param array  $options Options grouped by competition type, optionally containing a result timeout.
     *
     * @return int|null Result timeout as an integer, or null when no timeout is configured.
     */
    private function get_result_timeout( League $league, array $options ): ?int {
        $type_key            = $league->event->competition->get_type();
        $competition_options = $options[ $type_key ] ?? [];
        $timeout             = $competition_options['resultTimeout'] ?? null;

        return null !== $timeout ? (int) $timeout : null;
    }

    /**
     * Validates whether a fixture result was entered after the configured timeout period and records a check failure when exceeded.
     *
     * @param Fixture $fixture Fixture whose result entry date and match date are validated.
     * @param int     $result_timeout_hours Maximum allowed number of hours after the match date for entering the result.
     *
     * @return void
     */
    private function validate_result_timeout( Fixture $fixture, int $result_timeout_hours ): void {
        try {
            $date_entered = new DateTime( $fixture->get_date_result_entered() );
            $match_date   = new DateTime( $fixture->get_date() );
            $diff         = $date_entered->diff( $match_date );

            if ( $diff->invert ) {
                $minutes = ( $diff->days * 24 * 60 ) + ( $diff->h * 60 ) + $diff->i;
                if ( $minutes > ( $result_timeout_hours * 60 ) ) {
                    $hours = $minutes / 60;
                    // Translators: %d represents the number of hours after the match.
                    $reason = sprintf( __( 'Result entered %d hours after match', 'racketmanager' ), $hours );
                    $this->add_match_result_check( $fixture, (int) $fixture->get_home_team(), $reason );
                }
            }
        } catch ( DateMalformedStringException $e ) {
            $this->add_match_result_check( $fixture, (int) $fixture->get_home_team(), $e->getMessage() );
        }
    }

    /**
     * Adds a match result check for the specified fixture and team.
     *
     * @param Fixture $fixture Fixture associated with the match result check.
     * @param int     $team_id Team identifier associated with the check.
     * @param string  $error Description of the result check issue.
     *
     * @return void
     */
    private function add_match_result_check( Fixture $fixture, int $team_id, string $error ): void {
        $data  = new Results_Checker_Data(
            league_id: (int) $fixture->get_league_id(),
            match_id: (int) $fixture->get_id(),
            team_id: $team_id,
            description: $error
        );
        $check = Results_Checker_Factory::create_from_dto( $data );

        $this->results_checker_repository->save( $check );
    }

    /**
     * Validates player details from the provided request data.
     *
     * @param array|null $request Optional request data containing player details to validate.
     *
     * @return stdClass Validated player data.
     *
     * @throws Validation_Failed_Exception When validation fails.
     */
    public function validate_player( ?array $request = null ): stdClass {
        return $this->player_details_validator->validate_player( $request );
    }

    /**
     * Validates player details using the configured player details validator.
     *
     * @param array|null $input Optional player details input data to validate.
     *
     * @return array Validation result returned by the player details validator.
     */
    public function validate_player_details( ?array $input = null ): array {
        return $this->player_details_validator->validate_player_details( $input );
    }

    /**
     * Builds player details and the associated validator from the provided input.
     *
     * @param array|null $input Optional input data used to build the player details and validator.
     *
     * @return array Built player details and validator data.
     */
    public function build_player_and_validator( ?array $input = null ): array {
        return $this->player_details_validator->build_player_and_validator( $input );
    }

    /**
     * Resets players involved tracking across rubbers in a fixture.
     *
     * @return void
     */
    public function reset_players_involved(): void {
        $this->players_involved         = [];
        $this->players_involved_singles = [];
        $this->players_involved_doubles = [];
        $this->clear_errors();
    }

    /**
     * Clears error tracking state.
     *
     * @return void
     */
    public function clear_errors(): void {
        $this->error    = false;
        $this->err_flds = [];
        $this->err_msgs = [];
    }

    /**
     * Check whether player validation has errors.
     *
     * @return bool
     */
    public function get_error(): bool {
        return $this->error;
    }

    /**
     * Get error fields.
     *
     * @return array
     */
    public function get_err_flds(): array {
        return $this->err_flds;
    }

    /**
     * Get error messages.
     *
     * @return array
     */
    public function get_err_msgs(): array {
        return $this->err_msgs;
    }

    /**
     * Validates players involved in a rubber / match.
     *
     * @param array       $players Value.
     * @param array       $player_numbers Value.
     * @param int|string  $rubber Value.
     * @param bool        $playoff Value.
     * @param bool        $reverse_rubber Value.
     * @param string|null $type Value.
     * @param string|null $event_type Value.
     *
     * @param bool        $skip_empty_slots Exempt empty slots from the not-selected error.
     * @return self
     */
    public function validate_players_involved( array $players, array $player_numbers, int|string $rubber, bool $playoff, bool $reverse_rubber, ?string $type = null, ?string $event_type = null, bool $skip_empty_slots = false ): self {
        $is_singles_doubles_setup = ( ! empty( $event_type ) && 'T' === substr( $event_type, 1, 1 ) );

        $opponents = [ 'home', 'away' ];
        foreach ( $opponents as $opponent ) {
            $team_players = [];
            if ( isset( $players[ $rubber ][ $opponent ] ) && is_array( $players[ $rubber ][ $opponent ] ) ) {
                $team_players = $players[ $rubber ][ $opponent ];
            } elseif ( isset( $players[ $opponent ] ) && is_array( $players[ $opponent ] ) ) {
                $team_players = $players[ $opponent ];
            }
            $this->validate_team_players( $team_players, $player_numbers, $rubber, $opponent, $playoff, $reverse_rubber, $type, $is_singles_doubles_setup, $skip_empty_slots );
        }
        return $this;
    }

    /**
     * Validate the players in a team slot.
     *
     * @param array       $team_players Team players.
     * @param array       $player_numbers Player numbers.
     * @param int|string  $rubber Rubber.
     * @param string      $opponent Opponent.
     * @param bool        $playoff Playoff.
     * @param bool        $reverse_rubber Reverse rubber.
     * @param string|null $type Type.
     * @param bool        $is_singles_doubles_setup Singles/doubles setup.
     * @param bool        $skip_empty_slots Exempt empty slots from the not-selected error.
     * @return void
     */
    private function validate_team_players( array $team_players, array $player_numbers, int|string $rubber, string $opponent, bool $playoff, bool $reverse_rubber, ?string $type = null, bool $is_singles_doubles_setup = false, bool $skip_empty_slots = false ): void {
        foreach ( $player_numbers as $player_number ) {
            $player_ref = $team_players[ $player_number ] ?? '';
            if ( $skip_empty_slots && empty( $player_ref ) ) {
                continue;
            }
            if ( ! Player_Selection_Policy::is_valid_player_ref( $player_ref ) ) {
                $this->add_player_error( Player_Selection_Result::REASON_NOT_SELECTED, (int) $rubber, $opponent, $player_number );
                continue;
            }

            try {
                $club_player = $this->registration_service->get_registration( (int) $player_ref );
                if ( ! ( $club_player->system_record ?? false ) ) {
                    $this->validate_player_eligibility( $player_ref, $rubber, $opponent, $player_number, $playoff, $reverse_rubber, $type, $is_singles_doubles_setup );
                }
            } catch ( Registration_Not_Found_Exception ) {
                $this->add_player_error( Player_Selection_Result::REASON_NOT_SELECTED, (int) $rubber, $opponent, $player_number );
            }
        }
    }

    /**
     * Validate player eligibility.
     *
     * @param int|string  $player_ref Player ref.
     * @param int|string  $rubber Rubber.
     * @param string      $opponent Opponent.
     * @param int         $player_number Player number.
     * @param bool        $playoff Playoff.
     * @param bool        $reverse_rubber Reverse rubber.
     * @param string|null $type Type.
     * @param bool        $is_singles_doubles_setup Singles/doubles setup.
     * @return void
     */
    private function validate_player_eligibility( int|string $player_ref, int|string $rubber, string $opponent, int $player_number, bool $playoff, bool $reverse_rubber, ?string $type = null, bool $is_singles_doubles_setup = false ): void {
        if ( $is_singles_doubles_setup && ! empty( $type ) ) {
            if ( str_ends_with( $type, 'S' ) ) {
                $player_found = in_array( $player_ref, $this->players_involved_singles, true );
            } elseif ( str_ends_with( $type, 'D' ) ) {
                $player_found = in_array( $player_ref, $this->players_involved_doubles, true );
            } else {
                $player_found = in_array( $player_ref, $this->players_involved, true );
            }
        } else {
            $player_found = in_array( $player_ref, $this->players_involved, true );
        }

        $result = Player_Selection_Policy::check_eligibility( $player_found, $playoff, $reverse_rubber );
        if ( ! $result->is_valid() ) {
            $this->add_player_error( $result->get_error_reason(), (int) $rubber, $opponent, $player_number );
            return;
        }

        if ( ! $player_found ) {
            $this->players_involved[] = $player_ref;
            if ( $is_singles_doubles_setup && ! empty( $type ) ) {
                if ( str_ends_with( $type, 'S' ) ) {
                    $this->players_involved_singles[] = $player_ref;
                } elseif ( str_ends_with( $type, 'D' ) ) {
                    $this->players_involved_doubles[] = $player_ref;
                }
            }
        }
    }

    /**
     * Record a player error.
     *
     * @param string $message Message.
     * @param int    $rubber Rubber.
     * @param string $opponent Opponent.
     * @param int    $player_number Player number.
     * @return void
     */
    private function add_player_error( string $message, int $rubber, string $opponent, int $player_number ): void {
        $this->error      = true;
        $this->err_flds[] = 'players_' . $rubber . '_' . $opponent . '_' . $player_number;
        $this->err_msgs[] = __( $message, 'racketmanager' ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- Message is a translatable constant.
    }
}
