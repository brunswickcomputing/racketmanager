<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress;

use function is_page;
use function sanitize_title_with_dashes;
use function update_option;
use function wp_insert_post;

/**
 * Installer helper for creating WordPress pages required by RacketManager.
 *
 * @package RacketManager
 * @subpackage Infrastructure\Wordpress
 */
class Page_Installer {

    /**
     * Add multiple pages to the database.
     *
     * @param array<string, array<string, mixed>> $page_definitions Page definition array keyed by slug.
     */
    public static function add_pages( array $page_definitions ): void {
        foreach ( $page_definitions as $slug => $page ) {
            self::add_page( (string) $slug, $page );
        }
    }

    /**
     * Add a single page to the database.
     *
     * @param string               $slug Slug of page.
     * @param array<string, mixed> $page Page definition array.
     * @return int|null Post ID if created, or null if page exists or failed.
     */
    public static function add_page( string $slug, array $page ): ?int {
        if ( ! is_page( $slug ) ) {
            $page_template = $page['page_template'] ?? 'templates/page_template/template_notitle.php';
            $post          = [
                'post_content'   => $page['content'],
                'post_name'      => $slug,
                'post_title'     => $page['title'],
                'post_status'    => 'publish',
                'post_type'      => 'page',
                'ping_status'    => 'closed',
                'comment_status' => 'closed',
                'page_template'  => $page_template,
            ];
            if ( ! empty( $page['parent'] ) ) {
                $post['post_parent'] = $page['parent'];
            }
            $page_id = wp_insert_post( $post );
            if ( $page_id ) {
                $page_name = sanitize_title_with_dashes( (string) $page['title'] );
                $option    = 'racketmanager_page_' . $page_name . '_id';
                update_option( $option, $page_id );

                return (int) $page_id;
            }
        }

        return null;
    }
}
