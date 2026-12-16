<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Events;

use BackedEnum;
use DateTimeImmutable;
use DateTimeInterface;
use Racketmanager\Domain\Value_Objects\Money;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;
use ReflectionUnionType;
use Throwable;
use UnitEnum;

/**
 * Casts payload values to constructor parameter types and normalises event values for JSON.
 *
 * @internal
 */
final class Domain_Event_Value_Caster {

    /**
     * Largest integer magnitude a float represents exactly (2^53).
     */
    private const int MAX_SAFE_FLOAT_INT = 9007199254740992;

    /**
     * Raw values that convert losslessly to bool.
     */
    private const array BOOL_VALUES = array( 0, 1, '0', '1', 'true', 'false' );

    /**
     * @param Domain_Event_Date_Codec $date_codec Formats and parses event dates.
     */
    public function __construct( private readonly Domain_Event_Date_Codec $date_codec ) {
    }

    /**
     * Normalise values for JSON encoding.
     *
     * @param mixed $value Value to normalize.
     * @return mixed
     */
    public function normalize( mixed $value ): mixed {
        return match ( true ) {
            $value instanceof DateTimeInterface => $this->date_codec->format( $value ),
            $value instanceof Money             => array(
                'cents'    => $value->get_cents(),
                'currency' => $value->get_currency()->value,
            ),
            $value instanceof BackedEnum        => $value->value,
            $value instanceof UnitEnum          => $value->name,
            is_array( $value )                  => array_map( fn( $v ) => $this->normalize( $v ), $value ),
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
    public function cast_for_parameter( mixed $value, ReflectionParameter $parameter, bool &$valid, mixed $tag = null ): mixed {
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

        return $this->date_codec->parse( $value, $date_class );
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
