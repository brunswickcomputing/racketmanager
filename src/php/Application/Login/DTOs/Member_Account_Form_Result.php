<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Login\DTOs;

use Racketmanager\Application\Auth\Auth_Error;

/**
 * Result DTO returned by Get_Member_Account_Form_Handler.
 */
final readonly class Member_Account_Form_Result {
    /**
     * Constructor.
     *
     * @param array<string, mixed> $vars          Template variables.
     * @param string|null          $raw_html      Pre-rendered HTML, when any.
     * @param Auth_Error|null      $notice        Notice code mapped to text by the adapter.
     * @param string|null          $template      Template name.
     * @param string|null          $template_type Template type.
     */
    public function __construct(
        public array $vars = [],
        public ?string $raw_html = null,
        public ?Auth_Error $notice = null,
        public ?string $template = 'form-member-account',
        public ?string $template_type = 'form'
    ) {}

    /**
     * Result carrying raw HTML.
     *
     * @param string $html HTML.
     *
     * @return self
     */
    public static function html( string $html ): self {
        return new self( raw_html: $html, template: null, template_type: null );
    }

    /**
     * Result carrying a notice code.
     *
     * @param Auth_Error $notice Notice code.
     *
     * @return self
     */
    public static function notice( Auth_Error $notice ): self {
        return new self( template: null, template_type: null, notice: $notice );
    }

    /**
     * Result rendering a template.
     *
     * @param string               $template      Template name.
     * @param array<string, mixed> $vars          Template variables.
     * @param string|null          $template_type Template type.
     *
     * @return self
     */
    public static function template( string $template, array $vars = [], ?string $template_type = 'form' ): self {
        return new self( vars: $vars, template: $template, template_type: $template_type );
    }

    /**
     * Whether the result is raw HTML.
     *
     * @return bool
     */
    public function is_raw_html(): bool {
        return null !== $this->raw_html;
    }

    /**
     * Whether the result is an error.
     *
     * @return bool
     */
    public function is_error(): bool {
        return false;
    }
}
