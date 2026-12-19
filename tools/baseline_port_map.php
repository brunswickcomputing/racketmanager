<?php
/**
 * Prints the Admin and Presentation concrete-service baseline inventory and migration targets.
 *
 * Usage: php tools/baseline_port_map.php
 *
 * @package RacketManager
 */

declare( strict_types=1 );

/**
 * Reproducible, exhaustive inventory of the two P1-6 baseline rules.
 */
final class Racketmanager_Baseline_Port_Map {
	/**
	 * Explicit service-to-port and provider decisions. No generic fallback is allowed.
	 *
	 * @var array<string, array{port: string, provider: string, state: string}>
	 */
	private const SERVICE_MAP = array(
		'Competition_Service'                              => array(
			'port'     => 'Racketmanager\\Application\\Competition\\Ports\\Competition_Lookup_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Competition_Service_Provider',
			'state'    => 'BOUND',
		),
		'Tournament_Service'                               => array(
			'port'     => 'Racketmanager\\Application\\Tournament\\Ports\\Tournament_Lookup_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Competition_Service_Provider',
			'state'    => 'BOUND',
		),
		'League_Service'                                   => array(
			'port'     => 'Racketmanager\\Application\\League\\Ports\\League_Service_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Competition_Service_Provider',
			'state'    => 'BOUND',
		),
		'Finance_Service'                                  => array(
			'port'     => 'Racketmanager\\Application\\Ports\\Invoice_Command_Service_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Core_Service_Provider',
			'state'    => 'BOUND',
		),
		'Club_Service'                                     => array(
			'port'     => 'Racketmanager\\Application\\Club\\Ports\\Club_Query_Service_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Club_Service_Provider',
			'state'    => 'BOUND',
		),
		'Team_Service'                                     => array(
			'port'     => 'Racketmanager\\Application\\Club\\Ports\\Team_Service_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Club_Service_Provider',
			'state'    => 'BOUND',
		),
		'Player_Service'                                   => array(
			'port'     => 'Racketmanager\\Application\\Player\\Ports\\Player_Reader_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Player_Service_Provider',
			'state'    => 'BOUND',
		),
		'Registration_Service'                             => array(
			'port'     => 'Racketmanager\\Application\\Player\\Ports\\Registration_Service_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Club_Service_Provider',
			'state'    => 'BOUND',
		),
		'Standings\\Standings_Service'                     => array(
			'port'     => 'Racketmanager\\Application\\League\\Ports\\Standings_Service_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Competition_Service_Provider',
			'state'    => 'BOUND',
		),
		'Settings_Service'                                 => array(
			'port'     => 'Racketmanager\\Application\\Ports\\Settings_Service_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Core_Service_Provider',
			'state'    => 'BOUND',
		),
		'Competition\\League_Query_Service'                => array(
			'port'     => 'Racketmanager\\Application\\League\\Ports\\League_Match_Query_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Competition_Service_Provider',
			'state'    => 'BOUND',
		),
		'Competition\\Event_Query_Service'                 => array(
			'port'     => 'Racketmanager\\Application\\Competition\\Ports\\Event_League_Reader_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Competition_Service_Provider',
			'state'    => 'BOUND',
		),
		'Fixture\\Fixture_Detail_Service'                  => array(
			'port'     => 'Racketmanager\\Application\\Fixture\\Ports\\Fixture_Detail_Service_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Fixture_Service_Provider',
			'state'    => 'BOUND',
		),
		'Fixture\\Fixture_Link_Service'                    => array(
			'port'     => 'Racketmanager\\Application\\Fixture\\Ports\\Fixture_Link_Service_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Fixture_Service_Provider',
			'state'    => 'BOUND',
		),
		'Fixture\\Fixture_Permission_Service'              => array(
			'port'     => 'Racketmanager\\Application\\Fixture\\Ports\\Fixture_Permission_Service_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Fixture_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Admin_Message_Service'                     => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Admin_Message_Service_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Container\\Simple_Container'                      => array(
			'port'     => 'EXCEPTION: container implementation is infrastructure, not an application port',
			'provider' => 'N/A: Simple_Container is the container, not a port-bound service',
			'state'    => 'KEEP AS RATCHET DEBT: only provider/bootstrap uses may be allow-listed; direct Admin screen references remain',
		),
		'Season_Service'                                   => array(
			'port'     => 'Racketmanager\\Application\\Competition\\Ports\\Season_Service_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Core_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Championship\\Draw_Action_Dispatcher'      => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Draw_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\League\\League_Contact_Action_Dispatcher'  => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\League_Contact_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Club\\Club_Action_Dispatcher'              => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Club_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Cup\\Cup_Setup_Action_Dispatcher'          => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Cup_Setup_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Finance\\Finance_Charge_Action_Dispatcher' => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Finance_Charge_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Finance\\Finance_Invoice_Action_Dispatcher' => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Finance_Invoice_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Player\\Player_Action_Dispatcher'          => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Player_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Fixture\\Fixture_Relation_Loader'                 => array(
			'port'     => 'Racketmanager\\Application\\Fixture\\Ports\\Fixture_Relation_Loader_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Fixture_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Club\\Club_Player_Action_Dispatcher'       => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Club_Player_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Club\\Club_Role_Action_Dispatcher'         => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Club_Role_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Club\\Club_Team_Action_Dispatcher'         => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Club_Team_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Competition\\Competition_Action_Dispatcher' => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Competition_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Competition\\Competition_Season_Action_Dispatcher' => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Competition_Season_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Cup\\Cup_Plan_Action_Dispatcher'           => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Cup_Plan_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Event\\Event_Action_Dispatcher'            => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Event_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\League\\Event_Setup_Action_Dispatcher'     => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Event_Setup_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\League\\League_Constitution_Action_Dispatcher' => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\League_Constitution_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\League\\League_Event_Action_Dispatcher'    => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\League_Event_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\League\\League_Match_Action_Dispatcher'    => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\League_Match_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\League\\League_Schedule_Action_Dispatcher' => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\League_Schedule_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\League\\League_Setup_Action_Dispatcher'    => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\League_Setup_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\League\\League_Team_Action_Dispatcher'     => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\League_Team_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\League\\Season_Delete_Action_Dispatcher'   => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Season_Delete_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\League_Team_Admin_Service'                 => array(
			'port'     => 'Racketmanager\\Application\\League\\Ports\\League_Team_Admin_Service_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Overview\\Tournament_Overview_Action_Dispatcher' => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Tournament_Overview_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Player\\Player_Error_Action_Dispatcher'    => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Player_Error_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Player\\Player_Request_Action_Dispatcher'  => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Player_Request_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Season\\Season_Action_Dispatcher'          => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Season_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Tournament\\Tournament_Action_Dispatcher'  => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Tournament_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Tournament\\Tournament_Contact_Action_Dispatcher' => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Tournament_Contact_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Tournament\\Tournament_Fixtures_Admin_Service' => array(
			'port'     => 'Racketmanager\\Application\\Tournament\\Ports\\Tournament_Fixtures_Admin_Service_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Admin\\Tournament\\Tournament_Information_Action_Dispatcher' => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Tournament_Information_Action_Dispatcher_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Admin_Service_Provider',
			'state'    => 'BOUND',
		),
		'Championship_Manager'                             => array(
			'port'     => 'Racketmanager\\Application\\Tournament\\Ports\\Championship_Manager_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Competition_Service_Provider',
			'state'    => 'BOUND',
		),
		'Upgrade'                                          => array(
			'port'     => 'Racketmanager\\Application\\Admin\\Ports\\Database_Upgrade_Runner_Interface',
			'provider' => 'Racketmanager\\Admin\\Admin_Screens_Service_Provider',
			'state'    => 'BOUND',
		),
		'View\\Template_Scope'                             => array(
			'port'     => 'Racketmanager\\Application\\Ports\\Template_Scope_Interface',
			'provider' => 'Racketmanager\\Services\\Container\\Providers\\Core_Service_Provider',
			'state'    => 'PENDING: static helper; add a bound adapter alongside View_Renderer_Interface',
		),
	);

	/**
	 * Execute the report.
	 *
	 * @return int Process exit status.
	 */
	public static function run(): int {
		require_once __DIR__ . '/../vendor/autoload.php';
		foreach ( self::SERVICE_MAP as $service => $mapping ) {
			if ( 'BOUND' === $mapping['state'] && ! interface_exists( $mapping['port'] ) ) {
				self::write_output( sprintf( "Bound port for %s does not exist: %s\n", $service, $mapping['port'] ), STDERR );
				return 1;
			}
		}

		$baseline_file = new SplFileObject( __DIR__ . '/../tests/Architecture/baseline.json' );
		$baseline      = json_decode( $baseline_file->fread( $baseline_file->getSize() ), true );
		if ( ! is_array( $baseline ) ) {
			self::write_output( "Could not decode tests/Architecture/baseline.json.\n", STDERR );
			return 1;
		}

		$exit_status = 0;
		foreach ( array( 'admin.no_concrete_services', 'presentation.no_concrete_services' ) as $rule ) {
			$groups = array();
			foreach ( array_keys( $baseline[ $rule ] ?? array() ) as $key ) {
				if ( ! preg_match( '/^(.*?)\\|depends on (\\S+)/', $key, $matches ) ) {
					self::write_output( sprintf( "Unrecognized baseline key: %s\n", $key ), STDERR );
					$exit_status = 1;
					continue;
				}

				$service              = preg_replace( '/^Racketmanager\\\\Services\\\\/', '', $matches[2] );
				$groups[ $service ][] = $matches[1];
			}

			uksort( $groups, static fn( string $left, string $right ): int => count( $groups[ $right ] ) <=> count( $groups[ $left ] ) );
			self::write_output( sprintf( "== %s (%d entries) ==\n", $rule, array_sum( array_map( 'count', $groups ) ) ), STDOUT );
			foreach ( $groups as $service => $files ) {
				if ( ! isset( self::SERVICE_MAP[ $service ] ) ) {
					self::write_output( sprintf( "No explicit mapping for Racketmanager\\Services\\%s.\n", $service ), STDERR );
					$exit_status = 1;
					continue;
				}

				$mapping = self::SERVICE_MAP[ $service ];
				self::write_output( sprintf( "%3d  Racketmanager\\Services\\%s maps to %s | %s | %s\n", count( $files ), $service, $mapping['port'], $mapping['provider'], $mapping['state'] ), STDOUT );
				foreach ( $files as $file ) {
					self::write_output( sprintf( "       %s\n", $file ), STDOUT );
				}
			}
		}

		return $exit_status;
	}

	/**
	 * Write HTML-escaped text to a CLI standard stream.
	 *
	 * @param string   $message The line to write.
	 * @param resource $stream  Standard output or error stream.
	 * @return void
	 */
	private static function write_output( string $message, $stream ): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- This CLI report must write to the standard streams.
		fwrite( $stream, htmlspecialchars( $message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) );
	}
}

if ( 0 !== Racketmanager_Baseline_Port_Map::run() ) {
	exit( 1 );
}
