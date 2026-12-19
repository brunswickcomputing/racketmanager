<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Message\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Message\DTOs\Messages_List_Result;
use Racketmanager\Domain\Communication\Ports\Message_Repository_Interface;
use Racketmanager\Domain\Player\Ports\User_Repository_Interface;

/**
 * Query handler.
 */
class Get_Messages_Handler {
    /**
     * Constructor.
     *
     * @param User_Repository_Interface    $user_repository Dependency.
     * @param Message_Repository_Interface $message_repository Dependency.
     */
    public function __construct(
        private readonly User_Repository_Interface $user_repository,
        private readonly Message_Repository_Interface $message_repository
    ) {}

    /**
     * Handle the query.
     *
     * @param Get_Messages_Query $query Query.
     * @return Messages_List_Result
     */
    public function handle( Get_Messages_Query $query ): Messages_List_Result {
        if ( ! $query->is_logged_in || ! $query->user_id ) {
            return Messages_List_Result::error( Query_Error::LOGIN_REQUIRED_MESSAGE->value );
        }

        $user = $this->user_repository->find( $query->user_id );

        $messages = [];
        if ( $user ) {
            $user_id        = (int) $user->id;
            $messages_total = $this->message_repository->find_by_user( $user_id, [ 'count' => true ] );
            if ( $messages_total ) {
                $messages['total']  = $messages_total;
                $messages['detail'] = $this->message_repository->find_by_user( $user_id, [] );
                $messages['unread'] = $this->message_repository->find_by_user(
                    $user_id,
                    [
                        'count'  => true,
                        'status' => 'unread',
                    ]
                );
            }
        }

        return new Messages_List_Result(
            messages: $messages,
            template: $query->template
        );
    }
}
