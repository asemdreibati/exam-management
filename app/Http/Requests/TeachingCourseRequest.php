<?php

namespace App\Http\Requests;

use App\Models\Course;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Adding a course to those a member teaches.
 */
class TeachingCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'course_user_teach' => 'required|exists:courses,course_name',
            'sections_types' => 'required|array',
        ];
    }

    public function messages(): array
    {
        return [
            'course_user_teach' => 'اختر مقرراً من القائمة',
            'sections_types' => 'اختر «نظري» أو «عملي»',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isEmpty() && $this->route('user')->teaches()->whereKey($this->course()->id)->exists()) {
                $validator->errors()->add('course_user_teach', 'هذا المقرر موجود في مواد العضو');
            }
        }];
    }

    public function course(): Course
    {
        return Course::firstWhere('course_name', $this->input('course_user_teach'));
    }
}
