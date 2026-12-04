<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\TransactionStatus;
use App\Stripe\Objects\CheckoutSession;
use App\Stripe\Objects\PaymentIntent;
use App\Stripe\Payload;
use App\Stripe\StatusMapper;
use Tests\TestCase;
use UnexpectedValueException;

final class StripeObjectsTest extends TestCase
{
    public function testCheckoutSessionFromWebhookPayload(): void
    {
        $session = CheckoutSession::fromPayload(new Payload(self::session()));

        $this->assertSame('cs_test_123', $session->id);
        $this->assertSame(15, $session->transactionId);
        $this->assertSame('pi_123', $session->paymentIntentId);
        $this->assertSame(null, $session->paymentIntent);
        $this->assertSame('$25.00 USD', $session->totalAmount()?->format());
        $this->assertSame('ana@example.com', $session->customerEmail);
    }

    public function testCheckoutSessionWithExpandedPaymentIntent(): void
    {
        $session = CheckoutSession::fromPayload(new Payload(self::session([
            'status' => 'open',
            'payment_status' => 'unpaid',
            'payment_intent' => self::paymentIntent([
                'status' => 'requires_payment_method',
                'last_payment_error' => ['message' => 'Your card was declined.'],
            ]),
        ])));

        $this->assertSame('pi_123', $session->paymentIntentId);
        $this->assertSame('Your card was declined.', $session->paymentIntent?->lastPaymentError);
        $this->assertSame(TransactionStatus::FAILED, StatusMapper::fromCheckoutSession($session));
    }

    public function testClientReferenceIdIsUsedWhenMetadataIsMissing(): void
    {
        $session = CheckoutSession::fromPayload(new Payload(self::session(['metadata' => []])));
        $this->assertSame(15, $session->transactionId);
    }

    public function testMissingRequiredFieldFailsLoudly(): void
    {
        $data = self::session();
        unset($data['status']);
        $this->assertThrows(UnexpectedValueException::class, fn () => CheckoutSession::fromPayload(new Payload($data)));
    }

    public function testCheckoutSessionStatusMapping(): void
    {
        $map = fn (array $overrides) => StatusMapper::fromCheckoutSession(CheckoutSession::fromPayload(new Payload(self::session($overrides))));

        $this->assertSame(TransactionStatus::SUCCEEDED, $map([]));
        $this->assertSame(TransactionStatus::PROCESSING, $map(['payment_status' => 'unpaid']));
        $this->assertSame(TransactionStatus::EXPIRED, $map(['status' => 'expired', 'payment_status' => 'unpaid']));
        $this->assertSame(TransactionStatus::PENDING, $map(['status' => 'open', 'payment_status' => 'unpaid']));
    }

    public function testPaymentIntentStatusMapping(): void
    {
        $map = fn (array $overrides) => StatusMapper::fromPaymentIntent(PaymentIntent::fromPayload(new Payload(self::paymentIntent($overrides))));

        $this->assertSame(TransactionStatus::SUCCEEDED, $map([]));
        $this->assertSame(TransactionStatus::PROCESSING, $map(['status' => 'processing']));
        $this->assertSame(TransactionStatus::CANCELED, $map(['status' => 'canceled']));
        $this->assertSame(TransactionStatus::PENDING, $map(['status' => 'requires_payment_method']));
        $this->assertSame(TransactionStatus::FAILED, $map([
            'status' => 'requires_payment_method',
            'last_payment_error' => ['code' => 'card_declined'],
        ]));
    }

    public function testPaymentIntentWithExpandedCharge(): void
    {
        $intent = PaymentIntent::fromPayload(new Payload(self::paymentIntent([
            'latest_charge' => [
                'id' => 'ch_1',
                'payment_intent' => 'pi_123',
                'amount' => 2500,
                'amount_refunded' => 0,
                'currency' => 'usd',
                'payment_method_details' => ['card' => ['brand' => 'visa', 'last4' => '4242']],
                'billing_details' => ['email' => 'ana@example.com'],
            ],
        ])));

        $this->assertSame('Visa •••• 4242', $intent->latestCharge?->card?->label());
        $this->assertSame(15, $intent->transactionId);
        $this->assertSame('$25.00 USD', $intent->receivedAmount()?->format());
    }

    /** @param array<string, mixed> $overrides */
    private static function session(array $overrides = []): array
    {
        return array_merge([
            'id' => 'cs_test_123',
            'object' => 'checkout.session',
            'status' => 'complete',
            'payment_status' => 'paid',
            'amount_total' => 2500,
            'currency' => 'usd',
            'url' => null,
            'client_reference_id' => '15',
            'metadata' => ['transaction_id' => '15', 'user_id' => '1'],
            'payment_intent' => 'pi_123',
            'customer_details' => ['email' => 'ana@example.com'],
            'created' => 1_700_000_000,
            'expires_at' => 1_700_086_400,
        ], $overrides);
    }

    /** @param array<string, mixed> $overrides */
    private static function paymentIntent(array $overrides = []): array
    {
        return array_merge([
            'id' => 'pi_123',
            'object' => 'payment_intent',
            'status' => 'succeeded',
            'amount' => 2500,
            'amount_received' => 2500,
            'currency' => 'usd',
            'metadata' => ['transaction_id' => '15'],
            'last_payment_error' => null,
            'latest_charge' => 'ch_1',
            'created' => 1_700_000_000,
        ], $overrides);
    }
}
