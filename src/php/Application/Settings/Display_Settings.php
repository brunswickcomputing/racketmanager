<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Settings;

/**
 * Display and colour settings value object.
 */
final readonly class Display_Settings {
    /**
     * @param array<string,mixed> $display Display section.
     * @param array<string,mixed> $colors  Colors section.
     */
    public function __construct(
        public array $display = array(),
        public array $colors = array()
    ) {
    }
}
