<?php

namespace App\Http\Requests\Transaction;

class UpdateTransferCheckRequest extends TransferGalleryRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'checked' => ['required', 'boolean'],
            'review_token' => ['required', 'string', 'size:64', 'regex:/\A[a-f0-9]{64}\z/'],
        ]);
    }
}
