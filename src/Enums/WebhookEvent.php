<?php

namespace Matscode\Paystack\Enums;

/**
 * Paystack webhook event names.
 */
enum WebhookEvent: string
{
    case CHARGE_DISPUTE_CREATE = 'charge.dispute.create';
    case CHARGE_DISPUTE_REMIND = 'charge.dispute.remind';
    case CHARGE_DISPUTE_RESOLVE = 'charge.dispute.resolve';
    case CHARGE_SUCCESS = 'charge.success';

    case CUSTOMER_IDENTIFICATION_FAILED = 'customeridentification.failed';
    case CUSTOMER_IDENTIFICATION_SUCCESS = 'customeridentification.success';

    case DEDICATED_ACCOUNT_ASSIGN_FAILED = 'dedicatedaccount.assign.failed';
    case DEDICATED_ACCOUNT_ASSIGN_SUCCESS = 'dedicatedaccount.assign.success';

    case INVOICE_CREATE = 'invoice.create';
    case INVOICE_PAYMENT_FAILED = 'invoice.payment_failed';
    case INVOICE_UPDATE = 'invoice.update';

    case PAYMENT_REQUEST_PENDING = 'paymentrequest.pending';
    case PAYMENT_REQUEST_SUCCESS = 'paymentrequest.success';

    case REFUND_FAILED = 'refund.failed';
    case REFUND_PENDING = 'refund.pending';
    case REFUND_PROCESSING = 'refund.processing';
    case REFUND_PROCESSED = 'refund.processed';

    case SUBSCRIPTION_CREATE = 'subscription.create';
    case SUBSCRIPTION_DISABLE = 'subscription.disable';
    case SUBSCRIPTION_EXPIRING_CARDS = 'subscription.expiring_cards';
    case SUBSCRIPTION_NOT_RENEW = 'subscription.not_renew';

    case TRANSFER_FAILED = 'transfer.failed';
    case TRANSFER_SUCCESS = 'transfer.success';
    case TRANSFER_REVERSED = 'transfer.reversed';
}