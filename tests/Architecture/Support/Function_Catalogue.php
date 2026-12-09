<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Architecture\Support;

/**
 * Catalogue of known functions available to templates:
 *  - PHP internal functions (from get_defined_functions()['internal']);
 *  - WordPress core functions tokenised from vendor/php-stubs/wordpress-stubs;
 *  - Plugin functions declared in scanned production files.
 *
 * Used by Rule_Evaluator to validate Rule_Kind::UNRESOLVED_FUNCTION_CALL.
 */
final class Function_Catalogue {
    public const string WORDPRESS_STUBS_RELATIVE_PATH = 'vendor/php-stubs/wordpress-stubs/wordpress-stubs.php';

    /** @var ?array<string, true> Memoised WordPress functions keyed by lowercase name. */
    private static ?array $wordpress_functions_cache = null;

    /** @var ?array<string, true> Memoised PHP internal functions keyed by lowercase name. */
    private static ?array $php_functions_cache = null;

    /** @var array<string, true> Keyed by lowercase function name. */
    private array $php_functions;

    /** @var array<string, true> Keyed by lowercase function name. */
    private array $wordpress_functions;

    /** @var array<string, true> Keyed by lowercase function name. */
    private array $plugin_functions;

    /**
     * @param array<string|int, mixed> $php_functions
     * @param array<string|int, mixed> $wordpress_functions
     * @param array<string|int, mixed> $plugin_functions
     */
    public function __construct(
        array $php_functions = [],
        array $wordpress_functions = [],
        array $plugin_functions = [],
    ) {
        $this->php_functions       = self::normalise_lookup_map( $php_functions );
        $this->wordpress_functions = self::normalise_lookup_map( $wordpress_functions );
        $this->plugin_functions    = self::normalise_lookup_map( $plugin_functions );
    }

    /**
     * Build the catalogue for the given files, or the full plugin tree when omitted.
     *
     * @param ?array<string, Source_File> $files
     */
    public static function from_files( ?array $files = null, ?string $stubs_path = null ): self {
        $php = self::php_internal_functions();
        $wp  = self::wordpress_stubs_functions( $stubs_path );

        $declared = [];
        $production_files = Source_Scanner::scan_plugin();
        foreach ( $production_files as $file ) {
            foreach ( $file->declared_functions as $func ) {
                $declared[ strtolower( $func ) ] = true;
            }
        }

        $root           = Source_Scanner::plugin_root();
        $main_file_path = $root . '/racketmanager.php';
        if ( file_exists( $main_file_path ) ) {
            $main_file = Source_Scanner::scan_file( $main_file_path, 'racketmanager.php' );
            foreach ( $main_file->declared_functions as $func ) {
                $declared[ strtolower( $func ) ] = true;
            }
        }

        if ( null !== $files ) {
            foreach ( $files as $file ) {
                foreach ( $file->declared_functions as $func ) {
                    $declared[ strtolower( $func ) ] = true;
                }
            }
        }

        return new self( $php, $wp, $declared );
    }

    /**
     * @return array<string, true>
     */
    public static function php_internal_functions(): array {
        if ( null === self::$php_functions_cache ) {
            $internal = get_defined_functions()['internal'] ?? [];
            self::$php_functions_cache = array_fill_keys( array_map( 'strtolower', $internal ), true );
        }

        return self::$php_functions_cache;
    }

    /**
     * @return array<string, true>
     */
    public static function wordpress_stubs_functions( ?string $stubs_path = null ): array {
        if ( null !== $stubs_path ) {
            return self::parse_wordpress_stubs( $stubs_path );
        }

        if ( null === self::$wordpress_functions_cache ) {
            $path = Source_Scanner::plugin_root() . '/' . self::WORDPRESS_STUBS_RELATIVE_PATH;
            self::$wordpress_functions_cache = self::parse_wordpress_stubs( $path );
        }

        return self::$wordpress_functions_cache;
    }

    /**
     * Parse function declarations from a WordPress stubs file using Source_Scanner.
     *
     * @return array<string, true>
     * @throws \RuntimeException If the stubs file is missing or unreadable.
     */
    public static function parse_wordpress_stubs( string $path ): array {
        if ( ! file_exists( $path ) || ! is_readable( $path ) ) {
            throw new \RuntimeException(
                sprintf(
                    'WordPress stubs file not found or unreadable at "%s". Run `composer install` (with dev dependencies) to install php-stubs/wordpress-stubs.',
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal test suite exception.
                    $path
                )
            );
        }

        $source_file = Source_Scanner::scan_file( $path );
        $functions   = [];
        foreach ( $source_file->declared_functions as $func ) {
            $functions[ strtolower( $func ) ] = true;
        }

        return $functions;
    }

    /**
     * Tokenise/parse function declarations from a WordPress stubs file.
     *
     * @return array<string, true>
     * @throws \RuntimeException If the stubs file is missing or unreadable.
     */
    public static function tokenize_wordpress_stubs( string $path ): array {
        return self::parse_wordpress_stubs( $path );
    }

    /**
     * Whether a function call is resolved against the catalogue or the allowlist.
     *
     * @param string            $name     Namespace-resolved name from Source_File fact.
     * @param ?string           $fallback Global name an unqualified call inside a namespace falls back to.
     * @param array<int,string> $allow    Allowlisted function names (case-insensitive).
     */
    public function is_resolved( string $name, ?string $fallback = null, array $allow = [] ): bool {
        $name_lower = strtolower( $name );

        if ( isset( $this->plugin_functions[ $name_lower ] ) ) {
            return true;
        }

        $allow_set = self::normalise_lookup_map( $allow );
        if ( isset( $allow_set[ $name_lower ] ) ) {
            return true;
        }

        if ( null !== $fallback ) {
            $fallback_lower = strtolower( $fallback );
            return isset( $this->plugin_functions[ $fallback_lower ] )
                || isset( $this->php_functions[ $fallback_lower ] )
                || isset( $this->wordpress_functions[ $fallback_lower ] )
                || isset( $allow_set[ $fallback_lower ] );
        }

        return isset( $this->php_functions[ $name_lower ] )
            || isset( $this->wordpress_functions[ $name_lower ] );
    }

    public static function reset_cache(): void {
        self::$wordpress_functions_cache = null;
        self::$php_functions_cache       = null;
    }

    /**
     * Convert either a list of strings or an associative map to a lowercase-keyed lookup map.
     *
     * @param array<string|int, mixed> $items
     * @return array<string, true>
     */
    private static function normalise_lookup_map( array $items ): array {
        $map = [];
        foreach ( $items as $key => $value ) {
            if ( is_string( $key ) && ( true === $value || 1 === $value ) ) {
                $map[ strtolower( $key ) ] = true;
            } elseif ( is_string( $value ) && '' !== $value ) {
                $map[ strtolower( $value ) ] = true;
            }
        }

        return $map;
    }
}
