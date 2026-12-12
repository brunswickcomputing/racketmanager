<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player\Commands;

/**
 * Command DTO for creating a new player.
 */
readonly class Create_Player_Command {
    /**
     * @param string|null $first_name First name of the player.
     * @param string|null $last_name Last name of the player.
     * @param string|null $gender Gender of the player.
     * @param string|null $email Email address of the player.
     * @param string|null $telephone Telephone number of the player.
     * @param string|null $btm BTM (Badminton Talent Management) of the player.
     * @param int|null    $year_of_birth Year of birth of the player.
     * @param bool|null   $locked Indicates if the player is locked.
     * @param int|null    $club_id ID of the club the player belongs to.
     * @param string|null $page_referrer Referrer page of the player.
     */
    public function __construct(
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
     * Convert command to associative array for Player_Registration_Interface::add_new_player.
     *
     * @return array<string, mixed>
     */
    public function to_array(): array {
        $data = [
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

        if ( ! empty( $this->locked ) ) {
            $data['locked'] = 'Locked';
        }

        return $data;
    }
}
