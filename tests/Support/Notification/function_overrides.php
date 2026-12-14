<?php
declare(strict_types=1);

if ( ! function_exists( 'Racketmanager\Domain\Fixture\maybe_unserialize' ) ) {
    require_once __DIR__ . '/fn_fixture.php';
}
if ( ! function_exists( 'Racketmanager\Domain\Competition\maybe_unserialize' ) ) {
    require_once __DIR__ . '/fn_competition.php';
}
if ( ! function_exists( 'Racketmanager\Services\Notification\__' ) ) {
    require_once __DIR__ . '/fn_notification.php';
}
if ( ! defined( 'RACKETMANAGER_CC_EMAIL' ) ) {
    define( 'RACKETMANAGER_CC_EMAIL', 'cc@example.com' );
}
