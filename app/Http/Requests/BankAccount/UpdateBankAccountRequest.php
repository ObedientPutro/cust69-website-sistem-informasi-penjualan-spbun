<?php

namespace App\Http\Requests\BankAccount;

use App\Models\BankAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateBankAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('access-owner');
    }

    public function rules(): array
    {
        $bankName = $this->input('bank_name');

        return [
            'bank_name' => [
                'required',
                'string',
                'max:255',
            ],

            'account_number' => [
                'required',
                'string',
                'max:50',
                'regex:/^[0-9]+$/',
                Rule::unique(BankAccount::class, 'account_number')
                    ->where('bank_name', is_string($bankName) ? $bankName : '')
                    ->ignore($this->route('bankAccount')),
            ],

            'account_holder' => [
                'required',
                'string',
                'max:255',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'bank_name.required' => 'Nama bank wajib diisi.',
            'account_number.required' => 'Nomor rekening wajib diisi.',
            'account_number.regex' => 'Nomor rekening hanya boleh berisi angka.',
            'account_number.unique' => 'Nomor rekening pada bank tersebut sudah terdaftar.',
            'account_holder.required' => 'Nama pemilik rekening wajib diisi.',
        ];
    }
}
