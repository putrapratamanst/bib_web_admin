@extends('layouts.app')

@section('content')
<div class="container">
    <div class="card">
        <div class="card-header">
            List of Placing
            <div class="float-end">
                @if(auth()->user()->role === 'admin')
                    <a href="{{ route('transaction.contracts.create') }}" class="btn btn-primary btn-sm">
                        Add New Placing
                    </a>
                @endif
            </div>
        </div>
        <div class="card-body" style="background-color: #f8fafc; border-bottom: 1px solid #cbd5e1;">
            <div>
                <div class="row g-2 align-items-end p-3 rounded border bg-white mx-0">
                    <div class="col-6 col-lg-3">
                        <div class="mb-0">
                            <label for="contract_type" class="form-label small text-muted mb-1">Placing Type</label>
                            <select name="contract_type" id="contract_type" class="form-select form-select-sm">
                                <option value="">All</option>
                                @foreach($contractTypes as $contractType)
                                <option value="{{ $contractType->id }}">{{ $contractType->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="col-6 col-lg-2">
                        <div class="mb-0">
                            <label for="status" class="form-label small text-muted mb-1">Status</label>
                            <select name="status" id="status" class="form-select form-select-sm">
                                <option value="">All</option>
                                <option value="approved">Approved</option>
                                <option value="pending">Pending</option>
                                <option value="rejected">Rejected</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-12 col-lg-4">
                        <label for="from_month" class="form-label small text-muted mb-1">Period (From – To Month)</label>
                        <div class="input-group input-group-sm">
                            <input type="month" name="from_month" id="from_month" class="form-control" lang="en-CA"
                                value="{{ now()->format('Y-m') }}">
                            <span class="input-group-text">–</span>
                            <input type="month" name="to_month" id="to_month" class="form-control" lang="en-CA"
                                value="{{ now()->format('Y-m') }}">
                        </div>
                    </div>
                    <div class="col-12 col-lg-2 d-grid">
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-reset-filter">Reset</button>
                    </div>
                </div>
            </div>
        </div>
        <div class="card-body">
            <table class="table table-new table-hover table-striped table-bordered" id="contract-table">
                <thead class="table-header">
                    <tr>
                        <th>Number</th>
                        <th>Policy Number</th>
                        <th>Type</th>
                        <th>Insured Name</th>
                        <th>Period</th>
                        <th>Currency</th>
                        <th>Nett Premium</th>
                        <th>Status</th>
                        <th>Covered Item</th>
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
        var table = $('#contract-table').DataTable({
            processing: true,
            serverSide: true,
            paging: false,
            ajax: {
                url: "{{ route('api.contracts.datatables') }}",
                data: function(d) {
                    d.disable_pagination = true;
                    d.contract_type = $('#contract_type').val();
                    d.status = $('#status').val();
                    d.from_month = $('#from_month').val();
                    d.to_month = $('#to_month').val();
                },
            },
            columns: [{
                    data: 'number',
                    name: 'number',
                    render: function(data, type, row) {
                        return '<a href="/transaction/contracts/' + row.id + '">' + data + '</a>';
                    }
                },
                {
                    data: 'policy_number',
                    name: 'policy_number',
                    searchable: true,
                    className: 'text-left',
                    render: function(data, type, row) {
                        return data == 0 ? '-' : data;
                    }
                },
                {
                    data: 'contract_type',
                    name: 'contract_type'
                },
                {
                    data: 'insured_name',
                    name: 'insured_name'
                },
                {
                    data: 'period',
                    name: 'period'
                },
                {
                    data: 'currency_code',
                    name: 'currency_code',
                    className: 'text-center'
                },
                {
                    data: 'amount_formatted',
                    name: 'amount_formatted',
                    className: 'text-end'
                },
                {
                    data: 'approval_status',
                    name: 'approval_status',
                    className: 'text-center',
                    render: function(data, type, row) {
                        var badgeClass = '';
                        var statusText = '';
                        
                        if (data === 'approved') {
                            badgeClass = 'bg-success';
                            statusText = 'Approved';
                        } else if (data === 'rejected') {
                            badgeClass = 'bg-danger';
                            statusText = 'Rejected';
                        } else {
                            badgeClass = 'bg-warning';
                            statusText = 'Pending';
                        }
                        
                        return '<span class="badge ' + badgeClass + '">' + statusText + '</span>';
                    }
                },
                {
                    data: 'covered_item',
                    name: 'covered_item',
                    className: 'text-center',
                    render: function(data, type, row) {
                        if (data > 0) {
                            if (row.contract_type_id == 1) {
                                return `<a href="/transaction/contracts/add-unit/automobile/${row.id}">${data} unit</a>`;
                            } else if (row.contract_type_id == 14) {
                                return `<a href="/transaction/contracts/add-unit/property/${row.id}">${data} location</a>`;
                            }
                        }
                        return '-';
                    }
                }
            ]
        });

        $('#contract_type, #status, #from_month, #to_month').on('change', function() {
            var fromMonth = $('#from_month')[0];
            var toMonth = $('#to_month')[0];
            if (!fromMonth.checkValidity()) {
                fromMonth.reportValidity();
                return;
            }
            if (!toMonth.checkValidity()) {
                toMonth.reportValidity();
                return;
            }
            table.draw();
        });

        $('#btn-reset-filter').on('click', function() {
            $('#contract_type, #status').val('');
            $('#from_month, #to_month').val("{{ now()->format('Y-m') }}");
            table.draw();
        });
    });
</script>
@endpush