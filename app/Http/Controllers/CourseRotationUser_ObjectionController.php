<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Rotation;
use App\Models\Course;
use App\Models\Department;
use App\Models\Room;
use App\Models\Lecture;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Ramsey\Uuid\Type\Integer;
use Illuminate\Support\Facades\DB;

class CourseRotationUser_ObjectionController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(User $user)
    {
        return view('Rotations.Objections.User.index',compact('user'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create(Rotation $rotation,User $user){
        $exams_by_day = $rotation->examsByDay();
        return view('Rotations.Objections.create',compact('exams_by_day','rotation','user'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request, Rotation $rotation,User $user){
        $get_all_course_in_same_time=[];
        if(isset($request->courses_objections_ids)){
            foreach ((array)$request->courses_objections_ids as $key => $course_id) {
                $date=$rotation->coursesProgram()->where('id',$course_id)->first()->pivot->date;
                $time=$rotation->coursesProgram()->where('id',$course_id)->first()->pivot->time;
                foreach ($rotation->coursesProgram()->wherePivot('date',$date)->wherePivot('time',$time)->get()->pluck('id') as $key => $id) {
                    array_push($get_all_course_in_same_time,$id);
                }
            }
            $rotation->coursesObjection()->attach(array_unique($get_all_course_in_same_time),['user_id'=>$user->id,'rotation_id'=>$rotation->id]);

            return redirect()->back()
            ->withSuccess(__('your objections created successfully.'));
        }else{
            return redirect()->back()
            ->withWarning(__('Please Select One Course At Least.'));
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show(Rotation $rotation, User $user)
    {
        return view('Rotations.Objections.User.show',compact('user','rotation'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit(Rotation $rotation,User $user){        
        $exams_by_day = $rotation->examsByDay();
        $courses_objections_ids=Course::with('rotationsObjection')->whereHas('rotationsObjection', function($query) use($rotation,$user){
            $query->where('user_id',$user->id)->where('rotation_id',$rotation->id);})->pluck('id')->toArray();
        return view('Rotations.Objections.edit',compact('exams_by_day','rotation','courses_objections_ids','user'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Rotation $rotation,User $user){

        $user->rotationsObjection()->detach($rotation->id);

        $get_all_course_in_same_time=[];
        if(isset($request->courses_objections_ids)){
            foreach ((array)$request->courses_objections_ids as $key => $course_id) {
                $date=$rotation->coursesProgram()->where('id',$course_id)->first()->pivot->date;
                $time=$rotation->coursesProgram()->where('id',$course_id)->first()->pivot->time;
                foreach ($rotation->coursesProgram()->wherePivot('date',$date)->wherePivot('time',$time)->get()->pluck('id') as $key => $id) {
                    array_push($get_all_course_in_same_time,$id);
                }
            }
            $rotation->coursesObjection()->attach(array_unique($get_all_course_in_same_time),['user_id'=>$user->id,'rotation_id'=>$rotation->id]);

            return redirect()->back()
            ->withSuccess(__('your objections updated successfully.'));
        }else{
            return redirect()->back()
            ->withWarning(__('You Discard All your Objections.'));
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        //
    }
}
