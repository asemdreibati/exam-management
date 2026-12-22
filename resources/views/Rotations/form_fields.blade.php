{{-- Fields shared by the forms that create a rotation ($rotation is null) and edit one. --}}
<div class="mb-3">
    <label for="name" class="form-label">أسم الدورة :</label>
    <input value="{{ old('name', $rotation?->name) }}"
        type="text"
        class="form-control"
        id="name"
        name="name"
        list="rotation_names"
        maxlength="255"
        autocomplete="off" required>
    <datalist id="rotation_names">
        <option value="الدورة الفصلية الأولى"></option>
        <option value="الدورة الفصلية الثانية"></option>
        <option value="الدورة الفصلية الثالثة"></option>
    </datalist>
    @error('name')
        <span class="text-danger text-left">{{ $message }}</span>
    @enderror
</div>
<div class="mb-3">
    <label for="start_date" class="form-label">تاريخ بداية الدورة :</label>
    <input value="{{ old('start_date', $rotation?->start_date) }}"
        type="date"
        class="form-control"
        id="start_date"
        name="start_date" required>
    @error('start_date')
        <span class="text-danger text-left">{{ $message }}</span>
    @enderror
</div>
<div class="mb-3">
    <label for="end_date" class="form-label">تاريخ نهاية الدورة :</label>
    <input value="{{ old('end_date', $rotation?->end_date) }}"
        type="date"
        class="form-control"
        id="end_date"
        name="end_date" required>
    @error('end_date')
        <span class="text-danger text-left">{{ $message }}</span>
    @enderror
</div>
<div class="mb-3">
    <label for="year" class="form-label">السنة :</label>
    <input value="{{ old('year', $rotation?->year) }}"
        type="number"
        class="form-control"
        id="year"
        name="year"
        min="2000"
        max="2100" required>
    @error('year')
        <span class="text-danger text-left">{{ $message }}</span>
    @enderror
</div>
<div class="mb-3">
    <label for="faculty_id" class="form-label">الكلية :</label>
    <select class="form-control" id="faculty_id" name="faculty_id" required>
        @foreach (App\Models\Faculty::toBase()->get() as $faculty)
            <option value="{{ $faculty->id }}" @selected(old('faculty_id', $rotation?->faculty_id) == $faculty->id)>{{ $faculty->name }}</option>
        @endforeach
    </select>
    @error('faculty_id')
        <span class="text-danger text-left">{{ $message }}</span>
    @enderror
</div>
<script>
    // A new rotation belongs to the year it starts in unless another year is typed.
    document.getElementById('start_date').addEventListener('change', (event) => {
        document.getElementById('end_date').min = event.target.value;
        const year = document.getElementById('year');
        if (!year.value && event.target.value) {
            year.value = event.target.value.slice(0, 4);
        }
    });
</script>
