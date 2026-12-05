<?php

declare(strict_types=1);

namespace Routable\Enum;

/**
 * The event types, for the `enabled_events` of a webhook endpoint and the `type` filters of the event and delivery
 * lists (plain strings work too).
 *
 * Responses keep event types as strings ({@see \Routable\Resource\Event::$type},
 * {@see \Routable\Resource\WebhookDelivery::$eventType}) so a new type never breaks your code; compare them with
 * `EventType::PaymentSucceeded->value`, or read one with `EventType::fromApi($event->type)`.
 */
enum EventType: string implements ApiEnum
{
    use UnknownFallback;

    case PaymentCreated = 'payment.created';
    case PaymentProcessing = 'payment.processing';
    case PaymentRequiresAction = 'payment.requires_action';
    case PaymentAuthenticated = 'payment.authenticated';
    case PaymentCardDeclined = 'payment.card_declined';
    case PaymentSucceeded = 'payment.succeeded';
    case PaymentFailed = 'payment.failed';
    case PaymentRequiresCapture = 'payment.requires_capture';
    case PaymentCaptured = 'payment.captured';
    case PaymentCaptureFailed = 'payment.capture_failed';
    case PaymentCanceled = 'payment.canceled';
    case PaymentCancelFailed = 'payment.cancel_failed';
    case PaymentExpired = 'payment.expired';
    /** Money the gateway reported on an attempt after the payment had closed it; see `Attempt::$latePayment`. */
    case PaymentLatePayment = 'payment.late_payment';
    case RefundSucceeded = 'refund.succeeded';
    case RefundFailed = 'refund.failed';
    case SubscriptionCreated = 'subscription.created';
    case SubscriptionActivated = 'subscription.activated';
    case SubscriptionTrialEnding = 'subscription.trial_ending';
    case SubscriptionUpdated = 'subscription.updated';
    case SubscriptionPaused = 'subscription.paused';
    case SubscriptionResumed = 'subscription.resumed';
    case SubscriptionChargeSucceeded = 'subscription.charge_succeeded';
    case SubscriptionChargeFailed = 'subscription.charge_failed';
    case SubscriptionPastDue = 'subscription.past_due';
    case SubscriptionRecovered = 'subscription.recovered';
    case SubscriptionCanceled = 'subscription.canceled';
    case DisputeOpened = 'dispute.opened';
    case DisputeWon = 'dispute.won';
    case DisputeLost = 'dispute.lost';
    case CustomerCreated = 'customer.created';
    case CustomerUpdated = 'customer.updated';
    case CustomerDeleted = 'customer.deleted';
    case CustomerCardSaved = 'customer.card_saved';
    case CustomerCardRemoved = 'customer.card_removed';
    case CustomerCardUnblocked = 'customer.card_unblocked';
    /** A type this SDK version doesn't know; never send it. */
    case Unknown = 'unknown';
}
