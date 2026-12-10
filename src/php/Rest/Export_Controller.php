<?php
declare( strict_types=1 );

namespace Racketmanager\Rest;

use Racketmanager\Domain\DTO\Export\Export_Criteria;
use Racketmanager\Application\Export\Ports\Data_Exporter_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Infrastructure\Wordpress\Rest\Rest_Controller_Adapter;
use Racketmanager\RacketManager;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Services\Export\Formatters\Export_Formatter_Interface;
use LogicException;
use Throwable;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Class Export_Controller
 *
 * @package Racketmanager\Rest
 */
class Export_Controller extends WP_REST_Controller {

    private RacketManager $racketmanager;
    private Data_Exporter_Interface $exporter;
    private Rest_Controller_Adapter $adapter;
    protected $namespace;
    protected $rest_base;

    /**
     * Initialise the export REST controller with its dependencies.
     *
     * Resolves missing dependencies from the plugin service container and falls back to constructing the REST controller adapter when no registered adapter is available.
     *
     * @param RacketManager                $plugin_instance Full data about the plugin instance.
     * @param Data_Exporter_Interface|null $exporter Data exporter instance.
     * @param Rest_Controller_Adapter|null $adapter REST controller adapter instance.
     *
     * @return void
     * @throws LogicException When a service container is required but unavailable.
     */
    public function __construct(
        RacketManager $plugin_instance,
        ?Data_Exporter_Interface $exporter = null,
        ?Rest_Controller_Adapter $adapter = null
    ) {
        $this->racketmanager = $plugin_instance;
        $this->exporter      = $exporter ?? $this->racketmanager->container->get( Data_Exporter_Interface::class );
        $container           = $this->racketmanager->container ?? null;
        if ( $adapter ) {
            $this->adapter = $adapter;
        } elseif ( $container && $container->has_definition( Rest_Controller_Adapter::class ) ) {
            $this->adapter = $container->get( Rest_Controller_Adapter::class );
        } else {
            if ( ! $container ) {
                throw new LogicException( 'A service container is required to build the REST controller adapter.' );
            }
            $this->adapter = new Rest_Controller_Adapter(
                $container->get( Http_Request_Interface::class ),
                $container->has_definition( League_Repository_Interface::class ) ? $container->get( League_Repository_Interface::class ) : null,
                $container->has_definition( Team_Repository_Interface::class ) ? $container->get( Team_Repository_Interface::class ) : null,
                $container->has_definition( Competition_Service::class ) ? $container->get( Competition_Service::class ) : null
            );
        }
        $this->namespace = 'racketmanager/v1';
        $this->rest_base = 'export';
    }

    /**
     * Register the routes for the objects of the controller.
     */
    public function register_routes(): void {
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/calendar',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_calendar' ),
                    'permission_callback' => array( $this, 'get_item_permissions_check' ),
                    'args'                => $this->get_export_args(),
                ),
            )
        );

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/results',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_results' ),
                    'permission_callback' => array( $this, 'get_item_permissions_check' ),
                    'args'                => $this->get_export_args(),
                ),
            )
        );

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/fixtures',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_fixtures' ),
                    'permission_callback' => array( $this, 'get_item_permissions_check' ),
                    'args'                => $this->get_export_args(),
                ),
            )
        );

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/report-results',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_report_results' ),
                    'permission_callback' => array( $this, 'get_report_results_permissions_check' ),
                    'args'                => $this->get_export_args(),
                ),
            )
        );

        add_filter( 'rest_pre_serve_request', array( $this, 'serve_raw_export' ), 10, 4 );
    }

    /**
     * Check if a given request has access to public export data.
     *
     * @param WP_REST_Request $request Full data about the request.
     * @return bool|WP_Error
     */
    public function get_item_permissions_check( $request ): bool|WP_Error {
        return $this->adapter->check_export_permissions( $request );
    }

    /**
     * Check if a given request has access to sensitive report results export data.
     *
     * @param WP_REST_Request $request Full data about the request.
     *
     * @return bool|WP_Error
     */
    public function get_report_results_permissions_check( WP_REST_Request $request ): bool|WP_Error {
        return $this->adapter->check_export_permissions( $request, 'report_results' );
    }

    /**
     * Get calendar export.
     *
     * @param WP_REST_Request $request Full data about the request.
     *
     * @return WP_REST_Response
     * @throws Throwable If the adapter cannot prepare the export response.
     */
    public function get_calendar( WP_REST_Request $request ): WP_REST_Response {
        $criteria = $this->prepare_criteria_from_request( $request );
        $content  = $this->exporter->calendar( $criteria );

        return $this->prepare_export_response( $content, 'calendar.ics', Export_Formatter_Interface::CONTENT_TYPE_ICS );
    }

    /**
     * Get result export.
     *
     * @param WP_REST_Request $request Full data about the request.
     *
     * @return WP_REST_Response
     * @throws Throwable If the adapter cannot prepare the export response.
     */
    public function get_results( WP_REST_Request $request ): WP_REST_Response {
        $criteria = $this->prepare_criteria_from_request( $request );
        $content  = $this->exporter->results( $criteria );

        $extension = 'csv' === $criteria->format ? 'csv' : 'json';
        $mime_type = 'csv' === $criteria->format ? Export_Formatter_Interface::CONTENT_TYPE_CSV : Export_Formatter_Interface::CONTENT_TYPE_JSON;

        return $this->prepare_export_response( $content, 'results.' . $extension, $mime_type );
    }

    /**
     * Get the fixture export.
     *
     * @param WP_REST_Request $request Full data about the request.
     *
     * @return WP_REST_Response
     * @throws Throwable If the adapter cannot prepare the export response.
     */
    public function get_fixtures( WP_REST_Request $request ): WP_REST_Response {
        $criteria = $this->prepare_criteria_from_request( $request );
        $content  = $this->exporter->fixtures( $criteria );

        $extension = 'csv' === $criteria->format ? 'csv' : 'json';
        $mime_type = 'csv' === $criteria->format ? Export_Formatter_Interface::CONTENT_TYPE_CSV : Export_Formatter_Interface::CONTENT_TYPE_JSON;

        return $this->prepare_export_response( $content, 'fixtures.' . $extension, $mime_type );
    }

    /**
     * Get report results export.
     *
     * @param WP_REST_Request $request Full data about the request.
     *
     * @return WP_REST_Response
     * @throws Throwable If the adapter cannot prepare the export response.
     */
    public function get_report_results( WP_REST_Request $request ): WP_REST_Response {
        $criteria = $this->prepare_criteria_from_request( $request );
        $content  = $this->exporter->report_results( $criteria );

        return $this->prepare_export_response( $content, 'report_results.csv', Export_Formatter_Interface::CONTENT_TYPE_CSV );
    }

    /**
     * Prepare Export_Criteria from request.
     *
     * @param WP_REST_Request $request Full data about the request.
     *
     * @return Export_Criteria
     */
    public function prepare_criteria_from_request( WP_REST_Request $request ): Export_Criteria {
        return $this->adapter->prepare_criteria_from_request( $request );
    }

    /**
     * Prepare a REST response for exported content.
     *
     * @param string $content Content to export.
     * @param string $filename Filename to use for the export.
     * @param string $mime_type MIME type of the export.
     *
     * @return WP_REST_Response
     * @throws Throwable If the adapter cannot prepare the export response.
     */
    public function prepare_export_response( string $content, string $filename, string $mime_type ): WP_REST_Response {
        return $this->adapter->prepare_export_response( $content, $filename, $mime_type );
    }

    /**
     * Serve raw export content for CSV and ICS formats to prevent JSON encoding.
     *
     * @param bool             $served  Whether the request has already been served.
     * @param WP_REST_Response $result  The response object.
     * @param WP_REST_Request  $request The request object.
     * @param WP_REST_Server   $server  The server object.
     *
     * @return bool
     */
    public function serve_raw_export( bool $served, WP_REST_Response $result, WP_REST_Request $request, WP_REST_Server $server ): bool {
        if ( str_contains( $request->get_route(), $this->namespace . '/' . $this->rest_base ) ) {
            return $this->adapter->serve_raw_export( $served, $result, $request, $server );
        }

        return $served;
    }

    /**
     * Get common export arguments.
     *
     * @return array
     */
    private function get_export_args(): array {
        return array(
            'league_id'      => array(
                'description'       => __( 'League ID', 'racketmanager' ),
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
            ),
            'season'         => array(
                'description'       => __( 'Season year', 'racketmanager' ),
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
            ),
            'club_id'        => array(
                'description'       => __( 'Club ID', 'racketmanager' ),
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
            ),
            'competition_id' => array(
                'description'       => __( 'Competition ID', 'racketmanager' ),
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
            ),
            'team_id'        => array(
                'description'       => __( 'Team ID', 'racketmanager' ),
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
            ),
            'date_from'      => array(
                'description'       => __( 'Start date', 'racketmanager' ),
                'type'              => 'string',
                'format'            => 'date',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            'date_to'        => array(
                'description'       => __( 'End date', 'racketmanager' ),
                'type'              => 'string',
                'format'            => 'date',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            'format'         => array(
                'description'       => __( 'Export format', 'racketmanager' ),
                'type'              => 'string',
                'enum'              => array( 'json', 'csv' ),
                'sanitize_callback' => 'sanitize_text_field',
            ),
        );
    }
}
