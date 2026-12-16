<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Events;

use BackedEnum;
use Closure;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use JsonException;
use Racketmanager\Domain\Club\Events\Club_Player_Registered_Event;
use Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event;
use Racketmanager\Domain\Competition\Events\Competition_Season_Cascaded_Event;
use Racketmanager\Domain\Events\Domain_Event_Interface;
use Racketmanager\Domain\Events\Domain_Event_Serializer_Interface;
use Racketmanager\Domain\Finance\Events\Invoice_Issued_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Date_Changed_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Approval_Chased_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Chased_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Finalized_Event;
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
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;
use ReflectionType;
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
     * Envelope format version written and accepted by this serializer.
     */
    private const int EVENT_VERSION = 1;

    /**
     * Lossless date format (microseconds and offset) used for all dates.
     */
    private const string DATE_FORMAT = 'x-m-d\\TH:i:s.uP';

    /**
     * Accepted parse formats: the lossless format plus legacy ATOM timestamps.
     */
    private const array PARSE_FORMATS = array( '!x-m-d\\TH:i:s.uP', '!x-m-d\\TH:i:sP' );

    /**
     * Largest integer magnitude a float represents exactly (2^53).
     */
    private const int MAX_SAFE_FLOAT_INT = 9007199254740992;

    /**
     * Raw values that convert losslessly to bool.
     */
    private const array BOOL_VALUES = array( 0, 1, '0', '1', 'true', 'false' );

    /**
     * @param array<int|string, class-string<Domain_Event_Interface>> $custom_allowed_events Optional custom allowed events list.
     * @param callable(string): void|null                             $logger                Receives failure messages; defaults to error_log().
     */
    public function __construct( array $custom_allowed_events = array(), ?callable $logger = null ) {
        $this->logger = null === $logger ? static function ( string $message ): void {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational logging when event deserialization fails.
            error_log( $message );
        } : $logger( ... );
        $defaults     = array(
            Club_Player_Registered_Event::class,
            Competition_Entry_Submitted_Event::class,
            Competition_Season_Cascaded_Event::class,
            Fixture_Date_Changed_Event::class,
            Fixture_Result_Approval_Chased_Event::class,
            Fixture_Result_Chased_Event::class,
            Fixture_Teams_Determined_Event::class,
            Fixture_Result_Finalized_Event::class,
            Fixture_Result_Recorded_Event::class,
            Fixture_Scheduled_Event::class,
            Team_Withdrawn_From_Fixture_Event::class,
            Invoice_Issued_Event::class,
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
            $properties[ $name ] = $this->normalize_value( $value );
            $tag                 = $this->type_tag( $property, $value );
            if ( null !== $tag ) {
                $types[ $name ] = $tag;
            }
        }

        $occurred_on = $this->format_date( $event->get_occurred_on() );

        $envelope = array(
            'event_class'   => $event::class,
            'event_version' => self::EVENT_VERSION,
            'occurred_on'   => $occurred_on,
            'payload'       => $properties,
        );
        if ( array() !== $types ) {
            $envelope['payload_types'] = $types;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Domain event serializer uses native json_encode with unescaped slashes/unicode and strict error throwing.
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
        $occurred_on = is_string( $raw ) ? $this->parse_date( $raw, DateTimeImmutable::class ) : null;
        if ( null !== $raw && ! $occurred_on instanceof DateTimeImmutable ) {
            throw new Domain_Event_Deserialization_Exception( sprintf( 'Invalid occurred_on %s.', $this->describe_value( $raw ) ) );
        }

        return $occurred_on instanceof DateTimeImmutable ? $occurred_on : null;
    }

    /**
     * Format a date losslessly; named timezones are appended as "[Zone/Name]" (RFC 9557 style).
     *
     * @param DateTimeInterface $date Date to format.
     * @return string
     */
    private function format_date( DateTimeInterface $date ): string {
        $formatted = $date->format( self::DATE_FORMAT );
        $zone      = $date->getTimezone()->getName();

        return $zone === $date->format( 'P' ) ? $formatted : $formatted . '[' . $zone . ']';
    }

    /**
     * Parse a date strictly (no relative strings, no rollover), restoring a named timezone suffix.
     *
     * The zone suffix must agree with the offset; conflicting zones are rejected.
     *
     * @param string                                   $value      Date string.
     * @param class-string<DateTime|DateTimeImmutable> $date_class Date class to create.
     * @return DateTimeInterface|null
     */
    private function parse_date( string $value, string $date_class ): ?DateTimeInterface {
        $matches = array();
        $zone    = 1 === preg_match( '/^(.+)\[([^]]+)]\z/', $value, $matches ) ? $matches[2] : null;
        $raw     = null === $zone ? $value : $matches[1];
        $date    = null;
        foreach ( self::PARSE_FORMATS as $format ) {
            $date ??= $this->create_from_format( $date_class, $format, $raw );
        }

        try {
            $zoned = ( null === $zone || null === $date ) ? $date : ( clone $date )->setTimezone( new DateTimeZone( $zone ) );
        } catch ( Throwable ) {
            $zoned = null;
        }

        return null !== $zoned && $zoned->format( 'P' ) === $date->format( 'P' ) ? $zoned : null;
    }

    /**
     * Create a date from an exact format, rejecting warnings such as day rollover.
     *
     * @param class-string<DateTime|DateTimeImmutable> $date_class Date class.
     * @param string                                   $format     Format.
     * @param string                                   $raw        Date string.
     * @return DateTimeInterface|null
     */
    private function create_from_format( string $date_class, string $format, string $raw ): ?DateTimeInterface {
        $date   = $date_class::createFromFormat( $format, $raw );
        $errors = DateTime::getLastErrors();
        $clean  = false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] );

        return $date instanceof DateTimeInterface && $clean ? $date : null;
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
        $result = $this->cast_value_for_parameter( $value, $parameter, $valid, $tag );
        if ( ! $valid ) {
            $tag_note = null === $tag ? '' : ' with type tag ' . $this->describe_value( $tag );
            throw new Domain_Event_Deserialization_Exception( sprintf( 'Invalid value %s for parameter "%s"%s.', $this->describe_value( $value ), $parameter->getName(), $tag_note ) );
        }

        return $result;
    }

    /**
     * Normalise values for JSON encoding.
     *
     * @param mixed $value Value to normalize.
     * @return mixed
     */
    private function normalize_value( mixed $value ): mixed {
        return match ( true ) {
            $value instanceof DateTimeInterface => $this->format_date( $value ),
            $value instanceof Money             => array(
                'cents'    => $value->get_cents(),
                'currency' => $value->get_currency()->value,
            ),
            $value instanceof BackedEnum        => $value->value,
            $value instanceof UnitEnum          => $value->name,
            is_array( $value )                  => array_map( fn( $v ) => $this->normalize_value( $v ), $value ),
            default                             => $value,
        };
    }

    /**
     * Cast or convert a payload value according to parameter reflection type.
     *
     * Exact type matches are preferred over lossless conversions, so union members
     * are selected by the shape of the raw value rather than by declaration order.
     *
     * @param mixed               $value     Raw value from payload.
     * @param ReflectionParameter $parameter Constructor parameter.
     * @param bool                $valid     Set to true when the value matches or was converted.
     * @param mixed               $tag       Stored type tag (FQCN) for union-typed object values, if any.
     * @return mixed Raw value when no supported conversion exists.
     */
    private function cast_value_for_parameter( mixed $value, ReflectionParameter $parameter, bool &$valid, mixed $tag = null ): mixed {
        $valid      = null === $value && $parameter->allowsNull();
        $type_names = $this->get_type_names( $parameter->getType() );
        if ( $valid || null !== $tag ) {
            return $valid ? null : $this->cast_tagged_type( $value, $tag, $type_names, $valid );
        }
        foreach ( array( true, false ) as $exact ) {
            foreach ( $type_names as $type_name ) {
                $result = $exact ? $this->cast_exact_type( $value, $type_name, $valid ) : $this->cast_converted_type( $value, $type_name, $valid );
                if ( $valid ) {
                    return $result;
                }
            }
        }

        return $value;
    }

    /**
     * Cast to a tagged object type, only when the tag is a supported class matching a declared member.
     *
     * @param mixed    $value      Raw value.
     * @param mixed    $tag        Stored type tag.
     * @param string[] $type_names Declared type names.
     * @param bool     $valid      Set to true when the cast succeeded.
     * @return DateTimeInterface|Money|UnitEnum|null
     */
    private function cast_tagged_type( mixed $value, mixed $tag, array $type_names, bool &$valid ): DateTimeInterface|Money|UnitEnum|null {
        $supported = is_string( $tag )
            && ( is_a( $tag, DateTimeInterface::class, true ) || Money::class === $tag || is_a( $tag, UnitEnum::class, true ) );
        $declared  = $supported && array() !== array_filter( $type_names, static fn( string $member ): bool => is_a( $tag, $member, true ) );
        $result    = $declared ? $this->cast_object_type( $value, $tag ) : null;
        $valid     = null !== $result;

        return $result;
    }

    /**
     * List the type names declared by a parameter type (named, nullable or union).
     *
     * @param ReflectionType|null $type Parameter type.
     * @return string[]
     */
    private function get_type_names( ?ReflectionType $type ): array {
        $members = $type instanceof ReflectionUnionType ? $type->getTypes() : array( $type );
        $names   = array();
        foreach ( $members as $member ) {
            $names[] = $member instanceof ReflectionNamedType ? $member->getName() : 'mixed';
        }

        return $names;
    }

    /**
     * Accept a value that already matches the target type without conversion.
     *
     * @param mixed  $value     Raw value.
     * @param string $type_name Target type name.
     * @param bool   $handled   Set to true when the value matches.
     * @return mixed
     */
    private function cast_exact_type( mixed $value, string $type_name, bool &$handled ): mixed {
        $handled = match ( $type_name ) {
            'int'    => is_int( $value ),
            'float'  => is_float( $value ),
            'string' => is_string( $value ),
            'bool'   => is_bool( $value ),
            'array'  => is_array( $value ),
            'null'   => null === $value,
            'mixed'  => true,
            default  => $value instanceof $type_name,
        };

        return $value;
    }

    /**
     * Convert a value to the target type when the conversion is lossless.
     *
     * @param mixed  $value     Raw value.
     * @param string $type_name Target type name.
     * @param bool   $handled   Set to true when the conversion succeeded.
     * @return mixed
     */
    private function cast_converted_type( mixed $value, string $type_name, bool &$handled ): mixed {
        $result  = $this->cast_object_type( $value, $type_name );
        $handled = null !== $result;
        if ( ! $handled ) {
            $result = $this->cast_scalar_type( $value, $type_name, $handled );
        }

        return $result;
    }

    /**
     * Cast to DateTimeInterface, Money or enum types.
     *
     * @param mixed  $value     Raw value.
     * @param string $type_name Target type name.
     * @return DateTimeInterface|Money|UnitEnum|null Null when the value cannot be cast.
     */
    private function cast_object_type( mixed $value, string $type_name ): DateTimeInterface|Money|UnitEnum|null {
        try {
            $result = match ( true ) {
                is_string( $value ) && is_a( $type_name, DateTimeInterface::class, true ) => $this->create_date( $value, $type_name ),
                Money::class === $type_name && is_array( $value ) && isset( $value['cents'] ) => $this->create_money( $value ),
                is_a( $type_name, BackedEnum::class, true ) && ( is_string( $value ) || is_int( $value ) ) => $type_name::tryFrom( $value ),
                is_a( $type_name, UnitEnum::class, true ) && is_string( $value ) => $this->find_enum_case( $type_name, $value ),
                default => null,
            };
        } catch ( Throwable ) {
            $result = null;
        }

        return $result;
    }

    /**
     * Create Money from a normalised array, rejecting inexact cents.
     *
     * @param array<string, mixed> $value Normalised money.
     * @return Money|null
     */
    private function create_money( array $value ): ?Money {
        $cents = $this->to_int( $value['cents'] ?? null );

        return null === $cents ? null : Money::from_cents( $cents, $value['currency'] ?? null );
    }

    /**
     * Create a date of the requested class, preferring the lossless serializer format.
     *
     * @param string $value     Date string.
     * @param string $type_name Requested DateTimeInterface type.
     * @return DateTimeInterface|null
     */
    private function create_date( string $value, string $type_name ): ?DateTimeInterface {
        $date_class = ( DateTimeInterface::class === $type_name || ! class_exists( $type_name ) ) ? DateTimeImmutable::class : $type_name;

        return $this->parse_date( $value, $date_class );
    }

    /**
     * Find a pure enum case by name.
     *
     * @param string $type_name Enum class name.
     * @param string $name      Case name.
     * @return UnitEnum|null
     */
    private function find_enum_case( string $type_name, string $name ): ?UnitEnum {
        $constant = $type_name . '::' . $name;
        $case     = defined( $constant ) ? constant( $constant ) : null;

        return $case instanceof $type_name && $case instanceof UnitEnum ? $case : null;
    }

    /**
     * Convert to int only when exact: digit strings and whole floats inside the int range.
     *
     * @param mixed $value Raw value.
     * @return int|null
     */
    private function to_int( mixed $value ): ?int {
        return match ( true ) {
            is_int( $value )    => $value,
            is_string( $value ) => 1 === preg_match( '/^-?\d+\z/', $value ) ? filter_var( $value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE ) : null,
            is_float( $value )  => ( $value >= -9.2233720368547758E+18 && $value < 9.2233720368547758E+18 && floor( $value ) === $value ) ? (int) $value : null,
            default             => null,
        };
    }

    /**
     * Cast to scalar types using strict, lossless conversions only.
     *
     * @param mixed  $value     Raw value.
     * @param string $type_name Target type name.
     * @param bool   $handled   Set to true when the conversion succeeded.
     * @return mixed
     */
    private function cast_scalar_type( mixed $value, string $type_name, bool &$handled ): mixed {
        $result = match ( $type_name ) {
            'int'    => $this->to_int( $value ),
            'float'  => $this->to_float( $value ),
            'string' => is_int( $value ) ? (string) $value : null,
            'bool'   => in_array( $value, self::BOOL_VALUES, true ) ? in_array( $value, array( 1, '1', 'true' ), true ) : null,
            default  => null,
        };
        $handled = null !== $result;

        return $result;
    }

    /**
     * Convert to float only when exact: safe-range ints and finite numeric strings without whitespace.
     *
     * @param mixed $value Raw value.
     * @return float|null
     */
    private function to_float( mixed $value ): ?float {
        $safe_int = is_int( $value ) && abs( $value ) <= self::MAX_SAFE_FLOAT_INT;
        $numeric  = is_string( $value ) && is_numeric( $value ) && trim( $value ) === $value && is_finite( (float) $value );

        return $safe_int || $numeric ? (float) $value : null;
    }
}
