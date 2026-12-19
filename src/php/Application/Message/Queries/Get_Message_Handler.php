<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Message\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Message\DTOs\Message_Detail_Result;
use Racketmanager\Domain\Communication\Ports\Message_Repository_Interface;
use function is_object;

/**
 * Query handler.
 */
class Get_Message_Handler {
    /**
     * Constructor.
     *
     * @param Message_Repository_Interface $message_repository Dependency.
     */
    public function __construct(
        private readonly Message_Repository_Interface $message_repository
    ) {}

    /**
     * Handle the query.
     *
     * @param Get_Message_Query $query Query.
     * @return Message_Detail_Result
     */
    public function handle( Get_Message_Query $query ): Message_Detail_Result {
        if ( ! $query->is_logged_in || ! $query->user_id ) {
            return Message_Detail_Result::error( Query_Error::LOGIN_REQUIRED_MESSAGE->value );
        }

        if ( ! $query->message_id ) {
            return Message_Detail_Result::error( Query_Error::MESSAGE_NOT_FOUND->value );
        }

        $message = $this->message_repository->find( $query->message_id );

        if ( ! $message ) {
            return Message_Detail_Result::error( Query_Error::MESSAGE_NOT_FOUND->value );
        }

        if ( ! is_object( $message ) || (int) $message->userid !== (int) $query->user_id ) {
            return Message_Detail_Result::error( Query_Error::NOT_AUTHORISED_MESSAGE->value );
        }

        if ( '1' === (string) ( $message->status ?? '' ) ) {
            $message->set_status( '0' );
            $this->message_repository->save( $message );
        }

        return new Message_Detail_Result(
            message: $message,
            template: $query->template
        );
    }
}
