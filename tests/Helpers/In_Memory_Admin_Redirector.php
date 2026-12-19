<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Helpers;

use Racketmanager\Application\Admin\Ports\Admin_Redirector_Interface;

/**
 * Redirector that records the URL instead of redirecting.
 */
final class In_Memory_Admin_Redirector implements Admin_Redirector_Interface {
    public string $redirect_url = '';

    public function redirect( string $url, int $status = 302 ): void {
        $this->redirect_url = $url;
    }
}
