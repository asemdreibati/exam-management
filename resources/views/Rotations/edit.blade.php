@extends('layouts.app-master')

@section('content')
    <div class="bg-light p-4 rounded">
        <div class="container mt-4">
            <h1 class="text-center m-0">
                تعديل الدورة الإمتحانية
                <a href="{{url()->previous()}}" class="btn btn-dark float-right">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-arrow-right-circle" viewBox="0 0 16 16">
                        <path fill-rule="evenodd" d="M1 8a7 7 0 1 0 14 0A7 7 0 0 0 1 8zm15 0A8 8 0 1 1 0 8a8 8 0 0 1 16 0zM4.5 7.5a.5.5 0 0 0 0 1h5.793l-2.147 2.146a.5.5 0 0 0 .708.708l3-3a.5.5 0 0 0 0-.708l-3-3a.5.5 0 1 0-.708.708L10.293 7.5H4.5z"/>
                    </svg> رجوع
                </a>
            </h1>
            <div class="mt-2">
                @include('layouts.partials.messages')
            </div>
            <form method="post" action="{{ route('rotations.update', $rotation->id) }}">
                @method('patch')
                @csrf
                @include('Rotations.form_fields')
                <button type="submit" class="btn btn-primary">تعديل</button>
                <a href="{{ route('rotations.index') }}" class="btn btn-default">إلغاء</a>
            </form>
        </div>

    </div>
@endsection
