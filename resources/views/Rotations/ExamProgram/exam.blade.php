{{-- One exam in the program table. A course can be removed from the program until staff are assigned to its rooms. --}}
@php $has_rooms = in_array($course->id, $courses_with_rooms); @endphp
<div class="mb-3">
    <h5 class="course-name">{{ $course->course_name }}</h5>
    <div class="controll">
        @if(Auth::user()->isAdmin())
            @if($has_rooms && !$expire_rotation_date)
                <a href="{{ route('rotations.course.edit', [$rotation->id, $course->id]) }}" class="btn btn-info btn-sm btn-outline-light rounded">Edit</a>
            @endif
            @if($has_rooms && $has_staff)
                <a href="{{ route('rotations.course.show', [$rotation->id, $course->id]) }}" class="btn btn-warning btn-sm btn-outline-light rounded">Show</a>
            @else
                <a href="#exampleModalToggle{{ $course->id }}" data-bs-toggle="modal" class="btn btn-danger btn-sm btn-outline-light rounded">حذف</a>
                @include('layouts.partials.popUpDelete', ['route_info' => ['rotations.course.delete_course_from_program', $rotation->id, $course->id], 'description' => "هل أنت متأكد أنك تريد حذف المقرر $course->course_name"])
            @endif
        @endif
        <span class="badge bg-secondary m-0">{{ gmdate('H:i A', strtotime($course->pivot->time)) }}</span>
    </div>
</div>
