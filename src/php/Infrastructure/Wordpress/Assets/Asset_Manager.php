<?php
/**
 * Asset Manager
 *
 * @package RacketManager
 * @subpackage Infrastructure/Wordpress/Assets
 */

declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Assets;

use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;

/**
 * Manages registration, enqueuing, localisation, and URL resolution for scripts and styles.
 */
class Asset_Manager {

    private ?string $base_url;
    private ?string $base_path;
    private ?string $version;
    private bool $portal_styles_loaded  = false;
    private bool $portal_scripts_loaded = false;
    private const string MODAL_CSS      = 'dist/css/modal.css';

    /**
     * Constructor
     *
     * @param Http_Request_Interface $request   HTTP request abstraction.
     * @param ?string                $base_url  Plugin base URL. If null, falls back to RACKETMANAGER_URL constant.
     * @param ?string                $base_path Plugin base filesystem path. If null, falls back to RACKETMANAGER_PATH constant.
     * @param ?string                $version   Plugin version. If null, falls back to RACKETMANAGER_VERSION constant.
     */
    public function __construct(
        private readonly Http_Request_Interface $request,
        ?string $base_url = null,
        ?string $base_path = null,
        ?string $version = null
    ) {
        $this->base_url  = $base_url;
        $this->base_path = $base_path;
        $this->version   = $version;
    }

    /**
     * Resolve an asset URL, preferring a `.min` variant when not in debug mode and when the file exists.
     *
     * @param string $relative_path Plugin-relative path, e.g. 'dist/js/racketmanager.js'.
     * @param bool   $prefer_min    Whether to prefer minified variant in non-debug mode.
     * @return string
     */
    public function get_asset_url( string $relative_path, bool $prefer_min = true ): string {
        $is_debug = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) || ( defined( 'WP_DEBUG' ) && WP_DEBUG );
        $base_url = $this->get_base_url();
        $full_url = rtrim( $base_url, '/' ) . '/' . ltrim( $relative_path, '/' );

        if ( $prefer_min && ! $is_debug ) {
            $dot_pos = strrpos( $relative_path, '.' );
            if ( false !== $dot_pos ) {
                $min_relative = substr( $relative_path, 0, $dot_pos ) . '.min' . substr( $relative_path, $dot_pos );
                $base_path    = $this->get_base_path();
                $min_path     = rtrim( $base_path, '/' ) . '/' . ltrim( $min_relative, '/' );
                if ( file_exists( $min_path ) ) {
                    return rtrim( $base_url, '/' ) . '/' . ltrim( $min_relative, '/' );
                }
            }
        }

        return $full_url;
    }

    /**
     * Enqueue and register frontend scripts, inline configs, and localisation.
     *
     * @param string $currency_code Currency code for JavaScript localisation.
     */
    public function load_frontend_scripts( string $currency_code = 'GBP' ): void {
        if ( $this->is_portal_request() ) {
            $this->load_portal_scripts( $currency_code );
            return;
        }

        $this->enqueue_core_frontend_scripts( $currency_code );
        $this->print_legacy_frontend_l10n();
    }

    /**
     * Whether WordPress has routed this request to a management portal page.
     */
    public function is_portal_request(): bool {
        return (bool) get_query_var( 'rm_manage' );
    }

    /**
     * Enqueue portal scripts and attach localisation to the head config script.
     *
     * @param string $currency_code Currency code for JavaScript localisation.
     */
    public function load_portal_scripts( string $currency_code = 'GBP' ): void {
        if ( ! $this->is_portal_request() || $this->portal_scripts_loaded ) {
            return;
        }

        $this->portal_scripts_loaded = true;
        wp_register_script( 'racketmanager-bootstrap', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js', array(), $this->get_version(), false );
        wp_enqueue_script( 'racketmanager-bootstrap' );
        $this->enqueue_core_frontend_scripts( $currency_code );
        wp_add_inline_script( 'racketmanager-config', 'window.RacketManagerAjaxL10n = ' . wp_json_encode( $this->get_portal_l10n_data() ) . ';' );
    }

    /**
     * Administrative localisation required by management templates on the frontend.
     *
     * @return array<string, string>
     */
    private function get_portal_l10n_data(): array {
        return array(
            'blogUrl'                    => function_exists( 'get_bloginfo' ) ? get_bloginfo( 'wpurl' ) : home_url(),
            'requestUrl'                 => admin_url( 'admin-ajax.php' ),
            'pluginUrl'                  => rtrim( $this->get_base_url(), '/' ) . '/assets',
            'manualPointRuleDescription' => __( 'Order: win, win overtime, tie, loss, loss overtime', 'racketmanager' ),
            'Edit'                       => __( 'Edit', 'racketmanager' ),
            'Post'                       => __( 'Post', 'racketmanager' ),
            'Save'                       => __( 'Save', 'racketmanager' ),
            'Cancel'                     => __( 'Cancel', 'racketmanager' ),
            'pleaseWait'                 => __( 'Please wait...', 'racketmanager' ),
            'Delete'                     => __( 'Delete', 'racketmanager' ),
            'Yellow'                     => __( 'Yellow', 'racketmanager' ),
            'Red'                        => __( 'Red', 'racketmanager' ),
            'Yellow_Red'                 => __( 'Yellow/Red', 'racketmanager' ),
            'Insert'                     => __( 'Insert', 'racketmanager' ),
            'InsertPlayer'               => __( 'Insert Player', 'racketmanager' ),
            'Revisions'                  => __( 'Page Revisions', 'racketmanager' ),
            'Time'                       => __( 'Insert time', 'racketmanager' ),
            'Options'                    => __( 'Options', 'racketmanager' ),
        );
    }

    /**
     * Shared frontend configuration printed by WordPress ahead of the module.
     *
     * @param string $currency_code Currency code for JavaScript localisation.
     */
    private function enqueue_core_frontend_scripts( string $currency_code ): void {
        $javascript_locale = str_replace( '_', '-', function_exists( 'get_locale' ) ? get_locale() : 'en_US' );
        $module_handle     = 'racketmanager-module';
        $module_src        = $this->get_asset_url( 'dist/js/racketmanager.js' );
        $version           = $this->get_version();

        // Register a regular script JUST for the inline config.
        wp_register_script(
            'racketmanager-config',
            false,
            [],
            $version,
            false
        );
        wp_enqueue_script( 'racketmanager-config' );

        // Add ajax_var to the config script.
        wp_add_inline_script(
            'racketmanager-config',
            'window.ajax_var = ' . wp_json_encode(
                array(
                    'url'        => admin_url( 'admin-ajax.php' ),
                    'ajax_nonce' => wp_create_nonce( 'ajax-nonce' ),
                )
            ) . ';'
        );

        // Register and enqueue JS module AFTER the config.
        wp_register_script_module( $module_handle, $module_src, array(), $version );
        wp_enqueue_script_module( $module_handle );

        // Add locale config.
        $config = array(
            'currency' => $currency_code,
            'locale'   => $javascript_locale,
        );
        wp_add_inline_script( 'racketmanager-config', 'window.locale_var = ' . wp_json_encode( $config ) . ';' );

        // Enqueue zxcvbn-async for native password strength calculation without jQuery.
        wp_enqueue_script( 'zxcvbn-async' );

        $pws_l10n = array(
            'empty'    => __( 'But... it\'s empty!', 'racketmanager' ),
            'short'    => __( 'Too short!', 'racketmanager' ),
            'bad'      => __( 'Not even close!', 'racketmanager' ),
            'good'     => __( 'You are getting closer...', 'racketmanager' ),
            'strong'   => __( 'Now, that\'s a password!', 'racketmanager' ),
            'mismatch' => __( 'They are completely different, come on!', 'racketmanager' ),
        );
        wp_add_inline_script( 'racketmanager-config', 'window.pwsL10n = ' . wp_json_encode( $pws_l10n ) . ';' );
    }

    /**
     * Retain the legacy localisation output on ordinary frontend requests.
     */
    private function print_legacy_frontend_l10n(): void {
        ?>
    <script type="text/javascript">
    //<![CDATA[
    RacketManagerAjaxL10n = {
        blogUrl: "<?php bloginfo( 'wpurl' ); ?>",
        pluginUrl: "<?php echo esc_url( $this->get_base_url() ); ?>",
        requestUrl: "<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>",
        Edit: "<?php esc_html_e( 'Edit', 'racketmanager' ); ?>",
        Post: "<?php esc_html_e( 'Post', 'racketmanager' ); ?>",
        Save: "<?php esc_html_e( 'Save', 'racketmanager' ); ?>",
        Cancel: "<?php esc_html_e( 'Cancel', 'racketmanager' ); ?>",
        pleaseWait: "<?php esc_html_e( 'Please wait...', 'racketmanager' ); ?>",
        Revisions: "<?php esc_html_e( 'Page Revisions', 'racketmanager' ); ?>",
        Time: "<?php esc_html_e( 'Insert time', 'racketmanager' ); ?>",
        Options: "<?php esc_html_e( 'Options', 'racketmanager' ); ?>",
        Delete: "<?php esc_html_e( 'Delete', 'racketmanager' ); ?>"
    }
    //]]>
    </script>
        <?php
    }

    /**
     * Enqueue and register frontend styles.
     */
    public function load_frontend_styles(): void {
        if ( $this->is_portal_request() ) {
            $this->load_portal_styles();
            return;
        }

        $version = $this->get_version();

        wp_enqueue_style( 'racketmanager-print', $this->get_asset_url( 'dist/css/print.css' ), false, $version, 'print' );
        wp_enqueue_style( 'racketmanager-modal', $this->get_asset_url( self::MODAL_CSS ), false, $version, 'screen' );
        wp_enqueue_style( 'racketmanager', $this->get_asset_url( 'dist/css/style.css' ), false, $version, 'screen' );
    }

    /**
     * Enqueue administrative styles only for routed portal requests.
     */
    public function load_portal_styles(): void {
        if ( ! $this->is_portal_request() || $this->portal_styles_loaded ) {
            return;
        }

        $this->portal_styles_loaded = true;
        $version                    = $this->get_version();
        wp_enqueue_style( 'racketmanager-bootstrap', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css', false, $version, 'screen' );
        wp_enqueue_style( 'racketmanager-admin', $this->get_asset_url( 'dist/css/admin.css' ), false, $version, 'screen' );
        wp_enqueue_style( 'racketmanager-modal', $this->get_asset_url( self::MODAL_CSS ), false, $version, 'screen' );
        wp_enqueue_style( 'racketmanager', $this->get_asset_url( 'dist/css/style.css' ), false, $version, 'screen' );
        wp_enqueue_style( 'racketmanager-print', $this->get_asset_url( 'dist/css/print.css' ), false, $version, 'print' );
    }

    /**
     * Enqueue and register admin scripts, widgets, and localisation.
     *
     * @param ?string $hook Optional current admin page hook.
     */
    public function load_admin_scripts( ?string $hook = null ): void {
        unset( $hook );
        $screen       = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        $page_param   = $this->request->query_value( 'page' );
        $page         = is_string( $page_param ) ? sanitize_text_field( wp_unslash( $page_param ) ) : '';
        $is_rm_page   = ( '' !== $page && str_starts_with( $page, 'racketmanager' ) );
        $is_post_edit = $screen && in_array( $screen->base ?? '', array( 'post', 'post-new', 'post.php', 'post-new.php' ), true );

        // If not a RacketManager admin page or post editor (for meta box), do nothing.
        if ( ! $is_rm_page && ! $is_post_edit ) {
            return;
        }

        // Common localisation data.
        $l10n = array(
            'url'        => admin_url( 'admin-ajax.php' ),
            'ajax_nonce' => wp_create_nonce( 'ajax-nonce' ),
        );

        $version = $this->get_version();

        // Bootstrap only on plugin pages.
        if ( $is_rm_page ) {
            wp_register_script( 'racketmanager-bootstrap', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js', array(), $version, false );
            wp_enqueue_script( 'racketmanager-bootstrap' );
        }

        // Admin AJAX helpers – required by meta box and many pages.
        wp_register_script(
            'racketmanager-admin-ajax',
            $this->get_asset_url( 'dist/js/admin/ajax.js' ),
            array(),
            $version,
            false
        );
        wp_enqueue_script( 'racketmanager-admin-ajax' );
        wp_localize_script( 'racketmanager-admin-ajax', 'ajax_var', $l10n );

        // Functions bundle – only needed on plugin pages (UI widgets, handlers).
        if ( $is_rm_page ) {
            wp_register_script(
                'racketmanager-admin-functions',
                $this->get_asset_url( 'dist/js/admin/functions.js' ),
                array( 'racketmanager-admin-ajax' ),
                $version,
                false
            );
            wp_enqueue_script( 'racketmanager-admin-functions' );
            wp_localize_script( 'racketmanager-admin-functions', 'ajax_var', $l10n );

            // Small utilities used by many admin templates (e.g. Racketmanager.checkAll).
            wp_register_script(
                'racketmanager-admin-utils',
                $this->get_asset_url( 'dist/js/admin/utils.js' ),
                array(),
                $version,
                false
            );
            wp_enqueue_script( 'racketmanager-admin-utils' );
        }

        // Draggable interactions – only on tournaments / cups page.
        if ( $is_rm_page && ( 'racketmanager-tournaments' === $page || 'racketmanager-cups' === $page ) ) {
            wp_register_script(
                'racketmanager-admin-draggable',
                $this->get_asset_url( 'dist/js/admin/draggable.js' ),
                array(),
                $version,
                true
            );
            wp_enqueue_script( 'racketmanager-admin-draggable' );
        }

        // Keep legacy inline i18n for specific strings.
        ?>
        <script type='text/javascript'>
        //<!--<![CDATA[-->
        window.RacketManagerAjaxL10n = {
            requestUrl: "<?php bloginfo( 'wpurl' ); ?>/wp-admin/admin-ajax.php",
            manualPointRuleDescription: "<?php esc_html_e( 'Order: win, win overtime, tie, loss, loss overtime', 'racketmanager' ); ?>",
            pluginUrl: "<?php echo esc_url( rtrim( $this->get_base_url(), '/' ) . '/assets' ); ?>",
            Edit: "<?php esc_html_e( 'Edit', 'racketmanager' ); ?>",
            Post: "<?php esc_html_e( 'Post', 'racketmanager' ); ?>",
            Save: "<?php esc_html_e( 'Save', 'racketmanager' ); ?>",
            Cancel: "<?php esc_html_e( 'Cancel', 'racketmanager' ); ?>",
            pleaseWait: "<?php esc_html_e( 'Please wait...', 'racketmanager' ); ?>",
            Delete: "<?php esc_html_e( 'Delete', 'racketmanager' ); ?>",
            Yellow: "<?php esc_html_e( 'Yellow', 'racketmanager' ); ?>",
            Red: "<?php esc_html_e( 'Red', 'racketmanager' ); ?>",
            Yellow_Red: "<?php esc_html_e( 'Yellow/Red', 'racketmanager' ); ?>",
            Insert: "<?php esc_html_e( 'Insert', 'racketmanager' ); ?>",
            InsertPlayer: "<?php esc_html_e( 'Insert Player', 'racketmanager' ); ?>"
        }
        //<!--]]>-->
        </script>
        <?php
    }

    /**
     * Enqueue and register admin styles.
     */
    public function load_admin_styles(): void {
        $version = $this->get_version();

        wp_enqueue_style( 'racketmanager-bootstrap', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css', false, $version, 'screen' );
        wp_enqueue_style( 'racketmanager', $this->get_asset_url( 'dist/css/admin.css' ), false, $version, 'screen' );
        wp_enqueue_style( 'racketmanager-modal', $this->get_asset_url( self::MODAL_CSS ), false, $version, 'screen' );
    }

    /**
     * Get plugin base URL.
     *
     * @return string
     */
    public function get_base_url(): string {
        if ( null !== $this->base_url ) {
            return $this->base_url;
        }

        return defined( 'RACKETMANAGER_URL' ) ? RACKETMANAGER_URL : '';
    }

    /**
     * Get plugin base filesystem path.
     *
     * @return string
     */
    public function get_base_path(): string {
        if ( null !== $this->base_path ) {
            return $this->base_path;
        }

        return defined( 'RACKETMANAGER_PATH' ) ? RACKETMANAGER_PATH : '';
    }

    /**
     * Get plugin version.
     *
     * @return string
     */
    public function get_version(): string {
        if ( null !== $this->version ) {
            return $this->version;
        }

        return defined( 'RACKETMANAGER_VERSION' ) ? RACKETMANAGER_VERSION : '1.0.0';
    }
}
