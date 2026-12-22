@extends('layouts.app-master')
@section('content')
    <div class="bg-light p-2 rounded">
        <h1 class="text-center"> إنشاء إعتراضات <mark>{{ $user->username }}</mark> في {{ $rotation->name }}  - {{ $rotation->year }} </h1>
        <div class="container-fluid p-2 rounded">
            <div class="mt-2">
                @include('layouts.partials.messages')
            </div>
            @if($exams_by_day->isNotEmpty())
            <form method="POST" action="{{route('rotations.objections.store',[$rotation,$user])}}">
                @csrf
                @include('Rotations.Objections.form_fields', ['objections' => []])
                <button type="submit" class="btn btn-dark">Create Objections</button>
                
            </form>
        @else
        <div class="alert text-black alert-success" role="alert" style="margin-top: 20px;">
            <h4 class="alert-heading">Sorry<h4>
            <p>The Program has not any course yet .</p>
            <hr>
            <p class="mb-0">Whenever you need to add a new course, click the green button .</p>
           <h1><a href="{{url()->previous()}}" class="btn btn-secondary"> Back</a></h1>
           {{-- problem in back --}}
        </div>
      @endif
      </div>
    </div>
@endsection
