<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Club\Validators;

use LogicException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Club\Validators\Club_Input_Validator;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Club\Club_Role;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Player\Ports\User_Repository_Interface;
use Racketmanager\Domain\Player\User;

final class Club_Input_Validator_Test extends TestCase {

    public function test_name_validation(): void {
        $validator = new Club_Input_Validator();
        $validator->name( 'Lawn Tennis Club' );
        $this->assertFalse( $validator->has_errors() );

        $invalid = new Club_Input_Validator();
        $invalid->name( '' );
        $this->assertTrue( $invalid->has_errors() );
        $this->assertSame( [ 'club' ], $invalid->get_error_fields() );
        $this->assertSame( 'Name must be specified', $invalid->get_first_error_message() );

        $invalid_null = new Club_Input_Validator();
        $invalid_null->name( null );
        $this->assertTrue( $invalid_null->has_errors() );

        $invalid_zero = new Club_Input_Validator();
        $invalid_zero->name( '0' );
        $this->assertTrue( $invalid_zero->has_errors() );
    }

    public function test_short_code_validation(): void {
        $validator = new Club_Input_Validator();
        $validator->short_code( 'LTC' );
        $this->assertFalse( $validator->has_errors() );

        $invalid = new Club_Input_Validator();
        $invalid->short_code( null );
        $this->assertTrue( $invalid->has_errors() );
        $this->assertSame( [ 'shortcode' ], $invalid->get_error_fields() );
        $this->assertSame( 'Shortcode must be specified', $invalid->get_first_error_message() );

        $invalid_zero = new Club_Input_Validator();
        $invalid_zero->short_code( '0' );
        $this->assertTrue( $invalid_zero->has_errors() );
    }

    public function test_type_validation(): void {
        $validator = new Club_Input_Validator();
        $validator->type( 'tennis' );
        $this->assertFalse( $validator->has_errors() );

        $invalid = new Club_Input_Validator();
        $invalid->type( '   ' );
        $this->assertTrue( $invalid->has_errors() );
        $this->assertSame( [ 'type' ], $invalid->get_error_fields() );
        $this->assertSame( 'Type must be specified', $invalid->get_first_error_message() );

        $invalid_zero = new Club_Input_Validator();
        $invalid_zero->type( '0' );
        $this->assertTrue( $invalid_zero->has_errors() );
    }

    public function test_address_validation(): void {
        $validator = new Club_Input_Validator();
        $validator->address( '10 Court Road' );
        $this->assertFalse( $validator->has_errors() );

        $invalid = new Club_Input_Validator();
        $invalid->address( null );
        $this->assertTrue( $invalid->has_errors() );
        $this->assertSame( [ 'address' ], $invalid->get_error_fields() );
        $this->assertSame( 'Address must be specified', $invalid->get_first_error_message() );

        $invalid_zero = new Club_Input_Validator();
        $invalid_zero->address( '0' );
        $this->assertTrue( $invalid_zero->has_errors() );
    }

    public function test_match_secretary_validation(): void {
        $player_repo = $this->createStub( Player_Repository_Interface::class );
        $player_repo->method( 'find' )->willReturnCallback(
            fn( int|string $id ) => 10 === $id ? $this->createStub( Player::class ) : null
        );

        $validator = new Club_Input_Validator( player_repository: $player_repo );

        // Empty ID
        $validator->match_secretary( 0 );
        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( 'Match secretary must be specified', $validator->get_first_error_message() );

        // Player not found
        $validator_not_found = new Club_Input_Validator( player_repository: $player_repo );
        $validator_not_found->match_secretary( 999, 'custom_sec' );
        $this->assertTrue( $validator_not_found->has_errors() );
        $this->assertSame( [ 'custom_sec' ], $validator_not_found->get_error_fields() );
        $this->assertSame( 'Match secretary not found', $validator_not_found->get_first_error_message() );

        // Valid player
        $validator_valid = new Club_Input_Validator( player_repository: $player_repo );
        $validator_valid->match_secretary( 10 );
        $this->assertFalse( $validator_valid->has_errors() );

        // Missing repository throws LogicException
        $no_repo = new Club_Input_Validator();
        $this->expectException( LogicException::class );
        $no_repo->match_secretary( 10 );
    }

    public function test_telephone_validation(): void {
        $validator = new Club_Input_Validator();
        $validator->telephone( '01234567890' );
        $this->assertFalse( $validator->has_errors() );

        // Default error field
        $invalid = new Club_Input_Validator();
        $invalid->telephone( null );
        $this->assertTrue( $invalid->has_errors() );
        $this->assertSame( [ 'contactno' ], $invalid->get_error_fields() );

        // Field override
        $invalid_override = new Club_Input_Validator();
        $invalid_override->telephone( '', 'matchSecretaryContactNo', true );
        $this->assertSame( [ 'matchSecretaryContactNo' ], $invalid_override->get_error_fields() );

        // Subfield suffix when override is false
        $invalid_suffix = new Club_Input_Validator();
        $invalid_suffix->telephone( '', 'home' );
        $this->assertSame( [ 'contactno-home' ], $invalid_suffix->get_error_fields() );
    }

    public function test_email_validation(): void {
        $player_repo = $this->createStub( Player_Repository_Interface::class );
        $other_player = Player::from_array( [ 'id' => 50, 'display_name' => 'Jane Doe' ] );
        $player_repo->method( 'find' )->willReturnCallback(
            fn( int|string $email, string $field = 'id' ) => 'taken@example.test' === $email ? $other_player : null
        );

        $validator = new Club_Input_Validator( player_repository: $player_repo );

        // Required and empty
        $validator->email( null, null, true, 'customEmail', true );
        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [ 'customEmail' ], $validator->get_error_fields() );
        $this->assertSame( 'Email address is required', $validator->get_first_error_message() );

        // Optional and empty
        $optional = new Club_Input_Validator( player_repository: $player_repo );
        $optional->email( '', null, false );
        $this->assertFalse( $optional->has_errors() );

        // Taken by another player
        $taken = new Club_Input_Validator( player_repository: $player_repo );
        $taken->email( 'taken@example.test', 20 );
        $this->assertTrue( $taken->has_errors() );
        $this->assertSame( 'Email address already used by Jane Doe', $taken->get_first_error_message() );

        // Taken by current player (same ID)
        $same_player = new Club_Input_Validator( player_repository: $player_repo );
        $same_player->email( 'taken@example.test', 50 );
        $this->assertFalse( $same_player->has_errors() );

        // Missing repository throws LogicException
        $no_repo = new Club_Input_Validator();
        $this->expectException( LogicException::class );
        $no_repo->email( 'test@example.test' );
    }

    public function test_club_role_validation(): void {
        $role_repo = $this->createStub( Club_Role_Repository_Interface::class );
        $role_repo->method( 'find' )->willReturnCallback(
            fn( int $id ) => 5 === $id ? $this->createStub( Club_Role::class ) : null
        );

        $validator = new Club_Input_Validator( club_role_repository: $role_repo );

        $validator->club_role( 0 );
        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [ 'userName' ], $validator->get_error_fields() );
        $this->assertSame( 'Club role not found', $validator->get_first_error_message() );

        $not_found = new Club_Input_Validator( club_role_repository: $role_repo );
        $not_found->club_role( 99 );
        $this->assertTrue( $not_found->has_errors() );

        $valid = new Club_Input_Validator( club_role_repository: $role_repo );
        $valid->club_role( 5 );
        $this->assertFalse( $valid->has_errors() );

        $no_repo = new Club_Input_Validator();
        $this->expectException( LogicException::class );
        $no_repo->club_role( 5 );
    }

    public function test_user_validation(): void {
        $user_repo = $this->createStub( User_Repository_Interface::class );
        $user_repo->method( 'find_by_id' )->willReturnCallback(
            fn( int $id ) => 7 === $id ? $this->createStub( User::class ) : null
        );

        $validator = new Club_Input_Validator( user_repository: $user_repo );

        $validator->user( null, 'user_field' );
        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [ 'user_field' ], $validator->get_error_fields() );
        $this->assertSame( 'User must be specified', $validator->get_first_error_message() );

        $not_found = new Club_Input_Validator( user_repository: $user_repo );
        $not_found->user( 99 );
        $this->assertTrue( $not_found->has_errors() );
        $this->assertSame( 'User not found', $not_found->get_first_error_message() );

        $valid = new Club_Input_Validator( user_repository: $user_repo );
        $valid->user( 7 );
        $this->assertFalse( $valid->has_errors() );

        $no_repo = new Club_Input_Validator();
        $this->expectException( LogicException::class );
        $no_repo->user( 7 );
    }

    public function test_club_validation(): void {
        $club_repo = $this->createStub( Club_Repository_Interface::class );
        $club_repo->method( 'find_by_id' )->willReturnCallback(
            fn( string $id ) => '12' === $id ? $this->createStub( Club::class ) : null
        );

        $validator = new Club_Input_Validator( club_repository: $club_repo );

        $validator->club( null, 'club_id' );
        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [ 'club_id' ], $validator->get_error_fields() );
        $this->assertSame( 'Club not found', $validator->get_first_error_message() );

        $not_found = new Club_Input_Validator( club_repository: $club_repo );
        $not_found->club( '99' );
        $this->assertTrue( $not_found->has_errors() );

        $valid = new Club_Input_Validator( club_repository: $club_repo );
        $valid->club( '12' );
        $this->assertFalse( $valid->has_errors() );

        $no_repo = new Club_Input_Validator();
        $this->expectException( LogicException::class );
        $no_repo->club( '12' );
    }

    public function test_get_details_structure_and_status(): void {
        $clean = new Club_Input_Validator();
        $this->assertFalse( $clean->has_errors() );
        $this->assertSame( 400, $clean->get_status() );
        $this->assertNull( $clean->get_details()->status );

        $validator = new Club_Input_Validator();
        $validator->name( '' );
        $validator->short_code( '' );

        $this->assertSame( 400, $validator->get_status() );
        $this->assertCount( 2, $validator->get_error_messages() );
        $this->assertSame( [ 'club', 'shortcode' ], $validator->get_error_fields() );

        $details = $validator->get_details();
        $this->assertTrue( $details->error );
        $this->assertSame( [ 'club', 'shortcode' ], $details->err_flds );
        $this->assertSame( [ 'Name must be specified', 'Shortcode must be specified' ], $details->err_msgs );
        $this->assertSame( 400, $details->status );
    }
}
