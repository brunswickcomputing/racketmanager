<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Events;

use DateTimeImmutable;
use JsonException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Club\Events\Club_Player_Registered_Event;
use Racketmanager\Domain\Competition\Events\Competition_Season_Cascaded_Event;
use Racketmanager\Domain\Events\Abstract_Domain_Event;
use Racketmanager\Domain\Events\Domain_Event_Interface;
use Racketmanager\Domain\Finance\Events\Invoice_Issued_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Finalized_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Recorded_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Scheduled_Event;
use Racketmanager\Domain\Tournament\Currency;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Accepted_Event;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Submitted_Event;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Withdrawn_Event;
use Racketmanager\Domain\Tournament\Events\Tournament_Partner_Removed_Event;
use Racketmanager\Domain\Value_Objects\Money;
use Racketmanager\Infrastructure\Events\Json_Domain_Event_Serializer;

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.WP.AlternativeFunctions.json_encode_json_encode
final readonly class Custom_Test_Event extends Abstract_Domain_Event {
    public function __construct(
        public int $id,
        public string $name,
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on );
    }
}

final readonly class Non_Registered_Event extends Abstract_Domain_Event {
    public function __construct(
        public string $test = 'val',
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on );
    }
}

final readonly class Invalid_Float_Event extends Abstract_Domain_Event {
    public function __construct(
        public float $number,
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on );
    }
}

final class Json_Domain_Event_Serializer_Test extends TestCase {

    private Json_Domain_Event_Serializer $serializer;

    protected function setUp(): void {
        parent::setUp();
        $this->serializer = new Json_Domain_Event_Serializer();
    }

    public function test_serializes_and_deserializes_tournament_partner_removed_event(): void {
        $occurred_on = new DateTimeImmutable( '2026-12-09T10:00:00+00:00' );
        $event       = new Tournament_Partner_Removed_Event(
            tournament_id: 10,
            player_id: 20,
            partner_id: 30,
            event_names: [ 'Mixed Doubles', 'Men\'s Doubles' ],
            refund_amount: 15.5,
            occurred_on: $occurred_on
        );

        $json = $this->serializer->serialize( $event );
        $this->assertJson( $json );

        $decoded = json_decode( $json, true );
        $this->assertSame( Tournament_Partner_Removed_Event::class, $decoded['event_class'] );
        $this->assertSame( 1, $decoded['event_version'] );
        $this->assertSame( '2026-12-09T10:00:00.000000+00:00', $decoded['occurred_on'] );
        $this->assertSame( 10, $decoded['payload']['tournament_id'] );
        $this->assertSame( 20, $decoded['payload']['player_id'] );
        $this->assertSame( 30, $decoded['payload']['partner_id'] );
        $this->assertSame( [ 'Mixed Doubles', 'Men\'s Doubles' ], $decoded['payload']['event_names'] );
        $this->assertSame( 15.5, $decoded['payload']['refund_amount'] );

        $reconstituted = $this->serializer->deserialize( $json );
        $this->assertInstanceOf( Tournament_Partner_Removed_Event::class, $reconstituted );
        $this->assertSame( 10, $reconstituted->tournament_id );
        $this->assertSame( 20, $reconstituted->player_id );
        $this->assertSame( 30, $reconstituted->partner_id );
        $this->assertSame( [ 'Mixed Doubles', 'Men\'s Doubles' ], $reconstituted->event_names );
        $this->assertSame( 15.5, $reconstituted->refund_amount );
        $this->assertSame( $occurred_on->getTimestamp(), $reconstituted->get_occurred_on()->getTimestamp() );
    }

    public function test_polymorphic_round_trip_for_all_registered_domain_events(): void {
        $now = new DateTimeImmutable( '2026-12-09T11:22:33+00:00' );

        $events = [
            new Club_Player_Registered_Event( 1, 2, 3, 'approved', $now ),
            new Competition_Season_Cascaded_Event( 4, '2026-Summer', $now ),
            new Fixture_Result_Finalized_Event( 5, 6, '2026-Summer', 'league', $now ),
            new Fixture_Result_Recorded_Event( 8, 9, '2026-Summer', 4.0, 2.0, 80, 90, false, [ 'set1' => '6-2' ], 80, 90, $now ),
            new Fixture_Scheduled_Event( 11, 12, 13, 14, '2026-12-15', '14:00', 'Court 1', 1, $now ),
            new Invoice_Issued_Event( 15, 1001, 16, 'club', '99.95', 'EUR', $now ),
            new Tournament_Entry_Accepted_Event( 17, 18, 19, 20, $now ),
            new Tournament_Entry_Submitted_Event( 21, 22, 23, 24, Money::from_cents( 7500, Currency::EUR ), 'EUR', $now ),
            new Tournament_Entry_Submitted_Event( 25, 26, 27, 28, null, null, $now ),
            new Tournament_Entry_Withdrawn_Event( 29, 30, 31, 'Injury', $now ),
            new Tournament_Partner_Removed_Event( 32, 33, 34, [ 'Singles' ], 0.0, [], null, $now ),
        ];

        foreach ( $events as $event ) {
            $json          = $this->serializer->serialize( $event );
            $reconstituted = $this->serializer->deserialize( $json );

            $this->assertInstanceOf( $event::class, $reconstituted );
            $this->assertEquals( $event, $reconstituted );
            $this->assertSame( $event->get_occurred_on()->getTimestamp(), $reconstituted->get_occurred_on()->getTimestamp() );
        }
    }

    public function test_all_concrete_domain_event_subclasses_are_registered_in_serializer(): void {
        $files = glob( dirname( __DIR__, 4 ) . '/src/php/Domain/**/Events/*Event.php' );
        $this->assertNotEmpty( $files );

        foreach ( $files as $file ) {
            $content = file_get_contents( $file );
            if ( preg_match( '/namespace\s+([^;]+);/', $content, $ns_matches )
                && preg_match( '/class\s+(\w+)\s+extends\s+Abstract_Domain_Event/', $content, $class_matches ) ) {
                $fqcn = $ns_matches[1] . '\\' . $class_matches[1];
                $this->assertTrue(
                    $this->serializer->is_allowed( $fqcn ),
                    sprintf( 'Domain event %s must be registered in Json_Domain_Event_Serializer.', $fqcn )
                );
            }
        }
    }

    public function test_deserialization_from_parsed_array(): void {
        $now   = new DateTimeImmutable( '2026-12-09T12:00:00+00:00' );
        $event = new Tournament_Entry_Withdrawn_Event( 1, 2, 3, 'Withdrew', $now );

        $payload = [
            'event_class'   => Tournament_Entry_Withdrawn_Event::class,
            'event_version' => 1,
            'occurred_on'   => $now->format( \DateTimeInterface::ATOM ),
            'payload'       => [
                'entry_id'      => 1,
                'tournament_id' => 2,
                'player_id'     => 3,
                'reason'        => 'Withdrew',
            ],
        ];

        $reconstituted = $this->serializer->deserialize( $payload );
        $this->assertInstanceOf( Tournament_Entry_Withdrawn_Event::class, $reconstituted );
        $this->assertSame( 'Withdrew', $reconstituted->reason );
    }

    public function test_rejection_of_non_registered_events(): void {
        $unregistered = new Non_Registered_Event();
        $json         = $this->serializer->serialize( $unregistered );

        $this->assertNull( $this->serializer->deserialize( $json ) );
    }

    public function test_custom_event_registration_and_aliases(): void {
        $serializer = new Json_Domain_Event_Serializer(
            [
                'custom_alias' => Custom_Test_Event::class,
            ]
        );

        $this->assertTrue( $serializer->is_allowed( Custom_Test_Event::class ) );
        $this->assertTrue( $serializer->is_allowed( 'custom_alias' ) );

        $event = new Custom_Test_Event( 101, 'Test Event' );
        $json  = $serializer->serialize( $event );

        $reconstituted = $serializer->deserialize( $json );
        $this->assertInstanceOf( Custom_Test_Event::class, $reconstituted );
        $this->assertSame( 101, $reconstituted->id );

        // Test deserializing via alias in payload
        $alias_payload = [
            'event_class' => 'custom_alias',
            'payload'     => [
                'id'   => 202,
                'name' => 'Via Alias',
            ],
        ];

        $reconstituted_alias = $serializer->deserialize( $alias_payload );
        $this->assertInstanceOf( Custom_Test_Event::class, $reconstituted_alias );
        $this->assertSame( 202, $reconstituted_alias->id );
        $this->assertSame( 'Via Alias', $reconstituted_alias->name );
    }

    public function test_safe_handling_of_malformed_and_invalid_payloads(): void {
        $this->assertNull( $this->serializer->deserialize( '' ) );
        $this->assertNull( $this->serializer->deserialize( 'not a json' ) );
        $this->assertNull( $this->serializer->deserialize( '{invalid json' ) );
        $this->assertNull( $this->serializer->deserialize( '[]' ) );
        $this->assertNull( $this->serializer->deserialize( '123' ) );

        // Missing event_class
        $this->assertNull( $this->serializer->deserialize( json_encode( [ 'payload' => [] ] ) ) );

        // Non-existent class
        $this->assertNull(
            $this->serializer->deserialize(
                json_encode(
                    [
                        'event_class' => 'Non_Existent_Class',
                        'payload'     => [],
                    ]
                )
            )
        );

        // Non-event class
        $this->assertNull(
            $this->serializer->deserialize(
                json_encode(
                    [
                        'event_class' => \stdClass::class,
                        'payload'     => [],
                    ]
                )
            )
        );

        // Invalid constructor arguments structure
        $this->assertNull(
            $this->serializer->deserialize(
                json_encode(
                    [
                        'event_class' => Tournament_Partner_Removed_Event::class,
                        'payload'     => 'not an array',
                    ]
                )
            )
        );
    }

    public function test_invalid_utf8_is_substituted_and_deserialized(): void {
        // Invalid UTF-8 byte sequence \xB1 should be substituted via JSON_INVALID_UTF8_SUBSTITUTE without throwing.
        $bad_utf8 = "bad\xB1utf8";
        $event    = new Tournament_Entry_Withdrawn_Event( 1, 2, 3, $bad_utf8 );

        $json = $this->serializer->serialize( $event );
        $this->assertJson( $json );

        $reconstituted = $this->serializer->deserialize( $json );
        $this->assertInstanceOf( Tournament_Entry_Withdrawn_Event::class, $reconstituted );
        $this->assertStringContainsString( 'bad', $reconstituted->reason );
    }

    public function test_inf_or_nan_throws_json_exception(): void {
        $event = new Invalid_Float_Event( INF );

        $this->expectException( JsonException::class );
        $this->serializer->serialize( $event );
    }
}
