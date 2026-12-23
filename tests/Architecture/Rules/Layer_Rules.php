<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Architecture\Rules;

use InvalidArgumentException;
use Racketmanager\Tests\Architecture\Support\Alias_Map;
use Racketmanager\Tests\Architecture\Support\Layer_Rule;
use Racketmanager\Tests\Architecture\Support\Rule_Kind;
use Racketmanager\Tests\Architecture\Support\Rule_Mode;

/**
 * The architecture guardrail catalogue. This file is the live catalogue; the audit that tracks remaining debt is
 * docs/ddd-architecture-audit-2026-12-09.md (its Appendix A is a historical snapshot).
 *
 * Rules are data: add a Layer_Rule here and it runs as its own PHPUnit case in the matching
 * `*_Layer_Test` / `Cross_Cutting_Test` data provider. Rule ids are prefixed by the layer they
 * protect (`domain.`, `application.`, `services.`, `repositories.`, `infrastructure.`, `presentation.`, `all.`, `templates.`, `admin.`,
 * `scanner.`); the prefix is also the baseline key namespace.
 *
 * Modes:
 *  - STRICT  — the rule has zero violations today and must stay at zero (no baseline entries allowed).
 *  - RATCHET — known debt is recorded in tests/Architecture/baseline.json; only new debt fails.
 *    When a ratchet rule reaches zero, flip it to STRICT here.
 */
final class Layer_Rules {
    public const string DOMAIN         = 'src/php/Domain/';
    public const string APPLICATION    = 'src/php/Application/';
    public const string SERVICES       = 'src/php/Services/';
    public const string REPOSITORIES   = 'src/php/Repositories/';
    public const string INFRASTRUCTURE = 'src/php/Infrastructure/';
    public const string PRESENTATION   = 'src/php/Presentation/';
    public const string ADMIN          = 'src/php/Admin/';
    public const string REST           = 'src/php/Infrastructure/Wordpress/Rest/';
    public const string SRC            = 'src/php/';
    public const string TEMPLATES      = 'templates/';

    /** Superglobals that signal HTTP-request parsing in a layer that must not know about HTTP. */
    private const array SUPERGLOBALS = [ '_POST', '_GET', '_REQUEST', '_SERVER', '_COOKIE', '_FILES' ];

    /**
     * Every class under Presentation\ or Admin\, plus the top-level Racketmanager\Admin god class itself.
     * Transport DTOs shared with Application live under Application\Admin\DTO, so no exception is needed.
     */
    private const string PRESENTATION_OR_ADMIN = '/^Racketmanager\\\\(Presentation\\\\|Admin\\\\|Admin$)/i';

    /** Every concrete class under Services\ — interfaces are excluded by the pattern, but new interfaces must not be declared in Services\ (see Ports_Location_Test); provenance: audit 2026-11, N1/N9. */
    private const string CONCRETE_SERVICES = '/^Racketmanager\\\\Services\\\\(?!.*_Interface$)/i';

    /** Outer layers and the god class forbidden in Application. */
    private const array APPLICATION_FORBIDDEN_OUTER = [
        '/^Racketmanager\\\\(Infrastructure|Admin|Rest|Public)\\\\/i',
        '/^Racketmanager\\\\RacketManager$/i',
    ];

    /** WordPress core classes forbidden in Application. */
    private const array WORDPRESS_CLASSES = [ 'WP_Error', 'WP_User', 'WP_Post', 'WP_Query' ];

    /** Repository ports and concrete repositories forbidden in presenters. */
    private const array REPOSITORY_PORTS = [
        '/^Racketmanager\\\\Repositories\\\\/i',
        '/^Repositories\\\\/i',
        '/.*_Repository_Interface$/i',
    ];

    /**
     * Plugin collaborators that must be constructor-injected rather than constructed as a `?? new` fallback.
     * Anchored to the plugin namespace so value objects, DTOs and PHP/WordPress classes
     * (`DateTimeImmutable`, `stdClass`, `WP_REST_Request`) are not penalised (audit 2026-11, N2).
     */
    private const string PLUGIN_COLLABORATORS = '/^Racketmanager\\\\.*(_Service|_Repository|_Presenter|_Handler|_Adapter|_Factory|_Gateway|_Renderer|_Validator|_Dispatcher|_Mailer|_Clock|_Loader|_Manager)$/i';

    /** WordPress globals that smuggle request / loop state into layers that must receive typed input (audit 2026-11, N6). */
    private const array WORDPRESS_GLOBALS = [ 'wp', 'wp_query', 'post', 'current_user' ];

    /** WordPress registration functions that belong to driving adapters under Infrastructure/Wordpress (audit 2026-11, N5). */
    private const array WORDPRESS_HOOK_FUNCTIONS = [ 'add_action', 'add_filter', 'add_shortcode', 'register_widget', 'add_rewrite_rule', 'add_rewrite_tag', 'register_rest_route' ];

    /** Functions that signal HTTP request parsing or sanitization in the application layer. */
    private const array REQUEST_PARSING_FUNCTIONS = [
        'sanitize_*',
        'wp_unslash',
        'shortcode_atts',
        'absint',
        'wp_get_referer',
        'wp_strip_all_tags',
    ];

    /** Method-call receivers that denote the DI container (audit 2026-11, N3). */
    private const array CONTAINER_RECEIVERS = [ '$c', '$container', '*->container', '*::$container' ];

    /** Simple_Container methods that accept a string service id. */
    private const array CONTAINER_METHODS = [ 'get', 'set', 'has', 'alias', 'has_definition', 'is_registered', 'remove' ];

    /**
     * WordPress runtime functions that make Domain code untestable without the WP runtime
     * (persistence, hooks, user context, i18n, escaping/sanitising, time, URLs, serialisation).
     *
     * Families are globs (`wp_*`, `sanitize_*`, `esc_*`, `get_*_meta`); everything else is explicit.
     * No pattern may match a PHP built-in function — Layer_Rules_Test checks this against
     * get_defined_functions()['internal'], so avoid open-ended families such as `get_*` or `is_*`.
     */
    public const array WORDPRESS_FUNCTIONS = [
        // Families.
        'wp_*',
        'sanitize_*',
        'esc_*',
        'get_*_meta',
        'add_*_meta',
        'update_*_meta',
        'delete_*_meta',
        // i18n.
        '__',
        '_e',
        '_n',
        '_x',
        '_ex',
        '_nx',
        '_n_noop',
        '_nx_noop',
        'translate',
        'number_format_i18n',
        'date_i18n',
        // Options, transients, metadata, cache (wp_cache_* is covered by wp_*).
        'get_option',
        'add_option',
        'update_option',
        'delete_option',
        'get_site_option',
        'update_site_option',
        'get_transient',
        'set_transient',
        'delete_transient',
        'get_site_transient',
        'set_site_transient',
        'delete_site_transient',
        'get_metadata',
        'add_metadata',
        'update_metadata',
        'delete_metadata',
        // Hooks.
        'apply_filters',
        'apply_filters_ref_array',
        'do_action',
        'do_action_ref_array',
        'add_action',
        'add_filter',
        'remove_action',
        'remove_filter',
        'has_action',
        'has_filter',
        'did_action',
        'current_filter',
        // Users and capabilities.
        'get_userdata',
        'get_user_by',
        'get_users',
        'get_current_user_id',
        'is_user_logged_in',
        'current_user_can',
        'user_can',
        'username_exists',
        'email_exists',
        'get_role',
        // Time.
        'mysql2date',
        'current_time',
        'current_datetime',
        'get_gmt_from_date',
        'get_date_from_gmt',
        'human_time_diff',
        // URLs and request context.
        'home_url',
        'site_url',
        'admin_url',
        'content_url',
        'plugins_url',
        'plugin_dir_url',
        'plugin_dir_path',
        'plugin_basename',
        'rest_url',
        'get_permalink',
        'get_home_url',
        'get_site_url',
        'get_admin_url',
        'add_query_arg',
        'remove_query_arg',
        'get_query_var',
        'is_admin',
        'is_multisite',
        'check_admin_referer',
        'check_ajax_referer',
        'nocache_headers',
        'status_header',
        // Data helpers.
        'absint',
        'maybe_serialize',
        'maybe_unserialize',
        'is_serialized',
        'stripslashes_deep',
        'stripslashes_from_strings_only',
        'is_email',
        'is_wp_error',
        'remove_accents',
        'trailingslashit',
        'untrailingslashit',
        'zeroise',
        'checked',
        'selected',
        'disabled',
        'shortcode_atts',
        'do_shortcode',
        'add_shortcode',
        'wpautop',
        'make_clickable',
        'size_format',
        // Posts, blog info and locale.
        'get_post',
        'get_posts',
        'get_page_by_path',
        'get_the_title',
        'get_bloginfo',
        'get_locale',
        'determine_locale',
        'load_plugin_textdomain',
    ];

    /**
     * Root-namespace helper functions retired in v11.0 that acted as a hidden service locator.
     * Patterns are namespaced so the global fallback of an unqualified call (e.g. a root `\seo_url()`)
     * is not counted.
     */
    private const array LEGACY_HELPERS = [
        'Racketmanager\get_league',
        'Racketmanager\get_event',
        'Racketmanager\get_team',
        'Racketmanager\get_club',
        'Racketmanager\get_player',
        'Racketmanager\get_league_team',
        'Racketmanager\get_user',
        'Racketmanager\get_message',
        'Racketmanager\seo_url',
        'Racketmanager\un_seo_url',
        'Racketmanager\get_*_repository_for_helpers',
        'Racketmanager\get_*_query_service',
    ];

    /** Domain entity classes whose from_object() and from_array() hydration helpers are forbidden in production. */
    public const array DOMAIN_ENTITIES = [
        'Racketmanager\Domain\Club\Club',
        'Racketmanager\Domain\Club\Club_Player',
        'Racketmanager\Domain\Club\Club_Role',
        'Racketmanager\Domain\Communication\Message',
        'Racketmanager\Domain\Communication\Results_Report',
        'Racketmanager\Domain\Competition\Competition',
        'Racketmanager\Domain\Competition\Event',
        'Racketmanager\Domain\Competition\League',
        'Racketmanager\Domain\Competition\League_Team',
        'Racketmanager\Domain\Finance\Charge',
        'Racketmanager\Domain\Finance\Invoice',
        'Racketmanager\Domain\Fixture\Fixture',
        'Racketmanager\Domain\Fixture\Rubber',
        'Racketmanager\Domain\Player\Player',
        'Racketmanager\Domain\Player\Player_Error',
        'Racketmanager\Domain\Player\User',
        'Racketmanager\Domain\Result\Results_Checker',
        'Racketmanager\Domain\Season\Season',
        'Racketmanager\Domain\Team\Team',
        'Racketmanager\Domain\Tournament\Tournament',
        'Racketmanager\Domain\Tournament\Tournament_Entry',
    ];

    /** Domain entity files that define the backwards-compatible delegation wrappers and are exempt from domain.no_lenient_from_object. */
    public const array DOMAIN_ENTITY_FILES = [
        self::DOMAIN . 'Club/Club.php',
        self::DOMAIN . 'Club/Club_Player.php',
        self::DOMAIN . 'Club/Club_Role.php',
        self::DOMAIN . 'Communication/Message.php',
        self::DOMAIN . 'Communication/Results_Report.php',
        self::DOMAIN . 'Competition/Competition.php',
        self::DOMAIN . 'Competition/Event.php',
        self::DOMAIN . 'Competition/League.php',
        self::DOMAIN . 'Competition/League_Team.php',
        self::DOMAIN . 'Finance/Charge.php',
        self::DOMAIN . 'Finance/Invoice.php',
        self::DOMAIN . 'Fixture/Fixture.php',
        self::DOMAIN . 'Fixture/Rubber.php',
        self::DOMAIN . 'Player/Player.php',
        self::DOMAIN . 'Player/Player_Error.php',
        self::DOMAIN . 'Player/User.php',
        self::DOMAIN . 'Result/Results_Checker.php',
        self::DOMAIN . 'Season/Season.php',
        self::DOMAIN . 'Team/Team.php',
        self::DOMAIN . 'Tournament/Tournament.php',
        self::DOMAIN . 'Tournament/Tournament_Entry.php',
    ];

    /**
     * Pure static fragments, modal shells, email boilerplate, and WordPress Core page/archive
     * templates exempt from templates.require_vm because they consume no dynamic data.
     */
    public const array STATIC_AND_WP_TEMPLATES = [
        self::TEMPLATES . 'admin/documentation.php',
        self::TEMPLATES . 'admin/documentation/admin.php',
        self::TEMPLATES . 'admin/documentation/clubs.php',
        self::TEMPLATES . 'admin/documentation/competitions.php',
        self::TEMPLATES . 'admin/documentation/cups.php',
        self::TEMPLATES . 'admin/documentation/import.php',
        self::TEMPLATES . 'admin/documentation/leagues.php',
        self::TEMPLATES . 'admin/documentation/results.php',
        self::TEMPLATES . 'admin/documentation/settings.php',
        self::TEMPLATES . 'admin/documentation/tournaments.php',
        self::TEMPLATES . 'email/components/hr.php',
        self::TEMPLATES . 'email/div-bottom.php',
        self::TEMPLATES . 'email/div-top.php',
        self::TEMPLATES . 'event/teams-list.php',
        self::TEMPLATES . 'includes/loading.php',
        self::TEMPLATES . 'includes/match-modal.php',
        self::TEMPLATES . 'includes/modal-loading.php',
        self::TEMPLATES . 'includes/modal-score.php',
        self::TEMPLATES . 'includes/nav-pills.php',
        self::TEMPLATES . 'page_template/template-member-account.php',
        self::TEMPLATES . 'page_template/template_notitle.php',
        self::TEMPLATES . 'pages/category-how-to.php',
        self::TEMPLATES . 'pages/category-rules.php',
        self::TEMPLATES . 'tournament/match-unavailable.php',
    ];

    /** Theme functions called by templates that are allowlisted for templates.no_unresolved_function_calls. */
    public const array THEME_FUNCTIONS = [ 'sydney_masonry_data' ];

    /**
     * Legacy helpers retired in v11.0: no caller may remain. Both the namespaced and the global
     * spelling are listed because no root function of these names exists, so either resolution is a bug.
     */
    private const array DEPRECATED_HELPERS = [
        'Racketmanager\get_match',
        'Racketmanager\get_rubber',
        'Racketmanager\get_competition',
        'Racketmanager\match_add_players',
        'Racketmanager\get_club_role',
        'Racketmanager\to_legacy_user',
        'get_match',
        'get_rubber',
        'get_competition',
        'match_add_players',
        'get_club_role',
        'to_legacy_user',
    ];

    /** @var ?array<string, Layer_Rule> */
    private static ?array $rules = null;

    /**
     * @return array<string, Layer_Rule> Every rule keyed by id, in catalogue order.
     */
    public static function all(): array {
        if ( null !== self::$rules ) {
            return self::$rules;
        }

        $rules = [];
        foreach ( [ ...self::domain(), ...self::application(), ...self::services_and_repositories(), ...self::delivery(), ...self::cross_cutting() ] as $rule ) {
            if ( isset( $rules[ $rule->id ] ) ) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
                throw new InvalidArgumentException( sprintf( 'Duplicate architecture rule id `%s`.', $rule->id ) );
            }
            $rules[ $rule->id ] = $rule;
        }

        self::$rules = $rules;
        return self::$rules;
    }

    /**
     * Rules whose id starts with one of the given prefixes, e.g. `domain.`.
     *
     * @param string ...$prefixes
     *
     * @return array<string, Layer_Rule>
     */
    public static function for_prefix( string ...$prefixes ): array {
        return array_filter(
            self::all(),
            static function ( Layer_Rule $rule ) use ( $prefixes ): bool {
                foreach ( $prefixes as $prefix ) {
                    if ( str_starts_with( $rule->id, $prefix ) ) {
                        return true;
                    }
                }

                return false;
            }
        );
    }

    public static function get( string $id ): Layer_Rule {
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        return self::all()[ $id ] ?? throw new InvalidArgumentException( sprintf( 'Unknown architecture rule `%s`.', $id ) );
    }

    /**
     * @return array<int,string>
     */
    public static function ids(): array {
        return array_keys( self::all() );
    }

    /**
     * Data-provider shape: `[ rule id => [ Layer_Rule ] ]` so every rule is a named PHPUnit case.
     *
     * @return iterable<string, array{0: Layer_Rule}>
     */
    public static function provide( string ...$prefixes ): iterable {
        foreach ( self::for_prefix( ...$prefixes ) as $id => $rule ) {
            yield $id => [ $rule ];
        }
    }

    /**
     * @return array<int, Layer_Rule>
     */
    private static function domain(): array {
        return [
            new Layer_Rule(
                'domain.no_wpdb',
                'Domain code must not touch $wpdb',
                'Persistence belongs in Repositories/; inject a Domain bounded-context port (audit §4, L7).',
                [ self::DOMAIN ],
                Rule_Kind::FORBIDDEN_VARIABLE,
                [ 'wpdb' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'domain.no_outer_layer_imports',
                'Domain code must not reference outer layers (Repositories, Services, Infrastructure, Admin, Presentation, Application, Rest, Public, Gateways)',
                'Invert the dependency: declare a port in Domain/Ports and let the outer layer implement it (audit §4).',
                [ self::DOMAIN ],
                Rule_Kind::FORBIDDEN_CLASS_REFERENCE,
                [ '/^Racketmanager\\\\(Repositories|Services|Infrastructure|Admin|Presentation|Application|Rest|Public|Gateways)\\\\/i' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'domain.no_superglobals',
                'Domain code must not read superglobals',
                'Parse HTTP input in Infrastructure/Wordpress/Request and pass typed values into the domain (audit L3).',
                [ self::DOMAIN ],
                Rule_Kind::FORBIDDEN_VARIABLE,
                self::SUPERGLOBALS,
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'domain.no_wordpress_functions',
                'Domain code must not call WordPress runtime functions (wp_*, sanitize_*, esc_*, __/_e/_n, options, hooks, users, time, URLs, absint/maybe_unserialize/stripslashes_deep)',
                'Parse HTTP input in Infrastructure/Wordpress/Request; take time from Domain/Ports/Clock_Interface; decode serialized columns with Domain/Shared/Serialized_Column, compare slugs with Domain/Shared/Slug and encode JSON with Domain/Value_Objects/Json_Encoder (audit L3, P1-4 done).',
                [ self::DOMAIN ],
                Rule_Kind::FORBIDDEN_FUNCTION_CALL,
                self::WORDPRESS_FUNCTIONS,
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'domain.no_util_static',
                'Domain code must not call Util / Util_Lookup statics',
                'Decompose Util / Util_Lookup into dedicated domain and application services (audit L4, P3-16 done).',
                [ self::DOMAIN ],
                Rule_Kind::FORBIDDEN_STATIC_CALL,
                [ 'classes' => [ 'Racketmanager\Util\Util', 'Racketmanager\Util\Util_Lookup' ] ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'domain.no_untyped_constructor',
                'Domain entities must hydrate from typed DTOs, not ?object/stdClass',
                'Entities must hydrate from a typed *_Hydration_DTO (or be constructed empty) — active-record ?object/stdClass constructors are forbidden (audit L1, P2-8 done).',
                [ self::DOMAIN ],
                Rule_Kind::FORBIDDEN_CONSTRUCTOR_PARAM_TYPE,
                [ 'object', 'stdClass' ],
                Rule_Mode::STRICT,
                [ self::DOMAIN . 'DTO/' ]
            ),
            new Layer_Rule(
                'domain.no_lenient_from_object',
                'Production code must hydrate Domain entities via validating factories, not Entity::from_object() or from_array()',
                'Call the validating factory (e.g. Club_Factory::from_object() / Club_Factory::from_array()) instead of the legacy entity forwarders (audit L1, P2-8/8a done).',
                [ self::SRC ],
                Rule_Kind::FORBIDDEN_STATIC_CALL,
                [
                    'classes' => self::DOMAIN_ENTITIES,
                    'methods' => [ 'from_object', 'from_array', 'from_database' ],
                ],
                Rule_Mode::STRICT,
                self::DOMAIN_ENTITY_FILES
            ),
            new Layer_Rule(
                'domain.no_public_mutable_properties',
                'Domain entities must not expose public mutable properties (readonly, private(set)/protected(set), static and constants are exempt)',
                'Backlog 2026-11 P3-14: make the property readonly or private(set) and add an intention-revealing method; hydrate through the entity factory instead of writing public state (audit 2026-11, N4).',
                self::DOMAIN_ENTITY_FILES,
                Rule_Kind::FORBIDDEN_PUBLIC_MUTABLE_PROPERTY,
                [],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'domain.no_presentation_dtos',
                'Domain code must not reference Admin or REST presentation/transport DTOs',
                'Keep Admin DTOs in Admin/DTO and REST DTOs in Presentation/Rest/DTO; Domain must remain pure and free from transport concerns (audit backlog Step 1, P1).',
                [ self::DOMAIN ],
                Rule_Kind::FORBIDDEN_CLASS_REFERENCE,
                [
                    '/^Racketmanager\\\\Admin\\\\DTO\\\\/i',
                    '/^Racketmanager\\\\Presentation\\\\Rest\\\\DTO\\\\/i',
                    '/^Racketmanager\\\\Domain\\\\DTO\\\\(Admin|Rest)\\\\/i',
                ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'domain.no_stdclass',
                'Domain code must not reference or instantiate stdClass',
                'Domain aggregates, entities and contracts must use typed Value Objects or Domain DTOs; stdClass is forbidden in the domain layer (audit backlog Step 3, P3).',
                [ self::DOMAIN ],
                Rule_Kind::FORBIDDEN_CLASS_REFERENCE,
                [ 'stdClass' ],
                Rule_Mode::STRICT,
                [
                    self::DOMAIN . 'Value_Objects/Json_Encoder.php',
                    self::DOMAIN . 'Scoring/Set_Normalizer.php',
                ]
            ),
            new Layer_Rule(
                'domain.no_clock_reads',
                'Domain code must not read the current time (new DateTime* without a fixed argument, time(), date()/gmdate() without a timestamp, relative strtotime(), current_time())',
                'Take the time as a DateTimeImmutable parameter supplied by the Application layer from Domain\\Ports\\Clock_Interface (audit 2026-12 N-10, DOM-7).',
                [ self::DOMAIN ],
                Rule_Kind::CLOCK_READ,
                [],
                Rule_Mode::STRICT
            ),
        ];
    }

    /**
     * @return array<int, Layer_Rule>
     */
    private static function application(): array {
        return [
            new Layer_Rule(
                'application.no_wpdb',
                'Application code must not touch $wpdb',
                'Persistence belongs in Repositories/; inject a Domain bounded-context port (audit L7).',
                [ self::APPLICATION ],
                Rule_Kind::FORBIDDEN_VARIABLE,
                [ 'wpdb' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'application.no_global_racketmanager',
                'Application and Domain code must not use the global $racketmanager service locator',
                'Inject the collaborator through the constructor via the container providers (audit L5).',
                [ self::APPLICATION, self::DOMAIN ],
                Rule_Kind::FORBIDDEN_GLOBAL,
                [ 'racketmanager' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'application.no_superglobals',
                'Application code must not read superglobals',
                'Parse HTTP input in Infrastructure/Wordpress/Request and pass a typed query/command (audit §5).',
                [ self::APPLICATION ],
                Rule_Kind::FORBIDDEN_VARIABLE,
                self::SUPERGLOBALS,
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'application.no_concrete_repositories',
                'Application code must depend on Domain repository ports, never on concrete repositories',
                'Type-hint the Domain repository port and bind the implementation in a *_Service_Provider (audit §4).',
                [ self::APPLICATION ],
                Rule_Kind::FORBIDDEN_CLASS_REFERENCE,
                [ '/^Racketmanager\\\\Repositories\\\\(?!Interfaces\\\\)/i' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'application.no_presentation_imports',
                'Application code must not depend on Presentation or Admin classes',
                'Backlog P2-11: return application DTOs from handlers and apply presenters in the shortcode/admin adapters (audit §5).',
                [ self::APPLICATION ],
                Rule_Kind::FORBIDDEN_DEPENDENCY,
                [ self::PRESENTATION_OR_ADMIN ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'application.no_concrete_services',
                'Application code must depend on ports, never on concrete Services\* classes',
                'Backlog 2026-11 P2-7: declare an Application/<Context>/Ports/*_Interface, bind the service to it in a *_Service_Provider and type-hint the port (audit 2026-11, N1).',
                [ self::APPLICATION ],
                Rule_Kind::FORBIDDEN_DEPENDENCY,
                [ self::CONCRETE_SERVICES ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'application.no_util_static',
                'Application code must not call Util / Util_Lookup statics',
                'Backlog 2026-11 P3-16: call domain/application lookups or ports directly instead of the Util grab-bag (audit 2026-11, D4, P3-16 done).',
                [ self::APPLICATION ],
                Rule_Kind::FORBIDDEN_STATIC_CALL,
                [ 'classes' => [ 'Racketmanager\Util\Util', 'Racketmanager\Util\Util_Lookup' ] ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'application.no_global_wp',
                'Application, Services, Presentation and Repositories code must not read the WordPress globals $wp, $wp_query, $post or $current_user',
                'Backlog 2026-11 P1-2: inject Application/Ports/Query_Vars_Interface (Infrastructure/Wordpress/Request/Wp_Query_Vars) or pass the resolved value in from the adapter (audit 2026-11, N6).',
                [ self::APPLICATION, self::SERVICES, self::PRESENTATION, self::REPOSITORIES ],
                Rule_Kind::FORBIDDEN_GLOBAL,
                self::WORDPRESS_GLOBALS,
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'application.no_request_parsing',
                'Application code must not call WordPress HTTP parsing or sanitization functions (sanitize_*, wp_unslash, shortcode_atts, absint, wp_get_referer, wp_strip_all_tags)',
                'Parse and sanitize HTTP/shortcode inputs in Infrastructure/Wordpress/Request adapters and pass pure DTOs into Application commands and queries.',
                [ self::APPLICATION ],
                Rule_Kind::FORBIDDEN_FUNCTION_CALL,
                self::REQUEST_PARSING_FUNCTIONS,
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'application.no_outer_layer_imports',
                'Application code must not depend on outer layers (Infrastructure, Admin, Rest, Public) or the RacketManager god class',
                'Move request DTOs and result DTOs to where Application may depend on them or map at the boundary, and invert outer-layer dependencies through ports (audit 2026-12 P1-7, APP-3).',
                [ self::APPLICATION ],
                Rule_Kind::FORBIDDEN_DEPENDENCY,
                self::APPLICATION_FORBIDDEN_OUTER,
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'application.no_wordpress_functions',
                'Application code must not call WordPress runtime functions',
                'Route WordPress runtime calls (translation, options, hooks, scheduling, URLs) through domain/application ports (audit 2026-12 P1, APP-4).',
                [ self::APPLICATION ],
                Rule_Kind::FORBIDDEN_FUNCTION_CALL,
                self::WORDPRESS_FUNCTIONS,
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'application.no_translation_calls',
                'Application code must not call WordPress translation functions (__, _e, _n, _x, esc_html__, esc_attr__, esc_html_e)',
                'Return typed error enums/exceptions and map them to literal __() strings in presenters or mail templates (ADR docs/adr-0001-translation-policy.md, audit 2026-12 N-4/N-6, APP-4).',
                [ self::APPLICATION ],
                Rule_Kind::FORBIDDEN_FUNCTION_CALL,
                [ '__', '_e', '_n', '_x', 'esc_html__', 'esc_attr__', 'esc_html_e' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'application.no_wordpress_heavy_class',
                'Application classes must not make more than 5 non-translation WordPress function calls',
                'Route options through Application/Ports/Option_Gateway_Interface, time through Domain/Ports/Clock_Interface and other runtime calls through a port; Auth_Service is removed separately by N-3 (audit 2026-12 N-12, APP-4).',
                [ self::APPLICATION ],
                Rule_Kind::MAX_FUNCTION_CALLS_PER_CLASS,
                self::WORDPRESS_FUNCTIONS,
                Rule_Mode::STRICT,
                [],
                5,
                [ '__', '_e', '_n', '_x', 'esc_html__', 'esc_attr__', 'esc_html_e' ]
            ),
            new Layer_Rule(
                'application.no_wordpress_classes',
                'Application code must not reference WordPress core classes (WP_Error, WP_User, WP_Post, WP_Query)',
                'Replace WP_Error with exceptions or Result types, and use Domain entities or DTOs instead of WordPress core objects (audit 2026-12 P1, APP-8).',
                [ self::APPLICATION ],
                Rule_Kind::FORBIDDEN_CLASS_REFERENCE,
                self::WORDPRESS_CLASSES,
                Rule_Mode::STRICT
            ),
        ];
    }

    /**
     * @return array<int, Layer_Rule>
     */
    private static function services_and_repositories(): array {
        return [
            new Layer_Rule(
                'services.no_wpdb',
                'Services must not run raw $wpdb queries',
                'Persistence belongs in Repositories/; inject a Domain repository port (e.g. Player_Statistics_Repository_Interface) or add a transaction-owning repository method such as Team_Repository::save_with_players() (audit L7, P2-6 done).',
                [ self::SERVICES ],
                Rule_Kind::FORBIDDEN_VARIABLE,
                [ 'wpdb' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'services.no_global_racketmanager',
                'Services, Infrastructure, Presentation, Admin, Rest, Public code, Public_Api and Admin.php must not use the global $racketmanager service locator',
                'Inject the collaborator through the container provider instead of global $racketmanager / $GLOBALS[\'racketmanager\'] (audit L5, P3-12 done).',
                [ self::SERVICES, self::INFRASTRUCTURE, self::PRESENTATION, self::ADMIN, self::REST, self::SRC . 'Public_Api.php', self::SRC . 'Admin.php' ],
                Rule_Kind::FORBIDDEN_GLOBAL,
                [ 'racketmanager' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'services.no_presentation_imports',
                'Services must not depend on Presentation or Admin classes',
                'Backlog P2-11: keep presenters in the adapters; services return domain objects or application DTOs (audit §5).',
                [ self::SERVICES ],
                Rule_Kind::FORBIDDEN_DEPENDENCY,
                [ self::PRESENTATION_OR_ADMIN ],
                Rule_Mode::STRICT,
                [ self::SERVICES . 'Container/Container_Bootstrap.php' ]
            ),
            new Layer_Rule(
                'services.no_concrete_repositories',
                'Services code must depend on Domain repository ports, never on concrete repositories',
                'Type-hint the Domain repository port and bind the implementation in a *_Service_Provider (audit §4).',
                [ self::SERVICES ],
                Rule_Kind::FORBIDDEN_CLASS_REFERENCE,
                [ '/^Racketmanager\\\\Repositories\\\\(?!Interfaces\\\\)/i' ],
                Rule_Mode::STRICT,
                [ self::SERVICES . 'Container/' ]
            ),
            new Layer_Rule(
                'repositories.no_service_imports',
                'Repositories must not depend on Services',
                'Repositories depend on Domain and ports only; compose relations and championships in the calling service or a composition adapter above the repository (audit §5, backlog 2026-12 P1-3).',
                [ self::REPOSITORIES, self::INFRASTRUCTURE . 'Persistence/' ],
                Rule_Kind::FORBIDDEN_DEPENDENCY,
                [ '/^Racketmanager\\\\Services\\\\/i' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'services.no_superglobals',
                'Services, Repositories and Presentation code must not read superglobals',
                'Backlog 2026-11 P1-1: parse HTTP input in Infrastructure/Wordpress/Request and pass typed values into the service (audit 2026-11, N5).',
                [ self::SERVICES, self::REPOSITORIES, self::PRESENTATION ],
                Rule_Kind::FORBIDDEN_VARIABLE,
                self::SUPERGLOBALS,
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'services.no_wordpress_hooks',
                'Services, Application, Presentation and Repositories code must not register WordPress hooks, shortcodes, widgets, rewrites or REST routes',
                'Backlog 2026-11 P1-1: move the registration into a driving adapter under Infrastructure/Wordpress/ (Login, Rewrites, Widget) and leave the service with the behaviour only (audit 2026-11, N5).',
                [ self::SERVICES, self::APPLICATION, self::PRESENTATION, self::REPOSITORIES ],
                Rule_Kind::FORBIDDEN_FUNCTION_CALL,
                self::WORDPRESS_HOOK_FUNCTIONS,
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'services.no_wp_error',
                'Services must not reference WP_Error (new, type hint, instanceof, use)',
                'Throw a typed exception (e.g. Domain\Shared\Validation_Failed_Exception) and let the driving adapter catch it (audit 2026-12 N-2, APP-8).',
                [ self::SERVICES ],
                Rule_Kind::FORBIDDEN_CLASS_REFERENCE,
                [ 'WP_Error' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'services.no_direct_notification_calls',
                'Services must not call notification services directly (send_result_notification, send_result_error_notification, notify_withdrawn_team)',
                'Dispatch a domain event through Domain_Event_Dispatcher_Interface and let an Application listener send the notification (audit 2026-12 N-8, APP-10).',
                [ self::SERVICES ],
                Rule_Kind::FORBIDDEN_METHOD_CALL,
                [ 'send_result_notification', 'send_result_error_notification', 'notify_withdrawn_team' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'repositories.no_php_serialize',
                'Production code across all layers must not use PHP serialization functions (serialize, unserialize, maybe_serialize, maybe_unserialize)',
                'Persist semi-structured custom table data as JSON (wp_json_encode/json_decode/Json_Column) and domain events using Domain_Event_Serializer; PHP serialization is strictly forbidden in custom persistence, queues, services, and controllers outside dedicated one-time migration services (audit backlog Step 4).',
                [ self::SRC ],
                Rule_Kind::FORBIDDEN_FUNCTION_CALL,
                [ 'serialize', 'unserialize', 'maybe_serialize', 'maybe_unserialize' ],
                Rule_Mode::STRICT,
                [ self::INFRASTRUCTURE . 'Migration/Serialized_Data_Migration_Service.php' ]
            ),
            new Layer_Rule(
                'repositories.no_global_wpdb',
                'Repositories must not declare global $wpdb',
                'Inject $wpdb into repositories through constructor injection via the container (audit 2026-12 P1-5, INF-3).',
                [ self::REPOSITORIES ],
                Rule_Kind::FORBIDDEN_GLOBAL,
                [ 'wpdb' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'repositories.require_wpdb_injection',
                'Repository, query and migration-service constructors must declare wpdb as a required parameter (not nullable, no default)',
                'Declare `wpdb $wpdb` (no `?`, no `|null`, no `= null`) and let the container pass Core_Service_Provider::resolve_wpdb() (audit 2026-12 P1-5, INF-3).',
                [ self::REPOSITORIES, self::INFRASTRUCTURE . 'Migration/' ],
                Rule_Kind::FORBIDDEN_OPTIONAL_CONSTRUCTOR_PARAM_TYPE,
                [ 'wpdb' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'repositories.no_wpdb_connection_fallback',
                'Repositories must not fall back to Wpdb_Connection; the container is the only composition root',
                'Use the injected wpdb; the only global read is Wpdb_Connection::current() via Core_Service_Provider::resolve_wpdb() (audit 2026-12 P1-5, INF-3).',
                [ self::REPOSITORIES ],
                Rule_Kind::FORBIDDEN_DEPENDENCY,
                [ '/(^|\\\\)Wpdb_Connection$/i' ],
                Rule_Mode::STRICT
            ),
        ];
    }

    /**
     * @return array<int, Layer_Rule>
     */
    private static function delivery(): array {
        return [
            new Layer_Rule(
                'infrastructure.superglobals_only_in_request',
                'Infrastructure code outside of Infrastructure/Wordpress/Request/ must not read superglobals',
                'Read HTTP input only through dedicated request parsers in Infrastructure/Wordpress/Request/ (audit 2026-12 P1-2, INF-2).',
                [ self::INFRASTRUCTURE ],
                Rule_Kind::FORBIDDEN_VARIABLE,
                self::SUPERGLOBALS,
                Rule_Mode::STRICT,
                [ self::INFRASTRUCTURE . 'Wordpress/Request/' ]
            ),
            new Layer_Rule(
                'presentation.no_concrete_services',
                'Presentation code must depend on Application ports, never on concrete Services\* classes',
                'Type-hint Application query/command ports instead of concrete Services classes (audit 2026-12 P1-6, APP-5).',
                [ self::PRESENTATION ],
                Rule_Kind::FORBIDDEN_DEPENDENCY,
                [ self::CONCRETE_SERVICES ],
                Rule_Mode::STRICT,
                [ 'src/php/Presentation/Presentation_Service_Provider.php' ]
            ),
            new Layer_Rule(
                'presentation.no_repository_ports',
                'Presentation presenters must not depend on repositories or repository ports',
                'Pass read models or view models from Application queries into presenters instead of injecting repository ports (audit 2026-12 P1, DEL-3).',
                [ self::PRESENTATION . 'Presenters/' ],
                Rule_Kind::FORBIDDEN_DEPENDENCY,
                self::REPOSITORY_PORTS,
                Rule_Mode::STRICT
            ),
        ];
    }

    /**
     * @return array<int, Layer_Rule>
     */
    private static function cross_cutting(): array {
        return [
            new Layer_Rule(
                'all.no_legacy_helper_calls',
                'Layered code must not call retired root helper functions (get_league, get_event, get_team, get_club, get_player, get_league_team, get_user, get_message, seo_url, un_seo_url, get_*_repository_for_helpers, get_*_query_service)',
                'Use Public_Api, the Domain repository ports, *_Query_Service, or Domain\Shared\Seo_Slug; helpers were retired in v11.0 (audit L6, P2-7, Item 17 done).',
                [ self::SRC ],
                Rule_Kind::FORBIDDEN_FUNCTION_CALL,
                self::LEGACY_HELPERS,
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'all.no_deprecated_helper_calls',
                'Nothing may call a retired helper (get_match, get_rubber, get_competition, match_add_players, get_club_role, to_legacy_user)',
                'Use Public_Api, the repository ports, or domain services; helpers were retired in v11.0 (audit §6.2).',
                [ self::SRC, self::TEMPLATES ],
                Rule_Kind::FORBIDDEN_FUNCTION_CALL,
                self::DEPRECATED_HELPERS,
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'all.no_deprecated_template_includes',
                'No code may include the deprecated root-level match templates removed in v11.0',
                'Use the current application views; the deprecated root-level match templates were removed in v11.0.',
                [],
                Rule_Kind::FORBIDDEN_INCLUDE,
                [
                    '/(?:^|\/)templates\/match(?:-list|-teams|-teams-result)?\.php$/',
                    '/^\/?match(?:-list|-teams|-teams-result)?\.php$/',
                ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'all.no_get_instance_outside_bootstrap',
                'Only the composition root may call Admin::get_instance()',
                'Resolve the dependency from the container in the entry point (Plugin_Bootstrap) and pass it in (audit L5).',
                [ self::SRC ],
                Rule_Kind::FORBIDDEN_STATIC_CALL,
                [
                    'classes' => [ 'Racketmanager\Admin' ],
                    'methods' => [ 'get_instance' ],
                ],
                Rule_Mode::STRICT,
                [ self::INFRASTRUCTURE . 'Wordpress/Bootstrap/', self::SRC . 'Admin.php' ]
            ),
            new Layer_Rule(
                'all.no_racketmanager_singleton',
                'The retired Racketmanager\\RacketManager singleton/service locator must not be referenced again',
                'Inject the specific port or Option_Service via the constructor and bind it in a *_Service_Provider; use Public_Api for the external surface (audit DEL-1, DEL-6, P2-4).',
                [ self::SRC, self::TEMPLATES ],
                Rule_Kind::FORBIDDEN_CLASS_REFERENCE,
                [ 'Racketmanager\\RacketManager' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'all.no_alias_class_references',
                'No code may reference a retired or transitional class alias outside its compatibility shim',
                'Reference the canonical PSR-4 target class listed in Alias_Map; compatibility aliases are only retained in their documented shims (audit §6.1).',
                [ self::SRC, self::TEMPLATES ],
                Rule_Kind::FORBIDDEN_CLASS_REFERENCE,
                Alias_Map::alias_names(),
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'all.strict_types',
                'Every src/php file declares strict_types=1',
                'Add `declare( strict_types=1 );` directly after the opening `<?php` tag; coerce at the call site with explicit casts rather than loosening declared types (audit L12, P1-5 done).',
                [ self::SRC ],
                Rule_Kind::REQUIRE_STRICT_TYPES,
                [],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'all.no_extract',
                'Renderers must not use extract() to build template scope',
                'Backlog P3-14: pass an explicit $vm view model to the template instead of extract() (audit L11).',
                [ self::SRC ],
                Rule_Kind::FORBIDDEN_FUNCTION_CALL,
                [ 'extract' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'all.no_wp_redirect',
                'Production code must not call wp_redirect(); redirects go through wp_safe_redirect()',
                'Use wp_safe_redirect( $url, 302 ) followed by termination (exit / terminate()); wp_redirect() accepts any host and enables open redirects (audit 2026-12-16 N-11).',
                [ self::SRC ],
                Rule_Kind::FORBIDDEN_FUNCTION_CALL,
                [ 'wp_redirect' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'all.no_fallback_construction',
                'Collaborators (services, repositories, presenters, handlers, adapters, factories, gateways, …) must be injected, not constructed as a `?? new` / `??= new` fallback',
                'Backlog 2026-11 P2-8: make the constructor parameter required and let Simple_Container autowire it; delete the nullable default and the fallback (audit 2026-11, N2).',
                [ self::SRC ],
                Rule_Kind::FORBIDDEN_FALLBACK_NEW,
                [ self::PLUGIN_COLLABORATORS ],
                Rule_Mode::STRICT,
                [ self::SERVICES . 'Container/', self::INFRASTRUCTURE . 'Wordpress/Bootstrap/' ]
            ),
            new Layer_Rule(
                'all.no_literal_container_keys',
                'Container ids must be ::class constants, not string keys ($c->get(\'league_service\'), $container->set(\'x\', …), $this->container->get(\'y\'))',
                'Backlog 2026-11 P2-9: register and resolve by Fully_Qualified::class (or an *_Interface::class port) and keep alias() only as a documented BC bridge until the last string consumer moves (audit 2026-11, N3).',
                [ self::SRC ],
                Rule_Kind::FORBIDDEN_LITERAL_CONTAINER_KEY,
                [
                    'receivers' => self::CONTAINER_RECEIVERS,
                    'methods'   => self::CONTAINER_METHODS,
                ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'all.no_status_form_literals',
                'Result status form values (share, walkover_player1/2) must come from Fixture_Result_Status, not string literals',
                'Build a Fixture_Result_Status (from_stored / from_form_value) and compare or emit it with to_form_value(); only the value object, the Fixture_Status enum and form-option presenters may spell the values.',
                [
                    self::APPLICATION,
                    self::DOMAIN . 'Fixture/',
                    self::SERVICES . 'Fixture/',
                    self::SERVICES . 'Result/',
                    self::SERVICES . 'Validator/',
                    self::INFRASTRUCTURE . 'Wordpress/Request/Fixture/',
                ],
                Rule_Kind::FORBIDDEN_STRING_LITERAL,
                [ 'walkover_player1', 'walkover_player2' ],
                Rule_Mode::STRICT,
                [
                    self::DOMAIN . 'Fixture/Fixture_Result_Status.php',
                    self::INFRASTRUCTURE . 'Wordpress/Request/Fixture/Fixture_Status_Update_Request.php',
                ]
            ),
            new Layer_Rule(
                'all.no_status_share_literal',
                'The \'share\' status form value must come from Fixture_Result_Status, not a string literal, in core status code',
                'Use Fixture_Result_Status::is_shared() / to_form_value(). Array keys and dimensions (custom[\'share\'], dummy-player \'share\' keys) are data keys and are ignored; matching is case-insensitive.',
                [
                    self::APPLICATION,
                    self::DOMAIN . 'Fixture/',
                    self::SERVICES . 'Fixture/',
                    self::SERVICES . 'Result/',
                    self::SERVICES . 'Validator/',
                    self::INFRASTRUCTURE . 'Wordpress/Request/Fixture/',
                ],
                Rule_Kind::FORBIDDEN_STRING_LITERAL,
                [ 'share' ],
                Rule_Mode::STRICT,
                [
                    self::DOMAIN . 'Fixture/Fixture_Result_Status.php',
                    self::INFRASTRUCTURE . 'Wordpress/Request/Fixture/Fixture_Status_Update_Request.php',
                ]
            ),
            new Layer_Rule(
                'all.no_literal_resolve_service',
                'resolve_service() ids must be ::class constants, not string keys ($this->resolve_service(\'service\'))',
                'Backlog P2-9: resolve services by Fully_Qualified::class (or an *_Interface::class port).',
                [ self::SRC ],
                Rule_Kind::FORBIDDEN_LITERAL_CONTAINER_KEY,
                [
                    'receivers' => [ '*' ],
                    'methods'   => [ 'resolve_service' ],
                ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'all.no_test_seams',
                'Production classes across all layers must not declare public test seams (explicit test-only docblock markers, or methods that reset singleton/container static state)',
                'Backlog P5: isolate testing state using test helpers (e.g. Test_Lifecycle_Resetter) rather than adding public test seams to production code; only approved bootstrap infrastructure boundaries may declare @internal seams.',
                [ self::SRC ],
                Rule_Kind::FORBIDDEN_METHOD_DECLARATION,
                [
                    'allowed' => [
                        'Racketmanager\Infrastructure\Wordpress\Bootstrap\Plugin_Bootstrap::reset',
                        'Racketmanager\Infrastructure\Wordpress\Bootstrap\Plugin_Bootstrap::set_container',
                        'Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher::set_container',
                    ],
                ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'all.no_globals_rendering_state',
                'Production code and templates must not read or write $GLOBALS[\'event\'|\'league\'|\'racketmanager_*\'] (or declare global $event / $league), or use non-literal $GLOBALS keys',
                'Resolve the id from shortcode attributes or query vars, pass context as an argument, and inject collaborators instead of test-callback globals (audit 2026-12 P1-5, DEL-2).',
                [ self::SRC, self::TEMPLATES ],
                Rule_Kind::FORBIDDEN_GLOBAL,
                [ 'event', 'league', 'racketmanager_*', '{expr}' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'all.no_globals_write',
                'Code across all layers must not write to $GLOBALS outside the composition root',
                'Inject dependencies or state through constructor injection or return values instead of writing to $GLOBALS (audit 2026-12 P1-5, DEL-2).',
                [ self::SRC ],
                Rule_Kind::FORBIDDEN_GLOBALS_WRITE,
                [],
                Rule_Mode::STRICT,
                [ self::INFRASTRUCTURE . 'Wordpress/Bootstrap/' ]
            ),
            new Layer_Rule(
                'templates.no_globals_or_db',
                'Templates must not read $wpdb or superglobals',
                'Compute values in controllers/services or resolve via container instead of accessing $wpdb or superglobals directly (audit L10).',
                [ self::TEMPLATES ],
                Rule_Kind::FORBIDDEN_VARIABLE,
                [ 'wpdb', ...self::SUPERGLOBALS ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'templates.no_global_racketmanager',
                'Templates must not use the global $racketmanager service locator',
                'Resolve services via the container (Plugin_Bootstrap::container() / Template_Tag_Dispatcher::container()) or pass through $vm (audit L10).',
                [ self::TEMPLATES ],
                Rule_Kind::FORBIDDEN_GLOBAL,
                [ 'racketmanager' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'templates.no_do_shortcode',
                'Templates must not invoke do_shortcode directly',
                'Dispatch shortcodes via Template_Tag_Dispatcher::render() or pass formatted output via $vm; direct do_shortcode() bypasses the presentation pipeline and template tag dispatcher.',
                [ self::TEMPLATES ],
                Rule_Kind::FORBIDDEN_FUNCTION_CALL,
                [ 'do_shortcode' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'templates.no_legacy_helper_calls',
                'Templates must not call the root helper functions',
                'Backlog P1-5a: pass the resolved entity / slug through the view model instead of calling get_league()/seo_url() in the template (audit L6).',
                [ self::TEMPLATES ],
                Rule_Kind::FORBIDDEN_FUNCTION_CALL,
                self::LEGACY_HELPERS,
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'templates.require_vm',
                'Every template reads its data from the $vm view model',
                'Backlog 2026-11 P2-11: build a view model in the controller / shortcode adapter and render through Template_Scope so the template only touches $vm (audit 2026-11, N10).',
                [ self::TEMPLATES ],
                Rule_Kind::REQUIRE_VARIABLE,
                [ 'vm' ],
                Rule_Mode::STRICT,
                self::STATIC_AND_WP_TEMPLATES
            ),
            new Layer_Rule(
                'templates.no_unresolved_function_calls',
                'Templates must not call undefined functions (only PHP built-ins, WordPress core, plugin-declared functions and allowlisted theme functions are allowed)',
                'Wrap theme functions in function_exists() or pass data via $vm instead of calling bare functions (audit 2026-12 P0-7).',
                [ self::TEMPLATES ],
                Rule_Kind::UNRESOLVED_FUNCTION_CALL,
                [
                    'allow' => self::THEME_FUNCTIONS,
                ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'templates.no_vars_fallback',
                'Templates must not use null-coalescing fallbacks to bare variables or $vars',
                'Provide all required template data via properties or methods on $vm instead of ?? fallbacks (audit 2026-12 P1-4, DEL-5).',
                [ self::TEMPLATES ],
                Rule_Kind::FORBIDDEN_COALESCE_FALLBACK,
                [ 'allow' => [ 'vm', 'this' ] ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'admin.no_template_require',
                'Admin screens must not require templates/admin/* inline',
                'Backlog P2-9: migrate the screen to Admin/Controllers/* + PRG and render through Php_View_Renderer with a $vm (audit L9).',
                [ self::ADMIN ],
                Rule_Kind::FORBIDDEN_INCLUDE,
                [ '*templates/admin/*' ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'admin.no_admin_display_inheritance',
                'Admin screens must not extend the legacy Admin_Display base class',
                'Backlog 2026-11 P2-10: convert the screen to a final readonly bridge using Completes_Admin_Requests plus a per-view *_Admin_Controller (the P2-9 pattern) (audit 2026-11, N7).',
                [ self::ADMIN ],
                Rule_Kind::FORBIDDEN_CLASS_REFERENCE,
                [
                    'classes'  => [ 'Racketmanager\Admin\Admin_Display' ],
                    'contexts' => [ 'extends' ],
                ],
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'admin.no_superglobals',
                'Admin code must not read superglobals',
                'Read HTTP input through Infrastructure/Wordpress/Request/ parsers and pass typed Request DTOs into Admin controllers (audit 2026-12 P1-2, INF-2).',
                [ self::ADMIN ],
                Rule_Kind::FORBIDDEN_VARIABLE,
                self::SUPERGLOBALS,
                Rule_Mode::STRICT
            ),
            new Layer_Rule(
                'admin.no_concrete_services',
                'Admin code must depend on Application ports, never on concrete Services\* classes',
                'Type-hint Application query/command ports instead of concrete Services classes (audit 2026-12 P1-6, APP-5).',
                [ self::ADMIN ],
                Rule_Kind::FORBIDDEN_DEPENDENCY,
                [ self::CONCRETE_SERVICES ],
                Rule_Mode::STRICT,
                [ 'src/php/Admin/Admin_Screens_Service_Provider.php' ]
            ),
            new Layer_Rule(
                'templates.no_path_require',
                'Templates must not include or require other files (one violation per include/require node, literal or dynamic target)',
                'Render partials through the template renderer instead of include/require (audit N-9, DEL-5; removal tracked as X-5).',
                [ self::TEMPLATES ],
                Rule_Kind::FORBIDDEN_INCLUDE,
                [ '*' ],
                Rule_Mode::RATCHET
            ),
            new Layer_Rule(
                'templates.no_static_call',
                'Templates must not make static calls (one violation per static call node, any class)',
                'Put the value on $vm or render through the template renderer instead of calling statics (audit N-9, DEL-5; removal tracked as X-5).',
                [ self::TEMPLATES ],
                Rule_Kind::FORBIDDEN_STATIC_CALL,
                [ 'classes' => [ '*' ] ],
                Rule_Mode::RATCHET
            ),
            new Layer_Rule(
                'ports.max_methods',
                'Port interfaces (Domain/**/Ports, Application/Ports, Application/*/Ports) must not declare more than 10 methods',
                'Split the port by consumer use case into narrow interfaces of at most 10 methods; bind each to the same implementation in the provider (audit N-7, P2-1, X-11).',
                [ self::DOMAIN, self::APPLICATION ],
                Rule_Kind::MAX_PORT_METHODS,
                [],
                Rule_Mode::RATCHET,
                [],
                10
            ),
            new Layer_Rule(
                'scanner.parse_error',
                'Every scanned PHP file parses with php-parser',
                'Fix the syntax error; a file that does not parse is invisible to every other guardrail.',
                [],
                Rule_Kind::NO_PARSE_ERRORS,
                [],
                Rule_Mode::STRICT
            ),
        ];
    }
}
