<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Rotation extends Model
{
    use HasFactory;

    /** Shown instead of removing rooms that already have staff, which would delete the staff with them. */
    public const RESET_STAFF_FIRST = 'تم توزيع المراقبات على قاعات هذه الدورة، وتغيير القاعات يحذفها. اضغط «تهيئة المراقبات» أولاً إذا أردت ذلك.';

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
    public function hasStaff(): bool
    {
        return $this->users()->exists();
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
