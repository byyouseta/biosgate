@extends('layouts.master')

@section('head')
    <meta http-equiv="refresh" content="600" />
    <!-- DataTables -->
    <link rel="stylesheet" href="{{ asset('template/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('template/plugins/datatables-responsive/css/responsive.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('template/plugins/datatables-buttons/css/buttons.bootstrap4.min.css') }}">
    <!-- Tempusdominus|Datetime Bootstrap 4 -->
    <link rel="stylesheet"
        href="{{ asset('template/plugins/tempusdominus-bootstrap-4/css/tempusdominus-bootstrap-4.min.css') }}">
@endsection

@section('content')
    <section class="content">
        @php
            if (!empty(Request::get('date'))) {
                $periode = Request::get('date');
            } else {
                $periode = Carbon\Carbon::now();
            }
        @endphp
        <div class="container-fluid">
            <div class="row">

                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <div class="card_title">Summary data SMPK

                                <div class="float-right">
                                    {{-- <form action="/satusehat/smpk" method="GET">
                                        <div class="input-group input-group" data-target-input="nearest">
                                            <input type="text" class="form-control datetimepicker-input" id="tanggal"
                                                data-target="#tanggal" data-toggle="datetimepicker" name="date"
                                                autocomplete="off" value="{{ $periode }}" style="max-width: 120px;">

                                            <span class="input-group-append">
                                                <button type="submit" class="btn btn-info btn-flat btn-sm"><i
                                                        class="fas fa-search"></i> Tampilkan</button>
                                            </span>
                                        </div>
                                    </form> --}}
                                    <form action="{{ url('/satusehat/smpk') }}" method="GET">
                                        <div class="form-inline">
                                            <div class="form-group mr-3">
                                                <div class="custom-control custom-checkbox">
                                                    <input type="checkbox" class="custom-control-input" id="semua_tanggal"
                                                        name="all" value="1"
                                                        {{ request('all', '1') == '1' ? 'checked' : '' }}>

                                                    <label class="custom-control-label" for="semua_tanggal">
                                                        Semua tanggal
                                                    </label>
                                                </div>
                                            </div>

                                            <div class="input-group mr-2">
                                                <input type="text" class="form-control datetimepicker-input"
                                                    id="tanggal" data-target="#tanggal" data-toggle="datetimepicker"
                                                    name="date" autocomplete="off"
                                                    value="{{ request('date', $periode) }}" style="max-width: 130px;">

                                                <div class="input-group-append">
                                                    <button type="submit" class="btn btn-info btn-flat btn-sm">
                                                        <i class="fas fa-search"></i> Tampilkan
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        <div class="card-body">
                            <table class="table table-bordered table-hover table-sm display nowrap" id="example2">
                                <thead>
                                    <tr>
                                        <th class="align-middle">No Rawat</th>
                                        <th class="align-middle">Nama Pasien</th>
                                        <th class="align-middle">Status Pelayanan</th>
                                        <th class="align-middle">Status Lanjut</th>
                                        <th class="align-middle">ID IHS</th>
                                        <th class="align-middle">Encounter ID</th>
                                        <th class="align-middle">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($data as $summary)
                                        <tr>
                                            <td>{{ $summary->no_rawat }}</td>
                                            <td>{{ $summary->nm_pasien }}</td>
                                            <td>{{ $summary->stts }}</td>
                                            <td>{{ $summary->status_lanjut }}</td>
                                            <td>{{ $summary->idSehat }}</td>
                                            <td>{{ $summary->encounter_id }}</td>
                                            <td>
                                                <a href="{{ route('satuSehatSmpk.detail',Crypt::encrypt($summary->no_rawat)) }}" class="btn btn-sm btn-primary"
                                                     target="detailTabSmpk"
                                                        onclick="window.open(this.href, 'detailTabSmpk'); return false;">Detail</a>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="10" class="text-center">Tidak ada data yang ditemukan</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <!-- /.col -->
            </div>
            <!-- /.row -->
        </div>
        <!-- /.container-fluid -->
    </section>
@endsection
@section('plugin')
    <script src="{{ asset('template/plugins/datatables/jquery.dataTables.min.js') }}"></script>
    <script src="{{ asset('template/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js') }}"></script>
    <script src="{{ asset('template/plugins/datatables-responsive/js/dataTables.responsive.min.js') }}"></script>
    <script src="{{ asset('template/plugins/datatables-responsive/js/responsive.bootstrap4.min.js') }}"></script>
    {{-- <script src="{{ asset('template/plugins/datatables-buttons/js/dataTables.buttons.min.js') }}"></script>
    <script src="{{ asset('template/plugins/datatables-buttons/js/buttons.bootstrap4.min.js') }}"></script>
    <script src="{{ asset('template/plugins/jszip/jszip.min.js') }}"></script>
    <script src="{{ asset('template/plugins/pdfmake/pdfmake.min.js') }}"></script>
    <script src="{{ asset('template/plugins/pdfmake/vfs_fonts.js') }}"></script>
    <script src="{{ asset('template/plugins/datatables-buttons/js/buttons.html5.min.js') }}"></script>
    <script src="{{ asset('template/plugins/datatables-buttons/js/buttons.print.min.js') }}"></script>
    <script src="{{ asset('template/plugins/datatables-buttons/js/buttons.colVis.min.js') }}"></script> --}}
    <!-- Tempusdominus Bootstrap 4 -->
    <script src="{{ asset('template/plugins/moment/moment.min.js') }}"></script>
    <script src="{{ asset('template/plugins/tempusdominus-bootstrap-4/js/tempusdominus-bootstrap-4.min.js') }}"></script>

    <script>
        $(function() {
            $('#example2').DataTable({
                "paging": true,
                "lengthChange": true,
                "searching": true,
                "ordering": true,
                "info": true,
                "autoWidth": false,
                "responsive": false,
                "scrollY": false,
                "scrollX": true,
            });
            $('#example').DataTable({
                "paging": true,
                "lengthChange": true,
                "searching": true,
                "ordering": true,
                "info": true,
                "autoWidth": false,
                "responsive": false,
                "scrollY": "300px",
                "scrollX": false,
            });
        });
        //Date picker
        $('#tanggal').datetimepicker({
            format: 'YYYY-MM-DD'
        });
    </script>
    <script>
        $(document).ready(function() {
            function toggleTanggal() {
                var semuaTanggal = $('#semua_tanggal').is(':checked');

                $('#tanggal')
                    .prop('disabled', semuaTanggal)
                    .prop('required', !semuaTanggal);

                // Jika tanggal dinonaktifkan, nonaktifkan juga widget picker.
                if ($('#tanggal').data('DateTimePicker')) {
                    $('#tanggal').data('DateTimePicker').options({
                        disabled: semuaTanggal
                    });
                }
            }

            $('#semua_tanggal').on('change', toggleTanggal);

            toggleTanggal();
        });
    </script>
@endsection
