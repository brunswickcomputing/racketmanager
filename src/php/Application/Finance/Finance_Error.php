<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Finance;

/**
 * Message-free error codes raised by Finance validation; outer layers map them to text.
 */
enum Finance_Error: string {
    case MODAL_NOT_SUPPLIED        = 'finance_modal_not_supplied';
    case STATUS_REQUIRED           = 'finance_status_required';
    case NEW_VALUE_NOT_FOUND       = 'finance_new_value_not_found';
    case ORIGINAL_VALUE_NOT_FOUND  = 'finance_original_value_not_found';
    case VALUES_DO_NOT_MATCH       = 'finance_values_do_not_match';
    case COMPETITION_NOT_SPECIFIED = 'finance_competition_not_specified';
    case COMPETITION_NOT_FOUND     = 'finance_competition_not_found';
    case COMPETITION_ALREADY_FOUND = 'finance_competition_already_found';
    case SEASON_REQUIRED           = 'finance_season_required';
    case TYPED_DATE_REQUIRED       = 'finance_typed_date_required';
    case DATE_REQUIRED             = 'finance_date_required';
    case DATE_ORDER                = 'finance_date_order';
    case CHARGE_ALREADY_EXISTS     = 'finance_charge_already_exists';
}
