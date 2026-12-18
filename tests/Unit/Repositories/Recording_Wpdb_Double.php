<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Repositories;

use wpdb;

final class Recording_Wpdb_Double extends wpdb {
	public $last_query        = '';
	public array $prepared    = array();
	public array $executed    = array();
	public mixed $get_var_return     = 0;
	public mixed $get_results_return = array();
	public mixed $get_row_return     = null;

	public function __construct() {
		$this->prefix = 'wp_';
	}

	public function prepare( $query, ...$args ): string {
		if ( isset( $args[0] ) && is_array( $args[0] ) && 1 === count( $args ) ) {
			$args = $args[0];
		}
		$this->prepared[] = array(
			'sql'  => (string) $query,
			'args' => $args,
		);
		$this->last_query = (string) $query;
		return (string) $query;
	}

	public function get_var( $query = null, $x = 0, $y = 0 ): mixed {
		$this->last_query = (string) $query;
		return $this->get_var_return;
	}

	public function get_results( $query = null, $output = 'OBJECT' ): array {
		$this->last_query = (string) $query;
		return is_array( $this->get_results_return ) ? $this->get_results_return : array();
	}

	public function get_row( $query = null, $output = 'OBJECT', $y = 0 ): ?object {
		$this->last_query = (string) $query;
		return is_object( $this->get_row_return ) ? $this->get_row_return : null;
	}

	public function last_sql(): string {
		if ( ! empty( $this->prepared ) ) {
			return $this->prepared[ array_key_last( $this->prepared ) ]['sql'];
		}
		return $this->last_query;
	}
}
