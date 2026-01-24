<?php

namespace App\Http\Requests;

use App\Models\Store;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTransactionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        if ($this->user()->hasRole('superadmin')) {
            return true;
        }

        $store = Store::whereHas('group', function ($query) {
            $query->where('groups.user_id', $this->user()->id);
        })->where('id', $this->store_id)->first();
        
        return $store ? true : false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'store_id' => 'required|exists:stores,id',
            'product_id' => 'required|exists:products,id',
            'type' => 'required|in:in,out',
            'quantity' => 'required|numeric|min:1',
            'note' => 'nullable|string|max:255',
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array
     */
    public function messages(): array
    {
        return [
            'store_id.required' => 'Store is required',
            'store_id.exists' => 'Selected store does not exist',
            'product_id.required' => 'Product is required',
            'product_id.exists' => 'Selected product does not exist',
            'type.required' => 'Transaction type is required',
            'type.in' => 'Transaction type must be either "in" or "out"',
            'quantity.required' => 'Quantity is required',
            'quantity.numeric' => 'Quantity must be a number',
            'quantity.min' => 'Quantity must be at least 1',
        ];
    }
}
