{{-- $liveClass, $class (button size): makes the class free, or charges for it again --}}
<form method="POST" action="{{ route('admin.live_classes.free', $liveClass->id) }}" class="d-inline"
    onsubmit="return confirm(this.dataset.question)"
    data-question="{{ $liveClass->is_free
        ? "Charge for \"{$liveClass->title}\" again? Students who already enrolled keep their place."
        : "Make \"{$liveClass->title}\" free? Any student can then enroll without paying. Students who already paid are not refunded." }}">
    @csrf
    @method('PUT')
    <input type="hidden" name="is_free" value="{{ $liveClass->is_free ? 0 : 1 }}">
    <button type="submit" class="btn {{ $class ?? '' }} {{ $liveClass->is_free ? 'btn-outline-secondary' : 'btn-outline-success' }}">
        {{ $liveClass->is_free ? 'Stop free' : 'Make free' }}
    </button>
</form>
