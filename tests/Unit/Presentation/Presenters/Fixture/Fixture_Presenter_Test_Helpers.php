<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters\Fixture;

use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;

use Racketmanager\Application\Fixture\DTOs\Fixture_Details_DTO as App_Fixture_Details_DTO;
use Racketmanager\Application\Fixture\DTOs\Fixture_Header_Read_Model;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\DTO\Fixture\Fixture_Details_DTO;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Presentation\Presenters\Fixture_Presenter;
use Racketmanager\Presentation\Presenters\Team_Match_Row_Presenter;

/**
 * Shared builders for Fixture_Presenter tests.
 */
trait Fixture_Presenter_Test_Helpers {

    /**
     * Build a presenter. Options are served by the option gateway; unknown options return the caller default.
     *
     * @param array<string, mixed> $options Option name => value.
     */
    protected function make_presenter(
        ?View_Renderer_Interface $renderer = null,
        ?Team_Match_Row_Presenter $team_match_row_presenter = null,
        array $options = [],
        ?Fixture_Link_Service_Interface $link_service = null
    ): Fixture_Presenter {
        $option_gateway = $this->createStub( Option_Gateway_Interface::class );
        $option_gateway->method( 'get_option' )->willReturnCallback(
            static fn( string $name, mixed $default = null ) => array_key_exists( $name, $options ) ? $options[ $name ] : $default
        );

        return new Fixture_Presenter(
            $link_service ?? $this->createStub( Fixture_Link_Service_Interface::class ),
            $option_gateway,
            $renderer ?? $this->createStub( View_Renderer_Interface::class ),
            $team_match_row_presenter
        );
    }

    /**
     * Build a Fixture stub with the given method => return value map.
     *
     * @param array<string, mixed> $overrides
     */
    protected function make_fixture( array $overrides = [] ): Fixture {
        $fixture = $this->createStub( Fixture::class );
        foreach ( $overrides as $method => $value ) {
            $fixture->method( $method )->willReturn( $value );
        }
        return $fixture;
    }

    /**
     * Build a domain Fixture_Details_DTO, stubbing any collaborator not supplied.
     */
    protected function make_details_dto(
        ?Fixture $fixture = null,
        ?League $league = null,
        ?Event $event = null,
        ?Competition $competition = null
    ): Fixture_Details_DTO {
        return new Fixture_Details_DTO(
            fixture: $fixture ?? $this->make_fixture(),
            league: $league ?? $this->createStub( League::class ),
            event: $event ?? $this->createStub( Event::class ),
            competition: $competition ?? $this->createStub( Competition::class )
        );
    }

    /**
     * Build an application Fixture_Details_DTO, assigning the given public properties.
     *
     * @param array<string, mixed> $properties
     */
    protected function make_app_details_dto( ?Fixture $fixture = null, array $properties = [] ): App_Fixture_Details_DTO {
        $dto = new App_Fixture_Details_DTO( fixture: $fixture ?? $this->make_fixture() );
        foreach ( $properties as $name => $value ) {
            $dto->$name = $value;
        }
        return $dto;
    }

    /**
     * Build a Team_Details_DTO stub with a named team and optional club.
     */
    protected function make_team_details( string $name, ?string $club_name = null ): Team_Details_DTO {
        $team = $this->createStub( Team::class );
        $team->method( 'get_name' )->willReturn( $name );
        $details       = $this->createStub( Team_Details_DTO::class );
        $details->team = $team;
        if ( null !== $club_name ) {
            $club = $this->createStub( Club::class );
            $club->method( 'get_name' )->willReturn( $club_name );
            $details->club            = $club;
            $details->match_secretary = null;
        }
        return $details;
    }

    /**
     * Build a header read model with sensible defaults; named arguments override.
     *
     * @param array<string, mixed> $overrides
     */
    protected function make_header_model( array $overrides = [] ): Fixture_Header_Read_Model {
        $defaults = [
            'id'                         => 1,
            'event_name'                 => 'Event',
            'event_url'                  => 'https://example.com/event',
            'league_name'                => 'Premier',
            'league_url'                 => 'https://example.com/league',
            'season'                     => '2026',
            'round_name'                 => null,
            'match_day'                  => 1,
            'leg'                        => null,
            'fixture_date'               => '2026-06-01',
            'formatted_date'             => '01/06/2026',
            'original_date_formatted'    => null,
            'home_team_name'             => 'Home',
            'home_team_url'              => 'https://example.com/home',
            'home_team_withdrawn'        => false,
            'away_team_name'             => 'Away',
            'away_team_url'              => 'https://example.com/away',
            'away_team_withdrawn'        => false,
            'is_pending'                 => false,
            'score_class'                => '',
            'home_points'                => '0',
            'away_points'                => '0',
            'match_time'                 => '',
            'status_message'             => null,
            'status_description'         => null,
            'show_menu'                  => false,
            'allow_amend_score'          => false,
            'allow_schedule_match'       => false,
            'allow_switch_match'         => false,
            'allow_reset_fixture_result' => false,
            'amend_score_label'          => 'Amend',
            'match_link'                 => 'https://example.com/match/1',
            'rubbers_score'              => '0 - 0',
            'sets_score'                 => '0 - 0',
            'games_score'                => '0 - 0',
            'edit_mode'                  => false,
            'user_can_update'            => false,
            'match_approval_mode'        => false,
            'is_shortcode'               => false,
            'show_home_away_labels'      => true,
            'start_time_display'         => '14:00',
            'pencil_icon_url'            => '',
            'plus_icon_url'              => '',
        ];

        return new Fixture_Header_Read_Model( ...array_merge( $defaults, $overrides ) );
    }
}
