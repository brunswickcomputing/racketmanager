<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Fixture;

use Racketmanager\Domain\Fixture\Player_Cap_Update_Policy;
use Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Fixture_Update_Authorizer_Interface;
use Racketmanager\Domain\Fixture\Result_Entry_Permission;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Services\Registration_Service;
use stdClass;

/**
 * Service to handle fixture update permissions.
 */
class Fixture_Permission_Service implements Fixture_Update_Authorizer_Interface, Fixture_Permission_Service_Interface {

    /**
     *   Construct.
     *
     * @param Fixture_Repository_Interface $fixture_repository Parameter value.
     * @param League_Repository_Interface  $league_repository Parameter value.
     * @param Team_Repository_Interface    $team_repository Parameter value.
     * @param Club_Repository_Interface    $club_repository Parameter value.
     * @param Registration_Service         $registration_service Parameter value.
     * @param array                        $options Parameter value.
     */
    public function __construct(
        private readonly Fixture_Repository_Interface $fixture_repository,
        private readonly League_Repository_Interface $league_repository,
        private readonly Team_Repository_Interface $team_repository,
        private readonly Club_Repository_Interface $club_repository,
        private readonly Registration_Service $registration_service,
        private readonly array $options = []
    ) {
    }

    /**
     * Check whether match update allowed
     *
     * @param int|Fixture $fixture_id parameter value.
     *
     * @return object
     */
    public function is_update_allowed( int|Fixture $fixture_id ): object {
        $fixture = $this->get_fixture_entity( $fixture_id );
        if ( ! $fixture ) {
            return $this->build_permission_response( false, '', '', 'notFixtureFound' );
        }

        $context = $this->prepare_permission_context( $fixture );

        return $this->validate_and_evaluate_permissions( $fixture, $context );
    }

    /**
     * Get fixture entity from ID or instance.
     *
     * @param int|Fixture|null $fixture_id Parameter value.
     */
    private function get_fixture_entity( int|Fixture|null $fixture_id ): ?Fixture {
        if ( $fixture_id instanceof Fixture ) {
            return $fixture_id;
        }

        return $this->fixture_repository->find_by_id( (int) $fixture_id );
    }

    /**
     * Validate prerequisites and evaluate permissions.
     *
     * @param Fixture $fixture Parameter value.
     * @param object  $context Parameter value.
     */
    private function validate_and_evaluate_permissions( Fixture $fixture, object $context ): object {
        if ( ! is_user_logged_in() || ! get_current_user_id() ) {
            return $this->build_permission_response( false, '', '', 'notLoggedIn' );
        }

        if ( ! $context->league ) {
            return $this->build_permission_response( false, '', '', 'notLeagueSet' );
        }

        return $this->evaluate_permissions( $fixture, $context );
    }

    /**
     * Build a standard permission response object.
     *
     * @param bool   $can_update Parameter value.
     * @param string $type Parameter value.
     * @param string $team Parameter value.
     * @param string $message Parameter value.
     * @param bool   $approval Parameter value.
     * @param bool   $update Parameter value.
     */
    private function build_permission_response( bool $can_update, string $type = '', string $team = '', string $message = '', bool $approval = false, bool $update = false ): object {
        return (object) [
            'user_can_update'     => $can_update,
            'user_type'           => $type,
            'user_team'           => $team,
            'message'             => $message,
            'match_approval_mode' => $approval,
            'match_update'        => $update,
        ];
    }

    /**
     * Prepare context for permission evaluation.
     *
     * @param Fixture $fixture Parameter value.
     */
    private function prepare_permission_context( Fixture $fixture ): object {
        $home_team = $this->team_repository->find_by_id( (int) $fixture->get_home_team() );
        $away_team = $this->team_repository->find_by_id( (int) $fixture->get_away_team() );
        $league    = $this->league_repository->find_by_id( $fixture->get_league_id() );

        return (object) [
            'home_team' => $home_team,
            'away_team' => $away_team,
            'league'    => $league,
            'userid'    => $this->get_current_user_id(),
        ];
    }

    /**
     * Main permission evaluation logic.
     *
     * @param Fixture $fixture Parameter value.
     * @param object  $context Parameter value.
     */
    private function evaluate_permissions( Fixture $fixture, object $context ): object {
        if ( $this->current_user_can( 'manage_racketmanager' ) ) {
            return $this->build_permission_response( true, 'admin', '', '', false, 'P' === $fixture->get_confirmed() );
        }

        if ( empty( $context->home_team ) || empty( $context->away_team ) || empty( $context->home_team->get_club_id() ) || empty( $context->away_team->get_club_id() ) ) {
            return $this->build_permission_response( false, '', '', 'notTeamSet' );
        }

        return $this->evaluate_non_admin_permissions( $fixture, $context );
    }

    /**
     * Wrapper for current_user_can to allow mocking.
     *
     * @param string $capability Parameter value.
     */
    protected function current_user_can( string $capability ): bool {
        return current_user_can( $capability );
    }

    /**
     * Wrapper for get_current_user_id to allow mocking.
     */
    protected function get_current_user_id(): int {
        return get_current_user_id();
    }

    /**
     * Evaluate permissions for non-admin users.
     *
     * @param Fixture $fixture Parameter value.
     * @param object  $context Parameter value.
     */
    private function evaluate_non_admin_permissions( Fixture $fixture, object $context ): object {
        $user_role = $this->identify_user_role( $fixture, $context );
        if ( ! $user_role->type ) {
            $comp_type  = $context->league->get_competition_type();
            $options    = $this->get_options();
            $capability = $options[ $comp_type ]['matchCapability'] ?? 'none';
            $entry      = $options[ $comp_type ]['resultEntry'] ?? 'home';

            if ( 'player' === $capability ) {
                return $this->evaluate_regular_player_permissions( $fixture, $context, $entry );
            }

            return $this->build_permission_response( false, '', '', 'notCaptain' );
        }

        return $this->evaluate_role_permissions( $fixture, $context, $user_role );
    }

    /**
     * Identify the user's role in the context of the fixture.
     *
     * @param Fixture $fixture Parameter value.
     * @param object  $context Parameter value.
     */
    private function identify_user_role( Fixture $fixture, object $context ): object {
        $sec_role = $this->identify_secretary_role( $context );
        if ( $sec_role->type ) {
            return $sec_role;
        }

        return $this->identify_captain_role( $fixture, $context );
    }

    /**
     * Identify if the user is a match secretary for either club.
     *
     * @param object $context Parameter value.
     */
    private function identify_secretary_role( object $context ): object {
        $home_club = $this->club_repository->find_by_id( $context->home_team->get_club_id() );
        $away_club = $this->club_repository->find_by_id( $context->away_team->get_club_id() );

        if ( isset( $home_club->match_secretary->id ) && intval( $home_club->match_secretary->id ) === $context->userid ) {
            return (object) [
                'type' => 'matchsecretary',
                'team' => 'home',
            ];
        }

        if ( isset( $away_club->match_secretary->id ) && intval( $away_club->match_secretary->id ) === $context->userid ) {
            return (object) [
                'type' => 'matchsecretary',
                'team' => 'away',
            ];
        }

        return (object) [
            'type' => '',
            'team' => '',
        ];
    }

    /**
     * Identify if the user is a captain for either team.
     *
     * @param Fixture $fixture Parameter value.
     * @param object  $context Parameter value.
     */
    private function identify_captain_role( Fixture $fixture, object $context ): object {
        $current_user_id = $this->get_current_user_id();

        if ( $fixture->get_home_approver() && intval( $fixture->get_home_approver() ) === $current_user_id ) {
            return (object) [
                'type' => 'captain',
                'team' => 'home',
            ];
        }

        if ( $fixture->get_away_approver() && intval( $fixture->get_away_approver() ) === $current_user_id ) {
            return (object) [
                'type' => 'captain',
                'team' => 'away',
            ];
        }

        // Check if the user is a captain of either team in the team repository.
        if ( ! empty( $context->home_team ) && $this->team_repository->find_captain( (int) $context->home_team->get_club_id(), $current_user_id ) ) {
            return (object) [
                'type' => 'captain',
                'team' => 'home',
            ];
        }

        if ( ! empty( $context->away_team ) && $this->team_repository->find_captain( (int) $context->away_team->get_club_id(), $current_user_id ) ) {
            return (object) [
                'type' => 'captain',
                'team' => 'away',
            ];
        }

        return (object) [
            'type' => '',
            'team' => '',
        ];
    }

    /**
     * Evaluate permissions based on identified role and competition settings.
     *
     * @param Fixture $fixture Parameter value.
     * @param object  $context Parameter value.
     * @param object  $user_role Parameter value.
     */
    private function evaluate_role_permissions( Fixture $fixture, object $context, object $user_role ): object {
        $comp_type  = $context->league->get_competition_type();
        $options    = $this->get_options();
        $capability = $options[ $comp_type ]['matchCapability'] ?? 'none';
        $entry      = $options[ $comp_type ]['resultEntry'] ?? 'home';

        return $this->dispatch_role_evaluation( $fixture, $context, $user_role, $capability, $entry );
    }

    /**
     * Wrapper for options to allow mocking.
     */
    protected function get_options(): array {
        return $this->options;
    }

    /**
     * Dispatch permission evaluation based on capability setting.
     *
     * @param Fixture $fixture Parameter value.
     * @param object  $context Parameter value.
     * @param object  $user_role Parameter value.
     * @param string  $capability Parameter value.
     * @param string  $entry Parameter value.
     */
    private function dispatch_role_evaluation( Fixture $fixture, object $context, object $user_role, string $capability, string $entry ): object {
        if ( 'none' === $capability ) {
            return $this->build_permission_response( false, $user_role->type, $user_role->team, 'noMatchCapability' );
        }

        if ( 'captain' === $capability ) {
            return $this->evaluate_captain_permissions( $fixture, $user_role, $entry );
        }

        return $this->evaluate_player_capability_role_permissions( $fixture, $context, $user_role, $capability, $entry );
    }

    /**
     * Evaluate role permissions when capability is 'player' or other.
     *
     * @param Fixture $fixture Parameter value.
     * @param object  $context Parameter value.
     * @param object  $user_role Parameter value.
     * @param string  $capability Parameter value.
     * @param string  $entry Parameter value.
     */
    private function evaluate_player_capability_role_permissions( Fixture $fixture, object $context, object $user_role, string $capability, string $entry ): object {
        if ( 'player' === $capability ) {
            return $this->evaluate_player_capability_permissions( $fixture, $context, $user_role, $entry );
        }

        return $this->build_permission_response( false, $user_role->type, $user_role->team );
    }

    /**
     * Evaluate permissions for 'captain' match capability.
     *
     * @param Fixture $fixture Parameter value.
     * @param object  $user_role Parameter value.
     * @param string  $entry Parameter value.
     */
    private function evaluate_captain_permissions( Fixture $fixture, object $user_role, string $entry ): object {
        if ( 'home' === $user_role->team ) {
            $can_update = 'P' === $fixture->get_confirmed() && empty( $fixture->get_winner_id() );
            $message    = ! $can_update ? 'matchAlreadyConfirmed' : '';
            return $this->build_permission_response( $can_update, $user_role->type, 'home', $message, false, $can_update );
        }

        return $this->evaluate_away_captain_permissions( $fixture, $user_role, $entry );
    }

    /**
     * Evaluate permissions for away captain.
     *
     * @param Fixture $fixture Parameter value.
     * @param object  $user_role Parameter value.
     * @param string  $entry Parameter value.
     */
    private function evaluate_away_captain_permissions( Fixture $fixture, object $user_role, string $entry ): object {
        if ( 'away' === $user_role->team ) {
            return $this->evaluate_away_captain_entry_permissions( $fixture, $user_role, $entry );
        }

        return $this->build_permission_response( false, $user_role->type, $user_role->team );
    }

    /**
     * Evaluate entry-specific permissions for away captain.
     *
     * @param Fixture $fixture Parameter value.
     * @param object  $user_role Parameter value.
     * @param string  $entry Parameter value.
     */
    private function evaluate_away_captain_entry_permissions( Fixture $fixture, object $user_role, string $entry ): object {
        if ( 'home' === $entry ) {
            $can_update = 'P' === $fixture->get_confirmed() && empty( $fixture->get_winner_id() );
            $message    = ! $can_update ? 'notHomeCaptain' : '';
            return $this->build_permission_response( $can_update, $user_role->type, 'away', $message, $can_update );
        }
        if ( 'either' === $entry ) {
            $can_update = 'P' === $fixture->get_confirmed() || empty( $fixture->get_winner_id() );
            $message    = ! $can_update ? 'matchAlreadyConfirmed' : '';
            return $this->build_permission_response( $can_update, $user_role->type, 'away', $message );
        }
        return $this->build_permission_response( false, $user_role->type, $user_role->team );
    }

    /**
     * Evaluate permissions when 'player' match capability is active.
     *
     * @param Fixture $fixture Parameter value.
     * @param object  $context Parameter value.
     * @param object  $user_role Parameter value.
     * @param string  $entry Parameter value.
     */
    private function evaluate_player_capability_permissions( Fixture $fixture, object $context, object $user_role, string $entry ): object {
        // If the user is captain/secretary, they have broad permissions under 'player' capability.
        if ( 'either' === $entry || 'home' === $user_role->team || ( 'away' === $user_role->team && 'home' === $entry ) ) {
            if ( 'P' === $fixture->get_confirmed() ) {
                $update = $this->determine_player_cap_update_mode( $fixture, $user_role->team );
                return $this->build_permission_response( true, $user_role->type, $user_role->team, '', 'approval' === $update, 'update' === $update );
            }
            if ( empty( $fixture->get_winner_id() ) ) {
                return $this->build_permission_response( true, $user_role->type, $user_role->team );
            }
        }

        // Check if the user is a regular player.
        return $this->evaluate_regular_player_permissions( $fixture, $context, $entry );
    }

    /**
     * Determine update mode (update vs approval) for player capability.
     *
     * @param Fixture $fixture Parameter value.
     * @param string  $user_team Parameter value.
     */
    private function determine_player_cap_update_mode( Fixture $fixture, string $user_team ): string {
        return Player_Cap_Update_Policy::mode( $user_team, $fixture->get_home_approver(), $fixture->get_away_approver() );
    }

    /**
     * Evaluate permissions for a regular player (not captain/secretary).
     *
     * @param Fixture $fixture Parameter value.
     * @param object  $context Parameter value.
     * @param string  $entry Parameter value.
     */
    private function evaluate_regular_player_permissions( Fixture $fixture, object $context, string $entry ): object {
        $player_team = $this->identify_player_team( $context );
        if ( ! $player_team ) {
            return $this->build_permission_response( false, '', '', 'notTeamPlayer' );
        }

        return $this->dispatch_regular_player_permissions( $fixture, $context, $entry, $player_team );
    }

    /**
     * Dispatch regular player permission evaluation based on the entry rule.
     *
     * @param Fixture $fixture Parameter value.
     * @param object  $context Parameter value.
     * @param string  $entry Parameter value.
     * @param string  $player_team Parameter value.
     */
    private function dispatch_regular_player_permissions( Fixture $fixture, object $context, string $entry, string $player_team ): object {
        if ( 'home' === $entry ) {
            return $this->evaluate_player_home_entry_permissions( $fixture, $player_team );
        }

        if ( 'either' === $entry ) {
            return $this->evaluate_player_either_entry_permissions( $fixture, $context->userid, $player_team );
        }

        return $this->build_permission_response( false, 'player', $player_team );
    }

    /**
     * Identify which team(s) the current user plays for.
     *
     * @param object $context Parameter value.
     */
    private function identify_player_team( object $context ): string {
        $home_player = $this->registration_service->is_player_active_in_club( $context->home_team->get_club_id(), $context->userid );
        $away_player = $this->registration_service->is_player_active_in_club( $context->away_team->get_club_id(), $context->userid );

        return $this->derive_player_team_ref( $home_player, $away_player );
    }

    /**
     * Derive team reference from player activity status.
     *
     * @param bool $home_player Parameter value.
     * @param bool $away_player Parameter value.
     */
    private function derive_player_team_ref( bool $home_player, bool $away_player ): string {
        if ( $home_player && $away_player ) {
            return 'both';
        }

        if ( $home_player ) {
            return 'home';
        }

        return $away_player ? 'away' : '';
    }

    /**
     * Evaluate player permissions for 'home' entry rule.
     *
     * @param Fixture $fixture Parameter value.
     * @param string  $player_team Parameter value.
     */
    private function evaluate_player_home_entry_permissions( Fixture $fixture, string $player_team ): object {
        if ( empty( $fixture->get_winner_id() ) ) {
            $can = 'home' === $player_team || 'both' === $player_team;
            return $this->build_permission_response( $can, 'player', $player_team );
        }

        if ( 'P' === $fixture->get_confirmed() ) {
            $can = 'away' === $player_team || 'both' === $player_team;
            return $this->build_permission_response( $can, 'player', $player_team, '', $can );
        }

        return $this->build_permission_response( false, 'player', $player_team );
    }

    /**
     * Evaluate player permissions for 'either' entry rule.
     *
     * @param Fixture $fixture Parameter value.
     * @param int     $userid Parameter value.
     * @param string  $player_team Parameter value.
     */
    private function evaluate_player_either_entry_permissions( Fixture $fixture, int $userid, string $player_team ): object {
        if ( 'P' === $fixture->get_confirmed() ) {
            return $this->evaluate_player_either_pending_permissions( $fixture, $userid, $player_team );
        }

        if ( empty( $fixture->get_winner_id() ) ) {
            return $this->build_permission_response( true, 'player', $player_team );
        }

        return $this->build_permission_response( false, 'player', $player_team );
    }

    /**
     * Evaluate player permissions for 'either' entry rule when a result is pending.
     *
     * @param Fixture $fixture Parameter value.
     * @param int     $userid Parameter value.
     * @param string  $player_team Parameter value.
     */
    private function evaluate_player_either_pending_permissions( Fixture $fixture, int $userid, string $player_team ): object {
        $is_home = ( 'home' === $player_team || 'both' === $player_team );
        $is_away = ( 'away' === $player_team || 'both' === $player_team );

        if ( $is_home ) {
            $home_resp = $this->evaluate_player_either_home_pending_permissions( $fixture, $userid, $player_team );
            if ( $home_resp->user_can_update ) {
                return $home_resp;
            }
        }

        if ( $is_away ) {
            return $this->evaluate_player_either_away_pending_permissions( $fixture, $userid, $player_team );
        }

        return $this->build_permission_response( false, 'player', $player_team );
    }

    /**
     * Evaluate player permissions for 'either' entry rule when a result is pending for the home side.
     *
     * @param Fixture $fixture Parameter value.
     * @param int     $userid Parameter value.
     * @param string  $player_team Parameter value.
     */
    private function evaluate_player_either_home_pending_permissions( Fixture $fixture, int $userid, string $player_team ): object {
        if ( empty( $fixture->get_home_approver() ) ) {
            return $this->build_permission_response( true, 'player', $player_team, '', true );
        }

        if ( (int) $fixture->get_home_approver() === $userid ) {
            return $this->build_permission_response( true, 'player', $player_team );
        }

        return $this->build_permission_response( false, 'player', $player_team );
    }

    /**
     * Evaluate player permissions for 'either' entry rule when a result is pending for the away side.
     *
     * @param Fixture $fixture Parameter value.
     * @param int     $userid Parameter value.
     * @param string  $player_team Parameter value.
     */
    private function evaluate_player_either_away_pending_permissions( Fixture $fixture, int $userid, string $player_team ): object {
        if ( empty( $fixture->get_away_approver() ) ) {
            return $this->build_permission_response( true, 'player', $player_team, '', true );
        }

        if ( (int) $fixture->get_away_approver() === $userid ) {
            return $this->build_permission_response( true, 'player', $player_team );
        }

        return $this->build_permission_response( false, 'player', $player_team );
    }

    /**
     * Check whether a player is permitted to enter results for a fixture.
     *
     * @param object $is_update_allowed Permission context from is_update_allowed.
     * @param array  $match_players    Players submitted for the match/rubbers.
     *
     * @return Result_Entry_Permission
     */
    public function can_player_enter_result( object $is_update_allowed, array $match_players ): Result_Entry_Permission {
        if ( empty( $is_update_allowed->user_can_update ) ) {
            $msg = $is_update_allowed->message ?? __( 'Result entry not permitted', 'racketmanager' );
            return Result_Entry_Permission::denied( $msg, 403 );
        }

        if ( 'player' !== ( $is_update_allowed->user_type ?? '' ) ) {
            return Result_Entry_Permission::permitted();
        }

        try {
            $registrations = $this->registration_service->get_clubs_for_player( $this->get_current_user_id() );
            if ( ! $this->is_player_in_match( $registrations, $match_players ) ) {
                return Result_Entry_Permission::denied( __( 'Player cannot submit results', 'racketmanager' ), 403 );
            }
        } catch ( Player_Not_Found_Exception ) {
            return Result_Entry_Permission::denied( __( 'Player not found', 'racketmanager' ), 403 );
        }

        return Result_Entry_Permission::permitted();
    }

    /**
     * Check if any of the player's registrations match a player in the match.
     *
     * @param array $registrations parameter value.
     * @param array $match_players parameter value.
     *
     * @return bool
     */
    private function is_player_in_match( array $registrations, array $match_players ): bool {
        foreach ( $registrations as $registration ) {
            $registration_id = $registration->registration_id;
            foreach ( $match_players as $teams ) {
                if ( ! is_array( $teams ) ) {
                    continue;
                }
                foreach ( $teams as $players ) {
                    if ( ! is_array( $players ) ) {
                        continue;
                    }
                    foreach ( $players as $player ) {
                        if ( intval( $player ) === $registration_id ) {
                            return true;
                        }
                    }
                }
            }
        }
        return false;
    }
}
