<?php

namespace App\Http\Controllers\Core;

use App\Http\Controllers\Controller;
use App\Http\Requests\BankAccount\StoreBankAccountRequest;
use App\Http\Requests\BankAccount\UpdateBankAccountRequest;
use App\Models\BankAccount;
use App\Services\BankAccountService;
use DomainException;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BankAccountController extends Controller
{
    public function __construct(
        protected BankAccountService $bankAccountService
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', 'string'],
            'direction' => ['nullable', 'string'],
        ]);

        $bankAccounts = $this->bankAccountService->getBankAccounts(
            search: $filters['search'] ?? null,
            perPage: 10,
            sortColumn: $filters['sort'] ?? null,
            sortDirection: $filters['direction'] ?? null,
        );

        return Inertia::render('BankAccount/Index', [
            'bankAccounts' => $bankAccounts,
            'filters' => $request->only(['search', 'sort', 'direction']),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreBankAccountRequest $request)
    {
        try {
            $this->bankAccountService->createBankAccount(
                $request->validated()
            );

            return redirect()->back()
                ->with('success', 'Rekening bank berhasil ditambahkan.');

        } catch (\Exception $e) {
            report($e);

            return redirect()->back()
                ->with('error', 'Gagal menambahkan rekening bank.');
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(
        UpdateBankAccountRequest $request,
        BankAccount $bankAccount
    ) {
        try {
            $this->bankAccountService->updateBankAccount(
                $bankAccount,
                $request->validated()
            );

            return redirect()->back()
                ->with('success', 'Data rekening bank berhasil diperbarui.');

        } catch (DomainException $e) {
            return redirect()->back()
                ->with('error', $e->getMessage());

        } catch (\Exception $e) {
            report($e);

            return redirect()->back()
                ->with('error', 'Gagal memperbarui rekening bank.');
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(BankAccount $bankAccount)
    {
        try {
            $this->bankAccountService->deleteBankAccount($bankAccount);

            return redirect()->back()
                ->with('success', 'Rekening bank berhasil dihapus.');

        } catch (DomainException $e) {
            return redirect()->back()
                ->with('error', $e->getMessage());

        } catch (\Exception $e) {
            report($e);

            return redirect()->back()
                ->with('error', 'Gagal menghapus rekening bank.');
        }
    }

    /**
     * Toggle Status Active/Inactive
     */
    public function toggleStatus(BankAccount $bankAccount)
    {
        try {
            $bankAccount = $this->bankAccountService->toggleStatus(
                $bankAccount
            );

            $status = $bankAccount->is_active
                ? 'diaktifkan'
                : 'dinonaktifkan';

            return redirect()->back()
                ->with('success', "Rekening bank berhasil {$status}.");

        } catch (\Exception $e) {
            report($e);

            return redirect()->back()
                ->with('error', 'Gagal memperbarui status rekening bank.');
        }
    }
}
