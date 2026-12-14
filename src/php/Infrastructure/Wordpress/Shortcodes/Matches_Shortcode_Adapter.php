<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Shortcodes;

use Racketmanager\Application\Fixture\DTO\Fixture_Presentation_Row;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler;
use Racketmanager\Application\Ports\Current_User_Interface;
use Racketmanager\Application\Matches\DTOs\Match_List_Result;
use Racketmanager\Application\Matches\Queries\Get_Daily_Matches_Handler;
use Racketmanager\Application\Matches\Queries\Get_Daily_Matches_Query;
use Racketmanager\Application\Matches\Queries\Get_Latest_Results_Handler;
use Racketmanager\Application\Matches\Queries\Get_Latest_Results_Query;
use Racketmanager\Application\Matches\Queries\Get_Match_Detail_Handler;
use Racketmanager\Application\Matches\Queries\Get_Match_Detail_Query;
use Racketmanager\Application\Matches\Queries\Get_Match_Header_Handler;
use Racketmanager\Application\Matches\Queries\Get_Match_Header_Query;
use Racketmanager\Application\Matches\Queries\Get_Match_Score_Handler;
use Racketmanager\Application\Matches\Queries\Get_Match_Score_Query;
use Racketmanager\Application\Ports\Query_Vars_Interface;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Presentation\Presenters\Match_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Matches_List_Presenter;
use Throwable;
use function get_permalink;
use function get_the_ID;
use function gmdate;
use function is_numeric;
use function sanitize_text_field;
use function shortcode_atts;
use function wp_unslash;

/**
 * Driving adapter for Match and Daily/Results shortcodes.
 *
 * Every tag translates shortcode attributes and request state into a typed query, executes it
 * through a query handler and renders the result through a presenter:
 * - [dailymatches] / [latest_results]: Get_Daily_Matches_Handler / Get_Latest_Results_Handler -> Matches_List_Presenter
 * - [score] / [match-header] / [match-detail]: Get_Match_*_Handler -> Match_Shortcode_Presenter
 */
readonly class Matches_Shortcode_Adapter implements Shortcode_Adapter_Interface {
    /**
     * Injects the handlers, presenters, request service, and optional query variable provider used by the shortcode controller.
     *
     * @param Get_Daily_Matches_Handler            $daily_matches_handler Handles daily match lookup queries.
     * @param Get_Latest_Results_Handler           $latest_results_handler Handles latest result lookup queries.
     * @param Matches_List_Presenter               $presenter Formats match list output.
     * @param Get_Match_Score_Handler              $score_handler Handles match score lookup queries.
     * @param Get_Match_Header_Handler             $header_handler Handles match header lookup queries.
     * @param Get_Match_Detail_Handler             $detail_handler Handles match detail lookup queries.
     * @param Match_Shortcode_Presenter            $match_presenter Formats individual match shortcode output.
     * @param Http_Request_Interface               $request Provides access to the current HTTP request.
     * @param Get_Fixture_Presentation_Row_Handler $fixture_row_handler Fixture row query handler.
     * @param Current_User_Interface               $current_user Current user provider.
     * @param Query_Vars_Interface|null            $query_vars Provides query variable access, when available.
     *
     * @return void
     */
    public function __construct(
        private Get_Daily_Matches_Handler $daily_matches_handler,
        private Get_Latest_Results_Handler $latest_results_handler,
        private Matches_List_Presenter $presenter,
        private Get_Match_Score_Handler $score_handler,
        private Get_Match_Header_Handler $header_handler,
        private Get_Match_Detail_Handler $detail_handler,
        private Match_Shortcode_Presenter $match_presenter,
        private Http_Request_Interface $request,
        private Get_Fixture_Presentation_Row_Handler $fixture_row_handler,
        private Current_User_Interface $current_user,
        private ?Query_Vars_Interface $query_vars = null
    ) {}

    /**
     * Renders the daily matches shortcode output.
     *
     * Resolves the match date from shortcode attributes, query variables, or the request query string, and uses the current WordPress post to build the form action URL.
     *
     * @param array|string $atts Shortcode attributes, including competition_type, template, and match_date.
     *
     * @return string Rendered daily matches HTML.
     *
     * @throws Throwable If daily match query handling or presentation fails.
     */
    public function show_daily_matches( array|string $atts = [] ): string {
        $args = shortcode_atts(
            [
                'competition_type' => 'league',
                'template'         => 'daily',
                'match_date'       => false,
            ],
            is_array( $atts ) ? $atts : []
        );

        $match_date = $args['match_date'];
        if ( ! $match_date ) {
            $match_date = (string) $this->query_vars?->get( 'match_date' );
            if ( '' === $match_date ) {
                $raw_date = $this->request->query_value( 'match_date' );
                if ( null !== $raw_date ) {
                    $match_date = sanitize_text_field( wp_unslash( (string) $raw_date ) );
                }
            }
        }

        $competition_type = (string) $args['competition_type'];
        if ( $this->has_query_var( 'competition_type' ) ) {
            $competition_type = Seo_Slug::decode( (string) $this->query_vars?->get( 'competition_type' ) );
        }

        $query  = new Get_Daily_Matches_Query(
            match_date: (string) $match_date,
            competition_type: $competition_type,
            template: (string) $args['template'],
            today: gmdate( 'Y-m-d' )
        );
        $result = $this->daily_matches_handler->handle( $query );

        global $wp_query;
        $post_id     = (int) ( $wp_query->post->ID ?? ( function_exists( 'get_the_ID' ) ? get_the_ID() : 0 ) );
        $form_action = $post_id > 0 ? (string) get_permalink( $post_id ) : '';

        return $this->presenter->render( $this->presenter->present_daily( $result, $this->rows( $result ), $query->template, $post_id, $form_action ) );
    }

    /**
     * Renders the latest results shortcode output.
     *
     * Query variables override matching shortcode attributes for SEO-friendly routes, including club name, days,
     * competition type, competition name, and age group.
     *
     * @param array|string $atts Shortcode attributes used to filter and format the latest results.
     *
     * @return string Rendered latest results markup.
     *
     * @throws Throwable If retrieving, presenting, or rendering the latest results fails.
     */
    public function show_latest_results( array|string $atts = [] ): string {
        $args = shortcode_atts(
            [
                'competition_type' => 'league',
                'template'         => 'results',
                'days'             => 7,
                'club'             => '',
                'competition_id'   => '',
                'header_level'     => 1,
                'age_group'        => false,
            ],
            is_array( $atts ) ? $atts : []
        );

        $club_shortcode = null;
        if ( $this->has_query_var( 'club_name' ) ) {
            $club_shortcode = str_replace( '-', ' ', (string) $this->query_vars?->get( 'club_name' ) );
        }
        $days = $args['days'];
        if ( $this->has_query_var( 'days' ) ) {
            $days = str_replace( '-', ' ', (string) $this->query_vars?->get( 'days' ) );
        }
        $competition_type = (string) $args['competition_type'];
        if ( $this->has_query_var( 'competition_type' ) ) {
            $competition_type = Seo_Slug::decode( (string) $this->query_vars?->get( 'competition_type' ) );
        }
        $competition_name = null;
        if ( $this->has_query_var( 'competition_name' ) ) {
            $competition_name = Seo_Slug::decode( (string) $this->query_vars?->get( 'competition_name' ) );
        }
        $age_group = $args['age_group'];
        if ( $this->has_query_var( 'age_group' ) ) {
            $age_group = $this->query_vars?->get( 'age_group' );
        }

        $query  = new Get_Latest_Results_Query(
            days: (int) $days,
            competition_type: $competition_type,
            club_id: is_numeric( $args['club'] ) ? (int) $args['club'] : null,
            club_shortcode: $club_shortcode,
            competition_id: is_numeric( $args['competition_id'] ) ? (int) $args['competition_id'] : null,
            competition_name: $competition_name,
            age_group: ( false === $age_group || null === $age_group ) ? null : (string) $age_group,
            header_level: (int) $args['header_level'],
            template: (string) $args['template']
        );
        $result = $this->latest_results_handler->handle( $query );

        return $this->presenter->render( $this->presenter->present_latest_results( $result, $this->rows( $result ), $query->template, $query->header_level ) );
    }


    /**
     * Renders the match score shortcode output.
     *
     * @param array<string, mixed>|string $atts Shortcode attributes for the match ID, team, opponent, home/away flag, and template.
     *
     * @return string Rendered match score output.
     *
     * @throws Throwable If score retrieval or rendering fails.
     */
    public function show_score( array|string $atts = [] ): string {
        $args = shortcode_atts(
            [
                'id'        => 0,
                'team'      => null,
                'opponent'  => null,
                'home_away' => false,
                'template'  => '',
            ],
            is_array( $atts ) ? $atts : []
        );

        $query = new Get_Match_Score_Query(
            match_id: (int) $args['id'],
            team_id: null === $args['team'] ? null : (string) $args['team'],
            opponent_id: null === $args['opponent'] ? null : (string) $args['opponent'],
            home_away: (bool) $args['home_away'],
            template: (string) $args['template']
        );

        return $this->match_presenter->render_score( $this->score_handler->handle( $query ) );
    }

    /**
     * Renders the match header shortcode output.
     *
     * @param array<string, mixed>|string $atts Shortcode attributes, including `id`, `edit`, and `template`.
     *
     * @return string Rendered match header markup.
     *
     * @throws Throwable If the match header query cannot be handled or rendered.
     */
    public function show_match_header( array|string $atts = [] ): string {
        $args = shortcode_atts(
            [
                'id'       => 0,
                'edit'     => false,
                'template' => '',
            ],
            is_array( $atts ) ? $atts : []
        );

        $query = new Get_Match_Header_Query(
            match_id: (int) $args['id'],
            edit: $args['edit'],
            template: (string) $args['template']
        );

        return $this->match_presenter->render_header( $this->header_handler->handle( $query ) );
    }

    /**
     * Renders the match detail markup for the supplied shortcode attributes.
     *
     * Normalises shortcode attributes into a match detail query, treating non-numeric or non-positive player values as absent before delegating lookup and rendering.
     *
     * @param array<string, mixed>|string $atts Shortcode attributes containing optional id, player, and template values, or a string value that is ignored.
     *
     * @return string Rendered match detail HTML.
     * @throws Throwable If resolving or rendering the match detail fails.
     */
    public function show_match_detail( array|string $atts = [] ): string {
        $args = shortcode_atts(
            [
                'id'       => 0,
                'player'   => null,
                'template' => '',
            ],
            is_array( $atts ) ? $atts : []
        );

        $query = new Get_Match_Detail_Query(
            match_id: (int) $args['id'],
            player_id: is_numeric( $args['player'] ) && (int) $args['player'] > 0 ? (int) $args['player'] : null,
            template: (string) $args['template']
        );

        return $this->match_presenter->render_detail( $this->detail_handler->handle( $query ) );
    }

    /**
     * Determines whether the named query variable is registered.
     *
     * @param string $name Query variable name to check.
     *
     * @return bool True when the query variable exists, false otherwise.
     */
    private function has_query_var( string $name ): bool {
        return $this->query_vars?->has( $name ) ?? false;
    }

    /**
     * Resolve presentation rows for the fixtures of a match list result.
     *
     * @param Match_List_Result $result Match list result.
     *
     * @return array<Fixture_Presentation_Row|\Racketmanager\Domain\Fixture\Fixture> Tournament fixtures pass through unresolved.
     */
    private function rows( Match_List_Result $result ): array {
        return array_map(
            function ( $fixture ) {
                if ( \Racketmanager\Domain\Competition\Competition_Type::is_tournament_competition( $fixture->get_league()?->event->competition ?? null ) ) {
                    return $fixture;
                }

                return $this->fixture_row_handler->handle( $fixture, user_id: $this->current_user->id() );
            },
            $result->fixtures
        );
    }
}
