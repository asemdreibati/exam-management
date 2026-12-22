{{-- Asks before resetting a part of a rotation. A link to "#{{ $id }}" opens it. --}}
<div class="modal fade" id="{{ $id }}" aria-hidden="true" aria-labelledby="{{ $id }}Label" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="{{ $id }}Label"><b>{{ $title }}</b></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">{{ $description }}</div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <form method="POST" action="{{ $action }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger" onclick="showPopUpCubic()">تهيئة</button>
                </form>
            </div>
        </div>
    </div>
</div>
