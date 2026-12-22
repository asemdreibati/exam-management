<?php

namespace App\Http\Controllers;
use App\Models\Rotation;
use App\Models\User;
use App\Http\Requests\RotationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\MaxMinRoomsCapacity\Stock;
use App\Services\Distribution\MemberRole;
use App\Services\Distribution\DistributionWriter;
use App\Services\Distribution\MembersDistributor;
use App\Services\Seating\StudentSeating;

use Maatwebsite\Excel\Facades\Excel;
use App\Exports\ObservationsExport;
use App\Exports\exportObservationsInSpecificDay;
use App\Imports\UsersImport;
class RotationsController extends Controller
{

    public function distributeStudents(Rotation $rotation, StudentSeating $seating)
    {
        if ($rotation->hasStaff()) {
            return redirect()->back()->withWarning(Rotation::RESET_STAFF_FIRST);
        }

        $seating->seat($rotation);

        $page = redirect("/rotations/$rotation->id/show");
        $shortages = $seating->shortages($rotation);
        if ($shortages->isNotEmpty()) {
            $exams = $shortages->map(fn ($exam) => "$exam->course_name ($exam->missing)")->join('، ');

            return $page->withWarning("القاعات لا تتسع لجميع الطلاب. عدد من بقي بلا مقعد في كل مقرر: $exams. فعّل قاعات أخرى أو انقل بعض الامتحانات إلى وقت آخر، ثم اضغط «تهيئة القاعات» وأعد التوزيع.");
        }

        return $page->withSuccess(__('You have successfully distribute all students to the sutable rooms'));
    }

//distributeMembersOfFaculty
public function current_user_observations($user){
    return $user->id;
}
public function distributeMembersOfFaculty(Rotation $rotation, MembersDistributor $distributor, DistributionWriter $writer){
    if ($rotation->hasStaff()) {
        return redirect()->back()->withWarning(__('تم توزيع المراقبات في هذه الدورة مسبقاً، قم بتهيئة المراقبات أولاً ثم أعد التوزيع'));
    }

    $result = $distributor->distribute($rotation);

    if (!$result->succeeded()) {
        $warnings = [
            MemberRole::RoomHead->name => 'لا يوجد رؤساء قاعات كفايه للفرز من فضلك قم بتعديل تعيينات الأعضاء وإضافة رؤساء قاعات جدد ',
            MemberRole::Secertary->name => 'لا يوجد امناء سر كفايه للفرز من فضلك قم بتعديل تعيينات الأعضاء وإضافة أمناء سر جدد ',
            MemberRole::Observer->name => 'لا يوجد مراقبين كفايه للفرز من فضلك قم بتعديل تعيينات الأعضاء وإضافة مراقبين ',
        ];
        return redirect()->back()->withWarning(__($warnings[$result->unfilledRole->name]));
    }

    DB::transaction(fn () => $writer->save($rotation, $result));

    return redirect("/rotations/$rotation->id/show")
    ->withSuccess(__('You have successfully distribute all Members to the sutable rooms'));
}

// public function verifyTakeRoomInCourse(array $course_rooms,int $course_id,int $room_id){
//     if(isset($course_rooms[$course_id][$room_id]))
//         return true;
//     return false;
// }

//distributeMembersOfFaculty

    public function index()
    {
        return view('Rotations.index', ['rotations' => Rotation::orderBy('id','DESC')->get()]);
    }

    public function create()
    {
        return view('Rotations.create');
    }

    public function store(RotationRequest $request)
    {
        Rotation::create($request->validated());

        return redirect()->route('rotations.index')
            ->withSuccess(__('rotation created successfully.'));
    }

    public function edit(Rotation $rotation)
    {
        return view('Rotations.edit', ['rotation' => $rotation]);
    }

    public function update(RotationRequest $request, Rotation $rotation)
    {
        $rotation->update($request->validated());

        return redirect()->route('rotations.index')
            ->withSuccess(__('rotation updated successfully.'));
    }

    public function destroy(Rotation $rotation)
    {
        $rotation->delete();

        return redirect()->back()
            ->withSuccess(__('rotation deleted successfully.'));
    }

    public function create_initial_members(Rotation $rotation)
    {
        $room_heads=User::where('role','دكتور')->where('temporary_role')->get()->pluck('username','id')->toarray();
        $users= User::where('temporary_role','<>','رئيس شعبة الامتحانات')->where('role','!=','دكتور')->
                      orWhere('temporary_role')->where('role','!=','دكتور')->get()->pluck('username','id')->
                      toarray();
        $users_and_roomHeads=$room_heads+$users;
        $disabled_users=User::where('is_active',0)->pluck('id')->toarray();
        return view('Rotations.create_initial_members',compact('rotation','users','users_and_roomHeads','disabled_users'));
    }

    public function store_initial_members(Request $request, Rotation $rotation)
    {
        if(isset($request->users)){
            foreach ($request->users as $user_id => $options)
                $rotation->initial_members()->attach($user_id,['options'=> json_encode($options)]);
        }else{
            return redirect()->back()
            ->withWarning(__('please select at least on user'));
        }
        return redirect()->route('rotations.program.show',$rotation->id)
            ->withSuccess(__('store members successfully.'));
    }
    public function edit_initial_members(Rotation $rotation)
    {
        $room_heads=User::where('role','دكتور')->where('temporary_role')->get()->pluck('username','id')->toarray();
        $users= User::where('temporary_role','<>','رئيس شعبة الامتحانات')->where('role','!=','دكتور')->
                      orWhere('temporary_role')->where('role','!=','دكتور')->get()->pluck('username','id')->
                      toarray();
        $users_and_roomHeads=$room_heads+$users;
        $disabled_users=User::where('is_active',0)->pluck('id')->toarray();
        foreach ($rotation->initial_members()->get() as $user){
            $users_with_options[$user->id]=(array)json_decode($user->pivot->options);
        }
        return view('Rotations.edit_initial_members',compact('rotation','users','users_and_roomHeads','users_with_options','disabled_users'));
    }
    public function update_initial_members(Request $request, Rotation $rotation)
    {
        if(isset($request->users)){
            $rotation->initial_members()->detach();
            foreach ($request->users as $user_id => $options)
                $rotation->initial_members()->attach($user_id,['options'=> json_encode($options)]);
        }else{
            return redirect()->back()
            ->withWarning(__('please select at least on user'));
        }
        return redirect()->route('rotations.program.show',$rotation->id)
            ->withSuccess(__('update members successfully.'));
    }
    public function showObservationsInSpecificRotationForSpecificUser(Rotation $rotation, User $user){
        list($all_rotations_table, $observations_number_in_latest_rotation)=Stock::calcInfoForEachRotationForSpecificuser($user);
        if(array_key_exists($rotation->id,$all_rotations_table))
            return view('Rotations.Observations.User.show', [
                'user' => $user,
                'rotation_table' => $all_rotations_table[$rotation->id],
            ]);
        return view('Rotations.Observations.User.show',compact('rotation','user'));
    }



        //Exel
        /**
    * @return \Illuminate\Support\Collection
    */
    public function exportObservations(Rotation $rotation)
    {
        return Excel::download(new ObservationsExport($rotation), 'المراقبات الإمتحانية.xlsx');
        //return redirect()->back()->withSuccess(__('تم تحميل ملف المراقبات بنجاح'));
    }
    public function exportObservationsInSpecificDay(Rotation $rotation,$day)
    {
        return Excel::download(new exportObservationsInSpecificDay($rotation,$day), 'المراقبات الإمتحانية.xlsx');
        //return redirect()->back()->withSuccess(__('تم تحميل ملف المراقبات بنجاح'));
    }
    // /**
    // * @return \Illuminate\Support\Collection
    // */
    // public function import()
    // {
    //     Excel::import(new UsersImport,request()->file('file'));

    //Excel::import(new UsersImport,request()->file('file'));

    }
