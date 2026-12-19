<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\DTO;

/** A message code and its scalar formatting values, without presentation text. */
final readonly class Admin_Message_Item {
    /**
     * @param Admin_Message              $code Message code.
     * @param array<string, scalar|null> $context Scalar context.
     */
    public function __construct(
        public Admin_Message $code,
        public array $context = array(),
    ) {
    }
}
