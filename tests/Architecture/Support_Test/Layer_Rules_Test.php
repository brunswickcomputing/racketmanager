<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Architecture\Support_Test;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Tests\Architecture\Rules\Layer_Rules;
use Racketmanager\Tests\Architecture\Support\Name_Pattern;
use Racketmanager\Tests\Architecture\Support\Rule_Evaluator;
use Racketmanager\Tests\Architecture\Support\Rule_Mode;
use Racketmanager\Tests\Architecture\Support\Source_Scanner;
use Racketmanager\Tests\Architecture\Support\Test_Seam_Allowlist;
use Racketmanager\Tests\Architecture\Support\Violation;

/**
 * Proves every catalogue rule can detect a positive case from an in-memory snippet placed inside its
 * scope, and ignores an equivalent clean snippet. A strict rule that reports zero violations on the
 * real tree is only meaningful if it is not vacuous.
 */
final class Layer_Rules_Test extends TestCase {
    /**
     * @return iterable<string, array{0: string, 1: string, 2: string, 3: string}> rule id, path, offending code, expected detail fragment
     */
    public static function positive_cases(): iterable {
        $ns = "<?php\nnamespace Racketmanager\\Domain\\Club;\n";

        yield 'domain.no_wpdb' => [ 'domain.no_wpdb', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f() { global $wpdb; return $wpdb->prefix; } }', '$wpdb' ];
        yield 'domain.no_wpdb via GLOBALS' => [ 'domain.no_wpdb', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f() { return $GLOBALS[\'wpdb\']->prefix; } }', '$wpdb' ];
        yield 'domain.no_outer_layer_imports (use)' => [ 'domain.no_outer_layer_imports', 'src/php/Domain/Club/Club.php', $ns . 'use Racketmanager\Repositories\Club_Repository;' . "\n" . 'class Club {}', 'import Racketmanager\Repositories\Club_Repository' ];
        yield 'domain.no_outer_layer_imports (repository port)' => [ 'domain.no_outer_layer_imports', 'src/php/Domain/Club/Ports/Club_Repository_Interface.php', "<?php\nnamespace Racketmanager\\Domain\\Club\\Ports;\n" . 'use Racketmanager\Repositories\Club_Repository;' . "\n" . 'interface Club_Repository_Interface {}', 'import Racketmanager\Repositories\Club_Repository' ];
        yield 'domain.no_outer_layer_imports (fq new)' => [ 'domain.no_outer_layer_imports', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f() { return new \Racketmanager\Services\Club_Service(); } }', 'new Racketmanager\Services\Club_Service' ];
        yield 'domain.no_outer_layer_imports (type)' => [ 'domain.no_outer_layer_imports', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f( \Racketmanager\Presentation\Presenters\Club_Presenter $p ) {} }', 'Racketmanager\Presentation\Presenters\Club_Presenter' ];
        yield 'domain.no_superglobals' => [ 'domain.no_superglobals', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f() { return $_POST[\'x\']; } }', '$_POST' ];
        yield 'domain.no_wordpress_functions' => [ 'domain.no_wordpress_functions', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f() { return sanitize_text_field( __( "x", "racketmanager" ) ); } }', 'sanitize_text_field()' ];
        yield 'domain.no_wordpress_functions (glob)' => [ 'domain.no_wordpress_functions', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f() { return wp_cache_get( "k" ); } }', 'wp_cache_get()' ];
        yield 'domain.no_wordpress_functions (wp_* family)' => [ 'domain.no_wordpress_functions', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f() { return wp_get_current_user(); } }', 'wp_get_current_user()' ];
        yield 'domain.no_wordpress_functions (sanitize_* family)' => [ 'domain.no_wordpress_functions', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f( $e ) { return sanitize_email( $e ); } }', 'sanitize_email()' ];
        yield 'domain.no_wordpress_functions (esc_* family)' => [ 'domain.no_wordpress_functions', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f() { return esc_html__( "x", "racketmanager" ); } }', 'esc_html__()' ];
        yield 'domain.no_wordpress_functions (meta family)' => [ 'domain.no_wordpress_functions', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f() { return get_user_meta( 1, "k", true ); } }', 'get_user_meta()' ];
        yield 'domain.no_wordpress_functions (_x)' => [ 'domain.no_wordpress_functions', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f() { return _x( "x", "ctx", "racketmanager" ); } }', '_x()' ];
        yield 'domain.no_wordpress_functions (absint)' => [ 'domain.no_wordpress_functions', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f( $v ) { return absint( $v ); } }', 'absint()' ];
        yield 'domain.no_wordpress_functions (maybe_unserialize)' => [ 'domain.no_wordpress_functions', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f( $v ) { return maybe_unserialize( $v ); } }', 'maybe_unserialize()' ];
        yield 'domain.no_wordpress_functions (stripslashes_deep)' => [ 'domain.no_wordpress_functions', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f( $v ) { return stripslashes_deep( $v ); } }', 'stripslashes_deep()' ];
        yield 'domain.no_wordpress_functions (fully qualified)' => [ 'domain.no_wordpress_functions', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f() { return \current_time( "mysql" ); } }', 'current_time()' ];
        yield 'domain.no_util_static' => [ 'domain.no_util_static', 'src/php/Domain/Club/Club.php', $ns . 'use Racketmanager\Util\Util;' . "\n" . 'class Club { function f() { return Util::seo_url( "x" ); } }', 'Racketmanager\Util\Util::seo_url()' ];
        yield 'domain.no_untyped_constructor' => [ 'domain.no_untyped_constructor', 'src/php/Domain/Club/Club.php', $ns . 'class Club { public function __construct( ?object $club = null ) {} }', '__construct($club: ?object)' ];
        yield 'domain.no_untyped_constructor (union)' => [ 'domain.no_untyped_constructor', 'src/php/Domain/Club/Club.php', $ns . 'class Club { public function __construct( Club_DTO|\stdClass|null $club = null ) {} }', 'stdClass' ];
        yield 'domain.no_lenient_from_object (from_object)' => [ 'domain.no_lenient_from_object', 'src/php/Services/Team_Service.php', "<?php\nnamespace Racketmanager\\Services;\nuse Racketmanager\\Domain\\Club\\Club;\nclass Team_Service { function f( \$row ) { return Club::from_object( \$row ); } }", 'Racketmanager\Domain\Club\Club::from_object()' ];
        yield 'domain.no_lenient_from_object (from_array)' => [ 'domain.no_lenient_from_object', 'src/php/Services/Team_Service.php', "<?php\nnamespace Racketmanager\\Services;\nuse Racketmanager\\Domain\\Club\\Club;\nclass Team_Service { function f( array \$data ) { return Club::from_array( \$data ); } }", 'Racketmanager\Domain\Club\Club::from_array()' ];
        yield 'domain.no_lenient_from_object (from_database)' => [ 'domain.no_lenient_from_object', 'src/php/Services/Competition_Service.php', "<?php\nnamespace Racketmanager\\Services;\nuse Racketmanager\\Domain\\Competition\\Competition;\nclass Competition_Service { function f( \$row ) { return Competition::from_database( \$row ); } }", 'Racketmanager\Domain\Competition\Competition::from_database()' ];
        yield 'domain.no_lenient_from_object (non-entity domain file)' => [ 'domain.no_lenient_from_object', 'src/php/Domain/Competition/Scheduling/Schedule_Engine.php', "<?php\nnamespace Racketmanager\\Domain\\Competition\\Scheduling;\nuse Racketmanager\\Domain\\Team\\Team;\nclass Schedule_Engine { function f( \$row ) { return Team::from_object( \$row ); } }", 'Racketmanager\Domain\Team\Team::from_object()' ];
        yield 'domain.no_presentation_dtos (Admin DTO use)' => [ 'domain.no_presentation_dtos', 'src/php/Domain/Club/Club.php', $ns . "use Racketmanager\\Admin\\DTO\\Action_Result_DTO;\nclass Club {}", 'Racketmanager\Admin\DTO\Action_Result_DTO' ];
        yield 'domain.no_presentation_dtos (Rest DTO type)' => [ 'domain.no_presentation_dtos', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f( \\Racketmanager\\Presentation\\Rest\\DTO\\Rest_Match_Response $r ) {} }', 'Racketmanager\Presentation\Rest\DTO\Rest_Match_Response' ];
        yield 'domain.no_presentation_dtos (legacy Domain Admin DTO)' => [ 'domain.no_presentation_dtos', 'src/php/Domain/Club/Club.php', $ns . "use Racketmanager\\Domain\\DTO\\Admin\\Action_Result_DTO;\nclass Club {}", 'Racketmanager\Domain\DTO\Admin\Action_Result_DTO' ];
        yield 'domain.no_presentation_dtos (legacy Domain Rest DTO)' => [ 'domain.no_presentation_dtos', 'src/php/Domain/Club/Club.php', $ns . "use Racketmanager\\Domain\\DTO\\Rest\\Rest_Match_Response;\nclass Club {}", 'Racketmanager\Domain\DTO\Rest\Rest_Match_Response' ];
        yield 'domain.no_stdclass (import)' => [ 'domain.no_stdclass', 'src/php/Domain/Club/Club.php', $ns . "use stdClass;\nclass Club {}", 'import stdClass' ];
        yield 'domain.no_stdclass (new)' => [ 'domain.no_stdclass', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f() { return new \\stdClass(); } }', 'new stdClass' ];
        $clock = fn( string $body ): string => $ns . 'class Club { function f( $ts, $d ) { ' . $body . ' } }';
        yield 'domain.no_clock_reads (new DateTime)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( 'return new \DateTime();' ), 'new DateTime()' ];
        yield 'domain.no_clock_reads (new DateTimeImmutable now)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( "return new \\DateTimeImmutable( 'now' );" ), 'new DateTimeImmutable' ];
        yield 'domain.no_clock_reads (imported today)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', "<?php\nnamespace Racketmanager\\Domain\\Club;\nuse DateTimeImmutable;\nclass Club { function f() { return new DateTimeImmutable( 'today' ); } }", 'new DateTimeImmutable' ];
        yield 'domain.no_clock_reads (relative modifier)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( "return new \\DateTime( '+1 day' );" ), 'new DateTime' ];
        yield 'domain.no_clock_reads (time)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( 'return time();' ), 'time()' ];
        yield 'domain.no_clock_reads (namespaced time)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( 'return \time();' ), 'time()' ];
        yield 'domain.no_clock_reads (gmdate)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( "return gmdate( 'Y-m-d' );" ), 'gmdate()' ];
        yield 'domain.no_clock_reads (date)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( "return date( 'Y' );" ), 'date()' ];
        yield 'domain.no_clock_reads (strtotime now)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( "return strtotime( 'now' );" ), 'strtotime()' ];
        yield 'domain.no_clock_reads (weekday)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( "return new \\DateTime( 'monday' );" ), 'new DateTime' ];
        yield 'domain.no_clock_reads (unsigned unit)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( "return strtotime( '1 week' );" ), 'strtotime()' ];
        yield 'domain.no_clock_reads (time only)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( "return new \\DateTime( '10:00' );" ), 'new DateTime' ];
        yield 'domain.no_clock_reads (yearless)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( "return new \\DateTime( 'January 1' );" ), 'new DateTime' ];
        yield 'domain.no_clock_reads (null ctor arg)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( 'return new \\DateTimeImmutable( null );' ), 'new DateTimeImmutable' ];
        yield 'domain.no_clock_reads (null timestamp)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( "return gmdate( 'Y', null );" ), 'gmdate()' ];
        yield 'domain.no_clock_reads (date_create)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( 'return date_create();' ), 'date_create()' ];
        yield 'domain.no_clock_reads (date_create_immutable now)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( "return date_create_immutable( 'now' );" ), 'date_create_immutable()' ];
        yield 'domain.no_clock_reads (current_time)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( "return current_time( 'mysql' );" ), 'current_time()' ];
        yield 'domain.no_clock_reads (named timezone only)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( "return new \\DateTimeImmutable( timezone: new \\DateTimeZone( 'UTC' ) );" ), 'new DateTimeImmutable' ];
        yield 'domain.no_clock_reads (named datetime now reordered)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( "return new \\DateTime( timezone: \$tz, datetime: 'now' );" ), 'new DateTime' ];
        yield 'domain.no_clock_reads (named date_create timezone only)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( 'return date_create_immutable( timezone: $tz );' ), 'date_create_immutable()' ];
        yield 'domain.no_clock_reads (named gmdate null timestamp)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( "return gmdate( timestamp: null, format: 'Y' );" ), 'gmdate()' ];
        yield 'domain.no_clock_reads (named gmdate format only)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( "return gmdate( format: 'Y' );" ), 'gmdate()' ];
        yield 'domain.no_clock_reads (named strtotime null base)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( "return strtotime( baseTimestamp: null, datetime: 'now' );" ), 'strtotime()' ];
        yield 'domain.no_clock_reads (named strtotime no datetime)' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock( 'return strtotime( baseTimestamp: null );' ), 'strtotime()' ];
        yield 'domain.no_stdclass (type)' => [ 'domain.no_stdclass', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f( \\stdClass $obj ) {} }', 'stdClass' ];

        $app = "<?php\nnamespace Racketmanager\\Application\\Club\\Handlers;\n";
        yield 'application.no_wpdb' => [ 'application.no_wpdb', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f() { global $wpdb; } }', '$wpdb' ];
        yield 'application.no_global_racketmanager' => [ 'application.no_global_racketmanager', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f() { global $racketmanager; } }', 'global $racketmanager' ];
        yield 'application.no_global_racketmanager (domain, GLOBALS)' => [ 'application.no_global_racketmanager', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f() { return $GLOBALS[\'racketmanager\']; } }', "\$GLOBALS['racketmanager']" ];
        yield 'application.no_superglobals' => [ 'application.no_superglobals', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f() { return $_SERVER[\'REQUEST_URI\']; } }', '$_SERVER' ];
        yield 'application.no_concrete_repositories (use)' => [ 'application.no_concrete_repositories', 'src/php/Application/Club/Handlers/H.php', $app . 'use Racketmanager\Repositories\Club_Repository;' . "\n" . 'class H {}', 'Racketmanager\Repositories\Club_Repository' ];
        yield 'application.no_concrete_repositories (new)' => [ 'application.no_concrete_repositories', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f() { return new \Racketmanager\Repositories\Club_Repository(); } }', 'new Racketmanager\Repositories\Club_Repository' ];
        yield 'application.no_presentation_imports' => [ 'application.no_presentation_imports', 'src/php/Application/Club/Handlers/H.php', $app . 'use Racketmanager\Presentation\Presenters\Club_Presenter;' . "\n" . 'class H {}', 'depends on Racketmanager\Presentation\Presenters\Club_Presenter' ];
        yield 'application.no_presentation_imports (fq new, no use)' => [ 'application.no_presentation_imports', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f() { return new \Racketmanager\Presentation\Presenters\Club_Presenter(); } }', 'depends on Racketmanager\Presentation\Presenters\Club_Presenter' ];
        yield 'application.no_presentation_imports (top-level Admin class)' => [ 'application.no_presentation_imports', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f( \Racketmanager\Admin $a ) {} }', 'depends on Racketmanager\Admin' ];
        yield 'application.no_request_parsing (sanitize_*)' => [ 'application.no_request_parsing', 'src/php/Application/Club/Commands/C.php', $app . 'class C { function f( $p ) { return sanitize_text_field( $p ); } }', 'sanitize_text_field()' ];
        yield 'application.no_request_parsing (wp_unslash)' => [ 'application.no_request_parsing', 'src/php/Application/Club/Commands/C.php', $app . 'class C { function f( $p ) { return wp_unslash( $p ); } }', 'wp_unslash()' ];
        yield 'application.no_request_parsing (shortcode_atts)' => [ 'application.no_request_parsing', 'src/php/Application/Club/Queries/Q.php', $app . 'class Q { function f( $a ) { return shortcode_atts( [], $a ); } }', 'shortcode_atts()' ];
        yield 'application.no_request_parsing (absint)' => [ 'application.no_request_parsing', 'src/php/Application/Club/Queries/Q.php', $app . 'class Q { function f( $v ) { return absint( $v ); } }', 'absint()' ];
        yield 'application.no_request_parsing (wp_get_referer)' => [ 'application.no_request_parsing', 'src/php/Application/Club/Queries/Q.php', $app . 'class Q { function f() { return wp_get_referer(); } }', 'wp_get_referer()' ];
        yield 'application.no_request_parsing (wp_strip_all_tags)' => [ 'application.no_request_parsing', 'src/php/Application/Club/Queries/Q.php', $app . 'class Q { function f( $s ) { return wp_strip_all_tags( $s ); } }', 'wp_strip_all_tags()' ];
        yield 'application.no_translation_calls (__)' => [ 'application.no_translation_calls', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f() { return __( "x", "racketmanager" ); } }', '__()' ];
        yield 'application.no_translation_calls (_n)' => [ 'application.no_translation_calls', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f( $n ) { return _n( "a", "b", $n, "racketmanager" ); } }', '_n()' ];
        yield 'application.no_translation_calls (esc_html__)' => [ 'application.no_translation_calls', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f() { return esc_html__( "x", "racketmanager" ); } }', 'esc_html__()' ];

        $svc = "<?php\nnamespace Racketmanager\\Services;\n";
        yield 'services.no_wpdb' => [ 'services.no_wpdb', 'src/php/Services/Team_Service.php', $svc . 'class Team_Service { function f() { global $wpdb; $wpdb->query( "x" ); } }', '$wpdb' ];
        yield 'services.no_global_racketmanager' => [ 'services.no_global_racketmanager', 'src/php/Infrastructure/Wordpress/Rest/Rest_Resources.php', "<?php\nnamespace Racketmanager\\Rest;\n" . 'class R { function f() { global $racketmanager; } }', 'global $racketmanager' ];
        yield 'services.no_global_racketmanager (bootstrap GLOBALS write)' => [ 'services.no_global_racketmanager', 'src/php/Infrastructure/Wordpress/Bootstrap/Plugin_Bootstrap.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Bootstrap;\nclass Plugin_Bootstrap { function f( \$x ) { \$GLOBALS['racketmanager'] = \$x; } }", "\$GLOBALS['racketmanager']" ];
        yield 'services.no_global_racketmanager (Admin.php)' => [ 'services.no_global_racketmanager', 'src/php/Admin.php', "<?php\nnamespace Racketmanager;\n" . 'class Admin { function f() { global $racketmanager; } }', 'global $racketmanager' ];
        yield 'services.no_presentation_imports' => [ 'services.no_presentation_imports', 'src/php/Services/Team_Service.php', $svc . 'use Racketmanager\Admin\Admin_Display;' . "\n" . 'class Team_Service {}', 'depends on Racketmanager\Admin\Admin_Display' ];
        yield 'services.no_presentation_imports (fq static, no use)' => [ 'services.no_presentation_imports', 'src/php/Services/Team_Service.php', $svc . 'class Team_Service { function f() { return \Racketmanager\Presentation\Formatters\Slug_Formatter::format( "x" ); } }', 'depends on Racketmanager\Presentation\Formatters\Slug_Formatter' ];
        yield 'services.no_concrete_repositories (use)' => [ 'services.no_concrete_repositories', 'src/php/Services/Team_Service.php', $svc . 'use Racketmanager\Repositories\Team_Repository;' . "\n" . 'class Team_Service { public function __construct( private Team_Repository $repository ) {} }', 'Racketmanager\Repositories\Team_Repository' ];
        yield 'services.no_concrete_repositories (fq type, no use)' => [ 'services.no_concrete_repositories', 'src/php/Services/Team_Service.php', $svc . 'class Team_Service { public function __construct( private \Racketmanager\Repositories\Team_Repository $repository ) {} }', 'Racketmanager\Repositories\Team_Repository' ];
        yield 'repositories.no_service_imports' => [ 'repositories.no_service_imports', 'src/php/Repositories/User_Repository.php', "<?php\nnamespace Racketmanager\\Repositories;\n" . 'use Racketmanager\Services\Club_Service;' . "\n" . 'class User_Repository {}', 'depends on Racketmanager\Services\Club_Service' ];
        yield 'repositories.no_service_imports (fq type, no use)' => [ 'repositories.no_service_imports', 'src/php/Repositories/User_Repository.php', "<?php\nnamespace Racketmanager\\Repositories;\n" . 'class User_Repository { public function __construct( private \Racketmanager\Services\Club_Service $s ) {} }', 'depends on Racketmanager\Services\Club_Service' ];
        yield 'repositories.no_php_serialize (serialize in repository)' => [ 'repositories.no_php_serialize', 'src/php/Repositories/Competition_Repository.php', "<?php\nnamespace Racketmanager\\Repositories;\nclass Competition_Repository { function f( \$data ) { return serialize( \$data ); } }", 'serialize()' ];
        yield 'repositories.no_php_serialize (maybe_unserialize in infrastructure)' => [ 'repositories.no_php_serialize', 'src/php/Infrastructure/Events/Wordpress_Async_Domain_Event_Queue.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Events;\nclass Wordpress_Async_Domain_Event_Queue { function f( \$data ) { return maybe_unserialize( \$data ); } }", 'maybe_unserialize()' ];
        yield 'repositories.no_php_serialize (unserialize in repository)' => [ 'repositories.no_php_serialize', 'src/php/Repositories/League_Repository.php', "<?php\nnamespace Racketmanager\\Repositories;\nclass League_Repository { function f( \$data ) { return unserialize( \$data ); } }", 'unserialize()' ];
        yield 'repositories.no_php_serialize (maybe_serialize in persistence)' => [ 'repositories.no_php_serialize', 'src/php/Infrastructure/Persistence/Some_Repository.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Persistence;\nclass Some_Repository { function f( \$data ) { return maybe_serialize( \$data ); } }", 'maybe_serialize()' ];
        yield 'repositories.no_php_serialize (maybe_unserialize in services/upgrade)' => [ 'repositories.no_php_serialize', 'src/php/Services/Upgrade.php', "<?php\nnamespace Racketmanager\\Services;\nclass Upgrade { function f( \$data ) { return maybe_unserialize( \$data ); } }", 'maybe_unserialize()' ];
        yield 'repositories.no_php_serialize (unserialize in admin)' => [ 'repositories.no_php_serialize', 'src/php/Admin/Controllers/Upgrade_Admin_Controller.php', "<?php\nnamespace Racketmanager\\Admin\\Controllers;\nclass Upgrade_Admin_Controller { function f( \$data ) { return unserialize( \$data ); } }", 'unserialize()' ];
        yield 'repositories.no_php_serialize (serialize in application)' => [ 'repositories.no_php_serialize', 'src/php/Application/Club/Handlers/Register_Club_Handler.php', "<?php\nnamespace Racketmanager\\Application\\Club\\Handlers;\nclass Register_Club_Handler { function f( \$data ) { return serialize( \$data ); } }", 'serialize()' ];

        yield 'all.no_legacy_helper_calls (unqualified in root namespace)' => [ 'all.no_legacy_helper_calls', 'src/php/Admin.php', "<?php\nnamespace Racketmanager;\n" . 'class Admin { function f() { return get_league( 1 ); } }', 'Racketmanager\get_league()' ];
        yield 'all.no_legacy_helper_calls (use function)' => [ 'all.no_legacy_helper_calls', 'src/php/Services/Team_Service.php', $svc . 'use function Racketmanager\seo_url;' . "\n" . 'class Team_Service { function f() { return seo_url( "x" ); } }', 'Racketmanager\seo_url()' ];
        yield 'all.no_legacy_helper_calls (query service glob)' => [ 'all.no_legacy_helper_calls', 'src/php/Admin/Admin_Display.php', "<?php\nnamespace Racketmanager\\Admin;\n" . 'class A { function f() { return \Racketmanager\get_league_query_service(); } }', 'Racketmanager\get_league_query_service()' ];
        yield 'all.no_deprecated_helper_calls (src)' => [ 'all.no_deprecated_helper_calls', 'src/php/Services/Team_Service.php', $svc . 'class Team_Service { function f() { return get_match( 1 ); } }', 'get_match()' ];
        yield 'all.no_deprecated_helper_calls (template)' => [ 'all.no_deprecated_helper_calls', 'templates/example.php', "<?php\nnamespace Racketmanager;\n\$r = get_rubber( 1 );", 'get_rubber()' ];
        foreach ( [ 'match.php', 'match-list.php', 'match-teams.php', 'match-teams-result.php' ] as $template ) {
            yield "all.no_deprecated_template_includes (template-tags.php, __DIR__ . '/templates/$template')" => [ 'all.no_deprecated_template_includes', 'template-tags.php', "<?php\nnamespace Racketmanager;\nrequire __DIR__ . '/templates/$template';", $template ];
            yield "all.no_deprecated_template_includes (src, dirname concat, $template)" => [ 'all.no_deprecated_template_includes', 'src/php/Presentation/Adapters/Competition_Shortcode_Adapter.php', "<?php\nnamespace Racketmanager\\Presentation\\Adapters;\nclass A { function f() { require_once dirname( __DIR__, 3 ) . '/templates/$template'; } }", $template ];
            yield "all.no_deprecated_template_includes (templates sibling, $template)" => [ 'all.no_deprecated_template_includes', 'templates/matches.php', "<?php\nnamespace Racketmanager;\nrequire '$template';", $template ];
        }
        yield 'all.no_get_instance_outside_bootstrap' => [ 'all.no_get_instance_outside_bootstrap', 'src/php/Infrastructure/Wordpress/Cli/Export_Command.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Cli;\nuse Racketmanager\\Admin;\n" . 'class E { function f() { return Admin::get_instance(); } }', 'Racketmanager\Admin::get_instance()' ];
        yield 'all.no_get_instance_outside_bootstrap (admin)' => [ 'all.no_get_instance_outside_bootstrap', 'src/php/Services/X.php', $svc . 'class X { function f() { return \Racketmanager\Admin::get_instance(); } }', 'Racketmanager\Admin::get_instance()' ];
        yield 'all.no_racketmanager_singleton (use)' => [ 'all.no_racketmanager_singleton', 'src/php/Services/X.php', $svc . 'use Racketmanager\RacketManager;' . "\n" . 'class X {}', 'import Racketmanager\RacketManager' ];
        yield 'all.no_racketmanager_singleton (static call)' => [ 'all.no_racketmanager_singleton', 'src/php/Infrastructure/Wordpress/Cli/X.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Cli;\n" . 'class E { function f() { return \Racketmanager\RacketManager::get_instance(); } }', 'Racketmanager\RacketManager' ];
        yield 'all.no_alias_class_references (use)' => [ 'all.no_alias_class_references', 'src/php/Services/Team_Service.php', $svc . 'use Racketmanager\Domain\User;' . "\n" . 'class Team_Service {}', 'import Racketmanager\Domain\User' ];
        yield 'all.no_alias_class_references (new)' => [ 'all.no_alias_class_references', 'templates/account.php', "<?php\nnamespace Racketmanager;\n\$u = new Domain\\Club( 1 );", 'new Racketmanager\Domain\Club' ];
        yield 'all.no_alias_class_references (instanceof)' => [ 'all.no_alias_class_references', 'src/php/Services/X.php', "<?php\nnamespace Racketmanager;\nfunction f( \$x ) { return \$x instanceof \\Racketmanager\\Domain\\Team; }", 'Racketmanager\Domain\Team' ];
        yield 'all.strict_types' => [ 'all.strict_types', 'src/php/Services/Team_Service.php', "<?php\nnamespace Racketmanager\\Services;\nclass Team_Service {}", 'missing declare(strict_types=1)' ];
        yield 'all.no_extract' => [ 'all.no_extract', 'src/php/Services/View/Php_View_Renderer.php', "<?php\nnamespace Racketmanager\\Services\\View;\n" . 'class R { function f( array $a ) { extract( $a ); } }', 'extract()' ];
        yield 'all.no_literal_resolve_service' => [ 'all.no_literal_resolve_service', 'src/php/Services/Team_Service.php', $svc . 'class Team_Service { function f() { return $this->resolve_service( "literal_key" ); } }', "->resolve_service('literal_key')" ];
        yield 'all.no_wp_redirect' => [ 'all.no_wp_redirect', 'src/php/Infrastructure/Wordpress/Portal/Portal_Page_Router.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Portal;\n" . 'class R { function f( string $u ) { wp_redirect( $u, 302 ); } }', 'wp_redirect()' ];
        yield 'all.no_test_seams' => [ 'all.no_test_seams', 'src/php/Domain/Club/Club.php', $ns . 'class Club { /** @internal For test isolation only */ public function reset_state(): void {} }', 'test seam' ];
        yield 'all.no_test_seams (undocumented singleton reset)' => [ 'all.no_test_seams', 'src/php/Domain/Club/Club.php', $ns . 'class Club { private static ?self $instance = null; public static function forget(): void { self::$instance = null; } }', 'resets static state' ];
        yield 'all.no_test_seams (public instance method resetting static state)' => [ 'all.no_test_seams', 'src/php/Domain/Club/Club.php', $ns . 'class Club { private static array $container = [ 1 ]; public function clear_static(): void { static::$container = []; } }', 'resets static state' ];
        yield 'all.no_test_seams (unset static property)' => [ 'all.no_test_seams', 'src/php/Domain/Club/Club.php', $ns . 'class Club { private static ?object $container_instance = null; public static function unset_state(): void { unset( self::$container_instance ); } }', 'resets static state' ];
        yield 'templates.no_globals_or_db ($wpdb)' => [ 'templates.no_globals_or_db', 'templates/x.php', "<?php\nnamespace Racketmanager;\nglobal \$wpdb;", '$wpdb' ];
        yield 'templates.no_globals_or_db ($_GET)' => [ 'templates.no_globals_or_db', 'templates/x.php', "<?php\nnamespace Racketmanager;\necho \$_GET['tab'];", '$_GET' ];
        yield 'templates.no_global_racketmanager' => [ 'templates.no_global_racketmanager', 'templates/x.php', "<?php\nnamespace Racketmanager;\nglobal \$racketmanager;", 'global $racketmanager' ];
        yield 'templates.no_do_shortcode (templates)' => [ 'templates.no_do_shortcode', 'templates/x.php', "<?php\nnamespace Racketmanager;\necho do_shortcode( '[club]' );", 'do_shortcode()' ];
        yield 'templates.no_legacy_helper_calls' => [ 'templates.no_legacy_helper_calls', 'templates/x.php', "<?php\nnamespace Racketmanager;\necho seo_url( 'x' );", 'Racketmanager\seo_url()' ];
        yield 'templates.no_unresolved_function_calls (unresolved call)' => [ 'templates.no_unresolved_function_calls', 'templates/x.php', "<?php\nnamespace Racketmanager;\nget_currency_amount( 12 );", 'get_currency_amount()' ];
        yield 'templates.no_unresolved_function_calls (fully-qualified missing call)' => [ 'templates.no_unresolved_function_calls', 'templates/x.php', "<?php\nnamespace Racketmanager;\n\\Racketmanager\\missing_function();", 'Racketmanager\missing_function()' ];
        yield 'admin.no_template_require' => [ 'admin.no_template_require', 'src/php/Admin/Admin_League.php', "<?php\nnamespace Racketmanager\\Admin;\n" . 'class Admin_League { function f() { require_once RACKETMANAGER_PATH . "templates/admin/league/show.php"; } }', 'templates/admin/league/show.php' ];
        yield 'templates.no_path_require (literal)' => [ 'templates.no_path_require', 'templates/x.php', "<?php\nrequire __DIR__ . '/x.php';", 'require /x.php' ];
        yield 'templates.no_path_require (dynamic target)' => [ 'templates.no_path_require', 'templates/x.php', "<?php\ninclude \$partial;", 'include ' ];
        yield 'templates.no_path_require (include_once)' => [ 'templates.no_path_require', 'templates/x.php', "<?php\ninclude_once RACKETMANAGER_PATH . 'templates/y.php';", 'include_once templates/y.php' ];
        yield 'templates.no_static_call (named class)' => [ 'templates.no_static_call', 'templates/x.php', "<?php\nnamespace Racketmanager;\necho Foo::bar();", 'Racketmanager\\Foo::bar()' ];
        yield 'templates.no_static_call (dynamic class)' => [ 'templates.no_static_call', 'templates/x.php', "<?php\n\$c::bar();", '{expr}::bar()' ];
        yield 'ports.max_methods (11 methods)' => [ 'ports.max_methods', 'src/php/Application/Club/Ports/P_Interface.php', "<?php\nnamespace Racketmanager\\Application\\Club\\Ports;\ninterface P_Interface { function m0(); function m1(); function m2(); function m3(); function m4(); function m5(); function m6(); function m7(); function m8(); function m9(); function m10(); }", 'has 11 methods' ];
        yield 'scanner.parse_error' => [ 'scanner.parse_error', 'src/php/Services/Broken.php', "<?php\nnamespace Racketmanager\\Services;\nclass Broken { function f( { }", 'parse error' ];

        // November 2026 audit rules (N1–N10).
        yield 'domain.no_public_mutable_properties (declared)' => [ 'domain.no_public_mutable_properties', 'src/php/Domain/Competition/Competition.php', "<?php\nnamespace Racketmanager\\Domain\\Competition;\n" . 'class Competition { public array $settings = []; }', 'Competition::$settings' ];
        yield 'domain.no_public_mutable_properties (promoted)' => [ 'domain.no_public_mutable_properties', 'src/php/Domain/Fixture/Fixture.php', "<?php\nnamespace Racketmanager\\Domain\\Fixture;\n" . 'class Fixture { public function __construct( public ?int $id = null ) {} }', 'Fixture::$id' ];
        yield 'application.no_concrete_services (use)' => [ 'application.no_concrete_services', 'src/php/Application/Club/Handlers/H.php', $app . 'use Racketmanager\Services\Club_Service;' . "\n" . 'class H { public function __construct( private Club_Service $s ) {} }', 'depends on Racketmanager\Services\Club_Service' ];
        yield 'application.no_concrete_services (fq type, no use)' => [ 'application.no_concrete_services', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f( \Racketmanager\Services\Container\Simple_Container $c ) {} }', 'depends on Racketmanager\Services\Container\Simple_Container' ];
        yield 'application.no_util_static' => [ 'application.no_util_static', 'src/php/Application/Club/Handlers/H.php', $app . 'use Racketmanager\Util\Util;' . "\n" . 'class H { function f() { return Util::seo_url( "x" ); } }', 'Racketmanager\Util\Util::seo_url()' ];
        yield 'application.no_util_static (Util_Lookup)' => [ 'application.no_util_static', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f() { return \Racketmanager\Util\Util_Lookup::get_competition_types(); } }', 'Racketmanager\Util\Util_Lookup::get_competition_types()' ];
        yield 'application.no_global_wp' => [ 'application.no_global_wp', 'src/php/Application/Tournament/Queries/Get_Tournament_Handler.php', "<?php\nnamespace Racketmanager\\Application\\Tournament\\Queries;\n" . 'class Get_Tournament_Handler { function f() { global $wp; return $wp->query_vars; } }', 'global $wp' ];
        yield 'application.no_global_wp (services, GLOBALS post)' => [ 'application.no_global_wp', 'src/php/Services/Seo/Page_Title_Service.php', "<?php\nnamespace Racketmanager\\Services\\Seo;\n" . 'class Page_Title_Service { function f() { return $GLOBALS[\'post\']->ID; } }', "\$GLOBALS['post']" ];
        yield 'application.no_global_wp (presentation)' => [ 'application.no_global_wp', 'src/php/Presentation/Adapters/Competition_Shortcode_Adapter.php', "<?php\nnamespace Racketmanager\\Presentation\\Adapters;\n" . 'class A { function f() { global $wp_query; } }', 'global $wp_query' ];
        yield 'services.no_superglobals' => [ 'services.no_superglobals', 'src/php/Services/Login.php', $svc . 'class Login { function f() { return $_POST[\'user_login\']; } }', '$_POST' ];
        yield 'services.no_wordpress_hooks' => [ 'services.no_wordpress_hooks', 'src/php/Services/Login.php', $svc . 'class Login { function f() { add_action( "init", [ $this, "x" ] ); add_filter( "authenticate", [ $this, "y" ] ); } }', 'add_action()' ];
        yield 'services.no_wordpress_hooks (rewrite)' => [ 'services.no_wordpress_hooks', 'src/php/Services/Rewrites.php', $svc . 'class Rewrites { function f() { add_rewrite_rule( "^x", "index.php", "top" ); } }', 'add_rewrite_rule()' ];
        yield 'services.no_wp_error (new)' => [ 'services.no_wp_error', 'src/php/Services/Season_Service.php', $svc . 'class Season_Service { function f() { return new \\WP_Error( "x", "y" ); } }', 'WP_Error' ];
        yield 'services.no_wp_error detects Application-namespaced code in Services scope' => [ 'services.no_wp_error', 'src/php/Services/Example.php', "<?php\nnamespace Racketmanager\\Application\\Club\\Handlers;\nclass H { function f() { return new \\WP_Error( \"x\" ); } }", 'new WP_Error' ];
        yield 'services.no_wp_error (import)' => [ 'services.no_wp_error', 'src/php/Services/Season_Service.php', $svc . "use WP_Error;\nclass Season_Service {}", 'WP_Error' ];
        yield 'services.no_wp_error (type hint)' => [ 'services.no_wp_error', 'src/php/Services/Admin/Tournament/Dispatcher.php', "<?php\nnamespace Racketmanager\\Services\\Admin\\Tournament;\nclass Dispatcher { function f(): bool|\\WP_Error { return true; } }", 'type WP_Error' ];
        yield 'services.no_wp_error (instanceof)' => [ 'services.no_wp_error', 'src/php/Services/Admin/Tournament/Dispatcher.php', "<?php\nnamespace Racketmanager\\Services\\Admin\\Tournament;\nclass Dispatcher { function f( \$e ): bool { return \$e instanceof \\WP_Error; } }", 'instanceof WP_Error' ];
        yield 'services.no_wp_error (aliased import, new)' => [ 'services.no_wp_error', 'src/php/Services/Admin/Tournament/Dispatcher.php', "<?php\nnamespace Racketmanager\\Services\\Admin\\Tournament;\nuse WP_Error as Err;\nclass Dispatcher { function f() { return new Err( 'x' ); } }", 'new WP_Error' ];
        yield 'services.no_wordpress_hooks (application)' => [ 'services.no_wordpress_hooks', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f() { register_rest_route( "rm/v1", "/x", [] ); } }', 'register_rest_route()' ];
        yield 'all.no_fallback_construction (??=)' => [ 'all.no_fallback_construction', 'src/php/Services/Validator.php', $svc . 'use Racketmanager\Repositories\Team_Repository;' . "\n" . 'class Validator { private ?Team_Repository $r = null; function r() { return $this->r ??= new Team_Repository(); } }', '?? new Racketmanager\Repositories\Team_Repository' ];
        yield 'all.no_fallback_construction (??)' => [ 'all.no_fallback_construction', 'src/php/Presentation/Adapters/Competition_Shortcode_Adapter.php', "<?php\nnamespace Racketmanager\\Presentation\\Adapters;\n" . 'class A { function __construct( ?\Racketmanager\Presentation\Presenters\Club_Presenter $p = null ) { $this->p = $p ?? new \Racketmanager\Presentation\Presenters\Club_Presenter(); } }', '?? new Racketmanager\Presentation\Presenters\Club_Presenter' ];
        yield 'all.no_fallback_construction (chained ??)' => [ 'all.no_fallback_construction', 'src/php/Infrastructure/Wordpress/Ajax/X.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Ajax;\n" . 'class X { function f( $a, $b ) { return $a ?? $b ?? new \Racketmanager\Infrastructure\Mail\Wp_Mailer(); } }', '?? new Racketmanager\Infrastructure\Mail\Wp_Mailer' ];
        yield 'all.no_status_share_literal (service share literal)' => [ 'all.no_status_share_literal', 'src/php/Services/Fixture/Fixture_Result_Manager.php', "<?php\nnamespace Racketmanager\\Services\\Fixture;\n" . 'class M { function f( $s ) { return \'share\' === $s; } }', "'share'" ];
        yield 'all.no_status_form_literals (walkover literal in validator)' => [ 'all.no_status_form_literals', 'src/php/Services/Validator/Score_Validation_Service.php', "<?php\nnamespace Racketmanager\\Services\\Validator;\n" . 'class S { function f( $s ) { return \'walkover_player1\' === $s; } }', "'walkover_player1'" ];
        yield 'all.no_status_share_literal (domain policy)' => [ 'all.no_status_share_literal', 'src/php/Domain/Fixture/Player_Selection_Policy.php', "<?php\nnamespace Racketmanager\\Domain\\Fixture;\n" . 'class P { function f( $s ) { return \'share\' === $s; } }', "'share'" ];
        yield 'all.no_status_share_literal (Player_Validation_Service comparison)' => [ 'all.no_status_share_literal', 'src/php/Services/Validator/Player_Validation_Service.php', "<?php\nnamespace Racketmanager\\Services\\Validator;\n" . 'class P { function f( $s ) { return \'share\' === $s; } }', "'share'" ];
        yield 'all.no_status_share_literal (Rubber comparison)' => [ 'all.no_status_share_literal', 'src/php/Domain/Fixture/Rubber.php', "<?php\nnamespace Racketmanager\\Domain\\Fixture;\n" . 'class R { function f( $s ) { return \'share\' === $s; } }', "'share'" ];
        yield 'all.no_status_share_literal (double quoted)' => [ 'all.no_status_share_literal', 'src/php/Services/Fixture/Fixture_Result_Manager.php', "<?php\nnamespace Racketmanager\\Services\\Fixture;\n" . 'class M { function f( $s ) { return "share" === $s; } }', "'share'" ];
        yield 'all.no_status_form_literals (mixed case)' => [ 'all.no_status_form_literals', 'src/php/Services/Validator/Score_Validation_Service.php', "<?php\nnamespace Racketmanager\\Services\\Validator;\n" . 'class S { function f( $s ) { return \'Walkover_Player1\' === $s; } }', "'Walkover_Player1'" ];
        yield 'all.no_literal_container_keys ($c->set)' => [ 'all.no_literal_container_keys', 'src/php/Services/Container/Providers/League_Service_Provider.php', "<?php\nnamespace Racketmanager\\Services\\Container\\Providers;\n" . 'class P { function register( $c ) { $c->set( "league_service", static fn() => 1 ); } }', "\$c->set('league_service')" ];
        yield 'all.no_literal_container_keys ($this->container->get)' => [ 'all.no_literal_container_keys', 'src/php/Public/Shortcodes.php', "<?php\nnamespace Racketmanager\\Public;\n" . 'class Shortcodes { function f() { return $this->container->get( "league_service" ); } }', "\$this->container->get('league_service')" ];
        yield 'all.no_literal_container_keys (nested receiver)' => [ 'all.no_literal_container_keys', 'src/php/Admin/Admin_League.php', "<?php\nnamespace Racketmanager\\Admin;\n" . 'class Admin_League { function f() { return $this->racketmanager->container->has( "league_service" ); } }', "\$this->racketmanager->container->has('league_service')" ];
        yield 'all.no_literal_container_keys ($container->alias)' => [ 'all.no_literal_container_keys', 'src/php/Services/Container/Container_Bootstrap.php', "<?php\nnamespace Racketmanager\\Services\\Container;\n" . 'class B { function f( $container ) { $container->alias( "league_service", \Racketmanager\Services\League_Service::class ); } }', "\$container->alias('league_service')" ];
        yield 'templates.require_vm' => [ 'templates.require_vm', 'templates/email/footer.php', "<?php\nnamespace Racketmanager;\necho esc_html( \$title );", 'missing $vm' ];
        yield 'templates.require_vm (no variables at all)' => [ 'templates.require_vm', 'templates/includes/divider.php', "<?php\nnamespace Racketmanager;\n?><hr />", 'missing $vm' ];
        yield 'admin.no_admin_display_inheritance' => [ 'admin.no_admin_display_inheritance', 'src/php/Admin/Admin_Result.php', "<?php\nnamespace Racketmanager\\Admin;\n" . 'class Admin_Result extends Admin_Display {}', 'extends Racketmanager\Admin\Admin_Display' ];
        yield 'admin.no_admin_display_inheritance (final, fq parent)' => [ 'admin.no_admin_display_inheritance', 'src/php/Admin/Admin_Index.php', "<?php\nnamespace Racketmanager\\Admin;\n" . 'final class Admin_Index extends \Racketmanager\Admin\Admin_Display {}', 'extends Racketmanager\Admin\Admin_Display' ];

        // December 2026 audit ratchet rules (P1).
        yield 'application.no_outer_layer_imports (infrastructure)' => [ 'application.no_outer_layer_imports', 'src/php/Application/Club/Handlers/H.php', $app . 'use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Registry;' . "\n" . 'class H {}', 'depends on Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Registry' ];
        yield 'application.no_outer_layer_imports (admin)' => [ 'application.no_outer_layer_imports', 'src/php/Application/Club/Handlers/H.php', $app . 'use Racketmanager\Admin\DTO\Action_Result_DTO;' . "\n" . 'class H {}', 'depends on Racketmanager\Admin\DTO\Action_Result_DTO' ];
        yield 'application.no_outer_layer_imports (rest)' => [ 'application.no_outer_layer_imports', 'src/php/Application/Club/Handlers/H.php', $app . 'use Racketmanager\Rest\Club_Controller;' . "\n" . 'class H {}', 'depends on Racketmanager\Rest\Club_Controller' ];
        yield 'application.no_outer_layer_imports (public)' => [ 'application.no_outer_layer_imports', 'src/php/Application/Club/Handlers/H.php', $app . 'use Racketmanager\Public\Shortcodes;' . "\n" . 'class H {}', 'depends on Racketmanager\Public\Shortcodes' ];
        yield 'application.no_outer_layer_imports (god class)' => [ 'application.no_outer_layer_imports', 'src/php/Application/Club/Handlers/H.php', $app . 'use Racketmanager\RacketManager;' . "\n" . 'class H {}', 'depends on Racketmanager\RacketManager' ];
        yield 'application.no_wordpress_functions' => [ 'application.no_wordpress_functions', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f() { return __( "Save", "racketmanager" ); } }', '__()' ];
        yield 'application.no_wordpress_functions (esc_html)' => [ 'application.no_wordpress_functions', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f() { return esc_html( "Save" ); } }', 'esc_html()' ];
        yield 'application.no_translation_calls (_e)' => [ 'application.no_translation_calls', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f() { _e( "x" ); } }', '_e()' ];
        yield 'application.no_translation_calls (_x)' => [ 'application.no_translation_calls', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f() { _x( "x", "c", "racketmanager" ); } }', '_x()' ];
        yield 'application.no_translation_calls (esc_attr__)' => [ 'application.no_translation_calls', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f() { esc_attr__( "x", "racketmanager" ); } }', 'esc_attr__()' ];
        yield 'application.no_translation_calls (esc_html_e)' => [ 'application.no_translation_calls', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f() { esc_html_e( "x", "racketmanager" ); } }', 'esc_html_e()' ];
        yield 'application.no_wordpress_heavy_class (6 calls)' => [ 'application.no_wordpress_heavy_class', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f() { get_option( "a0" ); get_option( "a1" ); get_option( "a2" ); get_option( "a3" ); get_option( "a4" ); get_option( "a5" ); } }', 'has 6 calls' ];
        yield 'application.no_wordpress_classes' => [ 'application.no_wordpress_classes', 'src/php/Application/Club/Handlers/H.php', $app . 'class H { function f(): \WP_Error { return new \WP_Error(); } }', 'WP_Error' ];
        yield 'repositories.no_global_wpdb' => [ 'repositories.no_global_wpdb', 'src/php/Repositories/Club_Repository.php', "<?php\nnamespace Racketmanager\\Repositories;\nclass Club_Repository { function f() { global \$wpdb; } }", 'global $wpdb' ];
        yield 'repositories.no_wpdb_connection_fallback' => [ 'repositories.no_wpdb_connection_fallback', 'src/php/Repositories/Club_Repository.php', "<?php\nnamespace Racketmanager\\Repositories;\nuse Racketmanager\\Infrastructure\\Wordpress\\Database\\Wpdb_Connection;\nclass Club_Repository {}", 'depends on Racketmanager\Infrastructure\Wordpress\Database\Wpdb_Connection' ];
        yield 'repositories.require_wpdb_injection (?wpdb)' => [ 'repositories.require_wpdb_injection', 'src/php/Repositories/Club_Repository.php', "<?php\nnamespace Racketmanager\\Repositories;\nclass Club_Repository { public function __construct( ?\\wpdb \$wpdb ) {} }", '::__construct($wpdb: ?wpdb)' ];
        yield 'repositories.require_wpdb_injection (wpdb|null multi-line)' => [ 'repositories.require_wpdb_injection', 'src/php/Repositories/Club_Repository.php', "<?php\nnamespace Racketmanager\\Repositories;\nuse wpdb;\nclass Club_Repository {\n    public function __construct(\n        private Foo \$foo,\n        wpdb|null\n        \$db\n    ) {}\n}", '::__construct($db: ' ];
        yield 'repositories.require_wpdb_injection (null|wpdb)' => [ 'repositories.require_wpdb_injection', 'src/php/Repositories/Club_Repository.php', "<?php\nnamespace Racketmanager\\Repositories;\nuse wpdb;\nclass Club_Repository { public function __construct( null|wpdb \$db ) {} }", '::__construct($db: ' ];
        yield 'repositories.require_wpdb_injection (default)' => [ 'repositories.require_wpdb_injection', 'src/php/Repositories/Club_Repository.php', "<?php\nnamespace Racketmanager\\Repositories;\nclass Club_Repository { public function __construct( private readonly \\wpdb \$wpdb = WPDB_DEFAULT ) {} }", 'with default' ];
        yield 'infrastructure.superglobals_only_in_request' => [ 'infrastructure.superglobals_only_in_request', 'src/php/Infrastructure/Wordpress/Ajax/Ajax_Registry.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Ajax;\nclass Ajax_Registry { function f() { return \$_POST['action']; } }", '$_POST' ];
        yield 'presentation.no_concrete_services' => [ 'presentation.no_concrete_services', 'src/php/Presentation/Presenters/Club_Presenter.php', "<?php\nnamespace Racketmanager\\Presentation\\Presenters;\nuse Racketmanager\\Services\\Club_Service;\nclass Club_Presenter {}", 'depends on Racketmanager\Services\Club_Service' ];
        yield 'presentation.no_repository_ports' => [ 'presentation.no_repository_ports', 'src/php/Presentation/Presenters/Club_Presenter.php', "<?php\nnamespace Racketmanager\\Presentation\\Presenters;\nuse Racketmanager\\Domain\\Club\\Ports\\Club_Repository_Interface;\nclass Club_Presenter { public function __construct( private Club_Repository_Interface \$r ) {} }", 'depends on Racketmanager\Domain\Club\Ports\Club_Repository_Interface' ];
        yield 'all.no_globals_rendering_state (read league)' => [ 'all.no_globals_rendering_state', 'src/php/Public/Shortcodes.php', "<?php\nnamespace Racketmanager\\Public;\nclass Shortcodes { function f() { return \$GLOBALS['league']; } }", "\$GLOBALS['league']" ];
        yield 'all.no_globals_rendering_state (callback seam)' => [ 'all.no_globals_rendering_state', 'src/php/Infrastructure/Wordpress/Ajax/Frontend_Ajax_Adapter.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Ajax;\nclass Frontend_Ajax_Adapter { function f() { return \$GLOBALS['racketmanager_tab_callback'] ?? null; } }", "\$GLOBALS['racketmanager_tab_callback']" ];
        yield 'all.no_globals_rendering_state (concat key)' => [ 'all.no_globals_rendering_state', 'src/php/Infrastructure/Wordpress/Ajax/Frontend_Ajax_Adapter.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Ajax;\nclass Frontend_Ajax_Adapter { function f( \$t ) { return \$GLOBALS[ 'racketmanager_' . \$t . '_callback' ]; } }", "\$GLOBALS['racketmanager_{expr}']" ];
        yield 'all.no_globals_rendering_state (variable key)' => [ 'all.no_globals_rendering_state', 'src/php/Infrastructure/Wordpress/Ajax/Frontend_Ajax_Adapter.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Ajax;\nclass Frontend_Ajax_Adapter { function f( \$t ) { \$k = 'racketmanager_' . \$t . '_callback'; return \$GLOBALS[ \$k ]; } }", "\$GLOBALS['{expr}']" ];
        yield 'all.no_globals_rendering_state (interpolated key)' => [ 'all.no_globals_rendering_state', 'src/php/Infrastructure/Wordpress/Ajax/Frontend_Ajax_Adapter.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Ajax;\nclass Frontend_Ajax_Adapter { function f( \$t ) { return \$GLOBALS[\"racketmanager_{\$t}_callback\"]; } }", "\$GLOBALS['racketmanager_{expr}']" ];
        yield 'all.no_globals_rendering_state (template global event)' => [ 'all.no_globals_rendering_state', 'templates/event.php', "<?php\nnamespace Racketmanager;\nglobal \$event;", 'global $event' ];
        yield 'repositories.require_wpdb_injection (migration ?wpdb)' => [ 'repositories.require_wpdb_injection', 'src/php/Infrastructure/Migration/Serialized_Data_Migration_Service.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Migration;\nclass Serialized_Data_Migration_Service { public function __construct( ?\\wpdb \$wpdb = null ) {} }", '::__construct($wpdb: ?wpdb)' ];
        yield 'all.no_globals_write' => [ 'all.no_globals_write', 'src/php/Services/Team_Service.php', $svc . 'class Team_Service { function f() { $GLOBALS[\'league\'] = "test"; } }', '$GLOBALS[\'league\'] =' ];
        yield 'admin.no_superglobals' => [ 'admin.no_superglobals', 'src/php/Admin/Admin_League.php', "<?php\nnamespace Racketmanager\\Admin;\nclass Admin_League { function f() { return \$_GET['id']; } }", '$_GET' ];
        yield 'admin.no_concrete_services' => [ 'admin.no_concrete_services', 'src/php/Admin/Admin_League.php', "<?php\nnamespace Racketmanager\\Admin;\nuse Racketmanager\\Services\\League_Service;\nclass Admin_League {}", 'depends on Racketmanager\Services\League_Service' ];
        yield 'templates.no_vars_fallback' => [ 'templates.no_vars_fallback', 'templates/league.php', "<?php\nnamespace Racketmanager;\n\$x = \$vars['name'] ?? \$league;", '?? $league' ];
        yield 'services.no_direct_notification_calls (result)' => [ 'services.no_direct_notification_calls', 'src/php/Services/Fixture_Result_Manager.php', $svc . 'class Fixture_Result_Manager { function f() { $this->notification_service->send_result_notification( 1, "P", "m", 2 ); } }', '->send_result_notification()' ];
        yield 'services.no_direct_notification_calls (nullsafe error)' => [ 'services.no_direct_notification_calls', 'src/php/Services/Result/Results_Checker_Manager.php', $svc . 'class Results_Checker_Manager { function f() { $this->svc?->send_result_error_notification( 1, 2, 3 ); } }', '->send_result_error_notification()' ];
        yield 'services.no_direct_notification_calls (withdrawn)' => [ 'services.no_direct_notification_calls', 'src/php/Services/League_Service.php', $svc . 'class League_Service { function f() { $this->svc->notify_withdrawn_team( $l, 1, "2026" ); } }', '->notify_withdrawn_team()' ];
    }

    #[DataProvider( 'positive_cases' )]
    public function test_rule_detects_positive_case( string $rule_id, string $path, string $code, string $expected_detail ): void {
        $rule       = Layer_Rules::get( $rule_id );
        $file       = Source_Scanner::scan_source( $code, $path );
        $violations = new Rule_Evaluator()->evaluate( $rule, [ $path => $file ] );

        self::assertTrue( $rule->applies_to( $path ), "$rule_id should apply to $path" );
        self::assertNotEmpty( $violations, sprintf( 'Rule `%s` did not detect the offending snippet.', $rule_id ) );
        $details = array_map( static fn( Violation $v ): string => $v->detail, $violations );
        self::assertNotSame(
            [],
            array_filter( $details, static fn( string $d ): bool => str_contains( $d, $expected_detail ) ),
            // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
            sprintf( 'Rule `%s` reported %s, expected a detail containing `%s`.', $rule_id, json_encode( $details ), $expected_detail )
        );
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string}>
     */
    public static function negative_cases(): iterable {
        $ns = "<?php\ndeclare( strict_types=1 );\nnamespace Racketmanager\\Domain\\Club;\n";
        $clean_entity = $ns . 'use Racketmanager\Domain\Club\Club_Hydration_DTO;' . "\n"
            . '/** $wpdb in a comment */ class Club { public function __construct( Club_Hydration_DTO $dto ) { $s = \'$_POST $wpdb\'; $this->extract(); } private function extract(): void {} }';

        $clean_template = "<?php\necho esc_html( \$vm->title ); \$vm->render();";
        foreach ( [ 'templates.no_path_require', 'templates.no_static_call' ] as $id ) {
            yield "$id ignores clean template" => [ $id, 'templates/x.php', $clean_template ];
        }
        yield 'templates.no_path_require ignores src' => [ 'templates.no_path_require', 'src/php/Foo.php', "<?php\nrequire __DIR__ . '/x.php';" ];
        yield 'templates.no_static_call ignores src' => [ 'templates.no_static_call', 'src/php/Foo.php', "<?php\nFoo::bar();" ];
        $clock_clean = "<?php\nnamespace Racketmanager\\Domain\\Club;\nclass Club { function f( \$ts, \$d, \$now ) { return [ new \\DateTimeImmutable( '2026-01-31' ), new \\DateTime( \$d ), new \\DateTimeImmutable( '@0' ), gmdate( 'Y', \$ts ), date( 'Y', \$ts ), strtotime( '+1 day', \$ts ), strtotime( \$d ), strtotime( '2026-01-31' ), \$this->time(), \$now->format( 'c' ) ]; } function time() {} }";
        yield 'domain.no_clock_reads ignores explicit inputs' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock_clean ];
        $clock_ns = "<?php\nnamespace Racketmanager\\Domain\\Club;\nclass Club { function f( \$a, \$ts ) { return [ \\Foo\\time(), Bar\\gmdate( 'Y' ), gmdate( ...\$a ), new \\DateTime( '2026-01-31 +1 day' ), date_create( '2026-01-31' ), strtotime( 'monday', \$ts ) ]; } }";
        yield 'domain.no_clock_reads ignores namespaced functions, spreads and fixed dates' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock_ns ];
        $clock_named = "<?php\nnamespace Racketmanager\\Domain\\Club;\nclass Club { function f( \$ts, \$tz ) { return [ new \\DateTimeImmutable( timezone: \$tz, datetime: '2026-01-01' ), gmdate( timestamp: \$ts, format: 'Y' ), strtotime( baseTimestamp: \$ts, datetime: 'now' ), strtotime( 'now', baseTimestamp: \$ts ), date_create( timezone: \$tz, datetime: '@0' ) ]; } }";
        yield 'domain.no_clock_reads ignores named arguments with explicit inputs' => [ 'domain.no_clock_reads', 'src/php/Domain/Club/Club.php', $clock_named ];
        yield 'domain.no_clock_reads ignores outer layers' => [ 'domain.no_clock_reads', 'src/php/Infrastructure/Time/Wordpress_Clock.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Time;\nclass Wordpress_Clock { function now() { return new \\DateTimeImmutable(); } }" ];
        yield 'domain.no_util_static ignores dynamic class' => [ 'domain.no_util_static', 'src/php/Domain/Club/Club.php', "<?php\nnamespace Racketmanager\\Domain\\Club;\nclass Club { function f( \$util ) { return \$util::seo_url(); } }" ];

        yield 'application.no_translation_calls ignores esc_html' => [ 'application.no_translation_calls', 'src/php/Application/Club/Handlers/H.php', "<?php\nnamespace Racketmanager\\Application\\Club\\Handlers;\nclass H { function f( \$s ) { return esc_html( \$s ); } }" ];
        yield 'application.no_translation_calls ignores outer layer' => [ 'application.no_translation_calls', 'src/php/Presentation/Presenters/P.php', "<?php\nnamespace Racketmanager\\Presentation\\Presenters;\nclass P { function f() { return __( 'x', 'racketmanager' ); } }" ];

        foreach ( [ 'domain.no_wpdb', 'domain.no_outer_layer_imports', 'domain.no_superglobals', 'domain.no_wordpress_functions', 'domain.no_util_static', 'domain.no_untyped_constructor', 'domain.no_lenient_from_object', 'domain.no_presentation_dtos', 'domain.no_stdclass', 'application.no_global_racketmanager', 'all.no_alias_class_references', 'all.no_extract', 'all.strict_types', 'all.no_legacy_helper_calls', 'all.no_deprecated_helper_calls' ] as $id ) {
            yield "$id ignores clean entity" => [ $id, 'src/php/Domain/Club/Club.php', $clean_entity ];
        }

        foreach ( [ 'tournament/match.php', 'match-tournament.php', 'includes/matches-team-list.php' ] as $active ) {
            yield "all.no_deprecated_template_includes ignores active $active" => [ 'all.no_deprecated_template_includes', 'templates/matches.php', "<?php\nnamespace Racketmanager;\nrequire RACKETMANAGER_PATH . 'templates/$active';" ];
        }
        yield 'all.no_deprecated_template_includes ignores tournament match sibling' => [ 'all.no_deprecated_template_includes', 'templates/tournament/draw-body.php', "<?php\nnamespace Racketmanager;\nrequire __DIR__ . '/tournament/match.php';" ];
        yield 'domain.no_lenient_from_object allows factory calls in services' => [ 'domain.no_lenient_from_object', 'src/php/Services/Team_Service.php', "<?php\nnamespace Racketmanager\\Services;\nuse Racketmanager\\Domain\\Club\\Club_Factory;\nclass Team_Service { function f( \$row ) { return Club_Factory::from_object( \$row ); } }" ];
        yield 'domain.no_lenient_from_object excludes entity delegation wrapper' => [ 'domain.no_lenient_from_object', 'src/php/Domain/Club/Club.php', $ns . 'use Racketmanager\Domain\Club\Club_Factory;' . "\n" . 'class Club { public static function from_object( object $row ) { return Club_Factory::from_object( $row ); } }' ];
        yield 'domain.no_wordpress_functions ignores PHP built-ins and domain methods' => [ 'domain.no_wordpress_functions', 'src/php/Domain/Club/Club.php', $ns . 'class Club { function f( array $a ) { return [ get_class( $this ), array_map( "trim", $a ), is_array( $a ), current( $a ), date( "Y" ), $this->translate(), self::sanitize_name( "x" ) ]; } function translate() {} static function sanitize_name( $n ) {} }' ];
        yield 'application.no_presentation_imports allows Application and Domain' => [ 'application.no_presentation_imports', 'src/php/Application/Club/Handlers/H.php', "<?php\nnamespace Racketmanager\\Application\\Club\\Handlers;\nuse Racketmanager\\Application\\Club\\Queries\\Get_Club_Query;\nuse Racketmanager\\Domain\\Club\\Club;\nclass H { function f( Get_Club_Query \$q ): Club { return new Club(); } }" ];
        yield 'domain.no_outer_layer_imports allows Domain and Domain exceptions' => [ 'domain.no_outer_layer_imports', 'src/php/Domain/Club/Club.php', $ns . 'use Racketmanager\Domain\Team\Team; use Racketmanager\Domain\Shared\Exceptions\Plugin_Exception; use Racketmanager\Domain\Ports\Clock_Interface;' . "\n" . 'class Club {}' ];
        yield 'domain.no_outer_layer_imports allows bounded-context repository ports' => [ 'domain.no_outer_layer_imports', 'src/php/Domain/Club/Club.php', $ns . 'use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;' . "\n" . 'class Club { public function __construct( Club_Repository_Interface $clubs ) {} }' ];
        yield 'application.no_outer_layer_imports allows Application, Domain and Exceptions' => [ 'application.no_outer_layer_imports', 'src/php/Application/Club/Handlers/H.php', "<?php\nnamespace Racketmanager\\Application\\Club\\Handlers;\nuse Racketmanager\Application\Ports\Json_Result; use Racketmanager\Application\Ports\Scheduler_Interface; use Racketmanager\Domain\Club\Club; use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;\nclass H {}" ];
        yield 'application.no_concrete_repositories allows interfaces' => [ 'application.no_concrete_repositories', 'src/php/Application/Club/Handlers/H.php', "<?php\nnamespace Racketmanager\\Application\\Club\\Handlers;\nuse Racketmanager\\Repositories\\Interfaces\\Club_Repository_Interface;\nclass H { public function __construct( private Club_Repository_Interface \$r ) {} }" ];
        yield 'services.no_concrete_repositories allows interfaces' => [ 'services.no_concrete_repositories', 'src/php/Services/Team_Service.php', "<?php\nnamespace Racketmanager\\Services;\nuse Racketmanager\\Repositories\\Interfaces\\Team_Repository_Interface;\nclass Team_Service { public function __construct( private Team_Repository_Interface \$repository ) {} }" ];
        yield 'services.no_concrete_repositories excludes the DI composition root' => [ 'services.no_concrete_repositories', 'src/php/Services/Container/Providers/Team_Service_Provider.php', "<?php\nnamespace Racketmanager\\Services\\Container\\Providers;\nuse Racketmanager\\Repositories\\Team_Repository;\nclass Team_Service_Provider { public function register(): Team_Repository { return new Team_Repository(); } }" ];
        yield 'all.no_legacy_helper_calls ignores root \\seo_url and methods' => [ 'all.no_legacy_helper_calls', 'src/php/Services/X.php', "<?php\nnamespace Racketmanager\\Services;\nclass X { function f( \$o ) { return [ \\seo_url( 'x' ), \$o->get_league(), self::get_team() ]; } static function get_team() {} }" ];
        yield 'all.no_get_instance_outside_bootstrap excludes the bootstrap' => [ 'all.no_get_instance_outside_bootstrap', 'src/php/Infrastructure/Wordpress/Bootstrap/Plugin_Bootstrap.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Bootstrap;\nuse Racketmanager\\Admin;\nclass Plugin_Bootstrap { static function launch() { return Admin::get_instance(); } }" ];
        yield 'services.no_presentation_imports excludes Container_Bootstrap' => [ 'services.no_presentation_imports', 'src/php/Services/Container/Container_Bootstrap.php', "<?php\nnamespace Racketmanager\\Services\\Container;\nuse Racketmanager\\Admin\\Admin_Screens_Service_Provider;\nclass Container_Bootstrap {}" ];
        yield 'all.no_alias_class_references allows the PSR-4 targets' => [ 'all.no_alias_class_references', 'src/php/Services/X.php', "<?php\nnamespace Racketmanager\\Services;\nuse Racketmanager\\Domain\\Club\\Club;\nuse Racketmanager\\Domain\\Player\\User;\nclass X { function f() { return [ new Club(), User::class ]; } }" ];
        yield 'domain.no_untyped_constructor excludes Domain/DTO' => [ 'domain.no_untyped_constructor', 'src/php/Domain/DTO/Club/Club_Hydration_DTO.php', "<?php\nnamespace Racketmanager\\Domain\\DTO\\Club;\nclass Club_Hydration_DTO { public function __construct( ?object \$raw = null ) {} }" ];
        yield 'admin.no_template_require ignores non-template includes' => [ 'admin.no_template_require', 'src/php/Admin/Admin_League.php', "<?php\nnamespace Racketmanager\\Admin;\nclass Admin_League { function f() { require_once RACKETMANAGER_PATH . 'src/php/Services/X.php'; } }" ];
        yield 'templates.no_globals_or_db ignores local variables' => [ 'templates.no_globals_or_db', 'templates/x.php', "<?php\nnamespace Racketmanager;\necho \$vm->title, \$post->ID;" ];
        yield 'templates.no_do_shortcode ignores Template_Tag_Dispatcher' => [ 'templates.no_do_shortcode', 'templates/x.php', "<?php\nnamespace Racketmanager;\nfunction c() { return \\Racketmanager\\Infrastructure\\Wordpress\\Templates\\Template_Tag_Dispatcher::render( 'club' ); }" ];
        yield 'templates.no_unresolved_function_calls allows PHP, WordPress, plugin and allowlisted functions, and ignores methods' => [ 'templates.no_unresolved_function_calls', 'templates/x.php', "<?php\nnamespace Racketmanager;\necho esc_html( (string) strlen( 'hello' ) );\n\\Racketmanager\\maybe_buffer_export( 'test' );\nsydney_masonry_data();\n\$vm->render();\n\\Racketmanager\\Presentation\\Formatters\\Currency_Formatter::format_currency( 10 );" ];

        // November 2026 audit rules (N1–N10).
        yield 'domain.no_public_mutable_properties ignores readonly, private(set), static, const and non-public' => [ 'domain.no_public_mutable_properties', 'src/php/Domain/Competition/Competition.php', "<?php\nnamespace Racketmanager\\Domain\\Competition;\n" . 'class Competition { public const int MAX = 1; public readonly int $id; public private(set) string $name = ""; public static array $cache = []; protected int $a = 0; private int $b = 0; public function __construct( public readonly int $x = 0, public protected(set) int $y = 0, private int $z = 0 ) { $this->id = 1; } }' ];
        yield 'domain.no_public_mutable_properties does not apply outside entity files' => [ 'domain.no_public_mutable_properties', 'src/php/Domain/DTO/Club/Club_Hydration_DTO.php', "<?php\nnamespace Racketmanager\\Domain\\DTO\\Club;\n" . 'class Club_Hydration_DTO { public int $id = 0; }' ];
        yield 'application.no_concrete_services allows Services interfaces and Application ports' => [ 'application.no_concrete_services', 'src/php/Application/Club/Handlers/H.php', "<?php\nnamespace Racketmanager\\Application\\Club\\Handlers;\nuse Racketmanager\\Services\\Flash_Message_Store_Interface;\nuse Racketmanager\\Application\\Club\\Ports\\Club_Finder_Interface;\nuse Racketmanager\\Repositories\\Interfaces\\Club_Repository_Interface;\nclass H { public function __construct( private Flash_Message_Store_Interface \$f, private Club_Finder_Interface \$c, private Club_Repository_Interface \$r ) {} }" ];
        yield 'application.no_concrete_services does not apply to Services' => [ 'application.no_concrete_services', 'src/php/Services/Team_Service.php', "<?php\nnamespace Racketmanager\\Services;\nclass Team_Service { public function __construct( private Club_Service \$c ) {} }" ];
        yield 'ports.max_methods allows 10 methods' => [ 'ports.max_methods', 'src/php/Application/Club/Ports/P_Interface.php', "<?php\nnamespace Racketmanager\\Application\\Club\\Ports;\ninterface P_Interface { function m0(); function m1(); function m2(); function m3(); function m4(); function m5(); function m6(); function m7(); function m8(); function m9(); }" ];
        yield 'ports.max_methods ignores interfaces outside Ports directories' => [ 'ports.max_methods', 'src/php/Application/Club/Handlers/P_Interface.php', "<?php\nnamespace Racketmanager\\Application\\Club\\Ports;\ninterface P_Interface { function m0(); function m1(); function m2(); function m3(); function m4(); function m5(); function m6(); function m7(); function m8(); function m9(); function m10(); }" ];
        yield 'application.no_wordpress_heavy_class allows 5 calls' => [ 'application.no_wordpress_heavy_class', 'src/php/Application/Club/Handlers/H.php', "<?php\nnamespace Racketmanager\\Application\\Club\\Handlers;\nclass H { function f() { get_option( 'a0' ); get_option( 'a1' ); get_option( 'a2' ); get_option( 'a3' ); get_option( 'a4' ); } }" ];
        yield 'application.no_wordpress_heavy_class ignores translation calls' => [ 'application.no_wordpress_heavy_class', 'src/php/Application/Club/Handlers/H.php', "<?php\nnamespace Racketmanager\\Application\\Club\\Handlers;\nclass H { function f() { get_option( 'a0' ); get_option( 'a1' ); get_option( 'a2' ); get_option( 'a3' ); get_option( 'a4' ); __( 'x' ); __( 'y' ); _e( 'z' ); } }" ];
        yield 'application.no_wordpress_classes ignores WP_Error in docblocks and strings, and typed exceptions' => [ 'application.no_wordpress_classes', 'src/php/Application/Club/Handlers/H.php', "<?php\nnamespace Racketmanager\\Application\\Club\\Handlers;\nuse Racketmanager\\Domain\\Shared\\Validation_Failed_Exception;\n/** Replaces WP_Error with a typed exception. */\nclass H { function f( array \$errors ): void { \$label = 'WP_Error'; throw new Validation_Failed_Exception( \$errors ); } }" ];
        yield 'application.no_wordpress_classes does not apply to Infrastructure' => [ 'application.no_wordpress_classes', 'src/php/Infrastructure/Wordpress/Ajax/Club_Ajax_Adapter.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Ajax;\nclass Club_Ajax_Adapter { function f( \\WP_Error \$error ): \\WP_Error { return \$error; } }" ];
        yield 'application.no_util_static ignores instance methods and other statics' => [ 'application.no_util_static', 'src/php/Application/Club/Handlers/H.php', "<?php\nnamespace Racketmanager\\Application\\Club\\Handlers;\nuse Racketmanager\\Domain\\Club\\Club_Factory;\nclass H { function f( \$util, \$row ) { return [ \$util->seo_url( 'x' ), Club_Factory::from_object( \$row ), self::seo_url() ]; } static function seo_url() {} }" ];
        yield 'application.no_global_wp ignores locals named like globals and other globals' => [ 'application.no_global_wp', 'src/php/Application/Club/Handlers/H.php', "<?php\nnamespace Racketmanager\\Application\\Club\\Handlers;\nclass H { function f( \$post ) { global \$wpdb; \$wp = 1; return [ \$post->ID, \$wp, \$GLOBALS['racketmanager'] ]; } }" ];
        yield 'application.no_global_wp does not apply to Infrastructure' => [ 'application.no_global_wp', 'src/php/Infrastructure/Wordpress/Request/Wp_Query_Vars.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Request;\nclass Wp_Query_Vars { function f() { global \$wp; return \$wp->query_vars; } }" ];
        yield 'application.no_request_parsing allows pure DTOs and handlers' => [ 'application.no_request_parsing', 'src/php/Application/Club/Commands/Update_Club_Command.php', "<?php\nnamespace Racketmanager\\Application\\Club\\Commands;\nfinal readonly class Update_Club_Command { public function __construct( public ?int \$club_id = null, public ?string \$name = null ) {} }" ];
        yield 'application.no_request_parsing does not apply to Infrastructure request parsers' => [ 'application.no_request_parsing', 'src/php/Infrastructure/Wordpress/Request/Club/Club_Request_Parser.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Request\\Club;\nclass Club_Request_Parser { function f( \$p ) { return sanitize_text_field( wp_unslash( \$p ) ); } }" ];
        yield 'services.no_wp_error ignores is_wp_error(), strings and comments' => [ 'services.no_wp_error', 'src/php/Services/Player_Service.php', "<?php\nnamespace Racketmanager\\Services;\n/** WP_Error */ class Player_Service { function f( \$r ) { \$s = 'WP_Error'; return is_wp_error( \$r ) ? \$s : null; } }" ];
        yield 'services.no_wp_error does not apply to Application' => [ 'services.no_wp_error', 'src/php/Application/Club/Handlers/H.php', "<?php\nnamespace Racketmanager\\Application\\Club\\Handlers;\nclass H { function f() { return new \\WP_Error( \"x\" ); } }" ];
        yield 'services.no_superglobals ignores strings, comments and locals' => [ 'services.no_superglobals', 'src/php/Services/Login.php', "<?php\nnamespace Racketmanager\\Services;\n/** \$_POST */ class Login { function f( array \$post, array \$request ) { \$s = '\$_GET'; return [ \$post['x'], \$request['y'], \$s ]; } }" ];
        yield 'services.no_superglobals does not apply to Infrastructure or Admin' => [ 'services.no_superglobals', 'src/php/Infrastructure/Wordpress/Request/Request_Parser.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Request;\nclass Request_Parser { function f() { return \$_POST['x'] ?? \$_GET['y']; } }" ];
        yield 'services.no_wordpress_hooks ignores do_action/apply_filters and methods named add_action' => [ 'services.no_wordpress_hooks', 'src/php/Services/Team_Service.php', "<?php\nnamespace Racketmanager\\Services;\nclass Team_Service { function f( \$o ) { do_action( 'x' ); \$v = apply_filters( 'y', 1 ); \$o->add_action( 'z' ); return \$v; } }" ];
        yield 'services.no_wordpress_hooks does not apply to Infrastructure' => [ 'services.no_wordpress_hooks', 'src/php/Infrastructure/Wordpress/Hooks/Hook_Registrar.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Hooks;\nclass Hook_Registrar { function f() { add_action( 'init', fn() => 1 ); add_shortcode( 'x', fn() => '' ); } }" ];
        yield 'all.no_fallback_construction ignores value objects, PHP/WP classes, ?: and plain new' => [ 'all.no_fallback_construction', 'src/php/Services/Team_Service.php', "<?php\nnamespace Racketmanager\\Services;\nuse DateTimeImmutable;\nuse Racketmanager\\Domain\\Value_Objects\\Money;\nuse Racketmanager\\Repositories\\Team_Repository;\nclass Team_Service { function f( \$a, \$b, \$c ) { return [ \$a ?? new DateTimeImmutable(), \$b ?? new Money( 0 ), \$c ?? new \\stdClass(), \$c ?: new Team_Repository(), new Team_Repository(), \$a ?? \$b ]; } }" ];
        yield 'all.no_fallback_construction excludes the container and bootstrap' => [ 'all.no_fallback_construction', 'src/php/Services/Container/Providers/League_Service_Provider.php', "<?php\nnamespace Racketmanager\\Services\\Container\\Providers;\nuse Racketmanager\\Repositories\\Team_Repository;\nclass P { function f( \$r ) { return \$r ?? new Team_Repository(); } }" ];
        yield 'all.no_test_seams ignores clean entity with business reset' => [ 'all.no_test_seams', 'src/php/Domain/Fixture/Fixture.php', "<?php\nnamespace Racketmanager\\Domain\\Fixture;\nclass Fixture { private ?int \$home_points = 5; public function reset_result(): void { \$this->home_points = null; } }" ];
        yield 'all.no_test_seams ignores non-test @internal docblock' => [ 'all.no_test_seams', 'src/php/Domain/Club/Club.php', "<?php\nnamespace Racketmanager\\Domain\\Club;\nclass Club { /** @internal Used by internal event dispatcher */ public function dispatch(): void {} }" ];
        yield 'all.no_test_seams ignores testing prose in docblock' => [ 'all.no_test_seams', 'src/php/Domain/Club/Club.php', "<?php\nnamespace Racketmanager\\Domain\\Club;\nclass Club { /** Useful for testing whether the club is active */ public function is_active(): bool { return true; } }" ];
        yield 'all.no_test_seams ignores lazy cache initialization' => [ 'all.no_test_seams', 'src/php/Domain/Club/Club.php', "<?php\nnamespace Racketmanager\\Domain\\Club;\nclass Club { private static ?array \$c = null; public static function cache(): array { if ( null === self::\$c ) { self::\$c = []; } return self::\$c; } }" ];
        yield 'all.no_test_seams ignores static cache flush (business invalidation)' => [ 'all.no_test_seams', 'src/php/Domain/Club/Club.php', "<?php\nnamespace Racketmanager\\Domain\\Club;\nclass Club { private static ?array \$cache = []; /** Invalidate cached lookups after club rename. */ public static function flush_cache(): void { self::\$cache = null; } }" ];
        yield 'all.no_test_seams ignores static cache cleared with empty array' => [ 'all.no_test_seams', 'src/php/Domain/Club/Club.php', "<?php\nnamespace Racketmanager\\Domain\\Club;\nclass Club { private static array \$cache = [ 1 ]; public static function clear(): void { self::\$cache = []; } }" ];
        yield 'all.no_test_seams ignores isset-guarded lazy init' => [ 'all.no_test_seams', 'src/php/Domain/Club/Club.php', "<?php\nnamespace Racketmanager\\Domain\\Club;\nclass Club { private static ?array \$cache = null; public static function cache(): array { if ( ! isset( self::\$cache ) ) { self::\$cache = []; } return self::\$cache; } }" ];
        yield 'all.no_test_seams ignores empty-guarded lazy init' => [ 'all.no_test_seams', 'src/php/Domain/Club/Club.php', "<?php\nnamespace Racketmanager\\Domain\\Club;\nclass Club { private static array \$cache = []; public static function cache(): array { if ( empty( self::\$cache ) ) { self::\$cache = []; } return self::\$cache; } }" ];
        yield 'all.no_test_seams ignores null-check with reset in else branch' => [ 'all.no_test_seams', 'src/php/Domain/Club/Club.php', "<?php\nnamespace Racketmanager\\Domain\\Club;\nclass Club { private static ?array \$cache = null; public static function cache(): array { if ( null === self::\$cache ) { return []; } else { self::\$cache = []; } return self::\$cache; } }" ];
        yield 'all.no_test_seams ignores null-check on another property' => [ 'all.no_test_seams', 'src/php/Domain/Club/Club.php', "<?php\nnamespace Racketmanager\\Domain\\Club;\nclass Club { private static ?array \$other = null; private static ?array \$cache = null; public static function cache(): array { if ( null === self::\$other ) { self::\$cache = []; } return []; } }" ];
        yield 'all.no_test_seams ignores e-mail address containing @test in docblock' => [ 'all.no_test_seams', 'src/php/Domain/Club/Club.php', "<?php\nnamespace Racketmanager\\Domain\\Club;\nclass Club { /** Sends to admin@test.example when the club is renamed. */ public function notify(): void {} }" ];
        yield 'all.no_test_seams ignores business prose mentioning testing' => [ 'all.no_test_seams', 'src/php/Domain/Club/Club.php', "<?php\nnamespace Racketmanager\\Domain\\Club;\nclass Club { /** Used for testing the remote connection. */ public function ping(): bool { return true; } }" ];
        yield 'all.no_test_seams allows approved bootstrap boundary reset' => [ 'all.no_test_seams', 'src/php/Infrastructure/Wordpress/Bootstrap/Plugin_Bootstrap.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Bootstrap;\nclass Plugin_Bootstrap { private static ?object \$container = null; /** @internal For test isolation only */ public static function reset(): void { self::\$container = null; } }" ];
        yield 'all.no_test_seams allows approved bootstrap boundary set_container' => [ 'all.no_test_seams', 'src/php/Infrastructure/Wordpress/Bootstrap/Plugin_Bootstrap.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Bootstrap;\nclass Plugin_Bootstrap { private static ?object \$container = null; /** @internal For test isolation only */ public static function set_container( ?object \$c ): void { self::\$container = \$c; } }" ];
        yield 'all.no_test_seams allows approved template tag dispatcher set_container' => [ 'all.no_test_seams', 'src/php/Infrastructure/Wordpress/Templates/Template_Tag_Dispatcher.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Templates;\nclass Template_Tag_Dispatcher { private static ?object \$container = null; /** @internal For test isolation only */ public static function set_container( ?object \$c ): void { self::\$container = \$c; } }" ];
        yield 'all.no_status_form_literals ignores other literals and out-of-scope files' => [ 'all.no_status_form_literals', 'src/php/Services/Fixture/Fixture_Result_Manager.php', "<?php\nnamespace Racketmanager\\Services\\Fixture;\n" . 'class M { function f() { return \'played\'; } }' ];
        yield 'all.no_status_form_literals ignores comments' => [ 'all.no_status_form_literals', 'src/php/Domain/Fixture/Player_Selection_Policy.php', "<?php\nnamespace Racketmanager\\Domain\\Fixture;\n" . '/** walkover_player1 */ class P { function f() { return 1; } } // walkover_player2' ];
        yield 'all.no_status_form_literals ignores out-of-scope presenter' => [ 'all.no_status_form_literals', 'src/php/Presentation/Presenters/Fixture_Presenter.php', "<?php\nnamespace Racketmanager\\Presentation\\Presenters;\n" . 'class P { function f() { return \'walkover_player1\'; } }' ];
        yield 'all.no_status_form_literals excludes boundary parser' => [ 'all.no_status_form_literals', 'src/php/Infrastructure/Wordpress/Request/Fixture/Fixture_Status_Update_Request.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Request\\Fixture;\n" . 'class R { function f() { return \'walkover_player2\'; } }' ];
        yield 'all.no_status_share_literal excludes canonical value object' => [ 'all.no_status_share_literal', 'src/php/Domain/Fixture/Fixture_Result_Status.php', "<?php\nnamespace Racketmanager\\Domain\\Fixture;\n" . 'class F { function f( $s ) { return \'share\' === $s; } }' ];
        yield 'all.no_status_share_literal ignores dummy player key read' => [ 'all.no_status_share_literal', 'src/php/Services/Validator/Player_Validation_Service.php', "<?php\nnamespace Racketmanager\\Services\\Validator;\n" . 'class P { function f( $d ) { return $d[\'share\']; } }' ];
        yield 'all.no_status_share_literal ignores custom key read and array key' => [ 'all.no_status_share_literal', 'src/php/Domain/Fixture/Rubber.php', "<?php\nnamespace Racketmanager\\Domain\\Fixture;\n" . 'class R { function f( $custom ) { $x = array( \'share\' => 1 ); return $custom[\'share\']; } }' ];
        yield 'all.no_literal_container_keys ignores ::class keys, non-container receivers and other methods' => [ 'all.no_literal_container_keys', 'src/php/Public/Shortcodes.php', "<?php\nnamespace Racketmanager\\Public;\nuse Racketmanager\\Services\\League_Service;\nclass Shortcodes { function f( \$c, \$request, \$container ) { \$c->get( League_Service::class ); \$container->set( League_Service::class, fn() => 1 ); \$this->container->has( League_Service::class ); \$request->get( 'id' ); \$this->settings->get( 'x' ); \$c->resolve( 'x' ); \$c->get( \$id ); } }" ];
        yield 'all.no_literal_resolve_service ignores ::class tokens' => [ 'all.no_literal_resolve_service', 'src/php/Services/Team_Service.php', "<?php\nnamespace Racketmanager\\Services;\nclass Team_Service { function f() { return \$this->resolve_service( Foo::class ); } }" ];
        yield 'all.no_literal_resolve_service ignores unrelated methods' => [ 'all.no_literal_resolve_service', 'src/php/Services/Team_Service.php', "<?php\nnamespace Racketmanager\\Services;\nclass Team_Service { function f() { return \$this->resolve( 'literal_key' ); } }" ];
        yield 'templates.require_vm accepts a template that uses $vm' => [ 'templates.require_vm', 'templates/league.php', "<?php\nnamespace Racketmanager;\n/** @var object \$vm */\necho esc_html( \$vm->title );" ];
        yield 'templates.require_vm does not apply to src' => [ 'templates.require_vm', 'src/php/Services/Team_Service.php', "<?php\nnamespace Racketmanager\\Services;\nclass Team_Service {}" ];
        yield 'templates.require_vm does not apply to static templates' => [ 'templates.require_vm', 'templates/includes/loading.php', "<?php\nnamespace Racketmanager;\n?><div class=\"loading\"></div>" ];
        yield 'admin.no_admin_display_inheritance ignores imports, type hints and new' => [ 'admin.no_admin_display_inheritance', 'src/php/Admin/Admin_Screens_Service_Provider.php', "<?php\nnamespace Racketmanager\\Admin;\nuse Racketmanager\\Admin\\Admin_Display;\nclass P { function f( Admin_Display \$d ) { return new Admin_Display(); } }" ];
        yield 'admin.no_admin_display_inheritance ignores other parents' => [ 'admin.no_admin_display_inheritance', 'src/php/Admin/Admin_Result.php', "<?php\nnamespace Racketmanager\\Admin;\nfinal readonly class Admin_Result extends Admin_Bridge { use Completes_Admin_Requests; }" ];
        yield 'infrastructure.superglobals_only_in_request allows Request directory' => [ 'infrastructure.superglobals_only_in_request', 'src/php/Infrastructure/Wordpress/Request/Club/Club_Request_Parser.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Request\\Club;\nclass Club_Request_Parser { function f() { return \$_POST['name']; } }" ];
        yield 'repositories.require_wpdb_injection allows required wpdb and other optional params' => [ 'repositories.require_wpdb_injection', 'src/php/Repositories/Club_Repository.php', "<?php\nnamespace Racketmanager\\Repositories;\nclass Club_Repository { public function __construct( \\wpdb \$wpdb, ?Foo \$foo = null, int \$n = 0 ) {} }" ];
        yield 'repositories.no_wpdb_connection_fallback ignores plain wpdb' => [ 'repositories.no_wpdb_connection_fallback', 'src/php/Repositories/Club_Repository.php', "<?php\nnamespace Racketmanager\\Repositories;\nclass Club_Repository { public function __construct( private \\wpdb \$wpdb ) {} }" ];
        yield 'all.no_racketmanager_singleton ignores Public_Api' => [ 'all.no_racketmanager_singleton', 'src/php/Services/X.php', "<?php\nnamespace Racketmanager\\Services;\nuse Racketmanager\\Public_Api;\nclass X {}" ];
        yield 'all.no_racketmanager_singleton ignores similar names, docblocks and strings' => [ 'all.no_racketmanager_singleton', 'src/php/Services/X.php', "<?php\nnamespace Racketmanager\\Services;\nuse Racketmanager\\RacketManager_Something;\n/** @package RacketManager */\nclass X { function f() { return 'RacketManager'; } }" ];
        yield 'all.no_globals_rendering_state ignores other globals and locals' => [ 'all.no_globals_rendering_state', 'src/php/Services/X.php', "<?php\nnamespace Racketmanager\\Services;\nclass X { function f( \$league ) { return [ \$GLOBALS['shortcode_tags'], \$league, \$GLOBALS['wpdb'] ]; } }" ];
        yield 'repositories.require_wpdb_injection allows required wpdb in migration' => [ 'repositories.require_wpdb_injection', 'src/php/Infrastructure/Migration/Serialized_Data_Migration_Service.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Migration;\nclass Serialized_Data_Migration_Service { public function __construct( private \\wpdb \$wpdb ) {} }" ];
        yield 'templates.no_vars_fallback allows vm and this' => [ 'templates.no_vars_fallback', 'templates/league.php', "<?php\nnamespace Racketmanager;\n\$x = \$vm->name ?? \$vm->default ?? '';" ];
        yield 'services.no_direct_notification_calls ignores dispatch, definitions and other methods' => [ 'services.no_direct_notification_calls', 'src/php/Services/Fixture_Result_Manager.php', "<?php\nnamespace Racketmanager\\Services;\nclass Fixture_Result_Manager { function f( \$e ) { \$this->events->dispatch( \$e ); \$this->notify(); } function send_result_notification() {} }" ];
        yield 'all.no_wp_redirect ignores wp_safe_redirect, methods and strings' => [ 'all.no_wp_redirect', 'src/php/Infrastructure/Wordpress/Portal/Portal_Page_Router.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Portal;\nclass R { function f( \$o, string \$u ) { \$s = 'wp_redirect'; wp_safe_redirect( \$u, 302 ); \$o->wp_redirect( \$u ); return \$s; } }" ];
        yield 'services.no_direct_notification_calls does not apply outside Services' => [ 'services.no_direct_notification_calls', 'src/php/Infrastructure/Wordpress/Notifications/Notifier.php', "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Notifications;\nclass Notifier { function f() { \$this->svc->notify_withdrawn_team( 1, 2, '3' ); } }" ];
    }

    #[DataProvider( 'negative_cases' )]
    public function test_rule_ignores_clean_code( string $rule_id, string $path, string $code ): void {
        $rule       = Layer_Rules::get( $rule_id );
        $file       = Source_Scanner::scan_source( $code, $path );
        $violations = new Rule_Evaluator()->evaluate( $rule, [ $path => $file ] );

        self::assertNull( $file->parse_error, $file->parse_error ?? '' );
        self::assertSame( [], array_map( static fn( Violation $v ): string => $v->describe(), $violations ) );
    }

    /**
     * @param array<string,int> $parents Parent interface => method count.
     */
    private static function composite_violations( array $sizes, int $own ): array {
        $ns    = 'Application\\Club\\Ports';
        $files = [];
        $names = [];
        foreach ( $sizes as $name => $count ) {
            $path           = "src/php/Application/Club/Ports/$name.php";
            $names[]        = "\\Racketmanager\\$ns\\$name";
            $code           = "<?php\nnamespace Racketmanager\\$ns;\ninterface $name { " . implode( ' ', array_map( static fn( int $i ): string => "function {$name}_$i();", range( 1, $count ) ) ) . ' }';
            $files[ $path ] = Source_Scanner::scan_source( $code, $path );
        }
        $path           = 'src/php/Application/Club/Ports/Composite_Interface.php';
        $code           = "<?php\nnamespace Racketmanager\\$ns;\ninterface Composite_Interface extends " . implode( ', ', array_keys( $sizes ) ) . ' { ' . implode( ' ', array_map( static fn( int $i ): string => "function own_$i();", $own > 0 ? range( 1, $own ) : [] ) ) . ' }';
        $files[ $path ] = Source_Scanner::scan_source( $code, $path );

        return new Rule_Evaluator()->evaluate( Layer_Rules::get( 'ports.max_methods' ), $files );
    }

    public function test_ports_max_methods_counts_inherited_methods(): void {
        $violations = self::composite_violations( [ 'A_Interface' => 6, 'B_Interface' => 6 ], 0 );

        self::assertCount( 1, $violations );
        self::assertStringContainsString( 'Composite_Interface has 12 methods', $violations[0]->detail );
    }

    public function test_ports_max_methods_allows_small_composites(): void {
        self::assertSame( [], self::composite_violations( [ 'A_Interface' => 5, 'B_Interface' => 4 ], 1 ) );
    }

    public function test_template_rules_report_exact_counts(): void {
        $path = 'templates/x.php';
        $code = "<?php\ninclude 'a.php'; include \$b;\nFoo::bar(); \$c::baz();";
        $file = Source_Scanner::scan_source( $code, $path );
        $eval = new Rule_Evaluator();

        self::assertCount( 2, $eval->evaluate( Layer_Rules::get( 'templates.no_path_require' ), [ $path => $file ] ) );
        self::assertCount( 2, $eval->evaluate( Layer_Rules::get( 'templates.no_static_call' ), [ $path => $file ] ) );
        self::assertSame( '{expr}', $file->dynamic_static_calls[0]['class'] );
        self::assertCount( 1, $file->static_calls );
    }

    public function test_wordpress_function_patterns_do_not_match_php_built_ins(): void {
        $matches = [];
        foreach ( Layer_Rules::WORDPRESS_FUNCTIONS as $pattern ) {
            foreach ( get_defined_functions()['internal'] as $function ) {
                if ( Name_Pattern::matches( $pattern, $function ) ) {
                    $matches[] = "$pattern -> $function";
                }
            }
        }

        self::assertSame( [], $matches, 'A WordPress-function pattern must never match a PHP built-in, or Domain code would be penalised for plain PHP.' );
    }

    public function test_every_catalogue_rule_has_a_positive_case(): void {
        $covered = [];
        foreach ( self::positive_cases() as $case ) {
            $covered[ $case[0] ] = true;
        }

        self::assertSame( [], array_values( array_diff( Layer_Rules::ids(), array_keys( $covered ) ) ), 'Every rule needs a positive detection case in this test.' );
    }

    public function test_for_prefix_and_provide_partition_the_catalogue(): void {
        $all      = Layer_Rules::ids();
        $provided = [];
        foreach ( [ [ 'domain.' ], [ 'application.' ], [ 'services.', 'repositories.' ], [ 'infrastructure.', 'presentation.' ], [ 'all.', 'templates.', 'admin.', 'ports.', 'scanner.' ] ] as $prefixes ) {
            foreach ( Layer_Rules::provide( ...$prefixes ) as $id => $args ) {
                self::assertArrayNotHasKey( $id, $provided, "Rule `$id` is provided by more than one prefix group." );
                self::assertSame( $id, $args[0]->id );
                $provided[ $id ] = true;
            }
        }

        self::assertSame( $all, array_keys( $provided ) );
        self::assertSame( [], Layer_Rules::for_prefix( 'nope.' ) );
    }

    public function test_catalogue_modes_match_the_audit(): void {
        $strict = array_keys( array_filter( Layer_Rules::all(), static fn( $rule ): bool => Rule_Mode::STRICT === $rule->mode ) );

        self::assertSame(
            [
                'domain.no_wpdb',
                'domain.no_outer_layer_imports',
                'domain.no_superglobals',
                'domain.no_wordpress_functions',
                'domain.no_util_static',
                'domain.no_untyped_constructor',
                'domain.no_lenient_from_object',
                'domain.no_public_mutable_properties',
                'domain.no_presentation_dtos',
                'domain.no_stdclass',
                'domain.no_clock_reads',
                'application.no_wpdb',
                'application.no_global_racketmanager',
                'application.no_superglobals',
                'application.no_concrete_repositories',
                'application.no_presentation_imports',
                'application.no_concrete_services',
                'application.no_util_static',
                'application.no_global_wp',
                'application.no_request_parsing',
                'application.no_outer_layer_imports',
                'application.no_wordpress_functions',
                'application.no_translation_calls',
                'application.no_wordpress_heavy_class',
                'application.no_wordpress_classes',
                'services.no_wpdb',
                'services.no_global_racketmanager',
                'services.no_presentation_imports',
                'services.no_concrete_repositories',
                'repositories.no_service_imports',
                'services.no_superglobals',
                'services.no_wordpress_hooks',
                'services.no_wp_error',
                'services.no_direct_notification_calls',
                'repositories.no_php_serialize',
                'repositories.no_global_wpdb',
                'repositories.require_wpdb_injection',
                'repositories.no_wpdb_connection_fallback',
                'infrastructure.superglobals_only_in_request',
                'presentation.no_concrete_services',
                'presentation.no_repository_ports',
                'all.no_legacy_helper_calls',
                'all.no_deprecated_helper_calls',
                'all.no_deprecated_template_includes',
                'all.no_get_instance_outside_bootstrap',
                'all.no_racketmanager_singleton',
                'all.no_alias_class_references',
                'all.strict_types',
                'all.no_extract',
                'all.no_wp_redirect',
                'all.no_fallback_construction',
                'all.no_literal_container_keys',
                'all.no_status_form_literals',
                'all.no_status_share_literal',
                'all.no_literal_resolve_service',
                'all.no_test_seams',
                'all.no_globals_rendering_state',
                'all.no_globals_write',
                'templates.no_globals_or_db',
                'templates.no_global_racketmanager',
                'templates.no_do_shortcode',
                'templates.no_legacy_helper_calls',
                'templates.require_vm',
                'templates.no_unresolved_function_calls',
                'templates.no_vars_fallback',
                'admin.no_template_require',
                'admin.no_admin_display_inheritance',
                'admin.no_superglobals',
                'admin.no_concrete_services',
                'scanner.parse_error',
            ],
            $strict
        );
    }

    public function test_domain_no_stdclass_excludes_serialization_and_encoding_utilities(): void {
        $rule = Layer_Rules::get( 'domain.no_stdclass' );
        self::assertFalse( $rule->applies_to( 'src/php/Domain/Value_Objects/Json_Encoder.php' ) );
        self::assertFalse( $rule->applies_to( 'src/php/Domain/Scoring/Set_Normalizer.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Domain/Fixture/Fixture.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Domain/Competition/League.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Domain/Competition/Ports/League_Team_Repository_Interface.php' ) );
    }

    public function test_services_no_global_racketmanager_applies_to_plugin_bootstrap(): void {
        $rule = Layer_Rules::get( 'services.no_global_racketmanager' );
        self::assertTrue( $rule->applies_to( 'src/php/Infrastructure/Wordpress/Bootstrap/Plugin_Bootstrap.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Services/Team_Service.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Admin/Admin_League.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Admin/Presenters/Admin_Date_Presenter.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Public_Api.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Admin.php' ) );
    }

    public function test_services_no_global_racketmanager_flags_admin_root_class(): void {
        $rule       = Layer_Rules::get( 'services.no_global_racketmanager' );
        $evaluator  = new Rule_Evaluator();
        $path       = 'src/php/Admin.php';
        $code       = "<?php\nnamespace Racketmanager;\nclass Admin { function f() { global \$racketmanager; } }";
        $file_obj   = Source_Scanner::scan_source( $code, $path );
        $violations = $evaluator->evaluate( $rule, [ $path => $file_obj ] );

        self::assertCount( 1, $violations );
        self::assertStringContainsString( 'global $racketmanager', $violations[0]->detail );
    }

    public function test_services_no_presentation_imports_excludes_container_bootstrap(): void {
        $rule = Layer_Rules::get( 'services.no_presentation_imports' );
        self::assertFalse( $rule->applies_to( 'src/php/Services/Container/Container_Bootstrap.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Services/Team_Service.php' ) );
    }

    public function test_services_no_concrete_repositories_is_scoped_to_services_and_excludes_composition_root(): void {
        $rule = Layer_Rules::get( 'services.no_concrete_repositories' );
        self::assertTrue( $rule->applies_to( 'src/php/Services/Team_Service.php' ) );
        self::assertFalse( $rule->applies_to( 'src/php/Services/Container/Providers/Team_Service_Provider.php' ) );
        self::assertFalse( $rule->applies_to( 'src/php/Repositories/Team_Repository.php' ) );
    }

    public function test_repositories_no_service_imports_flags_services_import_under_infrastructure_persistence(): void {
        $rule       = Layer_Rules::get( 'repositories.no_service_imports' );
        $evaluator  = new Rule_Evaluator();
        $path       = 'src/php/Infrastructure/Persistence/Some_Persistence_Repository.php';
        $code       = "<?php\nnamespace Racketmanager\\Infrastructure\\Persistence;\nuse Racketmanager\\Services\\Team_Service;\nclass Some_Persistence_Repository {}";
        $file_obj   = Source_Scanner::scan_source( $code, $path );
        $violations = $evaluator->evaluate( $rule, [ $path => $file_obj ] );

        self::assertCount( 1, $violations );
        self::assertStringContainsString( 'depends on Racketmanager\\Services\\Team_Service', $violations[0]->detail );
    }

    public function test_repositories_no_php_serialize_excludes_migration_service_alone(): void {
        $rule = Layer_Rules::get( 'repositories.no_php_serialize' );
        self::assertFalse( $rule->applies_to( 'src/php/Infrastructure/Migration/Serialized_Data_Migration_Service.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Repositories/Competition_Repository.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Repositories/League_Repository.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Infrastructure/Events/Wordpress_Async_Domain_Event_Queue.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Infrastructure/Persistence/Some_Repository.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Services/Upgrade.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Admin/Controllers/Upgrade_Admin_Controller.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Application/Club/Handlers/Register_Club_Handler.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Domain/Shared/Json_Column.php' ) );
    }

    public function test_all_no_fallback_construction_excludes_container_and_bootstrap(): void {
        $rule = Layer_Rules::get( 'all.no_fallback_construction' );
        self::assertFalse( $rule->applies_to( 'src/php/Services/Container/Simple_Container.php' ) );
        self::assertFalse( $rule->applies_to( 'src/php/Services/Container/Container_Bootstrap.php' ) );
        self::assertFalse( $rule->applies_to( 'src/php/Services/Container/Providers/League_Service_Provider.php' ) );
        self::assertFalse( $rule->applies_to( 'src/php/Infrastructure/Wordpress/Bootstrap/Plugin_Bootstrap.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Services/Validator.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Infrastructure/Wordpress/Ajax/Account_Ajax_Adapter.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Presentation/Adapters/Competition_Shortcode_Adapter.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Admin/Admin_Screens_Service_Provider.php' ) );
        self::assertFalse( $rule->applies_to( 'templates/league.php' ) );
    }

    public function test_all_no_literal_container_keys_includes_providers(): void {
        $rule = Layer_Rules::get( 'all.no_literal_container_keys' );
        self::assertTrue( $rule->applies_to( 'src/php/Services/Container/Container_Bootstrap.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Services/Container/Providers/League_Service_Provider.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Admin/Admin_Screens_Service_Provider.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Public/Shortcodes.php' ) );
        self::assertFalse( $rule->applies_to( 'templates/league.php' ) );
    }

    public function test_domain_no_public_mutable_properties_is_scoped_to_entity_files(): void {
        $rule = Layer_Rules::get( 'domain.no_public_mutable_properties' );
        foreach ( Layer_Rules::DOMAIN_ENTITY_FILES as $path ) {
            self::assertTrue( $rule->applies_to( $path ), $path );
        }
        self::assertFalse( $rule->applies_to( 'src/php/Domain/DTO/Club/Club_Hydration_DTO.php' ) );
        self::assertFalse( $rule->applies_to( 'src/php/Domain/Competition/Scheduling/Schedule_Engine.php' ) );
        self::assertFalse( $rule->applies_to( 'src/php/Domain/Value_Objects/Money.php' ) );
        self::assertFalse( $rule->applies_to( 'src/php/Services/Team_Service.php' ) );
    }

    public function test_layer_scoped_november_rules_leave_infrastructure_and_admin_alone(): void {
        $infrastructure = 'src/php/Infrastructure/Wordpress/Request/Request_Parser.php';
        $admin          = 'src/php/Admin/Admin_League.php';

        foreach ( [ 'application.no_global_wp', 'services.no_superglobals', 'services.no_wordpress_hooks' ] as $id ) {
            $rule = Layer_Rules::get( $id );
            self::assertFalse( $rule->applies_to( $infrastructure ), "$id must not apply to Infrastructure" );
            self::assertFalse( $rule->applies_to( $admin ), "$id must not apply to Admin" );
            self::assertTrue( $rule->applies_to( 'src/php/Services/Login.php' ), "$id must apply to Services" );
        }

        self::assertTrue( Layer_Rules::get( 'application.no_global_wp' )->applies_to( 'src/php/Application/Tournament/Queries/Get_Tournament_Handler.php' ) );
        self::assertFalse( Layer_Rules::get( 'services.no_superglobals' )->applies_to( 'src/php/Application/Club/Handlers/H.php' ), 'Application superglobals are tracked by application.no_superglobals' );
        self::assertTrue( Layer_Rules::get( 'services.no_wordpress_hooks' )->applies_to( 'src/php/Application/Club/Handlers/H.php' ) );
        self::assertFalse( Layer_Rules::get( 'services.no_wordpress_hooks' )->applies_to( 'src/php/Util/Util.php' ) );
    }

    public function test_domain_no_lenient_from_object_excludes_entity_files(): void {
        $rule = Layer_Rules::get( 'domain.no_lenient_from_object' );
        self::assertFalse( $rule->applies_to( 'src/php/Domain/Club/Club.php' ) );
        self::assertFalse( $rule->applies_to( 'src/php/Domain/Competition/League.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Domain/Competition/Scheduling/Schedule_Engine.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Services/Club_Service.php' ) );
        self::assertTrue( $rule->applies_to( 'src/php/Admin/Controllers/Admin_League_Controller.php' ) );
        self::assertFalse( $rule->applies_to( 'templates/league.php' ) );
    }

    public function test_domain_no_lenient_from_object_catches_all_entities(): void {
        $rule      = Layer_Rules::get( 'domain.no_lenient_from_object' );
        $evaluator = new Rule_Evaluator();
        $path      = 'src/php/Services/Dummy_Service.php';

        self::assertCount( 21, Layer_Rules::DOMAIN_ENTITIES );
        self::assertCount( 21, Layer_Rules::DOMAIN_ENTITY_FILES );

        foreach ( Layer_Rules::DOMAIN_ENTITIES as $entity_class ) {
            $from_obj_code = "<?php\nnamespace Racketmanager\\Services;\nclass Dummy_Service { function f( \$row ) { return \\$entity_class::from_object( \$row ); } }";
            $file_obj      = Source_Scanner::scan_source( $from_obj_code, $path );
            $violations    = $evaluator->evaluate( $rule, [ $path => $file_obj ] );

            self::assertCount( 1, $violations, "Failed to catch from_object for entity $entity_class" );
            self::assertStringContainsString( "$entity_class::from_object()", $violations[0]->detail );

            $from_arr_code = "<?php\nnamespace Racketmanager\\Services;\nclass Dummy_Service { function f( array \$data ) { return \\$entity_class::from_array( \$data ); } }";
            $file_arr      = Source_Scanner::scan_source( $from_arr_code, $path );
            $violations    = $evaluator->evaluate( $rule, [ $path => $file_arr ] );

            self::assertCount( 1, $violations, "Failed to catch from_array for entity $entity_class" );
            self::assertStringContainsString( "$entity_class::from_array()", $violations[0]->detail );
        }
    }

    public function test_templates_require_vm_excludes_static_and_wp_templates_while_enforcing_dynamic(): void {
        $rule = Layer_Rules::get( 'templates.require_vm' );

        self::assertTrue( $rule->is_strict(), 'templates.require_vm must remain in strict mode.' );
        self::assertCount( 24, Layer_Rules::STATIC_AND_WP_TEMPLATES );

        foreach ( Layer_Rules::STATIC_AND_WP_TEMPLATES as $path ) {
            self::assertFalse( $rule->applies_to( $path ), "Static template `$path` must be excluded from templates.require_vm." );
        }

        // Assert nearby dynamic templates in the same or sibling directories remain strictly governed.
        $nearby_dynamic = [
            'templates/admin/finances/show-charges.php',
            'templates/admin/finances/show-invoices.php',
            'templates/admin/players/show-players.php',
            'templates/admin/players/show-errors.php',
            'templates/admin/players/show-requests.php',
            'templates/admin/event/include/settings/championship.php',
            'templates/admin/event/include/settings/fixtures.php',
            'templates/admin/event/include/settings/general.php',
            'templates/admin/includes/player.php',
            'templates/email/components/contact-urgent.php',
            'templates/email/components/salutation.php',
            'templates/includes/championship-draw.php',
            'templates/includes/round-draw.php',
            'templates/includes/matches-team-list.php',
            'templates/includes/matches-team-list-group.php',
            'templates/tournament/entry.php',
            'templates/event/entry.php',
            'templates/league.php',
        ];

        foreach ( $nearby_dynamic as $path ) {
            self::assertTrue( $rule->applies_to( $path ), "Dynamic template `$path` must be covered by templates.require_vm." );
        }
    }

    public function test_application_admin_dtos_allowed_and_admin_namespace_forbidden(): void {
        $evaluator = new Rule_Evaluator();
        $scopes    = [
            [ 'application.no_presentation_imports', 'src/php/Application/Test.php', 'Racketmanager\\Application\\Test' ],
            [ 'services.no_presentation_imports', 'src/php/Services/Test.php', 'Racketmanager\\Services\\Test' ],
        ];

        $shared_dtos = [
            'Racketmanager\Application\Admin\DTO\Tournament\Tournament_Fixtures_Data_DTO',
            'Racketmanager\Application\Admin\DTO\Tournament_Draw_Page_View_Model',
        ];

        $forbidden_classes = [
            'Racketmanager\Admin\DTO\Action_Result_DTO',
            'Racketmanager\Admin\DTO\Admin_Message_Type',
            'Racketmanager\Admin\DTO\Championship\Draw_Action_Request_DTO',
            'Racketmanager\Admin\DTO\Overview\Tournament_Overview_Action_Request_DTO',
            'Racketmanager\Admin\DTO\Tournament\Tournament_Draw_Data_DTO',
            'Racketmanager\Admin\DTO\Action_Result_DTO_Evil',
            'Racketmanager\Admin\DTO\Sub\Action_Result_DTO',
            'Racketmanager\Admin\DTO\Evil_DTO',
            'Racketmanager\Admin\DTO\Tournament_Action_Result_DTO',
            'Racketmanager\Admin\DTO\Tournament_Contact_Action_Result_DTO',
            'Racketmanager\Admin\DTO\Championship\Draw_Action_Response_DTO',
            'Racketmanager\Admin\DTO\Draw_Action_Request_DTO',
            'Racketmanager\Admin\DTO\Tournament\Tournament_Fixtures_Data_DTO',
            'Racketmanager\Admin\View_Models\Tournament_Draw_Page_View_Model',
            'Racketmanager\Admin\DTO\Results\Admin_Results_Match_DTO',
            'Racketmanager\Admin',
            'Racketmanager\Admin\Admin_Display',
            'Racketmanager\Admin\Controllers\Admin_League_Controller',
            'Racketmanager\Presentation\Presenters\Club_Presenter',
            'Racketmanager\Presentation\Rest\DTO\Rest_Match_Response',
        ];

        foreach ( $scopes as [ $rule_id, $path, $namespace ] ) {
            $rule = Layer_Rules::get( $rule_id );

            foreach ( $shared_dtos as $dto ) {
                $code       = "<?php\nnamespace $namespace;\nuse $dto;\nclass Test {}";
                $file       = Source_Scanner::scan_source( $code, $path );
                $violations = $evaluator->evaluate( $rule, [ $path => $file ] );

                self::assertSame( [], $violations, "Shared DTO $dto should be permitted by $rule_id" );
            }

            foreach ( $forbidden_classes as $class ) {
                $code       = "<?php\nnamespace $namespace;\nuse $class;\nclass Test {}";
                $file       = Source_Scanner::scan_source( $code, $path );
                $violations = $evaluator->evaluate( $rule, [ $path => $file ] );

                self::assertCount( 1, $violations, "Class $class should be forbidden by $rule_id" );
                self::assertStringContainsString( "depends on $class", $violations[0]->detail );
            }
        }
    }

    public function test_domain_no_presentation_dtos_flags_both_namespaces(): void {
        $rule      = Layer_Rules::get( 'domain.no_presentation_dtos' );
        $evaluator = new Rule_Evaluator();

        $forbidden = [
            'Racketmanager\Admin\DTO\Action_Result_DTO',
            'Racketmanager\Admin\DTO\Tournament\Tournament_Draw_Data_DTO',
            'Racketmanager\Presentation\Rest\DTO\Rest_Match_Response',
            'Racketmanager\Presentation\Rest\DTO\Rest_Standings_Query',
            'Racketmanager\Domain\DTO\Admin\Action_Result_DTO',
            'Racketmanager\Domain\DTO\Rest\Rest_Match_Response',
        ];

        foreach ( $forbidden as $target ) {
            $code       = "<?php\nnamespace Racketmanager\\Domain\\Model;\nuse $target;\nclass Model {}";
            $file       = Source_Scanner::scan_source( $code, 'src/php/Domain/Model/Model.php' );
            $violations = $evaluator->evaluate( $rule, [ 'src/php/Domain/Model/Model.php' => $file ] );

            self::assertCount( 1, $violations, "Failed to flag $target in Domain" );
            self::assertStringContainsString( $target, $violations[0]->detail );
        }
    }

    private const BOOTSTRAP_RESET = 'Racketmanager\Infrastructure\Wordpress\Bootstrap\Plugin_Bootstrap::reset';

    /**
     * @param array<int,string> $allowed
     *
     * @return array<int,string>
     */
    private static function allowlist_problems( array $allowed, string $body ): array {
        $code = "<?php\nnamespace Racketmanager\\Infrastructure\\Wordpress\\Bootstrap;\nclass Plugin_Bootstrap {\n    private static ?object \$container = null;\n$body\n}";
        $path = 'src/php/Infrastructure/Wordpress/Bootstrap/Plugin_Bootstrap.php';

        return Test_Seam_Allowlist::problems( $allowed, [ $path => Source_Scanner::scan_source( $code, $path ) ] );
    }

    public function test_test_seam_allowlist_accepts_existing_public_tagged_seam(): void {
        $body = '/** @internal For test isolation only. */ public static function reset(): void { self::$container = null; }';

        self::assertSame( [], self::allowlist_problems( [ self::BOOTSTRAP_RESET ], $body ) );
    }

    public function test_test_seam_allowlist_fails_when_allowlisted_method_is_missing(): void {
        $problems = self::allowlist_problems( [ self::BOOTSTRAP_RESET ], 'public static function other(): void {}' );

        self::assertCount( 1, $problems );
        self::assertStringContainsString( 'no longer declared', $problems[0] );
    }

    public function test_test_seam_allowlist_fails_when_allowlisted_method_is_untagged(): void {
        $problems = self::allowlist_problems( [ self::BOOTSTRAP_RESET ], '/** Plain reset. */ public static function reset(): void { self::$container = null; }' );

        self::assertCount( 1, $problems );
        self::assertStringContainsString( 'lacks an explicit test-only docblock marker', $problems[0] );
    }

    public function test_test_seam_allowlist_fails_when_allowlisted_method_is_not_public(): void {
        $problems = self::allowlist_problems( [ self::BOOTSTRAP_RESET ], '/** @internal For test isolation only. */ protected static function reset(): void {}' );

        self::assertCount( 1, $problems );
        self::assertStringContainsString( 'not public', $problems[0] );
    }

    public function test_test_seam_allowlist_fails_when_empty(): void {
        self::assertCount( 1, Test_Seam_Allowlist::problems( [], [] ) );
    }

    public function test_all_no_test_seams_allowlist_in_rule_is_valid_against_real_tree(): void {
        $rule  = Layer_Rules::all()['all.no_test_seams'];
        $files = Source_Scanner::scan( Source_Scanner::plugin_root() . '/src/php' );

        self::assertSame( [], Test_Seam_Allowlist::problems( $rule->arguments['allowed'], $files ) );
    }
}
