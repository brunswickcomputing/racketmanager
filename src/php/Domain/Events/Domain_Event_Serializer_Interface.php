<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Events;

/**
 * Interface for serializing and deserializing domain events to/from JSON.
 */
interface Domain_Event_Serializer_Interface {
    /**
     * Serialize a domain event into a typed JSON string envelope.
     *
     * @param Domain_Event_Interface $event The event to serialize.
     * @return string JSON representation of the event envelope.
     */
    public function serialize( Domain_Event_Interface $event ): string;

    /**
     * Deserialize a JSON envelope string or array payload into a domain event.
     *
     * @param string|array<string, mixed> $payload Serialized JSON string or parsed payload array.
     * @return Domain_Event_Interface|null Reconstructed domain event, or null if invalid or unsupported.
     */
    public function deserialize( string|array $payload ): ?Domain_Event_Interface;
}
