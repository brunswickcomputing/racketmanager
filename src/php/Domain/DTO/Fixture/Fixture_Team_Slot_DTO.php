<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\DTO\Fixture;

/**
 * Data Transfer Object representing team slot information in a fixture fallback state.
 */
class Fixture_Team_Slot_DTO {
    public string|int|null $id          = null;
    public string $title                = '';
    public string $name                 = '';
    public string $team_type            = 'T';
    public ?Fixture_Team_Club_DTO $club = null;
    public array $players               = array();
    public array $player                = array();
    public string $captain              = '';
    public string $contactemail         = '';
    public string $contactno            = '';
    public string $match_day            = '';
    public string $match_time           = '';
    public bool $is_withdrawn           = false;

    /**
     * Initialises a fixture team data transfer object.
     *
     * Creates a default club DTO when no club is provided.
     *
     * @param string|int|null            $id The team identifier.
     * @param string                     $title The team title.
     * @param string                     $name The team name.
     * @param string                     $team_type The team type code.
     * @param Fixture_Team_Club_DTO|null $club The associated club DTO.
     * @param array<int|string, mixed>   $players The players associated with the team.
     * @param array<int|string, mixed>   $player The selected or primary player data.
     * @param string                     $captain The captain name or identifier.
     * @param string                     $contactemail The team contact email address.
     * @param string                     $contactno The team contact phone number.
     * @param string                     $match_day The preferred or scheduled match day.
     * @param string                     $match_time The preferred or scheduled match time.
     * @param bool                       $is_withdrawn Whether the team has been withdrawn.
     *
     * @return void
     */
    public function __construct(
        string|int|null $id = null,
        string $title = '',
        string $name = '',
        string $team_type = 'T',
        ?Fixture_Team_Club_DTO $club = null,
        array $players = array(),
        array $player = array(),
        string $captain = '',
        string $contactemail = '',
        string $contactno = '',
        string $match_day = '',
        string $match_time = '',
        bool $is_withdrawn = false
    ) {
        $this->id           = $id;
        $this->title        = $title;
        $this->name         = $name;
        $this->team_type    = $team_type;
        $this->club         = $club ?? new Fixture_Team_Club_DTO();
        $this->players      = $players;
        $this->player       = $player;
        $this->captain      = $captain;
        $this->contactemail = $contactemail;
        $this->contactno    = $contactno;
        $this->match_day    = $match_day;
        $this->match_time   = $match_time;
        $this->is_withdrawn = $is_withdrawn;
    }
}
