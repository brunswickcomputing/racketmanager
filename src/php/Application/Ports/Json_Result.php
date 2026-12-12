<?php
declare( strict_types=1 );
/**
 * Transport-agnostic JSON response result
 *
 * @package RacketManager
 * @subpackage Application/Ports
 */

namespace Racketmanager\Application\Ports;

/**
 * Pure response result (content, status code and headers).
 */
final readonly class Json_Result {
    /**
     * Constructor.
     *
     * @param mixed    $content     Response content.
     * @param int|null $status_code HTTP status code.
     * @param array    $headers     Response headers.
     */
    public function __construct(
        public mixed $content,
        public ?int $status_code = null,
        public array $headers = []
    ) {
    }

    /**
     * Get content.
     *
     * @return mixed
     */
    public function get_content(): mixed {
        return $this->content;
    }

    /**
     * Get status code.
     *
     * @return int|null
     */
    public function get_status_code(): ?int {
        return $this->status_code;
    }

    /**
     * Get headers.
     *
     * @return array
     */
    public function get_headers(): array {
        return $this->headers;
    }
}
