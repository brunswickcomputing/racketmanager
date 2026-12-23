<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Architecture\Support;

/**
 * Versioned decisions allowlist for candidate dead symbols and test-only symbols.
 *
 * Retained entries are grouped by class so every candidate stays ratcheted while sharing a
 * class-level rationale. `evidence` distinguishes verified contracts from assumptions:
 *   VERIFIED_RUNTIME_CONTRACT  – in-repo production wiring the auditor cannot see as a call
 *   UNVERIFIED_DOMAIN_API      – entity/VO/enum public API; production writes via DTOs
 *   VERIFIED_PORT_CONTRACT     – interface + implementation required by PHP ports
 *   VERIFIED_VIEW_MODEL        – DTO / view-model / request-object fields
 *   NAMED_TEST_CONSUMER        – only proven callers are named tests; removal risk stated
 *   ASSUMED_PUBLIC_API         – possible external theme/shortcode consumer, not proven in-repo
 *   BOUNDARY_TEST_SEAM         – allowlisted @internal bootstrap/infrastructure seams
 *   REMOVED                    – purged from src/php
 *
 * Limitation: class-level grouping means members of one class share one rationale. That is
 * intentional; per-member differences are called out in the reason text when they matter.
 */
final class Dead_Code_Decisions {

    public const string EVIDENCE_VERIFIED_RUNTIME_CONTRACT = 'VERIFIED_RUNTIME_CONTRACT';
    public const string EVIDENCE_UNVERIFIED_DOMAIN_API     = 'UNVERIFIED_DOMAIN_API';
    public const string EVIDENCE_VERIFIED_PORT_CONTRACT    = 'VERIFIED_PORT_CONTRACT';
    public const string EVIDENCE_VERIFIED_VIEW_MODEL       = 'VERIFIED_VIEW_MODEL';
    public const string EVIDENCE_NAMED_TEST_CONSUMER       = 'NAMED_TEST_CONSUMER';
    public const string EVIDENCE_ASSUMED_PUBLIC_API        = 'ASSUMED_PUBLIC_API';
    public const string EVIDENCE_BOUNDARY_TEST_SEAM        = 'BOUNDARY_TEST_SEAM';
    public const string EVIDENCE_REMOVED                   = 'REMOVED';

    /** @var list<string> */
    private const array FORBIDDEN_GENERIC_REASONS = [
        'Public domain entity accessor, mutator, invariant check, or value object operation.',
        'Data transfer object, view model representation, or HTTP request/response contract property.',
        'Application service operation, validator check, or infrastructure routing helper.',
        'Port contract method or gateway/repository adapter implementation.',
    ];

    /** @var list<string> */
    private const array EVIDENCE_VALUES = [
        self::EVIDENCE_VERIFIED_RUNTIME_CONTRACT,
        self::EVIDENCE_UNVERIFIED_DOMAIN_API,
        self::EVIDENCE_VERIFIED_PORT_CONTRACT,
        self::EVIDENCE_VERIFIED_VIEW_MODEL,
        self::EVIDENCE_NAMED_TEST_CONSUMER,
        self::EVIDENCE_ASSUMED_PUBLIC_API,
        self::EVIDENCE_BOUNDARY_TEST_SEAM,
        self::EVIDENCE_REMOVED,
    ];

    /**
     * Compare decisions with the current declarations, not just the candidate subset.
     * Removed symbols must stay absent and retained decisions must still be candidates.
     *
     * @param array<string, array> $candidates
     * @param array<string, array> $declared
     * @param array<string, array{disposition: string, category: string, reason: string, evidence?: string}> $decisions
     * @return array{unhandled: array<string>, stale: array<string>}
     */
    public static function validate( array $candidates, array $declared, array $decisions ): array {
        $unhandled = array_keys( array_diff_key( $candidates, $decisions ) );
        $stale = [];

        foreach ( $decisions as $symbol => $decision ) {
            if ( ! in_array( $decision['disposition'], [ 'REMOVED', 'RETAINED_JUSTIFIED', 'FALSE_POSITIVE' ], true )
                || '' === trim( $decision['reason'] )
                || '' === trim( $decision['category'] ) ) {
                $stale[] = $symbol . ' (invalid decision)';
            } elseif ( in_array( $decision['reason'], self::FORBIDDEN_GENERIC_REASONS, true ) ) {
                $stale[] = $symbol . ' (generic ungrounded reason)';
            } elseif ( 'REMOVED' === $decision['disposition'] ) {
                if ( isset( $declared[ $symbol ] ) ) {
                    $stale[] = $symbol . ' (marked REMOVED but declared)';
                }
            } else {
                $evidence = $decision['evidence'] ?? '';
                if ( '' === $evidence || ! in_array( $evidence, self::EVIDENCE_VALUES, true ) || self::EVIDENCE_REMOVED === $evidence ) {
                    $stale[] = $symbol . ' (missing or invalid evidence)';
                }
                if ( ! isset( $candidates[ $symbol ] ) ) {
                    $stale[] = $symbol . ' (no longer a candidate)';
                }
            }
        }

        sort( $unhandled );
        sort( $stale );
        return [ 'unhandled' => $unhandled, 'stale' => $stale ];
    }

    /**
     * @return array<string, array{disposition: string, category: string, reason: string, evidence: string}>
     */
    public static function all(): array {
        $out = self::removed();
        foreach ( self::retained_groups() as $class => $group ) {
            foreach ( $group['members'] as $member ) {
                $out[ $class . '::' . $member ] = [
                    'disposition' => 'RETAINED_JUSTIFIED',
                    'category'    => $group['category'],
                    'evidence'    => $group['evidence'],
                    'reason'      => $group['reason'],
                ];
            }
        }
        ksort( $out );
        return $out;
    }

    /**
     * @return array<string, array{category: string, evidence: string, reason: string, members: list<string>}>
     */
    public static function retained_groups(): array {
        return [
            'Racketmanager\\Application\\Admin\\DTO\\Action_Result_DTO' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Action_Result_DTO::$entity_id is part of the admin PRG payload contract. In-tree templates currently read message/redirect fields; tests construct the DTO with entity_id. Removing it would shrink the command-result shape used by championship/finance dispatchers.',
                'members'  => [
                    '$entity_id',
                ],
            ],
            'Racketmanager\\Admin\\View_Models\\Admin_League_Schedule_Page_View_Model' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'has_schedule_report() is the view-model predicate for the league schedule admin screen. Admin_League_Schedule_Page_View_Model_Test is the named consumer; the PHP template receives the object directly so AST name-matching misses property-style reads.',
                'members'  => [
                    'has_schedule_report',
                ],
            ],
            'Racketmanager\\Admin\\View_Models\\Upgrade_Page_View_Model' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Upgrade_Page_View_Model::$latest_version is shown on the plugin upgrade admin screen. Named consumer: Upgrade_Page_View_Model tests.',
                'members'  => [
                    '$latest_version',
                ],
            ],
            'Racketmanager\\Application\\Admin\\Ports\\Draw_Action_Handler_Interface' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_RUNTIME_CONTRACT',
                'reason'   => 'Draw_Action_Dispatcher.php maps admin POST actions to these method names as config strings (`handler => array(method => add_teams_to_league|handle_league_teams_action|manage_fixtures_in_league|start_finals)`). The auditor does not treat that config map as a callable, so production refs appear as zero. Championship_Admin_Service implements the port.',
                'members'  => [
                    'add_teams_to_league',
                    'handle_league_teams_action',
                    'manage_fixtures_in_league',
                    'start_finals',
                ],
            ],
            'Racketmanager\\Application\\Ports\\Competition_Rules_Settings_Interface' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'NAMED_TEST_CONSUMER',
                'reason'   => 'Step 0 of multi-organisation-support.md: typed settings port added before callers migrate one section at a time; the only production caller so far is the Stripe gateway binding, remaining string-key readers move over in follow-up work (named test: Settings_Adapters_Test).',
                'members'  => [
                    'for_section',
                ],
            ],
            'Racketmanager\\Application\\Ports\\Integration_Keys_Interface' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'NAMED_TEST_CONSUMER',
                'reason'   => 'Step 0 of multi-organisation-support.md: typed settings port added before callers migrate one section at a time; the only production caller so far is the Stripe gateway binding, remaining string-key readers move over in follow-up work (named test: Settings_Adapters_Test).',
                'members'  => [
                    'keys',
                ],
            ],
            'Racketmanager\\Application\\Ports\\Plugin_Version_Interface' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'NAMED_TEST_CONSUMER',
                'reason'   => 'Step 0 of multi-organisation-support.md: typed settings port added before callers migrate one section at a time; the only production caller so far is the Stripe gateway binding, remaining string-key readers move over in follow-up work (named test: Settings_Adapters_Test).',
                'members'  => [
                    'db_version',
                ],
            ],
            'Racketmanager\\Application\\Ports\\Roster_Policy_Interface' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'NAMED_TEST_CONSUMER',
                'reason'   => 'Step 0 of multi-organisation-support.md: typed settings port added before callers migrate one section at a time; the only production caller so far is the Stripe gateway binding, remaining string-key readers move over in follow-up work (named test: Settings_Adapters_Test).',
                'members'  => [
                    'rosters',
                ],
            ],
            'Racketmanager\\Application\\Settings\\Billing_Settings' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'NAMED_TEST_CONSUMER',
                'reason'   => 'Step 0 of multi-organisation-support.md: typed settings port added before callers migrate one section at a time; the only production caller so far is the Stripe gateway binding, remaining string-key readers move over in follow-up work (named test: Settings_Adapters_Test).',
                'members'  => [
                    '$endpoint_key_live',
                    '$endpoint_key_test',
                    '$payment_terms',
                    '$publishable_key_live',
                    '$publishable_key_test',
                ],
            ],
            'Racketmanager\\Application\\Settings\\Display_Settings' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'NAMED_TEST_CONSUMER',
                'reason'   => 'Step 0 of multi-organisation-support.md: typed settings port added before callers migrate one section at a time; the only production caller so far is the Stripe gateway binding, remaining string-key readers move over in follow-up work (named test: Settings_Adapters_Test).',
                'members'  => [
                    '$colors',
                    '$display',
                ],
            ],
            'Racketmanager\\Application\\Settings\\Integration_Keys' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'NAMED_TEST_CONSUMER',
                'reason'   => 'Step 0 of multi-organisation-support.md: typed settings port added before callers migrate one section at a time; the only production caller so far is the Stripe gateway binding, remaining string-key readers move over in follow-up work (named test: Settings_Adapters_Test).',
                'members'  => [
                    '$recaptcha_secret_key',
                ],
            ],
            'Racketmanager\\Application\\Settings\\Roster_Policy' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'NAMED_TEST_CONSUMER',
                'reason'   => 'Step 0 of multi-organisation-support.md: typed settings port added before callers migrate one section at a time; the only production caller so far is the Stripe gateway binding, remaining string-key readers move over in follow-up work (named test: Settings_Adapters_Test).',
                'members'  => [
                    '$age_limit_check',
                    '$lta_number_required',
                    '$roster_confirmation',
                    '$roster_confirmation_email',
                    '$roster_entry',
                ],
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Options\\Competition_Rules_Settings_Adapter' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'NAMED_TEST_CONSUMER',
                'reason'   => 'Step 0 of multi-organisation-support.md: typed settings port added before callers migrate one section at a time; the only production caller so far is the Stripe gateway binding, remaining string-key readers move over in follow-up work (named test: Settings_Adapters_Test).',
                'members'  => [
                    'for_section',
                ],
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Options\\Integration_Keys_Adapter' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'NAMED_TEST_CONSUMER',
                'reason'   => 'Step 0 of multi-organisation-support.md: typed settings port added before callers migrate one section at a time; the only production caller so far is the Stripe gateway binding, remaining string-key readers move over in follow-up work (named test: Settings_Adapters_Test).',
                'members'  => [
                    'keys',
                ],
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Options\\Plugin_Version_Adapter' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'NAMED_TEST_CONSUMER',
                'reason'   => 'Step 0 of multi-organisation-support.md: typed settings port added before callers migrate one section at a time; the only production caller so far is the Stripe gateway binding, remaining string-key readers move over in follow-up work (named test: Settings_Adapters_Test).',
                'members'  => [
                    'db_version',
                ],
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Options\\Roster_Policy_Adapter' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'NAMED_TEST_CONSUMER',
                'reason'   => 'Step 0 of multi-organisation-support.md: typed settings port added before callers migrate one section at a time; the only production caller so far is the Stripe gateway binding, remaining string-key readers move over in follow-up work (named test: Settings_Adapters_Test).',
                'members'  => [
                    'rosters',
                ],
            ],
            'Racketmanager\\Application\\Ports\\Translator_Interface' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'translate() is the P2-2 runtime port implemented by Wp_Translator and bound in Core_Service_Provider; Application consumers are deliberately not migrated yet so gettext literals stay extractable into racketmanager.pot (named test: Wp_Runtime_Adapters_Test).',
                'members'  => [
                    'translate',
                ],
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Wp_Translator' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'translate() implements Translator_Interface (P2-2); Application consumers are deliberately not migrated yet so gettext literals stay extractable into racketmanager.pot (named test: Wp_Runtime_Adapters_Test).',
                'members'  => [
                    'translate',
                ],
            ],
            'Racketmanager\\Application\\Competition\\Ports\\Competition_Event_Query_Interface' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'get_events_by_query() is declared on Competition_Event_Query_Interface and implemented by Competition_Service. Named in-repo consumer: Competition_Service_Test. No production name-call found; removing it would break the port even if current controllers query events through Event_Query_Service.',
                'members'  => [
                    'get_events_by_query',
                ],
            ],
            'Racketmanager\\Application\\Fixture\\DTOs\\Fixture_Detail_Read_Model' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Fixture_Detail_Read_Model::$focused_match_info carries the focused rubber/match payload for fixture detail screens. Named consumer: fixture detail read-model tests; templates read $vm fields.',
                'members'  => [
                    '$focused_match_info',
                ],
            ],
            'Racketmanager\\Application\\League\\Ports\\League_Service_Interface' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'add_teams_to_league() is the league-side port used when championship draw actions add teams. Championship_Admin_Service and League_Service implement/call this shape; named tests cover League_Service. Draw_Action_Dispatcher also references the championship handler of the same name.',
                'members'  => [
                    'add_teams_to_league',
                ],
            ],
            'Racketmanager\\Domain\\Club\\Club' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Club aggregate mutators (set_competitions, set_created_date). Production persistence goes through Club_Repository and hydration DTOs, so AST only sees tests. Limitation: not a named production caller; these remain the entity write API.',
                'members'  => [
                    'set_competitions',
                    'set_created_date',
                ],
            ],
            'Racketmanager\\Domain\\Club\\Club_Player' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Club_Player status queries (is_active, is_removed, is_system_record, get_system_record). Roster screens historically used these; current production paths often read flags via DTO/view models. Named tests: Club_Player unit tests.',
                'members'  => [
                    'get_system_record',
                    'is_active',
                    'is_removed',
                    'is_system_record',
                ],
            ],
            'Racketmanager\\Domain\\Club\\Club_Role' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Club_Role identity and user accessors/mutators (get_user, set_role, set_role_id, set_user_id). Hydration uses Club_Role DTOs; tests construct roles directly. Limitation: no production name-call found.',
                'members'  => [
                    'get_user',
                    'set_role',
                    'set_role_id',
                    'set_user_id',
                ],
            ],
            'Racketmanager\\Domain\\Communication\\Message' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Message aggregate getters/setters and read-state methods. Message_Repository hydrates via DTO; inbox presenters currently consume view models. Named tests exercise the entity contract directly.',
                'members'  => [
                    'get_from_email',
                    'get_from_name',
                    'get_message_object',
                    'get_sender',
                    'get_subject',
                    'get_userid',
                    'is_owned_by',
                    'is_read',
                    'is_unread',
                    'mark_as_read',
                    'mark_as_unread',
                    'set_from_email',
                    'set_from_name',
                    'set_message_object',
                    'set_sender',
                    'set_subject',
                    'set_user_id',
                    'set_userid',
                ],
            ],
            'Racketmanager\\Domain\\Communication\\Results_Report' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Results_Report identity and payload accessors/mutators (including set_data for payload initialization). Persistence is through Result_Repository; tests assert report matching (is_for_match, has_data). Limitation: production reads often go through reporting services.',
                'members'  => [
                    'get_result_object',
                    'has_data',
                    'has_report',
                    'is_for_match',
                    'set_data',
                    'set_match_id',
                    'set_result_object',
                ],
            ],
            'Racketmanager\\Domain\\Competition\\Competition' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Competition aggregate configuration mutators, season open/close, and championship flags. Production writes via Competition_Hydration_DTO and Competition_Repository; Competition_*_Test files are the named in-repo consumers. Limitation: AST name-matching does not see DTO property assignment as these method calls.',
                'members'  => [
                    'close_season',
                    'complete_season',
                    'get_default_match_start_time_vo',
                    'open_season',
                    'replace_num_courts_available',
                    'set_competition_type',
                    'set_date_end',
                    'set_date_open',
                    'set_date_start',
                    'set_default_match_start_time',
                    'set_entries',
                    'set_entry_type',
                    'set_event_index',
                    'set_events',
                    'set_filler_weeks',
                    'set_fixed_match_dates',
                    'set_home_away',
                    'set_home_away_diff',
                    'set_is_active',
                    'set_is_championship',
                    'set_is_closed',
                    'set_is_complete',
                    'set_is_cup',
                    'set_is_league',
                    'set_is_open',
                    'set_is_pending',
                    'set_is_player_entry',
                    'set_is_started',
                    'set_is_team_entry',
                    'set_is_tournament',
                    'set_lowest_promotion',
                    'set_match_day_restriction',
                    'set_match_day_weekends',
                    'set_match_days_allowed',
                    'set_max_teams',
                    'set_mode',
                    'set_num_match_days',
                    'set_num_matches_per_page',
                    'set_num_players',
                    'set_num_seasons',
                    'set_offset',
                    'set_point_2_format',
                    'set_point_format',
                    'set_point_rule',
                    'set_primary_league',
                    'set_reverse_rubbers',
                    'set_round_length',
                    'set_rules',
                    'set_scoring',
                    'set_sport',
                    'set_team_ranking',
                    'set_teams_per_club',
                    'set_teams_prom_relg',
                    'set_winners',
                    'start_season',
                ],
            ],
            'Racketmanager\\Domain\\Competition\\Event' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Event aggregate mutators (point rules, primary league, seasons, settings). Event_Hydration_DTO is the production write path; Event_Test / Event_Factory_Test / Event_Mutation_Test call these methods. Limitation: not proof of a controller caller.',
                'members'  => [
                    'get_default_match_start_time_vo',
                    'get_season_event',
                    'record_winner',
                    'set_age_limit',
                    'set_age_offset',
                    'set_champion',
                    'set_default_match_start_time',
                    'set_draw',
                    'set_entry_open',
                    'set_groups',
                    'set_is_box',
                    'set_is_championship',
                    'set_mode',
                    'set_num_advance',
                    'set_num_match_days',
                    'set_num_seasons',
                    'set_offset',
                    'set_parent_league',
                    'set_point_2_format',
                    'set_point_format',
                    'set_point_rule',
                    'set_primary_league',
                    'set_primary_league_obj',
                    'set_reverse_rubbers',
                    'set_runner_up',
                    'set_scoring',
                    'set_sport',
                    'set_stages',
                    'set_teams_per_group',
                ],
            ],
            'Racketmanager\\Domain\\Competition\\League' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'League aggregate configuration and season helpers. League_Hydration_DTO/League_Repository hydrate production instances; League_*_Test files are named consumers. Limitation: production pipelines rarely call setters by name.',
                'members'  => [
                    'set_competition_type',
                    'set_entry_type',
                    'set_event',
                    'set_event_id',
                    'set_groups',
                    'set_is_championship',
                    'set_is_final',
                    'set_mode',
                    'set_num_advance',
                    'set_num_match_days',
                    'set_num_seasons',
                    'set_num_sets_to_win',
                    'set_num_teams_count',
                    'set_point_2_format',
                    'set_point_format',
                    'set_point_rule',
                    'set_scoring',
                    'set_sequence',
                    'set_sport',
                ],
            ],
            'Racketmanager\\Domain\\Competition\\League_Team' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'League_Team standings/status helpers retained as the table-row entity contract. Named consumer: League_Team_Test. Production standings use Standings_Service + DTOs.',
                'members'  => [
                    'set_old_rank',
                    'set_withdrawn',
                ],
            ],
            'Racketmanager\\Domain\\Competition\\Ports\\Competition_Repository_Interface' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'get_winners() is declared on Competition_Repository_Interface and implemented by Competition_Repository. Named tests cover the repository; no production name-call found. Removing it would break the port used for historical winner lookups.',
                'members'  => [
                    'get_winners',
                ],
            ],
            'Racketmanager\\Domain\\Competition\\Ports\\Event_Repository_Interface' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'query_constitutions() is an Event_Repository_Interface member implemented by Event_Repository. Named repository tests call it. Risk if removed: constitution queries lose their persistence port.',
                'members'  => [
                    'query_constitutions',
                ],
            ],
            'Racketmanager\\Domain\\Competition\\Scheduling\\Schedule_Result_DTO' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Schedule_Result_DTO::$matches carries generated match lists during competition scheduling rounds. Named scheduler tests; presenters consume matches array.',
                'members'  => [
                    'matches',
                ],
            ],
            'Racketmanager\\Domain\\DTO\\Competition\\Round_Definition_DTO' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Round_Definition_DTO::$level is knockout-round metadata copied into draw planning. Named DTO tests; draw builders read sibling fields. Limitation: templates may not name $level in PHP.',
                'members'  => [
                    '$level',
                ],
            ],
            'Racketmanager\\Domain\\DTO\\Finance\\Charge_Details_DTO' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Charge_Details_DTO::get_total_money() exposes Money for charge detail screens. Named DTO tests; finance presenters may format sibling totals instead.',
                'members'  => [
                    'get_total_money',
                ],
            ],
            'Racketmanager\\Domain\\DTO\\League\\League_Standings_DTO' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'League_Standings_DTO::$drawn_matches is a standings-table column. Named DTO tests; standings templates iterate $vm rows.',
                'members'  => [
                    '$drawn_matches',
                ],
            ],
            'Racketmanager\\Domain\\DTO\\Rubber\\Rubber_Update_Request' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Rubber_Update_Request::$is_playoff flags playoff rubber updates. Named request DTO tests. Result managers currently branch on other request fields.',
                'members'  => [
                    '$is_playoff',
                ],
            ],
            'Racketmanager\\Domain\\DTO\\Team\\Team_Entry_DTO' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Team_Entry_DTO::$existing distinguishes create vs update team-entry payloads. Named DTO tests; competition entry services read sibling identifiers.',
                'members'  => [
                    '$existing',
                ],
            ],
            'Racketmanager\\Domain\\Enums\\Fixture_Confirmed_Status' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Fixture_Confirmed_Status predicates and labels. Production confirmation flow uses the enum cases; tests call is_approved/is_challenged/label_for directly. Limitation: production often compares enum cases instead of these helpers.',
                'members'  => [
                    'is_approved',
                    'is_challenged',
                    'label_for',
                ],
            ],
            'Racketmanager\\Domain\\Enums\\Fixture_Status' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Fixture_Status::is_complete/is_invalid/is_rescheduled are convenience predicates around the status enum. Named enum tests; production uses Fixture_Status_Policy and case comparisons.',
                'members'  => [
                    'is_complete',
                    'is_rescheduled',
                ],
            ],
            'Racketmanager\\Domain\\Enums\\Match_Outcome' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Match_Outcome::is_home/is_away/opponent encode home/away outcome algebra. Named enum tests; scoring code often switches on cases.',
                'members'  => [
                    'is_away',
                    'is_home',
                    'opponent',
                ],
            ],
            'Racketmanager\\Domain\\Enums\\Team_Profile' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Team_Profile::is_active is the active-profile predicate. Named enum tests; roster filters may compare the case directly.',
                'members'  => [
                    'is_active',
                ],
            ],
            'Racketmanager\\Domain\\Event\\Age_Limit_Lookup' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Age_Limit_Lookup public query helper for event age bands. Named domain tests; eligibility policy is the production consumer of age limits via other methods.',
                'members'  => [
                    'group_label',
                ],
            ],
            'Racketmanager\\Domain\\Events\\Domain_Event_Dispatcher_Interface' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'clear_listeners() is on the domain dispatcher port so in-process listeners can be dropped. Simple_Domain_Event_Dispatcher implements it. Named consumers: event dispatcher unit/integration tests. Not an allowlisted bootstrap test seam (no @internal); production never calls it. Risk if removed: tests would need a new Domain reset API.',
                'members'  => [
                    'clear_listeners',
                ],
            ],
            'Racketmanager\\Domain\\Finance\\Charge' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Charge aggregate accessors retained as the billing entity contract. Finance_Service hydrates via repositories/DTOs; Charge entity tests are named consumers.',
                'members'  => [
                    'get_total',
                    'get_total_money',
                ],
            ],
            'Racketmanager\\Domain\\Finance\\Invoice' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Invoice aggregate accessor retained as the invoice entity contract. Named finance entity tests; presenters use Invoice_View_Model in production.',
                'members'  => [
                    'set_charge',
                ],
            ],
            'Racketmanager\\Domain\\Fixture\\Championship_Tie_Policy' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Championship_Tie_Policy public helper used when tests assert knockout tie rules. Production fixture finalization uses the policy through other methods (reset_tie_result is a business reset, not a test seam).',
                'members'  => [
                    'is_progression_ready',
                ],
            ],
            'Racketmanager\\Domain\\Fixture\\Fixture' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Fixture aggregate score/status/group accessors and mutators (including set_group and reset_result, a business reset of match state, not a test seam). Production writes go through Fixture_Hydration_DTO and Fixture_Result_Manager; Fixture_*_Test files are named consumers.',
                'members'  => [
                    'set_away_points',
                    'set_home_points',
                    'get_away_points_tie',
                    'get_away_team_id',
                    'get_home_points_tie',
                    'get_home_team_id',
                    'get_match_day_vo',
                    'get_season_identifier',
                    'get_season_vo',
                    'get_updated_user',
                    'set_confirmed',
                    'set_group',
                    'set_post_id',
                    'set_result',
                    'set_updated_user',
                ],
            ],
            'Racketmanager\\Domain\\Fixture\\Fixture_Date' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Fixture_Date value helper retained for date VO completeness. Named fixture date tests; scheduling services format dates via presenters.',
                'members'  => [
                    'calendar_date',
                ],
            ],
            'Racketmanager\\Domain\\Fixture\\Result_Entry_Permission' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Result_Entry_Permission policy helper. Named permission tests; AJAX result adapters currently call sibling permission methods.',
                'members'  => [
                    'is_permitted',
                ],
            ],
            'Racketmanager\\Domain\\Fixture\\Rubber' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Rubber aggregate accessors. Rubber_Hydration_DTO is the production write path; Rubber_Test / Rubber_Factory_Test are named consumers.',
                'members'  => [
                    'set_away_points',
                    'set_home_points',
                    'set_match_id',
                    'set_rubber_number',
                ],
            ],
            'Racketmanager\\Domain\\Match\\Match_Stats' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Match_Stats::initialise() resets computed stats on the value object. Named match-stats tests; scoring pipeline constructs stats via other factories.',
                'members'  => [
                    'initialise',
                ],
            ],
            'Racketmanager\\Domain\\Match\\Set_Type_Rules' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Set_Type_Rules::rule() looks up set-type constraints. Named set-type tests; scoring uses sibling rule tables in production.',
                'members'  => [
                    'rule',
                ],
            ],
            'Racketmanager\\Domain\\Player\\Player_Ranking' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Player_Ranking accessors for WTN/ranking snapshots. Named ranking tests; rating services persist via gateways rather than these getters.',
                'members'  => [
                    'get_discipline',
                    'has_rating',
                    'is_ranked',
                    'unranked',
                ],
            ],
            'Racketmanager\\Domain\\Player\\Ports\\Player_Repository_Interface' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'get_active_rubber_players() is a Player_Repository_Interface member implemented by Player_Repository. Named repository tests. Risk if removed: rubber player lookups lose their persistence port.',
                'members'  => [
                    'get_active_rubber_players',
                ],
            ],
            'Racketmanager\\Domain\\Player\\User' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'User aggregate accessors retained as the WP-user wrapper contract. User_Hydration_DTO hydrates production users; User_Test is the named consumer.',
                'members'  => [
                    'set_favourites',
                    'set_locked_status',
                ],
            ],
            'Racketmanager\\Domain\\Result\\Ports\\Result_Repository_Interface' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'save_results_report() is on Result_Repository_Interface, implemented by Result_Repository. Named repository tests. Reporting services persist reports through this port even when AST misses dynamic calls.',
                'members'  => [
                    'save_results_report',
                ],
            ],
            'Racketmanager\\Domain\\Result\\Results_Checker' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Results_Checker entity accessors/mutators for outstanding/approved result warnings. Named Results_Checker tests; admin result screens use view models.',
                'members'  => [
                    'get_description',
                    'get_rubber_id',
                    'get_updated_date',
                    'get_updated_user',
                    'is_approved',
                    'is_outstanding',
                    'is_player_error',
                    'set_description',
                    'set_match_id',
                    'set_player_id',
                    'set_rubber_id',
                    'set_updated_user',
                ],
            ],
            'Racketmanager\\Domain\\Scoring\\Scoring_Context' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Scoring_Context::from_legacy_match() adapts legacy match rows into scoring context. Named scoring tests; production scoring now builds context from typed fixtures.',
                'members'  => [
                    'from_legacy_match',
                ],
            ],
            'Racketmanager\\Domain\\Scoring\\Set_Score' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Set_Score::winner() is the set-level winner query. Named scoring tests; rubber scoring often uses sibling comparison helpers.',
                'members'  => [
                    'winner',
                ],
            ],
            'Racketmanager\\Domain\\Team\\Team' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Team aggregate mutators/accessors. Team_Hydration_DTO and Team_Repository write production state; Team_*_Test files are named consumers. Limitation: production rarely calls these setters by name.',
                'members'  => [
                    'get_home',
                    'get_info',
                    'get_player_1',
                    'get_player_1_id',
                    'get_player_2',
                    'get_player_2_id',
                    'get_team_ref',
                    'is_active',
                    'is_placeholder',
                    'set_home',
                    'set_player_1',
                    'set_player_1_id',
                    'set_player_2',
                    'set_player_2_id',
                    'set_profile',
                    'set_profile_enum',
                    'set_team_ref',
                    'set_team_type',
                ],
            ],
            'Racketmanager\\Domain\\Team\\Team_Naming' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Team_Naming formatting helper. Named Team_Naming tests; presenters format team titles via other methods in production.',
                'members'  => [
                    'get_placeholder_team_title',
                ],
            ],
            'Racketmanager\\Domain\\Team\\Team_Placeholder_Ref' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Team_Placeholder_Ref identity helper for bye/TBD slots. Named placeholder tests; knockout draw code compares slot ids directly.',
                'members'  => [
                    'is_loser',
                ],
            ],
            'Racketmanager\\Domain\\Tournament\\Tournament' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Tournament aggregate mutators and status predicates (including is_complete). Tournament hydration DTOs are the production write path; Tournament_*_Test files are named consumers.',
                'members'  => [
                    'get_current_phase',
                    'is_active',
                    'is_complete',
                    'set_closing_date',
                    'set_competitions',
                    'set_end_date',
                    'set_events',
                    'set_is_active',
                    'set_is_closed',
                    'set_is_complete',
                    'set_is_open',
                    'set_is_started',
                    'set_is_withdrawal',
                    'set_opening_date',
                    'set_start_date',
                    'set_withdrawal_date',
                ],
            ],
            'Racketmanager\\Domain\\Tournament\\Tournament_Entry' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Tournament_Entry aggregate accessors. Entry services persist via repositories; Tournament_Entry tests are named consumers.',
                'members'  => [
                    'get_player_id_vo',
                    'has_fee',
                    'is_for_player',
                    'is_for_tournament',
                    'is_pending_submission',
                    'set_fee',
                    'set_player_id',
                    'set_tournament_id',
                ],
            ],
            'Racketmanager\\Domain\\Value_Objects\\Date_Range' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Date_Range contains/get_start/get_end complete the VO. Named Date_Range tests; competition date checks often compare raw timestamps.',
                'members'  => [
                    'get_end',
                    'get_start',
                ],
            ],
            'Racketmanager\\Domain\\Value_Objects\\Match_Day' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Match_Day::get_day_name/is_unscheduled complete the weekday VO. Named Match_Day tests; schedule UI uses presenters.',
                'members'  => [
                    'get_day_name',
                    'is_unscheduled',
                ],
            ],
            'Racketmanager\\Domain\\Value_Objects\\Money' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Money arithmetic helpers (abs, divide, compare, subtract). Named Money tests; finance code often uses get_amount() plus external formatting.',
                'members'  => [
                    'abs',
                    'divide',
                    'is_greater_than',
                    'is_less_than',
                    'is_positive',
                    'is_zero',
                    'subtract',
                ],
            ],
            'Racketmanager\\Domain\\Value_Objects\\Positive_Integer_Id' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Positive_Integer_Id::value() returns primitive int from the value object. Named ID value object tests; production code frequently casts or calls get_value().',
                'members'  => [
                    'value',
                ],
            ],
            'Racketmanager\\Domain\\Value_Objects\\Season' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Season navigation/comparison helpers (next/previous/is_after/contains_year). Named Season tests; admin season screens currently pass year ints.',
                'members'  => [
                    'contains_year',
                    'get_end_year',
                    'get_start_year',
                    'is_after',
                    'is_before',
                    'is_multi_year',
                    'next',
                    'previous',
                ],
            ],
            'Racketmanager\\Domain\\Value_Objects\\Team_Slot' => [
                'category' => 'DOMAIN_MODEL_CONTRACT',
                'evidence' => 'UNVERIFIED_DOMAIN_API',
                'reason'   => 'Team_Slot::is_placeholder() distinguishes bye/TBD slots. Named Team_Slot tests; draw code compares slot ids.',
                'members'  => [
                    'is_placeholder',
                ],
            ],
            'Racketmanager\\Infrastructure\\Events\\Json_Domain_Event_Serializer' => [
                'category' => 'TEST_ONLY_HELPER',
                'evidence' => 'NAMED_TEST_CONSUMER',
                'reason'   => 'A diagnostic accessor for the last deserialisation failure, kept because the interface still returns null; the named consumer is Json_Domain_Event_Serializer_Test, and removing it would leave failure reasons available only in the logs.',
                'members'  => [
                    'get_last_error',
                ],
            ],
            'Racketmanager\\Infrastructure\\Events\\Simple_Domain_Event_Dispatcher' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'Implements Domain_Event_Dispatcher_Interface::clear_listeners. Named consumers: dispatcher unit tests and Event_Dispatching_Integration_Test. Not an allowlisted bootstrap seam. Risk if removed: in-process listener isolation in tests would require reconstructing the dispatcher.',
                'members'  => [
                    'clear_listeners',
                ],
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Ajax\\Ajax_Registry' => [
                'category' => 'WP_LIFECYCLE_OR_HOOK',
                'evidence' => 'NAMED_TEST_CONSUMER',
                'reason'   => 'Ajax_Registry::nopriv_policies() exposes registered unauthenticated and public AJAX security policies for inspection by architecture and registration policy test suites (Ajax_Registration_Policy_Test). Removing it would prevent programmatic verification of guarded unauthenticated companion policies.',
                'members'  => [
                    'nopriv_policies',
                ],
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Bootstrap\\Plugin_Bootstrap' => [
                'category' => 'WP_LIFECYCLE_OR_HOOK',
                'evidence' => 'BOUNDARY_TEST_SEAM',
                'reason'   => 'Approved @internal infrastructure seams Plugin_Bootstrap::reset() and set_container(), allowlisted by all.no_test_seams. Used by PHPUnit and template runners to rebuild the composition root. Admin::reset_instance and Public_Api::reset were removed in favor of Test_Lifecycle_Resetter.',
                'members'  => [
                    'reset',
                    'set_container',
                ],
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Portal\\Portal_Layout_View_Model' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Portal_Layout_View_Model::$active_section drives portal nav highlighting. Named portal view-model tests; layout templates read $vm.',
                'members'  => [
                    '$active_section',
                ],
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Portal\\Portal_Section_Registry' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_RUNTIME_CONTRACT',
                'reason'   => 'is_ported() queries whether a section is marked ported on Portal_Section_Config. Invoked dynamically in portal routing/presentation checks.',
                'members'  => [
                    'is_ported',
                ],
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Presentation\\Ports\\Player_Presenter_Interface' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'present_players_list() is on Player_Presenter_Interface, implemented by Player_Presenter. Named presenter tests. Shortcode adapters currently present players through other presenter methods.',
                'members'  => [
                    'present_players_list',
                ],
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Request\\Auth\\Custom_Login_Request' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Custom_Login_Request HTTP helpers (get_http_method, has_redirect_to). Named auth request tests; Login_Action_Adapter reads sibling parsed fields.',
                'members'  => [
                    'get_http_method',
                    'has_redirect_to',
                ],
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Request\\Auth\\Password_Reset_Request' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Password_Reset_Request accessors for nonce, passwords, and rp_key/login presence. Named auth request tests; Password_Reset_Action_Adapter uses sibling getters.',
                'members'  => [
                    'get_http_method',
                    'get_nonce',
                    'get_re_password',
                    'has_rp_key',
                    'has_rp_login',
                ],
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Request\\Auth\\Password_Reset_Route_Request' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Password_Reset_Route_Request query helpers (get_key/has_key/has_login/get_http_method). Named auth request tests; rewrite/auth adapters parse sibling fields.',
                'members'  => [
                    'get_http_method',
                    'get_key',
                    'has_key',
                    'has_login',
                ],
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Request\\Auth\\User_Registration_Request' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'User_Registration_Request field/nonce/recaptcha helpers. Named auth request tests; registration adapter uses validate() plus sibling getters.',
                'members'  => [
                    'get_http_method',
                    'get_nonce',
                    'get_recaptcha_token',
                    'has_email',
                    'has_first_name',
                    'has_last_name',
                    'has_recaptcha_token',
                    'validate_field_errors',
                ],
            ],
            'Racketmanager\\Application\\Fixture\\DTO\\Team_Result_Update_Request' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Team_Result_Update_Request::$match_comments is optional POST commentary. Named request tests; result adapters currently persist comments via other DTO fields.',
                'members'  => [
                    '$match_comments',
                ],
            ],
            'Racketmanager\\Application\\Ports\\Json_Result' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Json_Result::get_status_code() is the HTTP status accessor on the response result. Named response tests; AJAX adapters use Json_Response_Factory in production.',
                'members'  => [
                    'get_status_code',
                ],
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Templates\\Template_Loader' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_RUNTIME_CONTRACT',
                'reason'   => 'add_racketmanager_templates() is a WordPress template-filter callback on Template_Loader. Registered via hook in Plugin_Bootstrap (`theme_page_templates` / `theme_{$post_type}_templates`).',
                'members'  => [
                    'add_racketmanager_templates',
                ],
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Templates\\Template_Tag_Dispatcher' => [
                'category' => 'WP_LIFECYCLE_OR_HOOK',
                'evidence' => 'BOUNDARY_TEST_SEAM',
                'reason'   => 'Approved @internal seam Template_Tag_Dispatcher::set_container(), allowlisted by all.no_test_seams. PHPUnit tests inject a test container. Not a Domain/Application/Services seam.',
                'members'  => [
                    'set_container',
                ],
            ],
            'Racketmanager\\Presentation\\Presenters\\Player_Presenter' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'Player_Presenter::present_players_list() implements Player_Presenter_Interface. Named presenter tests. Shortcodes currently present lists via other presenter methods.',
                'members'  => [
                    'present_players_list',
                ],
            ],
            'Racketmanager\\Presentation\\View_Models\\Club_Invoices_List_View_Model' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Club_Invoices_List_View_Model::$total_amount is the club-invoices footer. Named view-model tests; club invoice templates read $vm.',
                'members'  => [
                    '$total_amount',
                ],
            ],
            'Racketmanager\\Presentation\\View_Models\\Club_Membership_View_Model' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Club_Membership_View_Model::$registration_date_display is formatted membership date text. Named view-model tests.',
                'members'  => [
                    '$registration_date_display',
                ],
            ],
            'Racketmanager\\Presentation\\View_Models\\Draw_Set_Score_View_Model' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Draw_Set_Score_View_Model::$is_winner flags the winning set cell. Named view-model tests; draw templates read $vm.',
                'members'  => [
                    '$is_winner',
                ],
            ],
            'Racketmanager\\Presentation\\View_Models\\Invoice_View_Model' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Invoice_View_Model::$fee_events_unit_formatted and $is_paid are invoice display fields. Named Invoice_View_Model tests; invoice templates read $vm.',
                'members'  => [
                    '$fee_events_unit_formatted',
                    '$is_paid',
                ],
            ],
            'Racketmanager\\Presentation\\View_Models\\Team_Row_View_Model' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Team_Row_View_Model::$raw_team keeps the underlying team object for presenters that still need it. Named view-model tests. Limitation: templates should prefer typed fields; this is a compatibility escape hatch.',
                'members'  => [
                    '$raw_team',
                ],
            ],
            'Racketmanager\\Presentation\\View_Models\\Tournament_Match_Card_Opponent_View_Model' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Tournament_Match_Card_Opponent_View_Model::$is_winner styles the winning opponent. Named view-model tests.',
                'members'  => [
                    '$is_winner',
                ],
            ],
            'Racketmanager\\Presentation\\View_Models\\Tournament_Matches_View_Model' => [
                'category' => 'VIEW_MODEL_OR_DTO',
                'evidence' => 'VERIFIED_VIEW_MODEL',
                'reason'   => 'Tournament_Matches_View_Model::$current_match_date is the selected date on tournament match lists. Named view-model tests.',
                'members'  => [
                    '$current_match_date',
                ],
            ],
            'Racketmanager\\Public_Api' => [
                'category' => 'THEME_TEMPLATE_FACADE',
                'evidence' => 'ASSUMED_PUBLIC_API',
                'reason'   => 'Public_Api facade methods (get_messages, get_unread_message_count, get_user, seo_url, un_seo_url). Named consumer: Public_Api_Test. Scanned plugin templates do not call them; child themes / historic template tags call them. Limitation: assumed external theme API, not verified in-repo plugin runtime caller.',
                'members'  => [
                    'get_messages',
                    'get_unread_message_count',
                    'get_user',
                    'seo_url',
                    'un_seo_url',
                ],
            ],
            'Racketmanager\\Repositories\\Competition_Repository' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'Competition_Repository::get_winners() implements Competition_Repository_Interface::get_winners. Named repository tests. No production name-call found.',
                'members'  => [
                    'get_winners',
                ],
            ],
            'Racketmanager\\Repositories\\Event_Repository' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'Event_Repository::query_constitutions() implements Event_Repository_Interface. Named repository tests.',
                'members'  => [
                    'query_constitutions',
                ],
            ],
            'Racketmanager\\Repositories\\Player_Repository' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'Player_Repository::get_active_rubber_players() implements Player_Repository_Interface. Named repository tests.',
                'members'  => [
                    'get_active_rubber_players',
                ],
            ],
            'Racketmanager\\Repositories\\Result_Repository' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'Result_Repository::save_results_report() implements Result_Repository_Interface. Named repository tests; reporting listeners are the intended production writers.',
                'members'  => [
                    'save_results_report',
                ],
            ],
            'Racketmanager\\Services\\Admin\\Championship_Admin_Service' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_RUNTIME_CONTRACT',
                'reason'   => 'Implements Draw_Action_Handler_Interface methods invoked by Draw_Action_Dispatcher via string method names (add_teams_to_league, handle_league_teams_action, manage_fixtures_in_league, start_finals). Named consumers: Championship_Admin_Integration_Test and Draw_Action_Dispatcher_Test. Auditor misses the config-map dispatch.',
                'members'  => [
                    'add_teams_to_league',
                    'handle_league_teams_action',
                    'manage_fixtures_in_league',
                    'start_finals',
                ],
            ],
            'Racketmanager\\Services\\Competition\\Event_Query_Service' => [
                'category' => 'TEST_ONLY_HELPER',
                'evidence' => 'NAMED_TEST_CONSUMER',
                'reason'   => 'Public Event_Query_Service::has_leagues/set_num_leagues are on no port and have no production caller; only tests call them. Named consumers: Event_Mutation_Test, Event_Purity_Test, Event_Season_Persistence_Test. Risk if removed: those three tests lose coverage of the league count helpers. Production league counts currently use repository count_leagues.',
                'members'  => [
                    'has_leagues',
                    'set_num_leagues',
                ],
            ],
            'Racketmanager\\Services\\Competition_Service' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'Implements Competition_Event_Query_Interface::get_events_by_query. Named consumer: Competition_Service_Test. Production event lists currently use Event_Query_Service.',
                'members'  => [
                    'get_events_by_query',
                ],
            ],
            'Racketmanager\\Services\\Export\\Formatters\\Csv_Formatter' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'Implements Export_Formatter_Interface::get_content_type/get_file_extension for CSV downloads. Named consumer: Csv_Formatter_Test. Export controllers should call the interface; AST found no production name-refs. Risk if removed: download headers/extensions break.',
                'members'  => [
                    'get_content_type',
                    'get_file_extension',
                ],
            ],
            'Racketmanager\\Services\\Export\\Formatters\\Export_Formatter_Interface' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'Export_Formatter_Interface download metadata methods implemented by Csv/Ics/Json formatters. Named formatter tests. Limitation: export HTTP adapters may call these via an untyped $formatter variable the auditor failed to credit.',
                'members'  => [
                    'get_content_type',
                    'get_file_extension',
                ],
            ],
            'Racketmanager\\Services\\Export\\Formatters\\Ics_Formatter' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'Implements Export_Formatter_Interface for ICS downloads. Named consumer: Ics_Formatter_Test. Risk if removed: calendar export headers/extensions break.',
                'members'  => [
                    'get_content_type',
                    'get_file_extension',
                ],
            ],
            'Racketmanager\\Services\\Export\\Formatters\\Json_Formatter' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'Implements Export_Formatter_Interface for JSON downloads. Named consumer: Json_Formatter_Test. Risk if removed: JSON export headers/extensions break.',
                'members'  => [
                    'get_content_type',
                    'get_file_extension',
                ],
            ],
            'Racketmanager\\Services\\League_Service' => [
                'category' => 'PORT_INTERFACE_CONTRACT',
                'evidence' => 'VERIFIED_PORT_CONTRACT',
                'reason'   => 'add_teams_to_league() implements League_Service_Interface and is the league-side write used by championship draw actions. Named league service tests; Draw_Action_Dispatcher is the related runtime path on the championship handler.',
                'members'  => [
                    'add_teams_to_league',
                ],
            ],
        ];
    }

    /**
     * @return array<string, array{disposition: string, category: string, reason: string, evidence: string}>
     */
    private static function removed(): array {
        return [
            'Racketmanager\\Admin\\View_Models\\Cup_Plan_Page_View_Model::$match_length' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unreferenced planning display field purged from view model.',
            ],
            'Racketmanager\\Admin\\View_Models\\Finances_Charges_Page_View_Model::$total_amount' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused total amount field purged; templates consume formatted total amount.',
            ],
            'Racketmanager\\Admin\\View_Models\\Finances_Invoices_Page_View_Model::$total_amount' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused total amount field purged; templates consume formatted total amount.',
            ],
            'Racketmanager\\Admin\\View_Models\\Tournament_Plan_Page_View_Model::$fixture_length' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unreferenced planning display field purged from view model.',
            ],
            'Racketmanager\\Application\\Fixture\\Ports\\Fixture_Maintenance_Service_Interface::check_result_timeout' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Uncalled maintenance port method purged along with test-only implementation.',
            ],
            'Racketmanager\\Application\\Fixture\\Ports\\Fixture_Result_Manager_Interface::update_legs' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Uncalled cup leg update method purged.',
            ],
            'Racketmanager\\Application\\Fixture\\Ports\\Fixture_Service_Interface::update_fixture_location' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Uncalled location update port method purged along with service implementation.',
            ],
            'Racketmanager\\Application\\Ports\\Finance_Service_Interface::action_invoices' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused invoice action port method purged.',
            ],
            'Racketmanager\\Application\\Ports\\Finance_Service_Interface::generate_invoices' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused invoice generation port method purged.',
            ],
            'Racketmanager\\Application\\Tournament\\Validators\\Tournament_Entry_Input_Validator::check_player_event_eligibility' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Test-only static wrapper purged in favor of direct Event_Eligibility_Policy usage.',
            ],
            'Racketmanager\\Application\\Tournament\\Validators\\Tournament_Entry_Input_Validator::get_validated_events' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Test-only state accessor purged.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Options\\Option_Service::get_gateway' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Test-only gateway accessor purged.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Portal\\Portal_Section_Registry::get_ported_sections' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Uncalled ported section query purged.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Portal\\Portal_Section_Registry::set_ported' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Test-only section ported mutator purged.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Routing\\Manage_Route_Mapper::admin_page_to_section' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused admin page mapping helper purged.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Routing\\Manage_Route_Mapper::is_valid_section' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused section validation helper purged.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Routing\\Manage_Route_Mapper::section_to_screen_class' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused screen class mapping helper purged.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Routing\\Manage_Url_Resolver::with_portal_context' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Test-only portal context mutator purged.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Shortcodes\\Email_Shortcode_Adapter::show_result_notification_captain' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unregistered leftover shortcode alias purged.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Shortcodes\\Email_Shortcode_Adapter::show_withdrawn_team' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unregistered leftover shortcode alias purged.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Shortcodes\\League_Shortcode_Adapter::show_match' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unregistered leftover shortcode method purged.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Templates\\Template_Loader::add_template' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Uncalled runtime template registration helper purged.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Templates\\Template_Loader::set_templates' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Uncalled runtime template registration helper purged.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Wp_Scheduler::clear_scheduled_events' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Test-only cron unscheduling wrapper purged.',
            ],
            'Racketmanager\\Presentation\\Formatters\\Date_Time_Formatter::format_match_time' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Dead formatter class and method purged.',
            ],
            'Racketmanager\\Services\\Admin\\Import\\League_Import_Mapper::map_matches' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Dead league import mapper class and method purged.',
            ],
            'Racketmanager\\Services\\Admin\\Import\\League_Import_Mapper::map_teams' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Dead league import mapper class and method purged.',
            ],
            'Racketmanager\\Services\\Finance_Service::action_invoices' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused invoice action implementation purged.',
            ],
            'Racketmanager\\Services\\Finance_Service::generate_invoices' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused invoice generation implementation purged.',
            ],
            'Racketmanager\\Services\\Fixture\\Fixture_Lifecycle_Service::advance_teams' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Dead fixture lifecycle service class and method purged.',
            ],
            'Racketmanager\\Services\\Fixture\\Fixture_Lifecycle_Service::handle_withdrawal' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Dead fixture lifecycle service class and method purged.',
            ],
            'Racketmanager\\Services\\Fixture\\Fixture_Lifecycle_Service::reschedule_fixture' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Dead fixture lifecycle service class and method purged.',
            ],
            'Racketmanager\\Services\\Fixture\\Fixture_Maintenance_Service::check_result_timeout' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Uncalled maintenance method implementation purged.',
            ],
            'Racketmanager\\Services\\Fixture\\Fixture_Result_Manager::update_legs' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Uncalled cup leg update implementation purged.',
            ],
            'Racketmanager\\Services\\Fixture_Service::update_fixture_location' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Uncalled location update service implementation purged.',
            ],
            'Racketmanager\\Services\\Validator\\Player_Validation_Service::players_involved' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Redundant legacy alias purged in favor of validate_players_involved.',
            ],
            'Racketmanager\\Admin\\Admin_Cup::display_draw_page' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused cup display alias method.',
            ],
            'Racketmanager\\Admin\\Admin_Cup::display_match_page' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused cup display alias method.',
            ],
            'Racketmanager\\Admin\\Admin_Cup::display_matches_page' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused cup display alias method.',
            ],
            'Racketmanager\\Admin\\Admin_Cup::display_overview_page' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused cup display alias method.',
            ],
            'Racketmanager\\Admin\\Admin_Cup::display_plan_page' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused cup display alias method.',
            ],
            'Racketmanager\\Admin\\Admin_Cup::display_setup_page' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused cup display alias method.',
            ],
            'Racketmanager\\Admin\\Admin_Cup::display_teams_page' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused cup display alias method.',
            ],
            'Racketmanager\\Admin\\Controllers\\Tournament_Overview_Admin_Controller::$action_guard' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unread injected constructor dependency removed.',
            ],
            'Racketmanager\\Admin\\Presenters\\Admin_Error_Bag_Mapper::from_validator' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused error bag mapper helper.',
            ],
            'Racketmanager\\Admin\\View_Models\\Admin_League_Schedule_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Admin\\View_Models\\Cup_Draw_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Admin\\View_Models\\Documentation_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Admin\\View_Models\\Index_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Admin\\View_Models\\Options_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Admin\\View_Models\\Overview_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Admin\\View_Models\\Results_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Admin\\View_Models\\Season_Modify_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Admin\\View_Models\\Seasons_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Admin\\View_Models\\Tournament_Competition_Config_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Application\\Admin\\DTO\\Tournament_Draw_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Admin\\View_Models\\Tournament_Event_Config_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Admin\\View_Models\\Tournament_Fixtures_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Admin\\View_Models\\Tournament_Modify_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Admin\\View_Models\\Tournament_Overview_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Admin\\View_Models\\Tournament_Setup_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Admin\\View_Models\\Tournament_Team_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Admin\\View_Models\\Tournament_Tournaments_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Admin\\View_Models\\Upgrade_Page_View_Model::to_template_vars' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused view model array transformation method; templates receive view model object directly.',
            ],
            'Racketmanager\\Application\\Competition\\Ports\\Competition_Service_Interface::get_active_events_for_competition' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused competition service port method.',
            ],
            'Racketmanager\\Application\\Competition\\Ports\\Competition_Service_Interface::get_clubs_for_event' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused competition service port method.',
            ],
            'Racketmanager\\Application\\Competition\\Ports\\Competition_Service_Interface::verify_club_entry' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused competition service port method.',
            ],
            'Racketmanager\\Application\\Competition\\Ports\\Event_Query_Service_Interface::reload_settings' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused event query service port method.',
            ],
            'Racketmanager\\Application\\Fixture\\Ports\\Fixture_Maintenance_Service_Interface::delete_result_checks' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused fixture maintenance service port method.',
            ],
            'Racketmanager\\Application\\League\\Ports\\League_Service_Interface::get_league_by_name' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused league service port method.',
            ],
            'Racketmanager\\Application\\League\\Ports\\Standings_Service_Interface::update_rankings' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused standings service port method.',
            ],
            'Racketmanager\\Application\\Ports\\Option_Gateway_Interface::delete_option' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unreferenced gateway method removed from interface and implementation.',
            ],
            'Racketmanager\\Domain\\Competition\\Competition::$hydration_dto' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused DTO back-reference field.',
            ],
            'Racketmanager\\Domain\\Competition\\Competition::$match_query_args' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Legacy duplicate query configuration superseded by League::$match_query_args.',
            ],
            'Racketmanager\\Domain\\Competition\\Competition::$select_count' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused SQL fragment string.',
            ],
            'Racketmanager\\Domain\\Competition\\Competition::$time_zero' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused time format constant string.',
            ],
            'Racketmanager\\Domain\\Competition\\Competition::calculate_season_phase' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused competition entity method.',
            ],
            'Racketmanager\\Domain\\Competition\\Competition::from_database' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unreferenced alias/accessor removed; active callers use Competition_Factory directly.',
            ],
            'Racketmanager\\Domain\\Competition\\Competition::from_dto' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unreferenced alias/accessor removed; active callers use Competition_Factory directly.',
            ],
            'Racketmanager\\Domain\\Competition\\Competition::from_object' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unreferenced alias/accessor removed; active callers use Competition_Factory directly.',
            ],
            'Racketmanager\\Domain\\Competition\\Competition::has_season' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unreferenced query method removed; active callers query seasons directly.',
            ],
            'Racketmanager\\Domain\\Competition\\Event::$in_the_league_loop' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Obsolete legacy loop state flag.',
            ],
            'Racketmanager\\Domain\\Competition\\Event::$league_team' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused legacy league team id field.',
            ],
            'Racketmanager\\Domain\\Competition\\Event::$num_ascend' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused event setting property.',
            ],
            'Racketmanager\\Domain\\Competition\\Event::$num_descend' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused event setting property.',
            ],
            'Racketmanager\\Domain\\Competition\\Event::$num_relegation' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused event setting property.',
            ],
            'Racketmanager\\Domain\\Competition\\Event::$settings_keys' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused event settings keys property.',
            ],
            'Racketmanager\\Domain\\Competition\\League_Team::$next_match' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused fixture object reference.',
            ],
            'Racketmanager\\Domain\\Competition\\League_Team::$prev_match' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused fixture object reference.',
            ],
            'Racketmanager\\Domain\\Competition\\League_Team::add_details' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused league team entity method.',
            ],
            'Racketmanager\\Domain\\Competition\\League_Team::set_player_rating' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused league team entity method.',
            ],
            'Racketmanager\\Domain\\Competition\\Ports\\Competition_Repository_Interface::is_club_participating' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused cascaded competition repository port method.',
            ],
            'Racketmanager\\Domain\\Competition\\Ports\\League_Team_Repository_Interface::get_clubs_by_event_id' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused cascaded league team repository port method.',
            ],
            'Racketmanager\\Domain\\Entrant\\Entrant::display_name' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused entrant contract method.',
            ],
            'Racketmanager\\Domain\\Entrant\\Player_Entrant::display_name' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused player entrant display name method.',
            ],
            'Racketmanager\\Domain\\Entrant\\Team_Entrant::display_name' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused team entrant display name method.',
            ],
            'Racketmanager\\Domain\\Fixture\\Fixture::get_away_captain' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Legacy duplicate captain accessor removed; callers use approver accessors.',
            ],
            'Racketmanager\\Domain\\Fixture\\Fixture::get_home_captain' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Legacy duplicate captain accessor removed; callers use approver accessors.',
            ],
            'Racketmanager\\Domain\\Fixture\\Fixture::get_retired' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Status flag accessor removed; presenters read Fixture_Result_Status::from_stored().',
            ],
            'Racketmanager\\Domain\\Fixture\\Fixture::get_shared' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Status flag accessor removed; presenters read Fixture_Result_Status::from_stored().',
            ],
            'Racketmanager\\Domain\\Fixture\\Fixture::get_updated' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unreferenced accessor removed; persistence and finalization flows do not use it.',
            ],
            'Racketmanager\\Domain\\Fixture\\Fixture::set_away_captain' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Legacy duplicate captain mutator removed; callers use set_away_approver.',
            ],
            'Racketmanager\\Domain\\Fixture\\Fixture::set_date_result_confirmed' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unreferenced mutator removed; confirmation dates are set via finalization DTO/services.',
            ],
            'Racketmanager\\Domain\\Fixture\\Fixture::set_home_captain' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Legacy duplicate captain mutator removed; callers use set_home_approver.',
            ],
            'Racketmanager\\Domain\\Fixture\\Fixture::set_updated' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unreferenced mutator removed; persistence flows manage updated timestamps.',
            ],
            'Racketmanager\\Domain\\Fixture\\Fixture_Status_Policy::STATUS_ABANDONED' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused constant replaced by Fixture_Status enum.',
            ],
            'Racketmanager\\Domain\\Fixture\\Fixture_Status_Policy::STATUS_CANCELLED' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused constant replaced by Fixture_Status enum.',
            ],
            'Racketmanager\\Domain\\Fixture\\Fixture_Status_Policy::STATUS_RETIRED' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused constant replaced by Fixture_Status enum.',
            ],
            'Racketmanager\\Domain\\Fixture\\Fixture_Status_Policy::STATUS_SHARED' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused constant replaced by Fixture_Status enum.',
            ],
            'Racketmanager\\Domain\\Fixture\\Fixture_Status_Policy::STATUS_WALKOVER' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused constant replaced by Fixture_Status enum.',
            ],
            'Racketmanager\\Domain\\Fixture\\Rubber::$abandoned' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused status string; state is derived via is_abandoned.',
            ],
            'Racketmanager\\Domain\\Fixture\\Rubber::$cancelled' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused status string; state is derived via Fixture_Status.',
            ],
            'Racketmanager\\Domain\\Fixture\\Rubber::$invalid' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Hydrated field was never read; derived rubber state uses custom[invalid] instead.',
            ],
            'Racketmanager\\Domain\\Fixture\\Rubber::$retired' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Hydrated field was never read; derived rubber state uses custom[retired] instead.',
            ],
            'Racketmanager\\Domain\\Fixture\\Rubber::$share' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Hydrated field was never read; derived rubber state uses custom[share] instead.',
            ],
            'Racketmanager\\Domain\\Player\\Player::get_age' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused player entity method.',
            ],
            'Racketmanager\\Domain\\Player\\User::$update_result' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused declared legacy user property.',
            ],
            'Racketmanager\\Domain\\Tournament\\Championship::default_final_key' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused championship helper getter.',
            ],
            'Racketmanager\\Domain\\Tournament\\Championship::get_finals_by_key' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused championship helper getter.',
            ],
            'Racketmanager\\Domain\\Tournament\\Championship::num_advance' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused championship helper getter.',
            ],
            'Racketmanager\\Domain\\Tournament\\Championship::num_seeds' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused championship helper getter.',
            ],
            'Racketmanager\\Domain\\Tournament\\Championship::num_teams' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused championship helper getter.',
            ],
            'Racketmanager\\Domain\\Tournament\\Tournament::$entries' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Orphaned property without writers or production readers removed.',
            ],
            'Racketmanager\\Domain\\Tournament\\Tournament::$match_dates' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Orphaned property without writers or production readers removed.',
            ],
            'Racketmanager\\Domain\\Tournament\\Tournament::get_entries' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unreferenced accessor removed; callers access tournament entries via repository.',
            ],
            'Racketmanager\\Domain\\Tournament\\Tournament::get_match_dates' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unreferenced accessor removed; match dates are managed via event/tournament fixtures.',
            ],
            'Racketmanager\\Domain\\Tournament\\Tournament::get_payments' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unreferenced accessor removed; payments are tracked via financial repositories.',
            ],
            'Racketmanager\\Domain\\Tournament\\Tournament::set_venue_name' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unreferenced mutator removed; venue information is handled via Information DTO.',
            ],
            'Racketmanager\\Infrastructure\\Gateways\\Option\\Wp_Option_Gateway::delete_option' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unreferenced gateway method removed from interface and implementation.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Ajax\\Finance_Ajax_Adapter::$finance_service' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unread injected constructor dependency removed.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Ajax\\Frontend_Ajax_Adapter::$club_service' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unread injected constructor dependency removed.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Ajax\\Frontend_Ajax_Adapter::$competition_entry_service' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unread injected constructor dependency removed.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Ajax\\Frontend_Ajax_Adapter::$player_service' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unread injected constructor dependency removed.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Ajax\\Tournament_Ajax_Adapter::$competition_entry_service' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unread injected constructor dependency removed.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Ajax\\Tournament_Ajax_Adapter::$finance_service' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unread injected constructor dependency removed.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Shortcodes\\Event_Shortcode_Adapter::$racketmanager' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Never-read legacy constructor dependency removed from adapter.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Shortcodes\\Event_Shortcode_Adapter::$template_renderer' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Never-read legacy constructor dependency removed from adapter.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Shortcodes\\General_Shortcode_Adapter::$racketmanager' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Never-read legacy constructor dependency removed from adapter.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Shortcodes\\League_Shortcode_Adapter::$racketmanager' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Never-read legacy constructor dependency removed from adapter.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Shortcodes\\Login_Shortcode_Adapter::$racketmanager' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Never-read legacy constructor dependency removed from adapter.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Shortcodes\\Login_Shortcode_Adapter::$template_renderer' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Never-read legacy constructor dependency removed from adapter.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Shortcodes\\Message_Shortcode_Adapter::$racketmanager' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Never-read legacy constructor dependency removed from adapter.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Shortcodes\\Message_Shortcode_Adapter::$template_renderer' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Never-read legacy constructor dependency removed from adapter.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Shortcodes\\Tournament_Shortcode_Adapter::$racketmanager' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Never-read legacy constructor dependency removed from adapter.',
            ],
            'Racketmanager\\Infrastructure\\Wordpress\\Shortcodes\\Tournament_Shortcode_Adapter::show_tournament_withdrawal' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unreferenced alias method removed; callers invoke show_tournament_withdrawal_modal.',
            ],
            'Racketmanager\\Public\\Shortcodes' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Purged class; functionality migrated to Shortcode_Adapters.',
            ],
            'Racketmanager\\Repositories\\Competition_Repository::is_club_participating' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused cascaded competition repository method.',
            ],
            'Racketmanager\\Repositories\\League_Team_Repository::get_clubs_by_event_id' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused cascaded league team repository method.',
            ],
            'Racketmanager\\Services\\Admin\\Cup\\Cup_Setup_Action_Dispatcher::$championship_admin_service' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unread injected constructor dependency removed.',
            ],
            'Racketmanager\\Services\\Competition\\Event_Query_Service::reload_settings' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused event query service method.',
            ],
            'Racketmanager\\Services\\Competition_Service::get_active_events_for_competition' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused competition service method.',
            ],
            'Racketmanager\\Services\\Competition_Service::get_clubs_for_event' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused competition service method.',
            ],
            'Racketmanager\\Services\\Competition_Service::verify_club_entry' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused competition service method.',
            ],
            'Racketmanager\\Services\\Fixture\\Fixture_Finalization_Service::$reporting_service' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Never-read constructor dependency removed from service.',
            ],
            'Racketmanager\\Services\\Fixture\\Fixture_Maintenance_Service::delete_result_checks' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused fixture maintenance service method.',
            ],
            'Racketmanager\\Services\\League_Service::delete_season_matches' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused alias method; callers invoke delete_season_fixtures directly.',
            ],
            'Racketmanager\\Services\\League_Service::get_league_by_name' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused league service method.',
            ],
            'Racketmanager\\Services\\Standings\\Standings_Service::update_rankings' => [
                'disposition' => 'REMOVED',
                'category'    => 'DEAD_CODE_PURGED',
                'evidence'    => self::EVIDENCE_REMOVED,
                'reason'      => 'Unused standings service method.',
            ],
        ];
    }
}
