<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Templates;

require_once __DIR__ . '/../../wp-stubs.php';

use ErrorException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Presentation\View_Models\Order_Of_Play_Match_View_Model;
use Racketmanager\Presentation\View_Models\Order_Of_Play_View_Model;
use Racketmanager\Services\View\Php_View_Renderer;
use stdClass;

final class Frontend_Modals_And_Partials_Render_Test extends TestCase {
    private Php_View_Renderer $renderer;

    protected function setUp(): void {
        parent::setUp();
        $this->renderer = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
    }

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_userdata'] );
        parent::tearDown();
    }

    private function render_strictly( string $template, object|array $vars ): string {
        set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
            static function ( int $errno, string $errstr, string $errfile, int $errline ): bool {
                throw new ErrorException( $errstr, 0, $errno, $errfile, $errline ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            }
        );

        try {
            return $this->renderer->render_to_string( $template, $vars );
        } finally {
            restore_error_handler();
        }
    }

    public function test_club_role_modal_renders_strictly(): void {
        $club_role          = new stdClass();
        $club_role->id      = 12;
        $club_role->role_id = 1;
        $club_role->club_id = 10;
        $club_role->role    = (object) [ 'desc' => 'Match secretary' ];
        $club_role->user = (object) [
            'display_name' => 'John Doe',
            'id'           => 45,
            'contactno'    => '0123456789',
            'email'        => 'john@example.com',
        ];

        $role_opt       = new stdClass();
        $role_opt->id   = 1;
        $role_opt->desc = 'Secretary';

        $vars = [
            'club_role'  => $club_role,
            'modal'      => 'roleModal',
            'club_roles' => [ $role_opt ],
        ];

        $previous_callback = $GLOBALS['wp_stubs_translate_callback'] ?? null;
        $GLOBALS['wp_stubs_translate_callback'] = static fn( string $text ): string => 'translated ' . $text;

        try {
            $html = $this->render_strictly( 'club/club-role-modal', $vars );
        } finally {
            if ( null === $previous_callback ) {
                unset( $GLOBALS['wp_stubs_translate_callback'] );
            } else {
                $GLOBALS['wp_stubs_translate_callback'] = $previous_callback;
            }
        }

        $this->assertStringContainsString( 'name="clubRoleId" value="12"', $html );
        $this->assertStringContainsString( 'John Doe', $html );
        $this->assertStringContainsString( 'translated Match secretary', $html );
    }

    public function test_purchase_order_modal_renders_strictly(): void {
        $invoice                 = new stdClass();
        $invoice->id             = 99;
        $invoice->purchase_order = 'PO-2026-001';

        $vars = [
            'invoice' => $invoice,
            'modal'   => 'poModal',
        ];

        $html = $this->render_strictly( 'club/purchase-order-modal', $vars );

        $this->assertStringContainsString( 'name="invoiceId" value="99"', $html );
        $this->assertStringContainsString( 'value="PO-2026-001"', $html );
    }

    public function test_team_edit_modal_renders_strictly(): void {
        $team      = (object) [ 'id' => 10, 'club_id' => 3, 'title' => 'Men\'s 1st Team' ];
        $event     = (object) [ 'id' => 5 ];
        $match_days = [
            '5' => 'Saturday',
            '6' => 'Sunday',
        ];

        $event_team = (object) [
            'captain'      => 'Jane Smith',
            'captain_id'   => 55,
            'contactno'    => '07111222333',
            'contactemail' => 'jane@example.com',
            'match_day'    => 'Saturday',
            'match_time'   => '14:00',
        ];

        $vars = [
            'team'       => $team,
            'event'      => $event,
            'modal'      => 'teamModal',
            'match_days' => $match_days,
            'event_team' => $event_team,
        ];

        $html = $this->render_strictly( 'club/team-edit-modal', $vars );

        $this->assertStringContainsString( 'name="team_id" value="10"', $html );
        $this->assertStringContainsString( 'value="Jane Smith"', $html );
        $this->assertStringContainsString( 'value="14:00"', $html );
        $this->assertStringContainsString( 'Saturday', $html );
    }

    public function test_partner_modal_renders_strictly(): void {
        $event = (object) [ 'id' => 7, 'name' => 'Men\'s Doubles' ];

        $vars = [
            'player_id'      => 101,
            'tournament_id'  => 202,
            'event'          => $event,
            'modal'          => 'partnerModal',
            'date_end'       => '2026-08-01',
            'season'         => '2026',
            'partner_name'   => 'Alice Walker',
            'partner_id'     => 102,
            'partner_btm'    => '12345678',
            'partner_gender' => 'F',
        ];

        $html = $this->render_strictly( 'event/partner-modal', $vars );

        $this->assertStringContainsString( 'name="tournamentId" value="202"', $html );
        $this->assertStringContainsString( 'name="partnerId"', $html );
        $this->assertStringContainsString( 'value="102"', $html );
        $this->assertStringContainsString( 'value="Alice Walker"', $html );
        $this->assertStringContainsString( 'Men\'s Doubles', $html );
    }

    public function test_team_matches_partial_renders_strictly(): void {
        $m1 = (object) [ 'id' => 501, 'match_title' => 'Hawks vs Eagles' ];
        $m2 = (object) [ 'id' => 502, 'match_title' => 'Hawks vs Falcons' ];

        $vars = [ 'matches' => [ $m1, $m2 ] ];

        $html = $this->render_strictly( 'event/team-matches', $vars );

        $this->assertStringContainsString( 'value="501"', $html );
        $this->assertStringContainsString( 'Hawks vs Eagles', $html );
    }

    public function test_dropdown_partial_renders_strictly(): void {
        $l1 = (object) [ 'id' => 11, 'title' => 'Division 1' ];

        $vars = [ 'leagues' => [ $l1 ] ];

        $html = $this->render_strictly( 'event/dropdown', $vars );

        $this->assertStringContainsString( 'value=11', $html );
        $this->assertStringContainsString( 'Division 1', $html );
    }

    public function test_team_players_list_renders_strictly(): void {
        $event = (object) [
            'id'          => 3,
            'num_rubbers' => 1,
            'type'        => 'MD',
        ];
        $club  = (object) [ 'id' => 4 ];
        $team  = (object) [ 'team_id' => 20, 'title' => 'First Team' ];

        $p1 = (object) [
            'registration_id' => 301,
            'display_name'    => 'Bob Brown',
            'btm'             => '998877',
            'removed_date'    => null,
        ];

        $vars = [
            'can_update'         => true,
            'teams'              => [ $team ],
            'event'              => $event,
            'club_players'       => [ 'm' => [ $p1 ], 'f' => [] ],
            'club'               => $club,
            'match_message_text' => '',
        ];

        $html = $this->render_strictly( 'event/team-players-list', $vars );

        $this->assertStringContainsString( 'name="clubId" value="4"', $html );
        $this->assertStringContainsString( 'name="eventId" value="3"', $html );
        $this->assertStringContainsString( 'Bob Brown - 998877', $html );
    }

    public function test_team_order_renders_strictly(): void {
        $club  = (object) [ 'id' => 1, 'shortcode' => 'LLTC' ];
        $event = (object) [ 'id' => 2, 'name' => 'Summer Men' ];

        $vars = [
            'clubs'  => [ $club ],
            'events' => [ $event ],
        ];

        $html = $this->render_strictly( 'team-order', $vars );

        $this->assertStringContainsString( 'value="1"', $html );
        $this->assertStringContainsString( 'LLTC', $html );
        $this->assertStringContainsString( 'Summer Men', $html );
    }

    public function test_order_of_play_renders_strictly(): void {
        $match_vm = new Order_Of_Play_Match_View_Model(
            id: 1,
            league_name: 'Championship Final',
            home_match_title: 'Player A',
            away_match_title: 'Player B',
            is_home_pending: false,
            is_away_pending: false
        );

        $oop_vm = new Order_Of_Play_View_Model(
            col_width: 6,
            is_expanded: false,
            times: [ '10:00' ],
            courts: [
                'Court 1' => [
                    '10:00' => [ $match_vm ],
                ],
            ]
        );

        $vars = [ 'order_of_play' => $oop_vm ];

        $html = $this->render_strictly( 'orderofplay', $vars );

        $this->assertStringContainsString( 'Court 1', $html );
        $this->assertStringContainsString( 'Championship Final', $html );
        $this->assertStringContainsString( 'Player A', $html );
        $this->assertStringContainsString( 'Player B', $html );
    }

    public function test_player_statistics_and_group_rows_renders_strictly(): void {
        $stats = [
            'totals' => [
                'total'     => [
                    'win'  => 10,
                    'loss' => 2,
                    'tie'  => 0,
                ],
                'breakdown' => [
                    'S' => [
                        'win'  => 6,
                        'loss' => 1,
                        'tie'  => 0,
                    ],
                    'D' => [
                        'win'  => 4,
                        'loss' => 1,
                        'tie'  => 0,
                    ],
                ],
            ],
            'seasons' => [
                '2026' => [
                    'total'     => [
                        'win'  => 5,
                        'loss' => 0,
                        'tie'  => 0,
                    ],
                    'breakdown' => [
                        'S' => [
                            'win'  => 5,
                            'loss' => 0,
                            'tie'  => 0,
                        ],
                    ],
                ],
            ],
        ];

        $vars = [ 'stats' => $stats ];

        $html = $this->render_strictly( 'player/statistics', $vars );

        $this->assertStringContainsString( 'Career', $html );
        $this->assertStringContainsString( 'Singles', $html );
        $this->assertStringContainsString( 'Doubles', $html );
        $this->assertStringContainsString( '10-2', $html );
    }

    public function test_includes_player_statistics_renders_strictly(): void {
        $player_statistics = [
            'detail' => [
                's' => [
                    'played'   => [ 'winner' => 5, 'loser' => 1, 'draw' => 0 ],
                    'sets'     => [ 'winner' => 10, 'loser' => 2 ],
                    'games'    => [ 'winner' => 60, 'loser' => 20 ],
                    'walkover' => 0,
                ],
            ],
            'total' => (object) [
                'matches_won'  => 8,
                'matches_lost' => 2,
                'matches_tie'  => 0,
                'sets_won'     => 16,
                'sets_lost'    => 4,
                'games_won'    => 90,
                'games_lost'   => 30,
                'walkover'     => 1,
            ],
        ];

        $vars = [
            'player_statistics' => $player_statistics,
            'walkover_allowed'  => true,
        ];

        $html = $this->render_strictly( 'includes/player-statistics', $vars );

        $this->assertStringContainsString( 'Summary', $html );
        $this->assertStringContainsString( 'Singles', $html );
        $this->assertStringContainsString( '8-2', $html );
        $this->assertStringContainsString( '16-4', $html );
        $this->assertStringContainsString( '90-30', $html );
    }

    public function test_form_member_account_renders_strictly(): void {
        $user = (object) [
            'firstname'     => 'Sarah',
            'surname'       => 'Connor',
            'gender'        => 'F',
            'btm'           => '11223344',
            'year_of_birth' => '1990',
            'email'         => 'sarah@example.com',
            'contactno'     => '012345678',
            'address'       => 'Tech City',
            'opt_ins'       => [ 'newsletter' ],
            'err_flds'      => [],
            'err_msgs'      => [],
        ];

        $vars = [
            'user'           => $user,
            'user_data'      => [ 'message' => 'Profile up to date' ],
            'opt_in_choices' => [ 'newsletter' => 'Monthly Newsletter' ],
        ];

        $html = $this->render_strictly( 'forms/form-member-account', $vars );

        $this->assertStringContainsString( 'value="Sarah"', $html );
        $this->assertStringContainsString( 'value="Connor"', $html );
        $this->assertStringContainsString( 'value="11223344"', $html );
        $this->assertStringContainsString( 'Profile up to date', $html );
        $this->assertStringContainsString( 'Monthly Newsletter', $html );
        $this->assertStringContainsString( 'checked', $html );
    }

}

