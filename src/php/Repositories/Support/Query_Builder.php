<?php
declare( strict_types=1 );

/**
 * SQL clause formatting helpers for repositories.
 *
 * @package RacketManager
 * @subpackage Repositories
 */

namespace Racketmanager\Repositories\Support;

/**
 * Builds WHERE / ORDER BY fragments from pre-prepared terms.
 *
 * Search terms are expected to be already escaped/prepared by the caller. Order-by column
 * names are wrapped in backticks and directions are restricted to ASC / DESC.
 */
final class Query_Builder {
    /**
     * Build a search string from an array of terms.
     *
     * @param array<int|string, string> $search_terms Search terms, already prepared.
     * @param bool                      $standalone   True to prefix with WHERE, false to prefix with AND.
     *
     * @return string Empty string when there are no terms.
     */
    public static function search_string( array $search_terms, bool $standalone = false ): string {
        $search = '';
        if ( ! empty( $search_terms ) ) {
            $search  = $standalone ? ' WHERE ' : ' AND ';
            $search .= implode( ' AND ', $search_terms );
        }
        return $search;
    }

    /**
     * Build an ORDER BY string from an array of column => direction pairs.
     *
     * Invalid directions fall back to ASC.
     *
     * @param array<string, string> $order_by Column => direction pairs.
     *
     * @return string Empty string when there is nothing to order by.
     */
    public static function order_by_string( array $order_by ): string {
        $orderby_string = '';
        $order          = '';
        $i              = 0;
        foreach ( $order_by as $order => $direction ) {
            if ( ! in_array( $direction, array( 'DESC', 'ASC', 'desc', 'asc' ), true ) ) {
                $direction = 'ASC';
            }
            $orderby_string .= '`' . $order . '` ' . $direction;
            if ( $i < ( count( $order_by ) - 1 ) ) {
                $orderby_string .= ',';
            }
            ++$i;
        }
        if ( $orderby_string ) {
            $order = ' ORDER BY ' . $orderby_string;
        }
        return $order;
    }
}
