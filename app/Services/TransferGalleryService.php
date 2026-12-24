<?php

namespace App\Services;

use App\Enums\PaymentMethodEnum;
use App\Enums\PaymentStatusEnum;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransferGalleryService
{
    private const PER_PAGE = 30;

    /**
     * Batas akhir eksklusif: pukul 00:00 pada hari setelah tanggal akhir.
     */
    private function baseQuery(string $startDate, string $endDate): Builder
    {
        $start = CarbonImmutable::parse(
            $startDate,
            config('app.timezone')
        )->startOfDay();

        $end = CarbonImmutable::parse(
            $endDate,
            config('app.timezone')
        )->startOfDay()->addDay();

        return Transaction::query()
            ->valid()
            ->whereNotNull('payment_proof')
            ->where('payment_proof', '!=', '')
            ->where(function (Builder $query) use ($start, $end) {
                // Transfer POS langsung: tanggal transaksi.
                $query->where(function (Builder $direct) use ($start, $end) {
                    $direct->where('payment_method', PaymentMethodEnum::TRANSFER->value)
                        ->where('transaction_date', '>=', $start->toDateTimeString())
                        ->where('transaction_date', '<', $end->toDateTimeString());
                })
                    // Pelunasan BON melalui transfer: tanggal uang diterima/dicatat.
                    ->orWhere(function (Builder $repayment) use ($start, $end) {
                        $repayment->where('payment_method', PaymentMethodEnum::BON->value)
                            ->where('payment_status', PaymentStatusEnum::PAID->value)
                            ->where('repayment_method', PaymentMethodEnum::TRANSFER->value)
                            ->whereNotNull('paid_at')
                            ->where('paid_at', '>=', $start->toDateTimeString())
                            ->where('paid_at', '<', $end->toDateTimeString());
                    });
            });
    }

    /**
     * Folder virtual per rekening, termasuk rekening nonaktif.
     */
    public function getFolders(string $startDate, ?string $endDate = null): array
    {
        return $this->baseQuery($startDate, $endDate ?? $startDate)
            ->select('bank_account_id')
            ->selectRaw('COUNT(*) AS total_transactions')
            ->selectRaw('COALESCE(SUM(grand_total), 0) AS total_amount')
            ->selectRaw(
                'SUM(CASE WHEN transfer_checked_at IS NOT NULL THEN 1 ELSE 0 END) AS checked_count'
            )
            ->with('bankAccount:id,bank_name,account_number,account_holder,is_active')
            ->groupBy('bank_account_id')
            ->orderByRaw('bank_account_id IS NULL')
            ->orderBy('bank_account_id')
            ->get()
            ->map(function (Transaction $group): array {
                $account = $group->bankAccount;
                $total = (int) $group->total_transactions;
                $checked = (int) $group->checked_count;

                return [
                    'key' => $group->bank_account_id === null
                        ? 'unassigned'
                        : (string) $group->bank_account_id,
                    'bank_account_id' => $group->bank_account_id,
                    'bank_name' => $account?->bank_name ?? 'Belum Ditentukan',
                    'account_number' => $account?->account_number,
                    'account_holder' => $account?->account_holder,
                    'is_active' => $account?->is_active,
                    'total_transactions' => $total,
                    'total_amount' => (float) $group->total_amount,
                    'checked_count' => $checked,
                    'unchecked_count' => $total - $checked,
                ];
            })
            ->values()
            ->all();
    }

    private function getPhotos(
        string $startDate,
        string $endDate,
        array $folder,
        string $status,
        int $page
    ): LengthAwarePaginator {
        $query = $this->baseQuery($startDate, $endDate);

        if ($folder['bank_account_id'] === null) {
            $query->whereNull('bank_account_id');
        } else {
            $query->where('bank_account_id', $folder['bank_account_id']);
        }

        if ($status === 'checked') {
            $query->whereNotNull('transfer_checked_at');
        } elseif ($status === 'unchecked') {
            $query->whereNull('transfer_checked_at');
        }

        return $query
            ->select([
                'id',
                'trx_code',
                'transaction_date',
                'bank_account_id',
                'customer_id',
                'user_id',
                'grand_total',
                'payment_proof',
                'payment_method',
                'payment_status',
                'repayment_method',
                'paid_at',
                'is_backdate',
                'transfer_checked_at',
                'transfer_checked_by',
            ])
            ->with([
                'customer:id,ship_name,manager_name',
                'user:id,name',
                'transferChecker:id,name',
            ])
            ->orderByRaw(
                'CASE WHEN payment_method = ? THEN paid_at ELSE transaction_date END DESC',
                [PaymentMethodEnum::BON->value]
            )
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['*'], 'page', $page)
            ->appends([
                'start_date' => $startDate,
                'end_date' => $endDate,
                'folder' => $folder['key'],
                'status' => $status,
            ])
            ->through(function (Transaction $transaction): array {
                $isRepayment = $transaction->payment_method === PaymentMethodEnum::BON;
                $transferDate = $isRepayment ? $transaction->paid_at : $transaction->transaction_date;

                return [
                    'id' => $transaction->id,
                    'trx_code' => $transaction->trx_code,
                    'transaction_date' => $transaction->transaction_date
                        ->format('Y-m-d H:i:s'),
                    'transfer_date' => $transferDate->format('Y-m-d H:i:s'),
                    'is_repayment' => $isRepayment,
                    'bank_account_id' => $transaction->bank_account_id,
                    'grand_total' => (float) $transaction->grand_total,

                    // Gunakan accessor yang sama seperti Mutasi Transaksi.
                    'payment_proof_url' => $transaction->payment_proof_url,

                    'ship_name' => $transaction->customer?->ship_name,
                    'manager_name' => $transaction->customer?->manager_name,
                    'operator_name' => $transaction->user?->name,
                    'is_backdate' => (bool) $transaction->is_backdate,
                    'review_token' => $this->reviewToken($transaction),
                    'is_checked' => $transaction->transfer_checked_at !== null,
                    'transfer_checked_at' => $transaction->transfer_checked_at?->format('Y-m-d H:i:s'),
                    'transfer_checked_by' => $transaction->transfer_checked_by,
                    'checker_name' => $transaction->transferChecker?->name,
                ];
            });
    }

    /**
     * Snapshot bidang yang relevan bagi pemeriksaan.
     * Bukan pengganti authorization; digunakan untuk mendeteksi data lama.
     */
    private function reviewToken(Transaction $transaction): string
    {
        $fields = [
            'id', 'transaction_date', 'grand_total', 'bank_account_id',
            'payment_proof', 'payment_method', 'payment_status', 'is_backdate',
            'repayment_method', 'paid_at',
            'transfer_checked_at', 'transfer_checked_by',
        ];

        return hash('sha256', json_encode(array_map(
            fn (string $field) => $transaction->getRawOriginal($field),
            $fields
        ), JSON_THROW_ON_ERROR));
    }

    /**
     * Checklist manual. Tidak mengubah payment_status, stok, shift, atau mutasi.
     */
    public function updateCheck(
        int $transactionId,
        bool $checked,
        string $reviewToken,
        int $userId
    ): void {
        DB::transaction(function () use ($transactionId, $checked, $reviewToken, $userId) {
            $transaction = Transaction::query()
                ->lockForUpdate()
                ->findOrFail($transactionId);

            $isDirectTransfer = $transaction->payment_method === PaymentMethodEnum::TRANSFER;
            $isTransferRepayment = $transaction->payment_method === PaymentMethodEnum::BON
                && $transaction->payment_status === PaymentStatusEnum::PAID
                && $transaction->repayment_method === PaymentMethodEnum::TRANSFER
                && $transaction->paid_at !== null;

            if (
                (!$isDirectTransfer && !$isTransferRepayment)
                || $transaction->payment_status === PaymentStatusEnum::RETURNED
                || !filled($transaction->payment_proof)
            ) {
                throw ValidationException::withMessages([
                    'checked' => 'Transaksi tidak dapat diperiksa karena bukan transfer valid dengan bukti pembayaran.',
                ]);
            }

            // Jangan menandai ulang transaksi yang telah berubah sejak foto dibuka.
            if (!hash_equals($this->reviewToken($transaction), $reviewToken)) {
                throw ValidationException::withMessages([
                    'checked' => 'Data transaksi telah berubah. Muat ulang galeri sebelum melanjutkan pemeriksaan.',
                ]);
            }

            // Operasi eksplisit, bukan toggle yang berisiko terbalik saat request diulang.
            if (($transaction->transfer_checked_at !== null) === $checked) {
                return;
            }

            $transaction->transfer_checked_at = $checked ? now() : null;
            $transaction->transfer_checked_by = $checked ? $userId : null;
            $transaction->save();
        });
    }

    /**
     * Default kedua tanggal = hari ini. Parameter date lama tetap didukung.
     */
    public function getGallery(array $filters): array
    {
        $today = now()->toDateString();
        $startDate = $filters['start_date'] ?? $filters['date'] ?? $today;
        $endDate = $filters['end_date'] ?? $startDate;
        $folderKey = $filters['folder'] ?? null;
        $status = $filters['status'] ?? 'all';
        $page = (int) ($filters['page'] ?? 1);

        $folders = collect($this->getFolders($startDate, $endDate));

        $selectedFolder = $folderKey === null
            ? null
            : $folders->firstWhere('key', $folderKey);

        return [
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'folder' => $selectedFolder['key'] ?? null,
                'status' => $status,
            ],
            'summary' => [
                'total_folders' => $folders->count(),
                'total_transactions' => $folders->sum('total_transactions'),
                'total_amount' => $folders->sum('total_amount'),
                'checked_count' => $folders->sum('checked_count'),
                'unchecked_count' => $folders->sum('unchecked_count'),
            ],
            'folders' => $folders->all(),
            'selectedFolder' => $selectedFolder,
            'transactions' => $selectedFolder === null
                ? null
                : $this->getPhotos(
                    $startDate, $endDate, $selectedFolder, $status, $page
                ),
        ];
    }
}
