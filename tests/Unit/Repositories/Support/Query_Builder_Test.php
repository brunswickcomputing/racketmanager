<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Repositories\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Repositories\Support\Query_Builder;

final class Query_Builder_Test extends TestCase {

    public function test_search_string_returns_empty_string_without_terms(): void {
        $this->assertSame( '', Query_Builder::search_string( [] ) );
        $this->assertSame( '', Query_Builder::search_string( [], true ) );
    }

    public function test_search_string_uses_and_prefix_by_default(): void {
        $this->assertSame( ' AND `id` = 1', Query_Builder::search_string( [ '`id` = 1' ] ) );
    }

    public function test_search_string_uses_where_prefix_when_standalone(): void {
        $this->assertSame(
            ' WHERE `id` = 1 AND `name` = \'x\'',
            Query_Builder::search_string( [ '`id` = 1', "`name` = 'x'" ], true )
        );
    }

    public function test_search_string_does_not_alter_prepared_terms(): void {
        $term = "`title` LIKE '%O\\'Brien%'";

        $this->assertSame( ' AND ' . $term, Query_Builder::search_string( [ $term ] ) );
    }

    public function test_order_by_string_returns_empty_string_without_terms(): void {
        $this->assertSame( '', Query_Builder::order_by_string( [] ) );
    }

    public function test_order_by_string_wraps_columns_and_keeps_valid_directions(): void {
        $this->assertSame(
            ' ORDER BY `name` ASC,`id` desc,`rank` DESC,`date` asc',
            Query_Builder::order_by_string(
                [
                    'name' => 'ASC',
                    'id'   => 'desc',
                    'rank' => 'DESC',
                    'date' => 'asc',
                ]
            )
        );
    }

    public function test_order_by_string_falls_back_to_asc_for_invalid_direction(): void {
        $this->assertSame(
            ' ORDER BY `name` ASC,`id` ASC,`rank` ASC',
            Query_Builder::order_by_string(
                [
                    'name' => 'sideways',
                    'id'   => '',
                    'rank' => 'DESC; DROP TABLE x',
                ]
            )
        );
    }

    /**
     * @param array<int|string, string> $terms
     */
    #[DataProvider( 'search_cases' )]
    public function test_search_string( array $terms, bool $standalone, string $expected ): void {
        $this->assertSame(
            $expected,
            Query_Builder::search_string( $terms, $standalone )
        );
    }

    /**
     * @param array<string, string> $order_by
     */
    #[DataProvider( 'order_cases' )]
    public function test_order_by_string( array $order_by, string $expected ): void {
        $this->assertSame( $expected, Query_Builder::order_by_string( $order_by ) );
    }

    /**
     * @return array<string, array{0: array<int|string, string>, 1: bool, 2: string}>
     */
    public static function search_cases(): array {
        return [
            'empty'             => [ [], false, '' ],
            'empty standalone'  => [ [], true, '' ],
            'single'            => [ [ '`a` = 1' ], false, ' AND `a` = 1' ],
            'single standalone' => [ [ '`a` = 1' ], true, ' WHERE `a` = 1' ],
            'multiple'          => [ [ '`a` = 1', '`b` = 2', '`c` IN (1,2)' ], false, ' AND `a` = 1 AND `b` = 2 AND `c` IN (1,2)' ],
            'multiple stand.'   => [ [ '`a` = 1', '`b` = 2' ], true, ' WHERE `a` = 1 AND `b` = 2' ],
            'keyed terms'       => [ [ 'x' => '`a` = 1', 'y' => '`b` = 2' ], true, ' WHERE `a` = 1 AND `b` = 2' ],
        ];
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function order_cases(): array {
        return [
            'empty'     => [ [], '' ],
            'single'    => [ [ 'name' => 'ASC' ], ' ORDER BY `name` ASC' ],
            'multiple'  => [ [ 'name' => 'desc', 'id' => 'ASC', 'rank' => 'DESC' ], ' ORDER BY `name` desc,`id` ASC,`rank` DESC' ],
            'invalid'   => [ [ 'name' => 'up', 'id' => 'asc' ], ' ORDER BY `name` ASC,`id` asc' ],
            'all lower' => [ [ 'a' => 'asc', 'b' => 'desc' ], ' ORDER BY `a` asc,`b` desc' ],
        ];
    }
}
