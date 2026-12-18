<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Repositories;

use wpdb;

/**
 * Wpdb subclass that records the last SQL and returns canned results.
 */
class Capturing_Wpdb_For_Parity extends wpdb {
	public string $last_sql = '';
	public mixed $results   = array();
	public mixed $var       = 0;

	public function __construct() {
		parent::__construct( 'test', 'test', 'test', 'localhost' );
	}

	public function prepare( $query, ...$args ) {
		if ( isset( $args[0] ) && is_array( $args[0] ) && 1 === count( $args ) ) {
			$args = $args[0];
		}
		$i = 0;
		return (string) preg_replace_callback(
			'/%[ds]/',
			static function ( array $m ) use ( &$i, $args ) {
				$value = $args[ $i++ ] ?? '';
				return '%d' === $m[0] ? (string) (int) $value : "'" . $value . "'";
			},
			(string) $query
		);
	}

	public function get_results( $query = null, $output = OBJECT ) {
		$this->last_sql = (string) $query;
		return $this->results;
	}

	public function get_var( $query = null, $x = 0, $y = 0 ) {
		$this->last_sql = (string) $query;
		return $this->var;
	}

	public function get_row( $query = null, $output = OBJECT, $y = 0 ) {
		$this->last_sql = (string) $query;
		return null;
	}
}
