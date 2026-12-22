<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Creating a course, or editing the one in the route.
 */
class CourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Exams are added to the program by the name of the course, so it has to be unique.
            'course_name' => ['required', 'string', 'max:40', Rule::unique('courses')->ignore($this->route('course'))],
            'studing_year' => 'required|integer|between:1,5',
            'semester' => 'required|integer|between:1,2',
            'faculty_id' => 'required|exists:faculties,id',
            'department_ids' => 'nullable|array',
        ];
    }

    public function messages(): array
    {
        return [
            'course_name.unique' => 'يوجد مقرر آخر بهذا الاسم',
            'course_name' => 'أدخل اسم المقرر، 40 حرفاً على الأكثر',
            'studing_year' => 'اختر سنة المقرر',
            'semester' => 'اختر فصل المقرر',
            'faculty_id' => 'اختر الكلية',
            'department_ids' => 'اختر الأقسام من القائمة',
        ];
    }

    /**
     * @return int[] the ticked departments; the boxes are named department_ids[id]
     */
    public function departmentIds(): array
    {
        return array_keys($this->input('department_ids') ?? []);
    }
}
