@extends('layouts.app')

@section('content')
<div class="container">
    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-0">
                <i class="fas fa-money-bill-wave me-2"></i>
                List of Hutang Asuransi
            </h5>
            <small class="text-muted">Manage payments to insurance companies</small>
            <div class="float-end">
                <button type="button" class="btn btn-primary btn-sm" id="btn-print-selected" disabled>
                    <i class="fas fa-print me-1"></i> Print Selected
                </button>
            </div>
        </div>
        <div class="card-body">
            <div class="row g-2 align-items-end p-3 mb-3 rounded border bg-light mx-0">
                <div class="col-6 col-lg-2">
                    <label for="status-filter" class="form-label small text-muted mb-1">Status</label>
                    <select class="form-select form-select-sm" id="status-filter">
                        <option value="">All Status</option>
                        <option value="pending">Pending</option>
                        <option value="paid">Paid</option>
                        <option value="cancelled">Cancelled</option>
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
                    <label for="insurance-type-filter" class="form-label small text-muted mb-1">Placing Type</label>
                    <select class="form-select form-select-sm" id="insurance-type-filter">
                        <option value="">All Types</option>
                    </select>
                </div>
                @include('shared.grid-date-filters')
                <div class="col-12 col-lg-2 d-grid">
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-reset-filter">Reset</button>
                </div>
            </div>
            <table class="table table-new table-hover table-striped table-bordered" id="cashout-table">
                <thead class="table-header">
                    <tr>
                        <th class="text-center" style="width: 40px;">
                            <input type="checkbox" id="select-all" />
                        </th>
                        <th>Nomor Hutang</th>
                        <th>Date</th>
                        <th>Debit Note</th>
                        <th>Insurance Company</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Actions</th>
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
        var selectedCashoutIds = new Set();

        var table = $('#cashout-table').DataTable({
            processing: true,
            serverSide: true,
            paging: false,
            ajax: {
                url: "{{ route('api.cashouts.datatables') }}",
                data: function(d) {
                    d.status = $('#status-filter').val();
                    d.currency_code = $('#currency-filter').val();
                    d.contract_type_id = $('#insurance-type-filter').val();
                    d.start_date = $('#start-date-filter').val();
                    d.end_date = $('#end-date-filter').val();
                }
            },
            columns: [
                {
                    data: 'id',
                    name: 'id',
                    orderable: false,
                    searchable: false,
                    className: 'text-center',
                    render: function(data) {
                        return '<input type="checkbox" class="cashout-select" value="' + data + '">';
                    }
                },
                { 
                    data: 'number', 
                    name: 'number',
                    render: function(data, type, row) {
                        return '<a href="{{ route('transaction.cashouts.index') }}/' + row.id + '">' + data + '</a>';
                    }
                },
                { 
                    data: 'date_display', 
                    name: 'date_display' 
                },
                { 
                    data: 'debit_note_number', 
                    name: 'debit_note_number' 
                },
                { 
                    data: 'insurance_name', 
                    name: 'insurance_name' 
                },
                { 
                    data: 'amount_display', 
                    name: 'amount_display', 
                    className: 'text-end' 
                },
                { 
                    data: 'status_badge', 
                    name: 'status_badge',
                    orderable: false,
                    searchable: false
                },
                {
                    data: 'action',
                    name: 'action',
                    orderable: false,
                    searchable: false
                }
            ],
            order: [[1, 'desc']] // Order by date desc
        });

        $.get("{{ route('api.contract-types.index') }}", function(contractTypes) {
            contractTypes.forEach(function(type) {
                $('#insurance-type-filter').append(
                    $('<option>', { value: type.id, text: type.name })
                );
            });
        });

        $('#status-filter, #currency-filter, #insurance-type-filter, .grid-date-range-filter').on('change', function() {
            table.ajax.reload();
        });

        $('#btn-reset-filter').on('click', function() {
            $('#status-filter, #currency-filter, #insurance-type-filter').val('');
            $('#start-date-filter').val("{{ now()->startOfMonth()->toDateString() }}");
            $('#end-date-filter').val("{{ now()->endOfMonth()->toDateString() }}");
            table.ajax.reload();
        });

        function updatePrintSelectedState() {
            $('#btn-print-selected').prop('disabled', selectedCashoutIds.size === 0);
        }

        function syncSelectedFromPage() {
            $('.cashout-select').each(function() {
                const id = $(this).val();
                if ($(this).is(':checked')) {
                    selectedCashoutIds.add(id);
                } else {
                    selectedCashoutIds.delete(id);
                }
            });
        }

        $('#select-all').on('change', function() {
            $('.cashout-select').prop('checked', $(this).is(':checked'));
            syncSelectedFromPage();
            updatePrintSelectedState();
        });

        $(document).on('change', '.cashout-select', function() {
            const total = $('.cashout-select').length;
            $('#select-all').prop('checked', total > 0 && total === $('.cashout-select:checked').length);
            syncSelectedFromPage();
            updatePrintSelectedState();
        });

        $('#btn-print-selected').on('click', function() {
            const ids = Array.from(selectedCashoutIds);
            if (ids.length > 0) {
                window.open("{{ route('transaction.cashouts.print-selected') }}?ids=" + ids.join(','), '_blank');
            }
        });

        table.on('draw', function() {
            $('.cashout-select').each(function() {
                $(this).prop('checked', selectedCashoutIds.has($(this).val()));
            });
            const total = $('.cashout-select').length;
            $('#select-all').prop('checked', total > 0 && total === $('.cashout-select:checked').length);
            updatePrintSelectedState();
        });
    });

    function markAsPaid(id) {
        if (confirm('Are you sure you want to mark this cashout as paid?')) {
            $.ajax({
                url: "{{ url('/api/cashout') }}/" + id + "/mark-paid",
                method: "POST",
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                success: function(response) {
                    if (response.success !== false) {
                        Swal.fire('Success!', response.message, 'success');
                        $('#cashout-table').DataTable().ajax.reload();
                    }
                },
                error: function(xhr) {
                    Swal.fire('Error!', 'Failed to update cashout status', 'error');
                }
            });
        }
    }

    function markAsCancelled(id) {
        if (confirm('Are you sure you want to cancel this cashout?')) {
            $.ajax({
                url: "{{ url('/api/cashout') }}/" + id + "/mark-cancelled",
                method: "POST",
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                success: function(response) {
                    if (response.success !== false) {
                        Swal.fire('Success!', response.message, 'success');
                        $('#cashout-table').DataTable().ajax.reload();
                    }
                },
                error: function(xhr) {
                    Swal.fire('Error!', 'Failed to update cashout status', 'error');
                }
            });
        }
    }

    function viewCashout(id) {
        window.location.href = "{{ route('transaction.cashouts.index') }}/" + id;
    }
</script>
@endpush