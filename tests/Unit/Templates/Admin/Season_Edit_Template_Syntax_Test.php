<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Templates\Admin;

use PHPUnit\Framework\TestCase;

final class Season_Edit_Template_Syntax_Test extends TestCase {

    public function test_season_edit_template_has_no_malformed_closing_tags(): void {
        $template_path = dirname( __DIR__, 4 ) . '/templates/admin/includes/season-edit.php';
        $this->assertFileExists( $template_path );

        $content = file_get_contents( $template_path );
        $this->assertIsString( $content );

        // Ensure there are no stray anonymous closing tags '</>'
        $this->assertDoesNotMatchRegularExpression( '#</>#', $content, 'season-edit.php contains malformed tag </>' );

        // Ensure constitution and settings fieldsets are properly closed
        $this->assertStringContainsString( '</fieldset>', $content );
    }

    public function test_season_edit_template_contains_match_days_and_end_date_action_attributes(): void {
        $template_path = dirname( __DIR__, 4 ) . '/templates/admin/includes/season-edit.php';
        $content       = (string) file_get_contents( $template_path );

        $this->assertStringContainsString( 'data-action="set-num-match-days"', $content );
        $this->assertStringContainsString( 'data-action="set-end-date"', $content );
    }
}
