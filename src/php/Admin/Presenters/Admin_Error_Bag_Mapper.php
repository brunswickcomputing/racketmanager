<?php
declare( strict_types=1 );
/**
 * Mapper: legacy Validator_* -> Error_Bag
 *
 * @package RacketManager
 * @subpackage Admin/Presenters
 */

namespace Racketmanager\Admin\Presenters;

use Racketmanager\Admin\View_Models\Error_Bag;

final class Admin_Error_Bag_Mapper {

    /**
     * Best-effort mapping from validator-shaped objects that expose:
     *  - $validator->err_flds or $validator->get_error_fields() (array of field keys)
     *  - $validator->err_msgs or $validator->get_error_messages() (array of messages by index)
     *
     * @param object|null $validator
     */
    public static function from_validator( ?object $validator ): Error_Bag {
        if ( ! $validator ) {
            return new Error_Bag();
        }

        $fields = $validator->err_flds ?? ( method_exists( $validator, 'get_error_fields' ) ? $validator->get_error_fields() : array() );
        $msgs   = $validator->err_msgs ?? ( method_exists( $validator, 'get_error_messages' ) ? $validator->get_error_messages() : array() );

        return self::from_arrays( is_array( $fields ) ? $fields : array(), is_array( $msgs ) ? $msgs : array() );
    }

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
