<?php

namespace App\Services;

use App\Models\BankAccount;
use DomainException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class BankAccountService
{
    /**
     * Get Bank Accounts for DataTable
     */
    public function getBankAccounts(
        ?string $search = null,
        int $perPage = 10,
        ?string $sortColumn = 'created_at',
        ?string $sortDirection = 'desc'
    ): LengthAwarePaginator
    {
        $allowedSorts = [
            'bank_name',
            'account_number',
            'account_holder',
            'is_active',
            'created_at',
        ];

        $sortColumn = in_array($sortColumn, $allowedSorts, true)
            ? $sortColumn
            : 'created_at';

        $sortDirection = strtolower($sortDirection ?? 'desc') === 'asc'
            ? 'asc'
            : 'desc';

        return BankAccount::query()
            ->withCount('transactions')
            ->when($search !== null && $search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('bank_name', 'like', "%{$search}%")
                        ->orWhere('account_number', 'like', "%{$search}%")
                        ->orWhere('account_holder', 'like', "%{$search}%");
                });
            })
            ->orderBy($sortColumn, $sortDirection)
            ->orderBy('id', 'desc')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Create Bank Account
     */
    public function createBankAccount(array $data): BankAccount
    {
        return DB::transaction(function () use ($data) {
            return BankAccount::create([
                'bank_name' => $data['bank_name'],
                'account_number' => $data['account_number'],
                'account_holder' => $data['account_holder'],
                'is_active' => true,
            ]);
        });
    }

    /**
     * Update Bank Account
     */
    public function updateBankAccount(
        BankAccount $bankAccount,
        array $data
    ): BankAccount {
        return DB::transaction(function () use ($bankAccount, $data) {
            $bankAccount = BankAccount::query()
                ->lockForUpdate()
                ->findOrFail($bankAccount->id);

            $bankAccount->fill([
                'bank_name' => $data['bank_name'],
                'account_number' => $data['account_number'],
                'account_holder' => $data['account_holder'],
            ]);

            // Lindungi identitas rekening pada riwayat transaksi.
            if (
                $bankAccount->isDirty([
                    'bank_name',
                    'account_number',
                    'account_holder',
                ])
                && $bankAccount->transactions()->exists()
            ) {
                throw new DomainException(
                    'Identitas rekening tidak dapat diubah karena sudah digunakan dalam transaksi. Silakan nonaktifkan rekening dan buat rekening baru.'
                );
            }

            $bankAccount->save();

            return $bankAccount;
        });
    }

    /**
     * Delete Bank Account (Safe Delete)
     */
    public function deleteBankAccount(BankAccount $bankAccount): void
    {
        DB::transaction(function () use ($bankAccount) {
            $bankAccount = BankAccount::query()
                ->lockForUpdate()
                ->findOrFail($bankAccount->id);

            if ($bankAccount->transactions()->exists()) {
                throw new DomainException(
                    'Rekening tidak dapat dihapus karena sudah memiliki riwayat transaksi. Silakan nonaktifkan rekening tersebut.'
                );
            }

            $bankAccount->delete();
        });
    }

    /**
     * Toggle Status Active/Inactive
     */
    public function toggleStatus(BankAccount $bankAccount): BankAccount
    {
        return DB::transaction(function () use ($bankAccount) {
            $bankAccount = BankAccount::query()
                ->lockForUpdate()
                ->findOrFail($bankAccount->id);

            $bankAccount->update([
                'is_active' => !$bankAccount->is_active,
            ]);

            return $bankAccount;
        });
    }
}
