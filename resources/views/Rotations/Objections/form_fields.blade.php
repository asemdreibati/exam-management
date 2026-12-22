{{-- The exam program with a checkbox per exam. $objections holds the course ids already objected to. --}}
<table class="table">
    @include('Rotations.ExamProgram.table_head')
    <tbody>
        @foreach($exams_by_day as $date => $exams_by_year)
            <tr>
                <td class="date" align="center" height="100">
                    <input type="checkbox" class="float-start" style="width: 40px; height: 40px; cursor: pointer;"
                        onclick="selectDay(this)" @checked($exams_by_year->flatten()->pluck('id')->intersect($objections)->isNotEmpty())>
                    <b>{{ date('l d-m-Y', strtotime($date)) }}</b>
                </td>
                @for($year = 1; $year <= 5; $year++)
                    <td class="course" align="center">
                        @foreach($exams_by_year[$year] ?? [] as $course)
                            <label class="d-block mb-3 float-none" style="direction: ltr; cursor: pointer;">
                                <input type="checkbox" class="align-middle" style="width: 40px; height: 40px; cursor: pointer;"
                                    name="courses_objections_ids[{{ $course->id }}]" value="{{ $course->id }}"
                                    data-sitting="{{ $date }} {{ $course->pivot->time }}" onclick="selectSitting(this)"
                                    @checked(in_array($course->id, $objections))>
                                <span class="badge bg-warning">{{ gmdate('H:i A', strtotime($course->pivot->time)) }}</span>
                                <span class="h5 course-name d-block mt-2">{{ $course->course_name }}</span>
                            </label>
                        @endforeach
                    </td>
                @endfor
            </tr>
        @endforeach
    </tbody>
</table>
<script>
    // An objection covers every exam held at the same date and time.
    function selectSitting(exam) {
        document.querySelectorAll(`[data-sitting="${exam.dataset.sitting}"]`).forEach(other => other.checked = exam.checked);
    }

    function selectDay(day) {
        day.closest('tr').querySelectorAll('[data-sitting]').forEach(exam => exam.checked = day.checked);
    }
</script>
