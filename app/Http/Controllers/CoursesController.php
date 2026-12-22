<?php

namespace App\Http\Controllers;
use App\Http\Requests\CourseRequest;
use App\Models\Course;
use Illuminate\Support\Facades\DB;

class CoursesController extends Controller
{
    public function index()
    {
        //dd(Carbon::now()->formatLocalized('l'));
        $courses = Course::sortable()->orderBy('course_name')->paginate(100);
        return view('courses.index', compact('courses'));
    }
    public function create()
    {
        return view('courses.create');
    }

    public function store(CourseRequest $request)
    {
        DB::transaction(function () use ($request) {
            $course = Course::create($request->safe()->except('department_ids'));
            $course->departments()->sync($request->departmentIds());
        });

        return redirect()->route("courses.index")
        ->withSuccess(__('course '.$request->course_name.' created successfully'));
    }
    
    public function edit(Course $course)
    {
        // After a refused change, show the boxes as they were ticked.
        $current_departments_ids = old() ? array_keys(old('department_ids', [])) : $course->departments->pluck('id')->toArray();
        return view('courses.edit',compact('course','current_departments_ids'));
    }

    public function update(CourseRequest $request, Course $course)
    {
        DB::transaction(function () use ($request, $course) {
            $course->update($request->safe()->except('department_ids'));
            $course->departments()->sync($request->departmentIds());
        });

        return redirect()->route("courses.index")
        ->withSuccess(__('course '.$request->course_name.' updated successfully'));
    }

    public function destroy(Course $course)
    {
        $course->delete();

        return redirect()->route('courses.index')
        ->withSuccess(__('course deleted successfully'));
    }

    // public function add_users_to_course(Course $course)
    // {
    //     return view('users.add_user_courses', [
    //         'course' => $course,
    //     ]);
    // }
    // public function store_users_to_course(Course $course)
    // {
    //     $course = Course::create(
    //         [
    //             'course_name'=> $request->course_name,
    //             'studing_year'=> $request->studing_year,
    //             'semester' => $request->semester,
    //             'faculty_id' =>  $request->faculty_id,
    //         ]
    //     );
    //     return redirect("/")->with('user-update','course '.$request->course_name.' created successfully');
    //     return view('users.add_user_courses', [
    //         'course' => $course,
    //     ]);
    // }
}


//use in course.index
// <?php $courses_name=App\Models\Course::where('id',$room->pivot->course_id)->pluck('course_name')?>
