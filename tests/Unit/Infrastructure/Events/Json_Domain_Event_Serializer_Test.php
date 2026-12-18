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
use Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Date_Changed_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Approval_Chased_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Chased_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Teams_Determined_Event;
use Racketmanager\Domain\Fixture\Events\Team_Withdrawn_From_Fixture_Event;
use Racketmanager\Infrastructure\Events\Domain_Event_Deserialization_Exception;
use Racketmanager\Infrastructure\Events\Json_Domain_Event_Serializer;

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.WP.AlternativeFunctions.json_encode_json_encode
final readonly class Custom_Test_Event extends Abstract_Domain_Event {
    public function __construct(
        public int $id,
        public string $name,
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on ?? new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
    }
}

final readonly class Non_Registered_Event extends Abstract_Domain_Event {
    public function __construct(
        public string $test = 'val',
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on ?? new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
    }
}

final readonly class Invalid_Float_Event extends Abstract_Domain_Event {
    public function __construct(
        public float $number,
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on ?? new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
    }
}

final readonly class Float_Round_Trip_Event extends Abstract_Domain_Event {
    public function __construct(
        public float $whole_number,
        public float $negative_zero,
        public array $nested_values,
        public int|float $union_number,
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on ?? new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
    }
}

enum Casting_Pure_Enum {
    case Alpha;
    case Beta;
}

enum Casting_Int_Enum: int {
    case One = 1;
    case Two = 2;
}

final readonly class Casting_Test_Event extends Abstract_Domain_Event {
    public function __construct(
        public \DateTime $mutable,
        public \DateTimeInterface $any_date,
        public Casting_Pure_Enum $pure,
        public Casting_Int_Enum $backed,
        public int|string $id_or_code,
        public string|int $code_or_id,
        public ?Money $fee,
        public array $raw,
        public bool $flag,
        public float $amount,
        public ?int $optional = null,
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on ?? new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
    }
}

final readonly class Ambiguous_Union_Event extends Abstract_Domain_Event {
    public function __construct(
        public DateTimeImmutable|string $when,
        public Money|array $price,
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on ?? new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
    }
}

abstract class Property_Filter_Base implements Domain_Event_Interface {
    private string $parent_secret = 'hidden';

    public function get_event_name(): string {
        return static::class . $this->parent_secret;
    }
}

final class Property_Filter_Event extends Property_Filter_Base {
    public static string $registry = 'static';
    public ?string $late;
    private DateTimeImmutable $occurred_on;

    public function __construct(
        public int $id,
        bool $initialise = false,
        ?DateTimeImmutable $occurred_on = null,
    ) {
        $this->occurred_on = $occurred_on ?? new DateTimeImmutable();
        if ( $initialise ) {
            $this->late = 'set';
        }
    }

    public function get_occurred_on(): DateTimeImmutable {
        return $this->occurred_on;
    }
}

final readonly class Throwing_Constructor_Event extends Abstract_Domain_Event {
    public function __construct(
        public int $id,
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on ?? new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        if ( $id < 0 ) {
            throw new \InvalidArgumentException( 'id must not be negative' );
        }
    }
}

final class Json_Domain_Event_Serializer_Test extends TestCase {

    private Json_Domain_Event_Serializer $serializer;

    /** @var string[] */
    private array $logged = [];

    protected function setUp(): void {
        parent::setUp();
        $this->logged     = [];
        $logger           = function ( string $message ): void {
            $this->logged[] = $message;
        };
        $this->serializer = new Json_Domain_Event_Serializer( [], $logger );
    }

    public function test_serializes_and_deserializes_tournament_partner_removed_event(): void {
        $occurred_on = new DateTimeImmutable( '2026-12-09T10:00:00+00:00' );
        $event       = new Tournament_Partner_Removed_Event(
            tournament_id: 10,
            player_id: 20,
            partner_id: 30,
            event_names: [ 'Mixed Doubles', 'Men\'s Doubles' ],
            refund_amount: 15.5,
            remaining_events: [],
            entry_id: null,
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
            new Fixture_Result_Finalized_Event( 5, 6, '2026-Summer', 'league', false, null, $now ),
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
        $event    = new Tournament_Entry_Withdrawn_Event( 1, 2, 3, $bad_utf8, new \DateTimeImmutable( '2026-01-15 10:00:00' ) );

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

    private function casting_event(): Casting_Test_Event {
        return new Casting_Test_Event(
            mutable: new \DateTime( '2026-12-09 10:00:00.123456', new \DateTimeZone( '+02:00' ) ),
            any_date: new DateTimeImmutable( '2026-12-09 11:00:00.654321+00:00' ),
            pure: Casting_Pure_Enum::Beta,
            backed: Casting_Int_Enum::Two,
            id_or_code: '42',
            code_or_id: 7,
            fee: Money::from_cents( 1550, Currency::GBP ),
            raw: [ 'cents' => 5, 'note' => 'not money' ],
            flag: false,
            amount: 3.0,
            optional: null,
            occurred_on: new DateTimeImmutable( '2026-12-09 12:00:00.000001+00:00' ),
        );
    }

    public function test_round_trip_preserves_all_supported_types(): void {
        $event = $this->casting_event();
        $this->serializer->register_event_type( Casting_Test_Event::class );

        $copy = $this->serializer->deserialize( $this->serializer->serialize( $event ) );

        $this->assertInstanceOf( Casting_Test_Event::class, $copy );
        $this->assertInstanceOf( \DateTime::class, $copy->mutable );
        $this->assertSame( $event->mutable->format( 'Y-m-d\TH:i:s.uP' ), $copy->mutable->format( 'Y-m-d\TH:i:s.uP' ) );
        $this->assertSame( $event->any_date->format( 'Y-m-d\TH:i:s.uP' ), $copy->any_date->format( 'Y-m-d\TH:i:s.uP' ) );
        $this->assertSame( Casting_Pure_Enum::Beta, $copy->pure );
        $this->assertSame( Casting_Int_Enum::Two, $copy->backed );
        $this->assertSame( '42', $copy->id_or_code );
        $this->assertSame( 7, $copy->code_or_id );
        $this->assertTrue( $event->fee->equals( $copy->fee ) );
        $this->assertSame( $event->raw, $copy->raw );
        $this->assertFalse( $copy->flag );
        $this->assertSame( 3.0, $copy->amount );
        $this->assertNull( $copy->optional );
        $this->assertSame( '2026-12-09T12:00:00.000001+00:00', $copy->get_occurred_on()->format( 'Y-m-d\TH:i:s.uP' ) );
    }

    public function test_strict_conversions_and_invalid_values(): void {
        $this->serializer->register_event_type( Casting_Test_Event::class );
        $base = json_decode( $this->serializer->serialize( $this->casting_event() ), true );

        $converted                       = $base;
        $converted['payload']['flag']    = 'true';
        $converted['payload']['amount']  = '2.5';
        $converted['payload']['optional'] = 5.0;
        $copy                            = $this->serializer->deserialize( $converted );
        $this->assertInstanceOf( Casting_Test_Event::class, $copy );
        $this->assertTrue( $copy->flag );
        $this->assertSame( 2.5, $copy->amount );
        $this->assertSame( 5, $copy->optional );

        foreach ( [ [ 'flag', 'yes' ], [ 'optional', 5.5 ], [ 'optional', '12abc' ], [ 'pure', 'Gamma' ], [ 'backed', 9 ], [ 'mutable', 'not a date' ] ] as [ $key, $bad ] ) {
            $invalid                    = $base;
            $invalid['payload'][ $key ] = $bad;
            $this->assertNull( $this->serializer->deserialize( $invalid ), $key );
        }
    }

    public function test_rejects_lossy_numeric_money_and_date_values(): void {
        $this->serializer->register_event_type( Casting_Test_Event::class );
        $base  = json_decode( $this->serializer->serialize( $this->casting_event() ), true );
        $cases = [
            [ 'optional', '99999999999999999999' ],
            [ 'optional', 9.2233720368547758E+18 ],
            [ 'optional', 1e20 ],
            [ 'amount', 9007199254740993 ],
            [ 'code_or_id', 0.30000000000000004 ],
            [ 'fee', [ 'cents' => '12abc', 'currency' => 'GBP' ] ],
            [ 'fee', [ 'cents' => 15.99, 'currency' => 'GBP' ] ],
            [ 'mutable', '' ],
            [ 'mutable', 'now' ],
            [ 'mutable', 'tomorrow' ],
            [ 'mutable', '2026-02-30T10:00:00.000000+00:00' ],
            [ 'mutable', '2026-02-28T10:00:00+00:00[Not/AZone]' ],
        ];
        foreach ( $cases as [ $key, $bad ] ) {
            $invalid                    = $base;
            $invalid['payload'][ $key ] = $bad;
            $this->assertNull( $this->serializer->deserialize( $invalid ), $key . ' ' . json_encode( $bad ) );
        }
        foreach ( [ '', 'now', '2026-02-30T10:00:00+00:00' ] as $bad ) {
            $invalid                = $base;
            $invalid['occurred_on'] = $bad;
            $this->assertNull( $this->serializer->deserialize( $invalid ), 'occurred_on ' . $bad );
        }
    }

    public function test_accepts_legacy_atom_and_exact_values(): void {
        $this->serializer->register_event_type( Casting_Test_Event::class );
        $legacy                        = json_decode( $this->serializer->serialize( $this->casting_event() ), true );
        $legacy['occurred_on']         = '2026-12-09T10:47:00+00:00';
        $legacy['payload']['mutable']  = '2026-12-09T10:00:00+02:00';
        $legacy['payload']['optional'] = '-9223372036854775808';
        $legacy['payload']['fee']      = [ 'cents' => 1550.0, 'currency' => 'GBP' ];
        $copy                          = $this->serializer->deserialize( $legacy );
        $this->assertInstanceOf( Casting_Test_Event::class, $copy );
        $this->assertSame( '2026-12-09T10:00:00.000000+02:00', $copy->mutable->format( 'Y-m-d\TH:i:s.uP' ) );
        $this->assertSame( '2026-12-09T10:47:00.000000+00:00', $copy->get_occurred_on()->format( 'Y-m-d\TH:i:s.uP' ) );
        $this->assertSame( PHP_INT_MIN, $copy->optional );
        $this->assertSame( 1550, $copy->fee->get_cents() );
    }

    public function test_named_timezone_survives_round_trip(): void {
        $this->serializer->register_event_type( Casting_Test_Event::class );
        $zone  = new \DateTimeZone( 'Europe/London' );
        $event = new Casting_Test_Event(
            mutable: new \DateTime( '2026-07-01 10:00:00.5', $zone ),
            any_date: new DateTimeImmutable( '2026-07-01 10:00:00', $zone ),
            pure: Casting_Pure_Enum::Alpha,
            backed: Casting_Int_Enum::One,
            id_or_code: 1,
            code_or_id: 'a',
            fee: null,
            raw: [],
            flag: true,
            amount: 1.5,
            occurred_on: new DateTimeImmutable( '2026-07-01 09:00:00', $zone ),
        );
        $json = $this->serializer->serialize( $event );
        $this->assertStringContainsString( '+01:00[Europe/London]', $json );

        $copy = $this->serializer->deserialize( $json );
        $this->assertInstanceOf( Casting_Test_Event::class, $copy );
        $this->assertSame( 'Europe/London', $copy->mutable->getTimezone()->getName() );
        $this->assertSame( 'Europe/London', $copy->any_date->getTimezone()->getName() );
        $this->assertSame( 'Europe/London', $copy->get_occurred_on()->getTimezone()->getName() );
        $this->assertSame(
            $event->any_date->modify( '+6 months' )->format( 'Y-m-d\TH:i:s.uP' ),
            $copy->any_date->modify( '+6 months' )->format( 'Y-m-d\TH:i:s.uP' )
        );
        $this->assertSame( '2026-07-01T10:00:00.500000+01:00', $copy->mutable->format( 'Y-m-d\TH:i:s.uP' ) );
    }

    public function test_ambiguous_union_objects_round_trip_via_payload_types(): void {
        $this->serializer->register_event_type( Ambiguous_Union_Event::class );
        $event = new Ambiguous_Union_Event( new DateTimeImmutable( '2026-12-09 10:00:00+00:00' ), Money::from_cents( 100, Currency::GBP ) );

        $json     = $this->serializer->serialize( $event );
        $envelope = json_decode( $json, true );
        $this->assertSame( [ 'when' => DateTimeImmutable::class, 'price' => Money::class ], $envelope['payload_types'] );
        $this->assertSame( '2026-12-09T10:00:00.000000+00:00', $envelope['payload']['when'] );

        $copy = $this->serializer->deserialize( $json );
        $this->assertInstanceOf( Ambiguous_Union_Event::class, $copy );
        $this->assertInstanceOf( DateTimeImmutable::class, $copy->when );
        $this->assertSame( '2026-12-09T10:00:00.000000+00:00', $copy->when->format( 'Y-m-d\TH:i:s.uP' ) );
        $this->assertInstanceOf( Money::class, $copy->price );
        $this->assertSame( 100, $copy->price->get_cents() );

        $scalar = new Ambiguous_Union_Event( 'text', [ 'cents' => 5 ] );
        $plain  = json_decode( $this->serializer->serialize( $scalar ), true );
        $this->assertArrayNotHasKey( 'payload_types', $plain );
        $this->assertSame( 'text', $this->serializer->deserialize( $plain )->when );

        foreach ( [ \stdClass::class, \DateTime::class, 'No\\Such\\Class', 42, Currency::class ] as $bad_tag ) {
            $invalid                           = $envelope;
            $invalid['payload_types']['price'] = $bad_tag;
            $this->assertNull( $this->serializer->deserialize( $invalid ), json_encode( $bad_tag ) );
        }
        $invalid                  = $envelope;
        $invalid['payload_types'] = 'x';
        $this->assertNull( $this->serializer->deserialize( $invalid ) );
        $invalid                    = $envelope;
        $invalid['payload']['when'] = 'not a date';
        $this->assertNull( $this->serializer->deserialize( $invalid ) );
    }

    public function test_legacy_untagged_union_envelope_uses_inference(): void {
        $this->serializer->register_event_type( Ambiguous_Union_Event::class );
        $event    = new Ambiguous_Union_Event( new DateTimeImmutable( '2026-12-09 10:00:00+00:00' ), Money::from_cents( 100, Currency::GBP ) );
        $envelope = json_decode( $this->serializer->serialize( $event ), true );
        unset( $envelope['payload_types'] );

        $copy = $this->serializer->deserialize( $envelope );

        $this->assertInstanceOf( Ambiguous_Union_Event::class, $copy );
        $this->assertSame( '2026-12-09T10:00:00.000000+00:00', $copy->when );
        $this->assertSame( [ 'cents' => 100, 'currency' => 'GBP' ], $copy->price );
    }

    public function test_extended_and_negative_years_round_trip(): void {
        $this->serializer->register_event_type( Ambiguous_Union_Event::class );
        foreach ( [ '+12026-07-01 10:00:00+00:00', '-0044-03-15 10:00:00+00:00', '0001-01-01 00:00:00+00:00' ] as $raw ) {
            $date = new DateTimeImmutable( $raw );
            $copy = $this->serializer->deserialize( $this->serializer->serialize( new Ambiguous_Union_Event( $date, [], $date ) ) );
            $this->assertInstanceOf( Ambiguous_Union_Event::class, $copy, $raw );
            $this->assertEquals( $date, $copy->when, $raw );
            $this->assertEquals( $date, $copy->get_occurred_on(), $raw );
        }
    }

    public function test_rejects_whitespace_numbers_and_conflicting_zone(): void {
        $this->serializer->register_event_type( Casting_Test_Event::class );
        $base  = json_decode( $this->serializer->serialize( $this->casting_event() ), true );
        $cases = [
            [ 'optional', "12\n" ],
            [ 'optional', ' 12' ],
            [ 'amount', ' 1.5' ],
            [ 'amount', '1.5 ' ],
            [ 'amount', "1.5\n" ],
            [ 'mutable', '2026-07-01T10:00:00.000000+05:00[Europe/London]' ],
            [ 'mutable', "2026-07-01T10:00:00.000000+01:00[Europe/London]\n" ],
        ];
        foreach ( $cases as [ $key, $bad ] ) {
            $invalid                    = $base;
            $invalid['payload'][ $key ] = $bad;
            $this->assertNull( $this->serializer->deserialize( $invalid ), $key . ' ' . json_encode( $bad ) );
        }
        $valid                       = $base;
        $valid['payload']['mutable'] = '2026-07-01T10:00:00.000000+01:00[Europe/London]';
        $this->assertInstanceOf( Casting_Test_Event::class, $this->serializer->deserialize( $valid ) );
    }

    public function test_float_values_keep_their_types_and_sign_through_round_trip(): void {
        $this->serializer->register_event_type( Float_Round_Trip_Event::class );
        $event = new Float_Round_Trip_Event( 1.0, -0.0, [ 2.0, [ 3.0 ] ], 1.0 );
        $json  = $this->serializer->serialize( $event );

        $this->assertStringContainsString( '"whole_number":1.0', $json );
        $this->assertStringContainsString( '"negative_zero":-0.0', $json );
        $copy = $this->serializer->deserialize( $json );

        $this->assertInstanceOf( Float_Round_Trip_Event::class, $copy );
        $this->assertSame( 1.0, $copy->whole_number );
        $this->assertSame( -INF, fdiv( 1, $copy->negative_zero ) );
        $this->assertSame( [ 2.0, [ 3.0 ] ], $copy->nested_values );
        $this->assertSame( 1.0, $copy->union_number );
    }

    /**
     * One populated instance of each default event, with the payload values expected in the envelope.
     *
     * @return array<string, array{0: Domain_Event_Interface, 1: array<string, mixed>}>
     */
    public static function default_event_provider(): array {
        $at = new DateTimeImmutable( '2026-12-09 11:22:33.123456', new \DateTimeZone( 'Europe/London' ) );

        return [
            'club player registered'       => [ new Club_Player_Registered_Event( 1, 2, null, 'approved', $at ), [ 'club_id' => 1, 'player_id' => 2, 'registered_by_user_id' => null, 'status' => 'approved' ] ],
            'competition entry submitted'  => [ new Competition_Entry_Submitted_Event( 'a@b.test', 'Subject', '<p>Hi</p>', [ 'Reply-To: c@d.test' ], $at ), [ 'email_to' => 'a@b.test', 'headers' => [ 'Reply-To: c@d.test' ] ] ],
            'competition season cascaded'  => [ new Competition_Season_Cascaded_Event( 4, '2026-Summer', $at ), [ 'competition_id' => 4, 'season_name' => '2026-Summer' ] ],
            'fixture date changed'         => [ new Fixture_Date_Changed_Event( 5, $at ), [ 'fixture_id' => 5 ] ],
            'result approval chased'       => [ new Fixture_Result_Approval_Chased_Event( 6, 'x@y.test', '24', '48', '2', true, $at ), [ 'fixture_id' => 6, 'timeout' => '48', 'override' => true ] ],
            'result chased'                => [ new Fixture_Result_Chased_Event( 7, 'x@y.test', null, '48', null, $at ), [ 'fixture_id' => 7, 'time_period' => null, 'timeout' => '48' ] ],
            'fixture teams determined'     => [ new Fixture_Teams_Determined_Event( 8, $at ), [ 'fixture_id' => 8 ] ],
            'result finalized'             => [ new Fixture_Result_Finalized_Event( 9, null, '2026', 'cup', true, null, $at ), [ 'league_id' => null, 'standings_update_requested' => true, 'league' => null ] ],
            'result recorded'              => [ new Fixture_Result_Recorded_Event( 10, 11, null, 4.0, 2.5, 80, 90, true, [ 'set1' => '6-2', 'tb' => [ 7, 5 ] ], 80, 90, $at ), [ 'home_points' => 4.0, 'away_points' => 2.5, 'is_walkover' => true, 'sets' => [ 'set1' => '6-2', 'tb' => [ 7, 5 ] ] ] ],
            'fixture scheduled'            => [ new Fixture_Scheduled_Event( 12, 13, null, 15, '2026-12-15', '14:00', 'Court 1', 3, $at ), [ 'home_team_id' => null, 'match_date' => '2026-12-15', 'match_day' => 3 ] ],
            'team withdrawn'               => [ new Team_Withdrawn_From_Fixture_Event( 16, 17, 'Admin', $at ), [ 'team_id' => 17, 'actor_name' => 'Admin' ] ],
            'invoice issued (enum)'        => [ new Invoice_Issued_Event( 18, 1001, 19, 'club', '99.95', Currency::EUR, $at ), [ 'invoice_number' => 1001, 'amount' => '99.95', 'currency' => 'EUR' ] ],
            'entry accepted'               => [ new Tournament_Entry_Accepted_Event( 20, 21, 22, null, $at ), [ 'entry_id' => 20, 'club_id' => null ] ],
            'entry submitted (money)'      => [ new Tournament_Entry_Submitted_Event( 23, 24, 25, 26, Money::from_cents( 7550, Currency::EUR ), null, $at ), [ 'fee' => [ 'cents' => 7550, 'currency' => 'EUR' ], 'fee_cents' => 7550, 'currency' => 'EUR' ] ],
            'entry withdrawn'              => [ new Tournament_Entry_Withdrawn_Event( 27, 28, 29, 'Injury', $at ), [ 'reason' => 'Injury' ] ],
            'partner removed'              => [ new Tournament_Partner_Removed_Event( 30, 31, 32, [ 'Singles' ], 12.5, [ 'Mixed' ], 33, $at ), [ 'event_names' => [ 'Singles' ], 'refund_amount' => 12.5, 'remaining_events' => [ 'Mixed' ], 'entry_id' => 33 ] ],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'default_event_provider' )]
    public function test_each_default_event_round_trips( Domain_Event_Interface $event, array $expected_payload ): void {
        $json     = $this->serializer->serialize( $event );
        $envelope = json_decode( $json, true );

        $this->assertSame( $event::class, $envelope['event_class'] );
        $this->assertSame( 1, $envelope['event_version'] );
        $this->assertSame( '2026-12-09T11:22:33.123456+00:00[Europe/London]', $envelope['occurred_on'] );
        foreach ( $expected_payload as $key => $value ) {
            $this->assertSame( $value, $envelope['payload'][ $key ], $key );
        }

        $copy = $this->serializer->deserialize_or_fail( $json );

        $this->assertInstanceOf( $event::class, $copy );
        $this->assertEquals( $event, $copy );
        $this->assertSame( 'Europe/London', $copy->get_occurred_on()->getTimezone()->getName() );
        $this->assertSame( $envelope['payload'], json_decode( $this->serializer->serialize( $copy ), true )['payload'] );
        $this->assertSame( [], $this->logged );
    }

    public function test_default_provider_covers_every_registered_default_event(): void {
        $classes = array_unique( array_map( static fn( array $row ): string => $row[0]::class, self::default_event_provider() ) );
        $this->assertCount( 16, $classes );
    }

    public function test_union_typed_default_payloads_restore_value_objects(): void {
        $at        = new DateTimeImmutable( '2026-12-09 10:00:00+00:00' );
        $submitted = $this->serializer->deserialize_or_fail( $this->serializer->serialize( new Tournament_Entry_Submitted_Event( 1, 2, 3, null, 1999, 'GBP', $at ) ) );
        $this->assertInstanceOf( Money::class, $submitted->fee );
        $this->assertSame( 1999, $submitted->fee->get_cents() );
        $this->assertSame( Currency::GBP, $submitted->currency );

        $free = $this->serializer->deserialize_or_fail( $this->serializer->serialize( new Tournament_Entry_Submitted_Event( 1, 2, 3, null, null, null, $at ) ) );
        $this->assertNull( $free->fee );
        $this->assertNull( $free->currency );

        $invoice = $this->serializer->deserialize_or_fail( $this->serializer->serialize( new Invoice_Issued_Event( 1, null, 2, 'player', null, 'GBP', $at ) ) );
        $this->assertSame( 'GBP', $invoice->currency );
        $this->assertNull( $invoice->invoice_number );
    }

    public function test_serialize_skips_static_and_uninitialised_properties(): void {
        $this->serializer->register_event_type( Property_Filter_Event::class );
        $payload = json_decode( $this->serializer->serialize( new Property_Filter_Event( 1 ) ), true )['payload'];
        $this->assertSame( [ 'id' => 1 ], $payload );

        $payload = json_decode( $this->serializer->serialize( new Property_Filter_Event( 2, true ) ), true )['payload'];
        $this->assertEquals( [ 'late' => 'set', 'id' => 2 ], $payload );
        $this->assertArrayNotHasKey( 'registry', $payload );
        $this->assertInstanceOf( Property_Filter_Event::class, $this->serializer->deserialize( $this->serializer->serialize( new Property_Filter_Event( 3 ) ) ) );
    }

    public function test_event_version_is_checked(): void {
        $envelope = json_decode( $this->serializer->serialize( new Fixture_Date_Changed_Event( 1, new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) ), true );

        unset( $envelope['event_version'] );
        $this->assertInstanceOf( Fixture_Date_Changed_Event::class, $this->serializer->deserialize( $envelope ), 'legacy envelope without version' );
        $this->assertNull( $this->serializer->get_last_error() );

        foreach ( [ 2, 0, '1', null, 1.0 ] as $version ) {
            $invalid                  = $envelope;
            $invalid['event_version'] = $version;
            $this->assertNull( $this->serializer->deserialize( $invalid ), json_encode( $version ) );
            $this->assertStringContainsString( 'Unsupported event_version', $this->serializer->get_last_error()->getMessage() );
        }
        $envelope['event_version'] = null;
        $this->assertNull( $this->serializer->deserialize( $envelope ) );
        $this->assertStringContainsString( 'Unsupported event_version null', $this->serializer->get_last_error()->getMessage() );
    }

    public function test_inherited_private_state_is_excluded_from_payload(): void {
        $this->serializer->register_event_type( Property_Filter_Event::class );
        $envelope = json_decode( $this->serializer->serialize( new Property_Filter_Event( 4 ) ), true );

        $this->assertArrayNotHasKey( 'parent_secret', $envelope['payload'] );
        $copy = $this->serializer->deserialize_or_fail( json_encode( $envelope ) );
        $this->assertInstanceOf( Property_Filter_Event::class, $copy );
        $this->assertSame( Property_Filter_Event::class . 'hidden', $copy->get_event_name() );
    }

    /**
     * @return array<string, array{0: string|array<string, mixed>, 1: string}>
     */
    public static function invalid_envelope_provider(): array {
        $valid = [
            'event_class'   => Fixture_Date_Changed_Event::class,
            'event_version' => 1,
            'payload'       => [ 'fixture_id' => 1 ],
        ];

        return [
            'malformed json'     => [ '{invalid json', 'not valid JSON' ],
            'scalar json'        => [ '123', 'non-empty JSON object' ],
            'empty object'       => [ [], 'non-empty JSON object' ],
            'missing class'      => [ [ 'payload' => [] ], 'missing or not registered' ],
            'unregistered class' => [ [ 'event_class' => \stdClass::class ] + $valid, "'stdClass' is missing or not registered" ],
            'payload not object' => [ [ 'payload' => 'x' ] + $valid, '"payload" and "payload_types" must be objects' ],
            'missing parameter'  => [ [ 'payload' => [] ] + $valid, 'Missing required parameter "fixture_id"' ],
            'invalid parameter'  => [ [ 'payload' => [ 'fixture_id' => 'abc' ] ] + $valid, "Invalid value 'abc' for parameter \"fixture_id\"" ],
            'invalid date'       => [ [ 'occurred_on' => 'tomorrow' ] + $valid, "Invalid occurred_on 'tomorrow'" ],
            'non-string date'    => [ [ 'occurred_on' => 5 ] + $valid, 'Invalid occurred_on 5' ],
            'bad version'        => [ [ 'event_version' => 9 ] + $valid, 'Unsupported event_version 9' ],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'invalid_envelope_provider' )]
    public function test_failures_are_reported_with_reason( string|array $payload, string $reason ): void {
        $this->assertNull( $this->serializer->deserialize( $payload ) );
        $this->assertInstanceOf( Domain_Event_Deserialization_Exception::class, $this->serializer->get_last_error() );
        $this->assertStringContainsString( $reason, $this->serializer->get_last_error()->getMessage() );
        $this->assertCount( 1, $this->logged );
        $this->assertStringContainsString( $reason, $this->logged[0] );

        try {
            $this->serializer->deserialize_or_fail( $payload );
            $this->fail( 'Expected Domain_Event_Deserialization_Exception.' );
        } catch ( Domain_Event_Deserialization_Exception $e ) {
            $this->assertStringContainsString( $reason, $e->getMessage() );
        }
    }

    public function test_constructor_failure_keeps_cause_and_success_clears_last_error(): void {
        $this->serializer->register_event_type( Throwing_Constructor_Event::class );
        $envelope = json_decode( $this->serializer->serialize( new Throwing_Constructor_Event( 1 ) ), true );
        $invalid  = $envelope;
        $invalid['payload']['id'] = -1;

        $this->assertNull( $this->serializer->deserialize( $invalid ) );
        $error = $this->serializer->get_last_error();
        $this->assertStringContainsString( 'id must not be negative', $error->getMessage() );
        $this->assertInstanceOf( \InvalidArgumentException::class, $error->getPrevious() );
        $this->assertStringContainsString( 'caused by InvalidArgumentException', $this->logged[0] );

        $this->assertInstanceOf( Throwing_Constructor_Event::class, $this->serializer->deserialize( $envelope ) );
        $this->assertNull( $this->serializer->get_last_error() );
    }

    public function test_log_messages_are_single_line(): void {
        $this->serializer->deserialize( [ 'event_class' => "Evil\nInjected" ] );
        $this->assertStringNotContainsString( "\n", $this->logged[0] );
    }
}
