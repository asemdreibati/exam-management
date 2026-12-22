<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Rotation;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\Request;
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
    public function store(Request $request, Rotation $rotation, User $user)
    {
        $courseIds = $this->examsAtTheTimesOf($rotation, (array) $request->courses_objections_ids);

        if (! $courseIds) {
            return redirect()->back()
            ->withWarning(__('Please Select One Course At Least.'));
        }

        $this->objections($rotation, $user)->syncWithoutDetaching($courseIds);

        return redirect()->route('rotations.objections.edit', [$rotation, $user])
        ->withSuccess(__('your objections created successfully.'));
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
    public function update(Request $request, Rotation $rotation, User $user)
    {
        $courseIds = $this->examsAtTheTimesOf($rotation, (array) $request->courses_objections_ids);

        DB::transaction(fn () => $this->objections($rotation, $user)->sync($courseIds));

        return $courseIds
            ? redirect()->back()->withSuccess(__('your objections updated successfully.'))
            : redirect()->back()->withWarning(__('You Discard All your Objections.'));
    }

    /**
     * The exams of this rotation that the member objects to.
     */
    private function objections(Rotation $rotation, User $user): BelongsToMany
    {
        return $user->coursesObjection()->withPivotValue('rotation_id', $rotation->id);
    }

    /**
     * An objection is to a time, so it covers every exam that starts together with a chosen one.
     *
     * @return int[]
     */
    private function examsAtTheTimesOf(Rotation $rotation, array $courseIds): array
    {
        $program = $rotation->coursesProgram()->get()->groupBy(fn (Course $course) => $course->pivot->date.' '.$course->pivot->time);

        return $program->filter(fn ($exams) => $exams->whereIn('id', $courseIds)->isNotEmpty())->flatten()->pluck('id')->all();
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
