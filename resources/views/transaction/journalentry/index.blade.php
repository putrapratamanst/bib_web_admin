@extends('layouts.app')

@section('content')
<div class="container">
    <div class="card">
        <div class="card-header">
            List of Journal Entries
            <div class="float-end">
                @if(auth()->user()->role === 'admin')
                <a href="{{ route('transaction.journal-entries.create') }}" class="btn btn-primary btn-sm">
                    Add New Journal Entry
                </a>
                @endif
            </div>
        </div>
        <div class="card-body">
            <div class="row g-2 align-items-end p-3 mb-3 rounded border bg-light mx-0">
                <div class="col-6 col-lg-3">
                    <label for="status-filter" class="form-label small text-muted mb-1">Status</label>
                    <select class="form-select form-select-sm" id="status-filter">
                        <option value="">All Status</option>
                        <option value="draft">Draft</option>
                        <option value="posted">Posted</option>
                    </select>
                </div>
                <div class="col-12 col-lg-5">
                    <label for="from-month-filter" class="form-label small text-muted mb-1">Period (From – To Month)</label>
                    <div class="input-group input-group-sm">
                        <input type="month" class="form-control" id="from-month-filter" lang="en-CA" value="{{ now()->format('Y-m') }}">
                        <span class="input-group-text">–</span>
                        <input type="month" class="form-control" id="to-month-filter" lang="en-CA" value="{{ now()->format('Y-m') }}">
                    </div>
                </div>
                <div class="col-12 col-lg-2 d-grid">
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-reset-filter">Reset</button>
                </div>
            </div>
            <table class="table table-new table-hover table-striped table-bordered" id="journal-table">
                <thead class="table-header">
                    <tr>
                        <th>Number</th>
                        <th>Date</th>
                        <th>Reference</th>
                        <th>Amount</th>
                        <th width="10%">Actions</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        var table = $('#journal-table').DataTable({
            processing: true,
            serverSide: true,
            paging: false,
            ajax: {
                url: "{{ route('api.journal-entries.datatables') }}",
                data: function(d) {
                    d.status = $('#status-filter').val();
                    d.from_month = $('#from-month-filter').val();
                    d.to_month = $('#to-month-filter').val();
                }
            },
            columns: [
                { 
                    data: 'number', 
                    name: 'number',
                    render: function(data, type, row) {
                        return '<a href="{{ route('transaction.journal-entries.index') }}/' + row.id + '">' + data + '</a>';
                    }
                },
                { data: 'date_formatted', name: 'date_formatted' },
                { data: 'reference', name: 'reference' },
                { data: 'amount_formatted', name: 'amount_formatted', className: 'text-end' },
                { 
                    data: 'id',
                    name: 'actions',
                    orderable: false,
                    searchable: false,
                    render: function(data, type, row) {
                        return '<a href="{{ route("transaction.journal-entries.index") }}/' + data + '/print" target="_blank" class="btn btn-sm btn-info"><i class="fas fa-print"></i></a>';
                    }
                }
            ]
        });

        $('#status-filter, #from-month-filter, #to-month-filter').on('change', function() {
            table.ajax.reload();
        });

        $('#btn-reset-filter').on('click', function() {
            $('#status-filter').val('');
            $('#from-month-filter, #to-month-filter').val("{{ now()->format('Y-m') }}");
            table.ajax.reload();
        });
    });
</script>
@endpush