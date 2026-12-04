<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Ports;

interface Tournament_Validator_Interface {
    public function name( ?string $name ): self;
    public function competition( int|string|null $competition ): self;
    public function season( ?string $season ): self;
    public function venue( ?int $venue ): self;
    public function grade( ?string $grade ): self;
    public function num_entries( ?int $num_entries ): self;
    public function entry_events( ?array $entry_events, int|string|null $competition, ?string $season ): self;
    public function date( ?string $date, ?string $type = null, ?string $prev_date = null, ?string $prev_type = null ): self;
    public function has_errors(): bool;
    public function get_error_fields(): array;
    public function get_error_messages(): array;
    public function get_status(): ?int;
    public function get_first_error_message(): ?string;
    public function get_details(): object;
}
