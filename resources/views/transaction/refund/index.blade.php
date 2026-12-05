@extends('layouts.app')

@section('content')
<div class="container">
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Refund List</span>
            @if(auth()->user()->role === 'admin')
            <a href="{{ route('transaction.refunds.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-circle"></i> Add New Refund
            </a>
            @endif
        </div>
        <div class="card-body">
            <div class="row g-2 align-items-end p-3 mb-3 rounded border bg-light mx-0">
                <div class="col-6 col-lg-3">
                    <label for="status-filter" class="form-label small text-muted mb-1">Status</label>
                    <select class="form-select form-select-sm" id="status-filter">
                        <option value="">All Status</option>
                        <option value="posted">Posted</option>
                        <option value="void">Void</option>
                    </select>
                </div>
                @include('shared.grid-date-filters')
                <div class="col-12 col-lg-2 d-grid">
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-reset-filter">Reset</button>
                </div>
            </div>
            <table id="refundTable" class="table table-bordered table-hover">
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
        var table = $('#refundTable').DataTable({
            processing: true,
            serverSide: true,
            paging: false,
            ajax: {
                url: "{{ route('api.refunds.datatables') }}",
                data: function(d) {
                    d.status = $('#status-filter').val();
                    d.start_date = $('#start-date-filter').val();
                    d.end_date = $('#end-date-filter').val();
                }
            },
            columns: [
                { data: 'cash_bank_number', name: 'cash_bank_number', orderable: false },
                { data: 'contact_name', name: 'contact_name', orderable: false },
                { data: 'cash_bank_date', name: 'cash_bank_date' },
                { 
                    data: 'allocation', 
                    name: 'allocation',
                    render: function(data) {
                        // Refund disimpan negatif, tampilkan nilai absolut
                        return 'Rp ' + new Intl.NumberFormat('id-ID', {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2
                        }).format(Math.abs(data));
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
                    data: 'action',
                    name: 'action',
                    orderable: false,
                    searchable: false
                }
            ],
            order: [[2, 'desc']]
        });

        $('#status-filter, .grid-date-range-filter').on('change', function() {
            table.ajax.reload();
        });

        $('#btn-reset-filter').on('click', function() {
            $('#status-filter').val('');
            $('#start-date-filter').val("{{ now()->startOfMonth()->toDateString() }}");
            $('#end-date-filter').val("{{ now()->endOfMonth()->toDateString() }}");
            table.ajax.reload();
        });

        // Handle void button click
        $(document).on('click', '.btn-void', function() {
            const id = $(this).data('id');
            
            Swal.fire({
                title: 'Are you sure?',
                text: "This refund will be voided!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'Yes, void it!'
            }).then((result) => {
                if (result.isConfirmed) {
                    $.ajax({
                        url: `/api/refunds/${id}`,
                        method: 'DELETE',
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                        },
                        success: function(response) {
                            if (response.success) {
                                Swal.fire('Voided!', response.message, 'success');
                                $('#refundTable').DataTable().ajax.reload();
                            }
                        },
                        error: function(xhr) {
                            Swal.fire('Error!', xhr.responseJSON?.message || 'Failed to void refund', 'error');
                        }
                    });
                }
            });
        });
    });
</script>
@endpush
