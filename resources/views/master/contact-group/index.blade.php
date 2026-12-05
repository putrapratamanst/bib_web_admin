@extends('layouts.app')

@section('content')
<div class="container">
    <div class="card">
        <div class="card-header">
            List of Contact Groups
            <div class="float-end">
                @if(auth()->user()->role === 'admin')
                <a href="{{ route('master.contact-groups.create') }}" class="btn btn-primary btn-sm">
                    Add New Contact Group
                </a>
                @endif
            </div>
        </div>
        <div class="card-body">
            <table class="table table-new table-hover table-striped table-bordered" id="contact-group-table">
                <thead class="table-header">
                    <tr>
                        <th>Name</th>
                        <th>Description</th>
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
    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        }
    });

    $(document).ready(function() {
        var table = $('#contact-group-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: "{{ route('api.contact-groups.datatables') }}",
            columns: [
                {
                    data: 'name',
                },
                {
                    data: 'description',
                },
                {
                    data: 'action',
                    orderable: false,
                    searchable: false
                },
            ]
        });

        $(document).on('click', '.btn-delete', function() {
            var contactGroupId = $(this).data('id');

            if ($(this).data('in-use')) {
                Swal.fire({
                    title: 'Contact Group sedang digunakan',
                    text: 'Contact Group yang masih digunakan tidak dapat dihapus.',
                    icon: 'warning',
                    showCancelButton: true,
                    showConfirmButton: false,
                    cancelButtonText: 'Cancel'
                });
                return;
            }

            Swal.fire({
                title: 'Hapus Contact Group?',
                text: 'Apakah Anda yakin ingin menghapus Contact Group ini?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'Ya, hapus'
            }).then(function(result) {
                if (!result.isConfirmed) {
                    return;
                }

                $.ajax({
                    url: "{{ route('api.contact-groups.destroy', ':id') }}".replace(':id', contactGroupId),
                    method: 'DELETE',
                    success: function(response) {
                        Swal.fire({
                            text: response.message,
                            icon: 'success'
                        });
                        table.ajax.reload();
                    },
                    error: function(xhr) {
                        Swal.fire({
                            text: xhr.responseJSON && xhr.responseJSON.message
                                ? xhr.responseJSON.message
                                : 'Contact Group gagal dihapus.',
                            icon: 'error'
                        });
                    }
                });
            });
        });
    });
</script>
@endpush