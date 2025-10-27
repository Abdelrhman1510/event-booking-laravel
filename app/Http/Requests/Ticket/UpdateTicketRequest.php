<?php

namespace App\Http\Requests\Ticket;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Form request for updating ticket validation
 */
class UpdateTicketRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Only organizers and admins can update tickets
        return in_array($this->user()->role, ['organizer', 'admin']);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', 'string', 'max:255'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'quantity' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.max' => 'Ticket type cannot exceed 255 characters',
            'price.numeric' => 'Ticket price must be a number',
            'price.min' => 'Ticket price cannot be negative',
            'quantity.integer' => 'Ticket quantity must be a whole number',
            'quantity.min' => 'Ticket quantity must be at least 1',
        ];
    }
}
