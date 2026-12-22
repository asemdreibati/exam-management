<form method="post" action="{{ route('users.password', $user->id) }}" id="change-password" class="mt-5" dir="rtl" style="scroll-margin-top: 80px;">
    @method('patch')
    @csrf
    <h4>تغيير كلمة المرور</h4>
    @php
        $fields = [
            'password' => ['كلمة المرور الجديدة', 'new-password'],
            'password_confirmation' => ['تأكيد كلمة المرور الجديدة', 'new-password'],
        ];
        if (Auth::user()->is($user)) {
            $fields = ['current_password' => ['كلمة المرور الحالية', 'current-password']] + $fields;
        }
    @endphp
    @unless(Auth::user()->is($user))
        <p>إذا نسي العضو كلمة مروره، ضع له كلمة جديدة وأعطه إياها بنفسك. يستطيع تغييرها لاحقاً من صفحة بياناته.</p>
    @endunless
    @foreach ($fields as $field => [$label, $autocomplete])
        <div class="mb-3">
            <label for="{{ $field }}" class="form-label">{{ $label }} :</label>
            <input type="password" class="form-control" id="{{ $field }}" name="{{ $field }}" autocomplete="{{ $autocomplete }}" required>
            @error($field)
                <span class="text-danger">{{ $message }}</span>
            @enderror
        </div>
    @endforeach
    <button type="submit" class="btn btn-primary">تغيير كلمة المرور</button>
</form>
