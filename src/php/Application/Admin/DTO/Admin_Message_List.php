<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\DTO;

/** Ordered message lines; legacy text and coded messages may occur together. */
final readonly class Admin_Message_List {
    /**
     * @param list<string|Admin_Message_Item> $lines Message lines.
     */
    public function __construct( public array $lines ) {
    }
}
