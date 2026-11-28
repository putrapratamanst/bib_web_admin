@extends('layouts.app')

@section('content')
<div class="container">
    <div class="card">
        <div class="card-header">
            List of Credit Notes
            <div class="float-end">
                <button type="button" class="btn btn-outline-secondary btn-sm me-2" id="btn-print-selected" disabled>
                    <i class="fas fa-print me-1"></i> Print Selected
                </button>
                @if(auth()->user()->role === 'admin')
                <a href="{{ route('transaction.credit-notes.create') }}" class="btn btn-primary btn-sm">
                    Add New Credit Note
                </a>
                @endif
            </div>
        </div>
        <div class="card-body">
            <!-- Filter Section -->
            <div class="row g-2 align-items-end p-3 mb-3 rounded border bg-light mx-0">
                <div class="col-6 col-lg-2">
                    <label for="status-filter" class="form-label small text-muted mb-1">Status</label>
                    <select class="form-select form-select-sm" id="status-filter">
                        <option value="">All Status</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="draft">Draft</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                <div class="col-6 col-lg-2">
                    <label for="approval-status-filter" class="form-label small text-muted mb-1">Approval</label>
                    <select class="form-select form-select-sm" id="approval-status-filter">
                        <option value="">All Approval</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Rejected</option>
                    </select>
                </div>
                <div class="col-6 col-lg-2">
                    <label for="insurance-type-filter" class="form-label small text-muted mb-1">Insurance Type</label>
                    <select class="form-select form-select-sm" id="insurance-type-filter">
                        <option value="">All Types</option>
                        <!-- Options will be loaded via AJAX -->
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
                <div class="col-12 col-lg-3">
                    <label for="from-month-filter" class="form-label small text-muted mb-1">Period (From – To Month)</label>
                    <div class="input-group input-group-sm">
                        <input type="month" class="form-control" id="from-month-filter" lang="en-CA" value="{{ now()->format('Y-m') }}">
                        <span class="input-group-text">–</span>
                        <input type="month" class="form-control" id="to-month-filter" lang="en-CA" value="{{ now()->format('Y-m') }}">
                    </div>
                </div>
                <div class="col-12 col-lg-1 d-grid">
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-reset-filter">Reset</button>
                </div>
            </div>
            
            <div class="table-responsive">
                <table class="table table-new table-hover table-striped table-bordered" id="cn-table">
                    <thead class="table-header">
                        <tr>
                            <th class="text-center" style="width: 40px;">
                                <input type="checkbox" id="select-all" />
                            </th>
                            <th>Number</th>
                            <th>Date</th>
                            <th>Contract Number</th>
                            <th>Insured Name</th>
                            <th>Insurance Type</th>
                            <th>Currency</th>
                            <th>Nett Premium</th>
                            <th>Status</th>
                            <th>Approval Status</th>
                            <th width="200px">Actions</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        // Load insurance types for filter
        loadInsuranceTypes();
        
        // Check URL parameters and set default filters
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('filter') === 'pending') {
            $('#approval-status-filter').val('pending');
        }
        
        var selectedCreditNoteIds = new Set();

        var table = $('#cn-table').DataTable({
            processing: true,
            paging: false,
            serverSide: false,
            responsive: true,
            scrollX: true,
            ajax: {
                url: "{{ route('api.credit-notes.datatables') }}",
                data: function(d) {
                    d.status = $('#status-filter').val();
                    d.approval_status = $('#approval-status-filter').val();
                    d.insurance_type = $('#insurance-type-filter').val();
                    d.currency_code = $('#currency-filter').val();
                    d.from_month = $('#from-month-filter').val();
                    d.to_month = $('#to-month-filter').val();
                }
            },
            columns: [
                {
                    data: 'id',
                    name: 'id',
                    orderable: false,
                    searchable: false,
                    className: 'text-center',
                    render: function(data, type, row) {
                        const isApproved = row.approval_status_raw === 'approved';
                        const disabledAttr = isApproved ? '' : ' disabled';
                        return '<input type="checkbox" class="cn-select" value="' + row.id + '"' + disabledAttr + '>';
                    }
                },
                { 
                    data: 'number', 
                    name: 'number',
                    render: function(data, type, row) {
                        return '<a href="{{ route('transaction.credit-notes.index') }}/' + row.id + '">' + data + '</a>';
                    }
                },
                { data: 'date_formatted', name: 'date_formatted',searchable: false },
                { 
                    data: 'contract_number', 
                    name: 'contract_number',
                    render: function(data, type, row) {
                        return '<a href="{{ route('transaction.contracts.index') }}/' + row.contract_id + '">' + data + '</a>';
                    },
                },
                { data: 'insured_name', name: 'insured_name' },
                {
                    data: 'insurance_type',
                    name: 'insurance_type',
                    render: function(data, type, row) {
                        return data ? '<span class="badge bg-info">' + data + '</span>' : '-';
                    }
                },
                { data: 'currency_code', name: 'currency_code' },
                { 
                    data: 'amount_formatted', 
                    name: 'amount_formatted', 
                    className: 'text-end',
                    orderable: false,
                    searchable: false
                },
                {
                    data: 'status',
                    name: 'status',
                    render: function(data, type, row) {
                        let badgeClass = 'bg-secondary';
                        if (data === 'active') badgeClass = 'bg-success';
                        else if (data === 'draft') badgeClass = 'bg-warning';
                        else if (data === 'cancelled') badgeClass = 'bg-danger';

                        return '<span class="badge ' + badgeClass + '">' + data.charAt(0).toUpperCase() + data.slice(1) + '</span>';
                    }
                },
                { 
                    data: 'approval_status_badge', 
                    name: 'approval_status',
                    orderable: false,
                    searchable: false
                },
                { 
                    data: 'actions', 
                    name: 'actions',
                    orderable: false,
                    searchable: false
                },
                // Hidden columns for searching: DN Number, DN Billing Number, Policy Number, Placing Number
                { 
                    data: 'debit_note_number', 
                    name: 'debit_note_number',
                    visible: false,
                    searchable: true
                },
                { 
                    data: 'billing_number', 
                    name: 'billing_number',
                    visible: false,
                    searchable: true
                },
                { 
                    data: 'policy_number', 
                    name: 'policy_number',
                    visible: false,
                    searchable: true
                },
                { 
                    data: 'placing_number', 
                    name: 'placing_number',
                    visible: false,
                    searchable: true
                }
            ]
        });

        function updatePrintSelectedState() {
            const hasSelection = selectedCreditNoteIds.size > 0;
            $('#btn-print-selected').prop('disabled', !hasSelection);
        }

        function syncSelectedFromPage() {
            $('.cn-select').each(function() {
                const id = $(this).val();
                if ($(this).is(':checked')) {
                    selectedCreditNoteIds.add(id);
                } else {
                    selectedCreditNoteIds.delete(id);
                }
            });
        }

        function restoreSelectionOnPage() {
            $('.cn-select').each(function() {
                const id = $(this).val();
                if (selectedCreditNoteIds.has(id)) {
                    $(this).prop('checked', true);
                }
            });
        }
        
        // Handle filter changes
        $('#status-filter, #approval-status-filter, #insurance-type-filter, #currency-filter, #from-month-filter, #to-month-filter').on('change', function() {
            table.ajax.reload();
        });

        $('#btn-reset-filter').on('click', function() {
            $('#status-filter, #approval-status-filter, #insurance-type-filter, #currency-filter').val('');
            $('#from-month-filter, #to-month-filter').val("{{ now()->format('Y-m') }}");
            table.ajax.reload();
        });

        $('#select-all').on('change', function() {
            const isChecked = $(this).is(':checked');
            $('.cn-select:not(:disabled)').prop('checked', isChecked);
            syncSelectedFromPage();
            updatePrintSelectedState();
        });

        $(document).on('change', '.cn-select', function() {
            const enabledTotal = $('.cn-select:not(:disabled)').length;
            const checked = $('.cn-select:checked').length;
            $('#select-all').prop('checked', enabledTotal > 0 && enabledTotal === checked);
            syncSelectedFromPage();
            updatePrintSelectedState();
        });

        $('#btn-print-selected').on('click', function() {
            const ids = Array.from(selectedCreditNoteIds);

            if (ids.length === 0) {
                alert('Please select at least one Credit Note to print.');
                return;
            }

            const url = "{{ route('transaction.credit-notes.print-directory-bulk') }}";
            window.open(url + '?ids=' + ids.join(','), '_blank');
        });

        table.on('draw', function() {
            restoreSelectionOnPage();
            const enabledTotal = $('.cn-select:not(:disabled)').length;
            const checked = $('.cn-select:checked').length;
            $('#select-all').prop('checked', enabledTotal > 0 && enabledTotal === checked);
            updatePrintSelectedState();
        });
        
        // Handle print button click
        // $(document).on('click', '.print-btn', function() {
        //     const creditNoteId = $(this).data('id');
        //     alert('Print functionality will be implemented here');
        //     // TODO: Implement actual print functionality
        // });
    });

    function loadInsuranceTypes() {
        $.ajax({
            url: "{{ route('api.contract-types.index') }}",
            method: "GET",
            success: function(contractTypes) {
                const select = $('#insurance-type-filter');
                contractTypes.forEach(function(type) {
                    select.append(`<option value="${type.id}">${type.name}</option>`);
                });
            },
            error: function() {
                console.log('Failed to load contract types');
            }
        });
    }
</script>
@endpush