<?php

namespace App\Services;

use App\Enums\PaymentMethodEnum;
use App\Enums\PaymentStatusEnum;
use App\Models\BankAccount;
use App\Models\Transaction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DebtService
{
    /**
     * Pelunasan penuh BON. Metode transaksi asli tetap BON.
     */
    public function processRepayment(Transaction $transaction, array $data, ?UploadedFile $fileProof = null): Transaction
    {
        $proofPath = null;

        try {
            return DB::transaction(function () use ($transaction, $data, $fileProof, &$proofPath) {
                $transaction = Transaction::query()
                    ->lockForUpdate()
                    ->findOrFail($transaction->id);

                if ($transaction->payment_method !== PaymentMethodEnum::BON
                    || $transaction->payment_status !== PaymentStatusEnum::UNPAID) {
                    throw ValidationException::withMessages([
                        'repayment_method' => 'Hanya transaksi BON yang belum lunas dapat dilunasi.',
                    ]);
                }

                $method = $data['repayment_method'] ?? null;

                if (!in_array($method, [
                    PaymentMethodEnum::CASH->value,
                    PaymentMethodEnum::TRANSFER->value,
                ], true)) {
                    throw ValidationException::withMessages([
                        'repayment_method' => 'Metode pelunasan tidak valid.',
                    ]);
                }

                $bankAccountId = null;

                if ($method === PaymentMethodEnum::TRANSFER->value) {
                    $bankAccount = BankAccount::query()
                        ->active()
                        ->where('id', $data['bank_account_id'] ?? null)
                        ->lockForUpdate()
                        ->first();

                    if (!$bankAccount) {
                        throw ValidationException::withMessages([
                            'bank_account_id' => 'Rekening tujuan tidak ditemukan atau sudah dinonaktifkan.',
                        ]);
                    }

                    if (!$fileProof) {
                        throw ValidationException::withMessages([
                            'payment_proof' => 'Bukti transfer wajib diunggah.',
                        ]);
                    }

                    $stored = $fileProof->store('repayment_proofs', 'public');

                    if (!$stored) {
                        throw ValidationException::withMessages([
                            'payment_proof' => 'Bukti transfer gagal disimpan. Silakan coba lagi.',
                        ]);
                    }

                    $proofPath = $stored;
                    $bankAccountId = $bankAccount->id;
                }

                $transaction->fill([
                    'payment_status' => PaymentStatusEnum::PAID,
                    'repayment_method' => $method,
                    'paid_at' => now(),
                    'bank_account_id' => $bankAccountId,
                    'payment_proof' => $proofPath,
                ]);

                // Direct assignment karena kolom checklist tidak ada di fillable.
                $transaction->transfer_checked_at = null;
                $transaction->transfer_checked_by = null;
                $transaction->save();

                if ($transaction->customer_id) {
                    $transaction->customer()->increment('credit_limit', $transaction->grand_total);
                }

                return $transaction;
            });
        } catch (\Throwable $e) {
            // Database rollback tidak otomatis menghapus file fisik.
            if ($proofPath !== null) {
                try {
                    Storage::disk('public')->delete($proofPath);
                } catch (\Throwable $cleanupError) {
                    report($cleanupError);
                }
            }

            throw $e;
        }
    }
}
