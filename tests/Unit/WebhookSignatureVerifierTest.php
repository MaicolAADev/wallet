<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\ConfigurationException;
use App\Stripe\Exceptions\InvalidWebhookException;
use App\Stripe\StripeEventType;
use App\Stripe\WebhookSignatureVerifier;
use Tests\TestCase;

final class WebhookSignatureVerifierTest extends TestCase
{
    private const SECRET = 'whsec_0123456789abcdef0123456789abcdef';
    private const NOW = 1_700_000_000;

    public function testAcceptsValidSignature(): void
    {
        $payload = self::eventPayload();
        $event = $this->verifier()->verify($payload, self::sign($payload, self::NOW), self::NOW);

        $this->assertSame('evt_1', $event->id);
        $this->assertSame(StripeEventType::CHECKOUT_SESSION_COMPLETED, $event->knownType());
        $this->assertSame('cs_test_123', $event->checkoutSession()->id);
    }

    public function testAcceptsAnyOfSeveralSignatures(): void
    {
        $payload = self::eventPayload();
        $valid = hash_hmac('sha256', self::NOW . '.' . $payload, self::SECRET);
        $header = 't=' . self::NOW . ',v1=deadbeef,v1=' . $valid;

        $this->assertSame('evt_1', $this->verifier()->verify($payload, $header, self::NOW)->id);
    }

    public function testRejectsTamperedPayload(): void
    {
        $header = self::sign(self::eventPayload(), self::NOW);
        $tampered = str_replace('2500', '999999', self::eventPayload());

        $this->assertThrows(InvalidWebhookException::class, fn () => $this->verifier()->verify($tampered, $header, self::NOW));
    }

    public function testRejectsOldTimestamp(): void
    {
        $payload = self::eventPayload();
        $oldTimestamp = self::NOW - 301;

        $this->assertThrows(
            InvalidWebhookException::class,
            fn () => $this->verifier()->verify($payload, self::sign($payload, $oldTimestamp), self::NOW)
        );
    }

    public function testRejectsIncompleteHeader(): void
    {
        foreach (['', 't=abc,v1=xyz', 'v1=abc', 't=' . self::NOW] as $header) {
            $this->assertThrows(
                InvalidWebhookException::class,
                fn () => $this->verifier()->verify(self::eventPayload(), $header, self::NOW)
            );
        }
    }

    public function testRejectsSignedBodyThatIsNotAnEvent(): void
    {
        $payload = '{"id":"evt_1"}';
        $this->assertThrows(
            InvalidWebhookException::class,
            fn () => $this->verifier()->verify($payload, self::sign($payload, self::NOW), self::NOW)
        );
    }

    /** Con un secreto vacío o de ejemplo cualquiera podría firmar eventos falsos. */
    public function testRefusesEmptyOrPlaceholderSecret(): void
    {
        foreach (['', 'whsec_', 'whsec_xxxxxxxxxxxxxxxxxxxxxxxx', 'whsec_REPLACE_ME', 'sk_test_abc'] as $secret) {
            $this->assertThrows(ConfigurationException::class, fn () => new WebhookSignatureVerifier($secret));
        }
    }

    private function verifier(): WebhookSignatureVerifier
    {
        return new WebhookSignatureVerifier(self::SECRET);
    }

    private static function sign(string $payload, int $timestamp): string
    {
        return 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $payload, self::SECRET);
    }

    private static function eventPayload(): string
    {
        return json_encode([
            'id' => 'evt_1',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_test_123',
                'object' => 'checkout.session',
                'status' => 'complete',
                'payment_status' => 'paid',
                'amount_total' => 2500,
                'currency' => 'usd',
                'payment_intent' => 'pi_123',
                'metadata' => ['transaction_id' => '15'],
                'created' => self::NOW,
                'expires_at' => self::NOW + 86_400,
            ]],
        ], JSON_THROW_ON_ERROR);
    }
}
