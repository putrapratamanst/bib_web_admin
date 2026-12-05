@extends('layouts.app')

@section('content')
<div class="container">
    <div class="card">
        <div class="card-header">
            List of Cash &amp; Bank
            <div class="float-end">
                @if(auth()->user()->role === 'admin')
                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#importCashBankModal">
                    Import CSV
                </button>
                <a href="{{ route('transaction.cash-banks.create') }}" class="btn btn-primary btn-sm">
                    Add New
                </a>
                @endif
            </div>
        </div>
        <div class="card-body">
            @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger">{{ $errors->first() }}</div>
            @endif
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
                        <input type="month" class="form-control" id="from-month-filter" lang="en-CA" value="{{ request('from_month', now()->format('Y-m')) }}">
                        <span class="input-group-text">–</span>
                        <input type="month" class="form-control" id="to-month-filter" lang="en-CA" value="{{ request('to_month', now()->format('Y-m')) }}">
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

@if(auth()->user()->role === 'admin')
<div class="modal fade" id="importCashBankModal" tabindex="-1" aria-labelledby="importCashBankLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <form class="modal-content" id="import-form" method="POST" action="{{ route('transaction.cash-banks.import') }}" enctype="multipart/form-data">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="importCashBankLabel">Import Mutasi Bank (CSV)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Pilih file CSV mutasi bank, preview muncul otomatis. Semua transaksi disimpan ke COA Bank Mandiri Operasional (1123) dengan kontak "Bank Mandiri" dan status approved.</p>
                <div class="mb-3">
                    <label for="import-file" class="form-label">File CSV</label>
                    <input type="file" class="form-control" id="import-file" name="file" accept=".csv,text/csv" required>
                    <div id="import-loading" class="form-text d-none">Memuat preview...</div>
                </div>
                <div id="import-error" class="alert alert-danger d-none"></div>
                <div id="import-preview" class="d-none">
                    <div class="small mb-2" id="import-summary"></div>
                    <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                        <table class="table table-sm table-bordered table-striped mb-0">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th>Nomor (perkiraan)</th>
                                    <th>Tipe</th>
                                    <th>Tanggal</th>
                                    <th>Keterangan</th>
                                    <th class="text-end">Jumlah</th>
                                </tr>
                            </thead>
                            <tbody id="import-preview-body"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary" id="btn-import-submit" disabled>Import</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        var $importForm = $('#import-form');

        function resetImportPreview() {
            $('#btn-import-submit').prop('disabled', true);
            $('#import-preview, #import-error').addClass('d-none');
        }

        $importForm.on('change', '#import-file', function() {
            resetImportPreview();
            if (!this.files.length) {
                return;
            }
            var $btn = $('#btn-import-submit');
            $('#import-loading').removeClass('d-none');

            $.ajax({
                url: "{{ route('transaction.cash-banks.import-preview') }}",
                method: 'POST',
                data: new FormData($importForm[0]),
                processData: false,
                contentType: false,
                headers: { Accept: 'application/json' }
            }).done(function(res) {
                var $body = $('#import-preview-body').empty();
                res.rows.forEach(function(row) {
                    var badge = row.type === 'receive'
                        ? '<span class="badge bg-success">Receive</span>'
                        : '<span class="badge bg-danger">Pay</span>';
                    $('<tr>')
                        .append($('<td>').text(row.number))
                        .append($('<td>').html(badge))
                        .append($('<td>').text(row.date))
                        .append($('<td>').text(row.description))
                        .append($('<td class="text-end">').text(row.amount))
                        .appendTo($body);
                });
                $('#import-summary').text(
                    res.count + ' transaksi | ' + res.contact + ' | ' + res.account +
                    ' | Total Receive: ' + res.receive_total + ' | Total Pay: ' + res.pay_total
                );
                $('#import-preview').removeClass('d-none');
                $('#btn-import-submit').prop('disabled', false);
            }).fail(function(xhr) {
                var errors = xhr.responseJSON && xhr.responseJSON.errors;
                var message = errors ? Object.values(errors)[0][0] : 'Preview gagal diproses.';
                $('#import-error').text(message).removeClass('d-none');
            }).always(function() {
                $('#import-loading').addClass('d-none');
            });
        });

        $('#importCashBankModal').on('hidden.bs.modal', function() {
            $importForm[0].reset();
            resetImportPreview();
        });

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