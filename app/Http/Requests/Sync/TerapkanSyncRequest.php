<?php

namespace App\Http\Requests\Sync;

use Illuminate\Foundation\Http\FormRequest;

class TerapkanSyncRequest extends FormRequest
{
    // Akses dijaga middleware role di grup route settings
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'token' => 'required|string|size:40',
            'id_mikrotik' => 'required|integer|exists:lamtim_mikrotiks,id',
            'kategori_default_id' => 'nullable|integer|exists:lamtim_kategoris,id',
            'paket' => 'nullable|array|max:500',
            'paket.*.profile' => 'required|string|max:255|distinct:ignore_case',
            'paket.*.harga' => 'required|integer|min:0|max:100000000',
            // Kosong = pakai kategori default (atau UMUM yang dibuat otomatis)
            'paket.*.id_kategori' => 'nullable|integer|exists:lamtim_kategoris,id',
            'pool' => 'nullable|array|max:500',
            'pool.*' => 'string|max:255|distinct',
            'address_list' => 'nullable|array|max:500',
            'address_list.*' => 'string|max:255|distinct',
            'pelanggan' => 'nullable|array|max:5000',
            'pelanggan.*' => 'string|max:255|distinct',
        ];
    }
}
