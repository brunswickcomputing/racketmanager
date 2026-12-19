<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Admin;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Admin\DTO\Admin_Message;
use Racketmanager\Application\Competition\Competition_Error;
use Racketmanager\Application\Finance\Finance_Error;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Flash_Error_Mapper;
use Racketmanager\Presentation\Presenters\Admin_Message_Presenter;
use Racketmanager\Presentation\Presenters\Competition_Error_Presenter;
use Racketmanager\Presentation\Presenters\Finance_Error_Presenter;

final class Admin_Flash_Error_Mapper_Test extends TestCase {
    /**
     * Codes of all three chained enums.
     *
     * @return array<string, list<string>>
     */
    private function code_families(): array {
        return array(
            'finance'     => array_map( static fn( Finance_Error $error ): string => $error->value, Finance_Error::cases() ),
            'competition' => array_map( static fn( Competition_Error $error ): string => $error->value, Competition_Error::cases() ),
            'admin'       => array_map( static fn( Admin_Message $message ): string => $message->value, Admin_Message::cases() ),
        );
    }

    public function test_overlapping_codes_render_identical_english_in_every_presenter(): void {
        $families = $this->code_families();
        $presenters = array(
            'finance'     => static fn( string $code ): string => Finance_Error_Presenter::message( $code ),
            'competition' => static fn( string $code ): string => Competition_Error_Presenter::message( $code ),
            'admin'       => static fn( string $code ): string => Admin_Message_Presenter::message( $code ),
        );

        foreach ( $families as $left => $left_codes ) {
            foreach ( $families as $right => $right_codes ) {
                if ( $left >= $right ) {
                    continue;
                }
                foreach ( array_intersect( $left_codes, $right_codes ) as $code ) {
                    self::assertSame( $presenters[ $left ]( $code ), $presenters[ $right ]( $code ), $code );
                }
            }
        }
    }

    public function test_each_code_maps_to_its_own_presenter_text(): void {
        $mapper = new Admin_Flash_Error_Mapper();

        foreach ( Finance_Error::cases() as $error ) {
            self::assertSame( Finance_Error_Presenter::message( $error->value ), $mapper->message( $error->value ) );
        }
        foreach ( Competition_Error::cases() as $error ) {
            self::assertSame( Competition_Error_Presenter::message( $error->value ), $mapper->message( $error->value ) );
        }
        foreach ( Admin_Message::cases() as $message ) {
            self::assertSame( Admin_Message_Presenter::message( $message->value ), $mapper->message( $message->value ) );
        }
    }

    public function test_unknown_text_is_returned_unchanged(): void {
        self::assertSame( 'Plain English text', ( new Admin_Flash_Error_Mapper() )->message( 'Plain English text' ) );
    }
}
