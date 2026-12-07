<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Presenters;

use Racketmanager\Admin\View_Models\Error_Bag;

/**
 * Maps indexed field and message arrays into admin error bag instances.
 */
final class Admin_Error_Bag_Mapper {

    /**
     * Map from fields and messages arrays to Error_Bag.
     *
     * @param array $fields Array of field keys.
     * @param array $msgs   Array of error messages by index.
     */
    public static function from_arrays( array $fields, array $msgs ): Error_Bag {
        $map = array();
        foreach ( $fields as $idx => $field_key ) {
            $key = strval( $field_key );
            $msg = array_key_exists( $idx, $msgs ) ? strval( $msgs[ $idx ] ) : '';

            if ( '' !== $key && '' !== $msg ) {
                $map[ $key ] = $msg;
            }
        }

        return new Error_Bag( $map );
    }
}
