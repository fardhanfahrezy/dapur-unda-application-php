<?php

declare(strict_types=1);

namespace App\Modules\Sales;

use App\Core\Pagination;
use App\Core\Validator;
use App\Modules\Audit\AuditService;
use App\Modules\Outbox\OutboxPublisher;
use App\Modules\Outbox\OutboxRepository;
use App\Shared\Exceptions\HttpException;
use Dompdf\Dompdf;

final class SalesService
{
    public function __construct(
        private readonly SalesRepository $repo,
        private readonly OutboxRepository $outbox,
        private readonly OutboxPublisher $publisher,
        private readonly AuditService $audit
    ) {
    }

    public function createSale(int $cashierId, array $items, ?string $notes = null): array
    {
        if ($items === []) {
            throw new HttpException(422, 'EMPTY_CART', 'Keranjang transaksi tidak boleh kosong.');
        }

        $mergedItems = [];
        foreach ($items as $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $qty = (int) ($item['quantity'] ?? 0);
            if ($productId <= 0 || $qty <= 0) {
                throw new HttpException(422, 'INVALID_ITEM', 'Setiap item harus memiliki product_id dan quantity > 0.');
            }
            $mergedItems[$productId] = ($mergedItems[$productId] ?? 0) + $qty;
        }
        // Sort by product_id so concurrent checkouts acquire row locks in the same order.
        ksort($mergedItems);

        $pdo = $this->repo->db();
        $pdo->beginTransaction();
        try {
            $computedItems = [];
            $totalAmount = 0.0;

            foreach ($mergedItems as $productId => $qty) {
                $product = $this->repo->lockProductForSale($productId);
                if ($product === null) {
                    throw new HttpException(404, 'PRODUCT_NOT_FOUND', "Produk #{$productId} tidak ditemukan.");
                }
                if (!(bool) $product['is_active']) {
                    throw new HttpException(422, 'PRODUCT_INACTIVE', "Produk {$product['name']} sedang nonaktif.");
                }

                $available = (int) $product['stock_on_hand'] - (int) $product['reserved_qty'];
                if ($available < $qty) {
                    throw new HttpException(409, 'INSUFFICIENT_STOCK', "Stok produk {$product['name']} tidak mencukupi (tersedia: {$available}).");
                }

                $sellingPrice = (float) $product['selling_price'];
                $costPrice = (float) $product['cost_price'];
                $lineSubtotal = round($sellingPrice * $qty, 2);
                $totalAmount = round($totalAmount + $lineSubtotal, 2);

                $computedItems[] = [
                    'product_id'    => $productId,
                    'quantity'      => $qty,
                    'selling_price' => $sellingPrice,
                    'cost_price'    => $costPrice,
                    'subtotal'      => $lineSubtotal,
                ];
            }

            $invoiceNumber = 'INV-' . date('YmdHis') . '-' . random_int(1000, 9999);
            $txId = $this->repo->createTransaction($invoiceNumber, $cashierId, $totalAmount, $totalAmount, $notes);

            foreach ($computedItems as $ci) {
                $this->repo->createDetail(
                    $txId,
                    $ci['product_id'],
                    $ci['quantity'],
                    $ci['selling_price'],
                    $ci['cost_price'],
                    $ci['subtotal']
                );
            }

            $this->outbox->enqueue('SALE_CREATED', 'TRANSACTION', $txId, [
                'transaction_id' => $txId,
                'invoice_number' => $invoiceNumber,
                'total_amount'   => $totalAmount,
            ]);

            $this->audit->log($cashierId, 'SALE_CREATED', 'TRANSACTION', $txId, [
                'invoice_number' => $invoiceNumber,
                'total_amount'   => $totalAmount,
            ]);

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $this->publisher->flush();

        return $this->repo->findById($txId) ?? [];
    }

    public function listAll(?string $status = null, ?string $search = null, ?int $page = null, ?int $limit = null, ?string $from = null, ?string $to = null): array
    {
        $f = ($from !== null && $from !== '') ? Validator::dateYmd($from, 'from') : null;
        $t = ($to !== null && $to !== '') ? Validator::dateYmd($to, 'to') : null;
        $pg = Pagination::resolve($page, $limit, 15, 200);
        $res = $this->repo->paginate(null, $status, $search, $pg['limit'], $pg['offset'], $f, $t);
        return Pagination::envelope($res['items'], $res['total'], $pg['page'], $pg['limit']);
    }

    public function listMine(int $cashierId, ?string $status = null, ?string $search = null, ?int $page = null, ?int $limit = null, ?string $from = null, ?string $to = null): array
    {
        $f = ($from !== null && $from !== '') ? Validator::dateYmd($from, 'from') : null;
        $t = ($to !== null && $to !== '') ? Validator::dateYmd($to, 'to') : null;
        $pg = Pagination::resolve($page, $limit, 15, 200);
        $res = $this->repo->paginate($cashierId, $status, $search, $pg['limit'], $pg['offset'], $f, $t);
        return Pagination::envelope($res['items'], $res['total'], $pg['page'], $pg['limit']);
    }

    public function findForUser(int $id, int $userId, string $role): array
    {
        $tx = $this->repo->findById($id);
        if ($tx === null) {
            throw new HttpException(404, 'TRANSACTION_NOT_FOUND', 'Transaksi tidak ditemukan.');
        }

        if (strtoupper($role) !== 'ADMIN' && (int) $tx['cashier_id'] !== $userId) {
            throw new HttpException(403, 'FORBIDDEN', 'Kasir hanya dapat melihat transaksi miliknya sendiri.');
        }

        return $tx;
    }

    public function generateReceiptPdf(int $id, int $userId, string $role): string
    {
        $tx = $this->findForUser($id, $userId, $role);
        if (($tx['status'] ?? '') !== 'COMPLETED') {
            throw new HttpException(409, 'RECEIPT_UNAVAILABLE', 'Bukti transaksi PDF hanya tersedia untuk transaksi berstatus COMPLETED.');
        }

        $rowsHtml = '';
        foreach ($tx['details'] as $d) {
            $rowsHtml .= sprintf(
                '<tr><td>%s</td><td style="text-align:center">%d</td><td style="text-align:right">Rp %s</td><td style="text-align:right">Rp %s</td></tr>',
                htmlspecialchars((string) $d['product_name'], ENT_QUOTES, 'UTF-8'),
                (int) $d['quantity'],
                number_format((float) $d['selling_price_snapshot'], 0, ',', '.'),
                number_format((float) $d['subtotal'], 0, ',', '.')
            );
        }

        $html = sprintf(
            '<html><body style="font-family:sans-serif;font-size:12px;">
            <h2>POS Bakery - Struk Transaksi</h2>
            <p><strong>Invoice:</strong> %s<br>
            <strong>Tanggal:</strong> %s<br>
            <strong>Kasir:</strong> %s<br>
            <strong>Status:</strong> %s</p>
            <table width="100%%" border="1" cellspacing="0" cellpadding="5">
            <thead><tr><th>Produk</th><th>Qty</th><th>Harga</th><th>Subtotal</th></tr></thead>
            <tbody>%s</tbody>
            </table>
            <h3 style="text-align:right;">Total: Rp %s</h3>
            </body></html>',
            htmlspecialchars((string) $tx['invoice_number'], ENT_QUOTES, 'UTF-8'),
            htmlspecialchars((string) $tx['transaction_date'], ENT_QUOTES, 'UTF-8'),
            htmlspecialchars((string) $tx['cashier_name'], ENT_QUOTES, 'UTF-8'),
            htmlspecialchars((string) $tx['status'], ENT_QUOTES, 'UTF-8'),
            $rowsHtml,
            number_format((float) $tx['total_amount'], 0, ',', '.')
        );

        $dompdf = new Dompdf();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A5', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
