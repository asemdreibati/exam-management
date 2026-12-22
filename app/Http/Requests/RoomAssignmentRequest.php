<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Services\Distribution\MemberRole;
use App\Services\Distribution\RoomAssignment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The page of one room of an exam: number of students and staff.
 */
class RoomAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(RoomAssignment $assignment): array
    {
        $limit = $assignment->studentsThatFit($this->route('rotation'), $this->route('course'), $this->route('specific_room'));

        return [
            'num_student_in_room' => ['required', 'integer', 'min:1', "max:$limit"],
            'roomheads' => 'nullable|array',
            'secertaries' => 'nullable|array',
            'observers' => 'nullable|array',
        ];
    }

    public function messages(): array
    {
        return [
            'num_student_in_room.max' => 'لا يمكن وضع أكثر من :max من طلاب هذا المقرر في القاعة',
            'num_student_in_room' => 'أدخل عدد الطلاب في القاعة',
        ];
    }

    public function after(RoomAssignment $assignment): array
    {
        return [function (Validator $validator) use ($assignment) {
            $members = array_merge(...array_values($this->staff()));
            $busy = $assignment->busyElsewhere($this->route('rotation'), $this->route('course'), $this->route('specific_room'))->only($members);

            if ($members !== array_unique($members)) {
                $validator->errors()->add('staff', 'لا يمكن أن يكون للعضو نفسه دوران في القاعة');
            } elseif (User::whereKey($members)->count() !== count($members)) {
                $validator->errors()->add('staff', 'أحد الأعضاء الذين اخترتهم غير موجود');
            } elseif ($busy->isNotEmpty()) {
                $validator->errors()->add('staff', 'مكلّف في قاعة أخرى في الوقت نفسه: '.$busy->implode('، '));
            }
        }];
    }

    /**
     * @return array<string, int[]> member ids per role, by the names of MemberRole
     */
    public function staff(): array
    {
        $ids = fn (string $field) => array_map('intval', array_values((array) $this->input($field)));

        return [
            MemberRole::RoomHead->name => $ids('roomheads'),
            MemberRole::Secertary->name => $ids('secertaries'),
            MemberRole::Observer->name => $ids('observers'),
        ];
    }
}
