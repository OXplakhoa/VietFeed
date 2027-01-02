<?php

namespace App\Billing;

interface StripeClient
{
    public function createCustomer(array $params, string $idempotencyKey): string;

    public function updateCustomer(string $id, array $params): void;

    public function createCheckout(array $params): string;

    /** URL of a subscription Checkout for this price that the customer can still complete, else null. */
    public function openCheckoutUrl(string $customer, string $price): ?string;

    /** Whether the customer has a subscription to this price that is paid or waiting for a payment. */
    public function hasLiveSubscription(string $customer, string $price): bool;

    public function createPortal(array $params): string;

    public function retrieveSubscription(string $id): array;

    /** Cancel immediately. A subscription that is already gone or canceled is success (account deletion retries this). */
    public function cancelSubscription(string $id, string $idempotencyKey): void;
}
