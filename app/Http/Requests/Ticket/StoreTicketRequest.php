<?php

namespace App\Http\Requests\Ticket;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Form request for creating ticket validation
 */
class StoreTicketRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Only organizers and admins can create tickets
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
            'event_id' => ['required', 'integer', 'exists:events,id'],
            'type' => ['required', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0'],
            'quantity' => ['required', 'integer', 'min:1'],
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
            'event_id.required' => 'Event ID is required',
            'event_id.exists' => 'The selected event does not exist',
            'type.required' => 'Ticket type is required',
            'type.max' => 'Ticket type cannot exceed 255 characters',
            'price.required' => 'Ticket price is required',
            'price.numeric' => 'Ticket price must be a number',
            'price.min' => 'Ticket price cannot be negative',
            'quantity.required' => 'Ticket quantity is required',
            'quantity.integer' => 'Ticket quantity must be a whole number',
            'quantity.min' => 'Ticket quantity must be at least 1',
        ];
    }
}
