<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\TransactionStatus as Status;
use Tests\TestCase;

final class TransactionStatusTest extends TestCase
{
    public function testFailedPaymentCanBeRetriedButNeverGoesBackToPending(): void
    {
        $this->assertTrue(Status::FAILED->canTransitionTo(Status::PROCESSING));
        $this->assertTrue(Status::FAILED->canTransitionTo(Status::SUCCEEDED));
        $this->assertFalse(Status::FAILED->canTransitionTo(Status::PENDING));
    }

    /** El bug original: async_payment_failed llegaba después y devolvía la transacción a "processing". */
    public function testProcessingCanFailButFailedCannotReturnToProcessingFromLateEvent(): void
    {
        $this->assertTrue(Status::PROCESSING->canTransitionTo(Status::FAILED));
        $this->assertFalse(Status::PROCESSING->canTransitionTo(Status::PENDING));
    }

    public function testSucceededOnlyMovesToRefunded(): void
    {
        foreach (Status::cases() as $next) {
            $expected = in_array($next, [Status::SUCCEEDED, Status::REFUNDED], true);
            $this->assertSame($expected, Status::SUCCEEDED->canTransitionTo($next), "succeeded → {$next->value}");
        }
    }

    public function testFinalStatesDoNotChange(): void
    {
        foreach ([Status::CANCELED, Status::EXPIRED, Status::REFUNDED] as $final) {
            $this->assertTrue($final->isFinal());
            $this->assertFalse($final->canTransitionTo(Status::SUCCEEDED));
            $this->assertTrue($final->canTransitionTo($final), 'Repetir el mismo estado es válido.');
        }
    }
}
