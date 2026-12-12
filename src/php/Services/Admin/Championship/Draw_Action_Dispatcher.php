<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Admin\Championship;

use Racketmanager\Application\Admin\Ports\Draw_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Admin\Ports\Draw_Action_Handler_Interface;
use Racketmanager\Application\Tournament\Commands\Generate_Tournament_Bracket_Handler;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Application\Tournament\DTO\Draw_Action_Request_DTO;
use Racketmanager\Admin\DTO\Championship\Draw_Action_Response_DTO;
use Racketmanager\Exceptions\Invalid_Status_Exception;
use Racketmanager\Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Parser;
use Throwable;

/**
 * Dispatches draw administration requests to the first matching action handler.
 *
 * The dispatcher resolves submitted form data against an ordered policy list, verifies the matching action through the
 * configured guard, delegates execution to the appropriate draw or tournament handler, and returns a response DTO that
 * may include a tab override. Render-only requests, unknown action triggers, and unsupported handler methods resolve to
 * empty responses, while authorisation failures are converted into error responses.
 */
readonly class Draw_Action_Dispatcher implements Draw_Action_Dispatcher_Interface {

    /**
     * Creates an instance with the handlers and guard required to process draw actions.
     *
     * @param Draw_Action_Handler_Interface       $championship_admin_service Service responsible for handling championship draw actions.
     * @param Action_Guard_Interface              $action_guard Guard used to validate whether an action may be executed.
     * @param Generate_Tournament_Bracket_Handler $generate_tournament_bracket_handler Handler responsible for generating tournament brackets.
     *
     * @return void
     */
    public function __construct(
        private Draw_Action_Handler_Interface $championship_admin_service,
        private Action_Guard_Interface $action_guard,
        private Generate_Tournament_Bracket_Handler $generate_tournament_bracket_handler,
    ) {
    }

    /**
     * Handles the first supported draw action found in the request data.
     *
     * The method returns an empty response for render-only requests or unknown action triggers, converts authorisation failures
     * into an error response, and otherwise delegates execution to the resolved action handler.
     *
     * @param object $dto Draw action request data containing submitted form values and related context.
     *
     * @return Draw_Action_Response_DTO Response message, message type, and optional tab override for the handled action.
     *
     * @phpstan-param Draw_Action_Request_DTO $dto
     * @throws \InvalidArgumentException If the request is not a draw action DTO.
     */
    public function handle( object $dto ): object {
        if ( ! $dto instanceof Draw_Action_Request_DTO ) {
            throw new \InvalidArgumentException( 'Expected Draw_Action_Request_DTO.' );
        }
        $post = $dto->post;

        // 0) no-op: nothing to do (render only)
        if ( ! $this->has_any_action( $post ) ) {
            return new Draw_Action_Response_DTO();
        }

        foreach ( $this->policies() as $policy ) {
            $context = Draw_Action_Resolver::resolve( $post, $policy );
            if ( null === $context ) {
                continue;
            }

            $auth_error = $this->authorize_policy( $policy );
            if ( null !== $auth_error ) {
                $dto = $auth_error;
            } else {
                $dto = $this->dispatch_policy( $policy, $dto, $context );
            }

            return $dto;
        }

        // Unknown action trigger: intentionally no-op (render only).
        return new Draw_Action_Response_DTO();
    }

    /**
     * Authorises the requested draw action policy.
     *
     * @param array{nonce_field: string, nonce_action: string, capability: string} $policy Authorization policy values used for nonce and capability checks.
     *
     * @return Draw_Action_Response_DTO|null Error response when authorization fails, or null when the policy is allowed.
     */
    private function authorize_policy( array $policy ): ?Draw_Action_Response_DTO {
        try {
            $this->action_guard->assert_allowed(
                $policy['nonce_field'],
                $policy['nonce_action'],
                $policy['capability']
            );
            return null;
        } catch ( Invalid_Status_Exception $e ) {
            return new Draw_Action_Response_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }
    }

    /**
     * Dispatches a policy handler and converts its result into a draw action response.
     *
     * @param array{handler: mixed, tab_override: mixed} $policy Policy configuration containing the handler and tab override resolver input.
     * @param Draw_Action_Request_DTO                    $dto Draw action request data passed to the policy handler.
     * @param array<string, mixed>                       $context Additional context passed to the policy handler.
     *
     * @return Draw_Action_Response_DTO Response DTO built from the handler result and resolved tab override.
     *
     * @throws Throwable When handler invocation or tab override resolution fails.
     */
    private function dispatch_policy( array $policy, Draw_Action_Request_DTO $dto, array $context ): Draw_Action_Response_DTO {
        $action_result = $this->invoke_handler( $policy['handler'], $dto, $context );
        $tab_override  = $this->resolve_tab_override( $policy['tab_override'], $action_result );

        return new Draw_Action_Response_DTO(
            $action_result->message,
            $action_result->message_type,
            $tab_override
        );
    }

    /**
     * Determines whether the submitted data contains any supported action flag.
     *
     * @param array<string, mixed> $post Submitted request data to inspect.
     *
     * @return bool True when at least one recognized action key is present, false otherwise.
     */
    private function has_any_action( array $post ): bool {
        return isset( $post['action'] )
            || isset( $post['updateLeague'] )
            || isset( $post['saveRanking'] )
            || isset( $post['randomRanking'] )
            || isset( $post['ratingPointsRanking'] );
    }

    /**
     * Defines the supported draw action handling policies.
     *
     * @return list<array{
     *     key: non-empty-string,
     *     detect: mixed,
     *     detect_args?: list<non-empty-string>,
     *     detect_requires?: list<non-empty-string>,
     *     nonce_field: non-empty-string,
     *     nonce_action: non-empty-string,
     *     capability: non-empty-string,
     *     handler: array{method: non-empty-string, args?: list<non-empty-string>},
     *     tab_override: null|non-empty-string|array{strategy: mixed, default: non-empty-string}
     * }> Ordered action policy definitions used to detect, authorize, and dispatch draw-related requests.
     */
    private function policies(): array {
        return array(
            array(
                'key'          => 'league_team_action',
                'detect'       => Draw_Action_Resolver::DETECT_POST_ACTION_IN,
                'detect_args'  => array( 'delete', 'withdraw' ),
                'nonce_field'  => 'racketmanager_nonce',
                'nonce_action' => 'racketmanager_teams-bulk',
                'capability'   => 'del_teams',
                'handler'      => array( 'method' => 'handle_league_teams_action' ),
                'tab_override' => 'preliminary',
            ),
            array(
                'key'          => 'add_teams',
                'detect'       => Draw_Action_Resolver::DETECT_POST_ACTION_EQUALS,
                'detect_args'  => array( 'addTeamsToLeague' ),
                'nonce_field'  => 'racketmanager_nonce',
                'nonce_action' => 'racketmanager_add-teams-bulk',
                'capability'   => 'edit_teams',
                'handler'      => array( 'method' => 'add_teams_to_league' ),
                'tab_override' => 'preliminary',
            ),
            array(
                'key'          => 'manage_matches',
                'detect'       => Draw_Action_Resolver::DETECT_POST_FIELD_EQUALS,
                'detect_args'  => array( 'updateLeague', 'fixture' ),
                'nonce_field'  => 'racketmanager_nonce',
                'nonce_action' => 'racketmanager_manage-fixtures',
                'capability'   => 'edit_matches',
                'handler'      => array( 'method' => 'manage_fixtures_in_league' ),
                'tab_override' => 'fixtures',
            ),
            array(
                'key'          => 'rankings',
                'detect'       => Draw_Action_Resolver::DETECT_RANKING_MODE,
                'nonce_field'  => 'racketmanager_nonce',
                'nonce_action' => 'racketmanager_teams-bulk',
                'capability'   => 'update_results',
                'handler'      => array(
                    'method' => 'rank_teams',
                    'args'   => array( 'mode_from_context' ),
                ),
                'tab_override' => 'preliminary',
            ),
            array(
                'key'          => 'start_finals',
                'detect'       => Draw_Action_Resolver::DETECT_POST_ACTION_EQUALS,
                'detect_args'  => array( 'startFinals' ),
                'nonce_field'  => 'racketmanager_proceed_nonce',
                'nonce_action' => 'racketmanager_championship_proceed',
                'capability'   => 'update_results',
                'handler'      => array( 'method' => 'start_finals' ),
                'tab_override' => array(
                    'strategy' => Draw_Action_Resolver::TAB_FROM_RESULT_OR_DEFAULT,
                    'default'  => 'preliminary',
                ),
            ),
            array(
                'key'          => 'update_final_results',
                'detect'       => Draw_Action_Resolver::DETECT_POST_ACTION_EQUALS,
                'detect_args'  => array( 'updateFinalResults' ),
                'nonce_field'  => 'racketmanager_nonce',
                'nonce_action' => 'racketmanager_update-finals',
                'capability'   => 'update_results',
                'handler'      => array( 'method' => 'update_final_results' ),
                'tab_override' => null,
            ),
            array(
                'key'             => 'set_championship_fixtures',
                'detect'          => Draw_Action_Resolver::DETECT_POST_ACTION_IN,
                'detect_args'     => array( 'add', 'replace' ),
                'detect_requires' => array( 'rounds' ),
                'nonce_field'     => 'racketmanager_nonce',
                'nonce_action'    => 'racketmanager_add_championship-fixtures',
                'capability'      => 'edit_matches',
                'handler'         => array( 'method' => 'set_championship_fixtures' ),
                'tab_override'    => 'fixtures',
            ),
        );
    }

    /**
     * Invokes the configured action handler and returns its action result.
     *
     * Dispatches tournament bracket generation through the dedicated bracket handler, ignores missing or unknown service methods by returning an empty result, and resolves supported dynamic arguments from the provided context.
     *
     * @param array{method?: string, args?: array<int|string, mixed>} $handler Handler configuration containing the target method name and optional argument specifications.
     * @param Draw_Action_Request_DTO                                 $dto Request data passed to the resolved handler.
     * @param array{mode?: string}                                    $context Additional dispatch context used to resolve dynamic handler arguments.
     *
     * @return Action_Result_DTO Result returned by the invoked handler, or an empty result when no valid handler method is available.
     *
     * @throws Throwable If tournament command generation, bracket handling, or the dynamically invoked service method fails.
     */
    private function invoke_handler( array $handler, Draw_Action_Request_DTO $dto, array $context ): Action_Result_DTO {
        $method = strval( $handler['method'] ?? '' );
        $args   = $handler['args'] ?? array();

        if ( 'set_championship_fixtures' === $method ) {
            $command         = Tournament_Request_Parser::generate_tournament_bracket( $dto->post, $dto->league_id, $dto->tournament_id, $dto->season );
            $bracket_handler = $this->generate_tournament_bracket_handler;
            return $bracket_handler->handle( $command );
        }

        if ( '' === $method || ! method_exists( $this->championship_admin_service, $method ) ) {
            return new Action_Result_DTO();
        }

        $call_args = array( $dto );
        foreach ( (array) $args as $arg_spec ) {
            if ( 'mode_from_context' === strval( $arg_spec ) ) {
                $call_args[] = isset( $context['mode'] ) ? strval( $context['mode'] ) : 'manual';
            }
        }

        /** @var Action_Result_DTO $result */
        return $this->championship_admin_service->{$method}( ...$call_args );
    }

    /**
     * Resolves the tab override value from an explicit string or result-based strategy.
     *
     * When the override uses the result-or-default strategy, the result DTO value takes precedence
     * over the configured default value.
     *
     * @param mixed             $tab_override Override configuration, either a tab string or a strategy array.
     * @param Action_Result_DTO $result Action result that may provide a tab override.
     *
     * @return string|null Resolved tab identifier, or null when no valid override is available.
     */
    private function resolve_tab_override( mixed $tab_override, Action_Result_DTO $result ): ?string {
        if ( is_string( $tab_override ) ) {
            $resolved = $tab_override;
        } elseif ( is_array( $tab_override ) && ( $tab_override['strategy'] ?? null ) === Draw_Action_Resolver::TAB_FROM_RESULT_OR_DEFAULT ) {
            $default  = isset( $tab_override['default'] ) ? strval( $tab_override['default'] ) : null;
            $resolved = $result->tab_override ?? $default;
        } else {
            $resolved = null;
        }

        return $resolved;
    }
}
