<?php
declare(strict_types=1);

namespace Racketmanager\Services\Notification;

function __( $text, $domain ) {
    return $text;
}

function get_userdata( $id ) {
    if ( 5 === $id ) {
        return (object) array( 'user_email' => 'captain@example.com' );
    }
    return null;
}
