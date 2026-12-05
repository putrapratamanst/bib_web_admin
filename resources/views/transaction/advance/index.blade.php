@extends('layouts.app')

@section('content')
<div class="container">
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Advance Payment List</span>
            @if(auth()->user()->role === 'admin')
            <a href="{{ route('transaction.advances.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-circle"></i> Add New Advance
            </a>
            @endif
        </div>
        <div class="card-body">
            <div class="row g-2 align-items-end p-3 mb-3 rounded border bg-light mx-0">
                <div class="col-6 col-lg-2">
                    <label for="status-filter" class="form-label small text-muted mb-1">Status</label>
                    <select class="form-select form-select-sm" id="status-filter">
                        <option value="">All Status</option>
                        <option value="posted">Posted</option>
                        <option value="void">Void</option>
                    </select>
                </div>
                <div class="col-6 col-lg-2">
                    <label for="start-date-filter" class="form-label small text-muted mb-1">Date From</label>
                    <input type="date" class="form-control form-control-sm" id="start-date-filter" value="{{ request('start_date', now()->startOfMonth()->toDateString()) }}">
                </div>
                <div class="col-6 col-lg-2">
                    <label for="end-date-filter" class="form-label small text-muted mb-1">Date To</label>
                    <input type="date" class="form-control form-control-sm" id="end-date-filter" value="{{ request('end_date', now()->endOfMonth()->toDateString()) }}">
                </div>
                <div class="col-12 col-lg-2 d-grid">
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-reset-filter">Reset</button>
                </div>
            </div>
            <table id="advanceTable" class="table table-bordered table-hover">
                <thead>
                    <tr>
                        <th>Cash Bank Number</th>
                        <th>Contact</th>
                        <th>Date</th>
                        <th>Amount</th>
                        <th>Description</th>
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
        var table = $('#advanceTable').DataTable({
            processing: true,
            serverSide: true,
            paging: false,
            ajax: {
                url: "{{ route('api.advances.datatables') }}",
                data: function(d) {
                    d.status = $('#status-filter').val();
                    d.start_date = $('#start-date-filter').val();
                    d.end_date = $('#end-date-filter').val();
                }
            },
            columns: [
                { data: 'cash_bank_number', name: 'cash_bank_number' },
                { data: 'contact_name', name: 'contact_name' },
                { data: 'cash_bank_date', name: 'cash_bank.date' },
                { 
                    data: 'allocation', 
                    name: 'allocation',
                    render: function(data) {
                        return 'Rp ' + new Intl.NumberFormat('id-ID', {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2
                        }).format(data);
                    }
                },
                { data: 'description', name: 'description', defaultContent: '-' },
                { 
                    data: 'status', 
                    name: 'status',
                    render: function(data) {
                        let badge = 'secondary';
                        if (data === 'posted') badge = 'success';
                        if (data === 'void') badge = 'danger';
                        return '<span class="badge bg-' + badge + '">' + data + '</span>';
                    }
                },
                {
                    data: 'id',
                    orderable: false,
                    searchable: false,
                    render: function(data, type, row) {
                        let actions = `
                            <a href="/transaction/advances/${data}" class="btn btn-info btn-sm">
                                <i class="bi bi-eye"></i>
                            </a>
                        `;
                        if (row.status === 'posted') {
                            actions += `
                                <button class="btn btn-danger btn-sm" onclick="voidAdvance('${data}')">
                                    <i class="bi bi-x-circle"></i> Void
                                </button>
                            `;
                        }
                        return actions;
                    }
                }
            ]
        });

        $('#status-filter, #start-date-filter, #end-date-filter').on('change', function() {
            table.ajax.reload();
        });

        $('#btn-reset-filter').on('click', function() {
            $('#status-filter').val('');
            $('#start-date-filter').val("{{ now()->startOfMonth()->toDateString() }}");
            $('#end-date-filter').val("{{ now()->endOfMonth()->toDateString() }}");
            table.ajax.reload();
        });
    });

    function voidAdvance(id) {
        Swal.fire({
            text: 'Are you sure want to void this advance payment?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, void it!',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: `/api/advances/${id}`,
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    success: function(response) {
                        Swal.fire({
                            text: response.message,
                            icon: 'success'
                        }).then(() => {
                            $('#advanceTable').DataTable().ajax.reload();
                        });
                    },
                    error: function(xhr) {
                        Swal.fire({
                            text: 'Failed to void advance: ' + xhr.responseJSON.message,
                            icon: 'error'
                        });
                    }
                });
            }
        });
    }
</script>
@endpush
