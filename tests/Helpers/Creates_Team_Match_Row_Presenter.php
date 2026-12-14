<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Helpers;

use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Presentation\Presenters\Team_Match_Row_Presenter;

/**
 * Builds a real Team_Match_Row_Presenter backed by a stubbed option gateway.
 */
trait Creates_Team_Match_Row_Presenter {
    protected function create_team_match_row_presenter( string $date_format = 'Y-m-d' ): Team_Match_Row_Presenter {
        $options = $this->createStub( Option_Gateway_Interface::class );
        $options->method( 'get_option' )->willReturnCallback(
            static function ( string $option, mixed $default_value = false ) use ( $date_format ) {
                return 'date_format' === $option ? $date_format : $default_value;
            }
        );

        return new Team_Match_Row_Presenter( $options );
    }
}
