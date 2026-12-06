<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\DTO\League;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\DTO\League\Save_Add_Points_Command;

class Save_Add_Points_Command_Test extends TestCase {
    public function test_instantiation(): void {
        $command = new Save_Add_Points_Command( table_id: 10, points: 5 );

        $this->assertSame( 10, $command->table_id );
        $this->assertSame( 5, $command->points );
    }

    public function test_default_points(): void {
        $command = new Save_Add_Points_Command( table_id: 10 );

        $this->assertSame( 10, $command->table_id );
        $this->assertSame( 0, $command->points );
    }

    public function test_from_array_with_all_fields(): void {
        $command = Save_Add_Points_Command::from_array(
            [
                'table_id' => '42',
                'points'   => '-3',
            ]
        );

        $this->assertSame( 42, $command->table_id );
        $this->assertSame( -3, $command->points );
    }

    public function test_from_array_with_empty_data(): void {
        $command = Save_Add_Points_Command::from_array( [] );

        $this->assertSame( 0, $command->table_id );
        $this->assertSame( 0, $command->points );
    }

    public function test_from_post_method_does_not_exist(): void {
        $this->assertFalse(
            method_exists( Save_Add_Points_Command::class, 'from_post' ),
            'Save_Add_Points_Command must not define from_post() to avoid transport coupling'
        );
    }
}
