<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Admin\Presenters;

use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\Presenters\Admin_Competition_Page_Presenter;
use Racketmanager\Admin\Presenters\Season_Modify_Form_Builder;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Overview_Query_Interface;
use Racketmanager\Application\Competition\Ports\Season_Service_Interface;
use Racketmanager\Application\Ports\Charge_Service_Interface;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Infrastructure\Wordpress\Messages\Point_Format_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Sport_Lookup;
use Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway;
use Racketmanager\Tests\Helpers\Creates_View_Renderer;

require_once __DIR__ . '/../../../wp-stubs.php';

final class Admin_Competition_Page_Presenter_Season_Test extends TestCase {
    use Creates_View_Renderer;

    private function presenter( array $all_seasons = array(), array $event_list = array(), array $clubs = array(), array $charges = array() ): Admin_Competition_Page_Presenter {
        $club_service = $this->createStub( Club_Query_Service_Interface::class );
        $club_service->method( 'get_clubs' )->willReturn( $clubs );
        $season_service = $this->createStub( Season_Service_Interface::class );
        $season_service->method( 'get_all_seasons' )->willReturn( $all_seasons );
        $events = $this->createStub( Competition_Event_Query_Interface::class );
        $events->method( 'get_events_for_competition' )->willReturn( $event_list );
        $finance = $this->createStub( Charge_Service_Interface::class );
        $finance->method( 'get_charges_by_criteria' )->willReturn( $charges );

        return new Admin_Competition_Page_Presenter(
            $events,
            $this->createStub( Competition_Overview_Query_Interface::class ),
            $club_service,
            $season_service,
            $finance,
            new Sport_Lookup( new Wp_Filter_Gateway() ),
            new Point_Format_Lookup( new Wp_Filter_Gateway() ),
            new Season_Modify_Form_Builder()
        );
    }

    private function competition(): Competition {
        return new Competition( 'Summer Open', 'tournament', 'open', array( '2025' => array( 'name' => '2025' ) ), array(), 1 );
    }

    public function test_add_mode_header(): void {
        $vm = $this->presenter()->season( $this->competition(), null, false, array() );

        self::assertSame( 'racketmanager_add-season', $vm->nonce_action );
        self::assertSame( 'Add', $vm->submit_label );
        self::assertSame( 'Add season to Summer Open', $vm->form_title );
        self::assertSame( \Racketmanager\Public_Api::manage_url( 'tournaments', 'modify', array( 'competition_id' => '1' ) ), $vm->form_action_url );
        self::assertStringContainsString( 'competition_id=1', $vm->form_action_url );
        self::assertSame( 'Summer Open', $vm->breadcrumb_items[1]['label'] );
        self::assertCount( 3, $vm->breadcrumb_items );
        self::assertNull( $vm->breadcrumb_items[2]['url'] );
        self::assertSame( 'Add season', $vm->breadcrumb_items[2]['label'] );
        self::assertSame( array(), $vm->general_errors );
    }

    public function test_edit_mode_header(): void {
        $vm = $this->presenter()->season( $this->competition(), '2025', true, array() );

        self::assertSame( 'racketmanager_manage-season', $vm->nonce_action );
        self::assertSame( 'Update', $vm->submit_label );
        self::assertSame( 'Modify season for Summer Open', $vm->form_title );
        self::assertStringContainsString( 'competition_id=1', $vm->form_action_url );
        self::assertStringContainsString( 'season=2025', $vm->form_action_url );
        self::assertStringContainsString( 'season=2025', $vm->breadcrumb_items[2]['url'] );
        self::assertCount( 4, $vm->breadcrumb_items );
        self::assertSame( '2025', $vm->breadcrumb_items[2]['label'] );
        self::assertNotNull( $vm->breadcrumb_items[2]['url'] );
        self::assertNull( $vm->breadcrumb_items[3]['url'] );
    }

    public function test_field_errors_and_general_errors(): void {
        $flash = array(
            'message' => 'Same text',
            'errors'  => array(
                'grade'   => 'Bad grade',
                'general' => 'Something broke',
                'other'   => 'Same text',
                'unknown' => 'Unknown field problem',
            ),
        );
        $vm    = $this->presenter()->season( $this->competition(), null, false, $flash );

        self::assertTrue( $vm->fields['grade']->is_invalid );
        self::assertSame( 'Bad grade', $vm->fields['grade']->message );
        self::assertFalse( $vm->fields['venue']->is_invalid );
        self::assertNull( $vm->fields['venue']->message );
        self::assertSame( array( 'Something broke', 'Unknown field problem' ), $vm->general_errors );
    }

    public function test_season_options_disable_existing_seasons(): void {
        $all = array( (object) array( 'name' => '2025' ), (object) array( 'name' => '2026' ) );
        $vm  = $this->presenter( $all )->season( $this->competition(), null, false, array() );

        self::assertCount( 2, $vm->season_options );
        self::assertTrue( $vm->season_options[0]->disabled );
        self::assertFalse( $vm->season_options[1]->disabled );
        self::assertFalse( $vm->season_options[1]->selected );
    }

    public function test_season_options_empty_in_edit_mode(): void {
        $all = array( (object) array( 'name' => '2025' ), (object) array( 'name' => '2026' ) );
        $vm  = $this->presenter( $all )->season( $this->competition(), '2025', true, array() );

        self::assertSame( array(), $vm->season_options );
        self::assertTrue( $vm->edit_mode );
    }

    public function test_grade_defaults_from_competition_settings(): void {
        $competition = new Competition( 'Summer Open', 'tournament', 'open', array(), array( 'grade' => '4' ), 1 );
        $vm          = $this->presenter()->season( $competition, null, false, array() );
        $selected    = array_values( array_filter( $vm->grade_options, static fn( $o ) => $o->selected ) );

        self::assertCount( 1, $selected );
        self::assertSame( '4', $selected[0]->value );
        self::assertFalse( $vm->grade_placeholder_selected );
    }

    public function test_event_options_empty_when_no_events_available(): void {
        $vm = $this->presenter()->season( $this->competition(), null, false, array() );

        self::assertSame( array(), $vm->event_options );
    }

    public function test_field_defaults_come_from_competition_settings(): void {
        $competition = new Competition( 'Summer Open', 'league', 'open', array(), array( 'max_teams' => 12, 'competition_code' => 'ABC', 'num_match_days' => 14, 'home_away' => true, 'fixed_match_dates' => false ), 1 );
        $vm          = $this->presenter()->season( $competition, null, false, array() );

        self::assertSame( 12, $vm->fields['max_teams']->value );
        self::assertSame( 'ABC', $vm->fields['competition_code']->value );
        self::assertNull( $vm->fields['feeClub']->value );
        self::assertNull( $vm->fields['venue']->value );
        self::assertSame( 0, $vm->fields['num_match_days']->value );
        self::assertFalse( $vm->fixed_match_date_options[0]->selected );
        self::assertTrue( $vm->fixed_match_date_options[1]->selected );
        self::assertTrue( $vm->home_away_options[0]->selected );
        self::assertSame( 'Home and away', $vm->home_away_options[0]->label );
        self::assertSame( 'Home only', $vm->home_away_options[1]->label );
        self::assertTrue( $vm->season_placeholder_selected );
        self::assertTrue( $vm->grade_placeholder_selected );
    }

    public function test_events_checked_and_unchecked(): void {
        $events = array( (object) array( 'id' => 10, 'name' => 'Singles' ), (object) array( 'id' => 20, 'name' => 'Doubles' ) );
        $vm     = $this->presenter( array(), $events )->season( $this->competition(), null, false, array() );
        self::assertTrue( $vm->event_options[0]->checked );
        self::assertTrue( $vm->event_options[1]->checked );

        $vm = $this->presenter( array(), $events )->season( $this->competition(), null, false, array( 'form_data' => array( 'entry_events' => array( '10' ) ) ) );
        self::assertCount( 2, $vm->event_options );
        self::assertSame( '10', $vm->event_options[0]->id );
        self::assertTrue( $vm->event_options[0]->checked );
        self::assertSame( '20', $vm->event_options[1]->id );
        self::assertFalse( $vm->event_options[1]->checked );
    }

    public function test_season_overrides_competition_settings(): void {
        $competition = new Competition( 'Summer Open', 'league', 'open', array( '2025' => array( 'name' => '2025', 'max_teams' => 8, 'grade' => '3', 'num_match_days' => 9, 'settings' => array( 'fixed_match_dates' => true ), 'home_away' => false, 'venue' => 22, 'fee_lead_time' => 7, 'date_start' => '2025-05-01', 'date_end' => '2025-09-30', 'date_open' => '2025-03-01', 'date_closing' => '2025-04-15' ) ), array( 'max_teams' => 12, 'grade' => '4', 'fixed_match_dates' => false, 'home_away' => true ), 1 );
        $competition->set_num_match_days( 11 );
        $clubs = array( (object) array( 'id' => 11, 'name' => 'North Club' ), (object) array( 'id' => 22, 'name' => 'South Club' ) );
        $charges = array( (object) array( 'id' => 19, 'fee_competition' => '45.00', 'fee_event' => '12.50', 'status' => 'final' ) );
        $vm          = $this->presenter( array( (object) array( 'name' => '2025' ) ), array(), $clubs, $charges )->season( $competition, '2025', true, array() );
        self::assertSame( 8, $vm->fields['max_teams']->value );
        self::assertSame( 9, $vm->fields['num_match_days']->value );
        self::assertSame( '2025', $vm->fields['season']->value );
        self::assertFalse( $vm->season_placeholder_selected );
        self::assertTrue( $vm->grade_options[2]->selected );
        self::assertFalse( $vm->grade_options[3]->selected );
        self::assertFalse( $vm->grade_placeholder_selected );
        self::assertTrue( $vm->venue_options[1]->selected );
        self::assertFalse( $vm->venue_options[0]->selected );
        self::assertSame( 'South Club', $vm->venue_options[1]->label );
        self::assertTrue( $vm->fixed_match_date_options[0]->selected );
        self::assertTrue( $vm->home_away_options[1]->selected );
        self::assertSame( '45.00', $vm->fields['feeClub']->value );
        self::assertSame( '12.50', $vm->fields['feeTeam']->value );
        self::assertSame( 7, $vm->fields['feeLeadTime']->value );
        self::assertSame( '2025-05-01', $vm->fields['date_start']->value );
        self::assertSame( '2025-09-30', $vm->fields['date_end']->value );
        self::assertSame( '2025-03-01', $vm->fields['date_open']->value );
        self::assertSame( '2025-04-15', $vm->fields['date_closing']->value );
        self::assertSame( '19', $vm->fee_id );
        self::assertTrue( $vm->fees_locked );
    }

    public function test_match_days_falls_back_to_competition_before_settings(): void {
        $competition = new Competition( 'Summer Open', 'league', 'open', array( '2025' => array( 'name' => '2025' ) ), array( 'num_match_days' => 14 ), 1 );
        $competition->set_num_match_days( 11 );
        $vm = $this->presenter()->season( $competition, '2025', true, array() );

        self::assertSame( 11, $vm->fields['num_match_days']->value );
    }

    public function test_out_of_catalog_grade_does_not_select_placeholder(): void {
        $competition = new Competition( 'Summer Open', 'tournament', 'open', array(), array( 'grade' => 'ZZ' ), 1 );
        $vm = $this->presenter()->season( $competition, null, false, array() );

        self::assertFalse( $vm->grade_placeholder_selected );
        self::assertSame( array(), array_values( array_filter( $vm->grade_options, static fn( $option ) => $option->selected ) ) );
        self::assertSame( 'Two legs', $vm->home_away_options[0]->label );
        self::assertSame( 'Single leg', $vm->home_away_options[1]->label );
    }

    public function test_rendered_add_form_keeps_original_radio_and_match_day_markup(): void {
        $competition = new Competition( 'Summer Open', 'league', 'open', array(), array( 'num_match_days' => 14, 'home_away' => true ), 1 );
        $html = $this->create_view_renderer()->render_to_string( 'admin/includes/season-edit', $this->presenter()->season( $competition, null, false, array() ) );

        self::assertMatchesRegularExpression( '/name="num_match_days"[^>]*readonly value="0"/', $html );
        self::assertMatchesRegularExpression( '/id="homeAwayTrue"[^>]*checked="checked"/', $html );
        self::assertDoesNotMatchRegularExpression( '/id="homeAwayFalse"[^>]*checked="checked"/', $html );
        self::assertMatchesRegularExpression( '/id="fixedMatchDatesFalse"[^>]*checked="checked"/', $html );
        self::assertStringContainsString( 'Home and away</label>', $html );
        self::assertStringContainsString( 'Home only</label>', $html );
        self::assertMatchesRegularExpression( '/<option disabled\s+selected="selected">Select grade<\/option>/', $html );
    }

    public function test_rendered_edit_form_preserves_fee_date_venue_and_grade_selections(): void {
        $competition = new Competition( 'Summer Open', 'tournament', 'open', array( '2025' => array( 'name' => '2025', 'venue' => 22, 'date_start' => '2025-05-01', 'grade' => 'ZZ', 'fixed_match_dates' => true ) ), array(), 1 );
        $clubs = array( (object) array( 'id' => 22, 'name' => 'South Club' ) );
        $charges = array( (object) array( 'id' => 19, 'fee_competition' => '45.00', 'fee_event' => '12.50', 'status' => 'final' ) );
        $html = $this->create_view_renderer()->render_to_string( 'admin/includes/season-edit', $this->presenter( array(), array(), $clubs, $charges )->season( $competition, '2025', true, array() ) );

        self::assertMatchesRegularExpression( '/name="num_match_days"[^>]*readonly value="0"/', $html );
        self::assertMatchesRegularExpression( '/<option value="22"\s+selected="selected">South Club<\/option>/', $html );
        self::assertStringContainsString( 'name="feeId" value="19"', $html );
        self::assertMatchesRegularExpression( '/name="feeClub"[^>]*value="45.00"[^>]*readonly/', $html );
        self::assertMatchesRegularExpression( '/name="dateStart"[^>]*value="2025-05-01"/', $html );
        self::assertMatchesRegularExpression( '/id="fixedMatchDatesTrue"[^>]*checked="checked"/', $html );
        self::assertStringContainsString( 'Two legs</label>', $html );
        self::assertDoesNotMatchRegularExpression( '/<option disabled\s+selected="selected">Select grade<\/option>/', $html );
    }

    public function test_mode_flags_and_fee_state_in_add_mode(): void {
        $vm = $this->presenter()->season( $this->competition(), null, false, array() );
        self::assertSame( 'addSeason', $vm->action_field );
        self::assertNull( $vm->fee_id );
        self::assertFalse( $vm->fees_locked );
        self::assertSame( array(), $vm->venue_options );
    }

    public function test_edit_mode_action_field(): void {
        $vm = $this->presenter()->season( $this->competition(), '2025', true, array() );
        self::assertSame( 'editSeason', $vm->action_field );
    }

    private function typed( string $type ): Competition {
        return new Competition( 'Summer Open', $type, 'open', array(), array(), 1 );
    }

    public function test_section_flags_by_competition_type(): void {
        $league     = $this->presenter()->season( $this->typed( 'league' ), null, false, array() );
        $cup        = $this->presenter()->season( $this->typed( 'cup' ), null, false, array() );
        $tournament = $this->presenter()->season( $this->typed( 'tournament' ), null, false, array() );

        self::assertTrue( $league->is_league );
        self::assertFalse( $league->show_venue );
        self::assertTrue( $league->show_fixture_gap );
        self::assertTrue( $league->date_end_readonly );
        self::assertSame( 'league', $league->competition_type );
        self::assertSame( 'League', $league->competition_type_label );
        self::assertSame( '1', $league->competition_id );

        self::assertFalse( $cup->is_league );
        self::assertTrue( $cup->show_venue );
        self::assertTrue( $cup->show_fixture_gap );
        self::assertFalse( $cup->date_end_readonly );
        self::assertSame( 'Cup', $cup->competition_type_label );

        self::assertTrue( $tournament->show_venue );
        self::assertFalse( $tournament->show_fixture_gap );
        self::assertFalse( $tournament->date_end_readonly );
    }

    public function test_venue_placeholder_selected_when_venue_empty(): void {
        $vm = $this->presenter()->season( $this->typed( 'cup' ), null, false, array() );
        self::assertTrue( $vm->venue_placeholder_selected );
    }

    public function test_alias_field_priority(): void {
        $both = $this->presenter()->season(
            $this->typed( 'cup' ),
            null,
            false,
            array( 'errors' => array( 'fixedMatchDates' => 'Camel', 'fixed_match_dates' => 'Snake', 'homeAway' => 'HA camel', 'home_away' => 'HA snake' ) )
        );
        self::assertSame( 'Camel', $both->fixed_match_dates_field->message );
        self::assertSame( 'HA camel', $both->home_away_field->message );

        $snake = $this->presenter()->season(
            $this->typed( 'cup' ),
            null,
            false,
            array( 'errors' => array( 'fixed_match_dates' => 'Snake', 'home_away' => 'HA snake' ) )
        );
        self::assertSame( 'Snake', $snake->fixed_match_dates_field->message );
        self::assertSame( 'HA snake', $snake->home_away_field->message );
    }

    public function test_rendered_sections_for_league_and_cup(): void {
        $renderer = $this->create_view_renderer();
        $league   = $renderer->render_to_string( 'admin/includes/season-edit', $this->presenter()->season( $this->typed( 'league' ), null, false, array() ) );
        $cup      = $renderer->render_to_string( 'admin/includes/season-edit', $this->presenter()->season( $this->typed( 'cup' ), null, false, array() ) );

        self::assertMatchesRegularExpression( '/name="dateEnd"[^>]*readonly/', $league );
        self::assertDoesNotMatchRegularExpression( '/name="dateEnd"[^>]*readonly/', $cup );
        self::assertStringNotContainsString( 'name="venue"', $league );
        self::assertStringContainsString( 'name="venue"', $cup );
    }
}
