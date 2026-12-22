<?php

namespace App\Http\Controllers;
use Illuminate\Http\Request;
use App\Http\Requests\ProgramExamRequest;
use App\Models\Rotation;
use App\Models\Course;
use App\Services\Seating\StudentSeating;
class CourseRotation_ExamProgramController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function add_course_to_the_program(Rotation $rotation)
    {
        return view('Rotations.ExamProgram.add_course_to_the_program',compact('rotation'));
    }

    public function store_course_to_the_program(ProgramExamRequest $request, Rotation $rotation)
    {
        $rotation->coursesProgram()->attach($request->course(), $request->safe(['date', 'time', 'duration', 'students_number']));

        return redirect()->route('rotations.program.show', $rotation->id)
            ->withSuccess(__('تم إضافة '.$request->course_name.' إلى البرنامج '));
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show(Rotation $rotation, StudentSeating $seating)//Done
    {
        $courses_with_rooms = $rotation->distributionCourse()->distinct()->pluck('courses.id')->all();

        return view('Rotations.ExamProgram.show', [
            'rotation' => $rotation,
            'exams_by_day' => $rotation->examsByDay(),
            'courses_with_rooms' => $courses_with_rooms,
            'students_without_seat' => $courses_with_rooms ? $seating->shortages($rotation)->pluck('missing', 'id') : [],
            'has_staff' => $rotation->hasStaff(),
            'expire_rotation_date' => $rotation->isOver(),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function delete_course_from_program(Rotation $rotation, Course $course)
    {   //dd($rotation->coursesProgram,$rotation->distributionCourse);
        //$course->rotationsProgram()->detach($rotation->id);
        $rotation->coursesProgram()->detach($course->id);//delete the row from coursesProgram and all rows in distributionCourse ??!!
        //$rotation->distributionCourse()->detach($course->id);//delete the row from distributionCourse
        return redirect()->route("rotations.program.show",$rotation->id)
            ->withSuccess(__('Course hided successfully.'));
    }
    public function initExamProgram(Rotation $rotation)
    {
        $rotation->coursesProgram()->detach();
        return redirect()->route("rotations.program.show",$rotation->id)
            ->withSuccess(__('تمت تهيئة البرنامج الامتحاني  بنجاح'));
    }
    public function initRoomsInAllCourses(Rotation $rotation)
    {
        if ($rotation->hasStaff()) {
            return redirect()->back()->withWarning(Rotation::RESET_STAFF_FIRST);
        }

        $rotation->distributionCourse()->detach();
        return redirect()->route("rotations.program.show",$rotation->id)
            ->withSuccess(__('تمت تهيئة القاعات بنجاح'));
    }
    public function initUsersObservationsInAllCourses(Rotation $rotation)
    {
        $rotation->users()->detach();
        return redirect()->route("rotations.program.show",$rotation->id)
            ->withSuccess(__('تمت تهيئة المراقبات بنجاح'));
    }
}
