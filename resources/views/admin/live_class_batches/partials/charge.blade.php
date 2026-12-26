{{-- $chargePer, $price, $locked: students have joined, so how it charges can't change. --}}
<div class="mb-3">
    <label for="charge_per" class="form-label">How students pay</label>
    <select name="charge_per" id="charge_per" class="form-select @error('charge_per') is-invalid @enderror" required @disabled($locked)>
        <option value="class" @selected($chargePer !== 'batch')>Each class separately</option>
        <option value="batch" @selected($chargePer === 'batch')>Once for the whole batch, all classes included</option>
    </select>
    @if ($locked)
        <input type="hidden" name="charge_per" value="{{ $chargePer }}">
        <div class="form-text">This can't be changed because students have already joined.</div>
    @endif
    @error('charge_per')
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>
<div class="row mb-3">
    <div class="col-md-6">
        <label for="batch_price" class="form-label">Price (Rs.)</label>
        <input type="number" step="0.01" min="0" name="price" id="batch_price" class="form-control @error('price') is-invalid @enderror" value="{{ $price }}">
        <div class="form-text" id="batch_price_help"></div>
        @error('price')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
    <div class="col-md-6">
        <label for="total_classes" class="form-label">Total Classes</label>
        <input type="number" name="total_classes" id="total_classes" class="form-control @error('total_classes') is-invalid @enderror" value="{{ $totalClasses }}" required>
        @error('total_classes')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
</div>
<script>
    (function () {
        const select = document.getElementById('charge_per');
        const price = document.getElementById('batch_price');
        const update = () => {
            const whole = select.value === 'batch';
            price.required = whole;
            document.getElementById('batch_price_help').textContent = whole
                ? 'Taken from the wallet once, when the student joins.'
                : 'Used for each class the teacher adds. Joining the batch is free.';
        };
        select.addEventListener('change', update);
        update();
    })();
</script>
