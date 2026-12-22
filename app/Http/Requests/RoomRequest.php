<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Creating a room, or editing the one in the route.
 */
class RoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'room_name' => ['required', 'string', 'max:20', Rule::unique('rooms')->ignore($this->route('room'))],
            'capacity' => 'required|integer|between:1,1000',
            'extra_capacity' => 'nullable|integer|between:0,1000',
            'location' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:255',
            'faculty_id' => 'required|exists:faculties,id',
        ];
    }

    public function messages(): array
    {
        return [
            'room_name.unique' => 'توجد قاعة أخرى بهذا الاسم',
            'room_name' => 'أدخل اسم القاعة، 20 حرفاً على الأكثر',
            'capacity' => 'أدخل سعة بين 1 و 1000',
            'extra_capacity' => 'أدخل سعة إضافية بين 0 و 1000 أو اترك الحقل فارغاً',
            'location' => 'الموقع أطول من المسموح',
            'notes' => 'الملاحظات أطول من المسموح',
            'faculty_id' => 'اختر الكلية',
        ];
    }
}
