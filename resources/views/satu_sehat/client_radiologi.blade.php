@extends('layouts.master')

@section('head')
    <meta http-equiv="refresh" content="300" />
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
            if (!empty(Request::get('tanggal'))) {
                $tanggal = Request::get('tanggal');
            } else {
                $tanggal = \Carbon\Carbon::now()->format('Y-m-d');
            }
        @endphp
        <div class="container-fluid">
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <div class="card_title">{{ Session::get('anak') }}
                                <div class="float-right">
                                    <form action="/satusehat/radiologi" method="GET">
                                        <div class="input-group input-group" id="tanggal" data-target-input="nearest">
                                            <input type="text" class="form-control datetimepicker-input"
                                                data-target="#tanggal" data-toggle="datetimepicker" name="tanggal"
                                                autocomplete="off" value="{{ $tanggal }}">
                                            <span class="input-group-append">
                                                <button type="submit" class="btn btn-info btn-flat btn-sm"><i
                                                        class="fas fa-search"></i> GO!</button>
                                            </span>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        <div class="card-body">
                            {{-- <div style="overflow-x:auto;"> --}}
                            <table class="table table-bordered table-hover table-sm display nowrap" id="example2">
                                <thead>
                                    <tr>
                                        <th class="align-middle">No Rawat</th>
                                        <th class="align-middle">Nama Pasien</th>
                                        <th class="align-middle">Kode Periksa</th>
                                        <th class="align-middle">Nama Pemeriksaan</th>
                                        <th class="align-middle">Jenis Pelayanan</th>
                                        <th class="align-middle">Accession No</th>
                                        <th class="align-middle">No Order</th>
                                        <th class="align-middle">Encounter ID</th>
                                        <th class="align-middle">Service Request ID</th>
                                        <th class="align-middle">Study ID</th>
                                        <th class="align-middle">Observation ID</th>
                                        <th class="align-middle">Diagnostic Report ID</th>
                                        <th class="align-middle">Update Terakhir</th>
                                        <th class="align-middle">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($dataPengunjung as $summary)
                                        {{-- @php
                                            $dataRonsen = $dataLog->where('no_order', $summary->noorder)->first();
                                        @endphp --}}
                                        <tr>
                                            <td>{{ $summary->no_rawat }}</td>
                                            <td>{{ $summary->nm_pasien }}</td>
                                            <td>{{ $summary->kd_jenis_prw }}</td>
                                            <td>{{ $summary->nm_perawatan }}</td>
                                            <td>{{ $summary->status }}</td>
                                            <td>{{ $summary->ascension }}</td>
                                            <td>{{ $summary->noorder }}</td>
                                            <td>{{ $summary->dataResponse->encounter_id ?? '-' }}</td>
                                            <td>{{ $summary->dataResponse->service_request_id ?? '-' }}</td>
                                            <td>{{ $summary->dataResponse->imaging_study_id ?? '-' }}</td>
                                            <td>{{ $summary->dataResponse->observation_id ?? '-' }}</td>
                                            <td>{{ $summary->dataResponse->diagnostic_report_id ?? '-' }}</td>
                                            <td>{{ $summary->dataResponse->updated_at ?? '-' }}</td>
                                            <td>
                                                @if (!empty($summary->ascension))
                                                    <form action="{{ route('satuSehat.radiologi.kirimDicom') }}"
                                                        method="POST"
                                                        onsubmit="return confirm('Kirim studi accession {{ $summary->ascension }} ke DCM Router SATUSEHAT?');">
                                                        @csrf
                                                        <input type="hidden" name="tanggal" value="{{ $tanggal }}">
                                                        <input type="hidden" name="accession_no"
                                                            value="{{ $summary->ascension }}">
                                                        <button type="submit" class="btn btn-outline-primary btn-sm"
                                                            title="Kirim ke DCM Router">
                                                            <i class="fas fa-paper-plane"></i> Kirim DCM
                                                        </button>
                                                    </form>
                                                @else
                                                    -
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            {{-- </div> --}}
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-header">
                            <div class="card_title">Monitoring Kirim DICOM ke SATUSEHAT DCM Router</div>
                        </div>
                        <div class="card-body">
                            <form action="{{ route('satuSehat.radiologi.kirimDicom') }}" method="POST"
                                class="form-inline mb-2">
                                @csrf
                                <input type="hidden" name="tanggal" value="{{ $tanggal }}">
                                <label class="mr-2" for="accession_no">Accession No</label>
                                <input type="text" id="accession_no" name="accession_no"
                                    value="{{ old('accession_no') }}" class="form-control form-control-sm mr-2"
                                    placeholder="Contoh: 2612300014" autocomplete="off" required>
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="fas fa-paper-plane"></i> Kirim ke DCM Router
                                </button>
                            </form>
                            <p class="text-muted small mb-2">
                                Studi dicari di PACS FreedomNano berdasarkan Accession No, lalu dikirim (C-MOVE) ke
                                DICOM Router SATUSEHAT <strong>{{ config('dicom.move_destination_aet') }}</strong>.
                                Pengiriman juga berjalan otomatis untuk log radiologi yang sudah memiliki Service
                                Request ID begitu studi tersedia di PACS (ditandai <em>Otomatis</em> pada kolom
                                User / Sumber).
                            </p>
                            <table class="table table-bordered table-hover table-sm display nowrap" id="tabelDicom">
                                <thead>
                                    <tr>
                                        <th class="align-middle">Waktu</th>
                                        <th class="align-middle">Accession No</th>
                                        <th class="align-middle">Pasien</th>
                                        <th class="align-middle">Modality</th>
                                        <th class="align-middle" style="width: 180px;">Study Instance UID</th>
                                        <th class="align-middle">Tujuan</th>
                                        <th class="align-middle">Status</th>
                                        <th class="align-middle">Completed / Failed</th>
                                        <th class="align-middle">C-MOVE</th>
                                        <th class="align-middle">User / Sumber</th>
                                        <th class="align-middle">Pesan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($dicomLogs as $log)
                                        @php
                                            $badge = [
                                                'queued' => 'secondary',
                                                'running' => 'info',
                                                'success' => 'success',
                                                'failed' => 'danger',
                                            ][$log->status] ?? 'secondary';
                                        @endphp
                                        <tr data-log-id="{{ $log->id }}" data-status="{{ $log->status }}">
                                            <td>{{ $log->created_at }}</td>
                                            <td>{{ $log->accession_no }}</td>
                                            <td>{{ $log->patient_name ?? '-' }}</td>
                                            <td>{{ $log->modality ?? '-' }}</td>
                                            <td style="width: 180px; max-width: 180px; white-space: normal !important; word-break: break-all; overflow-wrap: anywhere;"
                                                title="{{ $log->study_instance_uid ?? '-' }}">
                                                {{ $log->study_instance_uid ?? '-' }}</td>
                                            <td>{{ $log->destination_aet }}</td>
                                            <td><span class="badge badge-{{ $badge }}">{{ ucfirst($log->status) }}</span>
                                            </td>
                                            <td>{{ $log->completed }} / {{ $log->failed }}</td>
                                            <td>{{ $log->c_move_status ?? '-' }}</td>
                                            <td>
                                                @if ($log->user_id)
                                                    {{ optional($log->user)->name ?? '-' }}
                                                @else
                                                    <span class="badge badge-light border">Otomatis</span>
                                                @endif
                                            </td>
                                            <td>{{ $log->error_message ?? '-' }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="11" class="text-center text-muted">Belum ada riwayat
                                                pengiriman DICOM.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-header">
                            <div class="card_title">Log Error Pengiriman Data Radiologi
                            </div>
                        </div>
                        <div class="card-body">
                            <table class="table table-bordered table-hover table-sm display nowrap" id="example">
                                <thead>
                                    <tr>
                                        <th class="align-middle">Subject</th>
                                        <th class="align-middle">Keterangan</th>
                                        <th class="align-middle">Created Time</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($dataError as $log)
                                        <tr>
                                            <td>{{ $log->subject }}</td>
                                            <td>{{ $log->keterangan }}</td>
                                            <td>{{ $log->created_at }}</td>
                                        </tr>
                                    @endforeach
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
    <script src="{{ asset('template/plugins/datatables-buttons/js/dataTables.buttons.min.js') }}"></script>
    <script src="{{ asset('template/plugins/datatables-buttons/js/buttons.bootstrap4.min.js') }}"></script>
    <script src="{{ asset('template/plugins/jszip/jszip.min.js') }}"></script>
    <script src="{{ asset('template/plugins/pdfmake/pdfmake.min.js') }}"></script>
    <script src="{{ asset('template/plugins/pdfmake/vfs_fonts.js') }}"></script>
    <script src="{{ asset('template/plugins/datatables-buttons/js/buttons.html5.min.js') }}"></script>
    <script src="{{ asset('template/plugins/datatables-buttons/js/buttons.print.min.js') }}"></script>
    <script src="{{ asset('template/plugins/datatables-buttons/js/buttons.colVis.min.js') }}"></script>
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
                "order": [
                    [6, 'desc']
                ],
                "info": true,
                "autoWidth": false,
                "responsive": false,
                "scrollY": false,
                "scrollX": true,
            });
            $('#example').DataTable({
                "paging": true,
                "lengthChange": false,
                "searching": true,
                "ordering": true,
                // "order": [
                //     [6, 'desc']
                // ],
                "info": true,
                "autoWidth": false,
                "responsive": false,
                "scrollY": false,
                "scrollX": true,
            });
            $('#tabelDicom').DataTable({
                "paging": true,
                "pageLength": 5,
                "lengthMenu": [
                    [5, 10, 25, 50, -1],
                    [5, 10, 25, 50, "All"]
                ],
                "lengthChange": true,
                "searching": true,
                "ordering": true,
                "order": [
                    [0, 'desc']
                ],
                "columnDefs": [
                    {
                        "targets": 4,
                        "width": "180px"
                    }
                ],
                "info": true,
                "autoWidth": false,
                "responsive": false,
                "scrollY": false,
                "scrollX": true,
            });
        });
        //Date picker
        $('#tanggal').datetimepicker({
            format: 'YYYY-MM-DD'
        });

        // Polling status log DICOM yang masih queued/running
        if ($('tr[data-log-id][data-status="queued"], tr[data-log-id][data-status="running"]').length) {
            var dicomPollTimer = setInterval(function() {
                $('tr[data-log-id][data-status="queued"], tr[data-log-id][data-status="running"]').each(function() {
                    var $row = $(this);
                    var currentStatus = $row.attr('data-status');
                    $.getJSON("{{ url('/satusehat/radiologi/kirim-dicom') }}/" + $row.data('log-id') + "/status")
                        .done(function(res) {
                            if (res.status !== currentStatus) {
                                clearInterval(dicomPollTimer);
                                location.reload();
                            }
                        });
                });
            }, 5000);
        }
    </script>
@endsection
