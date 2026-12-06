<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\DTO\Fixture;

/**
 * Data Transfer Object representing club information within a fixture team slot.
 */
class Fixture_Team_Club_DTO {
    public ?int $id          = null;
    public string $shortcode = '';

    /**
     * Initialises the object with an optional ID and shortcode.
     *
     * @param int|null $id The object ID, or null when unset.
     * @param string   $shortcode The shortcode value.
     *
     * @return void
     */
    public function __construct( ?int $id = null, string $shortcode = '' ) {
        $this->id        = $id;
        $this->shortcode = $shortcode;
    }
}
