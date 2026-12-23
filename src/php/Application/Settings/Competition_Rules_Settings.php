<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Settings;

/**
 * Competition rule settings for one section.
 */
final readonly class Competition_Rules_Settings {
    /**
     * @param array<string,mixed> $values Section values.
     */
    public function __construct( public array $values = array() ) {
    }

    /**
     * Get.
     *
     * @param string $key Value.
     * @param mixed  $default_value Value.
     * @return mixed
     */
    public function get( string $key, mixed $default_value = null ): mixed {
        return $this->values[ $key ] ?? $default_value;
    }
}
