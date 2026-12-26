<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Error_Bag;
use Racketmanager\Admin\View_Models\Finances_Charge_Page_View_Model;
use Racketmanager\Domain\Finance\Exceptions\Charge_Not_Found_Exception;
use Racketmanager\Presentation\Presenters\Invoice_Presenter;
use Racketmanager\Application\Admin\Ports\Finance_Charge_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Finder_Interface;
use Racketmanager\Application\Ports\Charge_Service_Interface;
use Racketmanager\Application\Ports\Invoice_Query_Service_Interface;
use Racketmanager\Application\Competition\Ports\Season_Service_Interface;
use stdClass;
use Throwable;

/**
 * Finances Charge Admin Controller.
 */
final readonly class Finances_Charge_Admin_Controller {

    private const string REQUIRED_CAPABILITY = 'edit_teams';

    private const array FORM_FIELD_MAP = array(
        'charges_id'     => array( 'id', 'int' ),
        'competition_id' => array( 'competition_id', 'int' ),
        'season'         => array( 'season', 'text' ),
        'status'         => array( 'status', 'text' ),
        'date'           => array( 'date', 'text' ),
        'feeClub'        => array( 'fee_competition', 'fee' ),
        'feeTeam'        => array( 'fee_event', 'fee' ),
    );

    /**
     * Construct.
     *
     * @param Charge_Service_Interface                   $charge_service Charge service.
     * @param Invoice_Query_Service_Interface            $invoice_service Invoice query service.
     * @param Competition_Finder_Interface               $competition_finder Competition finder.
     * @param Season_Service_Interface                   $season_service Season service.
     * @param Finance_Charge_Action_Dispatcher_Interface $finance_charge_dispatcher Finance charge dispatcher.
     * @param Action_Guard_Interface                     $action_guard Action guard.
     * @param Invoice_Presenter                          $invoice_presenter Invoice presenter.
     */
    public function __construct(
        private Charge_Service_Interface $charge_service,
        private Invoice_Query_Service_Interface $invoice_service,
        private Competition_Finder_Interface $competition_finder,
        private Season_Service_Interface $season_service,
        private Finance_Charge_Action_Dispatcher_Interface $finance_charge_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Invoice_Presenter $invoice_presenter,
    ) {
    }

    /**
     * @param array<string, mixed> $query Query.
     * @param array<string, mixed> $post Post.
     * @param array<string, mixed> $flash_data Flash data.
     *
     * @return array{view_model?: Finances_Charge_Page_View_Model, redirect?: string, message?: string, message_type?: bool|string, flash_data?: array<string, mixed>}
     * @throws Charge_Not_Found_Exception | Throwable if the operation fails.
     */
    public function charge_page( array $query, array $post, array $flash_data = array() ): array {
        $is_action_request = isset( $post['generateInvoices'] ) || isset( $post['saveCharge'] );
        if ( $is_action_request ) {
            return $this->handle_charge_action( $query, $post );
        }

        $this->action_guard->assert_capability( self::REQUIRED_CAPABILITY );

        $charge_id = isset( $query['charges'] ) ? intval( $query['charges'] ) : null;
        $charge_id = $charge_id ?: null;
        $edit      = null !== $charge_id;
        $charge    = $edit ? $this->charge_service->get_charge_with_details( $charge_id ) : null;

        $form_data = $flash_data['form_data'] ?? array();
        if ( ! empty( $form_data ) ) {
            $charge = $this->merge_form_data_into_charge( $charge, $form_data );
        }

        return array(
            'view_model' => $this->invoice_presenter->present_admin_charge_detail(
                charge: $charge,
                competitions: $this->competition_finder->get_all(),
                seasons: $this->season_service->get_all_seasons(),
                club_charges: $edit ? $this->get_club_charges( $charge, $charge_id ) : array(),
                edit: $edit,
                form_title: $edit ? __( 'Edit Charge', 'racketmanager' ) : __( 'Add Charge', 'racketmanager' ),
                form_action: $edit ? __( 'Update', 'racketmanager' ) : __( 'Add', 'racketmanager' ),
                errors: $this->build_error_bag( $flash_data ),
                currency_code: $this->invoice_service->get_currency()->value,
            ),
        );
    }

    /**
     * Handles a finance charge action and builds the admin response payload.
     *
     * Delegates the action to the finance charge dispatcher, which may mutate charge state,
     * then maps the result into the legacy redirect, message, and flash-data structure.
     *
     * @param array<string, mixed> $query Request query parameters.
     * @param array<string, mixed> $post Request post data.
     *
     * @return array{redirect: string, message: string, message_type: string, flash_data: mixed} Admin response payload.
     *
     * @throws Throwable When dispatching the charge action or building the response fails.
     */
    private function handle_charge_action( array $query, array $post ): array {
        $result = $this->finance_charge_dispatcher->handle( $query, $post );

        return array(
            'redirect'     => Admin_Redirect_Url_Builder::finances_screen( $query, $this->build_redirect_args( $result ) ),
            'message'      => $result->message,
            'message_type' => Admin_Message_Mapper::to_legacy( $result->message_type ),
            'flash_data'   => $result->flash_data,
        );
    }

    /**
     * Build redirect query arguments from an action result.
     *
     * @param object $result Result containing an optional tab override and query parameters.
     *
     * @return array<string,mixed> Redirect query arguments.
     */
    private function build_redirect_args( object $result ): array {
        $extra_args = array();
        if ( null !== $result->tab_override && '' !== $result->tab_override ) {
            $extra_args['tab'] = $result->tab_override;
        }
        return array_merge( $extra_args, $result->query_params );
    }

    /**
     * Build an error bag from flash data.
     *
     * @param array<string, mixed> $flash_data Flash data that may contain an errors array.
     *
     * @return Error_Bag Error bag populated from flash data when available.
     */
    private function build_error_bag( array $flash_data ): Error_Bag {
        $errors = $flash_data['errors'] ?? null;
        return is_array( $errors ) ? new Error_Bag( $errors ) : new Error_Bag();
    }

    /**
     * Merges submitted form values into a charge data object.
     *
     * Creates a new stdClass from the existing charge object, when provided, and applies mapped form fields with type-specific sanitisation without mutating the original object.
     *
     * @param object|null         $charge Existing charge data to copy, or null to create a new charge object.
     * @param array<string,mixed> $form_data Submitted form values keyed by form field name.
     *
     * @return stdClass Charge object containing the existing data merged with sanitized mapped form values.
     */
    private function merge_form_data_into_charge( ?object $charge, array $form_data ): stdClass {
        $charge_obj = is_object( $charge ) ? (object) get_object_vars( $charge ) : new stdClass();

        foreach ( self::FORM_FIELD_MAP as $field => [ $property, $type ] ) {
            if ( ! isset( $form_data[ $field ] ) ) {
                continue;
            }
            $value                   = $form_data[ $field ];
            $charge_obj->{$property} = match ( $type ) {
                'int'   => intval( $value ),
                'fee'   => $this->sanitize_fee( $value ),
                default => sanitize_text_field( strval( $value ) ),
            };
        }

        return $charge_obj;
    }

    /**
     * Sanitises a fee value while preserving numeric input as a float.
     *
     * @param mixed $value Fee value to sanitize.
     *
     * @return float|string Numeric fee as a float, or sanitized text for non-numeric input.
     */
    private function sanitize_fee( mixed $value ): float|string {
        return is_numeric( $value ) ? floatval( $value ) : sanitize_text_field( strval( $value ) );
    }

    /**
     * Retrieves club-specific charges for team-entry competitions.
     *
     * Returns an empty array when the charge is not marked as a team entry or no charge object is provided.
     *
     * @param object|null $charge Charge data used to determine whether club charges apply.
     * @param int         $charge_id Charge identifier used to load related club charges.
     *
     * @return array<int,mixed> Club charge records, or an empty array when club charges do not apply.
     *
     * @throws Throwable If the charge service fails while retrieving club charges.
     */
    private function get_club_charges( ?object $charge, int $charge_id ): array {
        return ! empty( $charge->competition_is_team_entry )
            ? $this->charge_service->get_charges_for_clubs( $charge_id )
            : array();
    }
}
