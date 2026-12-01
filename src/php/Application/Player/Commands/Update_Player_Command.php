<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player\Commands;

/**
 * Command DTO for updating player profile details.
 */
readonly class Update_Player_Command {
    /**
     * @param int|null $player_id
     * @param string|null $first_name
     * @param string|null $last_name
     * @param string|null $gender
     * @param string|null $email
     * @param string|null $telephone
     * @param string|null $btm
     * @param int|null $year_of_birth
     * @param bool|null $locked
     * @param int|null $club_id
     * @param string|null $page_referrer
     */
    public function __construct(
        public ?int $player_id,
        public ?string $first_name = null,
        public ?string $last_name = null,
        public ?string $gender = null,
        public ?string $email = null,
        public ?string $telephone = null,
        public ?string $btm = null,
        public ?int $year_of_birth = null,
        public ?bool $locked = null,
        public ?int $club_id = null,
        public ?string $page_referrer = null
    ) {
    }

    /**
     * Convert command back to associative array for legacy service integration.
     *
     * @return array<string, mixed>
     */
    public function to_array(): array {
        $data = [
            'id'            => $this->player_id,
            'playerId'      => $this->player_id,
            'firstname'     => $this->first_name ?? '',
            'surname'       => $this->last_name ?? '',
            'gender'        => $this->gender ?? '',
            'email'         => $this->email ?? '',
            'contactno'     => $this->telephone ?? '',
            'btm'           => $this->btm ?? '',
            'year_of_birth' => $this->year_of_birth,
            'club_Id'       => $this->club_id,
            'page_referrer' => $this->page_referrer,
        ];

        if ( null !== $this->locked ) {
            $data['locked'] = $this->locked ? 'Locked' : null;
        }

        return array_filter( $data, fn( $v ) => null !== $v );
    }
}
