<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Notifications;

/**
 * Codes for tournament email subjects; the outer layer maps them to text.
 */
enum Tournament_Mail_Subject: string {
    case PARTNER_REMOVED   = 'partner_removed';
    case PARTNER_ENTRY     = 'partner_entry';
    case ENTRY_PENDING     = 'entry_pending';
    case PAYMENT_REMINDER  = 'payment_reminder';
    case PAYMENT_RECEIPT   = 'payment_receipt';
    case INVOICE_CANCELLED = 'invoice_cancelled';
}
