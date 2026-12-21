<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Templates;

use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\View_Models\Contact_Page_View_Model;

require_once __DIR__ . '/../../wp-stubs.php';

final class Admin_Contact_Template_Test extends TestCase {
    private function render( Contact_Page_View_Model $vm ): string {
        ob_start();
        try {
            include dirname( __DIR__, 3 ) . '/templates/admin/includes/contact.php';
        } finally {
            $output = (string) ob_get_clean();
        }
        return $output;
    }

    private function competition(): object {
        return new class() {
            public int $id         = 12;
            public string $name    = 'Summer Cup';
            public string $entry_type = 'team';

            public function get_type(): string {
                return 'cup';
            }
        };
    }

    public function test_tournament_contact_shows_pending_button_and_breadcrumbs(): void {
        $tournament = (object) [ 'id' => 27, 'name' => 'Spring Open' ];
        $output     = $this->render(
            new Contact_Page_View_Model( tournament: $tournament, object_name: 'tournament', object_id: 27, season: '2026', email_message: '<p>Hi</p>' )
        );

        self::assertStringContainsString( 'name="contactTeamPending"', $output );
        self::assertStringContainsString( 'name="contactTeamActive"', $output );
        self::assertStringContainsString( 'name="contactTeam"', $output );
        self::assertStringContainsString( 'Spring Open</a>', $output );
        self::assertMatchesRegularExpression( '/<a href="[^"\s]+racketmanager-tournaments[^"]*">Tournaments<\/a>/', $output );
        self::assertMatchesRegularExpression( '/<a href="[^"\s]+tournament=27[^"]*">Spring Open<\/a>/', $output );
    }

    public function test_competition_contact_omits_pending_button_and_keeps_breadcrumbs(): void {
        $output = $this->render(
            new Contact_Page_View_Model( competition: $this->competition(), object_name: 'competition_id', object_id: 12, season: '2026', email_message: '<p>Hi</p>' )
        );

        self::assertStringNotContainsString( 'contactTeamPending', $output );
        self::assertStringNotContainsString( 'contactTeamActive', $output );
        self::assertStringContainsString( 'name="contactTeam"', $output );
        self::assertMatchesRegularExpression( '/<a href="[^"\s]+competition_id=12[^"]*">2026<\/a>/', $output );
        self::assertMatchesRegularExpression( '/<a href="[^"\s]+">Cups<\/a>/', $output );
    }
}
