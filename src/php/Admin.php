<?php
/**
 * RacketManager-Admin API: RacketManager-admin class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage RacketManager-Admin
 */

declare( strict_types=1 );

namespace Racketmanager;

use LogicException;
use Racketmanager\Admin\Admin_Match_Report;
use Racketmanager\Admin\Admin_Page_Router;
use Racketmanager\Infrastructure\Wordpress\Ajax\Admin_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Registry;
use Racketmanager\Infrastructure\Wordpress\Assets\Asset_Manager;
use Racketmanager\Infrastructure\Wordpress\Bootstrap\Plugin_Bootstrap;
use Racketmanager\Application\Player\Ports\Player_Rating_Scheduler_Interface;
use Racketmanager\Application\Player\Rating_Schedule_Outcome;
use Racketmanager\Exceptions\Rating_Schedule_Failed_Exception;
use Racketmanager\Services\Container\Simple_Container;
use Throwable;
use WP_Error;

/**
 * RacketManager administration functions
 * Class to implement RacketManager Administration panel
 *
 * @author Kolja Schleich
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage RacketManagerAdmin
 */
class Admin {

    /**
     * Top-level admin menu slug.
     */
    public const string MENU_SLUG = 'racketmanager';

    /**
     * Capability required to manage RacketManager.
     */
    public const string CAP_MANAGE = 'racket_manager';

    /**
     * Capability required to manage RacketManager settings.
     */
    public const string CAP_SETTINGS = 'racketmanager_settings';

    /**
     * Profile nonce field name.
     */
    public const string PROFILE_NONCE_FIELD = 'racketmanager_profile_nonce';

    /**
     * Profile nonce action prefix (user ID is appended).
     */
    public const string PROFILE_NONCE_ACTION = 'racketmanager_update_extra_profile_fields_';

    /**
     * Profile meta fields and their sanitisation type.
     */
    public const array PROFILE_META_FIELDS = [
        'contactno'     => 'string',
        'remove_date'   => 'string',
        'locked_date'   => 'string',
        'btm'           => 'int',
        'year_of_birth' => 'int',
    ];

    /**
     * Admin menu icon SVG markup.
     */
    private const string MENU_ICON_SVG = '<svg xmlns="http://www.w3.org/2000/svg" x="0px" y="0px" viewBox="0 0 412.425 412.425" style="fill:white" xml:space="preserve"><path d="M412.425,108.933c0-30.529-10.941-58.18-30.808-77.86C361.776,11.418,333.91,0.593,303.153,0.593 c-41.3,0-83.913,18.749-116.913,51.438c-30.319,30.034-48.754,68.115-51.573,105.858c-0.845,5.398-1.634,11.13-2.462,17.188    c-4.744,34.686-10.603,77.415-34.049,104.503c-2.06,0.333-3.981,1.295-5.476,2.789L7.603,367.447 c-10.137,10.138-10.137,26.632,0,36.77c4.911,4.911,11.44,7.615,18.385,7.615s13.474-2.705,18.386-7.617l85.06-85.095 c1.535-1.536,2.457-3.448,2.784-5.438c27.087-23.461,69.829-29.322,104.524-34.068c6.549-0.896,12.734-1.741,18.508-2.666 c1.434-0.23,2.743-0.76,3.885-1.507c36.253-4.047,72.464-21.972,101.325-50.562C393.485,192.166,412.425,149.905,412.425,108.933z M145.476,218.349c4.984,10.244,11.564,19.521,19.608,27.49c8.514,8.434,18.51,15.237,29.576,20.262 c-25.846,5.238-52.769,13.823-73.415,30.692l-6.216-6.216C131.639,270.246,140.217,243.831,145.476,218.349z M30.23,390.075    c-1.133,1.133-2.64,1.757-4.242,1.757c-1.603,0-3.109-0.624-4.243-1.757c-2.339-2.339-2.339-6.146,0-8.485l78.006-78.007 l8.469,8.469L30.23,390.075z M243.559,256.318c-0.002,0-0.008,0-0.011,0c-25.822-0.003-48.087-8.54-64.389-24.688 c-16.279-16.126-24.883-38.136-24.883-63.652c0-2.596,0.1-5.201,0.276-7.808c0.023-0.143,0.045-0.295,0.068-0.438 c0.11-0.685,0.147-1.364,0.117-2.031c2.87-32.422,19.121-65.253,45.579-91.461c29.284-29.009,66.767-45.646,102.837-45.646 c25.819,0,48.085,8.537,64.389,24.689c16.279,16.126,24.883,38.136,24.883,63.651c-0.001,35.672-16.781,72.755-46.04,101.739 C317.1,239.682,279.624,256.319,243.559,256.318z"/></svg>';

    /**
     * Instance of this class.
     *
     * @var Admin|null
     */
    protected static ?Admin $instance = null;

    /**
     * Error messages.
     *
     * @var array|null $error_messages
     */
    public ?array $error_messages = null;

    /**
     * Ajax controller instance.
     *
     * @var Admin_Ajax_Controller|null
     */
    public ?Admin_Ajax_Controller $ajax_admin = null;

    /**
     * Admin router coordinator.
     *
     * @var Admin_Page_Router|null
     */
    public ?Admin_Page_Router $admin_router = null;

    /**
     * Main RacketManager plugin instance.
     *
     * @var RacketManager|null
     */
    public ?RacketManager $racketmanager = null;

    /**
     * Asset manager instance.
     *
     * @var Asset_Manager|null
     */
    public ?Asset_Manager $asset_manager = null;

    /**
     * Player service instance.
     *
     * @var Player_Rating_Scheduler_Interface|null
     */
    private ?Player_Rating_Scheduler_Interface $player_service;

    /**
     * Admin match report handler.
     *
     * @var Admin_Match_Report|null
     */
    private ?Admin_Match_Report $match_report;

    /**
     * Whether admin hooks have already been registered.
     *
     * @var bool
     */
    private bool $hooks_registered = false;

    /**
     * Constructor
     *
     * @param RacketManager|null                     $racketmanager Plugin runtime instance.
     * @param Admin_Page_Router|null                 $admin_router Admin router coordinator.
     * @param Asset_Manager|null                     $asset_manager Asset manager instance.
     * @param Admin_Ajax_Controller|null             $ajax_admin Admin ajax controller instance.
     * @param Ajax_Registry|null                     $ajax_registry Ajax registry instance.
     * @param Player_Rating_Scheduler_Interface|null $player_service Player service instance.
     * @param Admin_Match_Report|null                $match_report Admin match report handler.
     *
     * @throws Throwable If controller resolution, request processing, or view rendering fails.
     */
    public function __construct(
        ?RacketManager $racketmanager = null,
        ?Admin_Page_Router $admin_router = null,
        ?Asset_Manager $asset_manager = null,
        ?Admin_Ajax_Controller $ajax_admin = null,
        ?Ajax_Registry $ajax_registry = null,
        ?Player_Rating_Scheduler_Interface $player_service = null,
        ?Admin_Match_Report $match_report = null,
    ) {
        self::$instance = $this;

        $this->racketmanager  = $racketmanager;
        $this->asset_manager  = $asset_manager;
        $this->admin_router   = $admin_router;
        $this->ajax_admin     = $ajax_admin;
        $this->player_service = $player_service;
        $this->match_report   = $match_report;

        if ( $this->ajax_admin && $ajax_registry ) {
            $this->ajax_admin->register_hooks( $ajax_registry );
        }

        $this->load_wp_template_helpers();
        $this->register_admin_hooks();
    }

    /**
     * Load WordPress admin meta box/template helpers (add_meta_box, do_meta_boxes, submit_meta_box(), etc.)
     *
     * These functions live in wp-admin/includes/template.php and are needed by Admin::metaboxes() and related UI.
     *
     * @return void
     */
    private function load_wp_template_helpers(): void {
        if ( defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/template.php' ) ) {
            require_once ABSPATH . 'wp-admin/includes/template.php';
        }
    }

    /**
     * Register admin action and filter hooks.
     */
    public function register_admin_hooks(): void {
        if ( $this->hooks_registered ) {
            return;
        }
        $this->hooks_registered = true;

        add_action( 'admin_enqueue_scripts', [ $this, 'load_scripts' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'load_styles' ] );

        add_action( 'admin_menu', [ $this, 'menu' ] );
        add_action( 'admin_footer', [ $this, 'scroll_top' ] );

        add_action( 'show_user_profile', [ $this, 'custom_user_profile_fields' ] );
        add_action( 'edit_user_profile', [ $this, 'custom_user_profile_fields' ] );
        add_action( 'personal_options_update', [ $this, 'update_extra_profile_fields' ] );
        add_action( 'edit_user_profile_update', [ $this, 'update_extra_profile_fields' ] );

        // Add a meta-box to the post-screen.
        add_action( 'publish_post', [ $this, 'edit_match_report' ] );
        add_action( 'edit_post', [ $this, 'edit_match_report' ] );
        add_action( 'add_meta_boxes', [ $this, 'metaboxes' ] );
    }

    /**
     * Return an instance of this class.
     *
     * This method acts as the single allowed legacy singleton entry point for backward
     * compatibility with non-DI bootstrap callers. In production and tests, collaborators
     * must be resolved via constructor injection through the DI container.
     *
     * @param Simple_Container|null $container     Service container instance.
     * @param RacketManager|null    $racketmanager Main RacketManager plugin instance.
     *
     * @return Admin
     * @throws LogicException When the Admin instance has not been initialized.
     * @since     1.0.0
     */
    public static function get_instance( ?Simple_Container $container = null, ?RacketManager $racketmanager = null ): self {
        if ( null !== self::$instance ) {
            return self::$instance;
        }

        $instance = self::resolve_from_container( $container ?? Plugin_Bootstrap::container() )
            ?? self::resolve_from_container( isset( $racketmanager?->container ) ? $racketmanager->container : null );
        if ( null !== $instance ) {
            self::$instance = $instance;
            return $instance;
        }

        throw new LogicException( 'Admin instance has not been initialized. Ensure Container_Bootstrap has booted the application container.' );
    }

    /**
     * Resolve an Admin instance from the given container, if it defines one.
     *
     * @param Simple_Container|null $container Service container instance.
     *
     * @return Admin|null
     */
    private static function resolve_from_container( ?Simple_Container $container ): ?self {
        if ( null === $container || ! $container->has_definition( self::class ) ) {
            return null;
        }
        $instance = $container->get( self::class );

        return $instance instanceof self ? $instance : null;
    }

    /**
     * Return the currently loaded instance, if any.
     */
    public static function get_current_instance(): ?self {
        return self::$instance;
    }

    /**
     * Legacy options getter helper.
     *
     * @param false|string $index Option key name, or false for all options.
     *
     * @return mixed Array of options or option value.
     */
    public function get_options( false|string $index = false ): mixed {
        return $this->racketmanager?->get_options( $index ) ?? [];
    }

    /**
     * Legacy options section setter helper.
     *
     * @param string $type    Options section type identifier.
     * @param array  $options Array of section options.
     *
     * @return void
     */
    public function set_options( string $type, array $options ): void {
        $this->racketmanager?->set_options( $type, $options );
    }

    /**
     * Legacy asset url helper.
     *
     * @param string $path Relative asset path.
     *
     * @return string Full URL to the asset.
     */
    public function get_asset_url( string $path ): string {
        return $this->asset_manager?->get_asset_url( $path ) ?? '';
    }

    /**
     * Dynamic property getter for backward compatibility.
     *
     * @param string $name Property name to retrieve.
     *
     * @return array|null Options array if requested, null otherwise.
     */
    public function __get( string $name ): ?array {
        if ( 'options' === $name ) {
            return $this->racketmanager?->options ?? [];
        }
        return null;
    }

    /**
     * Dynamic property check for backward compatibility.
     *
     * @param string $name Property name to check.
     *
     * @return bool True if property is set, false otherwise.
     */
    public function __isset( string $name ): bool {
        if ( 'options' === $name ) {
            return isset( $this->racketmanager?->options );
        }
        return false;
    }
    /**
     * Adds the menu to the admin interface
     */
    public function menu(): void {
        // keep capabilities here for the next update.
        $page = add_menu_page(
            __( 'RacketManager', 'racketmanager' ),
            __( 'RacketManager', 'racketmanager' ),
            self::CAP_MANAGE,
            self::MENU_SLUG,
            [ $this->admin_router, 'display' ],
            'data:image/svg+xml;base64,' . base64_encode( self::MENU_ICON_SVG ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Used for admin menu SVG data URI.
            2
        );
        $this->hook_page_assets( $page );

        foreach ( $this->get_submenu_definitions() as $menu_slug => $submenu ) {
            [ $page_title, $menu_title, $capability ] = $submenu;
            $this->register_submenu_page( self::MENU_SLUG, $page_title, $menu_title, $capability, $menu_slug );
        }

        add_filter( 'plugin_action_links_' . RACKETMANAGER_PLUGIN_BASENAME, [ $this, 'plugin_actions' ] );
    }

    /**
     * Submenu definitions in display order.
     *
     * @return array<string, array{0: string, 1: string, 2: string}> Menu slug => [ page title, menu title, capability ].
     */
    private function get_submenu_definitions(): array {
        return [
            self::MENU_SLUG             => [ __( 'RacketManager', 'racketmanager' ), __( 'Competitions', 'racketmanager' ), self::CAP_MANAGE ],
            'racketmanager-leagues'     => [ __( 'Leagues', 'racketmanager' ), __( 'Leagues', 'racketmanager' ), self::CAP_MANAGE ],
            'racketmanager-cups'        => [ __( 'Cups', 'racketmanager' ), __( 'Cups', 'racketmanager' ), self::CAP_MANAGE ],
            'racketmanager-tournaments' => [ __( 'Tournaments', 'racketmanager' ), __( 'Tournaments', 'racketmanager' ), self::CAP_MANAGE ],
            'racketmanager-clubs'       => [ __( 'Clubs', 'racketmanager' ), __( 'Clubs', 'racketmanager' ), self::CAP_MANAGE ],
            'racketmanager-results'     => [ __( 'Results', 'racketmanager' ), __( 'Results', 'racketmanager' ), self::CAP_MANAGE ],
            'racketmanager-players'     => [ __( 'Players', 'racketmanager' ), __( 'Players', 'racketmanager' ), self::CAP_MANAGE ],
            'racketmanager-seasons'     => [ __( 'Seasons', 'racketmanager' ), __( 'Seasons', 'racketmanager' ), self::CAP_SETTINGS ],
            'racketmanager-finances'    => [ __( 'Finances', 'racketmanager' ), __( 'Finances', 'racketmanager' ), self::CAP_MANAGE ],
            'racketmanager-settings'    => [ __( 'Settings', 'racketmanager' ), __( 'Settings', 'racketmanager' ), self::CAP_SETTINGS ],
            'racketmanager-import'      => [ __( 'Import', 'racketmanager' ), __( 'Import', 'racketmanager' ), 'import_leagues' ],
            'racketmanager-doc'         => [ __( 'Documentation', 'racketmanager' ), __( 'Documentation', 'racketmanager' ), 'view_leagues' ],
        ];
    }

    /**
     * Hook script and style loading for an admin page.
     *
     * @param string|false $page Page hook suffix (false when registration failed, matching legacy hook naming).
     *
     * @return void
     */
    private function hook_page_assets( string|false $page ): void {
        add_action( "admin_print_scripts-$page", [ $this, 'load_scripts' ] );
        add_action( "admin_print_scripts-$page", [ $this, 'load_styles' ] );
    }

    /**
     * Registers a submenu page and hooks script and style assets
     *
     * @param string $parent_slug The slug name for the parent menu.
     * @param string $page_title  The text to be displayed in the title tags of the page.
     * @param string $menu_title  The text to be used for the menu.
     * @param string $capability  The capability required for this menu to be displayed.
     * @param string $menu_slug   The slug name to refer to this menu by.
     *
     * @return void
     * @noinspection PhpSameParameterValueInspection
     */
    private function register_submenu_page( string $parent_slug, string $page_title, string $menu_title, string $capability, string $menu_slug ): void {
        $page = add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, [ $this->admin_router, 'display' ] );
        $this->hook_page_assets( $page );
    }

    /**
     * Adds scroll to the top icon to the admin interface
     */
    public function scroll_top(): void {
        ?>
        <a class="go-top dashicons dashicons-arrow-up-alt2"><?php esc_html_e( 'Top', 'racketmanager' ); ?></a>
        <?php
    }

    /** Display in the wp backend
     * http://codex.wordpress.org/Plugin_API/Action_Reference/show_user_profile
     *
     * Show custom user profile fields
     *
     * @param object $user The WP user object.
     *
     * @return void
     */
    public function custom_user_profile_fields( object $user ): void {
        wp_nonce_field( self::PROFILE_NONCE_ACTION . $user->ID, self::PROFILE_NONCE_FIELD, false );
        ?>
        <div class="racketmanager-fields mt-3">
            <h2><?php esc_html_e( 'Racketmanager Details', 'racketmanager' ); ?></h2>
            <table class="form-table" aria-label="<?php esc_attr_e( 'racketmanager_fields', 'racketmanager' ); ?>">
                <tr>
                    <th>
                        <div><?php esc_html_e( 'Gender', 'racketmanager' ); ?></div>
                    </th>
                    <td>
                        <input type="radio" required name="gender" id="genderM" value="M" <?php checked( get_the_author_meta( 'gender', $user->ID ), 'M' ); ?>><label for="genderM"><?php esc_html_e( 'Male', 'racketmanager' ); ?></label>
                        <br>
                        <input type="radio" name="gender" id="genderF" value="F" <?php checked( get_the_author_meta( 'gender', $user->ID ), 'F' ); ?>><label for="genderF"><?php esc_html_e( 'Female', 'racketmanager' ); ?></label>
                    </td>
                </tr>
                <?php
                $this->render_profile_text_row( $user, 'contactno', 'tel', __( 'Contact Number', 'racketmanager' ) );
                $this->render_profile_text_row( $user, 'btm', 'number', __( 'LTA Tennis Number', 'racketmanager' ), true );
                $this->render_profile_text_row( $user, 'year_of_birth', 'number', __( 'Year of birth', 'racketmanager' ) );
                $this->render_profile_text_row( $user, 'remove_date', 'date', __( 'Date Removed', 'racketmanager' ) );
                $this->render_profile_text_row( $user, 'locked_date', 'date', __( 'Date Locked', 'racketmanager' ) );
                ?>
            </table>
        </div>
        <?php
    }

    /**
     * Render a single labelled input row of the profile fields table.
     *
     * @param object $user  The WP user object.
     * @param string $field Meta key, also used as input name and id.
     * @param string $type  Input type.
     * @param string $label Translated label.
     * @param bool   $id_first Output the id attribute before the name attribute.
     *
     * @return void
     */
    private function render_profile_text_row( object $user, string $field, string $type, string $label, bool $id_first = false ): void {
        $name_attr = 'name="' . esc_attr( $field ) . '"';
        $id_attr   = 'id="' . esc_attr( $field ) . '"';
        $attrs     = $id_first ? $id_attr . ' ' . $name_attr : $name_attr . ' ' . $id_attr;
        ?>
                <tr>
                    <th>
                        <label for="<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label>
                    </th>
                    <td>
                        <input type="<?php echo esc_attr( $type ); ?>" <?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute values escaped above. ?> value="<?php echo esc_attr( get_the_author_meta( $field, $user->ID ) ); ?>">
                    </td>
                </tr>
        <?php
    }

    /** Update the custom meta
     * https://codex.wordpress.org/Plugin_API/Action_Reference/personal_options_update
     * https://codex.wordpress.org/Plugin_API/Action_Reference/edit_user_profile_update
     *
     * Save custom user profile fields after validating the nonce and capability.
     *
     * @param int $user_id user_id.
     */
    public function update_extra_profile_fields( int $user_id ): void {
        if ( $user_id <= 0 || ! current_user_can( 'edit_user', $user_id ) ) {
            return;
        }

        if ( ! $this->verify_profile_update_nonce( $user_id ) ) {
            return;
        }

        $this->save_user_profile_meta( $user_id );
    }

    /**
     * Verify the profile update nonce for plugin-specific or WordPress core requests.
     *
     * @param int $user_id User ID being updated.
     *
     * @return bool
     */
    private function verify_profile_update_nonce( int $user_id ): bool {
        $plugin_nonce = isset( $_POST[ self::PROFILE_NONCE_FIELD ] ) && is_string( $_POST[ self::PROFILE_NONCE_FIELD ] )
            ? sanitize_text_field( wp_unslash( $_POST[ self::PROFILE_NONCE_FIELD ] ) )
            : '';
        if ( '' !== $plugin_nonce && wp_verify_nonce( $plugin_nonce, self::PROFILE_NONCE_ACTION . $user_id ) ) {
            return true;
        }

        $core_nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] )
            ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) )
            : '';

        return '' !== $core_nonce && false !== wp_verify_nonce( $core_nonce, 'update-user_' . $user_id );
    }

    /**
     * Persist sanitised user profile metadata.
     *
     * @param int $user_id User ID being updated.
     *
     * @return void
     */
    private function save_user_profile_meta( int $user_id ): void {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in caller update_extra_profile_fields().
        $gender = isset( $_POST['gender'] ) && ! is_array( $_POST['gender'] )
            ? sanitize_text_field( wp_unslash( (string) $_POST['gender'] ) )
            : '';
        if ( in_array( $gender, [ 'M', 'F' ], true ) ) {
            update_user_meta( $user_id, 'gender', $gender );
        }

        foreach ( self::PROFILE_META_FIELDS as $field => $type ) {
            if ( ! isset( $_POST[ $field ] ) || is_array( $_POST[ $field ] ) ) {
                continue;
            }

            $value = 'int' === $type
                ? absint( wp_unslash( $_POST[ $field ] ) )
                : sanitize_text_field( wp_unslash( (string) $_POST[ $field ] ) );

            update_user_meta( $user_id, $field, $value );
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /**
     * Adds the required Metaboxes
     */
    public function metaboxes(): void {
        add_meta_box( 'racketmanager', __( 'Match-Report', 'racketmanager' ), [ $this, 'add_meta_box' ], 'post' );
    }

    /**
     * Display a link to the settings page in the plugin table
     *
     * @param array $links array of action links.
     *
     * @return array
     */
    public function plugin_actions( array $links ): array {
        $links['settings']      = '<a href="' . esc_url( admin_url( 'admin.php?page=racketmanager-settings' ) ) . '">' . __( 'Settings', 'racketmanager' ) . '</a>';
        $links['documentation'] = '<a href="' . esc_url( admin_url( 'admin.php?page=racketmanager-doc' ) ) . '">' . __( 'Documentation', 'racketmanager' ) . '</a>';
        return $links;
    }

    /**
     * Load JavaScript
     *
     * @param string|null $hook Current admin page hook.
     *
     * @return void
     */
    public function load_scripts( ?string $hook = null ): void {
        $this->asset_manager?->load_admin_scripts( $hook );
    }

    /**
     * Load CSS styles
     */
    public function load_styles(): void {
        $this->asset_manager?->load_admin_styles();
    }

    /**
     * Add meta box to the post screen
     *
     * @param object $post Post details.
     */
    public function add_meta_box( object $post ): void {
        $this->match_report?->add_meta_box( $post );
    }

    /**
     * Update post-id for a match report
     *
     * @param int $post_id Post ID being edited or published.
     */
    public function edit_match_report( int $post_id = 0 ): void {
        $this->match_report?->edit_match_report( $post_id );
    }

    /**
     * Schedule player ratings calculation
     *
     * @return bool|WP_Error True if scheduled successfully, WP_Error if player service is unavailable.
     */
    public function schedule_player_ratings(): bool|WP_Error {
        if ( null === $this->player_service ) {
            return new WP_Error( 'service_unavailable', __( 'Player service is unavailable.', 'racketmanager' ) );
        }

        try {
            return Rating_Schedule_Outcome::Scheduled === $this->player_service->schedule_global_player_ratings();
        } catch ( Rating_Schedule_Failed_Exception $e ) {
            return new WP_Error( 'schedule_failed', $e->getMessage() );
        }
    }
}
