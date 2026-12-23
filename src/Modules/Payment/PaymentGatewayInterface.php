<?php

declare(strict_types=1);

namespace App\Modules\Payment;

interface PaymentGatewayInterface
{
    /**
     * @return array{snap_token: string, redirect_url: string}
     */
    public function createPayment(array $data): array;

    /**
     * @return array{order_id?: ?string, transaction_status: string, transaction_id: ?string, gross_amount: ?string, raw: array}
     */
    public function getPaymentStatus(string $orderId): array;
}
