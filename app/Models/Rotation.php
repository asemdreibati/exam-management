<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Rotation extends Model
{
    use HasFactory;

    /** Shown instead of removing exams or rooms that already have staff, which would delete the staff with them. */
    public const RESET_STAFF_FIRST = 'تم توزيع المراقبات على القاعات، وهذا الإجراء يحذفها أيضاً. اضغط «تهيئة المراقبات» أولاً إذا أردت ذلك.';

    protected $fillable = [
        'name',
        'year',
        'start_date',
        'end_date',
        'faculty_id'
   ];



    /**
     * Whether its last day has passed. Assignments can be changed until then.
     */
    public function isOver(): bool
    {
        return $this->end_date < today()->toDateString();
    }

    //program1
        public function coursesProgram(){
            return $this->belongsToMany('App\Models\Course','course_rotation')->withPivot('course_id','rotation_id','date','time','students_number','duration');
        }

        /**
         * The exams as a table shows them: per date, then per study year, by time.
         *
         * @return Collection<string, Collection<int, Collection<int, Course>>>
         */
        public function examsByDay(): Collection
        {
            return $this->coursesProgram()
                ->orderByPivot('date')->orderByPivot('time')->orderBy('courses.id')
                ->get()
                ->groupBy(['pivot.date', 'studing_year']);
        }
    //program1
    //distribution_of_students_to_the_rooms2
    public function distributionCourse(){//2
        return $this->belongsToMany('App\Models\Course','course_room_rotation')->withPivot('course_id','room_id','rotation_id','num_student_in_room');
    }
    public function distributionRoom(){//2
        return $this->belongsToMany('App\Models\Room','course_room_rotation')->withPivot('course_id','room_id','rotation_id','num_student_in_room');
    }
    //distribution_of_students_to_the_rooms2
    //observation2
    public function usersObjection(){
        return $this->belongsToMany('App\Models\User','course_rotation_user')->withPivot('course_id','user_id','rotation_id')->withTimestamps();
    }
    public function coursesObjection(){
        return $this->belongsToMany('App\Models\Course','course_rotation_user')->withPivot('course_id','user_id','rotation_id')->withTimestamps();
    }
    //observation2

    //assign_users_in_rooms3
    public function users(){//many to many between Rotation & User
        return $this->belongsToMany('App\Models\User','course_room_rotation_user')->withPivot('rotation_id','course_id','room_id','user_id','roleIn');
    }
    /**
     * Whether members are assigned to rooms: of any exam, or of the given one.
     */
    public function hasStaff(?Course $exam = null): bool
    {
        return $this->users()
            ->when($exam, fn ($staff) => $staff->where('course_room_rotation_user.course_id', $exam->id))
            ->exists();
    }

    /**
     * Make a change that is only allowed while there are no staff, see hasStaff().
     *
     * The rotation is locked from the check to the end of the change: a second admin
     * who acts at the same moment waits, and then finds the staff assigned by the first.
     *
     * @return bool whether the change was made
     */
    public function changeWithoutStaff(Closure $change, ?Course $exam = null): bool
    {
        return DB::transaction(function () use ($change, $exam) {
            static::whereKey($this->id)->lockForUpdate()->value('id');
            if ($this->hasStaff($exam)) {
                return false;
            }
            $change();

            return true;
        });
    }
    public function courses(){//many to many between Rotation & Course
        return $this->belongsToMany('App\Models\Course','course_room_rotation_user')->withPivot('rotation_id','course_id','room_id','user_id','roleIn');
    }
    public function rooms(){//many to many between Rotation & Room
        return $this->belongsToMany('App\Models\Room','course_room_rotation_user')->withPivot('rotation_id','course_id','room_id','user_id','roleIn');
    }
    //assign_users_in_rooms3

    public function faculty(){//one to many between faculty & rotation
        return $this->belongsTo(Faculty::class);//->withDefault(['name1'=>'dfd','name2'=>'ks']);// can access to this properties like i name foreginKey dept_id instead of name department_id  if doesn't has any problem i can't access to this properties
        //when reletionship has a problem the benifit of this to acees to this properties when access to this relationship from any user as   <h1>{{$user->department->name1}}</h1><h1>{{$user->department->name2}}</h1>
    }


    public function initial_members(){//many to many between Rotation & User
        return $this->belongsToMany('App\Models\User','initial_members_for_each_rotation')->withPivot('rotation_id','user_id','options')->withTimestamps();
    }

    /**
     * `options` holds the boxes ticked for a member: {"1":"on"} for head of a
     * room, {"2":"on"} for secretary, or both. Ask for the key instead of
     * comparing the text: MySQL keeps JSON in a format of its own, where such a
     * comparison never matches.
     */
    public function roomHeads()
    {
        return $this->initial_members()->whereJsonContainsKey('initial_members_for_each_rotation.options->1');
    }

    public function secretaries()
    {
        return $this->initial_members()->whereJsonContainsKey('initial_members_for_each_rotation.options->2');
    }
}
