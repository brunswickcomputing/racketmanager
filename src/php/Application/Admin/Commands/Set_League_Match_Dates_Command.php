<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Commands;

use InvalidArgumentException;
use Racketmanager\Application\Admin\Validation\Match_Date_Round_Validator;
use Racketmanager\Application\Admin\Exceptions\Invalid_Match_Dates_Exception;

/**
 * Command to set league match dates from validated rounds.
 */
final readonly class Set_League_Match_Dates_Command {
    /** @var list<string>|null */
    public ?array $match_dates;

    /**
     * Constructor.
     *
     * @param int|null   $competition_id Competition id.
     * @param int|null   $season        Season.
     * @param array|null $rounds        Round dates.
     *
     * @throws Invalid_Match_Dates_Exception When the dates fail validation.
     */
    public function __construct(
        public ?int $competition_id,
        public ?int $season,
        ?array $rounds
    ) {
        if ( ! $competition_id || ! $season || null === $rounds ) {
            $this->match_dates = null;
            return;
        }
        Command_Validation::tree( $rounds, 'rounds' );
        $validated = Match_Date_Round_Validator::validate( $rounds );
        if ( ! $validated['valid'] ) {
            throw new Invalid_Match_Dates_Exception( $validated['message'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- carries structured data, never output directly.
        }
        $this->match_dates = $validated['dates'];
    }
}
