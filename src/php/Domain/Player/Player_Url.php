<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Player;

use Racketmanager\Domain\Shared\Seo_Slug;

class Player_Url {
    public static function generate( string $display_name, ?string $btm = null ): string {
        $seo_name = Seo_Slug::encode( $display_name );
        $link     = '/player/' . $seo_name . '/';
        if ( ! empty( $btm ) ) {
            $link .= $btm . '/';
        }
        return $link;
    }
}
