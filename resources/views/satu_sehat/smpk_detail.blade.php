@extends('layouts.master')

@section('head')
    <meta http-equiv="refresh" content="600" />
    <!-- DataTables -->
    <link rel="stylesheet" href="{{ asset('template/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('template/plugins/datatables-responsive/css/responsive.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('template/plugins/datatables-buttons/css/buttons.bootstrap4.min.css') }}">
    <!-- Tempusdominus|Datetime Bootstrap 4 -->
    {{--
<link rel="stylesheet"
    href="{{ asset('template/plugins/tempusdominus-bootstrap-4/css/tempusdominus-bootstrap-4.min.css') }}"> --}}
@endsection


@section('content')
    <section class="content">
        <div class="container-fluid">

            {{-- HEADER --}}
            <div class="row mb-3">
                <div class="col-12">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h4 class="mb-1">
                                <i class="fas fa-file-medical text-info mr-2"></i>
                                Sertifikat Medis Penyebab Kematian
                            </h4>
                            <small class="text-muted">
                                Detail pasien dan integrasi Observation SATUSEHAT
                            </small>
                        </div>
                        <a href="{{ url('/satusehat/smpk') }}" class="btn btn-default btn-sm">
                            <i class="fas fa-arrow-left mr-1"></i> Kembali
                        </a>
                    </div>
                </div>
            </div>

            {{-- IDENTITAS PASIEN --}}
            <div class="card card-outline card-info">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-user-injured mr-1"></i>
                        Identitas dan Kunjungan Pasien
                    </h3>
                </div>

                <div class="card-body">
                    <div class="row">

                        <div class="col-md-6">
                            <table class="table table-sm table-borderless">
                                <tr>
                                    <th style="width: 35%">No. Rawat</th>
                                    <td>
                                        {{ optional($data)->no_rawat ?: '-' }}
                                    </td>
                                </tr>
                                <tr>
                                    <th>No. Rekam Medis</th>
                                    <td>
                                        {{ optional($data)->no_rkm_medis ?: '-' }}
                                    </td>
                                </tr>
                                <tr>
                                    <th>Nama Pasien</th>
                                    <td>
                                        <strong>
                                            {{ optional($data)->nm_pasien ?: '-' }}
                                        </strong>
                                    </td>
                                </tr>
                                <tr>
                                    <th>Tanggal Registrasi</th>
                                    <td>
                                        {{ optional($data)->tgl_registrasi ?: '-' }}
                                    </td>
                                </tr>
                                <tr>
                                    <th>Poliklinik</th>
                                    <td>
                                        {{ optional($data)->nm_poli ?: '-' }}
                                    </td>
                                </tr>
                                <tr>
                                    <th>Dokter</th>
                                    <td>
                                        {{ optional($data)->nama_dokter ?: '-' }}
                                    </td>
                                </tr>
                            </table>
                        </div>

                        <div class="col-md-6">
                            <table class="table table-sm table-borderless">
                                <tr>
                                    <th style="width: 35%">IHS Patient ID</th>
                                    <td>
                                        @if ($dataLaporan && $dataLaporan->patient_id)
                                            <span class="text-success">
                                                <i class="fas fa-check-circle mr-1"></i>
                                                {{ $dataLaporan->patient_id }}
                                            </span>
                                        @else
                                            <span class="badge badge-danger">
                                                Belum tersedia
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                                <tr>
                                    <th>Encounter ID</th>
                                    <td>
                                        @if ($dataLaporan && $dataLaporan->encounter_id)
                                            <span class="text-success">
                                                <i class="fas fa-check-circle mr-1"></i>
                                                {{ $dataLaporan->encounter_id }}
                                            </span>
                                        @else
                                            <span class="badge badge-warning mr-2">
                                                Belum tersedia
                                            </span>

                                            <form method="POST"
                                                action="{{ route('satuSehatSmpk.sendEncounter', Crypt::encrypt($data->no_rawat)) }}"
                                                class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-primary btn-xs">
                                                    <i class="fas fa-paper-plane mr-1"></i>
                                                    Kirim Encounter
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                                <tr>
                                    <th>Status Lanjut</th>
                                    <td>
                                        <span class="badge badge-info">
                                            {{ optional($data)->status_lanjut ?: '-' }}
                                        </span>
                                    </td>
                                </tr>
                                <tr>
                                    <th>Status Kunjungan</th>
                                    <td>
                                        <span
                                            class="badge  {{ $data->stts == 'Sudah' ? 'badge-success' : 'badge-warning' }}">
                                            {{ optional($data)->stts ?: '-' }}
                                        </span>
                                    </td>
                                </tr>
                                <tr>
                                    <th>Tanggal Meninggal</th>
                                    <td>
                                        {{ isset($data) ? $data->p9_tgl_meninggal . ' ' . $data->p9_jam ?? '-' : '-' }}
                                    </td>
                                </tr>
                            </table>
                        </div>

                    </div>
                </div>
            </div>

            {{-- PETUNJUK --}}
            <div class="alert alert-light border">
                <i class="fas fa-info-circle text-info mr-1"></i>
                Lengkapi data SMPK terlebih dahulu. Setiap variabel Observation
                dapat dikirim secara terpisah. Composition sebaiknya dikirim
                setelah seluruh Observation yang dibutuhkan tersedia.
            </div>

            @php
                /*
                 * $observations diharapkan berupa Collection yang sudah
                 * di-keyBy('variable_key') dari controller.
                 *
                 * Contoh:
                 * $observations = $case->observations->keyBy('variable_key');
                 */

                $kelompokSmpk = [
                    'Informasi Kematian' => [
                        'age_at_death' => 'Usia saat meninggal',
                        'date_of_death' => 'Tanggal meninggal',
                        'manner_of_death' => 'Cara mati',
                        'death_on_arrival' => 'Death on arrival',
                    ],
                    'Penyebab Eksternal' => [
                        'external_cause_date' => 'Tanggal kejadian penyebab eksternal',
                        'external_cause_description' => 'Deskripsi penyebab eksternal',
                        'external_cause_location' => 'Tempat kejadian penyebab eksternal',
                    ],
                    'Informasi Janin dan Kelahiran' => [
                        'multiple_pregnancy' => 'Kehamilan kembar',
                        'stillbirth' => 'Lahir mati',
                        'survival_duration_under_24h' => 'Lama bertahan hidup jika kurang dari 24 jam',
                        'birth_time' => 'Waktu kelahiran',
                        'gestational_age' => 'Usia kehamilan',
                        'maternal_age' => 'Usia ibu',
                        'maternal_condition_affecting_fetus' => 'Kondisi ibu memengaruhi janin',
                    ],
                    'Informasi Kehamilan' => [
                        'pregnancy_history_last_year' => 'Riwayat hamil dalam 1 tahun terakhir',
                        'condition_at_death' => 'Kondisi saat meninggal (Jika Pernah Hamil)',
                        'pregnancy_contributed_to_death' => 'Kehamilan berkontribusi pada kematian',
                    ],
                    'Penyebab Medis Kematian' => [
                        'immediate_cause_of_death' => 'Penyebab langsung kematian',
                        'other_contributing_conditions' => 'Kondisi lain yang berkontribusi pada kematian',
                    ],
                    'Operasi dan Pemeriksaan Pendukung' => [
                        'surgery_within_4_weeks' => 'Operasi dalam 4 minggu sebelum kematian',
                        'surgery_date' => 'Tanggal operasi',
                        'surgery_reason' => 'Alasan operasi',
                        'cause_of_death_diagnosis_basis' => 'Dasar diagnosis penyebab kematian',
                        'autopsy_result_used' => 'Hasil autopsi digunakan untuk SMPK',
                    ],
                    'Versi SMPK' => [
                        'smpk_version' => 'Versi SMPK',
                    ],
                ];

                // dd($data);

                $values = [
                    'age_at_death' => $data->p8_usia_meninggal,
                    'date_of_death' => $data->p9_tgl_meninggal,
                    // 'death_on_arrival' => false,

                    'external_cause_date' => $data->p13_tgl_kejadian,
                    'external_cause_description' => $data->p13_jenis_racun,
                    // 'external_cause_location' => 'Meninggal di rumah sakit',

                    //Pertanyaan 14
                    // 'multiple_pregnancy' => 'Meninggal di rumah sakit',
                    // 'stillbirth' => 'Meninggal di rumah sakit',
                    'survival_duration_under_24h' => $data->p14_jam_bertahan . ':' . $data->p14_menit_bertahan,
                    'birth_time' => $data->p14_jam_lahir,
                    'birth weight' => $data->p14_berat_lahir,
                    'gestational_age' => $data->p14_usia_lahir,
                    'maternal_age' => $data->p14_usia_ibu,
                    // 'maternal_condition_affecting_fetus_m1' => $data->p14_chk_m1,
                    // 'maternal_condition_affecting_fetus_m2' => $data->p14_chk_m2,
                    // 'maternal_condition_affecting_fetus_m3' => $data->p14_chk_m3,
                    // 'maternal_condition_affecting_fetus_m4' => $data->p14_chk_m4,
                    // 'maternal_condition_affecting_fetus_m5' => $data->p14_chk_m5,
                    // 'maternal_condition_affecting_fetus_m6' => $data->p14_chk_m6,
                    // 'maternal_condition_affecting_fetus_m6_desc' => $data->p14_m6_ket,
                    //Pertanyaan 15
                    // 'pregnancy_history_last_year' => 'Riwayat hamil dalam 1 tahun terakhir',
                    // 'condition_at_death' => 'Meninggal di rumah sakit',
                    // 'pregnancy_contributed_to_death' => 'Kehamilan berkontribusi pada kematian',

                    // 'immediate_cause_of_death' => $data->p16_penyebab_b1,
                    'other_contributing_conditions' => 'Kondisi lain yang berkontribusi pada kematian',
                    //Pertanyaan 17
                    // 'surgery_within_4_weeks' => 'Operasi dalam 4 minggu sebelum kematian',
                    'surgery_date' => $data->p17_tgl_op,
                    'surgery_reason' => $data->p17_ket,
                    //Pertanyaan 18
                    'cause_of_death_diagnosis_basis_1' => $data->p18_chk_dasar_rm,
                    'cause_of_death_diagnosis_basis_2' => $data->p18_chk_dasar_pemeriksaan,
                    'cause_of_death_diagnosis_basis_3' => $data->p18_chk_dasar_forensik,
                    'cause_of_death_diagnosis_basis_4' => $data->p18_chk_dasar_klinis,
                    'cause_of_death_diagnosis_basis_5' => $data->p18_chk_dasar_lainnya,
                    'cause_of_death_diagnosis_basis_5_desc' => $data->p18_ket,
                    // 'autopsy_result_used' => 'Hasil autopsi digunakan untuk SMPK',
                    // dan seterusnya sesuai key pada $kelompokSmpk
                ];

                $maternalConditions = [];

                for ($i = 1; $i <= 6; $i++) {
                    $field = 'p14_chk_m' . $i;

                    if (!empty($data->$field) && $data->$field == 'true') {
                        $maternalConditions['M' . $i] = $data->$field;
                    }
                }

                if (!empty($data->p14_m6_ket)) {
                    $maternalConditions['maternal_condition_affecting_fetus_m6_desc'] = $data->p14_m6_ket;
                }

                $values['maternal_condition_affecting_fetus'] = $maternalConditions;

                $causeOfDeath = [];

                for ($i = 1; $i <= 1; $i++) {
                    $penyebab = 'p16_penyebab_b' . $i;
                    $interval = 'p16_interval_b' . $i;
                    $satuan = 'p16_satuan_b' . $i;

                    if (!empty($data->$penyebab) && $data->$penyebab != null) {
                        $causeOfDeath['penyebab_b' . $i] = $data->$penyebab;
                        $causeOfDeath['interval_b' . $i] = $data->$interval;
                        $causeOfDeath['satuan_b' . $i] = $data->$satuan;
                    }
                }

                $values['immediate_cause_of_death'] = $causeOfDeath;

                $otherContributingConditions = [];

                for ($i = 2; $i <= 4; $i++) {
                    $penyebab = 'p16_penyebab_b' . $i;
                    $interval = 'p16_interval_b' . $i;
                    $satuan = 'p16_satuan_b' . $i;

                    if (!empty($data->$penyebab) && $data->$penyebab != null) {
                        $otherContributingConditions['penyebab_b' . $i] = $data->$penyebab;
                        $otherContributingConditions['interval_b' . $i] = $data->$interval;
                        $otherContributingConditions['satuan_b' . $i] = $data->$satuan;
                    }
                }

                $values['other_contributing_conditions'] = $otherContributingConditions;

                if ($data->p12_chk_sakit == 'true') {
                    $values['manner_of_death'] = 'Sakit';
                } elseif ($data->p12_chk_kekerasan == 'true') {
                    $values['manner_of_death'] = 'Kekerasan';
                } elseif ($data->p12_chk_tdd == 'true') {
                    $values['manner_of_death'] = 'Tidak Dapat Ditentukan';
                } elseif ($data->p12_chk_kecelakaan == 'true') {
                    $values['manner_of_death'] = 'Kecelakaan';
                } elseif ($data->p12_chk_keputusanhukum == 'true') {
                    $values['manner_of_death'] = 'keputusan Hukum';
                } elseif ($data->p12_chk_investigasi == 'true') {
                    $values[manner_of_death] = 'Investigasi Masih Berjalan';
                } elseif ($data->p12_chk_bundir == 'true') {
                    $values['manner_of_death'] = 'Bunuh Diri';
                } elseif ($data->p12_chk_perang == 'true') {
                    $values['manner_of_death'] = 'Perang/Konflik';
                } elseif ($data->p12_chk_tdk_diketahui == 'true') {
                    $values['manner_of_death'] = 'Tidak DIketahui';
                } elseif ($data->p12_chk_lainnya == 'true') {
                    $values['manner_of_death'] = 'Lainnya';
                }

                if ($data->p9_chk_doa_ya == 'true') {
                    $values['death_on_arrival'] = 'Ya';
                } elseif ($data->p9_chk_doa_tdk == 'true') {
                    $values['death_on_arrival'] = 'Tidak';
                }

                if ($data->p13_rumah == 'true') {
                    $values['external_cause_location'] = 'Rumah';
                } elseif ($data->p13_area_olahraga == 'true') {
                    $values['external_cause_location'] = 'Area Olahraga';
                } elseif ($data->p13_area_industri == 'true') {
                    $values['external_cause_location'] = 'Area Industri';
                } elseif ($data->p13_asrama == 'true') {
                    $values['external_cause_location'] = 'Asrama';
                } elseif ($data->p13_sekolah == 'true') {
                    $values['external_cause_location'] = 'Sekolah';
                } elseif ($data->p13_pertanian == 'true') {
                    $values['external_cause_location'] = 'Area Pertanian';
                } elseif ($data->p13_jalanraya == 'true') {
                    $values['external_cause_location'] = 'Jalan Raya';
                } elseif ($data->p13_areaperdagangan == 'true') {
                    $values['external_cause_location'] = 'Area Perdagangan/Jasa';
                } elseif ($data->p13_tempatlainnya == 'true') {
                    $values['external_cause_location'] = 'Tempat lainnya';
                }

                if ($data->p14_chk_kembar_ya == 'true') {
                    $values['multiple_pregnancy'] = 'Ya';
                } elseif ($data->p14_chk_kembar_tdk == 'true') {
                    $values['multiple_pregnancy'] = 'Tidak';
                } elseif ($data->p14_chk_kembar_tdd == 'true') {
                    $values['multiple_pregnancy'] = 'Tidak Diketahui';
                }

                if ($data->p14_chk_lahirmati_ya == 'true') {
                    $values['stillbirth'] = 'Ya';
                } elseif ($data->p14_chk_lahirmati_tdk == 'true') {
                    $values['stillbirth'] = 'Tidak';
                } elseif ($data->p14_chk_lahirmati_tdd == 'true') {
                    $values['stillbirth'] = 'Tidak Diketahui';
                }

                if ($data->p15_chk_pernah_hamil_ya == 'true') {
                    $values['pregnancy_history_last_year'] = 'Ya';
                } elseif ($data->p15_chk_pernah_hamil_tdk == 'true') {
                    $values['pregnancy_history_last_year'] = 'Tidak';
                } elseif ($data->p15_chk_pernah_hamil_tdd == 'true') {
                    $values['pregnancy_history_last_year'] = 'Tidak Diketahui';
                }

                if ($data->p15_chk_kontribusi_ya == 'true') {
                    $values['pregnancy_contributed_to_death'] = 'Ya';
                } elseif ($data->p15_chk_kontribusi_tdk == 'true') {
                    $values['pregnancy_contributed_to_death'] = 'Tidak';
                } elseif ($data->p15_chk_kontribusi_tdd == 'true') {
                    $values['pregnancy_contributed_to_death'] = 'Tidak Diketahui';
                }

                if ($data->p15_chk_meninggal_hamil == 'true') {
                    $values['condition_at_death'] = 'Sedang hamil';
                } elseif ($data->p15_chk_meninggal_42hari == 'true') {
                    $values['condition_at_death'] = 'Dalam kurun 42 hari sebelum kematian (masa nifas)';
                } elseif ($data->p15_chk_meninggal_43hari == 'true') {
                    $values['condition_at_death'] = '43 hari - 1 tahun sebelum kematian (late maternal death)';
                } elseif ($data->p15_chk_meninggal_tdd == 'true') {
                    $values['condition_at_death'] = 'Tidak Diketahui';
                }

                if ($data->p17_chk_pernahop_ya == 'true') {
                    $values['surgery_within_4_weeks'] = 'Ya';
                } elseif ($data->p17_chk_pernahop_tdk == 'true') {
                    $values['surgery_within_4_weeks'] = 'Tidak';
                } elseif ($data->p17_chk_pernahop_tdd == 'true') {
                    $values['surgery_within_4_weeks'] = 'Tidak Diketahui';
                }

                if ($data->p18_chk_digunakan_ya == 'true') {
                    $values['autopsy_result_used'] = 'Ya';
                } elseif ($data->p18_chk_digunakan_tdk == 'true') {
                    $values['autopsy_result_used'] = 'Tidak';
                } elseif ($data->p18_chk_digunakan_tdd == 'true') {
                    $values['autopsy_result_used'] = 'Tidak Diketahui';
                }

            @endphp

            {{-- FORM DATA SMPK --}}
            <form method="POST" action="{{ url('/satusehat/smpk/' . $data->no_rawat . '/simpan') }}">
                @csrf

                @foreach ($kelompokSmpk as $judul => $variabel)
                    <div class="card card-outline card-secondary">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-clipboard-list mr-1"></i>
                                {{ $judul }}
                            </h3>
                        </div>

                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover table-sm mb-0">
                                    <thead class="thead-light">
                                        <tr>
                                            <th style="width: 35%">Variabel SMPK</th>
                                            <th>Nilai</th>
                                            <th style="width: 25%">Status</th>
                                            <th style="width: 150px" class="text-right">
                                                Aksi
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($variabel as $key => $label)
                                            @php
                                                $observation = isset($observations) ? $observations->get($key) : null;

                                                $nilai = old('variables.' . $key, $values[$key] ?? '');

                                                $sudahTerkirim = $observation && !empty($observation->observation_id);
                                            @endphp

                                            <tr>
                                                <td class="align-middle">
                                                    <strong>{{ $label }}</strong>
                                                    <div class="text-muted small">
                                                        {{ $key }}
                                                    </div>
                                                </td>

                                                <td class="align-middle">
                                                    @if ($key == 'maternal_condition_affecting_fetus')
                                                        @if (!empty($nilai) && is_array($nilai))
                                                            @foreach ($nilai as $conditionKey => $conditionValue)
                                                                @if ($loop->last)
                                                                    {{ $conditionKey }}
                                                                @else
                                                                    {{ $conditionKey }},
                                                                @endif
                                                            @endforeach
                                                        @else
                                                            <span class="text-muted">Tidak ada data</span>
                                                        @endif
                                                    @elseif ($key == 'immediate_cause_of_death')
                                                        @if (!empty($nilai) && is_array($nilai))
                                                            @php
                                                                $nomor = 0;
                                                            @endphp

                                                            @for ($i = 1; $i <= 1; $i++)
                                                                @php
                                                                    $penyebab = $nilai['penyebab_b' . $i] ?? null;
                                                                    $interval = $nilai['interval_b' . $i] ?? null;
                                                                    $satuan = $nilai['satuan_b' . $i] ?? null;
                                                                @endphp

                                                                @if (!empty($penyebab))
                                                                    @php $nomor++; @endphp

                                                                    <div class="mb-2">
                                                                        <span
                                                                            class="badge badge-info mr-1">{{ $nomor }}</span>
                                                                        <strong>{{ $penyebab }}</strong>

                                                                        @if ($interval !== null && $interval !== '')
                                                                            <div class="text-muted small ml-4">
                                                                                Interval: {{ $interval }}
                                                                                {{ $satuan }}
                                                                            </div>
                                                                        @endif
                                                                    </div>
                                                                @endif
                                                            @endfor

                                                            @if ($nomor == 0)
                                                                <span class="text-muted">Tidak ada data</span>
                                                            @endif
                                                        @else
                                                            <span class="text-muted">Tidak ada data</span>
                                                        @endif
                                                    @elseif ($key == 'other_contributing_conditions')
                                                        @if (!empty($nilai) && is_array($nilai))
                                                            @php
                                                                $nomor = 1;
                                                            @endphp

                                                            @for ($i = 2; $i <= 4; $i++)
                                                                @php
                                                                    $penyebab = $nilai['penyebab_b' . $i] ?? null;
                                                                    $interval = $nilai['interval_b' . $i] ?? null;
                                                                    $satuan = $nilai['satuan_b' . $i] ?? null;
                                                                @endphp

                                                                @if (!empty($penyebab))
                                                                    @php $nomor++; @endphp

                                                                    <div class="mb-2">
                                                                        <span
                                                                            class="badge badge-info mr-1">{{ $nomor }}</span>
                                                                        <strong>{{ $penyebab }}</strong>

                                                                        @if ($interval !== null && $interval !== '')
                                                                            <div class="text-muted small ml-4">
                                                                                Interval: {{ $interval }}
                                                                                {{ $satuan }}
                                                                            </div>
                                                                        @endif
                                                                    </div>
                                                                @endif
                                                            @endfor

                                                            @if ($nomor == 1)
                                                                <span class="text-muted">Tidak ada data</span>
                                                            @endif
                                                        @else
                                                            <span class="text-muted">Tidak ada data</span>
                                                        @endif
                                                    @elseif ($key == 'smpk_version')
                                                        {{-- <input type="text" name="variables[{{ $key }}]"
                                                            class="form-control form-control-sm"
                                                            value="{{ old($key, $values[$key] ?? '') }}"
                                                            placeholder="Masukkan {{ strtolower($label) }}" readonly> --}}
                                                    @else
                                                        <input type="text" name="variables[{{ $key }}]"
                                                            class="form-control form-control-sm"
                                                            value="{{ old($key, $values[$key] ?? '') }}"
                                                            placeholder="Masukkan {{ strtolower($label) }}" readonly>
                                                    @endif
                                                </td>

                                                <td class="align-middle">
                                                    @if ($key != 'smpk_version')
                                                        @if ($sudahTerkirim)
                                                            <span class="badge badge-success">
                                                                <i class="fas fa-check mr-1"></i>
                                                                Terkirim
                                                            </span>
                                                            <div class="text-muted small">
                                                                {{ $observation->observation_id }}
                                                            </div>
                                                        @elseif($observation && $observation->status === 'failed')
                                                            <span class="badge badge-danger">
                                                                Gagal
                                                            </span>
                                                        @else
                                                            <span class="badge badge-secondary">
                                                                Belum dikirim
                                                            </span>
                                                        @endif
                                                    @else
                                                        @if ($composition)
                                                            <span class="badge badge-success">
                                                                <i class="fas fa-check mr-1"></i>
                                                                Terkirim
                                                            </span>
                                                            <div class="text-muted small">
                                                                {{ $composition->composition_id }}
                                                            </div>
                                                        @elseif($composition && $composition->status === 'failed')
                                                            <span class="badge badge-danger">
                                                                Gagal
                                                            </span>
                                                        @else
                                                            <span class="badge badge-secondary">
                                                                Belum dikirim
                                                            </span>
                                                        @endif
                                                    @endif
                                                </td>

                                                <td class="align-middle text-right">
                                                    @if ($key != 'smpk_version')
                                                        @if ($sudahTerkirim)
                                                            <button type="button" class="btn btn-success btn-xs" disabled>
                                                                <i class="fas fa-check mr-1"></i>
                                                                Terkirim
                                                            </button>
                                                        @else
                                                            <button type="submit" form="form-kirim-{{ $key }}"
                                                                class="btn btn-primary btn-xs">
                                                                <i class="fas fa-paper-plane mr-1"></i>
                                                                Kirim
                                                            </button>
                                                        @endif
                                                    @else
                                                        @if ($composition)
                                                            <button type="button" class="btn btn-success btn-xs" disabled>
                                                                <i class="fas fa-check mr-1"></i>
                                                                Terkirim
                                                            </button>
                                                        @else
                                                            <button type="submit" form="form-kirim-{{ $key }}"
                                                                class="btn btn-primary btn-xs">
                                                                <i class="fas fa-paper-plane mr-1"></i>
                                                                Kirim
                                                            </button>
                                                        @endif
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                @endforeach

                {{-- <div class="card">
                    <div class="card-body text-right">
                        <button type="submit" class="btn btn-info">
                            <i class="fas fa-save mr-1"></i>
                            Simpan Data SMPK
                        </button>
                    </div>
                </div> --}}
            </form>

            {{-- FORM PENGIRIMAN OBSERVATION PER VARIABEL --}}
            @foreach ($kelompokSmpk as $variabel)
                @foreach ($variabel as $key => $label)
                    @php
                        $observation = isset($observations) ? $observations->get($key) : null;

                        $sudahTerkirim = $observation && !empty($observation->observation_id);
                    @endphp

                    @if (!$sudahTerkirim)
                        <form id="form-kirim-{{ $key }}" method="POST"
                            action="{{ route('satuSehatSmpk.sendObservation', [
                                'id' => Crypt::encrypt($data->no_rawat),
                                'key' => $key,
                            ]) }}">
                            @csrf
                        </form>
                    @endif
                @endforeach
            @endforeach

        </div>
    </section>
@endsection

@section('plugin')
    <script src="{{ asset('template/plugins/datatables/jquery.dataTables.min.js') }}"></script>
    <script src="{{ asset('template/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js') }}"></script>
    <script src="{{ asset('template/plugins/datatables-responsive/js/dataTables.responsive.min.js') }}"></script>
    <script src="{{ asset('template/plugins/datatables-responsive/js/responsive.bootstrap4.min.js') }}"></script>
    <script src="{{ asset('template/plugins/datatables-buttons/js/dataTables.buttons.min.js') }}"></script>
    <script src="{{ asset('template/plugins/datatables-buttons/js/buttons.bootstrap4.min.js') }}"></script>
    <!-- Tempusdominus Bootstrap 4 -->
    <script src="{{ asset('template/plugins/moment/moment.min.js') }}"></script>
    {{-- <script src="{{ asset('template/plugins/tempusdominus-bootstrap-4/js/tempusdominus-bootstrap-4.min.js') }}">
</script> --}}
    <script>
        $(function() {
            // $('#example,#example2,#example3,#example4,#example5').DataTable({
            //     "paging": true,
            //     "lengthChange": false,
            //     "searching": true,
            //     "order": [
            //         [2, 'desc']
            //     ],
            //     "info": false,
            //     "autoWidth": false,
            //     "responsive": false,
            //     "scrollY": true,
            //     "scrollX": true,
            // });
        });
        //Date picker
        // $('#tanggal').datetimepicker({
        //     format: 'YYYY-MM-DD'
        // });
    </script>
@endsection
