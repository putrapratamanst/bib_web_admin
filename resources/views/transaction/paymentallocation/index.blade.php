@extends('layouts.app')

@section('content')
<div class="container">
    <div class="card">
        <div class="card-header">
            List of Payment &amp; Allocation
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
                    <label for="currency-filter" class="form-label small text-muted mb-1">Currency</label>
                    <select class="form-select form-select-sm" id="currency-filter">
                        <option value="">All Currency</option>
                        <option value="IDR">IDR</option>
                        <option value="USD">USD</option>
                    </select>
                </div>
                <div class="col-6 col-lg-2">
                    <label for="status-filter" class="form-label small text-muted mb-1">Status</label>
                    <select class="form-select form-select-sm" id="status-filter">
                        <option value="">All Statuses</option>
                        <option value="available">Available</option>
                        <option value="fully_allocated">Fully Allocated</option>
                        <option value="advance_applied">Advance Applied</option>
                        <option value="advance_payment">Advance Payment</option>
                    </select>
                </div>
                @include('shared.grid-date-filters')
                <div class="col-12 col-lg-2 d-grid">
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-reset-filter">Reset</button>
                </div>
            </div>
            <table class="table table-new table-hover table-bordered" id="contact-table">
                <thead class="table-header">
                    <tr>
                        <th>Number</th>
                        <th>Type</th>
                        <th>Contact</th>
                        <th>Date</th>
                        <th>Currency</th>
                        <th>Amount</th>
                        <th>Available</th>
                        <th>Status</th>
                        <th>Action</th>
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
                url: "{{ route('api.payment-allocations.datatables') }}",
                data: function(d) {
                    d.type = $('#type-filter').val();
                    d.currency_code = $('#currency-filter').val();
                    d.status = $('#status-filter').val();
                    d.start_date = $('#start-date-filter').val();
                    d.end_date = $('#end-date-filter').val();
                }
            },
            columns: [
                { data: 'number', name: 'number', 
                    render: function(data, type, row) {
                        if (row.is_advance) {
                            return '<a href="{{ route("transaction.advances.index") }}/' + row.advance_id + '">' + data + '</a>';
                        }
                        if (row.has_advance) {
                            return '<span class="text-muted">' + data + '</span>';
                        }
                        return '<a href="{{ route("transaction.payment-allocations.index") }}/' + row.id + '">' + data + '</a>';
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
                { data: 'display_amount', name: 'amount', className: 'text-end' },
                { 
                    data: 'available_for_allocation_formatted', 
                    name: 'available_for_allocation',
                    className: 'text-end',
                    render: function(data, type, row) {
                        if (row.has_advance) {
                            return '<span class="text-muted">Rp ' + data + '</span>';
                        }
                        return 'Rp ' + data;
                    }
                },
                { 
                    data: 'has_advance',
                    orderable: false,
                    searchable: false,
                    render: function(data, type, row) {
                        if (row.is_advance) {
                            return '<span class="badge bg-info text-dark"><i class="bi bi-cash-coin"></i> Advance Payment</span>';
                        }
                        if (data) {
                            return '<span class="badge bg-warning text-dark"><i class="bi bi-lock-fill"></i> Advance Applied</span>';
                        }
                        if (row.is_fully_allocated) {
                            return '<span class="badge bg-secondary">Fully Allocated</span>';
                        }
                        return '<span class="badge bg-success-subtle text-success border border-success">Available</span>';
                    }
                },
                {
                    data: null,
                    orderable: false,
                    searchable: false,
                    render: function(data, type, row) {
                        if (!row.has_posted_allocation) {
                            return '';
                        }
                        var printUrl = row.type === 'receive' 
                            ? '{{ route("transaction.payment-allocations.print", ":id") }}'.replace(':id', row.id)
                            : '{{ route("transaction.payment-allocations.print-payment", ":id") }}'.replace(':id', row.id);
                        return '<a href="' + printUrl + '" class="btn btn-sm btn-outline-primary" target="_blank" title="Print"><i class="bi bi-printer"></i></a>';
                    }
                }
            ],
            rowCallback: function(row, data) {
                if (data.is_advance) {
                    $(row).addClass('table-info');
                } else if (data.has_advance) {
                    $(row).addClass('table-warning');
                } else if (data.is_fully_allocated) {
                    $(row).addClass('table-secondary');
                }
            }
        });

        $('#type-filter, #currency-filter, #status-filter, .grid-date-range-filter').on('change', function() {
            table.ajax.reload();
        });

        $('#btn-reset-filter').on('click', function() {
            $('#type-filter, #currency-filter, #status-filter').val('');
            $('#start-date-filter').val("{{ now()->startOfMonth()->toDateString() }}");
            $('#end-date-filter').val("{{ now()->endOfMonth()->toDateString() }}");
            table.ajax.reload();
        });
    });
</script>
@endpush