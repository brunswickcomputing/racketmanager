<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Enums;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\Club_Role_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Standing_Status_Lookup;
use Racketmanager\Domain\Enums\Club_Role;

require_once dirname( __DIR__, 3 ) . '/wp-stubs.php';

final class Club_Role_Enum_Test extends TestCase {

    public function test_role_object_returns_the_description_and_limit_for_every_case(): void {
        $expected = [
            Club_Role::MATCH_SECRETARY->value => [ 'Match secretary', 1 ],
            Club_Role::COACH->value           => [ 'Coach', null ],
            Club_Role::TREASURER->value       => [ 'Treasurer', 1 ],
        ];

        foreach ( Club_Role::cases() as $role ) {
            $role_object = $role->role_object();

            $this->assertIsObject( $role_object );
            $this->assertSame( $expected[ $role->value ][0], $role_object->desc );
            $this->assertSame( $expected[ $role->value ][1], $role_object->limit );
        }
    }

    public function test_ref_from_description_maps_known_descriptions_and_uses_legacy_fallback(): void {
        $expected = [
            'Match secretary' => Club_Role::MATCH_SECRETARY->value,
            'Coach'           => Club_Role::COACH->value,
            'Treasurer'       => Club_Role::TREASURER->value,
            'Unknown role'    => Club_Role::TREASURER->value,
            ''                => Club_Role::TREASURER->value,
        ];

        foreach ( $expected as $description => $role_id ) {
            $this->assertSame( $role_id, Club_Role::ref_from_description( $description ) );
        }
    }

    public function test_role_id_does_not_depend_on_translated_display_label(): void {
        $previous_callback = $GLOBALS['wp_stubs_translate_callback'] ?? null;
        $GLOBALS['wp_stubs_translate_callback'] = static fn( string $text ): string => 'translated ' . $text;

        try {
            foreach ( Club_Role::cases() as $role ) {
                $this->assertSame( $role, Club_Role::tryFrom( $role->value ) );
                $this->assertSame( 'translated ' . $role->role_object()->desc, Club_Role_Lookup::role( (string) $role->value )->desc );
            }
        } finally {
            if ( null === $previous_callback ) {
                unset( $GLOBALS['wp_stubs_translate_callback'] );
            } else {
                $GLOBALS['wp_stubs_translate_callback'] = $previous_callback;
            }
        }
    }

    public function test_application_role_and_status_lookups_keep_translation_callbacks_at_the_boundary(): void {
        $previous_callback = $GLOBALS['wp_stubs_translate_callback'] ?? null;
        $GLOBALS['wp_stubs_translate_callback'] = static fn( string $text ): string => 'translated ' . $text;

        try {
            $this->assertSame( 'translated Match secretary', Club_Role_Lookup::role( '1' )->desc );
            $this->assertSame( 'translated Move up', Standing_Status_Lookup::label( '+' ) );
        } finally {
            if ( null === $previous_callback ) {
                unset( $GLOBALS['wp_stubs_translate_callback'] );
            } else {
                $GLOBALS['wp_stubs_translate_callback'] = $previous_callback;
            }
        }
    }
}
