<?php
/**
 * Handles registering Racketmanager custom REST endpoints.
 *
 * Class Rest_Resources
 *
 * @package Racketmanager
 */

declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Rest;

use LogicException;
use Racketmanager\Application\Finance\Commands\Update_Payment_Command;
use Racketmanager\Application\Finance\Commands\Update_Payment_Handler;
use Racketmanager\Application\Finance\DTOs\Stripe_Settings;
use Racketmanager\Application\Ports\Finance_Service_Interface;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event as Competition_Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\League_Factory;
use Racketmanager\Domain\Competition\League_Team;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Season_Service;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Stripe;
use Stripe\Webhook;
use Throwable;
use UnexpectedValueException;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Registers and serves RacketManager REST API resources.
 *
 * Coordinates REST route handling with application services, repositories, query services, and payment update handling. The controller resolves dependencies from the plugin container when available, while allowing explicit dependency injection for testing or alternative runtime configuration.
 *
 * @extends WP_REST_Controller
 */
class Rest_Resources extends WP_REST_Controller {
    /**
     * Version
     *
     * @var string|int
     */
    public string|int $version;
    /**
     * Namespace
     *
     * @var string
     */
    public $namespace;
    /**
     * Plugin service container.
     *
     * @var Simple_Container
     */
    private Simple_Container $container;
    private ?Competition_Service $competition_service;
    private ?Club_Service $club_service;
    private ?Season_Service $season_service;
    private Rest_Controller_Adapter $adapter;
    private ?League_Query_Service $league_query_service;
    private ?Event_Query_Service $event_query_service;
    private ?League_Repository_Interface $league_repository;
    private ?Event_Repository_Interface $event_repository;
    private ?Fixture_Repository_Interface $fixture_repository;
    private ?Competition_Repository_Interface $competition_repository;
    private ?Update_Payment_Handler $update_payment_handler;

    /**
     * Initialise the REST controller with plugin dependencies, services, repositories, and namespace configuration.
     *
     * @param Simple_Container                  $container Service container.
     * @param Rest_Controller_Adapter           $adapter Adapter used to prepare REST response data.
     * @param Competition_Service|null          $competition_service Optional competition service instance.
     * @param Club_Service|null                 $club_service Optional club service instance.
     * @param Season_Service|null               $season_service Optional season service instance.
     * @param League_Query_Service|null         $league_query_service Optional league query service instance.
     * @param Event_Query_Service|null          $event_query_service Optional event query service instance.
     * @param League_Repository_Interface|null  $league_repository Optional league repository instance.
     * @param Event_Repository_Interface|null   $event_repository Optional event repository instance.
     * @param Fixture_Repository_Interface|null $fixture_repository Optional fixture repository instance.
     * @param Update_Payment_Handler|null       $update_payment_handler Optional payment update handler instance.
     *
     * @return void
     */
    public function __construct(
        Simple_Container $container,
        Rest_Controller_Adapter $adapter,
        ?Competition_Service $competition_service = null,
        ?Club_Service $club_service = null,
        ?Season_Service $season_service = null,
        ?League_Query_Service $league_query_service = null,
        ?Event_Query_Service $event_query_service = null,
        ?League_Repository_Interface $league_repository = null,
        ?Event_Repository_Interface $event_repository = null,
        ?Fixture_Repository_Interface $fixture_repository = null,
        ?Update_Payment_Handler $update_payment_handler = null
    ) {
        $this->container              = $container;
        $this->adapter                = $adapter;
        $c                            = $this->container;
        $this->competition_service    = $competition_service ?? ( method_exists( $c, 'has_definition' ) && $c->has_definition( Competition_Service::class ) ? $c->get( Competition_Service::class ) : null );
        $this->club_service           = $club_service ?? ( method_exists( $c, 'has_definition' ) && $c->has_definition( Club_Service::class ) ? $c->get( Club_Service::class ) : null );
        $this->season_service         = $season_service ?? ( method_exists( $c, 'has_definition' ) && $c->has_definition( Season_Service::class ) ? $c->get( Season_Service::class ) : null );
        $this->league_query_service   = $league_query_service ?? ( method_exists( $c, 'has_definition' ) && $c->has_definition( League_Query_Service::class ) ? $c->get( League_Query_Service::class ) : null );
        $this->event_query_service    = $event_query_service ?? ( method_exists( $c, 'has_definition' ) && $c->has_definition( Event_Query_Service::class ) ? $c->get( Event_Query_Service::class ) : null );
        $this->league_repository      = $league_repository ?? ( method_exists( $c, 'has_definition' ) && $c->has_definition( League_Repository_Interface::class ) ? $c->get( League_Repository_Interface::class ) : null );
        $this->event_repository       = $event_repository ?? ( method_exists( $c, 'has_definition' ) && $c->has_definition( Event_Repository_Interface::class ) ? $c->get( Event_Repository_Interface::class ) : null );
        $this->fixture_repository     = $fixture_repository ?? ( method_exists( $c, 'has_definition' ) && $c->has_definition( Fixture_Repository_Interface::class ) ? $c->get( Fixture_Repository_Interface::class ) : null );
        $this->competition_repository = method_exists( $c, 'has_definition' ) && $c->has_definition( Competition_Repository_Interface::class ) ? $c->get( Competition_Repository_Interface::class ) : null;
        $this->update_payment_handler = $update_payment_handler;

        $this->version   = '1';
        $this->namespace = 'racketmanager/v' . $this->version;
    }

    /**
     * Resolve the update payment handler.
     *
     * @return Update_Payment_Handler|null
     * @throws Throwable If retrieving the handler from the container fails.
     */
    private function get_update_payment_handler(): ?Update_Payment_Handler {
        return $this->update_payment_handler
               ?? $this->resolve_handler_from_container()
                  ?? $this->create_handler_from_finance_service();
    }

    /**
     * Resolve the update payment handler from the dependency container.
     *
     * @return Update_Payment_Handler|null
     * @throws Throwable If retrieving the handler from the container fails.
     */
    private function resolve_handler_from_container(): ?Update_Payment_Handler {
        $handler = $this->get_from_container( Update_Payment_Handler::class );

        return $handler instanceof Update_Payment_Handler ? $handler : null;
    }

    /**
     * Create an update payment handler from the finance service.
     *
     * @return Update_Payment_Handler|null Handler instance when the finance service is available, or null otherwise.
     * @throws Throwable If resolving the finance service from the container or constructing the handler fails.
     */
    private function create_handler_from_finance_service(): ?Update_Payment_Handler {
        $finance_service = $this->get_from_container( Finance_Service_Interface::class );

        return $finance_service instanceof Finance_Service_Interface
            ? new Update_Payment_Handler( $finance_service )
            : null;
    }

    /**
     * Retrieve a definition from the container when it is available.
     *
     * @param string $id Container definition identifier.
     *
     * @return mixed The resolved container entry, or null when the definition is unavailable.
     * @throws Throwable If the container throws while checking or retrieving the definition.
     */
    private function get_from_container( string $id ): mixed {
        if ( ! method_exists( $this->container, 'has_definition' )
             || ! $this->container->has_definition( $id ) ) {
            return null;
        }

        return $this->container->get( $id );
    }

    /**
     * Get the configured league query service.
     *
     * @return League_Query_Service
     * @throws LogicException When the league query service has not been configured.
     */
    private function league_query(): League_Query_Service {
        if ( ! $this->league_query_service instanceof League_Query_Service ) {
            throw new LogicException( 'League_Query_Service is required by Rest_Resources but was not configured.' );
        }
        return $this->league_query_service;
    }

    /**
     * Get the configured event query service.
     *
     * @return Event_Query_Service
     * @throws LogicException If the event query service has not been configured.
     */
    private function event_query(): Event_Query_Service {
        if ( ! $this->event_query_service instanceof Event_Query_Service ) {
            throw new LogicException( 'Event_Query_Service is required by Rest_Resources but was not configured.' );
        }
        return $this->event_query_service;
    }

    /**
     * Resolve a league from an id, name, League instance or raw row object.
     *
     * Mirrors the legacy `Racketmanager\get_league()` helper (without the implicit global fallback).
     *
     * @param object|int|string|null $league league id, name, League or row object.
     *
     * @return League|null
     */
    private function resolve_league( object|int|string|null $league ): ?League {
        if ( $league instanceof League ) {
            return $league;
        }
        if ( is_object( $league ) ) {
            $event = null;
            if ( isset( $league->event ) && is_object( $league->event ) ) {
                $event = $league->event instanceof Competition_Event ? $league->event : new Competition_Event( $league->event );
            } elseif ( ! empty( $league->event_id ) ) {
                $event = $this->event_repository?->find_by_id( (int) $league->event_id );
            }
            $resolved = League_Factory::from_object( $league, $event );
            if ( $resolved && $this->league_query_service instanceof League_Query_Service ) {
                $this->league_query_service->set_season( $resolved, false, true );
            }
            return $resolved;
        }
        if ( empty( $league ) ) {
            return null;
        }
        if ( is_numeric( $league ) ) {
            return $this->league_repository?->find_by_id( (int) $league );
        }
        return $this->league_repository?->find_by_name( (string) $league );
    }

    /**
     * Resolve an event from an id, name, Event instance or raw row object.
     *
     * Mirrors the legacy `Racketmanager\get_event()` helper (without the implicit global fallback).
     *
     * @param object|int|string|null $event       event id, name, Event or row object.
     * @param string                 $search_term 'id' or 'name'.
     *
     * @return Competition_Event|null
     */
    private function resolve_event( object|int|string|null $event, string $search_term = 'id' ): ?Competition_Event {
        if ( $event instanceof Competition_Event ) {
            return $event;
        }
        if ( is_object( $event ) ) {
            $competition = null;
            if ( ! empty( $event->competition_id ) ) {
                $competition = $this->competition_repository?->find_by_id( (int) $event->competition_id );
            }
            return new Competition_Event( $event, $competition instanceof Competition ? $competition : null );
        }
        if ( empty( $event ) ) {
            return null;
        }
        if ( 'name' === $search_term ) {
            return $this->event_repository?->find_by_name( (string) $event );
        }
        return $this->event_repository?->find_by_id( $event );
    }

    /**
     * Validate that season is present in the list of seasons.
     *
     * @param string|null $season  Season identifier.
     * @param array|null  $seasons List of seasons.
     *
     * @return string|null Error message if invalid, null if valid.
     */
    private function validate_season_presence( ?string $season, ?array $seasons ): ?string {
        if ( empty( $season ) ) {
            return __( 'Season is required', 'racketmanager' );
        }
        if ( empty( $seasons ) ) {
            return __( 'No seasons found', 'racketmanager' );
        }
        if ( empty( $seasons[ $season ] ) ) {
            return __( 'Season not found', 'racketmanager' );
        }
        return null;
    }

    /**
     * Register the routes for the objects of the controller.
     */
    public function register_routes(): void {
        $base = 'stripe';
        register_rest_route(
            $this->namespace,
            '/' . $base,
            array(
                array(
                    'methods'             => array( WP_REST_Server::CREATABLE, WP_REST_Server::READABLE ),
                    'callback'            => array( $this, 'stripe_event' ),
                    'permission_callback' => array( $this, 'get_item_permissions_check' ),
                ),
            )
        );
        $base = 'standings';
        register_rest_route(
            $this->namespace,
            '/' . $base,
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_standings' ),
                    'permission_callback' => array( $this, 'get_item_permissions_check' ),
                    'args'                => array(
                        'club'        => $this->get_arg( 'club' ),
                        'competition' => $this->get_arg( 'competition' ),
                        'event'       => $this->get_arg( 'event' ),
                        'league'      => $this->get_arg( 'league' ),
                        'season'      => $this->get_arg( 'season' ),
                    ),
                ),
            )
        );
        $base = 'fixtures';
        register_rest_route(
            $this->namespace,
            '/' . $base,
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_matches' ),
                    'permission_callback' => array( $this, 'get_item_permissions_check' ),
                    'args'                => array(
                        'club'        => $this->get_arg( 'club' ),
                        'competition' => $this->get_arg( 'competition' ),
                        'event'       => $this->get_arg( 'event' ),
                        'league'      => $this->get_arg( 'league' ),
                        'season'      => $this->get_arg( 'season' ),
                        'home'        => $this->get_arg( 'home' ),
                    ),
                ),
            )
        );
        $base = 'results';
        register_rest_route(
            $this->namespace,
            '/' . $base,
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_matches' ),
                    'permission_callback' => array( $this, 'get_item_permissions_check' ),
                    'args'                => array(
                        'club'        => $this->get_arg( 'club' ),
                        'competition' => $this->get_arg( 'competition' ),
                        'event'       => $this->get_arg( 'event' ),
                        'league'      => $this->get_arg( 'league' ),
                        'season'      => $this->get_arg( 'season' ),
                        'days'        => $this->get_arg( 'days' ),
                    ),
                ),
            )
        );
        register_rest_route(
            $this->namespace,
            '/' . $base . '/schema',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_public_item_schema' ),
                'permission_callback' => array( $this, 'get_item_permissions_check' ),
            )
        );
    }
    /**
     * Check if a given request has access to get items.
     *
     * @param WP_REST_Request $request Full data about the request.
     * @return bool|WP_Error
     */
    public function get_item_permissions_check( $request ): bool|WP_Error {
        return $this->adapter->check_resource_permissions( $request, 'public' );
    }

    /**
     * Retrieve standings for the REST request.
     *
     * @param WP_REST_Request $request Request containing standings filters.
     *
     * @return WP_Error|WP_REST_Response Standings response, or an error when the request parameters are invalid.
     * @throws Throwable If an uncaught dependency call fails while preparing or building the standings response.
     */
    public function get_standings( WP_REST_Request $request ): WP_Error|WP_REST_Response {
        $query  = $this->adapter->prepare_standings_query_from_request( $request );
        $season = $query->season;

        try {
            $club = $this->resolve_club_filter( $query->club );
        } catch ( Club_Not_Found_Exception | Throwable $e ) {
            return $this->invalid_param_error( $e->getMessage() );
        }

        $scope = $this->resolve_standings_scope( $query, $season );
        if ( $scope instanceof WP_Error ) {
            return $scope;
        }
        [ $events, $league ] = $scope;

        $data = array();
        foreach ( $events as $event ) {
            $event = is_object( $event ) ? $event : $this->resolve_event( $event );
            if ( ! $event ) {
                continue;
            }
            foreach ( $this->get_leagues_for_event( $event, $league ) as $league_item ) {
                $league_item = $this->resolve_league( $league_item->id );
                if ( null === $league_item ) {
                    continue;
                }
                array_push( $data, ...$this->build_league_standings( $league_item, $season, $club ) );
            }
        }

        return $this->adapter->prepare_standings_response( $data );
    }

    /**
     * Resolve a club slug to its matching club object.
     *
     * @param string|null $club_slug Club slug to decode and look up.
     *
     * @return object|null Matching club object, or null when no slug is provided or no club is found.
     * @throws Throwable If slug decoding or club lookup fails.
     */
    private function resolve_club_filter( ?string $club_slug ): ?object {
        if ( empty( $club_slug ) ) {
            return null;
        }
        return $this->club_service?->get_club_by_shortcode( Seo_Slug::decode( $club_slug ) );
    }

    /**
     * Resolve the standings scope from the query grouping.
     *
     * Uses competition before event before league when more than one grouping value is present, and returns an error when no grouping is provided.
     *
     * @param object $query Query object containing competition, event, or league grouping values.
     * @param mixed  $season Season context used when resolving competition or event scopes.
     *
     * @return array|WP_Error Resolved standings scope, or an error when the scope cannot be resolved.
     * @throws Throwable If a called scope resolver or error builder throws during resolution.
     */
    private function resolve_standings_scope( object $query, mixed $season ): array|WP_Error {
        if ( $query->competition ) {
            $scope = $this->resolve_competition_scope( $query->competition, $season );
        } elseif ( $query->event ) {
            $scope = $this->resolve_event_scope( $query->event, $season );
        } elseif ( $query->league ) {
            $scope = $this->resolve_league_scope( $query->league );
        } else {
            $scope = $this->invalid_param_error( __( 'The standings grouping is missing', 'racketmanager' ) );
        }
        return $scope;
    }

    /**
     * Resolve the competition event scope for the given competition and season.
     *
     * @param string $competition_slug Competition slug used to locate matching events.
     * @param mixed  $season Season filter or value used to constrain the competition events.
     *
     * @return array|WP_Error Array containing resolved competition events and a null placeholder, or a WP_Error when the competition is invalid.
     */
    private function resolve_competition_scope( string $competition_slug, mixed $season ): array|WP_Error {
        try {
            return array( $this->resolve_competition_events( $competition_slug, $season ), null );
        } catch ( Competition_Not_Found_Exception | Throwable $e ) {
            return $this->invalid_param_error( $e->getMessage() );
        }
    }

    /**
     * Resolve an event slug and season into a single-event scope.
     *
     * @param string $event_slug Event slug to resolve.
     * @param mixed  $season Season context used to resolve the event.
     *
     * @return array{0: array{0: mixed}, 1: null}|WP_Error Single-event scope on success, or an error when the event cannot be resolved.
     */
    private function resolve_event_scope( string $event_slug, mixed $season ): array|WP_Error {
        try {
            $event = $this->resolve_single_event( $event_slug, $season );
        } catch ( Throwable ) {
            $event = null;
        }

        return $event instanceof WP_Error ? $event : array( array( $event ), null );
    }

    /**
     * Resolve the league scope for an encoded league slug.
     *
     * @param string $league_slug Encoded league slug to resolve.
     *
     * @return array{0: array<int, mixed>, 1: object}|WP_Error League event scope and league object, or an error when the league cannot be found.
     */
    private function resolve_league_scope( string $league_slug ): array|WP_Error {
        $league = $this->resolve_league( Seo_Slug::decode( $league_slug ) );
        if ( ! $league ) {
            return $this->invalid_param_error( __( 'League not found', 'racketmanager' ) );
        }
        return array( array( $league->event ), $league );
    }

    /**
     * Resolve the events for a competition and season.
     *
     * @param string $competition_slug Encoded competition slug to resolve.
     * @param mixed  $season Season value to normalise before lookup.
     *
     * @return array List of competition events, or an empty array when no competition service is available.
     * @throws Throwable If slug decoding, season normalisation, or event lookup fails.
     */
    private function resolve_competition_events( string $competition_slug, mixed $season ): array {
        return $this->competition_service?->get_events_for_competition(
            Seo_Slug::decode( $competition_slug ),
            $this->normalise_season( $season )
        ) ?? array();
    }

    /**
     * Resolve a single event from its slug and validate its season availability.
     *
     * Returns an invalid parameter error object when the slug cannot be decoded, the event cannot be found, or the event does not include the requested season.
     *
     * @param string $event_slug URL-safe event slug to decode and resolve.
     * @param mixed  $season Season value to validate against the resolved event.
     *
     * @return object Resolved event object or an invalid parameter error object.
     * @throws Throwable If event resolution, season validation, or error creation fails.
     */
    private function resolve_single_event( string $event_slug, mixed $season ): object {
        $event_name = Seo_Slug::decode( $event_slug );
        if ( empty( $event_name ) ) {
            return $this->invalid_param_error( __( 'Event id not found', 'racketmanager' ) );
        }
        $event   = $this->resolve_event( $event_name, 'name' );
        $message = $event
            ? $this->validate_season_presence( $season, $event->get_seasons() )
            : __( 'Event not found', 'racketmanager' );
        return $message ? $this->invalid_param_error( $message ) : $event;
    }

    /**
     * Resolve the leagues for an event.
     *
     * @param Competition_Event $event Event used to look up leagues when no league is provided.
     * @param object|null       $league League to return directly when available.
     *
     * @return array<int, object> List of leagues for the event.
     */
    private function get_leagues_for_event( Competition_Event $event, ?object $league ): array {
        return null !== $league ? array( $league ) : $this->event_query()->get_leagues( $event );
    }

    /**
     * Build the standing response list for a league.
     *
     * Sets the league name on each team before passing it to the response adapter.
     *
     * @param object      $league League object containing the league title.
     * @param mixed       $season Season filter used to retrieve league teams.
     * @param object|null $club Optional club filter.
     *
     * @return list<mixed> Standing response payloads.
     * @throws Throwable When retrieving teams or building standing responses fails.
     */
    private function build_league_standings( object $league, mixed $season, ?object $club ): array {
        $teams = $this->league_query()->get_league_teams(
            $league,
            array(
                'season' => $season,
                'club'   => $club?->id,
            )
        );

        $standings = array();
        foreach ( $teams as $team ) {
            if ( $team instanceof League_Team ) {
                $team->set_league( $league->title );
            } else {
                $team->league = $league->title;
            }
            $standings[] = $this->adapter->build_standing_response( $team, $club );
        }

        return $standings;
    }

    /**
     * Normalise a season value to an integer or null.
     *
     * @param mixed $season Season value to normalize.
     *
     * @return int|null Normalized season value, or null when the value is null or empty.
     */
    private function normalise_season( mixed $season ): ?int {
        return null !== $season && '' !== $season ? (int) $season : null;
    }

    /**
     * Create a REST invalid parameter error.
     *
     * @param string $message Error message to display.
     *
     * @return WP_Error REST error with a 400 status code.
     */
    private function invalid_param_error( string $message ): WP_Error {
        return new WP_Error( 'rest_invalid_param', esc_html( $message ), array( 'status' => 400 ) );
    }
    /**
     * Get a collection of matches
     *
     * @param WP_REST_Request $request Full data about the request.
     * @return WP_Error|WP_REST_Response
     * @throws LogicException | Throwable If the matches query service has not been configured.
     */
    public function get_matches( WP_REST_Request $request ): WP_Error|WP_REST_Response {
        $this->adapter->clear_title_caches();
        $query = $this->adapter->prepare_matches_query_from_request( $request );

        $match_args = $this->build_club_match_args( $query->club, (bool) $query->home );
        if ( $match_args instanceof WP_Error ) {
            return $match_args;
        }
        $match_args['season'] = $query->season;
        $match_args           = array_merge( $match_args, $this->build_days_match_args( $query->days ) );

        if ( $query->competition ) {
            $matches = $this->find_matches_by_competition( $query->competition, $query->season, $match_args );
        } elseif ( $query->event ) {
            $matches = $this->find_matches_by_event( $query->event, $query->season, $match_args );
        } elseif ( $query->league ) {
            $matches = $this->find_matches_by_league( $query->league, $match_args );
        } else {
            $matches = $this->invalid_param_error( __( 'The matches grouping is missing', 'racketmanager' ) );
        }

        if ( $matches instanceof WP_Error ) {
            return $matches;
        }
        return $this->adapter->prepare_matches_response( $this->build_matches_data( $matches ) );
    }

    /**
     * Find matches for a competition.
     *
     * @param string $competition_slug Encoded competition slug or id.
     * @param mixed  $season Season to validate against the competition.
     * @param array  $match_args Match query arguments.
     *
     * @return mixed Matches, or a WP_Error when the competition is invalid.
     * @throws LogicException If the fixture repository has not been registered.
     */
    private function find_matches_by_competition( string $competition_slug, mixed $season, array $match_args ): mixed {
        $competition_name = Seo_Slug::decode( $competition_slug );
        if ( empty( $competition_name ) ) {
            return $this->invalid_param_error( __( 'Competition not specified', 'racketmanager' ) );
        }
        $competition = $this->resolve_competition( $competition_name );
        if ( ! $competition ) {
            return $this->invalid_param_error( __( 'Competition not found', 'racketmanager' ) );
        }
        $season_error = $this->validate_season_presence( $season, $competition->get_seasons() );
        if ( $season_error ) {
            return $this->invalid_param_error( $season_error );
        }
        $match_args['competition_id'] = $competition->id;
        if ( null === $this->fixture_repository ) {
            throw new LogicException( 'The fixture repository is not registered.' );
        }
        return $this->fixture_repository->find_all( $match_args );
    }

    /**
     * Resolve a competition by id or name.
     *
     * @param string $competition_name Competition id or name.
     *
     * @return object|null Competition, or null when not found.
     */
    private function resolve_competition( string $competition_name ): ?object {
        if ( ! $this->competition_service ) {
            return null;
        }
        try {
            return is_numeric( $competition_name )
                ? $this->competition_service->get_by_id( (int) $competition_name )
                : $this->competition_service->get_competition( $competition_name, 'name' );
        } catch ( Competition_Not_Found_Exception | UnexpectedValueException | LogicException ) {
            return null;
        }
    }

    /**
     * Find matches for an event.
     *
     * @param string $event_slug Encoded event slug.
     * @param mixed  $season Season to validate against the event.
     * @param array  $match_args Match query arguments.
     *
     * @return int|array|WP_Error Matches, or a WP_Error when the event is invalid.
     * @throws Throwable If the event is invalid.
     */
    private function find_matches_by_event( string $event_slug, mixed $season, array $match_args ): int|array|WP_Error {
        try {
            $event = $this->resolve_single_event( $event_slug, $season );
        } catch ( Throwable ) {
            $event = null;
        }
        return $event instanceof WP_Error ? $event : $this->event_query()->get_matches( $event, $match_args );
    }

    /**
     * Find matches for a league.
     *
     * @param string $league_slug Encoded league slug.
     * @param array  $match_args Match query arguments.
     *
     * @return int|array|WP_Error Matches, or a WP_Error when the league is not found.
     */
    private function find_matches_by_league( string $league_slug, array $match_args ): int|array|WP_Error {
        $league = $this->resolve_league( Seo_Slug::decode( $league_slug ) );
        if ( ! $league ) {
            return $this->invalid_param_error( 'Invalid league slug.' );
        }
        return $this->league_query()->get_matches( $league, $match_args );
    }

    /**
     * Map matches into response data.
     *
     * @param mixed $matches Matches returned by the query.
     *
     * @return list<mixed> Match response payloads.
     */
    private function build_matches_data( mixed $matches ): array {
        if ( ! is_array( $matches ) ) {
            return array();
        }
        return array_values( array_map( fn( $match ) => $this->adapter->build_match_response( $match ), $matches ) );
    }

    /**
     * Build the club-related match arguments.
     *
     * @param string|null $club Club slug filter.
     * @param bool        $home Whether to restrict to home matches for the club.
     *
     * @return array|WP_Error Match arguments, or an error when the club cannot be found.
     */
    private function build_club_match_args( ?string $club, bool $home ): array|WP_Error {
        if ( empty( $club ) ) {
            return array();
        }
        try {
            $club_obj = $this->resolve_club_filter( $club );
        } catch ( Club_Not_Found_Exception | Throwable ) {
            return $this->invalid_param_error( 'Invalid club slug.' );
        }
        $args = array( 'club' => $club_obj?->id );
        if ( $home ) {
            $args['home_club'] = $club_obj?->id;
        }
        return $args;
    }

    /**
     * Build the days-related match arguments.
     *
     * @param int|null $days Number of days to look back.
     *
     * @return array Match arguments.
     */
    private function build_days_match_args( ?int $days ): array {
        if ( null === $days ) {
            return array();
        }
        return array(
            'time'    => 'latest',
            'days'    => $days,
            'history' => $days,
        );
    }
    /**
     * Prepare the match for the REST response
     *
     * @param object $match representation of the item.
     * @return object
     */
    public function prepare_match_for_response( object $match ): object {
        return $this->adapter->prepare_match_for_response( $match );
    }
    /**
     * Get item schema for results / matches
     *
     * @return array
     */
    public function get_item_schema(): array {
        return $this->adapter->get_item_schema();
    }
    /**
     * Get public item schema
     *
     * @return array
     */
    public function get_public_item_schema(): array {
        return $this->adapter->get_item_schema();
    }

    /**
     * Get the query params for collections
     *
     * @return array
     */
    public function get_collection_params(): array {
        return array(
            'page'     => array(
                'description'       => 'Current page of the collection.',
                'type'              => 'integer',
                'default'           => 1,
                'sanitize_callback' => 'absint',
            ),
            'per_page' => array(
                'description'       => 'Maximum number of items to be returned in result set.',
                'type'              => 'integer',
                'default'           => 10,
                'sanitize_callback' => 'absint',
            ),
            'search'   => array(
                'description'       => 'Limit results to those matching a string.',
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
        );
    }
    /**
     * Get argument details function
     *
     * @param string $type argument name.
     * @return array
     */
    private function get_arg( string $type ): array {
        return match ( $type ) {
            'club' => array(
                'description'       => __( 'Club name', 'racketmanager' ),
                'type'              => 'string',
                'required'          => false,
                'sanitize_callback' => array( $this, 'data_arg_sanitize_callback' ),
                'enum'              => $this->get_clubs(),
                'validate_callback' => array( $this, 'string_arg_validate_callback' ),
            ),
            'competition' => array(
                'description'       => __( 'Competition name', 'racketmanager' ),
                'type'              => 'string',
                'required'          => false,
                'sanitize_callback' => array( $this, 'data_arg_sanitize_callback' ),
                'enum'              => $this->get_competitions(),
                'validate_callback' => array( $this, 'string_arg_validate_callback' ),
            ),
            'event' => array(
                'description'       => __( 'Event name', 'racketmanager' ),
                'type'              => 'string',
                'required'          => false,
                'sanitize_callback' => array( $this, 'data_arg_sanitize_callback' ),
                'enum'              => $this->get_events(),
                'validate_callback' => array( $this, 'string_arg_validate_callback' ),
            ),
            'league' => array(
                'description'       => __( 'League name', 'racketmanager' ),
                'type'              => 'string',
                'required'          => false,
                'sanitize_callback' => array( $this, 'data_arg_sanitize_callback' ),
                'enum'              => $this->get_leagues(),
                'validate_callback' => array( $this, 'string_arg_validate_callback' ),
            ),
            'season' => array(
                'description'       => __( 'Season', 'racketmanager' ),
                'type'              => 'integer',
                'required'          => true,
                'sanitize_callback' => array( $this, 'data_arg_sanitize_callback' ),
                'enum'              => $this->get_seasons(),
                'validate_callback' => array( $this, 'int_arg_validate_callback' ),
            ),
            'days' => array(
                'description' => __( 'Number of days to look for results', 'racketmanager' ),
                'type'        => 'integer',
                'required'    => false,
                'default'     => 7,
            ),
            default => array(),
        };
    }
    /**
     * Sanitise a request argument based on details registered to the route.
     *
     * @param  mixed $value   Value of the 'filter' argument.
     * @return string
     */
    public function data_arg_sanitize_callback( mixed $value ): string {
        // It is as simple as returning the sanitised value.
        return sanitize_text_field( $value );
    }

    /**
     * Validate string argument function
     *
     * @param mixed           $value value to check.
     * @param WP_REST_Request $request request object.
     * @param string          $param parameter value.
     * @return true|WP_Error
     */
    public function string_arg_validate_callback( mixed $value, WP_REST_Request $request, string $param ): true|WP_Error {
        // If the argument is not a string, return an error.
        if ( ! is_string( $value ) ) {
            return new WP_Error( 'rest_invalid_param', esc_html__( 'The argument must be a string.', 'racketmanager' ), array( 'status' => 400 ) );
        }

        // Get the registered attributes for this endpoint request.
        $attributes = $request->get_attributes();

        // Grab the filter param schema.
        $args = $attributes['args'][ $param ];

        // If the param is not a value in our enum, then we should return an error as well.
        if ( ! in_array( $value, $args['enum'], true ) ) {
            /* translators: %1$s: value passed */
            return new WP_Error( 'rest_invalid_param', sprintf( __( '%1$s is not valid', 'racketmanager' ), $param ), array( 'status' => 400 ) );
        }
        return true;
    }

    /**
     * Validate integer argument function
     *
     * @param int|mixed       $value value to check.
     * @param WP_REST_Request $request request object.
     * @param mixed           $param parameter value.
     * @return true|WP_Error|null
     */
    public function int_arg_validate_callback( mixed $value, WP_REST_Request $request, mixed $param ): true|WP_Error|null {
        // If the argument is not an integer, return an error.
        if ( ! is_numeric( $value ) ) {
            return new WP_Error( 'rest_invalid_param', esc_html__( 'The argument must be an integer.', 'racketmanager' ), array( 'status' => 400 ) );
        }

        // Get the registered attributes for this endpoint request.
        $attributes = $request->get_attributes();

        // Grab the filter param schema.
        $args = $attributes['args'][ $param ];

        // If the param is not a value in our enum, then we should return an error as well.
        if ( ! in_array( $value, $args['enum'], true ) ) {
            /* translators: %1$s: value passed */
            return new WP_Error( 'rest_invalid_param', sprintf( __( '%1$s is not valid', 'racketmanager' ), $param ), array( 'status' => 400 ) );
        }
        return true;
    }
    /**
     * Get clubs function
     *
     * @return array
     */
    private function get_clubs(): array {
        $clubs = $this->club_service?->get_clubs() ?? array();
        if ( ! is_array( $clubs ) ) {
            return array();
        }
        foreach ( $clubs as $i => $club ) {
            $clubs[ $i ] = is_object( $club ) ? Seo_Slug::encode( $club->shortcode ?? '' ) : Seo_Slug::encode( (string) $club );
        }
        return $clubs;
    }
    /**
     * Get competitions function
     *
     * @return array
     */
    private function get_competitions(): array {
        $competitions = $this->competition_service?->get_all() ?? array();
        if ( ! is_array( $competitions ) ) {
            return array();
        }
        foreach ( $competitions as $i => $competition ) {
            $competitions[ $i ] = is_object( $competition ) ? Seo_Slug::encode( $competition->name ?? '' ) : Seo_Slug::encode( (string) $competition );
        }
        return $competitions;
    }
    /**
     * Get events function
     *
     * @return array
     * @throws LogicException If the event repository has not been configured.
     */
    private function get_events(): array {
        if ( null === $this->event_repository ) {
            throw new LogicException( 'The event repository is not registered.' );
        }
        $events = $this->event_repository->find_all();
        if ( ! is_array( $events ) ) {
            return array();
        }
        foreach ( $events as $i => $event ) {
            $events[ $i ] = is_object( $event ) ? Seo_Slug::encode( $event->name ?? '' ) : Seo_Slug::encode( (string) $event );
        }
        return $events;
    }
    /**
     * Get leagues function
     *
     * @return array
     * @throws LogicException If the league repository has not been configured.
     */
    private function get_leagues(): array {
        if ( null === $this->league_repository ) {
            throw new LogicException( 'The league repository is not registered.' );
        }
        $leagues = $this->league_repository->find_all();
        if ( ! is_array( $leagues ) ) {
            return array();
        }
        foreach ( $leagues as $i => $league ) {
            $leagues[ $i ] = is_object( $league ) ? Seo_Slug::encode( $league->title ?? '' ) : Seo_Slug::encode( strval( $league ) );
        }
        return $leagues;
    }
    /**
     * Get seasons function
     *
     * @return array
     */
    private function get_seasons(): array {
        $seasons = $this->season_service?->get_all_seasons() ?? array();
        if ( ! is_array( $seasons ) ) {
            return array();
        }
        foreach ( $seasons as $i => $season ) {
            if ( method_exists( $season, 'get_name' ) ) {
                $name = is_object( $season ) ? ( $season->get_name() ) : (string) $season;
            } else {
                $name = is_object( $season ) ? ( $season->name ?? '' ) : (string) $season;
            }
            $seasons[ $i ] = Seo_Slug::encode( $name );
        }
        return $seasons;
    }

    /**
     * Handle an incoming Stripe webhook event.
     *
     * @param WP_REST_Request|null $request REST request containing the Stripe webhook payload and signature.
     *
     * @return WP_Error|WP_REST_Response REST response indicating the webhook processing result.
     * @throws UnexpectedValueException | Throwable If the payload is not an array.
     */
    public function stripe_event( ?WP_REST_Request $request = null ): WP_Error|WP_REST_Response {
        $data           = null;
        $status         = 200;
        $stripe_details = new Stripe_Settings( $this->container->get( Option_Service::class )->get_options( 'billing' ) );
        Stripe::setApiKey( $stripe_details->api_secret_key );
        $command = $this->adapter->prepare_stripe_webhook_command_from_request( $request ?? new WP_REST_Request() );
        $payload = $command->payload;
        try {
            $decoded = ! empty( $payload ) ? json_decode( $payload, true ) : null;
            if ( ! is_array( $decoded ) ) {
                throw new UnexpectedValueException( 'Invalid payload' );
            }
            $event = Event::constructFrom( $decoded );
        } catch ( UnexpectedValueException ) {
            echo '⚠️  Webhook error while parsing basic request.';
            $status = 400;
            return new WP_REST_Response( $data, $status );
        }
        if ( $stripe_details->api_endpoint_key ) {
            // Only verify the event if there is an endpoint secret defined
            // Otherwise use the basic decoded event.
            $sig_header = $command->signature_header ?? '';
            try {
                $event = Webhook::constructEvent(
                    $payload,
                    $sig_header,
                    $stripe_details->api_endpoint_key
                );
            } catch ( SignatureVerificationException ) {
                // Invalid signature.
                echo '⚠️  Webhook error while validating signature.';
                $status = 400;
                return new WP_REST_Response( $data, $status );
            }
        }
        // Handle the event.
        switch ( $event->type ) {
            case 'payment_intent.succeeded':
            case 'payment_intent.processing':
            case 'payment_intent.payment_failed':
                $payment_handler = $this->get_update_payment_handler();
                if ( null === $payment_handler ) {
                    error_log( 'Unable to resolve payment handler for Stripe event: ' . $event->type ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                    return new WP_REST_Response( null, 500 );
                }
                $payment_intent = $event->data->object; // Contains a \Stripe\PaymentIntent.
                $payment_status = match ( $event->type ) {
                    'payment_intent.processing'     => 'pending',
                    'payment_intent.payment_failed' => 'failed',
                    default                         => 'paid',
                };
                $payment_handler->handle( new Update_Payment_Command( (string) $payment_intent->id, $payment_status ) );
                break;
            case 'payment_method.attached':
            case 'payment_intent.created':
            case 'charge.succeeded':
            case 'charge.updated':
                break;
            default:
                // Unexpected event type.
                error_log( 'Received unknown event type' );  // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log( $event->type );                             // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                $status = 400;
        }
        return new WP_REST_Response( $data, $status );
    }
}
