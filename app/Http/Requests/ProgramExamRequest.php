<?php

namespace App\Http\Requests;

use App\Http\Controllers\MaxMinRoomsCapacity\Stock;
use App\Models\Course;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Adding an exam to the program of the rotation in the route.
 */
class ProgramExamRequest extends FormRequest
{
    public const DURATIONS = ['01:00', '01:30', '02:00', '02:30', '03:00', '03:30', '04:00'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rotation = $this->route('rotation');

        return [
            'course_name' => 'required|exists:courses,course_name',
            'date' => "required|date_format:Y-m-d|after_or_equal:$rotation->start_date|before_or_equal:$rotation->end_date",
            'time' => 'required|date_format:H:i',
            'students_number' => ['required', 'integer', 'min:1', 'max:'.Stock::getMaxDistribution()],
            'duration' => ['required', Rule::in(self::DURATIONS)],
        ];
    }

    public function messages(): array
    {
        $rotation = $this->route('rotation');

        return [
            'course_name' => 'اسم المقرر الذي أدخلته غير معروف',
            'date' => "أدخل تاريخاً بين $rotation->start_date و $rotation->end_date",
            'time' => 'أدخل وقت الامتحان',
            'students_number.max' => 'لا يمكنك تجاوز السعة العظمى للقاعات: :max',
            'students_number' => 'أدخل عدد الطلاب',
            'duration' => 'اختر مدة الامتحان',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isEmpty() && $this->route('rotation')->coursesProgram()->whereKey($this->course()->id)->exists()) {
                $validator->errors()->add('course_name', 'تمت إضافة هذا المقرر مسبقاً إلى هذه الدورة الامتحانية');
            }
        }];
    }

    public function course(): Course
    {
        return Course::where('course_name', $this->course_name)->firstOrFail();
    }
}
