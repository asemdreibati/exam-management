<form method="post" action="{{ route('users.password', $user->id) }}" id="password" class="mt-5" style="scroll-margin-top: 80px;">
    @method('patch')
    @csrf
    <h4>تغيير كلمة المرور</h4>
    @foreach ([
        'current_password' => ['كلمة المرور الحالية', 'current-password'],
        'password' => ['كلمة المرور الجديدة', 'new-password'],
        'password_confirmation' => ['تأكيد كلمة المرور الجديدة', 'new-password'],
    ] as $field => [$label, $autocomplete])
        <div class="mb-3">
            <label for="{{ $field }}" class="form-label">{{ $label }} :</label>
            <input type="password" class="form-control" id="{{ $field }}" name="{{ $field }}" autocomplete="{{ $autocomplete }}" required>
            @error($field)
                <span class="text-danger text-left">{{ $message }}</span>
            @enderror
        </div>
    @endforeach
    <button type="submit" class="btn btn-primary">تغيير كلمة المرور</button>
</form>
