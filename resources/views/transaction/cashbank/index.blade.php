@extends('layouts.app')

@section('content')
<div class="container">
    <div class="card">
        <div class="card-header">
            List of Cash &amp; Bank
            <div class="float-end">
                @if(auth()->user()->role === 'admin')
                <a href="{{ route('transaction.cash-banks.create') }}" class="btn btn-primary btn-sm">
                    Add New
                </a>
                @endif
            </div>
        </div>
        <div class="card-body">
            <div class="row g-2 align-items-end p-3 mb-3 rounded border bg-light mx-0">
                <div class="col-6 col-lg-2">
                    <label for="type-filter" class="form-label small text-muted mb-1">Type</label>
                    <select class="form-select form-select-sm" id="type-filter">
                        <option value="">All Types</option>
                        <option value="receive">Receive</option>
                        <option value="pay">Pay</option>
                    </select>
                </div>
                <div class="col-6 col-lg-2">
                    <label for="status-filter" class="form-label small text-muted mb-1">Status</label>
                    <select class="form-select form-select-sm" id="status-filter">
                        <option value="">All Status</option>
                        <option value="draft">Draft</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Rejected</option>
                    </select>
                </div>
                <div class="col-6 col-lg-2">
                    <label for="currency-filter" class="form-label small text-muted mb-1">Currency</label>
                    <select class="form-select form-select-sm" id="currency-filter">
                        <option value="">All Currency</option>
                        <option value="IDR">IDR</option>
                        <option value="USD">USD</option>
                    </select>
                </div>
                <div class="col-12 col-lg-4">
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
            <table class="table table-new table-hover table-striped table-bordered" id="contact-table">
                <thead class="table-header">
                    <tr>
                        <th>Number</th>
                        <th>Type</th>
                        <th>Contact</th>
                        <th>Date</th>
                        <th>Currency</th>
                        <th>Amount</th>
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
        var table = $('#contact-table').DataTable({
            processing: true,
            serverSide: true,
            paging: false,
            ajax: {
                url: "{{ route('api.cash-banks.datatables') }}",
                data: function(d) {
                    d.type = $('#type-filter').val();
                    d.status = $('#status-filter').val();
                    d.currency_code = $('#currency-filter').val();
                    d.from_month = $('#from-month-filter').val();
                    d.to_month = $('#to-month-filter').val();
                }
            },
            columns: [
                { data: 'number', name: 'number', 
                    render: function(data, type, row) {
                        var url = "{{ url('transaction/cash-banks') }}/" + row.id + "/edit";
                        return '<a href="' + url + '" class="text-primary fw-bold">' + data + '</a>';
                 },
                },
                { 
                    data: 'type', 
                    render: function (data, type) {
                        if (data == 'receive') {
                            return '<span class="badge bg-success">Receive</span>';
                        } else {
                            return '<span class="badge bg-danger">Pay</span>';
                        }
                    }
                },
                { data: 'contact_name', name: 'contact_name' },
                { data: 'display_date', name: 'date', className: 'text-start' },
                { data: 'currency_code', name: 'currency_code', className: 'text-start' },
                { data: 'display_amount', name: 'amount', className: 'text-end' }
            ]
        });

        $('#type-filter, #status-filter, #currency-filter, #from-month-filter, #to-month-filter').on('change', function() {
            table.ajax.reload();
        });

        $('#btn-reset-filter').on('click', function() {
            $('#type-filter, #status-filter, #currency-filter').val('');
            $('#from-month-filter, #to-month-filter').val("{{ now()->format('Y-m') }}");
            table.ajax.reload();
        });
    });
</script>
@endpush