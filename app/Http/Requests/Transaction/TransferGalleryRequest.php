<?php

namespace App\Http\Requests\Transaction;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TransferGalleryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('access-owner');
    }

    public function rules(): array
    {
        return [
            // Dukungan URL lama yang memakai satu tanggal.
            'date' => ['nullable', 'date_format:Y-m-d'],
            'start_date' => [
                'nullable', 'required_with:end_date', 'date_format:Y-m-d',
            ],
            'end_date' => [
                'nullable', 'required_with:start_date', 'date_format:Y-m-d',
                'after_or_equal:start_date',
            ],
            'folder' => [
                'nullable',
                'string',
                'regex:/\A(?:unassigned|[1-9][0-9]{0,19})\z/',
            ],
            'status' => ['nullable', Rule::in(['all', 'checked', 'unchecked'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.date_format' => 'Format tanggal harus YYYY-MM-DD.',
            'start_date.required_with' => 'Tanggal mulai wajib dipilih.',
            'end_date.required_with' => 'Tanggal akhir wajib dipilih.',
            'start_date.date_format' => 'Format tanggal mulai harus YYYY-MM-DD.',
            'end_date.date_format' => 'Format tanggal akhir harus YYYY-MM-DD.',
            'end_date.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal mulai.',
            'folder.regex' => 'Folder rekening tidak valid.',
            'status.in' => 'Status pencocokan tidak valid.',
        ];
    }
}
