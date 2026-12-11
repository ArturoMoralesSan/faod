<?php

namespace App\Http\Requests\Admin;

use App\Models\OutreachBrigade;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OutreachBrigadeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $done = $this->input('status') === 'realizada';

        return [
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(OutreachBrigade::TYPES)],
            'status' => ['required', Rule::in(OutreachBrigade::STATUSES)],
            // Una brigada realizada no puede tener fecha futura.
            'date' => ['required', 'date', ...($done ? ['before_or_equal:today'] : [])],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i', 'after:start_time'],
            'place' => ['required', 'string', 'max:255'],
            'municipality' => ['nullable', 'string', 'max:255'],
            'audience' => ['nullable', 'string', 'max:255'],
            'mobile_unit' => ['boolean'],
            'coordinator_id' => ['nullable', Rule::exists('teacher_profiles', 'id')],
            'people_reached' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'patients_attended' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'services' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'student_ids' => ['array'],
            'student_ids.*' => ['integer', Rule::exists('student_profiles', 'id')],
        ];
    }

    public function messages(): array
    {
        return [
            'date.before_or_equal' => 'Una brigada realizada no puede tener fecha futura.',
            'end_time.after' => 'La hora de término debe ser posterior a la de inicio.',
        ];
    }
}
