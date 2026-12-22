<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Creating a rotation, or editing the one in the route.
 */
class RotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('rotations')->where('year', $this->integer('year'))->ignore($this->route('rotation')),
            ],
            'year' => 'required|integer|between:2000,2100',
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d|after:start_date',
            'faculty_id' => 'required|exists:faculties,id',
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'أدخل اسم الدورة',
            'name.unique' => 'اسم الدورة موجود في السنة المحددة',
            'year' => 'أدخل سنة صحيحة',
            'start_date' => 'أدخل تاريخ بداية صحيحاً',
            'end_date' => 'أدخل تاريخ نهاية بعد تاريخ البداية',
            'faculty_id' => 'اختر الكلية',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isEmpty() && $exams = $this->examsLeftOutside()) {
                $validator->errors()->add('start_date', "عدد الامتحانات التي تقع خارج هذه الفترة: $exams. احذفها من البرنامج الامتحاني أو وسّع الفترة.");
            }
        }];
    }

    /**
     * How many exams of the edited rotation its new dates would leave out.
     */
    private function examsLeftOutside(): int
    {
        $rotation = $this->route('rotation');
        if (!$rotation || [$this->start_date, $this->end_date] === [$rotation->start_date, $rotation->end_date]) {
            return 0;
        }

        return DB::table('course_rotation')
            ->where('rotation_id', $rotation->id)
            ->whereNotBetween('date', [$this->start_date, $this->end_date])
            ->count();
    }
}
