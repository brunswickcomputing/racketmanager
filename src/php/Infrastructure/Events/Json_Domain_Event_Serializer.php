<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Events;

use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use JsonException;
use Racketmanager\Domain\Club\Events\Club_Player_Registered_Event;
use Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event;
use Racketmanager\Domain\Competition\Events\Competition_Season_Cascaded_Event;
use Racketmanager\Domain\Events\Domain_Event_Interface;
use Racketmanager\Domain\Events\Domain_Event_Serializer_Interface;
use Racketmanager\Domain\Finance\Events\Invoice_Cancelled_Event;
use Racketmanager\Domain\Finance\Events\Invoice_Issued_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Date_Changed_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Approval_Chased_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Chased_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Finalized_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Notification_Requested_Event;
use Racketmanager\Domain\Fixture\Events\Result_Error_Detected_Event;
use Racketmanager\Domain\League\Events\League_Team_Withdrawn_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Recorded_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Scheduled_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Teams_Determined_Event;
use Racketmanager\Domain\Fixture\Events\Team_Withdrawn_From_Fixture_Event;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Accepted_Event;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Submitted_Event;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Withdrawn_Event;
use Racketmanager\Domain\Tournament\Events\Tournament_Partner_Removed_Event;
use Racketmanager\Domain\Value_Objects\Money;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;
use ReflectionUnionType;
use Throwable;
use UnitEnum;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages go to logs, not HTML; untrusted values pass through describe_value().

/**
 * Serializes and deserializes Domain_Event_Interface instances to and from JSON envelopes.
 */
final class Json_Domain_Event_Serializer implements Domain_Event_Serializer_Interface {

    /**
     * Map of allowed event class names or aliases to fully qualified class names.
     *
     * @var array<string, class-string<Domain_Event_Interface>>
     */
    private array $allowed_events = array();

    /**
     * Receives a message for every failed deserialization.
     *
     * @var Closure(string): void
     */
    private Closure $logger;

    /**
     * Reason for the most recent failed deserialization, if any.
     *
     * @var Domain_Event_Deserialization_Exception|null
     */
    private ?Domain_Event_Deserialization_Exception $last_error = null;

    /**
     * Formats and parses event dates.
     *
     * @var Domain_Event_Date_Codec
     */
    private Domain_Event_Date_Codec $date_codec;

    /**
     * Casts payload values and normalises event values.
     *
     * @var Domain_Event_Value_Caster
     */
    private Domain_Event_Value_Caster $value_caster;

    /**
     * Envelope format version written and accepted by this serializer.
     */
    private const int EVENT_VERSION = 1;

    /**
     * @param array<int|string, class-string<Domain_Event_Interface>> $custom_allowed_events Optional custom allowed events list.
     * @param callable(string): void|null                             $logger                Receives failure messages; defaults to error_log().
     */
    public function __construct( array $custom_allowed_events = array(), ?callable $logger = null ) {
        $this->date_codec   = new Domain_Event_Date_Codec();
        $this->value_caster = new Domain_Event_Value_Caster( $this->date_codec );
        $this->logger       = null === $logger ? static function ( string $message ): void {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational logging when event deserialization fails.
            error_log( $message );
        } : $logger( ... );
        $defaults           = array(
            Club_Player_Registered_Event::class,
            Competition_Entry_Submitted_Event::class,
            Competition_Season_Cascaded_Event::class,
            Fixture_Date_Changed_Event::class,
            Fixture_Result_Approval_Chased_Event::class,
            Fixture_Result_Chased_Event::class,
            Fixture_Teams_Determined_Event::class,
            Fixture_Result_Finalized_Event::class,
            Fixture_Result_Notification_Requested_Event::class,
            Result_Error_Detected_Event::class,
            League_Team_Withdrawn_Event::class,
            Fixture_Result_Recorded_Event::class,
            Fixture_Scheduled_Event::class,
            Team_Withdrawn_From_Fixture_Event::class,
            Invoice_Issued_Event::class,
            Invoice_Cancelled_Event::class,
            Tournament_Entry_Accepted_Event::class,
            Tournament_Entry_Submitted_Event::class,
            Tournament_Entry_Withdrawn_Event::class,
            Tournament_Partner_Removed_Event::class,
        );

        foreach ( array_merge( $defaults, $custom_allowed_events ) as $key => $class_name ) {
            $this->register_event_type( $class_name, is_string( $key ) ? $key : null );
        }
    }

    /**
     * Register a supported event class.
     *
     * @param string      $class_name FQCN of the event.
     * @param string|null $alias      Optional alias identifier.
     * @return self
     */
    public function register_event_type( string $class_name, ?string $alias = null ): self {
        if ( is_subclass_of( $class_name, Domain_Event_Interface::class ) ) {
            $this->allowed_events[ $class_name ] = $class_name;
            if ( null !== $alias && '' !== $alias ) {
                $this->allowed_events[ $alias ] = $class_name;
            }
        }

        return $this;
    }

    /**
     * Check if an event type (FQCN or alias) is registered/allowed.
     *
     * @param string $event_type Event class name or alias.
     * @return bool
     */
    public function is_allowed( string $event_type ): bool {
        return isset( $this->allowed_events[ $event_type ] );
    }

    /**
     * Serialize a domain event into a typed JSON string envelope.
     *
     * Only initialised, non-static properties declared on the event class or inherited as public/protected are included.
     * Private properties of parent classes are excluded: deserialization rebuilds the event through its constructor,
     * so such state could not be restored and would be silently dropped on the way back.
     *
     * Envelope structure:
     * {
     *   "event_class": "...",
     *   "event_version": 1,
     *   "occurred_on": "2026-12-09T10:47:00.000000+00:00",
     *   "payload": { ... },
     *   "payload_types": { "property": "FQCN" }  (only for object values of union-typed properties)
     * }
     *
     * @param Domain_Event_Interface $event The domain event to serialize.
     * @return string
     * @throws JsonException When JSON encoding fails.
     * @throws ReflectionException When a property cannot be inspected.
     */
    public function serialize( Domain_Event_Interface $event ): string {
        $reflection = new ReflectionClass( $event );
        $properties = array();
        $types      = array();

        foreach ( $reflection->getProperties() as $property ) {
            $name = $property->getName();
            if ( 'occurred_on' === $name || $property->isStatic() || ! $property->isInitialized( $event ) ) {
                continue;
            }

            $value               = $property->getValue( $event );
            $properties[ $name ] = $this->value_caster->normalize( $value );
            $tag                 = $this->type_tag( $property, $value );
            if ( null !== $tag ) {
                $types[ $name ] = $tag;
            }
        }

        $occurred_on = $this->date_codec->format( $event->get_occurred_on() );

        $envelope = array(
            'event_class'   => $event::class,
            'event_version' => self::EVENT_VERSION,
            'occurred_on'   => $occurred_on,
            'payload'       => $properties,
        );
        if ( array() !== $types ) {
            $envelope['payload_types'] = $types;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Domain event serializer uses native json_encode with unescaped slashes/Unicode and strict error throwing.
        return json_encode( $envelope, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION );
    }

    /**
     * Deserialize a JSON envelope string or array payload into a domain event.
     *
     * Failures are logged and kept in get_last_error(); null is returned to honour the interface contract.
     *
     * @param string|array<string, mixed> $payload Serialized JSON string or parsed payload array.
     * @return Domain_Event_Interface|null
     */
    public function deserialize( string|array $payload ): ?Domain_Event_Interface {
        $this->last_error = null;
        try {
            $event = $this->deserialize_or_fail( $payload );
        } catch ( Domain_Event_Deserialization_Exception $e ) {
            $this->last_error = $e;
            $event            = null;
            ( $this->logger )( 'Domain event deserialization failed: ' . $this->describe_failure( $e ) );
        }

        return $event;
    }

    /**
     * Deserialize an envelope, throwing with the reason when it is invalid.
     *
     * @param string|array<string, mixed> $payload Serialized JSON string or parsed payload array.
     * @return Domain_Event_Interface
     * @throws Domain_Event_Deserialization_Exception When the envelope cannot be deserialized.
     */
    public function deserialize_or_fail( string|array $payload ): Domain_Event_Interface {
        $envelope = $this->decode_envelope( $payload );
        $this->check_version( $envelope );
        $fqcn          = $this->resolve_event_class( $envelope );
        $event_payload = $envelope['payload'] ?? array();
        $types         = $envelope['payload_types'] ?? array();
        if ( ! is_array( $event_payload ) || ! is_array( $types ) ) {
            throw new Domain_Event_Deserialization_Exception( 'Envelope "payload" and "payload_types" must be objects.' );
        }

        return $this->instantiate_event( $fqcn, $event_payload, $this->parse_occurred_on( $envelope ), $types );
    }

    /**
     * Reason for the most recent failed deserialize() call, or null if it succeeded.
     *
     * @return Domain_Event_Deserialization_Exception|null
     */
    public function get_last_error(): ?Domain_Event_Deserialization_Exception {
        return $this->last_error;
    }

    /**
     * Build a single-line log message including the chained cause.
     *
     * @param Domain_Event_Deserialization_Exception $e Failure.
     * @return string
     */
    private function describe_failure( Domain_Event_Deserialization_Exception $e ): string {
        $previous = $e->getPrevious();
        $message  = null === $previous ? $e->getMessage() : $e->getMessage() . ' (caused by ' . $previous::class . ')';

        return (string) preg_replace( '/[^\x20-\x7E]/', '?', $message );
    }

    /**
     * Reject envelopes written in an unsupported format version. A missing key is legacy version 1; an explicit null is rejected.
     *
     * @param array<string, mixed> $envelope Decoded envelope.
     * @return void
     * @throws Domain_Event_Deserialization_Exception When the version is unsupported.
     */
    private function check_version( array $envelope ): void {
        $version = array_key_exists( 'event_version', $envelope ) ? $envelope['event_version'] : self::EVENT_VERSION;
        if ( self::EVENT_VERSION !== $version ) {
            throw new Domain_Event_Deserialization_Exception( sprintf( 'Unsupported event_version %s, expected %d.', $this->describe_value( $version ), self::EVENT_VERSION ) );
        }
    }

    /**
     * Short, safe description of an untrusted value for messages.
     *
     * @param mixed $value Value.
     * @return string
     */
    private function describe_value( mixed $value ): string {
        return match ( true ) {
            is_string( $value ) => "'" . preg_replace( '/[^A-Za-z0-9_\\\\.:+\-\/\[\] ]/', '', substr( $value, 0, 100 ) ) . "'",
            is_bool( $value )   => $value ? 'true' : 'false',
            is_scalar( $value ) => (string) $value,
            default             => get_debug_type( $value ),
        };
    }

    /**
     * Type tag for an object value stored in a union-typed property, so the member can be restored exactly.
     *
     * @param ReflectionProperty $property Event property.
     * @param mixed              $value    Property value.
     * @return string|null
     */
    private function type_tag( ReflectionProperty $property, mixed $value ): ?string {
        $tagged = $property->getType() instanceof ReflectionUnionType
            && ( $value instanceof DateTimeInterface || $value instanceof Money || $value instanceof UnitEnum );

        return $tagged ? $value::class : null;
    }

    /**
     * Decode the envelope from a JSON string or array.
     *
     * @param string|array<string, mixed> $payload Serialized JSON string or parsed payload array.
     * @return array<string, mixed>
     * @throws Domain_Event_Deserialization_Exception When the JSON is invalid or not an object.
     */
    private function decode_envelope( string|array $payload ): array {
        try {
            $envelope = is_string( $payload ) ? json_decode( $payload, true, 512, JSON_THROW_ON_ERROR ) : $payload;
        } catch ( JsonException $e ) {
            throw new Domain_Event_Deserialization_Exception( 'Envelope is not valid JSON: ' . $e->getMessage(), 0, $e );
        }
        if ( ! is_array( $envelope ) || array() === $envelope ) {
            throw new Domain_Event_Deserialization_Exception( 'Envelope must be a non-empty JSON object.' );
        }

        return $envelope;
    }

    /**
     * Resolve the allowed fully qualified event class from the envelope.
     *
     * @param array<string, mixed> $envelope Decoded envelope.
     * @return class-string<Domain_Event_Interface>
     * @throws Domain_Event_Deserialization_Exception When the class is missing or not registered.
     */
    private function resolve_event_class( array $envelope ): string {
        $event_class = $envelope['event_class'] ?? null;
        $fqcn        = ( is_string( $event_class ) && $this->is_allowed( $event_class ) ) ? $this->allowed_events[ $event_class ] : null;

        if ( null === $fqcn || ! class_exists( $fqcn ) || ! is_subclass_of( $fqcn, Domain_Event_Interface::class ) ) {
            throw new Domain_Event_Deserialization_Exception( sprintf( 'Event class %s is missing or not registered.', $this->describe_value( $event_class ) ) );
        }

        return $fqcn;
    }

    /**
     * Parse the occurred_on timestamp from the envelope.
     *
     * @param array<string, mixed> $envelope Decoded envelope.
     * @return DateTimeImmutable|null Null only when occurred_on is absent.
     * @throws Domain_Event_Deserialization_Exception When occurred_on is present but invalid.
     */
    private function parse_occurred_on( array $envelope ): ?DateTimeImmutable {
        $raw         = $envelope['occurred_on'] ?? null;
        $occurred_on = is_string( $raw ) ? $this->date_codec->parse( $raw, DateTimeImmutable::class ) : null;
        if ( null !== $raw && ! $occurred_on instanceof DateTimeImmutable ) {
            throw new Domain_Event_Deserialization_Exception( sprintf( 'Invalid occurred_on %s.', $this->describe_value( $raw ) ) );
        }

        return $occurred_on instanceof DateTimeImmutable ? $occurred_on : null;
    }

    /**
     * Instantiate event class using reflection and parameter resolution.
     *
     * @param string                 $fqcn        Event class name.
     * @param array<string, mixed>   $payload     Event parameters.
     * @param DateTimeImmutable|null $occurred_on Timestamp of the event.
     * @param array<string, mixed>   $types       Type tags for union-typed object values.
     * @return Domain_Event_Interface
     * @throws Domain_Event_Deserialization_Exception When arguments are invalid or the constructor fails.
     */
    private function instantiate_event( string $fqcn, array $payload, ?DateTimeImmutable $occurred_on, array $types = array() ): Domain_Event_Interface {
        try {
            $reflection  = new ReflectionClass( $fqcn );
            $constructor = $reflection->getConstructor();
            $event       = null === $constructor
                ? $reflection->newInstance()
                : $reflection->newInstanceArgs( $this->build_constructor_arguments( $constructor, $payload, $occurred_on, $types ) );
        } catch ( Domain_Event_Deserialization_Exception $e ) {
            throw new Domain_Event_Deserialization_Exception( sprintf( 'Cannot deserialize %s: %s', $fqcn, $e->getMessage() ), 0, $e );
        } catch ( Throwable $e ) {
            throw new Domain_Event_Deserialization_Exception( sprintf( 'Constructor of %s failed: %s', $fqcn, $e->getMessage() ), 0, $e );
        }
        if ( ! $event instanceof Domain_Event_Interface ) {
            throw new Domain_Event_Deserialization_Exception( sprintf( '%s did not produce a domain event.', $fqcn ) );
        }

        return $event;
    }

    /**
     * Build constructor arguments from the payload.
     *
     * @param ReflectionMethod       $constructor Event constructor.
     * @param array<string, mixed>   $payload     Event parameters.
     * @param DateTimeImmutable|null $occurred_on Timestamp of the event.
     * @param array<string, mixed>   $types       Type tags for union-typed object values.
     * @return array<string, mixed>
     * @throws Domain_Event_Deserialization_Exception When a required parameter is missing or invalid.
     */
    private function build_constructor_arguments( ReflectionMethod $constructor, array $payload, ?DateTimeImmutable $occurred_on, array $types = array() ): array {
        $arguments = array();
        foreach ( $constructor->getParameters() as $parameter ) {
            $name               = $parameter->getName();
            $arguments[ $name ] = match ( true ) {
                'occurred_on' === $name                 => $occurred_on,
                array_key_exists( $name, $payload )     => $this->cast_argument( $payload[ $name ], $parameter, $types[ $name ] ?? null ),
                $parameter->isDefaultValueAvailable()   => $this->default_value( $parameter ),
                $parameter->allowsNull()                => null,
                default                                 => throw new Domain_Event_Deserialization_Exception( sprintf( 'Missing required parameter "%s".', $name ) ),
            };
        }

        return $arguments;
    }

    /**
     * Read a parameter default value.
     *
     * @param ReflectionParameter $parameter Constructor parameter with a default.
     * @return mixed
     * @throws Domain_Event_Deserialization_Exception When the default cannot be read.
     */
    private function default_value( ReflectionParameter $parameter ): mixed {
        try {
            $value = $parameter->getDefaultValue();
        } catch ( ReflectionException $e ) {
            throw new Domain_Event_Deserialization_Exception( sprintf( 'Default of parameter "%s" is unavailable.', $parameter->getName() ), 0, $e );
        }

        return $value;
    }

    /**
     * Cast a payload value for a parameter, failing when no exact or lossless conversion exists.
     *
     * @param mixed               $value     Raw value.
     * @param ReflectionParameter $parameter Constructor parameter.
     * @param mixed               $tag       Stored type tag, if any.
     * @return mixed
     * @throws Domain_Event_Deserialization_Exception When the value cannot be cast.
     */
    private function cast_argument( mixed $value, ReflectionParameter $parameter, mixed $tag ): mixed {
        $valid  = false;
        $result = $this->value_caster->cast_for_parameter( $value, $parameter, $valid, $tag );
        if ( ! $valid ) {
            $tag_note = null === $tag ? '' : ' with type tag ' . $this->describe_value( $tag );
            throw new Domain_Event_Deserialization_Exception( sprintf( 'Invalid value %s for parameter "%s"%s.', $this->describe_value( $value ), $parameter->getName(), $tag_note ) );
        }

        return $result;
    }
}
