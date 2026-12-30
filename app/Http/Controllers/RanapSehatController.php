<?php

namespace App\Http\Controllers;

use App\CarePlanRanap;
use App\LogErrorSatuSehat;
use App\ResponseIgdSatuSehat;
use App\ResponseLabSatuSehat;
use App\ResponseMedicationSatuSehat;
use App\ResponseRadiologiSatuSehat;
use App\ResponseRanapSatuSehat;
use App\ResumeMedisSatuSehat;
use App\TindakanRanapSatuSehat;
use Carbon\Carbon;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

class RanapSehatController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        session()->put('ibu', 'Satu Sehat');
        session()->put('anak', 'Ranap Satu Sehat');
        session()->put('cucu', 'Summary Ranap');

        if (empty($request->get('awal'))) {
            $awal = Carbon::now();
            $akhir = Carbon::now();
        } else {
            $awal = new Carbon($request->get('awal'));
            $akhir = new Carbon($request->get('akhir'));
        }

        $dataPasien = DB::connection('mysqlkhanza')->table('reg_periksa')
            ->join('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
            ->select(
                'reg_periksa.no_rawat',
                'reg_periksa.tgl_registrasi',
                'reg_periksa.status_lanjut',
                'reg_periksa.stts',
                'reg_periksa.status_bayar',
                'pasien.nm_pasien',
                'pasien.no_ktp as ktp_pasien',
                'pasien.tgl_lahir',
                'pasien.jk',
            )
            ->where('reg_periksa.status_lanjut', 'Ranap')
            ->whereDate('tgl_registrasi', '>=', $awal)
            ->whereDate('tgl_registrasi', '<=', $akhir)
            ->get();


        $ktpList = $dataPasien->pluck('ktp_pasien')->unique();
        $idSehatMap = \App\PasienSehat::whereIn('nik', $ktpList)->pluck('satu_sehat_id', 'nik');

        $noRawatList = $dataPasien->pluck('no_rawat')->unique();
        $encounters = \App\ResponseRanapSatuSehat::whereIn('noRawat', $noRawatList)
            ->get()
            ->keyBy('noRawat');

        // $dataLog = ResponseRanapSatuSehat::whereDate('tgl_registrasi', '>=', $awal)
        //     ->whereDate('tgl_registrasi', '<=', $akhir)
        //     ->get();

        $errorLog = LogErrorSatuSehat::whereDate('created_at', Carbon::now())
            ->orWhereDate('updated_at', Carbon::now())
            ->orderBy('updated_at', 'DESC')
            ->limit(100)
            ->get();

        foreach ($dataPasien as $list) {
            $list->idSehat = $idSehatMap[$list->ktp_pasien] ?? null;
            $list->dataEncounter = $encounters[$list->no_rawat] ?? null;
        }

        return view('satu_sehat.summaryRanap', compact('dataPasien', 'errorLog'));
    }

    public function sendEncounter(Request $request)
    {
        session()->put('ibu', 'Satu Sehat');
        session()->put('anak', 'Ranap Satu Sehat');
        session()->put('cucu', 'Client Kirim Encounter Ranap');
        set_time_limit(0);

        if (empty($request->get('tanggal'))) {
            $pasien_tanggal = Carbon::now()->format('Y-m-d');
            $kemarin = Carbon::yesterday()->format('Y-m-d');

            $sentIds = ResponseRanapSatuSehat::whereNotNull('noRawat')
                ->whereDate('tgl_registrasi', '>=', $kemarin)
                ->whereDate('tgl_registrasi', '<=', $pasien_tanggal)
                ->pluck('noRawat');

            $data = DB::connection('mysqlkhanza')->table('reg_periksa')
                ->join('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
                ->join('kamar_inap', 'kamar_inap.no_rawat', '=', 'reg_periksa.no_rawat')
                ->join('poliklinik', 'poliklinik.kd_poli', '=', 'reg_periksa.kd_poli')
                ->leftJoin('dpjp_ranap', 'dpjp_ranap.no_rawat', '=', 'reg_periksa.no_rawat')
                ->leftJoin('pegawai', 'pegawai.nik', '=', 'dpjp_ranap.kd_dokter')
                ->select(
                    'reg_periksa.no_rkm_medis',
                    'reg_periksa.no_rawat',
                    'reg_periksa.tgl_registrasi',
                    'reg_periksa.jam_reg',
                    'dpjp_ranap.kd_dokter',
                    'reg_periksa.status_lanjut',
                    'reg_periksa.stts',
                    'reg_periksa.kd_poli',
                    'reg_periksa.kd_pj',
                    'poliklinik.nm_poli',
                    'pasien.nm_pasien',
                    'pasien.no_ktp as ktp_pasien',
                    'pasien.tgl_lahir',
                    'pasien.jk',
                    'pegawai.no_ktp as ktp_dokter',
                    'pegawai.nama as nama_dokter',
                    'kamar_inap.kd_kamar',
                    'kamar_inap.tgl_masuk',
                    'kamar_inap.jam_masuk'
                )
                ->whereBetween('reg_periksa.tgl_registrasi', [$kemarin, $pasien_tanggal])
                ->where('reg_periksa.status_lanjut', 'Ranap')
                ->whereNotIn('reg_periksa.no_rawat', $sentIds)
                ->orderBy('reg_periksa.no_rawat', 'ASC')
                ->get();
        } else {
            $tanggal = new Carbon($request->get('tanggal'));
            $pasien_tanggal = Carbon::parse($tanggal)->format('Y-m-d');

            $sentIds = ResponseRanapSatuSehat::whereNotNull('noRawat')
                ->whereDate('tgl_registrasi', $pasien_tanggal)
                ->pluck('noRawat');

            $data = DB::connection('mysqlkhanza')->table('reg_periksa')
                ->join('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
                ->join('kamar_inap', 'kamar_inap.no_rawat', '=', 'reg_periksa.no_rawat')
                ->join('poliklinik', 'poliklinik.kd_poli', '=', 'reg_periksa.kd_poli')
                ->leftJoin('dpjp_ranap', 'dpjp_ranap.no_rawat', '=', 'reg_periksa.no_rawat')
                ->leftJoin('pegawai', 'pegawai.nik', '=', 'dpjp_ranap.kd_dokter')
                ->select(
                    'reg_periksa.no_rkm_medis',
                    'reg_periksa.no_rawat',
                    'reg_periksa.tgl_registrasi',
                    'reg_periksa.jam_reg',
                    'dpjp_ranap.kd_dokter',
                    'reg_periksa.status_lanjut',
                    'reg_periksa.stts',
                    'reg_periksa.kd_poli',
                    'reg_periksa.kd_pj',
                    'poliklinik.nm_poli',
                    'pasien.nm_pasien',
                    'pasien.no_ktp as ktp_pasien',
                    'pasien.tgl_lahir',
                    'pasien.jk',
                    'pegawai.no_ktp as ktp_dokter',
                    'pegawai.nama as nama_dokter',
                    'kamar_inap.kd_kamar',
                    'kamar_inap.tgl_masuk',
                    'kamar_inap.jam_masuk'
                )
                ->where('reg_periksa.tgl_registrasi', $pasien_tanggal)
                ->where('reg_periksa.status_lanjut', 'Ranap')
                ->whereNotIn('reg_periksa.no_rawat', $sentIds)
                ->orderBy('reg_periksa.no_rawat', 'ASC')
                ->get();
        }


        $idRS = env('IDRS');

        foreach ($data as $dataPengunjung) {
            $idPasien = SatuSehatController::patientSehat($dataPengunjung->ktp_pasien);

            $idKamar = RanapSehatController::getIdKamar($dataPengunjung->kd_kamar);
            if (!empty($idKamar)) {
                $pecahCode = explode(' ', $idKamar->kelas);
                $codeKelas = strtolower($pecahCode[1]);
            }
            if (!empty($dataPengunjung->ktp_dokter)) {
                $idPractition = SatuSehatController::practitioner($dataPengunjung->ktp_dokter);
            }

            $idRequest = RanapSehatController::getRequestFromIgd($dataPengunjung->no_rawat);

            $waktuMulai = Carbon::parse($dataPengunjung->tgl_masuk . ' ' . $dataPengunjung->jam_masuk)->locale('id');
            $waktuMulai->setTimezone('UTC');
            $formatMulai = Carbon::parse($waktuMulai)->toW3cString();

            $cekStatus = ResponseRanapSatuSehat::where('noRawat', $dataPengunjung->no_rawat)
                ->count();

            if (($cekStatus == 0) && (!empty($idPasien)) && (!empty($idPractition)) && (!empty($idKamar->id_ihs))) {

                $dataEncounter = [
                    "resourceType" => "Encounter",
                    "identifier" => [
                        [
                            "system" => "http://sys-ids.kemkes.go.id/encounter/$idRS",
                            "value" => "$dataPengunjung->no_rawat"
                        ]
                    ],
                    "status" => "in-progress",
                    "class" => [
                        "system" => "http://terminology.hl7.org/CodeSystem/v3-ActCode",
                        "code" => "IMP",
                        "display" => "inpatient encounter"
                    ],
                    "subject" => [
                        "reference" => "Patient/$idPasien",
                        "display" => "$dataPengunjung->nm_pasien"
                    ],
                    "participant" => [
                        [
                            "type" => [
                                [
                                    "coding" => [
                                        [
                                            "system" => "http://terminology.hl7.org/CodeSystem/v3-ParticipationType",
                                            "code" => "ATND",
                                            "display" => "attender"
                                        ]
                                    ]
                                ]
                            ],
                            "individual" => [
                                "reference" => "Practitioner/$idPractition",
                                "display" => "$dataPengunjung->nama_dokter"
                            ]
                        ]
                    ],
                    "period" => [
                        "start" => "$formatMulai"
                    ],
                    "location" => [
                        [
                            "location" => [
                                "reference" => "Location/$idKamar->id_ihs",
                                "display" => "$idKamar->kd_kamar $idKamar->nm_bangsal"
                            ],
                            "extension" => [
                                [
                                    "url" => "https://fhir.kemkes.go.id/r4/StructureDefinition/ServiceClass",
                                    "extension" => [
                                        [
                                            "url" => "value",
                                            "valueCodeableConcept" => [
                                                "coding" => [
                                                    [
                                                        "system" => "http://terminology.kemkes.go.id/CodeSystem/locationServiceClass-Inpatient",
                                                        "code" => "$codeKelas",
                                                        "display" => "$idKamar->kelas"
                                                    ]
                                                ]
                                            ]
                                        ],
                                        [
                                            "url" => "upgradeClassIndicator",
                                            "valueCodeableConcept" => [
                                                "coding" => [
                                                    [
                                                        "system" => "http://terminology.kemkes.go.id/CodeSystem/locationUpgradeClass",
                                                        "code" => "kelas-tetap",
                                                        "display" => "Kelas Tetap Perawatan"
                                                    ]
                                                ]
                                            ]
                                        ]
                                    ]
                                ]
                            ]
                        ]
                    ],
                    "statusHistory" => [
                        [
                            "status" => "in-progress",
                            "period" => [
                                "start" => "$formatMulai"
                            ]
                        ]
                    ],
                    "serviceProvider" => [
                        "reference" => "Organization/$idRS"
                    ]

                ];

                // dd($data->where('no_rawat', '2026/11/17/000284'), $dataEncounter, 'data encounter', $idRequest, 'id request');


                if (strpos(strtoupper($dataPengunjung->nm_poli), 'IGD') !== false) {
                    if (!empty($idRequest)) {
                        $dataEncounter['basedOn'] = [
                            [
                                'reference' => "ServiceRequest/{$idRequest}"
                            ]
                        ];
                    } else {
                        goto KirimPasienLain;
                    }
                }


                //Send data
                $access_token = SatuSehatController::getTokenSehat();
                $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
                try {
                    $response = $client->request('POST', 'fhir-r4/v1/Encounter', [
                        'headers' => [
                            'Authorization' => "Bearer {$access_token}"
                        ],
                        'json' => $dataEncounter
                    ]);
                } catch (ClientException $e) {
                    if ($e->hasResponse()) {
                        $response = $e->getResponse();

                        $test = json_decode($response->getBody());

                        if ($test && !empty($test->fault)) {
                            if ($test->fault->detail->errorcode == 'policies.ratelimit.QuotaViolation') {
                                $message = "Gagal kirim encounter Ranap pasien " . $dataPengunjung->no_rawat . " karena limit quota";
                                Session::flash('error', $message);
                                return redirect()->back();
                            }
                        }
                    }

                    $message = "Gagal kirim encounter Ranap pasien " . $dataPengunjung->no_rawat;

                    Session::flash('error', $message);

                    goto KirimPasienLain;
                }

                $data = json_decode($response->getBody());

                if (!empty($data->id)) {
                    $simpan = new ResponseRanapSatuSehat();
                    $simpan->noRawat = $dataPengunjung->no_rawat;
                    $simpan->tgl_registrasi = $dataPengunjung->tgl_registrasi;
                    $simpan->encounter_id = $data->id;
                    $simpan->save();
                }
            }

            KirimPasienLain:
        }

        $action = 'satuSehatRanap.sendEncounter';

        $dataLog = ResponseRanapSatuSehat::whereDate('tgl_registrasi', $pasien_tanggal)->get();

        return view('satu_sehat.client_ranap', compact('dataLog', 'action'));
    }

    public function closeEncounter(Request $request)
    {
        session()->put('ibu', 'Satu Sehat');
        session()->put('anak', 'Ranap Satu Sehat');
        session()->put('cucu', 'Client Update Encounter Ranap');
        set_time_limit(0);

        if (empty($request->get('tanggal'))) {
            // $pasien_tanggal = Carbon::now()->format('Y-m-d');
            // $kemarin = Carbon::yesterday()->format('Y-m-d');
            $dataEncounter = ResponseRanapSatuSehat::whereNull('kondisi_stabil')
                ->get();
        } else {
            $tanggal = new Carbon($request->get('tanggal'));
            $pasien_tanggal = Carbon::parse($tanggal)->format('Y-m-d');
            $kemarin = Carbon::parse($tanggal)->subDay()->format('Y-m-d');

            $dataEncounter = ResponseRanapSatuSehat::whereBetween('tgl_registrasi', [$kemarin, $pasien_tanggal])
                ->get();
        }

        // $dataEncounter = ResponseRanapSatuSehat::where('kondisi_stabil', null)
        //     ->get();

        // Ambil daftar no_rawat dari Encounter yang akan diproses
        $noRawatList = $dataEncounter
            ->pluck('noRawat')
            ->filter()
            ->unique()
            ->values();

        // Ambil kode penjamin dari database Khanza
        $penjaminByRawat = DB::connection('mysqlkhanza')
            ->table('reg_periksa')
            ->whereIn('no_rawat', $noRawatList)
            ->pluck('kd_pj', 'no_rawat');

        // Urutkan BPJS terlebih dahulu, lalu penjamin lainnya
        $dataEncounter = $dataEncounter
            ->sortBy(function ($item) use ($penjaminByRawat) {
                $kdPj = strtoupper(trim(
                    (string) $penjaminByRawat->get($item->noRawat, '')
                ));

                return $kdPj === 'BPJ' ? 0 : 1;
            })
            ->values();

        // dd($dataEncounter);

        foreach ($dataEncounter as $dataTerkirim) {
            $cekPulang = DB::connection('mysqlkhanza')->table('reg_periksa')
                ->select(
                    'reg_periksa.no_rawat',
                    'reg_periksa.status_lanjut',
                    'reg_periksa.stts',
                    'reg_periksa.status_bayar'
                )
                ->where('reg_periksa.no_rawat', $dataTerkirim->noRawat)
                ->first();

            if (isset($cekPulang) && ($cekPulang->status_bayar == 'Sudah Bayar')) {

                if ($dataTerkirim->asesmen_nadi == null) {
                    RanapSehatController::sendVitalSign($dataTerkirim->noRawat, $dataTerkirim->encounter_id);
                }
                if ($dataTerkirim->diagnosis_primer == null) {
                    RanapSehatController::sendDiagnosa($dataTerkirim->noRawat, $dataTerkirim->encounter_id);
                }
                if ($dataTerkirim->tindakanRanapSatuSehat->count() == 0) {
                    RanapSehatController::sendTindakan($dataTerkirim->noRawat, $dataTerkirim->encounter_id);
                }
                if ($dataTerkirim->kondisi_stabil == null) {
                    RanapSehatController::sendUpdateKepulangan($dataTerkirim->noRawat, $dataTerkirim->encounter_id);
                }
                if (CarePlanRanap::where('encounter_id', $dataTerkirim->encounter_id)->count() < 1) {
                    RanapSehatController::sendCarePlanPulang($dataTerkirim->noRawat, $dataTerkirim->encounter_id);
                }

                if ($dataTerkirim->resumeMedisSatuSehat == null && $dataTerkirim->encounter_id != 'duplicate' && $dataTerkirim->kondisi_stabil != null) {
                    // dd('masuk', $dataTerkirim);
                    RanapSehatController::sendResumeMedisRanap($dataTerkirim->noRawat, $dataTerkirim->encounter_id);
                }
                // dd($dataTerkirim, 'data terkirim', $cekPulang, 'cek pulang');
            }
        }

        $action = 'satuSehatRanap.closeEncounter';
        if (empty($request->get('tanggal'))) {
            $dataLog = ResponseRanapSatuSehat::whereDate('updated_at', Carbon::now())
                ->orderBy('updated_at', 'DESC')
                ->limit(100)
                ->get();
        } else {
            $dataLog = ResponseRanapSatuSehat::whereDate('tgl_registrasi', $request->get('tanggal'))
                ->orderBy('updated_at', 'DESC')
                ->get();
        }
        // $dataLog = null;
        // dd($dataLog);

        return view('satu_sehat.client_ranap', compact('dataLog', 'action'));
    }


    public function getIdKamar($idKamar)
    {
        $data = DB::connection('mysqlkhanza')->table('kamar')
            ->join('bangsal', 'bangsal.kd_bangsal', '=', 'kamar.kd_bangsal')
            ->leftJoin('fhir_kamar', 'fhir_kamar.kd_kamar', '=', 'kamar.kd_kamar')
            ->select(
                'kamar.kd_kamar',
                'kamar.kelas',
                'bangsal.nm_bangsal',
                'fhir_kamar.id_ihs'
            )
            ->where('kamar.kd_kamar', $idKamar)
            ->first();

        if (!empty($data)) {
            return $data;
        } else {
            $cari = LogErrorSatuSehat::where('keterangan', 'like', '%' . $idKamar . '%')
                ->count();
            if ($cari == 0) {
                $simpan = new LogErrorSatuSehat();
                $simpan->subject = 'Kamar Inap';
                $simpan->keterangan = "id kamar $idKamar tidak ditemukan";
                $simpan->save();
            }

            return null;
        }
    }

    public function getRequestFromIgd($noRawat)
    {
        $data = ResponseIgdSatuSehat::where('noRawat', $noRawat)->first();

        if (!empty($data)) {
            return $data->service_request;
        } else {
            return null;
        }
    }

    public function getPrimaryDiagnosisRanap($noRawat)
    {
        $data = ResponseRanapSatuSehat::where('noRawat', $noRawat)->first();

        if (!empty($data)) {
            if (!empty($data->diagnosis_primer)) {
                return $data->diagnosis_primer;
            } elseif (!empty($data->diagnosis_sekunder)) {
                return $data->diagnosis_sekunder;
            } else {
                return null;
            }
        } else {
            return null;
        }
    }

    public function sendVitalSign($noRawat, $encounter)
    {
        $data = DB::connection('mysqlkhanza')->table('reg_periksa')
            ->join('pemeriksaan_ranap', 'pemeriksaan_ranap.no_rawat', '=', 'reg_periksa.no_rawat')
            ->join('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
            ->join('pegawai', 'pegawai.nik', '=', 'pemeriksaan_ranap.nip')
            ->select(
                'pasien.nm_pasien',
                'pasien.no_ktp as ktp_pasien',
                'pegawai.no_ktp as ktp_petugas',
                'pemeriksaan_ranap.no_rawat',
                'pemeriksaan_ranap.tgl_perawatan',
                'pemeriksaan_ranap.jam_rawat',
                'pemeriksaan_ranap.suhu_tubuh',
                'pemeriksaan_ranap.tensi',
                'pemeriksaan_ranap.nadi',
                'pemeriksaan_ranap.respirasi'
            )
            ->selectRaw(DB::raw("CONCAT(pemeriksaan_ranap.tgl_perawatan, ' ',pemeriksaan_ranap.jam_rawat) AS waktu_rawat"))
            ->where('pemeriksaan_ranap.no_rawat', $noRawat)
            ->where(function ($q) {
                $q->where('pemeriksaan_ranap.suhu_tubuh', '!=', '')
                    ->where('pemeriksaan_ranap.tensi', '!=', '')
                    ->where('pemeriksaan_ranap.nadi', '!=', '')
                    ->where('pemeriksaan_ranap.respirasi', '!=', '');
            })
            ->orderBy('waktu_rawat', 'DESC')
            ->first();

        // if ($noRawat == '2025/08/05/000355') {
        //     dd($data);
        // }

        if (!empty($data)) {
            $idPasien = SatuSehatController::patientSehat($data->ktp_pasien);
            $idPractition = SatuSehatController::practitioner($data->ktp_petugas);
            $waktuPerawatan = "$data->tgl_perawatan $data->jam_rawat";
            $formatWaktu = Carbon::parse($waktuPerawatan)->setTimezone('UTC')->toW3cString();
            // $displayWaktu = $formatWaktu->toW3cString();
            $tekanan = explode('/', $data->tensi);
            // dd($data, $formatWaktu, $tekanan);

            if (!empty($idPractition)) {
                if (!empty($data->nadi)) {
                    $dataNadi = [
                        "resourceType" => "Observation",
                        "status" => "final",
                        "category" => [
                            [
                                "coding" => [
                                    [
                                        "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                                        "code" => "vital-signs",
                                        "display" => "Vital Signs"
                                    ]
                                ]
                            ]
                        ],
                        "code" => [
                            "coding" => [
                                [
                                    "system" => "http://loinc.org",
                                    "code" => "8867-4",
                                    "display" => "Heart rate"
                                ]
                            ]
                        ],
                        "performer" => [
                            [
                                "reference" => "Practitioner/$idPractition"
                            ]
                        ],
                        "subject" => [
                            "reference" => "Patient/$idPasien",
                            "display" => "$data->nm_pasien"
                        ],
                        "encounter" => [
                            "reference" => "Encounter/$encounter"
                        ],
                        "effectiveDateTime" => "$formatWaktu",
                        "issued" => "$formatWaktu",
                        "valueQuantity" => [
                            "value" => intval($data->nadi),
                            "unit" => "beats/minute",
                            "system" => "http://unitsofmeasure.org",
                            "code" => "/min"
                        ]
                    ];

                    //Send data
                    // SatuSehatController::getTokenSehat();
                    $access_token = SatuSehatController::getTokenSehat();
                    // dd($access_token);
                    $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
                    try {
                        $response = $client->request('POST', 'fhir-r4/v1/Observation', [
                            'headers' => [
                                'Authorization' => "Bearer {$access_token}"
                            ],
                            'json' => $dataNadi
                        ]);
                    } catch (ClientException $e) {
                        // echo $e->getRequest();
                        // echo $e->getResponse();
                        if ($e->hasResponse()) {
                            $response = $e->getResponse();

                            // dd($response);
                            $test = json_decode($response->getBody());
                            // dd($test, 'nadi');
                        }

                        $message = "Gagal kirim vital sign Nadi pasien Ranap " . $noRawat;

                        Session::flash('error', $message);
                    }

                    // dd($response);

                    $dataResponse = json_decode($response->getBody());

                    // dd($data);

                    if (!empty($dataResponse->id)) {
                        $update = ResponseRanapSatuSehat::where('noRawat', $noRawat)->first();
                        $update->asesmen_nadi = $dataResponse->id;
                        $update->save();
                    };
                }

                if (!empty($data->respirasi)) {
                    $dataPernafasan = [
                        "resourceType" => "Observation",
                        "status" => "final",
                        "category" => [
                            [
                                "coding" => [
                                    [
                                        "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                                        "code" => "vital-signs",
                                        "display" => "Vital Signs"
                                    ]
                                ]
                            ]
                        ],
                        "code" => [
                            "coding" => [
                                [
                                    "system" => "http://loinc.org",
                                    "code" => "9279-1",
                                    "display" => "Respiratory rate"
                                ]
                            ]
                        ],
                        "subject" => [
                            "reference" => "Patient/$idPasien",
                            "display" => "$data->nm_pasien"
                        ],
                        "performer" => [
                            [
                                "reference" => "Practitioner/$idPractition"
                            ]
                        ],
                        "encounter" => [
                            "reference" => "Encounter/$encounter"
                        ],
                        "effectiveDateTime" => "$formatWaktu",
                        "issued" => "$formatWaktu",
                        "valueQuantity" => [
                            "value" => intval($data->respirasi),
                            "unit" => "breaths/minute",
                            "system" => "http://unitsofmeasure.org",
                            "code" => "/min"
                        ]
                    ];

                    //kirim data pernafasan
                    // SatuSehatController::getTokenSehat();
                    $access_token = SatuSehatController::getTokenSehat();
                    $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
                    try {
                        $response = $client->request('POST', 'fhir-r4/v1/Observation', [
                            'headers' => [
                                'Authorization' => "Bearer {$access_token}"
                            ],
                            'json' => $dataPernafasan
                        ]);
                    } catch (ClientException $e) {
                        // echo $e->getRequest();
                        // echo $e->getResponse();
                        if ($e->hasResponse()) {
                            $response = $e->getResponse();

                            // dd($response);
                            $test = json_decode($response->getBody());
                            // dd($test, 'pernafasan');
                        }

                        $message = "Gagal kirim vital sign Pernafasan pasien Ranap " . $noRawat;

                        Session::flash('error', $message);
                    }

                    // dd($response);

                    $dataResponse = json_decode($response->getBody());

                    // dd($data);

                    if (!empty($dataResponse->id)) {
                        $update = ResponseRanapSatuSehat::where('noRawat', $noRawat)->first();
                        $update->asesmen_pernapasan = $dataResponse->id;
                        $update->save();
                    };
                }

                if (!empty($tekanan[0])) {
                    $dataSistole = [
                        "resourceType" => "Observation",
                        "status" => "final",
                        "category" => [
                            [
                                "coding" => [
                                    [
                                        "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                                        "code" => "vital-signs",
                                        "display" => "Vital Signs"
                                    ]
                                ]
                            ]
                        ],
                        "code" => [
                            "coding" => [
                                [
                                    "system" => "http://loinc.org",
                                    "code" => "8480-6",
                                    "display" => "Systolic blood pressure"
                                ]
                            ]
                        ],
                        "subject" => [
                            "reference" => "Patient/$idPasien",
                            "display" => "$data->nm_pasien"
                        ],
                        "performer" => [
                            [
                                "reference" => "Practitioner/$idPractition"
                            ]
                        ],
                        "encounter" => [
                            "reference" => "Encounter/$encounter"
                        ],
                        "effectiveDateTime" => "$formatWaktu",
                        "issued" => "$formatWaktu",
                        "bodySite" => [
                            "coding" => [
                                [
                                    "system" => "http://snomed.info/sct",
                                    "code" => "368209003",
                                    "display" => "Right arm"
                                ]
                            ]
                        ],
                        "valueQuantity" => [
                            "value" => intval($tekanan[0]),
                            "unit" => "mm[Hg]",
                            "system" => "http://unitsofmeasure.org",
                            "code" => "mm[Hg]"
                        ]
                    ];

                    //kirim data sistole
                    // SatuSehatController::getTokenSehat();
                    $access_token = SatuSehatController::getTokenSehat();
                    $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
                    try {
                        $response = $client->request('POST', 'fhir-r4/v1/Observation', [
                            'headers' => [
                                'Authorization' => "Bearer {$access_token}"
                            ],
                            'json' => $dataSistole
                        ]);
                    } catch (ClientException $e) {
                        // echo $e->getRequest();
                        // echo $e->getResponse();
                        if ($e->hasResponse()) {
                            $response = $e->getResponse();

                            // dd($response);
                            $test = json_decode($response->getBody());
                            // dd($test, 'sistol');
                        }

                        $message = "Gagal kirim vital sign Sistol pasien Ranap " . $noRawat;

                        Session::flash('error', $message);
                    }

                    $dataResponse = json_decode($response->getBody());

                    // dd($data);

                    if (!empty($dataResponse->id)) {
                        $update = ResponseRanapSatuSehat::where('noRawat', $noRawat)->first();
                        $update->asesmen_sistol = $dataResponse->id;
                        $update->save();
                    };
                }

                if (!empty($tekanan[1])) {
                    $dataDiastol = [
                        "resourceType" => "Observation",
                        "status" => "final",
                        "category" => [
                            [
                                "coding" => [
                                    [
                                        "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                                        "code" => "vital-signs",
                                        "display" => "Vital Signs"
                                    ]
                                ]
                            ]
                        ],
                        "code" => [
                            "coding" => [
                                [
                                    "system" => "http://loinc.org",
                                    "code" => "8462-4",
                                    "display" => "Diastolic blood pressure"
                                ]
                            ]
                        ],
                        "subject" => [
                            "reference" => "Patient/$idPasien",
                            "display" => "$data->nm_pasien"
                        ],
                        "performer" => [
                            [
                                "reference" => "Practitioner/$idPractition"
                            ]
                        ],
                        "encounter" => [
                            "reference" => "Encounter/$encounter"
                        ],
                        "effectiveDateTime" => "$formatWaktu",
                        "issued" => "$formatWaktu",
                        "bodySite" => [
                            "coding" => [
                                [
                                    "system" => "http://snomed.info/sct",
                                    "code" => "368209003",
                                    "display" => "Right arm"
                                ]
                            ]
                        ],
                        "valueQuantity" => [
                            "value" => intval($tekanan[1]),
                            "unit" => "mm[Hg]",
                            "system" => "http://unitsofmeasure.org",
                            "code" => "mm[Hg]"
                        ]
                    ];

                    //kirim data diastole
                    // SatuSehatController::getTokenSehat();
                    $access_token = SatuSehatController::getTokenSehat();
                    $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
                    try {
                        $response = $client->request('POST', 'fhir-r4/v1/Observation', [
                            'headers' => [
                                'Authorization' => "Bearer {$access_token}"
                            ],
                            'json' => $dataDiastol
                        ]);
                    } catch (ClientException $e) {
                        // echo $e->getRequest();
                        // echo $e->getResponse();
                        if ($e->hasResponse()) {
                            $response = $e->getResponse();

                            // dd($response);
                            $test = json_decode($response->getBody());
                            // dd($test, 'diastol');
                        }

                        $message = "Gagal kirim vital sign Diastol pasien Ranap " . $noRawat;

                        Session::flash('error', $message);
                    }

                    // dd($response);

                    $dataResponse = json_decode($response->getBody());

                    // dd($data);

                    if (!empty($dataResponse->id)) {
                        $update = ResponseRanapSatuSehat::where('noRawat', $noRawat)->first();
                        $update->asesmen_diastol = $dataResponse->id;
                        $update->save();
                    };
                }

                if (!empty($data->suhu_tubuh)) {
                    $dataSuhu = [
                        "resourceType" => "Observation",
                        "status" => "final",
                        "category" => [
                            [
                                "coding" => [
                                    [
                                        "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                                        "code" => "vital-signs",
                                        "display" => "Vital Signs"
                                    ]
                                ]
                            ]
                        ],
                        "code" => [
                            "coding" => [
                                [
                                    "system" => "http://loinc.org",
                                    "code" => "8310-5",
                                    "display" => "Body temperature"
                                ]
                            ]
                        ],
                        "subject" => [
                            "reference" => "Patient/$idPasien",
                            "display" => "$data->nm_pasien"
                        ],
                        "performer" => [
                            [
                                "reference" => "Practitioner/$idPractition"
                            ]
                        ],
                        "encounter" => [
                            "reference" => "Encounter/$encounter"
                        ],
                        "effectiveDateTime" => "$formatWaktu",
                        "issued" => "$formatWaktu",
                        "valueQuantity" => [
                            "value" => floatval($data->suhu_tubuh),
                            "unit" => "C",
                            "system" => "http://unitsofmeasure.org",
                            "code" => "Cel"
                        ]
                    ];

                    //kirim data suhu
                    // SatuSehatController::getTokenSehat();
                    $access_token = SatuSehatController::getTokenSehat();
                    $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
                    try {
                        $response = $client->request('POST', 'fhir-r4/v1/Observation', [
                            'headers' => [
                                'Authorization' => "Bearer {$access_token}"
                            ],
                            'json' => $dataSuhu
                        ]);
                    } catch (ClientException $e) {
                        // echo $e->getRequest();
                        // echo $e->getResponse();
                        if ($e->hasResponse()) {
                            $response = $e->getResponse();

                            // dd($response);
                            $test = json_decode($response->getBody());
                            // dd($test, 'suhu');
                        }

                        $message = "Gagal kirim vital sign Suhu pasien Ranap " . $noRawat . " suhu " . floatval($data->suhu_tubuh);

                        Session::flash('error', $message);
                    }

                    // dd($response);

                    $dataResponse = json_decode($response->getBody());

                    // dd($data);

                    if (!empty($dataResponse->id)) {
                        $update = ResponseRanapSatuSehat::where('noRawat', $noRawat)->first();
                        $update->asesmen_suhu = $dataResponse->id;
                        $update->save();
                    };
                }
            }
        }
    }

    public function sendDiagnosa($noRawat, $encounter)
    {
        //Primary Diagnosa
        $data = DB::connection('mysqlkhanza')->table('reg_periksa')
            ->join('kamar_inap', 'kamar_inap.no_rawat', '=', 'reg_periksa.no_rawat')
            ->join('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
            ->leftJoin('diagnosa_pasien', 'diagnosa_pasien.no_rawat', '=', 'reg_periksa.no_rawat')
            ->leftJoin('penyakit', 'penyakit.kd_penyakit', '=', 'diagnosa_pasien.kd_penyakit')
            ->select(
                'pasien.nm_pasien',
                'pasien.no_ktp as ktp_pasien',
                'kamar_inap.no_rawat',
                'kamar_inap.tgl_keluar',
                'kamar_inap.jam_keluar',
                'diagnosa_pasien.kd_penyakit',
                'diagnosa_pasien.status',
                'diagnosa_pasien.prioritas',
                'penyakit.nm_penyakit',
                'penyakit.im'
            )
            ->where('kamar_inap.no_rawat', $noRawat)
            // ->where('diagnosa_pasien.prioritas', '1')
            ->where(function ($q) {
                $q->where('diagnosa_pasien.status', 'Ranap')
                    ->where('penyakit.im', '0');
            })
            ->orderBy('diagnosa_pasien.prioritas', 'ASC')
            ->first();

        if (!empty($data)) {
            // dd($data);
            $idPasien = SatuSehatController::patientSehat($data->ktp_pasien);
            $waktuPerawatan = "$data->tgl_keluar $data->jam_keluar";
            $formatWaktu = Carbon::parse($waktuPerawatan)->setTimezone('UTC')->toW3cString();

            if (!empty($data->kd_penyakit)) {
                $dataPrimaryDiagnosa = [
                    "resourceType" => "Condition",
                    "clinicalStatus" => [
                        "coding" => [
                            [
                                "system" => "http://terminology.hl7.org/CodeSystem/condition-clinical",
                                "code" => "active",
                                "display" => "Active"
                            ]
                        ]
                    ],
                    "category" => [
                        [
                            "coding" => [
                                [
                                    "system" => "http://terminology.hl7.org/CodeSystem/condition-category",
                                    "code" => "encounter-diagnosis",
                                    "display" => "Encounter Diagnosis"
                                ]
                            ]
                        ]
                    ],
                    "code" => [
                        "coding" => [
                            [
                                "system" => "http://hl7.org/fhir/sid/icd-10",
                                "code" => "$data->kd_penyakit",
                                "display" => "$data->nm_penyakit"
                            ]
                        ]
                    ],
                    "subject" => [
                        "reference" => "Patient/$idPasien",
                        "display" => "$data->nm_pasien"
                    ],
                    "encounter" => [
                        "reference" => "Encounter/$encounter"
                    ],
                    "onsetDateTime" => "$formatWaktu",
                    "recordedDate" => "$formatWaktu"
                    // ,
                    // "note" => [
                    //     [
                    //         "text" => "Pasien mengalami Gagal Ginjal Stage 5"
                    //     ]
                    // ]
                ];
                //Send data
                // SatuSehatController::getTokenSehat();
                $access_token = SatuSehatController::getTokenSehat();
                // dd($access_token);
                $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
                try {
                    $response = $client->request('POST', 'fhir-r4/v1/Condition', [
                        'headers' => [
                            'Authorization' => "Bearer {$access_token}"
                        ],
                        'json' => $dataPrimaryDiagnosa
                    ]);
                } catch (ClientException $e) {
                    // echo $e->getRequest();
                    // echo $e->getResponse();
                    if ($e->hasResponse()) {
                        $response = $e->getResponse();

                        // dd($response);
                        $test = json_decode($response->getBody());
                        // dd($test, $dataPrimaryDiagnosa);
                    }

                    $message = "Gagal kirim primari diagnosa pasien Ranap " . $noRawat;

                    Session::flash('error', $message);
                }

                // dd($response);

                $dataResponse = json_decode($response->getBody());

                // dd($data);

                if (!empty($dataResponse->id)) {
                    $update = ResponseRanapSatuSehat::where('noRawat', $noRawat)->first();
                    $update->diagnosis_primer = $dataResponse->id;
                    $update->save();
                };
            }

            //Secondary Diagnosa
            $data = DB::connection('mysqlkhanza')->table('reg_periksa')
                ->join('kamar_inap', 'kamar_inap.no_rawat', '=', 'reg_periksa.no_rawat')
                ->join('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
                ->leftJoin('diagnosa_pasien', 'diagnosa_pasien.no_rawat', '=', 'reg_periksa.no_rawat')
                ->leftJoin('penyakit', 'penyakit.kd_penyakit', '=', 'diagnosa_pasien.kd_penyakit')
                ->select(
                    'pasien.nm_pasien',
                    'pasien.no_ktp as ktp_pasien',
                    'kamar_inap.no_rawat',
                    'kamar_inap.tgl_keluar',
                    'kamar_inap.jam_keluar',
                    'diagnosa_pasien.kd_penyakit',
                    'diagnosa_pasien.status',
                    'diagnosa_pasien.prioritas',
                    'penyakit.nm_penyakit'
                )
                ->where('kamar_inap.no_rawat', $noRawat)
                ->where('diagnosa_pasien.prioritas', '2')
                ->first();

            if (!empty($data)) {
                $idPasien = SatuSehatController::patientSehat($data->ktp_pasien);
                $waktuPerawatan = "$data->tgl_keluar $data->jam_keluar";
                $formatWaktu = Carbon::parse($waktuPerawatan)->setTimezone('UTC')->toW3cString();

                if (!empty($data->kd_penyakit)) {
                    $dataSecondaryDiagnosa = [
                        "resourceType" => "Condition",
                        "clinicalStatus" => [
                            "coding" => [
                                [
                                    "system" => "http://terminology.hl7.org/CodeSystem/condition-clinical",
                                    "code" => "active",
                                    "display" => "Active"
                                ]
                            ]
                        ],
                        "category" => [
                            [
                                "coding" => [
                                    [
                                        "system" => "http://terminology.hl7.org/CodeSystem/condition-category",
                                        "code" => "encounter-diagnosis",
                                        "display" => "Encounter Diagnosis"
                                    ]
                                ]
                            ]
                        ],
                        "code" => [
                            "coding" => [
                                [
                                    "system" => "http://hl7.org/fhir/sid/icd-10",
                                    "code" => "$data->kd_penyakit",
                                    "display" => "$data->nm_penyakit"
                                ]
                            ]
                        ],
                        "subject" => [
                            "reference" => "Patient/$idPasien",
                            "display" => "$data->nm_pasien"
                        ],
                        "encounter" => [
                            "reference" => "Encounter/$encounter"
                        ],
                        "onsetDateTime" => "$formatWaktu",
                        "recordedDate" => "$formatWaktu"
                        // ,
                        // "note" => [
                        //     [
                        //         "text" => "Pasien mengalami Gagal Ginjal Stage 5"
                        //     ]
                        // ]
                    ];
                    //Send data
                    // SatuSehatController::getTokenSehat();
                    $access_token = SatuSehatController::getTokenSehat();
                    // dd($access_token);
                    $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
                    try {
                        $response = $client->request('POST', 'fhir-r4/v1/Condition', [
                            'headers' => [
                                'Authorization' => "Bearer {$access_token}"
                            ],
                            'json' => $dataSecondaryDiagnosa
                        ]);
                    } catch (ClientException $e) {
                        // echo $e->getRequest();
                        // echo $e->getResponse();
                        if ($e->hasResponse()) {
                            $response = $e->getResponse();

                            // dd($response);
                            $test = json_decode($response->getBody());
                            // dd($test, $dataSecondaryDiagnosa);
                        }

                        $message = "Gagal kirim sekundary diagnosa pasien Ranap " . $noRawat;

                        Session::flash('error', $message);
                    }

                    // dd($response);

                    $dataResponse = json_decode($response->getBody());

                    // dd($data);

                    if (!empty($dataResponse->id)) {
                        $update = ResponseRanapSatuSehat::where('noRawat', $noRawat)->first();
                        $update->diagnosis_sekunder = $dataResponse->id;
                        $update->save();
                    };
                }
            }
        } else {
            //Primary Diagnosa pakai cara 2
            $data = DB::connection('mysqlkhanza')->table('reg_periksa')
                ->join('kamar_inap', 'kamar_inap.no_rawat', '=', 'reg_periksa.no_rawat')
                ->join('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
                ->leftJoin('diagnosa_pasien', 'diagnosa_pasien.no_rawat', '=', 'reg_periksa.no_rawat')
                ->leftJoin('penyakit', 'penyakit.kd_penyakit', '=', 'diagnosa_pasien.kd_penyakit')
                ->select(
                    'pasien.nm_pasien',
                    'pasien.no_ktp as ktp_pasien',
                    'kamar_inap.no_rawat',
                    'kamar_inap.tgl_keluar',
                    'kamar_inap.jam_keluar',
                    'diagnosa_pasien.kd_penyakit',
                    'diagnosa_pasien.status',
                    'diagnosa_pasien.prioritas',
                    'penyakit.nm_penyakit',
                    'penyakit.im'
                )
                ->where('kamar_inap.no_rawat', $noRawat)
                ->where('diagnosa_pasien.status', 'Ranap')
                ->where('penyakit.im', '0')
                ->orderBy('diagnosa_pasien.prioritas', 'ASC')
                ->get();
            // $data = DB::connection('mysqlkhanza')->table(DB::raw("(
            //         SELECT * FROM (
            //             SELECT
            //                 rp.no_rawat,
            //                 p.nm_pasien,
            //                 p.no_ktp AS ktp_pasien,
            //                 ki.tgl_keluar,
            //                 ki.jam_keluar,
            //                 dp.kd_penyakit,
            //                 'IDRG' AS sumber,
            //                 dp.prioritas,
            //                 py.nm_penyakit
            //             FROM reg_periksa rp
            //             JOIN kamar_inap ki ON ki.no_rawat = rp.no_rawat
            //             JOIN pasien p ON p.no_rkm_medis = rp.no_rkm_medis
            //             LEFT JOIN diagnosa_pasien dp ON dp.no_rawat = rp.no_rawat
            //             LEFT JOIN penyakit py ON py.kd_penyakit = dp.kd_penyakit
            //             WHERE ki.no_rawat = '$noRawat'
            //             AND dp.status = 'Ranap'

            //             UNION ALL

            //             SELECT
            //                 rp.no_rawat,
            //                 p.nm_pasien,
            //                 p.no_ktp AS ktp_pasien,
            //                 ki.tgl_keluar,
            //                 ki.jam_keluar,
            //                 dpi.kd_penyakit,
            //                 'INACBG' AS sumber,
            //                 dpi.prioritas,
            //                 py.nm_penyakit
            //             FROM reg_periksa rp
            //             JOIN kamar_inap ki ON ki.no_rawat = rp.no_rawat
            //             JOIN pasien p ON p.no_rkm_medis = rp.no_rkm_medis
            //             LEFT JOIN diagnosa_pasien_inacbg dpi ON dpi.no_rawat = rp.no_rawat
            //             LEFT JOIN penyakit py ON py.kd_penyakit = dpi.kd_penyakit
            //             WHERE ki.no_rawat = '$noRawat'
            //             AND dpi.status = 'Ranap'
            //         ) AS gabungan_semua
            //         ORDER BY FIELD(sumber, 'IDRG', 'INACBG')
            //     ) AS gabungan_urut"))
            //     ->selectRaw('nm_pasien, ktp_pasien, no_rawat, tgl_keluar, jam_keluar, kd_penyakit, nm_penyakit, sumber, MIN(prioritas) AS prioritas')
            //     ->groupBy('kd_penyakit', 'nm_pasien', 'ktp_pasien', 'no_rawat', 'tgl_keluar', 'jam_keluar', 'nm_penyakit', 'sumber')
            //     ->orderBy('prioritas', 'ASC')
            //     ->get();

            // dd($data, $noRawat);
            if (!empty($data)) {
                foreach ($data as $index => $listData) {
                    $idPasien = SatuSehatController::patientSehat($listData->ktp_pasien);
                    $waktuPerawatan = "$listData->tgl_keluar $listData->jam_keluar";
                    $formatWaktu = Carbon::parse($waktuPerawatan)->setTimezone('UTC')->toW3cString();

                    if ($index == 0) {
                        $dataPrimaryDiagnosa = [
                            "resourceType" => "Condition",
                            "clinicalStatus" => [
                                "coding" => [
                                    [
                                        "system" => "http://terminology.hl7.org/CodeSystem/condition-clinical",
                                        "code" => "active",
                                        "display" => "Active"
                                    ]
                                ]
                            ],
                            "category" => [
                                [
                                    "coding" => [
                                        [
                                            "system" => "http://terminology.hl7.org/CodeSystem/condition-category",
                                            "code" => "encounter-diagnosis",
                                            "display" => "Encounter Diagnosis"
                                        ]
                                    ]
                                ]
                            ],
                            "code" => [
                                "coding" => [
                                    [
                                        "system" => "http://hl7.org/fhir/sid/icd-10",
                                        "code" => "$listData->kd_penyakit",
                                        "display" => "$listData->nm_penyakit"
                                    ]
                                ]
                            ],
                            "subject" => [
                                "reference" => "Patient/$idPasien",
                                "display" => "$listData->nm_pasien"
                            ],
                            "encounter" => [
                                "reference" => "Encounter/$encounter"
                            ],
                            "onsetDateTime" => "$formatWaktu",
                            "recordedDate" => "$formatWaktu"
                            // ,
                            // "note" => [
                            //     [
                            //         "text" => "Pasien mengalami Gagal Ginjal Stage 5"
                            //     ]
                            // ]
                        ];
                        //Send data
                        // SatuSehatController::getTokenSehat();
                        $access_token = SatuSehatController::getTokenSehat();
                        // dd($access_token);
                        $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
                        try {
                            $response = $client->request('POST', 'fhir-r4/v1/Condition', [
                                'headers' => [
                                    'Authorization' => "Bearer {$access_token}"
                                ],
                                'json' => $dataPrimaryDiagnosa
                            ]);
                        } catch (ClientException $e) {
                            // echo $e->getRequest();
                            // echo $e->getResponse();
                            if ($e->hasResponse()) {
                                $response = $e->getResponse();

                                // dd($response);
                                $test = json_decode($response->getBody());
                                // dd($test, $dataPrimaryDiagnosa);
                            }

                            $message = "Gagal kirim primari diagnosa metode 2 pasien Ranap " . $noRawat;

                            Session::flash('error', $message);
                        }

                        // dd($response);

                        $dataResponse = json_decode($response->getBody());

                        // dd($data);

                        if (!empty($dataResponse->id)) {
                            $update = ResponseRanapSatuSehat::where('noRawat', $noRawat)->first();
                            $update->diagnosis_primer = $dataResponse->id;
                            $update->save();
                        };
                    } elseif ($index == 1) {

                        $dataSecondaryDiagnosa = [
                            "resourceType" => "Condition",
                            "clinicalStatus" => [
                                "coding" => [
                                    [
                                        "system" => "http://terminology.hl7.org/CodeSystem/condition-clinical",
                                        "code" => "active",
                                        "display" => "Active"
                                    ]
                                ]
                            ],
                            "category" => [
                                [
                                    "coding" => [
                                        [
                                            "system" => "http://terminology.hl7.org/CodeSystem/condition-category",
                                            "code" => "encounter-diagnosis",
                                            "display" => "Encounter Diagnosis"
                                        ]
                                    ]
                                ]
                            ],
                            "code" => [
                                "coding" => [
                                    [
                                        "system" => "http://hl7.org/fhir/sid/icd-10",
                                        "code" => "$listData->kd_penyakit",
                                        "display" => "$listData->nm_penyakit"
                                    ]
                                ]
                            ],
                            "subject" => [
                                "reference" => "Patient/$idPasien",
                                "display" => "$listData->nm_pasien"
                            ],
                            "encounter" => [
                                "reference" => "Encounter/$encounter"
                            ],
                            "onsetDateTime" => "$formatWaktu",
                            "recordedDate" => "$formatWaktu"
                            // ,
                            // "note" => [
                            //     [
                            //         "text" => "Pasien mengalami Gagal Ginjal Stage 5"
                            //     ]
                            // ]
                        ];
                        //Send data
                        // SatuSehatController::getTokenSehat();
                        $access_token = SatuSehatController::getTokenSehat();
                        // dd($access_token);
                        $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
                        try {
                            $response = $client->request('POST', 'fhir-r4/v1/Condition', [
                                'headers' => [
                                    'Authorization' => "Bearer {$access_token}"
                                ],
                                'json' => $dataSecondaryDiagnosa
                            ]);
                        } catch (ClientException $e) {
                            // echo $e->getRequest();
                            // echo $e->getResponse();
                            if ($e->hasResponse()) {
                                $response = $e->getResponse();

                                // dd($response);
                                $test = json_decode($response->getBody());
                                // dd($test, $dataSecondaryDiagnosa);
                            }

                            $message = "Gagal kirim sekundary diagnosa metode 2 pasien Ranap " . $noRawat;

                            Session::flash('error', $message);
                        }

                        // dd($response);

                        $dataResponse = json_decode($response->getBody());

                        // dd($data);

                        if (!empty($dataResponse->id)) {
                            $update = ResponseRanapSatuSehat::where('noRawat', $noRawat)->first();
                            $update->diagnosis_sekunder = $dataResponse->id;
                            $update->save();
                        };
                    }
                }
            }
        }
    }

    public function sendUpdateKepulangan($noRawat, $encounter)
    {
        $data = DB::connection('mysqlkhanza')->table('reg_periksa')
            ->join('kamar_inap', 'kamar_inap.no_rawat', '=', 'reg_periksa.no_rawat')
            ->join('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
            ->join('dpjp_ranap', 'dpjp_ranap.no_rawat', '=', 'reg_periksa.no_rawat')
            ->leftJoin('pegawai', 'pegawai.nik', '=', 'dpjp_ranap.kd_dokter')
            ->leftJoin('diagnosa_pasien', 'diagnosa_pasien.no_rawat', '=', 'reg_periksa.no_rawat')
            ->leftJoin('penyakit', 'penyakit.kd_penyakit', '=', 'diagnosa_pasien.kd_penyakit')
            // ->leftJoin('bangsal', 'bangsal.kd_kamar', '=', 'kamar_inap.kd_kamar')
            ->select(
                'reg_periksa.tgl_registrasi',
                'reg_periksa.jam_reg',
                'pasien.nm_pasien',
                'pasien.no_ktp as ktp_pasien',
                'pasien.tgl_lahir',
                'pegawai.nama as nm_dokter',
                'pegawai.no_ktp as ktp_dokter',
                'kamar_inap.no_rawat',
                'kamar_inap.kd_kamar',
                'kamar_inap.tgl_keluar',
                'kamar_inap.jam_keluar',
                'kamar_inap.stts_pulang',
                'diagnosa_pasien.kd_penyakit',
                'diagnosa_pasien.status',
                'diagnosa_pasien.prioritas',
                'penyakit.nm_penyakit'

            )
            ->selectRaw(DB::raw("CONCAT(kamar_inap.tgl_keluar, ' ',kamar_inap.jam_keluar) AS waktu_keluar"))
            ->where('kamar_inap.no_rawat', $noRawat)
            // ->where('diagnosa_pasien.prioritas', '1')
            ->orderBy('waktu_keluar', 'DESC')
            ->first();

        // if ($noRawat == '2024/03/04/000388') {
        //     dd($data);
        // }

        $idRS = env('IDRS');

        if ((!empty($data->ktp_pasien)) && (!empty($data->ktp_dokter)) && ($data->tgl_keluar != '0000-00-00')) {


            $idPasien = SatuSehatController::patientSehat($data->ktp_pasien);
            $idPractition = SatuSehatController::practitioner($data->ktp_dokter);
            $idKamar = RanapSehatController::getIdKamar($data->kd_kamar);
            if (!empty($idKamar)) {
                $pecahCode = explode(' ', $idKamar->kelas);
                $codeKelas = strtolower($pecahCode[1]);
            }
            $waktuMulai = "$data->tgl_registrasi $data->jam_reg";
            $formatWaktuMulai = Carbon::parse($waktuMulai)->setTimezone('UTC')->toW3cString();
            $formatWaktuSelesai = Carbon::parse($data->waktu_keluar)->setTimezone('UTC')->toW3cString();
            if ($formatWaktuSelesai > $formatWaktuMulai) {
                $formatWaktuSelesai = Carbon::parse($data->waktu_keluar)->addHour()->setTimezone('UTC')->toW3cString();
            }
            $idRequest = RanapSehatController::getRequestFromIgd($data->no_rawat);
            $idDiagnosa = RanapSehatController::getPrimaryDiagnosisRanap($data->no_rawat);

            if ($data->stts_pulang == 'Sembuh') {
                $dataKepulangan = [
                    "system" => "http://snomed.info/sct",
                    "code" => "359746009",
                    "display" => "Patient's condition stable"
                ];
            } else if ($data->stts_pulang == 'Membaik' || $data->stts_pulang == 'Atas Persetujuan Dokter' || $data->stts_pulang == 'Lain-lain') {
                $dataKepulangan = [
                    "system" => "http://snomed.info/sct",
                    "code" => "268910001",
                    "display" => "Patient's condition improved"
                ];
            } else if ($data->stts_pulang == 'Atas Permintaan Sendiri' || $data->stts_pulang == 'Pulang Paksa' || $data->stts_pulang == 'APS' || $data->stts_pulang == 'Meninggal' || $data->stts_pulang == 'Rujuk') {
                $dataKepulangan = [
                    "system" => "http://snomed.info/sct",
                    "code" => "162668006",
                    "display" => "Patient's condition unstable"
                ];
                // } else if ($data->stts_pulang == 'Atas Persetujuan Dokter') {
                //     $dataKepulangan = [
                //         "system" => "http://terminology.hl7.org/CodeSystem/discharge-disposition",
                //         "code" => "home",
                //         "display" => "home"
                //     ];
                // } else if ($data->stts_pulang == 'Lain-lain') {
                //     $dataKepulangan = [
                //         "system" => "http://terminology.hl7.org/CodeSystem/discharge-disposition",
                //         "code" => "oth",
                //         "display" => "Other"
                //     ];
            }

            if ($data->stts_pulang == 'Atas Permintaan Sendiri' || $data->stts_pulang == 'Pulang Paksa' || $data->stts_pulang == 'APS') {
                $statusKepulangan = [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/discharge-disposition",
                            "code" => "aadvice",
                            "display" => "Left against advice"
                        ]
                    ],
                    "text" => "Pasien pulang atas permintaan sendiri atau tidak sesuai dengan saran medis"
                ];
            } else if ($data->stts_pulang == 'Atas Persetujuan Dokter' || $data->stts_pulang == 'Sembuh' || $data->stts_pulang == 'Membaik') {
                $statusKepulangan = [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/discharge-disposition",
                            "code" => "home",
                            "display" => "Home"
                        ]
                    ],
                    "text" => "Anjuran dokter untuk pulang dan kontrol kembali"
                ];
            } else if ($data->stts_pulang == 'Lain-lain') {
                $statusKepulangan = [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/discharge-disposition",
                            "code" => "oth",
                            "display" => "Other"
                        ]
                    ],
                    "text" => "Kepulangan belum terdefinisi di tempat lain"
                ];
            } else if ($data->stts_pulang == 'Meninggal') {
                $statusKepulangan = [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/discharge-disposition",
                            "code" => "exp",
                            "display" => "Expired"
                        ]
                    ],
                    "text" => "Pasien meninggal saat kunjungan terjadi"
                ];
            } else if ($data->stts_pulang == 'Rujuk') {
                $statusKepulangan = [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/discharge-disposition",
                            "code" => "other-hcf",
                            "display" => "Other healthcare facility"
                        ]
                    ],
                    "text" => "Pasien dirujuk ke fasilitas pelayanan kesehatan lainnya"
                ];
            }

            // if ($data->no_rawat == '2025/06/30/000289') {
            //     dd($data, $statusKepulangan, $dataKepulangan, $idKamar);
            // }

            if ((!empty($dataKepulangan)) && (!empty($idKamar->id_ihs)) && (!empty($idDiagnosa))) {
                $dataKondisiMeninggalkan = [
                    "resourceType" => "Condition",
                    "clinicalStatus" => [
                        "coding" => [
                            [
                                "system" => "http://terminology.hl7.org/CodeSystem/condition-clinical",
                                "code" => "active",
                                "display" => "Active"
                            ]
                        ]
                    ],
                    "category" => [
                        [
                            "coding" => [
                                [
                                    "system" => "http://terminology.hl7.org/CodeSystem/condition-category",
                                    "code" => "problem-list-item",
                                    "display" => "Problem List Item"
                                ]
                            ]
                        ]
                    ],
                    "code" => [
                        "coding" => [
                            $dataKepulangan
                        ]
                    ],
                    "subject" => [
                        "reference" => "Patient/$idPasien",
                        "display" => "$data->nm_pasien"
                    ],
                    "encounter" => [
                        "reference" => "Encounter/$encounter"
                    ]
                ];

                // SatuSehatController::getTokenSehat();
                $access_token = SatuSehatController::getTokenSehat();
                // dd($access_token);
                $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
                try {
                    $response = $client->request('POST', 'fhir-r4/v1/Condition', [
                        'headers' => [
                            'Authorization' => "Bearer {$access_token}"
                        ],
                        'json' => $dataKondisiMeninggalkan
                    ]);
                } catch (ClientException $e) {
                    if ($e->hasResponse()) {
                        $response = $e->getResponse();

                        $test = json_decode($response->getBody());
                        // dd($tes);
                        if ($test && !empty($test->fault) && $test->fault->detail->errorcode == 'policies.ratelimit.QuotaViolation') {
                            Session::flash('error', 'Gagal kirim kondisi Meninggalkan pasien Ranap ' . $noRawat . '. Terjadi limit request ke server Satu Sehat. Silakan coba lagi nanti.');
                        }
                        dd($test, 'status Meninggalkan', $dataKondisiMeninggalkan);
                    }

                    $message = "Gagal kirim kondisi Meninggalkan pasien Ranap " . $noRawat;

                    Session::flash('error', $message);
                }

                $dataResponse = json_decode($response->getBody());

                if (!empty($dataResponse->id)) {
                    $update = ResponseRanapSatuSehat::where('noRawat', $noRawat)->first();
                    $update->kondisi_stabil = $dataResponse->id;
                    $update->save();
                };

                $updateEncounter = [
                    "resourceType" => "Encounter",
                    "id" => "$encounter",
                    "identifier" => [
                        [
                            "system" => "http://sys-ids.kemkes.go.id/encounter/$idRS",
                            "value" => "$data->no_rawat"
                        ]
                    ],
                    "status" => "finished",
                    "class" => [
                        "system" => "http://terminology.hl7.org/CodeSystem/v3-ActCode",
                        "code" => "IMP",
                        "display" => "inpatient encounter"
                    ],
                    "subject" => [
                        "reference" => "Patient/$idPasien",
                        "display" => "$data->nm_pasien"
                    ],
                    "participant" => [
                        [
                            "type" => [
                                [
                                    "coding" => [
                                        [
                                            "system" => "http://terminology.hl7.org/CodeSystem/v3-ParticipationType",
                                            "code" => "ATND",
                                            "display" => "attender"
                                        ]
                                    ]
                                ]
                            ],
                            "individual" => [
                                "reference" => "Practitioner/$idPractition",
                                "display" => "$data->nm_dokter"
                            ]
                        ]
                    ],
                    "period" => [
                        "start" => "$formatWaktuMulai",
                        "end" => "$formatWaktuSelesai"
                    ],
                    "location" => [
                        [
                            "location" => [
                                "reference" => "Location/$idKamar->id_ihs",
                                "display" => "$idKamar->kd_kamar $idKamar->nm_bangsal"
                            ],
                            "period" => [
                                "start" => "$formatWaktuMulai",
                                "end" => "$formatWaktuSelesai"
                            ],
                            "extension" => [
                                [
                                    "url" => "https://fhir.kemkes.go.id/r4/StructureDefinition/ServiceClass",
                                    "extension" => [
                                        [
                                            "url" => "value",
                                            "valueCodeableConcept" => [
                                                "coding" => [
                                                    [
                                                        "system" => "http://terminology.kemkes.go.id/CodeSystem/locationServiceClass-Inpatient",
                                                        "code" => "$codeKelas",
                                                        "display" => "$idKamar->kelas"
                                                    ]
                                                ]
                                            ]
                                        ],
                                        [
                                            "url" => "upgradeClassIndicator",
                                            "valueCodeableConcept" => [
                                                "coding" => [
                                                    [
                                                        "system" => "http://terminology.kemkes.go.id/CodeSystem/locationUpgradeClass",
                                                        "code" => "kelas-tetap",
                                                        "display" => "Kelas Tetap Perawatan"
                                                    ]
                                                ]
                                            ]
                                        ]
                                    ]
                                ]
                            ]
                        ]
                    ],
                    "diagnosis" => [
                        [
                            "condition" => [
                                "reference" => "Condition/$idDiagnosa",
                                "display" => "$data->nm_penyakit"
                            ],
                            "use" => [
                                "coding" => [
                                    [
                                        "system" => "http://terminology.hl7.org/CodeSystem/diagnosis-role",
                                        "code" => "DD",
                                        "display" => "Discharge diagnosis"
                                    ]
                                ]
                            ],
                            "rank" => 1
                        ]
                    ],
                    "statusHistory" => [
                        [
                            "status" => "in-progress",
                            "period" => [
                                "start" => "$formatWaktuMulai",
                                "end" => "$formatWaktuSelesai"
                            ]
                        ],
                        [
                            "status" => "finished",
                            "period" => [
                                "start" => "$formatWaktuSelesai",
                                "end" => "$formatWaktuSelesai"
                            ]
                        ]
                    ],
                    "hospitalization" => [
                        "dischargeDisposition" =>
                        $statusKepulangan
                    ],
                    "serviceProvider" => [
                        "reference" => "Organization/$idRS"
                    ]
                ];

                if (!empty($idRequest)) {
                    $updateEncounter['basedOn'] = [
                        [
                            'reference' => "ServiceRequest/{$idRequest}"
                        ]
                    ];
                }

                // SatuSehatController::getTokenSehat();
                $access_token = SatuSehatController::getTokenSehat();
                // dd($access_token);
                $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
                try {
                    $response = $client->request('PUT', "fhir-r4/v1/Encounter/$encounter", [
                        'headers' => [
                            'Authorization' => "Bearer {$access_token}"
                        ],
                        'json' => $updateEncounter
                    ]);
                } catch (ClientException $e) {
                    if ($e->hasResponse()) {
                        $response = $e->getResponse();
                        // $test = json_decode($response->getBody());
                        // dd($test, 'status update encounter Meninggalkan Ranap ', $updateEncounter);
                        $body = (string) $response->getBody();
                        $test = json_decode($body);
                        if (!empty($test->issue[0]->code)) {
                            $message = $test->issue[0]->details->text;

                            $error = new LogErrorSatuSehat();
                            $error->subject = 'Error update close encouter';
                            $error->keterangan = "pesan :' . $message";
                            $error->save();
                        }
                    }
                }
            }
        }
    }

    public function sendCarePlanPulang($noRawat, $encounter)
    {
        $data = DB::connection('mysqlkhanza')->table('reg_periksa')
            ->join('resume_pasien_ranap', 'resume_pasien_ranap.no_rawat', '=', 'reg_periksa.no_rawat')
            ->join('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
            ->leftJoin('pegawai', 'pegawai.nik', '=', 'resume_pasien_ranap.kd_dokter')
            ->select(
                'reg_periksa.tgl_registrasi',
                'reg_periksa.jam_reg',
                'pasien.nm_pasien',
                'pasien.no_ktp as ktp_pasien',
                'pasien.tgl_lahir',
                'pegawai.nama as nm_dokter',
                'pegawai.no_ktp as ktp_dokter',
                'resume_pasien_ranap.*'
            )
            ->where('resume_pasien_ranap.no_rawat', $noRawat)
            ->first();

        if ($data && $data->waktu_pembuatan_resume != '0000-00-00 00:00:00') {

            $idPasien = SatuSehatController::patientSehat($data->ktp_pasien);
            $formatWaktuMulai = Carbon::parse($data->waktu_pembuatan_resume)->setTimezone('UTC')->toW3cString();
            $idPractition = SatuSehatController::practitioner($data->ktp_dokter);

            $data_json = [
                "resourceType" => "CarePlan",
                "title" => "Perencanaan Pemulangan Pasien",
                "status" => "active",
                "category" => [
                    [
                        "coding" => [
                            [
                                "system" => "http://snomed.info/sct",
                                "code" => "736372004",
                                "display" => "Discharge care plan"
                            ]
                        ]
                    ]
                ],
                "intent" => "plan",
                "description" => "Pasien akan diminta untuk kontrol pada tanggal {$data->kontrol}, " .
                    ($data->dilanjutkan == 'Kembali Ke RS'
                        ? "Kontrol ke RS {$data->ket_dilanjutkan}"
                        : "Boleh kontrol difaskes lainnya"),
                "subject" => [
                    "reference" => "Patient/$idPasien",
                    "display" => "$data->nm_pasien"
                ],
                "encounter" => [
                    "reference" => "Encounter/$encounter"
                ],
                "created" => "$formatWaktuMulai",
                "author" => [
                    "reference" => "Practitioner/$idPractition"
                ]
            ];

            // dd($data, $noRawat, $data_json);
            //cari apakah masih sudah ada dilog careplant
            $cari = CarePlanRanap::where('encounter_id', $encounter)
                ->where('request_payload', $data_json)
                ->first();

            if (empty($cari)) {
                // SatuSehatController::getTokenSehat();
                $access_token = SatuSehatController::getTokenSehat();
                $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
                try {
                    $response = $client->request('POST', 'fhir-r4/v1/CarePlan', [
                        'headers' => [
                            'Authorization' => "Bearer {$access_token}"
                        ],
                        'json' => $data_json
                    ]);
                } catch (ClientException $e) {
                    // echo $e->getRequest();
                    // echo $e->getResponse();
                    if ($e->hasResponse()) {
                        $response = $e->getResponse();

                        // dd($response);
                        $test = json_decode($response->getBody(), true);
                        // dd($test, $test['issue'], 'kirim Care Plan Pulang', $data_json);
                        if ($test && !empty($test['issue']) && $test['issue'][0]['code'] == 'duplicate') {
                            //jika duplicate tetap simpan log
                            $check = CarePlanRanap::where('encounter_id', $encounter)
                                ->where('request_payload', json_encode($data_json))
                                ->first();
                            if (empty($check)) {
                                $simpanResponse = new CarePlanRanap;
                                $simpanResponse->encounter_id = $encounter;
                                $simpanResponse->endpoint = cache()->get('base_url') . 'fhir-r4/v1/CarePlan';
                                $simpanResponse->method = 'POST';
                                $simpanResponse->request_payload = json_encode($data_json);
                                $simpanResponse->response_payload = json_encode($test);
                                // $simpanResponse->status_code = '';
                                $simpanResponse->careplan_id = $test->id ?? 'duplicate';
                                $simpanResponse->save();
                            }
                        } else {
                            goto skipNext;
                        }
                    }

                    $simpanLog = new LogErrorSatuSehat();
                    $simpanLog->subject = 'Care Plan Ranap';
                    $simpanLog->keterangan = json_encode($test);;
                    $simpanLog->save();

                    goto skipNext;
                }

                $dataResponse = json_decode($response->getBody());

                // dd($dataResponse);

                if (!empty($dataResponse->id)) {
                    $simpanResponse = new CarePlanRanap;
                    $simpanResponse->encounter_id = $encounter;
                    $simpanResponse->endpoint = cache()->get('base_url') . 'fhir-r4/v1/CarePlan';
                    $simpanResponse->method = 'POST';
                    $simpanResponse->request_payload = json_encode($data_json);
                    $simpanResponse->response_payload = json_encode($dataResponse);
                    // $simpanResponse->status_code = '';
                    $simpanResponse->careplan_id = $dataResponse->id ?? null;
                    $simpanResponse->save();
                };

                skipNext:
            }
        }
    }

    public function copySalahKeIgd($noRawat)
    {
        $dataIgd = ResponseIgdSatuSehat::where('noRawat', $noRawat)->first();
        $dataRanap = ResponseRanapSatuSehat::where('noRawat', $noRawat)->first();
        $dataRanap->asesmen_nadi = $dataIgd->asesmen_nadi;
        $dataRanap->asesmen_sistol = $dataIgd->asesmen_sistol;
        $dataRanap->asesmen_diastol = $dataIgd->asesmen_diastol;
        $dataRanap->asesmen_pernapasan = $dataIgd->asesmen_pernapasan;
        $dataRanap->asesmen_suhu = $dataIgd->asesmen_suhu;
        $dataRanap->save();
    }

    public function sendTindakan($noRawat, $encounter)
    {
        $tindakan = DB::connection('mysqlkhanza')->table('prosedur_pasien_inacbg')
            ->join('icd9', 'prosedur_pasien_inacbg.kode', '=', 'icd9.kode')
            ->where('prosedur_pasien_inacbg.no_rawat', $noRawat)
            ->where('prosedur_pasien_inacbg.status', 'Ranap')
            ->orderBy('prosedur_pasien_inacbg.prioritas', 'ASC')
            ->get();

        if ($tindakan->count() > 0) {
            $getPasien = DB::connection('mysqlkhanza')->table('reg_periksa')
                ->join('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
                ->leftJoin('dpjp_ranap', 'dpjp_ranap.no_rawat', '=', 'reg_periksa.no_rawat')
                ->leftJoin('pegawai', 'pegawai.nik', '=', 'dpjp_ranap.kd_dokter')
                ->select(
                    'pasien.nm_pasien',
                    'pasien.no_ktp as ktp_pasien',
                    'pasien.tgl_lahir',
                    'pasien.jk',
                    'reg_periksa.tgl_registrasi',
                    'reg_periksa.jam_reg',
                    'pegawai.no_ktp as ktp_dokter',
                    'pegawai.nama as nama_dokter'
                )
                ->where('reg_periksa.no_rawat', $noRawat)
                ->first();

            if ($getPasien) {
                $idPasien = SatuSehatController::patientSehat($getPasien->ktp_pasien);
                $formatWaktu = Carbon::parse("$getPasien->tgl_registrasi $getPasien->jam_reg")->setTimezone('UTC')->toW3cString();
                $idPractition = SatuSehatController::practitioner($getPasien->ktp_dokter);
                $dataEncounter = ResponseRanapSatuSehat::where('encounter_id', $encounter)->first();

                if (!empty($idPasien) && (!empty($idPractition))) {
                    foreach ($tindakan as $data) {
                        $json = [
                            "resourceType" => "Procedure",
                            "status" => "completed",
                            "code" => [
                                "coding" => [
                                    [
                                        "system" => "http://hl7.org/fhir/sid/icd-9-cm",
                                        "code" => "$data->kode",
                                        "display" => "$data->deskripsi_panjang"
                                    ]
                                ]
                            ],
                            "subject" => [
                                "reference" => "Patient/$idPasien"
                            ],
                            "encounter" => [
                                "reference" => "Encounter/$encounter"
                            ],
                            "performedDateTime" => "$formatWaktu"
                        ];

                        $access_token = SatuSehatController::getTokenSehat();
                        $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
                        try {
                            $response = $client->request('POST', "fhir-r4/v1/Procedure", [
                                'headers' => [
                                    'Authorization' => "Bearer {$access_token}"
                                ],
                                'json' => $json
                            ]);
                        } catch (ClientException $e) {
                            if ($e->hasResponse()) {
                                $response = $e->getResponse();
                                $test = json_decode($response->getBody());
                                if ($test && !empty($test->issue) && $test->issue[0]->code == 'duplicate') {
                                    try {
                                        $responseProsedure = $client->request('GET', 'fhir-r4/v1/Procedure?encounter=' . $encounter, [
                                            'headers' => [
                                                'Authorization' => "Bearer {$access_token}"
                                            ]
                                        ]);
                                    } catch (ClientException $e) {
                                        if ($e->hasResponse()) {
                                            $response = $e->getResponse();
                                            $test = json_decode($response->getBody());
                                            dd($test, 'error ambil procedure duplicate IGD');
                                        }
                                    }
                                    $dataResponseProcedure = json_decode($responseProsedure->getBody());

                                    foreach ($dataResponseProcedure->entry as $prosedure) {
                                        foreach ($prosedure->resource->code->coding as $coding) {
                                            if ($coding->code == $data->kode) {
                                                $update = new TindakanRanapSatuSehat();
                                                $update->response_ranap_satu_sehat_id = $dataEncounter->id;
                                                $update->procedure_id = $prosedure->resource->id;
                                                $update->save();
                                            }
                                        }
                                    }

                                    goto KirimNextProcedure;
                                } else if ($test && !empty($test->fault) && $test->fault->detail->errorcode == 'policies.ratelimit.QuotaViolation') {
                                    Session::flash('error', 'Gagal kirim tindakan pasien Ranap ' . $noRawat . '. Terjadi limit request ke server Satu Sehat. Silakan coba lagi nanti.');
                                    goto KirimNextProcedure;
                                } else {
                                    dd($test, 'error kirim procedure Ranap', $json);
                                    $message = $test->issue[0]->details->text;

                                    LogErrorSatuSehat::create([
                                        'subject' => 'Kirim status Tindakan Ranap',
                                        'keterangan' => "Pengiriman data tindakan pasien no rawat : $noRawat (" . $message . ")"
                                    ]);
                                }
                            }

                            $message = "Gagal kirim tindakan pasien IGD " . $noRawat;

                            LogErrorSatuSehat::create([
                                'subjek' => 'Tindakan IGD',
                                'keterangan' => $message . ' - ' . $noRawat
                            ]);
                        }

                        $dataResponse = json_decode($response->getBody());

                        if (!empty($dataResponse->id)) {
                            TindakanRanapSatuSehat::create([
                                'response_ranap_satu_sehat_id' => $dataEncounter->id,
                                'procedure_id' => $dataResponse->id
                            ]);
                        };

                        KirimNextProcedure:
                    }
                } else {
                    $message = "Gagal kirim tindakan pasien Ranap " . $noRawat . " karena data tidak lengkap (idPasien, formatWaktu, idPractition, diagnosis_awal)";

                    LogErrorSatuSehat::create([
                        'subject' => 'Tindakan Ranap',
                        'keterangan' => $message . ' - ' . $noRawat
                    ]);
                }
            }
        }
    }

    public static function sendResumeMedisRanap($no_rawat, $encounter)
    {
        $resume = ResponseRanapSatuSehat::where('noRawat', $no_rawat)->first();
        $idRS = ENV('IDRS');

        if ($resume != null) {
            $dataPasien = DB::connection('mysqlkhanza')->table('reg_periksa')
                ->join('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
                ->leftjoin('pemeriksaan_ranap', 'pemeriksaan_ranap.no_rawat', '=', 'reg_periksa.no_rawat')
                ->join('pegawai', 'pegawai.nik', '=', 'reg_periksa.kd_dokter')
                ->select(
                    'reg_periksa.no_rawat',
                    'reg_periksa.tgl_registrasi',
                    'reg_periksa.jam_reg',
                    'pasien.nm_pasien',
                    'pasien.no_ktp as ktp_pasien',
                    'pegawai.no_ktp as ktp_dokter',
                    'pegawai.nama as nama_dokter',
                    'pemeriksaan_ranap.tgl_perawatan',
                    'pemeriksaan_ranap.jam_rawat'
                )
                ->where('reg_periksa.no_rawat', $no_rawat)
                ->first();


            $idPasien = SatuSehatController::patientSehat($dataPasien->ktp_pasien);
            $idPractition = SatuSehatController::practitioner($dataPasien->ktp_dokter);
            $waktuRegistrasi = Carbon::createFromFormat(
                'Y-m-d H:i:s',
                "{$dataPasien->tgl_registrasi} {$dataPasien->jam_reg}",
                'Asia/Jakarta'
            )->setTimezone('UTC');

            $waktuPerawatan = Carbon::createFromFormat(
                'Y-m-d H:i:s',
                "{$dataPasien->tgl_perawatan} {$dataPasien->jam_rawat}",
                'Asia/Jakarta'
            )->setTimezone('UTC');

            // 🔒 validasi waktu
            if ($waktuPerawatan->lessThanOrEqualTo($waktuRegistrasi)) {
                $waktuPerawatan = $waktuRegistrasi->copy()->addMinutes(30);
            }

            // format untuk kirim ke API
            $formatWaktuMulai     = $waktuRegistrasi->toW3cString();
            $formatWaktuPerawatan = $waktuPerawatan->toW3cString();
            $formatDay            = $waktuPerawatan->format('Y-m-d');


            $jsonResumeMedis = [
                "resourceType" => "Composition",
                "identifier" => [
                    "system" => "http://sys-ids.kemkes.go.id/composition/$idRS",
                    "value" => "$no_rawat"
                ],
                "status" => "final",
                "category" => [
                    [
                        "coding" => [
                            [
                                "system" => "http://loinc.org",
                                "code" => "LP173421-1",
                                "display" => "Report"
                            ]
                        ]
                    ]
                ],
                "type" => [
                    "coding" => [
                        [
                            "system" => "http://loinc.org",
                            "code" => "88645-7",
                            "display" => "Outpatient hospital Discharge summary"
                        ]
                    ]
                ],
                "subject" => [
                    "reference" => "Patient/$idPasien"
                ],
                "date" => "$formatWaktuPerawatan",
                "title" => "Resume Medis Pasien Rawat Inap $dataPasien->nm_pasien pada tanggal $formatDay",
                "author" => [
                    [
                        "reference" => "Practitioner/$idPractition"
                    ]
                ],
                "custodian" => [
                    "reference" => "Organization/$idRS"
                ],
                "encounter" => [
                    "reference" => "Encounter/$encounter"
                ]
            ];

            $entryVital = [];

            if (!empty($resume->asesmen_nadi)) {
                $entryVital[] = [
                    "reference" => "Observation/$resume->asesmen_nadi"
                ];
            }

            if (!empty($resume->asesmen_pernapasan)) {
                $entryVital[] = [
                    "reference" => "Observation/$resume->asesmen_pernapasan"
                ];
            }

            if (!empty($resume->asesmen_sistol)) {
                $entryVital[] = [
                    "reference" => "Observation/$resume->asesmen_sistol"
                ];
            }

            if (!empty($resume->asesmen_diastol)) {
                $entryVital[] = [
                    "reference" => "Observation/$resume->asesmen_diastol"
                ];
            }

            if (!empty($resume->asesmen_suhu)) {
                $entryVital[] = [
                    "reference" => "Observation/$resume->asesmen_suhu"
                ];
            }

            $sessionVital =  [
                "title" => "Pemeriksaan Fisik",
                "code" => [
                    "coding" => [
                        [
                            "system" => "http://terminology.kemkes.go.id",
                            "code" => "TK000007",
                            "display" => "Pemeriksaan Fisik"
                        ]
                    ]
                ],
                "section" => [
                    [
                        "title" => "Tanda Vital",
                        "code" => [
                            "coding" => [
                                [
                                    "system" => "http://loinc.org",
                                    "code" => "8716-3",
                                    "display" => "Vital signs"
                                ]
                            ]
                        ],
                        "entry" => $entryVital
                    ]
                ]
            ];

            if (count($entryVital) > 0) {
                $jsonResumeMedis['section'][] = $sessionVital;
            }

            $pemeriksaanPenunjang = [
                "title" => "Pemeriksaan Penunjang",
                "code" => [
                    "coding" => [
                        [
                            "system" => "http://terminology.kemkes.go.id",
                            "code" => "TK000009",
                            "display" => "Hasil Pemeriksaan Penunjang"
                        ]
                    ]
                ]
            ];

            $dataLab = ResponseLabSatuSehat::where('noRawat', $no_rawat)->get();
            $entryLab = [];

            foreach ($dataLab as $lab) {
                if (!empty($lab->serviceRequest_id)) {
                    $entryLab[] = [
                        "reference" => "ServiceRequest/$lab->serviceRequest_id"
                    ];
                }
                if (!empty($lab->spesimen_id)) {
                    $entryLab[] = [
                        "reference" => "Specimen/$lab->spesimen_id"
                    ];
                }
                if (!empty($lab->responseObservation)) {
                    foreach ($lab->responseObservation as $observation) {
                        $entryLab[] = [
                            "reference" => "Observation/$observation->observation_id"
                        ];
                    }
                }
                if (!empty($lab->report_id)) {
                    $entryLab[] = [
                        "reference" => "DiagnosticReport/$lab->report_id"
                    ];
                }
            }

            if (count($entryLab) > 0) {
                $jsonLab = [
                    "title" => "Hasil Pemeriksaan Laboratorium",
                    "code" => [
                        "coding" => [
                            [
                                "system" => "http://loinc.org",
                                "code" => "11502-2",
                                "display" => "Laboratory report"
                            ]
                        ]
                    ],
                    "entry" => $entryLab
                ];
                $pemeriksaanPenunjang['section'][] = $jsonLab;
            }

            $dataRad = ResponseRadiologiSatuSehat::where('noRawat', $no_rawat)->get();
            $entryRad = [];

            foreach ($dataRad as $rad) {
                if (!empty($rad->serviceRequest_id)) {
                    $entryRad[] = [
                        "reference" => "ServiceRequest/$rad->serviceRequest_id"
                    ];
                }
                if (!empty($rad->imagingStudy_id)) {
                    $entryRad[] = [
                        "reference" => "ImagingStudy/$rad->imagingStudy_id"
                    ];
                }
                if (!empty($rad->observation_id)) {
                    $entryRad[] = [
                        "reference" => "Observation/$rad->observation_id"
                    ];
                }
                if (!empty($rad->report_id)) {
                    $entryRad[] = [
                        "reference" => "DiagnosticReport/$rad->report_id"
                    ];
                }
            }

            if (count($entryRad) > 0) {
                $jsonRad = [
                    "title" => "Hasil Pemeriksaan Radiologi",
                    "code" => [
                        "coding" => [
                            [
                                "system" => "http://loinc.org",
                                "code" => "11502-2",
                                "display" => "Radiology report"
                            ]
                        ]
                    ],
                    "entry" => $entryRad
                ];
                $pemeriksaanPenunjang['section'][] = $jsonRad;
            }

            if (count($entryLab) > 0 || count($entryRad) > 0) {
                $jsonResumeMedis['section'][] = $pemeriksaanPenunjang;
            }

            $entryDiagnosa = [];
            if (!empty($resume->diagnosis_primer)) {
                $entryDiagnosa[] = [
                    "reference" => "Condition/$resume->diagnosis_primer"
                ];
            }

            if (!empty($resume->diagnosis_sekunder)) {
                $entryDiagnosa[] = [
                    "reference" => "Condition/$resume->diagnosis_sekunder"
                ];
            }

            $jsonDiagnosa = [
                "title" => "Diagnosis",
                "code" => [
                    "coding" => [
                        [
                            "system" => "http://terminology.kemkes.go.id",
                            "code" => "TK000004",
                            "display" => "Diagnosis"
                        ]
                    ]
                ],
                "section" => [
                    [
                        "title" => "Diagnosis Akhir",
                        "code" => [
                            "coding" => [
                                [
                                    "system" => "http://loinc.org",
                                    "code" => "78375-3",
                                    "display" => "Discharge diagnosis Narrative"
                                ]
                            ]
                        ],
                        "entry" => $entryDiagnosa
                    ]
                ]
            ];

            if (!empty($resume->diagnosis_primer) || !empty($resume->diagnosis_sekunder)) {
                $jsonResumeMedis['section'][] = $jsonDiagnosa;
            }

            // if (!empty($resume->procedure_id)) {
            //     $jsonProsedur = [
            //         "title" => "Tindakan/Prosedur Medis",
            //         "code" => [
            //             "coding" => [
            //                 [
            //                     "system" => "http://terminology.kemkes.go.id",
            //                     "code" => "TK000005",
            //                     "display" => "Tindakan/Prosedur Medis"
            //                 ]
            //             ]
            //         ],
            //         "entry" => [
            //             [
            //                 "reference" => "Procedure/$resume->procedure_id"
            //             ]
            //         ]
            //     ];

            //     $jsonResumeMedis['section'][] = $jsonProsedur;
            // }

            $dataObat = ResponseMedicationSatuSehat::where('noRawat', $no_rawat)->get();
            $entryObat = [];
            foreach ($dataObat as $obat) {
                if (!empty($obat->medicationRequest)) {
                    $entryObat[] = [
                        "reference" => "MedicationRequest/$obat->medicationRequest"
                    ];
                }
                if (!empty($obat->medicationDispence)) {
                    $entryObat[] = [
                        "reference" => "MedicationDispense/$obat->medicationDispence"
                    ];
                }
            }

            $jsonFarmasi = [
                "title" => "Farmasi",
                "code" => [
                    "coding" => [
                        [
                            "system" => "http://terminology.kemkes.go.id",
                            "code" => "TK000013",
                            "display" => "Obat"
                        ]
                    ]
                ],
                "section" => [
                    [
                        "title" => "Obat Saat Kunjungan",
                        "code" => [
                            "coding" => [
                                [
                                    "system" => "http://loinc.org",
                                    "code" => "42346-7",
                                    "display" => "Medications on admission (narrative)"
                                ]
                            ]
                        ],
                        "entry" => $entryObat
                    ]
                ]
            ];

            if (count($entryObat) > 0) {
                $jsonResumeMedis['section'][] = $jsonFarmasi;
            }

            $access_token = SatuSehatController::getTokenSehat();
            $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
            // dd($jsonResumeMedis, 'jsonResumeMedis');
            try {
                $response = $client->request('POST', 'fhir-r4/v1/Composition', [
                    'headers' => [
                        'Authorization' => "Bearer {$access_token}"
                    ],
                    'json' => $jsonResumeMedis
                ]);
            } catch (BadResponseException $e) {
                if ($e->hasResponse()) {
                    $response = $e->getResponse();
                    $body = (string) $response->getBody();
                    $test = json_decode($body);
                    // dd($test, 'error kirim resume medis', $jsonResumeMedis);
                    // $pesan = $test->issue[0]->details->text ?? 'error lain';
                    if (!empty($test) && isset($test->issue) && is_array($test->issue)) {
                        foreach ($test->issue as $issue) {
                            if ($issue->code == 'duplicate') {
                                $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
                                try {
                                    $response = $client->request('GET', 'fhir-r4/v1/Composition?encounter=' . $encounter, [
                                        'headers' => [
                                            'Authorization' => "Bearer {$access_token}"
                                        ]
                                    ]);
                                } catch (BadResponseException $e) {
                                    if ($e->hasResponse()) {
                                        $response = $e->getResponse();
                                        $body = (string) $response->getBody();
                                        $test = json_decode($body);
                                        // dd($test, 'error ambil resume medis duplicate');
                                        if ($test && !empty($test->issue) && $test->issue[0]) {
                                            $message = $test->issue[0]->details->text;
                                        } else if ($test && !empty($test->fault) && $test->fault->detail->errorcode == 'policies.ratelimit.QuotaViolation') {
                                            Session::flash('error', 'Gagal kirim tindakan pasien Ranap ' . $dataPasien->no_rawat . '. Terjadi limit request ke server Satu Sehat. Silakan coba lagi nanti.');
                                            return redirect()->back();
                                        } else {
                                            $message = 'error other';
                                        }

                                        LogErrorSatuSehat::create([
                                            'subject' => 'Resume Medis Duplicate',
                                            'keterangan' => "Pengiriman data Resume Medis pasien no rawat : $no_rawat (" . $message . ")"
                                        ]);

                                        return;
                                    }
                                }

                                $bodyResponse = json_decode($response->getBody());

                                if ($bodyResponse && !empty($bodyResponse->entry) && is_array($bodyResponse->entry) && count($bodyResponse->entry) > 0) {
                                    foreach ($bodyResponse->entry as $entry) {
                                        if (isset($entry->resource) && isset($entry->resource->id)) {
                                            // dd($entry, 'entry duplicate', $entry->resource->id);

                                            $simpan = ResumeMedisSatuSehat::updateOrCreate([
                                                'encounter_id' => $encounter,
                                            ], [
                                                'no_rawat' => $no_rawat,
                                                'jenis_rawat' => 'ranap',
                                                'composition_id' => $entry->resource->id
                                            ]);
                                        }
                                    }
                                    // dd($test, 'error kirim resume medis duplicate', $jsonResumeMedis);
                                    return;
                                }
                            } else {
                                dd($test, 'error kirim resume medis', $jsonResumeMedis);
                            }
                        }
                    } else {
                        $pesan = 'pola baru error';
                    }
                    // dd($test, 'error kirim resume medis', $jsonResumeMedis);

                    $error = new LogErrorSatuSehat();
                    $error->subject = 'Resume Medis';
                    $error->keterangan = $dataPasien->no_rawat . ' error kirim';
                    $error->save();
                }
            }

            if (!empty($response)) {
                $bodyResponse = json_decode($response->getBody());
                // dd($bodyResponse, 'bodyResponse');
                if ($bodyResponse && !empty($bodyResponse->id)) {
                    $simpan = new ResumeMedisSatuSehat();
                    $simpan->no_rawat = $no_rawat;
                    $simpan->jenis_rawat = 'ranap';
                    $simpan->encounter_id = $encounter;
                    $simpan->composition_id = $bodyResponse->id;
                    $simpan->save();
                }

                return;
            }
        }
    }
}
