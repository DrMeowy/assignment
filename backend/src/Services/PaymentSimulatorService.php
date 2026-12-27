<?php

declare(strict_types=1);

namespace App\Services;

final class PaymentSimulatorService
{
    /**
     * Simulates an external payment gateway decision.
     *
     * @return array{status: string, failure_reason: ?string, message: string, provider_reference: string}
     */
    public function execute(string $outcome, ?string $threeDsAction = null): array
    {
        $ref = 'SIM-' . strtoupper(bin2hex(random_bytes(5)));

        return match ($outcome) {
            'approve' => [
                'status' => 'succeeded',
                'failure_reason' => null,
                'message' => 'Simulated payment approved instantaneously.',
                'provider_reference' => $ref,
            ],
            '3ds_required' => match ($threeDsAction) {
                'complete' => [
                    'status' => 'succeeded',
                    'failure_reason' => null,
                    'message' => '3D Secure verification completed and payment approved.',
                    'provider_reference' => $ref,
                ],
                'fail' => [
                    'status' => 'failed',
                    'failure_reason' => '3D Secure challenge was declined or cancelled.',
                    'message' => '3D Secure verification failed.',
                    'provider_reference' => $ref,
                ],
                default => [
                    'status' => 'requires_action',
                    'failure_reason' => null,
                    'message' => '3D Secure verification required. Confirm to complete payment.',
                    'provider_reference' => $ref,
                ],
            },
            'timeout' => [
                'status' => 'failed',
                'failure_reason' => 'Payment gateway timed out before authorization.',
                'message' => 'Gateway timeout simulated. Reserved keys have been released.',
                'provider_reference' => $ref,
            ],
            default => [
                'status' => 'failed',
                'failure_reason' => 'Card declined by issuer (insufficient simulated funds).',
                'message' => 'Payment declined. No charge occurred and reserved keys were released.',
                'provider_reference' => $ref,
            ],
        };
    }
}
