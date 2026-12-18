<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Templates;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Presentation\View_Models\Tournament_Date_View_Model;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

require_once __DIR__ . '/../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Tournament_Email_Template_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
    }

    protected function tearDown(): void {
        $this->disable_escaping_stubs();
        $this->restore_globals();
        parent::tearDown();
    }

    private function enable_escaping_stubs(): void {
        $GLOBALS['wp_stubs_esc_html_callback'] = static fn( $text ) => htmlspecialchars( (string) $text, ENT_NOQUOTES );
        $GLOBALS['wp_stubs_esc_url_callback']  = static fn( $url ) => str_replace( '&', '&#038;', (string) $url );
    }

    private function disable_escaping_stubs(): void {
        unset( $GLOBALS['wp_stubs_esc_html_callback'], $GLOBALS['wp_stubs_esc_url_callback'] );
    }

    public function test_renders_tournament_entry_open_template_with_tournament_dates(): void {
        $tournament = Tournament::from_object(
            (object) [
                'id'   => 1,
                'name' => 'Spring Open',
            ]
        );

        $tournament_dates = new Tournament_Date_View_Model(
            date_display: '2026-08-30',
            date_closing_display: '2026-08-01',
            date_withdrawal_display: '2026-08-05',
            date_open_display: '2026-07-01',
            date_start_display: '2026-08-20'
        );

        $addressee      = 'Jane Doe';
        $type           = 'open';
        $days_remaining = null;
        $from_email     = 'admin@test.local';
        $action_url     = 'https://example.com/entry';
        $organisation   = 'Test Club';
        $account_link   = '<a href="https://example.com/account">link</a>';

        $salutation = __DIR__ . '/../../../templates/email/components/salutation.php';
        $paragraph  = __DIR__ . '/../../../templates/email/components/paragraph.php';
        $contact    = __DIR__ . '/../../../templates/email/components/contact.php';
        $closing    = __DIR__ . '/../../../templates/email/components/closing.php';

        // Producers pass a flat vars array; the renderer exposes it as $vm (Template_Scope::resolve_vm).
        $vm = (object) get_defined_vars();
        ob_start();
        require __DIR__ . '/../../../templates/email/tournament-entry-open.php';
        $html = ob_get_clean();

        $this->assertStringContainsString( 'Spring Open', $html );
        $this->assertStringContainsString( '2026-08-01', $html );
        $this->assertStringContainsString( '2026-08-20', $html );
        $this->assertStringContainsString( '2026-08-30', $html );
    }

    public function test_renders_tournament_withdrawal_template_with_tournament_dates(): void {
        $tournament = Tournament::from_object(
            (object) [
                'id'   => 1,
                'name' => 'Autumn Open',
            ]
        );
        $tournament->set_is_open( true );

        $player = Player::from_array(
            [
                'ID'           => 10,
                'display_name' => 'John Smith',
                'first_name'   => 'John',
                'last_name'    => 'Smith',
            ]
        );

        $tournament_dates = new Tournament_Date_View_Model(
            date_display: '2026-10-30',
            date_closing_display: '2026-10-01',
            date_withdrawal_display: '2026-10-05',
            date_open_display: '2026-09-01',
            date_start_display: '2026-10-20'
        );

        $tournament_name = 'Autumn Open';
        $tournament_link = '<a href="https://example.com/autumn">Autumn Open</a>';
        $contact_email   = 'admin@test.local';
        $action_url      = 'https://example.com/entry';

        $salutation = __DIR__ . '/../../../templates/email/components/salutation.php';
        $paragraph  = __DIR__ . '/../../../templates/email/components/paragraph.php';
        $contact    = __DIR__ . '/../../../templates/email/components/contact.php';
        $closing    = __DIR__ . '/../../../templates/email/components/closing.php';
        $title      = __DIR__ . '/../../../templates/email/components/title.php';

        // Producers pass a flat vars array; the renderer exposes it as $vm (Template_Scope::resolve_vm).
        $vm = (object) get_defined_vars();
        ob_start();
        require __DIR__ . '/../../../templates/email/tournament-withdrawal.php';
        $html = ob_get_clean();

        $this->assertStringContainsString( 'Withdrawal confirmation', $html );
        $this->assertStringContainsString( 'Autumn Open', $html );
        $this->assertStringContainsString( '2026-10-01', $html );
    }

    public function test_renders_tournament_partner_removed_template(): void {
        $tournament = Tournament::from_object(
            (object) [
                'id'   => 1,
                'name' => 'Summer Championship',
            ]
        );
        $tournament->set_is_open( true );

        $tournament_dates = new Tournament_Date_View_Model(
            date_display: '2026-08-30',
            date_closing_display: '2026-08-01',
            date_withdrawal_display: '2026-08-05',
            date_open_display: '2026-07-01',
            date_start_display: '2026-08-20'
        );

        $tournament_name = 'Summer <Champs> & Co';
        $tournament_url  = 'https://example.com/summer?a=1&b=2';
        $partner_name     = 'Alice Brown';
        $player_name      = 'Bob Green';
        $event_names      = [ 'Men\'s Doubles', 'Mixed Doubles' ];
        $refund_amount    = 25.0;
        $remaining_events = [ 'Men\'s Singles' ];
        $contact_email    = 'secretary@test.local';
        $action_url       = 'https://example.com/entry-form';

        $salutation = __DIR__ . '/../../../templates/email/components/salutation.php';
        $paragraph  = __DIR__ . '/../../../templates/email/components/paragraph.php';
        $contact    = __DIR__ . '/../../../templates/email/components/contact.php';
        $closing    = __DIR__ . '/../../../templates/email/components/closing.php';
        $title      = __DIR__ . '/../../../templates/email/components/title.php';

        // Producers pass a flat vars array; the renderer exposes it as $vm (Template_Scope::resolve_vm).
        $vm = (object) get_defined_vars();
        $this->enable_escaping_stubs();
        ob_start();
        require __DIR__ . '/../../../templates/email/tournament-partner-removed.php';
        $html = ob_get_clean();

        $this->assertStringContainsString( 'Partner update', $html );
        $this->assertStringContainsString( 'Alice Brown', $html );
        $this->assertStringContainsString( 'Bob Green', $html );
        $this->assertStringContainsString( '<a href="https://example.com/summer?a=1&#038;b=2" style="text-decoration: none; color: #006800;">Summer &lt;Champs&gt; &amp; Co</a>', $html );
        $this->assertStringNotContainsString( 'a=1&b=2', $html );
        $this->assertStringContainsString( 'Men\'s Doubles, Mixed Doubles', $html );
        $this->assertStringContainsString( 'You are still entered in: Men\'s Singles', $html );
        $this->assertStringContainsString( '2026-08-01', $html );
    }

    public function test_renders_tournament_payment_receipt_template(): void {
        $player = Player::from_array(
            [
                'ID'           => 12,
                'display_name' => 'Charlie Davis',
                'first_name'   => 'Charlie',
                'last_name'    => 'Davis',
            ]
        );

        $invoice = (object) [
            'id'                => 105,
            'payment_reference' => 'pi_test12345',
            'date'              => '2026-07-15',
            'amount'            => 40.0,
        ];

        $tournament_name = 'Club <Champs> & Co';
        $tournament_url  = 'https://example.com/tourn?x=1&y=2';
        $contact_email   = 'treasurer@test.local';
        $action_url      = 'https://example.com/invoice/105/';

        $salutation = __DIR__ . '/../../../templates/email/components/salutation.php';
        $paragraph  = __DIR__ . '/../../../templates/email/components/paragraph.php';
        $contact    = __DIR__ . '/../../../templates/email/components/contact.php';
        $closing    = __DIR__ . '/../../../templates/email/components/closing.php';
        $title      = __DIR__ . '/../../../templates/email/components/title.php';
        $hr         = __DIR__ . '/../../../templates/email/components/hr.php';

        // Producers pass a flat vars array; the renderer exposes it as $vm (Template_Scope::resolve_vm).
        $vm = (object) get_defined_vars();
        $this->enable_escaping_stubs();
        ob_start();
        require __DIR__ . '/../../../templates/email/tournament-payment-receipt.php';
        $html = ob_get_clean();

        $this->assertStringContainsString( '<a href="https://example.com/tourn?x=1&#038;y=2" style="text-decoration: none; color: #006800;">Club &lt;Champs&gt; &amp; Co</a>', $html );
        $this->assertStringContainsString( 'Payment Receipt', $html );
        $this->assertStringContainsString( 'Charlie Davis', $html );
        $this->assertStringContainsString( '105', $html );
        $this->assertStringContainsString( 'pi_test12345', $html );
        $this->assertStringContainsString( '2026-07-15', $html );
        $this->assertStringContainsString( 'Paid', $html );
    }

    public function test_renders_tournament_entry_pending_template(): void {
        $player = Player::from_array(
            [
                'ID'           => 15,
                'display_name' => 'Dana White',
            ]
        );

        $tournament_name = 'Spring <Open> & Co';
        $tournament_url  = 'https://example.com/spring?a=1&b=2';
        $partner_name    = 'Evan Black';
        $contact_email   = 'organiser@test.local';
        $action_url      = 'https://example.com/spring';

        $salutation = __DIR__ . '/../../../templates/email/components/salutation.php';
        $paragraph  = __DIR__ . '/../../../templates/email/components/paragraph.php';
        $contact    = __DIR__ . '/../../../templates/email/components/contact.php';
        $closing    = __DIR__ . '/../../../templates/email/components/closing.php';
        $title      = __DIR__ . '/../../../templates/email/components/title.php';
        $hr         = __DIR__ . '/../../../templates/email/components/hr.php';

        // Producers pass a flat vars array; the renderer exposes it as $vm (Template_Scope::resolve_vm).
        $vm = (object) get_defined_vars();
        $this->enable_escaping_stubs();
        ob_start();
        require __DIR__ . '/../../../templates/email/tournament-entry-pending.php';
        $html = ob_get_clean();

        $this->assertStringContainsString( '<a href="https://example.com/spring?a=1&#038;b=2" style="text-decoration: none; color: #006800;">Spring &lt;Open&gt; &amp; Co</a>', $html );
        $this->assertStringContainsString( 'Entry Confirmation Pending', $html );
        $this->assertStringContainsString( 'Evan Black', $html );
    }

    public function test_renders_tournament_entry_unpaid_template(): void {
        $player = Player::from_array(
            [
                'ID'           => 20,
                'display_name' => 'Frank Miller',
            ]
        );

        $tournament_name = 'Winter <Open> & Co';
        $tournament_url  = 'https://example.com/winter?a=1&b=2';
        $contact_email   = 'treasurer@test.local';
        $action_url      = 'https://example.com/winter/pay';

        $salutation = __DIR__ . '/../../../templates/email/components/salutation.php';
        $paragraph  = __DIR__ . '/../../../templates/email/components/paragraph.php';
        $contact    = __DIR__ . '/../../../templates/email/components/contact.php';
        $closing    = __DIR__ . '/../../../templates/email/components/closing.php';
        $title      = __DIR__ . '/../../../templates/email/components/title.php';
        $hr         = __DIR__ . '/../../../templates/email/components/hr.php';

        // Producers pass a flat vars array; the renderer exposes it as $vm (Template_Scope::resolve_vm).
        $vm = (object) get_defined_vars();
        $this->enable_escaping_stubs();
        ob_start();
        require __DIR__ . '/../../../templates/email/tournament-entry-unpaid.php';
        $html = ob_get_clean();

        $this->assertStringContainsString( '<a href="https://example.com/winter?a=1&#038;b=2" style="text-decoration: none; color: #006800;">Winter &lt;Open&gt; &amp; Co</a>', $html );
        $this->assertStringContainsString( 'Tournament Entry Payment Required', $html );
        $this->assertStringContainsString( 'Frank Miller', $html );
        $this->assertStringContainsString( 'Complete payment', $html );
    }
}
