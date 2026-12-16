<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Events;

use DateTimeImmutable;
use JsonException;
use Racketmanager\Domain\Events\Domain_Event_Interface;
use Racketmanager\Domain\Events\Domain_Event_Serializer_Interface;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use Throwable;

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
     * @param array<int|string, class-string<Domain_Event_Interface>> $custom_allowed_events Optional custom allowed events list.
     */
    public function __construct( array $custom_allowed_events = array() ) {
        $defaults = array(
            \Racketmanager\Domain\Club\Events\Club_Player_Registered_Event::class,
            \Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event::class,
            \Racketmanager\Domain\Competition\Events\Competition_Season_Cascaded_Event::class,
            \Racketmanager\Domain\Fixture\Events\Fixture_Date_Changed_Event::class,
            \Racketmanager\Domain\Fixture\Events\Fixture_Result_Approval_Chased_Event::class,
            \Racketmanager\Domain\Fixture\Events\Fixture_Result_Chased_Event::class,
            \Racketmanager\Domain\Fixture\Events\Fixture_Teams_Determined_Event::class,
            \Racketmanager\Domain\Fixture\Events\Fixture_Result_Finalized_Event::class,
            \Racketmanager\Domain\Fixture\Events\Fixture_Result_Recorded_Event::class,
            \Racketmanager\Domain\Fixture\Events\Fixture_Scheduled_Event::class,
            \Racketmanager\Domain\Fixture\Events\Team_Withdrawn_From_Fixture_Event::class,
            \Racketmanager\Domain\Finance\Events\Invoice_Issued_Event::class,
            \Racketmanager\Domain\Tournament\Events\Tournament_Entry_Accepted_Event::class,
            \Racketmanager\Domain\Tournament\Events\Tournament_Entry_Submitted_Event::class,
            \Racketmanager\Domain\Tournament\Events\Tournament_Entry_Withdrawn_Event::class,
            \Racketmanager\Domain\Tournament\Events\Tournament_Partner_Removed_Event::class,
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
     * Envelope structure:
     * {
     *   "event_class": "...",
     *   "event_version": 1,
     *   "occurred_on": "2026-12-09T10:47:00+00:00",
     *   "payload": { ... }
     * }
     *
     * @param Domain_Event_Interface $event The domain event to serialize.
     * @return string
     * @throws JsonException When JSON encoding fails.
     */
    public function serialize( Domain_Event_Interface $event ): string {
        $reflection = new ReflectionClass( $event );
        $properties = array();

        foreach ( $reflection->getProperties() as $property ) {
            $name = $property->getName();
            if ( 'occurred_on' === $name ) {
                continue;
            }

            $value               = $property->getValue( $event );
            $properties[ $name ] = $this->normalize_value( $value );
        }

        $occurred_on = $event->get_occurred_on()->format( 'Y-m-d\TH:i:s.uP' );

        $envelope = array(
            'event_class'   => $event::class,
            'event_version' => 1,
            'occurred_on'   => $occurred_on,
            'payload'       => $properties,
        );

        // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Domain event serializer uses native json_encode with unescaped slashes/unicode and strict error throwing.
        return json_encode( $envelope, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE );
    }

    /**
     * Deserialize a JSON envelope string or array payload into a domain event.
     *
     * @param string|array<string, mixed> $payload Serialized JSON string or parsed payload array.
     * @return Domain_Event_Interface|null
     */
    public function deserialize( string|array $payload ): ?Domain_Event_Interface {
        $envelope = is_string( $payload ) ? json_decode( $payload, true ) : $payload;

        if ( ! is_array( $envelope ) ) {
            return null;
        }

        $event_class = $envelope['event_class'] ?? null;
        if ( ! is_string( $event_class ) || ! $this->is_allowed( $event_class ) ) {
            return null;
        }

        $fqcn = $this->allowed_events[ $event_class ];
        if ( ! class_exists( $fqcn ) || ! is_subclass_of( $fqcn, Domain_Event_Interface::class ) ) {
            return null;
        }

        $event_payload = $envelope['payload'] ?? array();
        if ( ! is_array( $event_payload ) ) {
            return null;
        }

        $occurred_on = null;
        if ( isset( $envelope['occurred_on'] ) && is_string( $envelope['occurred_on'] ) ) {
            try {
                $occurred_on = new DateTimeImmutable( $envelope['occurred_on'] );
            } catch ( Throwable ) {
                $occurred_on = null;
            }
        }

        return $this->instantiate_event( $fqcn, $event_payload, $occurred_on );
    }

    /**
     * Instantiate event class using reflection and parameter resolution.
     *
     * @param string                 $fqcn        Event class name.
     * @param array<string, mixed>   $payload     Event parameters.
     * @param DateTimeImmutable|null $occurred_on Timestamp of the event.
     * @return Domain_Event_Interface|null
     */
    private function instantiate_event( string $fqcn, array $payload, ?DateTimeImmutable $occurred_on ): ?Domain_Event_Interface {
        try {
            $reflection  = new ReflectionClass( $fqcn );
            $constructor = $reflection->getConstructor();

            if ( null === $constructor ) {
                return $reflection->newInstance();
            }

            $arguments = array();
            foreach ( $constructor->getParameters() as $parameter ) {
                $name = $parameter->getName();

                if ( 'occurred_on' === $name ) {
                    $arguments[ $name ] = $occurred_on;
                    continue;
                }

                if ( array_key_exists( $name, $payload ) ) {
                    $arguments[ $name ] = $this->cast_value_for_parameter( $payload[ $name ], $parameter );
                } elseif ( $parameter->isDefaultValueAvailable() ) {
                    $arguments[ $name ] = $parameter->getDefaultValue();
                } elseif ( $parameter->allowsNull() ) {
                    $arguments[ $name ] = null;
                } else {
                    // Missing required parameter.
                    return null;
                }
            }

            /** @var Domain_Event_Interface */
            return $reflection->newInstanceArgs( $arguments );
        } catch ( Throwable ) {
            return null;
        }
    }

    /**
     * Normalize values for JSON encoding.
     *
     * @param mixed $value Value to normalize.
     * @return mixed
     */
    private function normalize_value( mixed $value ): mixed {
        if ( $value instanceof \DateTimeInterface ) {
            return $value->format( \DateTimeInterface::ATOM );
        }

        if ( $value instanceof \Racketmanager\Domain\Value_Objects\Money ) {
            return array(
                'cents'    => $value->get_cents(),
                'currency' => $value->get_currency()->value,
            );
        }

        if ( $value instanceof \UnitEnum ) {
            return $value instanceof \BackedEnum ? $value->value : $value->name;
        }

        if ( is_array( $value ) ) {
            $normalized = array();
            foreach ( $value as $k => $v ) {
                $normalized[ $k ] = $this->normalize_value( $v );
            }
            return $normalized;
        }

        return $value;
    }

    /**
     * Cast or convert a payload value according to parameter reflection type.
     *
     * @param mixed               $value     Raw value from payload.
     * @param ReflectionParameter $parameter Constructor parameter.
     * @return mixed
     */
    private function cast_value_for_parameter( mixed $value, ReflectionParameter $parameter ): mixed {
        if ( null === $value && $parameter->allowsNull() ) {
            return null;
        }

        $type = $parameter->getType();
        if ( $type instanceof ReflectionNamedType ) {
            $type_name = $type->getName();

            if ( DateTimeImmutable::class === $type_name && is_string( $value ) ) {
                try {
                    return new DateTimeImmutable( $value );
                } catch ( Throwable ) {
                    return null;
                }
            }

            if ( \Racketmanager\Domain\Value_Objects\Money::class === $type_name && is_array( $value ) && isset( $value['cents'] ) ) {
                try {
                    return \Racketmanager\Domain\Value_Objects\Money::from_cents(
                        (int) $value['cents'],
                        $value['currency'] ?? null
                    );
                } catch ( Throwable ) {
                    return null;
                }
            }

            if ( is_subclass_of( $type_name, \BackedEnum::class ) && ( is_string( $value ) || is_int( $value ) ) ) {
                try {
                    return $type_name::tryFrom( $value );
                } catch ( Throwable ) {
                    return null;
                }
            }

            if ( 'int' === $type_name && is_numeric( $value ) ) {
                return (int) $value;
            }

            if ( 'float' === $type_name && is_numeric( $value ) ) {
                return (float) $value;
            }

            if ( 'string' === $type_name && ( is_scalar( $value ) || ( is_object( $value ) && method_exists( $value, '__toString' ) ) ) ) {
                return (string) $value;
            }

            if ( 'bool' === $type_name ) {
                return (bool) $value;
            }

            if ( 'array' === $type_name && is_array( $value ) ) {
                return $value;
            }
        }

        // Handle union types if parameter accepts Money|int|null etc.
        if ( is_array( $value ) && isset( $value['cents'] ) ) {
            try {
                return \Racketmanager\Domain\Value_Objects\Money::from_cents(
                    (int) $value['cents'],
                    $value['currency'] ?? null
                );
            } catch ( Throwable ) {
                // Return raw value when casting to Money fails.
                return $value;
            }
        }

        return $value;
    }
}
