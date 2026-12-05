<div class="col-12 col-lg-4">
    <label for="start-date-filter" class="form-label small text-muted mb-1">Date Range</label>
    <div class="input-group input-group-sm">
        <input type="date" name="start_date" class="form-control grid-date-range-filter" id="start-date-filter" aria-label="Start date" value="{{ request('start_date', now()->startOfMonth()->toDateString()) }}">
        <span class="input-group-text">–</span>
        <input type="date" name="end_date" class="form-control grid-date-range-filter" id="end-date-filter" aria-label="End date" value="{{ request('end_date', now()->endOfMonth()->toDateString()) }}">
    </div>
</div>
