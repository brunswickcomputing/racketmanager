<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters\Tournament;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\Tournament\Tournament_Entry;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Presentation\View_Models\Tournament_Header_View_Model;
use Racketmanager\Presentation\View_Models\Tournament_Payment_View_Model;
use Racketmanager\Tests\Helpers\Player_Test_Factory;

final class Tournament_Payment_Presenter_Test extends TestCase {
    public function test_present_payment_page_maps_scalar_fields_for_checkout(): void {
        $tournament = Tournament::from_object(
            (object) array(
                'id'   => 7,
                'name' => 'Autumn Closed',
            )
        );
        $player     = Player_Test_Factory::create( 9, 'Alice Player', null, 'Alice', 'Player', 'alice@example.com', 'F', array( 'contactno' => '0712345678' ) );
        $entry      = Tournament_Entry::from_object(
            (object) array(
                'id'            => 10,
                'tournament_id' => 7,
                'player_id'     => 9,
            )
        );

        $vm = ( new Tournament_Presenter() )->present_payment_page(
            tournament: $tournament,
            player: $player,
            tournament_entry: $entry,
            total_due: 25.0,
            invoice_id: 101,
            publishable_key: 'pk_test_123',
            currency: 'GBP',
            site_url: 'https://tennis.org/',
            is_complete: false,
        );

        $this->assertInstanceOf( Tournament_Payment_View_Model::class, $vm );
        $this->assertTrue( $vm->can_render );
        $this->assertTrue( $vm->payment_required );
        $this->assertTrue( $vm->has_total );
        $this->assertSame( '9', $vm->player_id );
        $this->assertSame( 'Alice Player', $vm->player_name );
        $this->assertSame( 'alice@example.com', $vm->player_email );
        $this->assertSame( '0712345678', $vm->player_phone );
        $this->assertSame( '10', $vm->entry_id );
        $this->assertSame( '7', $vm->tournament_id );
        $this->assertSame( '101', $vm->invoice_id );
        $this->assertSame( 'pk_test_123', $vm->publishable_key );
        $this->assertSame( 25.0, $vm->total_due );
        $this->assertSame( '£25.00', $vm->total_due_formatted );
        $this->assertStringContainsString( 'payment-complete', $vm->payment_complete_url );
        $this->assertSame( 'success', $vm->alert_type );
        $this->assertContains( 'You now need to pay your entry fee.', $vm->messages );
        $this->assertInstanceOf( Tournament_Header_View_Model::class, $vm->tournament_header );
    }

    public function test_present_payment_page_warns_when_the_player_has_not_entered(): void {
        $tournament = Tournament::from_object(
            (object) array(
                'id'   => 7,
                'name' => 'Autumn Closed',
            )
        );
        $player     = Player_Test_Factory::create( 9, 'Alice Player', null, 'Alice', 'Player', 'alice@example.com', 'F' );

        $vm = ( new Tournament_Presenter() )->present_payment_page(
            tournament: $tournament,
            player: $player,
            tournament_entry: null,
            total_due: null,
            invoice_id: null,
            publishable_key: null,
            currency: null,
            is_complete: false,
        );

        $this->assertFalse( $vm->payment_required );
        $this->assertSame( 'danger', $vm->alert_type );
        $this->assertContains( 'You have not yet entered the tournament.', $vm->messages );
        $this->assertSame( '', $vm->entry_id );
        $this->assertSame( '', $vm->invoice_id );
    }

    public function test_present_payment_page_falls_back_to_default_currency_when_currency_is_blank(): void {
        $tournament = Tournament::from_object( (object) array( 'id' => 7, 'name' => 'Autumn Closed' ) );
        $player     = Player_Test_Factory::create( 9, 'Alice Player', null, 'Alice', 'Player', 'alice@example.com', 'F' );

        $vm = ( new Tournament_Presenter() )->present_payment_page(
            tournament: $tournament,
            player: $player,
            tournament_entry: null,
            total_due: 25.0,
            invoice_id: null,
            publishable_key: null,
            currency: '',
        );

        $this->assertSame( '£25.00', $vm->total_due_formatted );
    }
}
