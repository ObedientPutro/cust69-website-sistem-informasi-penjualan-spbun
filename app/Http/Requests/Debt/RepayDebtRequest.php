<?php

namespace App\Http\Requests\Debt;

use App\Enums\PaymentMethodEnum;
use App\Models\BankAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RepayDebtRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('access-dashboard');
    }

    public function rules(): array
    {
        $transfer = PaymentMethodEnum::TRANSFER->value;

        return [
            'repayment_method' => [
                'required',
                Rule::in([PaymentMethodEnum::CASH->value, $transfer]),
            ],
            'bank_account_id' => [
                'exclude_unless:repayment_method,' . $transfer,
                'bail',
                'required',
                'integer',
                Rule::exists(BankAccount::class, 'id')->where('is_active', true),
            ],
            'payment_proof' => [
                'exclude_unless:repayment_method,' . $transfer,
                'required',
                'image',
                'max:5120',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'repayment_method.in' => 'Metode pelunasan harus Tunai atau Transfer Bank.',
            'bank_account_id.required' => 'Pilih rekening tujuan transfer.',
            'bank_account_id.integer' => 'Rekening tujuan tidak valid.',
            'bank_account_id.exists' => 'Rekening tujuan tidak ditemukan atau sudah dinonaktifkan.',
            'payment_proof.required' => 'Bukti transfer wajib diunggah untuk metode Transfer.',
            'payment_proof.image' => 'Bukti transfer harus berupa gambar.',
            'payment_proof.max' => 'Ukuran bukti transfer maksimal 5 MB.',
        ];
    }
}
