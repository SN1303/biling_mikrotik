<?php

namespace App\Http\Requests\Sync;

use Illuminate\Foundation\Http\FormRequest;

class TarikSyncRequest extends FormRequest
{
    // Akses dijaga middleware role di grup route settings
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_mikrotik' => ['required', 'integer', \Illuminate\Validation\Rule::exists('lamtim_mikrotiks', 'id')->where('isActive', 1)],
        ];
    }
}
