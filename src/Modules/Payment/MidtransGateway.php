<?php

declare(strict_types=1);

namespace App\Modules\Payment;

use Midtrans\Config;
use Midtrans\CoreApi;
use Midtrans\Transaction;

class MidtransGateway implements PaymentGatewayInterface
{
    public function __construct()
    {
        Config::$serverKey    = $_ENV['MIDTRANS_SERVER_KEY'] ?? '';
        Config::$isProduction = filter_var($_ENV['MIDTRANS_IS_PRODUCTION'] ?? false, FILTER_VALIDATE_BOOLEAN);
        Config::$isSanitized  = true;
        Config::$is3ds        = true;
    }

    public function createPayment(array $data): array
    {
        $params = [
            'payment_type'        => 'qris',
            'transaction_details' => [
                'order_id'     => $data['order_id'],
                'gross_amount' => (int) round((float) $data['amount']),
            ],
        ];

        /** @var object $charge */
        $charge = CoreApi::charge($params);
        $raw = json_decode(json_encode($charge, JSON_THROW_ON_ERROR), true);

        $qrUrl = '';
        foreach (($raw['actions'] ?? []) as $action) {
            if (($action['name'] ?? '') === 'generate-qr-code' && !empty($action['url'])) {
                $qrUrl = (string) $action['url'];
                break;
            }
        }

        return [
            'snap_token'   => (string) ($raw['qr_string'] ?? ''),
            'redirect_url' => $qrUrl,
        ];
    }

    public function getPaymentStatus(string $orderId): array
    {
        try {
            /** @var object $status */
            $status = Transaction::status($orderId);
            $raw = json_decode(json_encode($status, JSON_THROW_ON_ERROR), true);

            return [
                'order_id'           => isset($raw['order_id']) ? (string) $raw['order_id'] : null,
                'transaction_status' => (string) ($raw['transaction_status'] ?? 'pending'),
                'transaction_id'     => isset($raw['transaction_id']) ? (string) $raw['transaction_id'] : null,
                'gross_amount'       => isset($raw['gross_amount']) ? (string) $raw['gross_amount'] : null,
                'raw'                => is_array($raw) ? $raw : [],
            ];
        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), '404') || str_contains($e->getMessage(), "doesn't exist")) {
                return [
                    'order_id'           => $orderId,
                    'transaction_status' => 'pending',
                    'transaction_id'     => null,
                    'gross_amount'       => null,
                    'raw'                => ['status_code' => '404', 'message' => 'Waiting for customer payment selection'],
                ];
            }
            throw $e;
        }
    }
}
