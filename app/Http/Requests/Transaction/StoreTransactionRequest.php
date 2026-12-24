<?php

namespace App\Http\Requests\Transaction;

use App\Enums\PaymentMethodEnum;
use App\Models\BankAccount;
use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('access-dashboard');
    }

    public function rules(): array
    {
        return [
            'transaction_date' => ['required', 'date'],

            'items' => ['required', 'array', 'min:1'],

            'items.*.product_id' => [
                'required',
                'exists:products,id'
            ],

            'items.*.quantity_liter' => [
                'required',
                'numeric',
                'min:0.01'
            ],

            'payment_method' => [
                'required',
                Rule::enum(PaymentMethodEnum::class)
            ],

            'customer_id' => [
                'required',
                Rule::exists(Customer::class, 'id')
            ],

            'bank_account_id' => [
                'exclude_unless:payment_method,'
                . PaymentMethodEnum::TRANSFER->value,
                'bail',
                'required',
                'integer',
                Rule::exists(BankAccount::class, 'id')
                    ->where('is_active', true),
            ],

            'payment_proof' => [
                'nullable',
                'image',
                'max:5120',
                Rule::requiredIf(
                    fn () => $this->payment_method
                        === PaymentMethodEnum::TRANSFER->value
                ),
            ],

            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_id.required' =>
                'Data Pelanggan wajib dipilih untuk setiap transaksi.',

            'bank_account_id.required' =>
                'Rekening tujuan transfer wajib dipilih.',

            'bank_account_id.integer' =>
                'Rekening tujuan transfer tidak valid.',

            'bank_account_id.exists' =>
                'Rekening tujuan tidak ditemukan atau sudah dinonaktifkan.',

            'payment_proof.required' =>
                'Bukti Transfer wajib diunggah untuk pembayaran via Transfer.',
        ];
    }
}
