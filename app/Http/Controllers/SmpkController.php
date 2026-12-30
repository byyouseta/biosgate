<?php

namespace App\Http\Controllers;

use App\ResponseIgdSatuSehat;
use App\ResponseRanapSatuSehat;
use App\ResponseSatuSehat;
use App\SmpkSatuSehatCase;
use App\SmpkSatuSehatComposition;
use App\SmpkSatuSehatObservation;
use Carbon\Carbon;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use RuntimeException;
use Throwable;

class SmpkController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        session()->put('ibu', 'Satu Sehat');
        session()->put('anak', 'SMPK');
        session()->forget('cucu');

        $semuaTanggal = request()->has('all');

        $query = DB::connection('mysqlkhanzadummy')
            ->table('resume_smpk')
            ->join('reg_periksa', 'reg_periksa.no_rawat', '=', 'resume_smpk.no_rawat')
            ->join('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
            ->join('pegawai', 'pegawai.nik', '=', 'resume_smpk.kd_dokter')
            ->join('poliklinik', 'poliklinik.kd_poli', '=', 'reg_periksa.kd_poli')
            ->select(
                'reg_periksa.no_rkm_medis',
                'reg_periksa.no_rawat',
                'reg_periksa.tgl_registrasi',
                'reg_periksa.jam_reg',
                'reg_periksa.status_lanjut',
                'reg_periksa.stts',
                'reg_periksa.kd_poli',
                'reg_periksa.kd_pj',
                'resume_smpk.*',
                'pasien.nm_pasien',
                'pasien.no_ktp as ktp_pasien',
                'pasien.tgl_lahir',
                'pasien.jk',
                'pegawai.no_ktp as ktp_dokter',
                'pegawai.nama as nama_dokter',
                'poliklinik.nm_poli'
            );

        if (!$semuaTanggal) {
            $periode = new Carbon($request->get('date'));
            // $tanggal = request('date', $periode);
            $query->whereDate('reg_periksa.tgl_registrasi', $periode);
        }

        $data = $query->get();

        $ktpList = $data->pluck('ktp_pasien')->unique();
        $idSehatMap = \App\PasienSehat::whereIn('nik', $ktpList)->pluck('satu_sehat_id', 'nik');

        $noRawatList = $data->pluck('no_rawat')->unique();

        // Rawat jalan
        $encountersRalan = \App\ResponseSatuSehat::whereIn('noRawat', $noRawatList)
            ->whereNotNull('encounter_id')
            ->get()
            ->keyBy('noRawat');

        // IGD
        $encountersIgd = \App\ResponseIgdSatuSehat::whereIn('noRawat', $noRawatList)
            ->whereNotNull('encounter_id')
            ->get()
            ->keyBy('noRawat');

        // Rawat inap
        $encountersRanap = \App\ResponseRanapSatuSehat::whereIn('noRawat', $noRawatList)
            ->whereNotNull('encounter_id')
            ->get()
            ->keyBy('noRawat');

        foreach ($data as $list) {
            $list->idSehat = $idSehatMap[$list->ktp_pasien] ?? null;
            if ($list->status_lanjut == 'Ralan') {
                if ($list->nm_poli == 'IGD') {
                    $list->encounter_id = $encountersIgd->get($list->no_rawat);
                } else {
                    $list->encounter_id = $encountersRalan->get($list->no_rawat);
                }
            } else {
                $list->encounter_id = $encountersRanap->get($list->no_rawat);
            }
        }

        return view('satu_sehat.smpk', compact('data'));
    }

    public function detail($id)
    {
        session()->put('ibu', 'Satu Sehat');
        session()->put('anak', 'SMPK');
        session()->put('cucu', 'Detail SMPK');

        $no_rawat = Crypt::decrypt($id);
        $data = DB::connection('mysqlkhanzadummy')
            ->table('resume_smpk')
            ->join('reg_periksa', 'reg_periksa.no_rawat', '=', 'resume_smpk.no_rawat')
            ->join('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
            ->join('pegawai', 'pegawai.nik', '=', 'resume_smpk.kd_dokter')
            ->join('poliklinik', 'poliklinik.kd_poli', '=', 'reg_periksa.kd_poli')
            ->select(
                'reg_periksa.no_rkm_medis',
                'reg_periksa.no_rawat',
                'reg_periksa.tgl_registrasi',
                'reg_periksa.jam_reg',
                'reg_periksa.status_lanjut',
                'reg_periksa.stts',
                'reg_periksa.kd_poli',
                'reg_periksa.kd_pj',
                'resume_smpk.*',
                'pasien.nm_pasien',
                'pasien.no_ktp as ktp_pasien',
                'pasien.tgl_lahir',
                'pasien.jk',
                'pegawai.no_ktp as ktp_dokter',
                'pegawai.nama as nama_dokter',
                'poliklinik.nm_poli'
            )
            ->where('resume_smpk.no_rawat', $no_rawat)
            ->first();

        $dataLaporan = SmpkSatuSehatCase::where('no_rawat', $data->no_rawat)->first();

        $observations = $dataLaporan
            ? $dataLaporan->smpkObservation->keyBy('variable_key')
            : collect();

        $composition = isset($dataLaporan->smpkComposition) ? $dataLaporan->smpkComposition : null;

        // dd($composition);

        return view('satu_sehat.smpk_detail', compact('data', 'dataLaporan', 'observations', 'composition'));
    }

    public function sendEncounter($id)
    {
        $no_rawat = Crypt::decrypt($id);
        $dataPengunjung = DB::connection('mysqlkhanzadummy')
            ->table('resume_smpk')
            ->join('reg_periksa', 'reg_periksa.no_rawat', '=', 'resume_smpk.no_rawat')
            ->join('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
            ->join('pegawai', 'pegawai.nik', '=', 'resume_smpk.kd_dokter')
            ->join('poliklinik', 'poliklinik.kd_poli', '=', 'reg_periksa.kd_poli')
            ->select(
                'reg_periksa.no_rkm_medis',
                'reg_periksa.no_rawat',
                'reg_periksa.tgl_registrasi',
                'reg_periksa.jam_reg',
                'reg_periksa.status_lanjut',
                'reg_periksa.stts',
                'reg_periksa.kd_poli',
                'reg_periksa.kd_pj',
                'resume_smpk.*',
                'pasien.nm_pasien',
                'pasien.no_ktp as ktp_pasien',
                'pasien.tgl_lahir',
                'pasien.jk',
                'pegawai.no_ktp as ktp_dokter',
                'pegawai.nama as nama_dokter',
                'poliklinik.nm_poli'
            )
            ->where('resume_smpk.no_rawat', $no_rawat)
            ->first();

        $idRS = env('IDRS');
        $idPasien = 'P00805884304';
        // $idDokter = SatuSehatController::practitioner($dataPengunjung->ktp_dokter);

        if ($dataPengunjung->status_lanjut == 'Ralan') {
            if ($dataPengunjung->nm_poli == 'IGD') {
                $classCode = 'EMER';
                $classDisplay = 'emergency';
                $idDokter = '10002074224';
                $namaDokter = 'dr. Olivia Kirana, Sp.OG';
                $idLokasi = '1841a818-632c-4037-8a7e-fc73f38e2466';
                $namaLokasi = 'Gedung IGD RSUP Surakarta';
            } else {
                $classCode = 'AMB';
                $classDisplay = 'ambulatory';
                $idDokter = '10002074224';
                $namaDokter = 'dr. Olivia Kirana, Sp.OG';
                $idLokasi = '1841a818-632c-4037-8a7e-fc73f38e2466';
                $namaLokasi = 'Gedung IGD RSUP Surakarta';
            }
        } else {
            $classCode = 'IMP';
            $classDisplay = 'inpatient encounter';
            $idDokter = '10002074224';
            $namaDokter = 'dr. Olivia Kirana, Sp.OG';
            $idLokasi = 'ff2db567-7236-4398-a5f8-06f123a151f0'; //Bangsal ranap kelas 1
            $namaLokasi = 'Bangsal Rawat Inap Kelas 1 ';
        }

        // dd($idPasien, $idDokter, $idLokasi);

        if (!empty($idPasien) && !empty($idDokter) && !empty($idLokasi)) {
            $waktuMulai = Carbon::createFromFormat(
                'Y-m-d H:i:s',
                $dataPengunjung->tgl_registrasi . ' ' . $dataPengunjung->jam_reg,
                'Asia/Jakarta' // timezone ASAL
            );

            $formatMulai = $waktuMulai->setTimezone('UTC')->toW3cString();

            $dataEncounter = [
                "resourceType" => "Encounter",
                "identifier" => [
                    [
                        "system" => "http://sys-ids.kemkes.go.id/encounter/$idRS",
                        "value" => "$dataPengunjung->no_rawat"
                    ]
                ],
                "status" => "arrived",
                "class" => [
                    "system" => "http://terminology.hl7.org/CodeSystem/v3-ActCode",
                    "code" => $classCode,
                    "display" => $classDisplay,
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
                            "reference" => "Practitioner/$idDokter",
                            "display" => "$namaDokter"
                        ]
                    ]
                ],
                "period" => [
                    "start" => "$formatMulai"
                ],
                "location" => [
                    [
                        "location" => [
                            "reference" => "Location/$idLokasi",
                            "display" => "$namaLokasi"
                        ],
                        "period" => [
                            "start" => "$formatMulai"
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
                                                    "system" => "http://terminology.kemkes.go.id/CodeSystem/locationServiceClass-Outpatient",
                                                    "code" => "reguler",
                                                    "display" => "Kelas Reguler"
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
                        "status" => "arrived",
                        "period" => [
                            "start" => "$formatMulai"
                        ]
                    ]
                ],
                "serviceProvider" => [
                    "reference" => "Organization/$idRS"
                ]
            ];

            $simpanData = SmpkSatuSehatCase::firstOrNew([
                'no_rawat' => $dataPengunjung->no_rawat,
            ]);

            $simpanData->no_rkm_medis = $dataPengunjung->no_rkm_medis;
            $simpanData->patient_id = $idPasien;
            $simpanData->deceased_at = $dataPengunjung->p9_tgl_meninggal;
            $simpanData->death_location = $dataPengunjung->p9_tempat_meninggal;
            $simpanData->attempts = $simpanData->attempts + 1;
            $simpanData->status = 'pending';
            $simpanData->save();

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

                $responseData = json_decode($response->getBody());

                if (!empty($responseData->id)) {
                    //Isi
                    $simpanData->encounter_id = $responseData->id;
                    $simpanData->status = 'sent';
                    $simpanData->save();

                    if ($simpanData) {
                        Session::flash('sukses', 'Data berhasil disimpan');
                    }
                }
            } catch (RequestException $e) {
                // Handle request exception
                $pesan = json_decode($e->getResponse()->getBody());
                if (!empty($pesan->issue) && ($pesan->issue[0]->code == 'duplicate')) {
                    dd($pesan, 'kirim encounter duplicate');
                }

                dd($pesan);

                return redirect()->back();
            }

            return redirect()->back();
        } else {
            Session::flash('error', 'Cek kembali data');

            return redirect()->back();
        }
    }

    public function sendObservation($id, $key)
    {
        $no_rawat = Crypt::decrypt($id);
        // dd($no_rawat,$key);
        $data = DB::connection('mysqlkhanzadummy')
            ->table('resume_smpk')
            ->join('reg_periksa', 'reg_periksa.no_rawat', '=', 'resume_smpk.no_rawat')
            ->join('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
            ->join('pegawai', 'pegawai.nik', '=', 'resume_smpk.kd_dokter')
            ->join('poliklinik', 'poliklinik.kd_poli', '=', 'reg_periksa.kd_poli')
            ->select(
                'reg_periksa.no_rkm_medis',
                'reg_periksa.no_rawat',
                'reg_periksa.tgl_registrasi',
                'reg_periksa.jam_reg',
                'reg_periksa.status_lanjut',
                'reg_periksa.stts',
                'reg_periksa.kd_poli',
                'reg_periksa.kd_pj',
                'resume_smpk.*',
                'pasien.nm_pasien',
                'pasien.no_ktp as ktp_pasien',
                'pasien.tgl_lahir',
                'pasien.jk',
                'pegawai.no_ktp as ktp_dokter',
                'pegawai.nama as nama_dokter',
                'poliklinik.nm_poli'
            )
            ->where('resume_smpk.no_rawat', $no_rawat)
            ->first();

        $idRS = env('IDRS');
        $idPasien = 'P00805884304';

        $encounter = SmpkSatuSehatCase::where('no_rawat', $data->no_rawat)
            ->whereNotNull('encounter_id')
            ->first();

        if (!$encounter) {
            Session::flash('error', 'Encounter belum terkirim');

            return redirect()->back();
        }

        if ($data->status_lanjut == 'Ralan') {
            if ($data->nm_poli == 'IGD') {
                $idDokter = '10002074224';
                $namaDokter = 'dr. Olivia Kirana, Sp.OG';
                $idLokasi = '1841a818-632c-4037-8a7e-fc73f38e2466';
                $namaLokasi = 'Gedung IGD RSUP Surakarta';
            } else {
                $idDokter = '10002074224';
                $namaDokter = 'dr. Olivia Kirana, Sp.OG';
                $idLokasi = '1841a818-632c-4037-8a7e-fc73f38e2466';
                $namaLokasi = 'Gedung IGD RSUP Surakarta';
            }
        } else {
            $idDokter = '10002074224';
            $namaDokter = 'dr. Olivia Kirana, Sp.OG';
            $idLokasi = 'ff2db567-7236-4398-a5f8-06f123a151f0'; //Bangsal ranap kelas 1
            $namaLokasi = 'Bangsal Rawat Inap Kelas 1 ';
        }

        $waktuLaporan = Carbon::createFromFormat(
            'Y-m-d H:i:s',
            $data->p1_tgl_isi . ' ' . $data->p1_jam,
            'Asia/Jakarta' // timezone ASAL
        );

        $formatWaktuLaporan = $waktuLaporan
            ->setTimezone('UTC')
            ->toW3cString();

        switch ($key) {
            case 'age_at_death':
                $payload = $this->buildAgeAtDeath(
                    $data,
                    $data->p8_usia_meninggal,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;

            case 'date_of_death':
                $waktuKematian = Carbon::createFromFormat(
                    'Y-m-d H:i:s',
                    $data->p9_tgl_meninggal . ' ' . $data->p9_jam,
                    'Asia/Jakarta' // timezone ASAL
                );

                $formatWaktuKematian = $waktuKematian->setTimezone('UTC')->toW3cString();
                $payload = $this->buildDateOfDeath(
                    $data,
                    $formatWaktuKematian,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'manner_of_death':

                $mannerOfDeath = [];
                if ($data->p12_chk_sakit == 'true') {
                    $mannerOfDeath = [
                        'system' => 'http://snomed.info/sct',
                        'code' => '39104002',
                        'display' => 'Illness',
                    ];
                } elseif ($data->p12_chk_kekerasan == 'true') {
                    $mannerOfDeath = [
                        'system' => 'http://snomed.info/sct',
                        'code' => '417928002',
                        'display' => 'Abuse',
                    ];
                } elseif ($data->p12_chk_tdd == 'true') {
                    $mannerOfDeath = [
                        'system' => 'http://loinc.org',
                        'code' => 'LA11137-9',
                        'display' => 'Unable to Determine',
                    ];
                } elseif ($data->p12_chk_kecelakaan == 'true') {
                    $mannerOfDeath = [
                        'system' => 'http://loinc.org',
                        'code' => 'LA18034-1',
                        'display' => 'Accident',
                    ];
                } elseif ($data->p12_chk_keputusanhukum == 'true') {
                    $mannerOfDeath = [
                        'system' => 'http://snomed.info/sct',
                        'code' => '219290002',
                        'display' => 'Legal Execution',
                    ];
                } elseif ($data->p12_chk_investigasi == 'true') {
                    $mannerOfDeath = [
                        'system' => 'http://terminology.kemkes.go.id',
                        'code' => 'TK000252',
                        'display' => 'Investigasi Masih Berjalan',
                    ];
                } elseif ($data->p12_chk_bundir == 'true') {
                    $mannerOfDeath = [
                        'system' => 'http://loinc.org',
                        'code' => 'LA18036-6',
                        'display' => 'Suicide',
                    ];
                } elseif ($data->p12_chk_perang == 'true') {
                    $mannerOfDeath = [
                        'system' => 'http://snomed.info/sct',
                        'code' => '15863006',
                        'display' => 'Conflict',
                    ];
                } elseif ($data->p12_chk_tdk_diketahui == 'true') {
                    $mannerOfDeath = [
                        'system' => 'http://snomed.info/sct',
                        'code' => '87309006',
                        'display' => 'Death of Unknown Cause',
                    ];
                } elseif ($data->p12_chk_lainnya == 'true') {
                    $mannerOfDeath = [
                        'system' => '',
                        'code' => '',
                        'display' => '',
                    ];
                }

                $payload = $this->buildMannerOfDeath(
                    $data,
                    $mannerOfDeath,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'death_on_arrival':
                $deathOnArrival = [];
                if ($data->p9_chk_doa_ya == 'true') {
                    $deathOnArrival = true;
                } elseif ($data->p9_chk_doa_tdk == 'true') {
                    $deathOnArrival = false;
                }

                $payload = $this->buildDeathOnArrival(
                    $data,
                    $deathOnArrival,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'external_cause_date':

                $waktuEksternal = Carbon::createFromFormat(
                    'Y-m-d H:i:s',
                    $data->p13_tgl_kejadian . ' ' . $data->p1_jam,
                    'Asia/Jakarta' // timezone ASAL
                );

                $formatWaktuEksternal = $waktuEksternal
                    ->setTimezone('UTC')
                    ->toW3cString();

                $payload = $this->buildExternalCauseDate(
                    $data,
                    $formatWaktuEksternal,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'external_cause_description':
                $payload = $this->buildExternalCauseDescription(
                    $data,
                    $data->p13_jenis_racun,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'external_cause_location':
                $ExternalCauseLocation = [];
                if ($data->p13_rumah == 'true') {
                    $ExternalCauseLocation = [
                        "system" => "http://snomed.info/sct",
                        "code" => "264362003",
                        "display" => "Home"
                    ];
                } elseif ($data->p13_area_olahraga == 'true') {
                    $ExternalCauseLocation = [
                        "system" => "http://snomed.info/sct",
                        "code" => "257703003",
                        "display" => "Sports center"
                    ];
                } elseif ($data->p13_area_industri == 'true') {
                    $ExternalCauseLocation = [
                        "system" => "http://snomed.info/sct",
                        "code" => "272505000",
                        "display" => "Industrial site"
                    ];
                } elseif ($data->p13_asrama == 'true') {
                    $ExternalCauseLocation = [
                        "system" => "http://snomed.info/sct",
                        "code" => "257573002",
                        "display" => "Boarding house"
                    ];
                } elseif ($data->p13_sekolah == 'true') {
                    $ExternalCauseLocation = [
                        "system" => "http://snomed.info/sct",
                        "code" => "257698009",
                        "display" => "School"
                    ];
                } elseif ($data->p13_pertanian == 'true') {
                    $ExternalCauseLocation = [
                        "system" => "http://snomed.info/sct",
                        "code" => "272504001",
                        "display" => "Agricultural site"
                    ];
                } elseif ($data->p13_jalanraya == 'true') {
                    $ExternalCauseLocation = [
                        "system" => "http://snomed.info/sct",
                        "code" => "272510001",
                        "display" => "Highway"
                    ];
                } elseif ($data->p13_areaperdagangan == 'true') {
                    $ExternalCauseLocation = [
                        "system" => "http://snomed.info/sct",
                        "code" => "284438004",
                        "display" => "Trade and service environment"
                    ];
                } elseif ($data->p13_tempatlainnya == 'true') {
                    $ExternalCauseLocation = [
                        "system" => "http://snomed.info/sct",
                        "code" => "74964007",
                        "display" => "Other"
                    ];
                }

                $payload = $this->buildExternalCauseLocation(
                    $data,
                    $ExternalCauseLocation,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'multiple_pregnancy':
                $multiplePregnancy = [];
                if ($data->p14_chk_kembar_ya == 'true') {
                    $multiplePregnancy = [
                        "system" => "http://snomed.info/sct",
                        "code" => "373066001",
                        "display" => "Yes"
                    ];
                } elseif ($data->p14_chk_kembar_tdk == 'true') {
                    $multiplePregnancy = [
                        "system" => "http://snomed.info/sct",
                        "code" => "373067005",
                        "display" => "No"
                    ];
                } elseif ($data->p14_chk_kembar_tdd == 'true') {
                    $multiplePregnancy = [
                        "system" => "http://snomed.info/sct",
                        "code" => "261665006",
                        "display" => "Unknown"
                    ];
                }

                $payload = $this->buildMultiplePregnancy(
                    $data,
                    $multiplePregnancy,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'stillbirth':
                $stillbirth = [];
                if ($data->p14_chk_lahirmati_ya == 'true') {
                    $stillbirth = [
                        "system" => "http://snomed.info/sct",
                        "code" => "373066001",
                        "display" => "Yes"
                    ];
                } elseif ($data->p14_chk_lahirmati_tdk == 'true') {
                    $stillbirth = [
                        "system" => "http://snomed.info/sct",
                        "code" => "373067005",
                        "display" => "No"
                    ];
                } elseif ($data->p14_chk_lahirmati_tdd == 'true') {
                    $stillbirth = [
                        "system" => "http://snomed.info/sct",
                        "code" => "261665006",
                        "display" => "Unknown"
                    ];
                }

                $payload = $this->buildStillBirth(
                    $data,
                    $stillbirth,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'survival_duration_under_24h':
                $jam = (int) $data->p14_jam_bertahan;
                $menit = (int) $data->p14_menit_bertahan;

                $waktu = $jam + ($menit / 60);

                $payload = $this->buildSurvivalDuration(
                    $data,
                    $waktu,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'birth_time':
                $payload = $this->buildBirthTime(
                    $data,
                    $data->p14_jam_lahir,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'gestational_age':
                $payload = $this->buildGestationalAge(
                    $data,
                    $data->p14_usia_lahir,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'maternal_age':
                $payload = $this->buildMaternalAge(
                    $data,
                    $data->p14_usia_ibu,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;

            case 'maternal_condition_affecting_fetus':

                $conditions = [
                    1 => [
                        'code' => 'M1',
                        'display' => 'Complications of placenta, cord and membranes',
                    ],
                    2 => [
                        'code' => 'M2',
                        'display' => 'Maternal complications of pregnancy',
                    ],
                    3 => [
                        'code' => 'M3',
                        'display' => 'Other complications of labour and delivery',
                    ],
                    4 => [
                        'code' => 'M4',
                        'display' => 'Maternal medical and surgical conditions',
                    ],
                    5 => [
                        'code' => 'M5',
                        'display' => 'No maternal condition identified',
                    ],
                    6 => [
                        'code' => 'M6',
                        'display' => 'Other',
                    ],
                ];

                for ($i = 1; $i <= 6; $i++) {
                    $field = 'p14_chk_m' . $i;

                    // Sesuaikan dengan nilai checkbox aktual dari database.
                    if (($data->$field ?? null) != 'true') {
                        continue;
                    }

                    $condition = $conditions[$i];
                    $code = $condition['code'];

                    if ($i === 6) {
                        $keterangan = trim((string) ($data->p14_m6_ket ?? ''));

                        $valueData = [
                            'valueString' => $keterangan,
                        ];
                    } else {
                        $valueData = [
                            'valueCodeableConcept' => [
                                'coding' => [[
                                    'system' => 'http://terminology.kemkes.go.id/CodeSystem/icd-10-pm',
                                    'code' => $code,
                                    'display' => $condition['display'],
                                ]],
                            ],
                        ];
                    }

                    $payload = $this->buildMaternalConditionAffectingFetus(
                        $data,
                        $valueData,
                        $idPasien,
                        $idDokter,
                        $encounter->encounter_id,
                        $formatWaktuLaporan
                    );

                    $payload = array_merge($payload, $valueData);

                    // Ambil record sebelum request agar kegagalan pengiriman
                    // tetap bisa dicatat.
                    $simpanMaternalAffecting =
                        SmpkSatuSehatObservation::firstOrNew([
                            'smpk_case_id' => $encounter->id,
                            'variable_key' => $key,
                            'item_key' => $code,
                        ]);

                    $simpanMaternalAffecting->variable_name = $key;
                    $simpanMaternalAffecting->attempts =
                        ($simpanMaternalAffecting->attempts ?? 0) + 1;
                    $simpanMaternalAffecting->request_payload =
                        json_encode($payload);

                    try {
                        $result = $this->sendToSatuSehat(
                            $payload,
                            $encounter->encounter_id
                        );

                        if (
                            is_object($result) &&
                            !empty($result->id) &&
                            ($result->resourceType ?? null) === 'Observation'
                        ) {
                            $simpanMaternalAffecting->observation_id = $result->id;
                            $simpanMaternalAffecting->response_payload =
                                json_encode($result);
                            $simpanMaternalAffecting->status = 'sent';
                            $simpanMaternalAffecting->last_error = null;
                        } else {
                            $simpanMaternalAffecting->status = 'failed';
                            $simpanMaternalAffecting->response_payload =
                                json_encode($result);

                            $simpanMaternalAffecting->last_error =
                                'Respons SATUSEHAT tidak berisi Observation ID yang valid.';
                        }
                    } catch (\Throwable $e) {
                        $simpanMaternalAffecting->status = 'failed';
                        $simpanMaternalAffecting->last_error = $e->getMessage();
                    }

                    $simpanMaternalAffecting->save();
                }

                return redirect()->back();

                // Tidak perlu break karena return sudah mengakhiri method.
                // break;
            case 'pregnancy_history_last_year':
                $pregnancyHistory = [];
                if ($data->p15_chk_pernah_hamil_ya == 'true') {
                    $pregnancyHistory = [
                        "system" => "http://snomed.info/sct",
                        "code" => "373066001",
                        "display" => "Yes"
                    ];
                } elseif ($data->p15_chk_pernah_hamil_tdk == 'true') {
                    $pregnancyHistory = [
                        "system" => "http://snomed.info/sct",
                        "code" => "373067005",
                        "display" => "No"
                    ];
                } elseif ($data->p15_chk_pernah_hamil_tdd == 'true') {
                    $pregnancyHistory = [
                        "system" => "http://snomed.info/sct",
                        "code" => "261665006",
                        "display" => "Unknown"
                    ];
                }

                $payload = $this->buildPregnancyHistoryLastYear(
                    $data,
                    $pregnancyHistory,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'condition_at_death':
                $conditionAtDeath = [];
                if ($data->p15_chk_meninggal_hamil == 'true') {
                    $conditionAtDeath = [
                        "system" => "http://snomed.info/sct",
                        "code" => "77386006",
                        "display" => "Pregnancy"
                    ];
                } elseif ($data->p15_chk_meninggal_42hari == 'true') {
                    $conditionAtDeath = [
                        "system" => "http://snomed.info/sct",
                        "code" => "255410009",
                        "display" => "Maternal postpartum"
                    ];
                } elseif ($data->p15_chk_meninggal_43hari == 'true') {
                    $conditionAtDeath = [
                        "system" => "http://terminology.kemkes.go.id",
                        "code" => "TK000265",
                        "display" => "43 hari - 1 tahun sebelum kematian"
                    ];
                } elseif ($data->p15_chk_meninggal_tdd == 'true') {
                    $conditionAtDeath = [
                        "system" => "http://snomed.info/sct",
                        "code" => "261665006",
                        "display" => "Unknown"
                    ];
                }

                $payload = $this->buildConditionAtDeath(
                    $data,
                    $conditionAtDeath,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'pregnancy_contributed_to_death':
                $pregnancyContributed = [];
                if ($data->p15_chk_kontribusi_ya == 'true') {
                    $pregnancyContributed = [
                        "system" => "http://snomed.info/sct",
                        "code" => "373066001",
                        "display" => "Yes"
                    ];
                } elseif ($data->p15_chk_kontribusi_tdk == 'true') {
                    $pregnancyContributed = [
                        "system" => "http://snomed.info/sct",
                        "code" => "373067005",
                        "display" => "No"
                    ];
                } elseif ($data->p15_chk_kontribusi_tdd == 'true') {
                    $pregnancyContributed = [
                        "system" => "http://snomed.info/sct",
                        "code" => "261665006",
                        "display" => "Unknown"
                    ];
                }

                $payload = $this->buildPregnancyContributedToDeath(
                    $data,
                    $pregnancyContributed,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'immediate_cause_of_death':
                $value = $data->p16_penyebab_b1;
                $interval = [];
                if ($data->p16_satuan_b1 == 'Hari') {
                    $interval = [
                        "value" => (float) $data->p16_interval_b1,
                        "unit" => "day",
                        "system" => "http://unitsofmeasure.org",
                        "code" => "d"
                    ];
                } elseif ($data->p16_satuan_b1 == 'Menit') {
                    $interval = [
                        "value" => (float) $data->p16_interval_b1,
                        "unit" => "minute",
                        "system" => "http://unitsofmeasure.org",
                        "code" => "min"
                    ];
                } elseif ($data->p16_satuan_b1 == 'Jam') {
                    $interval = [
                        "value" => (float) $data->p16_interval_b1,
                        "unit" => "hour",
                        "system" => "http://unitsofmeasure.org",
                        "code" => "h"
                    ];
                } elseif ($data->p16_satuan_b1 == 'Minggu') {
                    $interval = [
                        "value" => (float) $data->p16_interval_b1,
                        "unit" => "week",
                        "system" => "http://unitsofmeasure.org",
                        "code" => "wk"
                    ];
                } elseif ($data->p16_satuan_b1 == 'Bulan') {
                    $interval = [
                        "value" => (float) $data->p16_interval_b1,
                        "unit" => "month",
                        "system" => "http://unitsofmeasure.org",
                        "code" => "mo"
                    ];
                } elseif ($data->p16_satuan_b1 == 'Tahun') {
                    $interval = [
                        "value" => (float) $data->p16_interval_b1,
                        "unit" => "year",
                        "system" => "http://unitsofmeasure.org",
                        "code" => "a"
                    ];
                }


                $payload = $this->buildImmediateCauseOfDeath(
                    $data,
                    $value,
                    $interval,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'other_contributing_conditions':
                for ($i = 2; $i <= 4; $i++) {
                    $pointPenyebab = 'p16_penyebab_b' . $i;
                    $pointNilai = 'p16_interval_b' . $i;
                    $pointSatuan = 'p16_satuan_b' . $i;
                    $pointKey = 'B' . $i;

                    $value = $data->$pointPenyebab;
                    $line = $i;
                    $interval = [];
                    $code = [];

                    if ($data->$pointSatuan == 'Hari') {
                        $interval = [
                            "value" => (float) $data->$pointNilai,
                            "unit" => "day",
                            "system" => "http://unitsofmeasure.org",
                            "code" => "d"
                        ];
                    } elseif ($data->$pointSatuan == 'Menit') {
                        $interval = [
                            "value" => (float) $data->$pointNilai,
                            "unit" => "minute",
                            "system" => "http://unitsofmeasure.org",
                            "code" => "min"
                        ];
                    } elseif ($data->$pointSatuan == 'Jam') {
                        $interval = [
                            "value" => (float) $data->$pointNilai,
                            "unit" => "hour",
                            "system" => "http://unitsofmeasure.org",
                            "code" => "h"
                        ];
                    } elseif ($data->$pointSatuan == 'Minggu') {
                        $interval = [
                            "value" => (float) $data->$pointNilai,
                            "unit" => "week",
                            "system" => "http://unitsofmeasure.org",
                            "code" => "wk"
                        ];
                    } elseif ($data->$pointSatuan == 'Bulan') {
                        $interval = [
                            "value" => (float) $data->$pointNilai,
                            "unit" => "month",
                            "system" => "http://unitsofmeasure.org",
                            "code" => "mo"
                        ];
                    } elseif ($data->$pointSatuan == 'Tahun') {
                        $interval = [
                            "value" => (float) $data->$pointNilai,
                            "unit" => "year",
                            "system" => "http://unitsofmeasure.org",
                            "code" => "a"
                        ];
                    }

                    if ($line == 2) {
                        $code = [
                            "system" => "http://terminology.kemkes.go.id",
                            "code" => "TK000259",
                            "display" => "Interval waktu terjadinya b sampai terjadinya a"
                        ];
                    } elseif ($line == 3) {
                        $code = [
                            "system" => "http://terminology.kemkes.go.id",
                            "code" => "TK000260",
                            "display" => "Interval waktu terjadinya c sampai terjadinya b"
                        ];
                    } elseif ($line == 4) {
                        $code = [
                            "system" => "http://terminology.kemkes.go.id",
                            "code" => "TK000261",
                            "display" => "Interval waktu terjadinya d sampai terjadinya c"
                        ];
                    }

                    $payload = $this->buildOtherContributingConditions(
                        $data,
                        $value,
                        $line,
                        $code,
                        $interval,
                        $idPasien,
                        $idDokter,
                        $encounter->encounter_id,
                        $formatWaktuLaporan
                    );

                    // Ambil record sebelum request agar kegagalan pengiriman
                    // tetap bisa dicatat.
                    $simpanOtherCondition =
                        SmpkSatuSehatObservation::firstOrNew([
                            'smpk_case_id' => $encounter->id,
                            'variable_key' => $key,
                            'item_key' => $pointKey,
                        ]);

                    $simpanOtherCondition->variable_name = $key;
                    $simpanOtherCondition->attempts =
                        ($simpanOtherCondition->attempts ?? 0) + 1;
                    $simpanOtherCondition->request_payload =
                        json_encode($payload);

                    try {
                        $result = $this->sendToSatuSehat(
                            $payload,
                            $encounter->encounter_id
                        );

                        if (
                            is_object($result) &&
                            !empty($result->id) &&
                            ($result->resourceType ?? null) === 'Observation'
                        ) {
                            $simpanOtherCondition->observation_id = $result->id;
                            $simpanOtherCondition->response_payload =
                                json_encode($result);
                            $simpanOtherCondition->status = 'sent';
                            $simpanOtherCondition->last_error = null;
                        } else {
                            $simpanOtherCondition->status = 'failed';
                            $simpanOtherCondition->response_payload =
                                json_encode($result);

                            $simpanOtherCondition->last_error =
                                'Respons SATUSEHAT tidak berisi Observation ID yang valid.';
                        }
                    } catch (\Throwable $e) {
                        $simpanOtherCondition->status = 'failed';
                        $simpanOtherCondition->last_error = $e->getMessage();
                    }

                    $simpanOtherCondition->save();
                }
                // break;
                return redirect()->back();
            case 'surgery_within_4_weeks':
                $surgeryWithin4Weeks = [];
                if ($data->p17_chk_pernahop_ya == 'true') {
                    $surgeryWithin4Weeks = [
                        "system" => "http://snomed.info/sct",
                        "code" => "373066001",
                        "display" => "Yes"
                    ];
                } elseif ($data->p17_chk_pernahop_tdk == 'true') {
                    $surgeryWithin4Weeks = [
                        "system" => "http://snomed.info/sct",
                        "code" => "373067005",
                        "display" => "No"
                    ];
                } elseif ($data->p17_chk_pernahop_tdd == 'true') {
                    $surgeryWithin4Weeks = [
                        "system" => "http://snomed.info/sct",
                        "code" => "261665006",
                        "display" => "Unknown"
                    ];
                }

                $payload = $this->buildSurgeryWithin4Weeks(
                    $data,
                    $surgeryWithin4Weeks,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'surgery_date':
                $waktuOperasi = Carbon::createFromFormat(
                    'Y-m-d H:i:s',
                    $data->p17_tgl_op . ' ' . $data->p1_jam,
                    'Asia/Jakarta' // timezone ASAL
                );

                $formatWaktuOperasi = $waktuOperasi
                    ->setTimezone('UTC')
                    ->toW3cString();

                $payload = $this->buildSurgeryDate(
                    $data,
                    $formatWaktuOperasi,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'surgery_reason':
                $payload = $this->buildSurgeryReason(
                    $data,
                    $data->p17_ket,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'cause_of_death_diagnosis_basis':

                $components = [];

                // 1. Rekam Medis
                $components[] = [
                    'code' => [
                        'coding' => [[
                            'system' => 'http://snomed.info/sct',
                            'code' => '129465004',
                            'display' => 'Medical record',
                        ]],
                        'text' => 'Rekam Medis',
                    ],
                    'valueBoolean' => $data->p18_chk_dasar_rm == 'true',
                ];

                // 2. Pemeriksaan luar
                $components[] = [
                    'code' => [
                        'coding' => [[
                            'system' => 'http://terminology.kemkes.go.id',
                            'code' => 'TK000636',
                            'display' => 'Pemeriksaan luar',
                        ]],
                        'text' => 'Pemeriksaan luar',
                    ],
                    'valueBoolean' => $data->p18_chk_dasar_pemeriksaan == 'true',
                ];

                // 3. Autopsi forensik
                $components[] = [
                    'code' => [
                        'coding' => [[
                            'system' => 'http://snomed.info/sct',
                            'code' => '5785009',
                            'display' => 'Forensic autopsy',
                        ]],
                        'text' => 'Autopsi forensik',
                    ],
                    'valueBoolean' => $data->p18_chk_dasar_forensik == 'true',
                ];

                // 4. Autopsi klinis
                $components[] = [
                    'code' => [
                        'coding' => [[
                            'system' => 'http://terminology.kemkes.go.id',
                            'code' => 'TK000637',
                            'display' => 'Autopsi klinis',
                        ]],
                        'text' => 'Autopsi klinis',
                    ],
                    'valueBoolean' => $data->p18_chk_dasar_klinis == 'true',
                ];

                // 5. Lainnya
                if (!empty($data->p18_chk_dasar_lainnya)) {
                    $components[] = [
                        'code' => [
                            'coding' => [[
                                'system' => 'http://snomed.info/sct',
                                'code' => '74964007',
                                'display' => 'Other',
                            ]],
                            'text' => 'Lainnya',
                        ],
                        'valueString' => $data->p18_ket,
                    ];
                }

                $payload = $this->buildCauseOfDeathDiagnosisBasis(
                    $data,
                    $components,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;
            case 'autopsy_result_used':
                $autopsyResultUsed = [];
                if ($data->p18_chk_digunakan_ya) {
                    $autopsyResultUsed = [
                        "system" => "http://snomed.info/sct",
                        "code" => "373066001",
                        "display" => "Yes"
                    ];
                } elseif ($data->p18_chk_digunakan_tdk) {
                    $autopsyResultUsed = [
                        "system" => "http://snomed.info/sct",
                        "code" => "373067005",
                        "display" => "No"
                    ];
                } elseif ($data->p18_chk_digunakan_tdd) {
                    $autopsyResultUsed = [
                        "system" => "http://snomed.info/sct",
                        "code" => "261665006",
                        "display" => "Unknown"
                    ];
                }

                $payload = $this->buildAutopsyResultUsed(
                    $data,
                    $autopsyResultUsed,
                    $idPasien,
                    $idDokter,
                    $encounter->encounter_id,
                    $formatWaktuLaporan
                );
                break;

            case 'smpk_version':
                $dataLaporan = SmpkSatuSehatCase::where(
                    'no_rawat',
                    $data->no_rawat
                )->first();

                if (!$dataLaporan) {
                    throw new RuntimeException(
                        'Kasus SMPK belum tersimpan untuk kunjungan ini.'
                    );
                }

                // 2. Ambil Observation yang berhasil dikirim ke SATUSEHAT
                $observations = $dataLaporan
                    ? $dataLaporan->smpkObservation()
                    ->where('status', 'sent')
                    ->whereNotNull('observation_id')
                    ->get()
                    : collect();

                if ($observations->isEmpty()) {
                    throw new RuntimeException(
                        'Belum ada Observation SMPK yang berhasil dikirim.'
                    );
                }

                //menentukan discasge
                $tanggalLaporan = $data->p1_tgl_isi;
                $jamLaporan = $data->p1_jam;
                $tanggalMeninggal = $data->p9_tgl_meninggal;
                $jamMeninggal = $data->p9_jam;

                $dischargeCode = null;
                $dischargeDisplay = null;

                if (
                    $tanggalLaporan &&
                    $jamLaporan &&
                    $tanggalMeninggal &&
                    $jamMeninggal
                ) {
                    $waktuLaporan = Carbon::parse(
                        $tanggalLaporan . ' ' . $jamLaporan
                    );

                    $waktuMeninggal = Carbon::parse(
                        $tanggalMeninggal . ' ' . $jamMeninggal
                    );

                    // Hitung selisih jam
                    $durasiJam = $waktuMeninggal->diffInMinutes(
                        $waktuLaporan,
                        false
                    ) / 60;

                    // dd($durasiJam);

                    if ($durasiJam < 48) {
                        $dischargeCode = 'exp-lt48h';
                        $dischargeDisplay = "Meninggal <48 jam";
                    } elseif ($durasiJam >= 48) {
                        $dischargeCode = 'exp-gt48h';
                        $dischargeDisplay = "Meninggal >48 jam";
                    }
                }

                $result = $this->updateEncounterUntukSmpk(
                    $encounter->encounter_id,
                    $dischargeCode,
                    $dischargeDisplay,
                    $data
                );

                // dd($result);

                if (!$result['success']) {
                    throw new RuntimeException(
                        $result['message'] . ' ' . ($result['error'] ?? '')
                    );
                }
                // $observations = $dataLaporan
                //     ? $dataLaporan->smpkObservation
                //     : collect();
                // $idRS = env('IDRS');
                // dd($data, $observations);
                // 3. Bentuk payload Composition
                $payload = $this->buildSmpkComposition(
                    $data,
                    $observations,
                    $idPasien,
                    $data->nm_pasien,
                    $encounter->encounter_id,
                    $idDokter,
                    $namaDokter,
                    $idRS,
                    $data->no_rawat,
                    $formatWaktuLaporan
                );
                // 4. Siapkan record Composition lokal
                $composition = SmpkSatuSehatComposition::firstOrNew([
                    'smpk_case_id' => $dataLaporan->id,
                ]);

                // Jika sudah terkirim, jangan POST ulang secara otomatis
                if (
                    $composition->exists &&
                    $composition->status === 'sent' &&
                    !empty($composition->composition_id)
                ) {
                    return redirect()->back()->with([
                        'success' => true,
                        'message' => 'Composition sudah pernah berhasil dikirim.',
                        'composition_id' => $composition->composition_id,
                    ]);
                }

                // dd($payload, $dataLaporan, $waktuLaporan, $formatWaktuLaporan, Carbon::parse($data->p1_tgl_isi . ' ' . $data->p1_jam)->format('Y-m-d H:i:s'));


                $composition->identifier_system =
                    'http://sys-ids.kemkes.go.id/composition/' . $idRS;

                $composition->identifier_value = $data->no_rawat;
                $composition->playbook_version = 'SMPK';
                $composition->composition_date = Carbon::parse($data->p1_tgl_isi . ' ' . $data->p1_jam)->format('Y-m-d H:i:s');
                $composition->patient_id = $idPasien;
                $composition->encounter_id = $encounter->encounter_id;
                $composition->practitioner_id = $idDokter;
                $composition->endpoint = 'Composition';

                $composition->request_payload = $payload;
                $composition->status = 'pending';
                $composition->attempts = (int) $composition->attempts + 1;
                $composition->last_attempt_at = Carbon::now();
                $composition->last_error = null;
                $composition->save();

                // 5. Kirim ke SATUSEHAT
                try {
                    $response = $this->sendCompositionToSatuSehat(
                        $payload,
                        $encounter->encounter_id
                    );

                    // Normalisasi response menjadi array agar mudah disimpan
                    $responseArray = json_decode(
                        json_encode($response),
                        true
                    );

                    $composition->response_payload = $responseArray;

                    // Respons normal biasanya berupa resource Composition
                    $resource = $responseArray;

                    // Antisipasi bila helper mengembalikan Bundle
                    if (
                        isset($responseArray['resourceType']) &&
                        $responseArray['resourceType'] === 'Bundle'
                    ) {
                        $resource = $responseArray['entry'][0]['resource']
                            ?? [];
                    }

                    // 6. Pastikan respons benar-benar menunjukkan keberhasilan
                    if (
                        isset($resource['resourceType']) &&
                        $resource['resourceType'] === 'Composition' &&
                        !empty($resource['id'])
                    ) {
                        $composition->composition_id = $resource['id'];
                        $composition->status = 'sent';
                        $composition->sent_at = Carbon::now();
                        $composition->last_error = null;
                        $composition->save();

                        return redirect()->back()->with([
                            'success' => true,
                            'message' => 'Composition berhasil dikirim.',
                            'composition_id' => $resource['id'],
                        ]);
                    }

                    // OperationOutcome atau respons yang tidak sesuai
                    $errorMessage = 'Respons SATUSEHAT tidak berisi ID Composition.';

                    if (!empty($responseArray['issue'])) {
                        $errorMessage = collect($responseArray['issue'])
                            ->map(function ($issue) {
                                return data_get($issue, 'details.text')
                                    ?: data_get($issue, 'diagnostics')
                                    ?: data_get($issue, 'code');
                            })
                            ->filter()
                            ->implode('; ');
                    }

                    $composition->status = 'failed';
                    $composition->last_error = $errorMessage;
                    $composition->save();

                    return [
                        'success' => false,
                        'message' => $errorMessage,
                        'response' => $responseArray,
                    ];
                } catch (Throwable $e) {
                    $composition->status = 'failed';
                    $composition->last_error = $e->getMessage();
                    $composition->save();

                    // Log::error('Pengiriman Composition SMPK gagal', [
                    //     'no_rawat' => $data->no_rawat,
                    //     'smpk_case_id' => $dataLaporan->id,
                    //     'error' => $e->getMessage(),
                    // ]);

                    return [
                        'success' => false,
                        'message' => $e->getMessage(),
                    ];
                }
                // break;
            default:
                throw new \RuntimeException(
                    "Fungsi pembentuk Observation untuk {$key} belum tersedia."
                );
        }

        // dd($payload);

        $result = $this->sendToSatuSehat(
            $payload,
            $encounter->encounter_id
        );

        $simpanObservation = SmpkSatuSehatObservation::firstOrNew([
            'smpk_case_id' => $encounter->id,
            'variable_key' => $key,
        ]);

        $simpanObservation->variable_name = $key;
        $simpanObservation->attempts = ($simpanObservation->attempts ?? 0) + 1;
        $simpanObservation->request_payload = json_encode($payload);

        if (
            is_object($result) &&
            !empty($result->id) &&
            ($result->resourceType ?? null) === 'Observation'
        ) {
            $simpanObservation->observation_id = $result->id;
            $simpanObservation->response_payload = json_encode($result);
            $simpanObservation->status = 'sent';
            $simpanObservation->last_error = null;
        } else {
            $simpanObservation->status = 'failed';
            $simpanObservation->response_payload = is_object($result) || is_array($result)
                ? json_encode($result)
                : json_encode(['result' => $result]);

            $simpanObservation->last_error = 'Respons SATUSEHAT tidak berisi Observation ID yang valid.';
        }

        $simpanObservation->save();

        return redirect()->back();
    }

    public function sendToSatuSehat($payload, $encounter)
    {
        //Send data
        $access_token = SatuSehatController::getTokenSehat();
        $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
        try {
            $response = $client->request('POST', 'fhir-r4/v1/Observation', [
                'headers' => [
                    'Authorization' => "Bearer {$access_token}"
                ],
                'json' => $payload
            ]);

            $dataResponse = json_decode($response->getBody());

            return $dataResponse;
        } catch (BadResponseException $e) {
            if ($e->hasResponse()) {
                $response = $e->getResponse();

                $body = (string) $response->getBody();
                $test = json_decode($body);

                if ($test && !empty($test->issue) && $test->issue[0]->code == 'duplicate') {
                    dd('duplicate kirim observation');
                    $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
                    try {
                        $response = $client->request('GET', 'fhir-r4/v1/Observation/encounter=' . $encounter, [
                            'headers' => [
                                'Authorization' => "Bearer {$access_token}"
                            ]
                        ]);

                        $responseData = json_decode($response->getBody());
                        if (!empty($responseData->entry)) {
                            foreach ($responseData->entry as $entry) {
                                if ($entry->resource->code->coding[0]->code == '8867-4') {
                                    // Temukan resource Observation dengan code 8867-4
                                    $heartObservationId = $entry->resource->id;

                                    // Lakukan update pada resource Observation tersebut
                                    if (!empty($heartObservationId)) {
                                        $update = ResponseSatuSehat::where('noRawat', $no_rawat)->first();
                                        $update->heart_id = $heartObservationId;
                                        $update->save();
                                    };
                                }
                            }
                        }
                    } catch (BadResponseException $e) {
                    }
                } elseif ($test && !empty($test->fault) && !empty($test->fault->faultstring)) {
                    $message = 'Limit Exceeded: ' . $test->fault->faultstring;

                    dd('error kirim smpk observation kena limit', $test);
                } else {
                    if ($test && !empty($test->issue) && $test->issue[0]) {
                        return $test->issue[0];
                    }
                    dd('error kirim smpk observation error lainnya', $test);
                }
            }
        }
    }

    public function sendCompositionToSatuSehat($payload, $encounter)
    {
        //Send data
        $access_token = SatuSehatController::getTokenSehat();
        $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
        try {
            $response = $client->request('POST', 'fhir-r4/v1/Composition', [
                'headers' => [
                    'Authorization' => "Bearer {$access_token}"
                ],
                'json' => $payload
            ]);

            $dataResponse = json_decode($response->getBody());

            return $dataResponse;
        } catch (BadResponseException $e) {
            if ($e->hasResponse()) {
                $response = $e->getResponse();

                $body = (string) $response->getBody();
                $test = json_decode($body);

                if ($test && !empty($test->issue) && $test->issue[0]->code == 'duplicate') {
                    dd('duplicate kirim Composition');
                    $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);
                    try {
                        $response = $client->request('GET', 'fhir-r4/v1/Composition/encounter=' . $encounter, [
                            'headers' => [
                                'Authorization' => "Bearer {$access_token}"
                            ]
                        ]);

                        $responseData = json_decode($response->getBody());
                        if (!empty($responseData->entry)) {
                            foreach ($responseData->entry as $entry) {
                                if ($entry->resource->code->coding[0]->code == '8867-4') {
                                    // Temukan resource Observation dengan code 8867-4
                                    $heartObservationId = $entry->resource->id;

                                    // Lakukan update pada resource Observation tersebut
                                    if (!empty($heartObservationId)) {
                                        $update = ResponseSatuSehat::where('noRawat', $no_rawat)->first();
                                        $update->heart_id = $heartObservationId;
                                        $update->save();
                                    };
                                }
                            }
                        }
                    } catch (BadResponseException $e) {
                    }
                } elseif ($test && !empty($test->fault) && !empty($test->fault->faultstring)) {
                    $message = 'Limit Exceeded: ' . $test->fault->faultstring;

                    dd('error kirim smpk Composition kena limit', $test);
                } else {
                    if ($test && !empty($test->issue) && $test->issue[0]) {
                        return $test->issue[0];
                    }
                    dd('error kirim smpk Composition error lainnya', $test);
                }
            }
        }
    }

    public function buildAgeAtDeath($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            'resourceType' => 'Observation',
            'status' => 'final',

            'category' => [
                [
                    'coding' => [
                        [
                            'system' =>
                            'http://terminology.hl7.org/CodeSystem/observation-category',
                            'code' => 'survey',
                            'display' => 'Survey',
                        ],
                    ],
                ],
            ],

            'code' => [
                'coding' => [
                    [
                        'system' => 'http://loinc.org',
                        'code' => '39016-1',
                        'display' => 'Age at death',
                    ],
                ],
            ],

            'subject' => [
                'reference' => 'Patient/' . $patientId,
                'display' => $data->nm_pasien,
            ],

            'performer' => [
                [
                    'reference' => 'Practitioner/' . $practitionerId,
                ],
            ],

            'encounter' => [
                'reference' => 'Encounter/' . $encounterId,
            ],

            'effectiveDateTime' => $waktu,
            'issued' => Carbon::now('UTC')->toW3cString(),

            'valueQuantity' => [
                'value' => (float) $nilai,
                'unit' => 'years',
                'system' => 'http://unitsofmeasure.org',
                'code' => 'a',
            ],
        ];
    }

    public function buildDateOfDeath($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://loinc.org",
                        "code" => "81956-5",
                        "display" => "Date and time of death [TimeStamp]"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueDateTime" => "$nilai"
        ];
    }

    public function buildMannerOfDeath($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://loinc.org",
                        "code" => "69449-7",
                        "display" => "Manner of death"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueCodeableConcept" => [
                "coding" => [
                    $nilai
                ]
            ]
        ];
    }

    public function buildDeathOnArrival($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://snomed.info/sct",
                        "code" => "63238001",
                        "display" => "Dead on arrival at hospital"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueBoolean" => $nilai
        ];
    }

    public function buildExternalCauseDate($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://terminology.kemkes.go.id",
                        "code" => "TK000253",
                        "display" => "Tanggal kejadian penyebab eksternal"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueDateTime" => $nilai
        ];
    }

    public function buildExternalCauseDescription($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://terminology.kemkes.go.id",
                        "code" => "TK000254",
                        "display" => "Deskripsi penyebab eksternal/jenis racun"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueString" => $nilai
        ];
    }

    public function buildExternalCauseLocation($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://terminology.kemkes.go.id",
                        "code" => "TK000255",
                        "display" => "Tempat kejadian penyebab eksternal"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueCodeableConcept" => [
                "coding" => [
                    $nilai
                ]
            ]
        ];
    }

    public function buildMultiplePregnancy($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://loinc.org",
                        "code" => "45371-2",
                        "display" => "Multiple pregnancy"
                    ]
                ]
            ],
            "focus" => [
                [
                    "reference" => "Patient/$patientId",
                    "display" => "$data->nm_pasien"
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueCodeableConcept" => [
                "coding" => [
                    $nilai
                ]
            ]
        ];
    }

    public function buildStillBirth($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://snomed.info/sct",
                        "code" => "237364002",
                        "display" => "Stillbirth"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueCodeableConcept" => [
                "coding" => [
                    $nilai
                ]
            ]
        ];
    }

    public function buildSurvivalDuration($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://terminology.kemkes.go.id",
                        "code" => "TK000256",
                        "display" => "Lama bertahan hidup jika <24 jam"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueQuantity" => [
                "value" => $nilai,
                "unit" => "hour",
                "system" => "http://unitsofmeasure.org",
                "code" => "h"
            ]
        ];
    }

    public function buildBirthTime($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://loinc.org",
                        "code" => "57715-5",
                        "display" => "Birth time"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueTime" => "$nilai"
        ];
    }

    public function buildGestationalAge($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://loinc.org",
                        "code" => "18185-9",
                        "display" => "Gestational age"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueQuantity" => [
                "value" => intval($nilai),
                "unit" => "week",
                "system" => "http://unitsofmeasure.org",
                "code" => "wk"
            ]
        ];
    }

    public function buildMaternalAge($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://loinc.org",
                        "code" => "30525-0",
                        "display" => "Age"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueQuantity" => [
                "value" => intval($nilai),
                "unit" => "year",
                "system" => "http://unitsofmeasure.org",
                "code" => "a"
            ]
        ];
    }

    public function buildMaternalConditionAffectingFetus($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://terminology.kemkes.go.id",
                        "code" => "TK000257",
                        "display" => "Kondisi ibu mempengaruhi janin/neonatal"
                    ]
                ]
            ],
            "focus" => [
                [
                    "reference" => "Patient/$patientId",
                    "display" => "$data->nm_pasien"
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
        ];
    }

    public function buildPregnancyHistoryLastYear($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://terminology.kemkes.go.id",
                        "code" => "TK000263",
                        "display" => "Riwayat hamil 1 tahun terakhir"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueCodeableConcept" => [
                "coding" => [
                    $nilai
                ]
            ]
        ];
    }

    public function buildConditionAtDeath($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://terminology.kemkes.go.id",
                        "code" => "TK000264",
                        "display" => "Kondisi saat meninggal (jika pernah hamil)"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueCodeableConcept" => [
                "coding" => [
                    $nilai
                ]
            ]
        ];
    }

    public function buildPregnancyContributedToDeath($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://terminology.kemkes.go.id",
                        "code" => "TK000264",
                        "display" => "Kondisi saat meninggal (jika pernah hamil)"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueCodeableConcept" => [
                "coding" => [
                    $nilai
                ]
            ]
        ];
    }

    public function buildImmediateCauseOfDeath($data, $nilai, $interval, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://loinc.org",
                        "code" => "79378-6",
                        "display" => "Cause of death"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueString" => $nilai,
            "component" => [
                [
                    "code" => [
                        "coding" => [
                            [
                                "system" => "http://terminology.kemkes.go.id",
                                "code" => "line-number",
                                "display" => "Line Number"
                            ]
                        ]
                    ],
                    "valueInteger" => 1
                ],
                [
                    "code" => [
                        "coding" => [
                            [
                                "system" => "http://loinc.org",
                                "code" => "69440-6",
                                "display" => "Disease onset to death interval"
                            ]
                        ]
                    ],
                    "valueQuantity" => $interval
                ]
            ]
        ];
    }

    public function buildOtherContributingConditions($data, $nilai, $line, $code, $interval, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://loinc.org",
                        "code" => "79378-6",
                        "display" => "Cause of death"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueString" => $nilai,
            "component" => [
                [
                    "code" => [
                        "coding" => [
                            [
                                "system" => "http://terminology.kemkes.go.id",
                                "code" => "line-number",
                                "display" => "Line Number"
                            ]
                        ]
                    ],
                    "valueInteger" => $line
                ],
                [
                    "code" => [
                        "coding" => [
                            $code
                        ]
                    ],
                    "valueQuantity" => $interval
                ]
            ]
        ];
    }

    public function buildSurgeryWithin4Weeks($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://terminology.kemkes.go.id",
                        "code" => "TK000267",
                        "display" => "Operasi 4 minggu sebelum kematian"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueCodeableConcept" => [
                "coding" => [
                    $nilai
                ]
            ]
        ];
    }

    public function buildSurgeryDate($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://terminology.kemkes.go.id",
                        "code" => "TK000268",
                        "display" => "Tanggal operasi (sebelum kematian)"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueDateTime" => "$nilai"
        ];
    }

    public function buildSurgeryReason($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://terminology.kemkes.go.id",
                        "code" => "TK000269",
                        "display" => "Alasan operasi (sebelum kematian)"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueString" => "$nilai"
        ];
    }

    public function buildCauseOfDeathDiagnosisBasis($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://terminology.kemkes.go.id",
                        "code" => "TK000635",
                        "display" => "Dasar Diagnosis Penyebab Kematian"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "component" => $nilai

        ];
    }

    public function BuildAutopsyResultUsed($data, $nilai, $patientId, $practitionerId, $encounterId, $waktu)
    {
        return [
            "resourceType" => "Observation",
            "status" => "final",
            "category" => [
                [
                    "coding" => [
                        [
                            "system" => "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code" => "survey",
                            "display" => "Survey"
                        ]
                    ]
                ]
            ],
            "code" => [
                "coding" => [
                    [
                        "system" => "http://terminology.kemkes.go.id",
                        "code" => "TK000270",
                        "display" => "Hasil autopsi digunakan untuk SMPK"
                    ]
                ]
            ],
            "subject" => [
                "reference" => "Patient/$patientId",
                "display" => "$data->nm_pasien"
            ],
            "performer" => [
                [
                    "reference" => "Practitioner/$practitionerId"
                ]
            ],
            "encounter" => [
                "reference" => "Encounter/$encounterId"
            ],
            "effectiveDateTime" => "$waktu",
            "issued" => "$waktu",
            "valueCodeableConcept" => [
                "coding" => [
                    $nilai
                ]
            ]
        ];
    }

    public function buildSmpkComposition(
        $data,
        $observations,
        $patientId,
        $patientName,
        $encounterId,
        $practitionerId,
        $practitionerName,
        $orgId,
        $noRawat,
        $waktu
    ) {
        $sections = [
            [
                'title' => 'Data Informasi Kematian',
                'system' => 'http://terminology.kemkes.go.id',
                'code' => 'TK000258',
                'display' => 'Data informasi kematian',
                'variables' => [
                    'age_at_death' => 'Usia Saat Meninggal',
                    'date_of_death' => 'Tanggal Meninggal',
                    'death_on_arrival' => 'Apakah Dead on Arrival (DoA)',
                    'manner_of_death' => 'Cara Mati',
                ],
            ],
            [
                'title' => 'Penyebab Eksternal',
                'system' => 'http://loinc.org',
                'code' => '11374-6',
                'display' => 'Injury incident description Narrative',
                'variables' => [
                    'external_cause_date' => 'Tanggal Kejadian Penyebab Eksternal',
                    'external_cause_description' => 'Deskripsi Penyebab Eksternal',
                    'external_cause_location' => 'Tempat Kejadian Penyebab Eksternal',
                ],
            ],
            [
                'title' => 'Kematian Janin/Bayi',
                'system' => 'http://snomed.info/sct',
                'code' => '276507005',
                'display' => 'Fetal death',
                'variables' => [
                    'multiple_pregnancy' => 'Kehamilan Kembar',
                    'stillbirth' => 'Lahir Mati',
                    'survival_duration_under_24h' => 'Lama Bertahan Hidup Kurang dari 24 Jam',
                    'birth_time' => 'Waktu Kelahiran',
                    'maternal_age' => 'Usia Ibu',
                    'gestational_age' => 'Usia Kehamilan yang Dilewati',
                    'maternal_condition_affecting_fetus' => 'Kondisi Ibu Mempengaruhi Janin / Neonatal',
                ],
            ],
            [
                'title' => 'Kematian Perempuan',
                'system' => 'http://terminology.kemkes.go.id',
                'code' => 'TK000271',
                'display' => 'Kematian perempuan',
                'variables' => [
                    'pregnancy_history_last_year' => 'Riwayat Hamil 1 Tahun Terakhir',
                    'condition_at_death' => 'Kondisi saat Meninggal (Jika Pernah Hamil)',
                    'pregnancy_contributed_to_death' => 'Kehamilan Berkontribusi pada Kematian',
                ],
            ],
            [
                'title' => 'Data Medis Penyebab Kematian',
                'system' => 'http://loinc.org',
                'code' => '79378-6',
                'display' => 'Cause of death',
                'variables' => [
                    'immediate_cause_of_death' => 'Penyebab Langsung Kematian',
                    'other_contributing_conditions' => 'Kondisi Lain yang Berkontribusi pada Kematian',
                ],
            ],
            [
                'title' => 'Data Medis Lainnya',
                'system' => 'http://loinc.org',
                'code' => '69441-4',
                'display' => 'Other significant causes or conditions of death',
                'variables' => [
                    'surgery_within_4_weeks' => 'Operasi 4 Minggu Sebelum Kematian',
                    'surgery_date' => 'Tanggal Operasi (Sebelum Kematian)',
                    'surgery_reason' => 'Alasan Operasi (Sebelum Kematian)',
                    'cause_of_death_diagnosis_basis' => 'Dasar Diagnosis Penyebab Kematian',
                    'autopsy_result_used' => 'Hasil Autopsi Digunakan untuk SMPK',
                ],
            ],
        ];

        $compositionSections = [];

        foreach ($sections as $section) {
            $entries = [];

            foreach ($section['variables'] as $key => $display) {
                $items = $observations->where('variable_key', $key);

                foreach ($items as $item) {
                    // Hanya sertakan Observation yang sudah berhasil dikirim.
                    if (
                        $item->status !== 'sent' ||
                        empty($item->observation_id)
                    ) {
                        continue;
                    }

                    $entryDisplay = $display;

                    // Beri pembeda jika satu variabel mempunyai banyak Observation.
                    if (!empty($item->item_key)) {
                        $entryDisplay .= ' (' . $item->item_key . ')';
                    }

                    $entries[] = [
                        'display' => $entryDisplay,
                        'reference' => 'Observation/' . $item->observation_id,
                    ];
                }
            }

            // Jangan membuat section tanpa entry.
            if (empty($entries)) {
                continue;
            }

            $compositionSections[] = [
                'title' => $section['title'],
                'code' => [
                    'coding' => [
                        [
                            'system' => $section['system'],
                            'code' => $section['code'],
                            'display' => $section['display'],
                        ],
                    ],
                ],
                'entry' => $entries,
            ];
        }

        return [
            'resourceType' => 'Composition',
            'identifier' => [
                'system' => 'http://sys-ids.kemkes.go.id/composition/' . $orgId,
                'value' => $noRawat,
            ],
            'status' => 'final',
            'contained' => [
                [
                    'resourceType' => 'Location',
                    'id' => '987654321',
                    'name' => 'RSUP Surakarta',

                    'type' => [
                        [
                            'coding' => [
                                [
                                    'system' => 'http://terminology.kemkes.go.id/CodeSystem/location-type',
                                    'code' => 'LT000005',
                                    'display' => 'Alamat Mati',
                                ],
                            ],
                        ],
                        [
                            'coding' => [
                                [
                                    'system' => 'http://terminology.kemkes.go.id/CodeSystem/location-type',
                                    'code' => 'LT000002',
                                    'display' => 'Tempat Meninggal Faskes',
                                ],
                            ],
                        ],
                    ],

                    'managingOrganization' => [
                        'reference' => 'Organization/' . $orgId,
                        'display' => 'Puskesmas SATUSEHAT',
                    ],

                    'address' => [
                        'use' => 'work',
                        'line' => [
                            'Gd. Prof. Dr. Sujudi Lt.5, Jl. H.R. Rasuna Said Blok X5 Kav. 4-9 Kuningan',
                        ],
                        'city' => 'Jakarta',
                        'postalCode' => '12950',
                        'country' => 'ID',

                        'extension' => [
                            [
                                'url' => 'https://fhir.kemkes.go.id/r4/StructureDefinition/administrativeCode',
                                'extension' => [
                                    [
                                        'url' => 'province',
                                        'valueCode' => '10',
                                    ],
                                    [
                                        'url' => 'city',
                                        'valueCode' => '1010',
                                    ],
                                    [
                                        'url' => 'district',
                                        'valueCode' => '1010101',
                                    ],
                                    [
                                        'url' => 'village',
                                        'valueCode' => '101010110',
                                    ],
                                    [
                                        'url' => 'rt',
                                        'valueCode' => '1',
                                    ],
                                    [
                                        'url' => 'rw',
                                        'valueCode' => '2',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'type' => [
                'coding' => [
                    [
                        'system' => 'http://loinc.org',
                        'code' => '64297-5',
                        'display' => 'Death certificate',
                    ],
                ],
            ],
            'subject' => [
                'reference' => 'Patient/' . $patientId,
                'display' => $patientName,
            ],
            'encounter' => [
                'reference' => 'Encounter/' . $encounterId,
            ],
            'date' => $waktu,
            'author' => [
                [
                    'reference' => 'Practitioner/' . $practitionerId,
                    'display' => $practitionerName,
                ],
            ],
            'title' => 'Sertifikat Medis Penyebab Kematian',
            'attester' => [
                [
                    'mode' => 'official',
                    'party' => [
                        'reference' => 'Organization/' . $orgId,
                    ],
                ],
            ],
            'section' => $compositionSections,
        ];
    }

    public function updateEncounterUntukSmpk($encounterId, $dischargeCode, $dischargeDisplay, $data)
    {
        $access_token = SatuSehatController::getTokenSehat();
        $client = new \GuzzleHttp\Client(['base_uri' => cache()->get('base_url')]);

        try {
            // 1. Ambil Encounter yang sudah tersimpan di SATUSEHAT
            // $response = $client->get(
            //     'Encounter/' . $encounterId,
            //     ['headers' => $headers]
            // );
            $response = $client->request('GET', 'fhir-r4/v1/Encounter/' . $encounterId, [
                'headers' => [
                    'Authorization' => "Bearer {$access_token}"
                ]
            ]);

            // // $encounter adalah hasil GET SATUSEHAT
            $encounter = json_decode(
                $response->getBody()->getContents()
            );

            if (
                !isset($encounter->resourceType) ||
                $encounter->resourceType !== 'Encounter' ||
                !isset($encounter->id)
            ) {
                throw new RuntimeException(
                    'Data Encounter dari SATUSEHAT tidak valid.'
                );
            }

            // Periksa apakah dischargeDisposition sudah tersedia
            $dischargeSudahAda =
                isset($encounter->hospitalization) &&
                isset($encounter->hospitalization->dischargeDisposition) &&
                !empty($encounter->hospitalization->dischargeDisposition->coding);

            // Jika sudah finished dan dischargeDisposition tersedia,
            // tidak perlu mengirim PUT lagi.
            if (
                isset($encounter->status) &&
                $encounter->status === 'finished' &&
                $dischargeSudahAda
            ) {
                return [
                    'success' => true,
                    'message' => 'Encounter sudah finished dan dischargeDisposition tersedia.',
                    'encounter_id' => $encounter->id,
                    'skipped' => true,
                ];
            }

            // dd($data);
            // Waktu dari data SIMRS
            $waktuRegistrasi = Carbon::parse(
                $data->tgl_registrasi . ' ' . $data->jam_reg,
                'Asia/Jakarta'
            );

            $waktuMeninggal = Carbon::parse(
                $data->p9_tgl_meninggal . ' ' . $data->p9_jam,
                'Asia/Jakarta'
            );

            if ($waktuMeninggal->lt($waktuRegistrasi)) {
                throw new RuntimeException(
                    'Waktu meninggal lebih awal daripada waktu registrasi.'
                );
            }

            $awal = $waktuRegistrasi->copy()->utc()->toW3cString();
            $akhir = $waktuMeninggal->copy()->utc()->toW3cString();

            // Lengkapi periode Encounter
            if (
                !isset($encounter->period) ||
                !is_object($encounter->period)
            ) {
                $encounter->period = new \stdClass();
            }

            $encounter->period->start = $awal;
            $encounter->period->end = $akhir;

            // $diagnosis[] = [
            //     'condition' => [
            //         'reference' => $conditionReference,
            //     ],
            //     'use' => [
            //         'coding' => [
            //             [
            //                 'system' =>
            //                 'http://terminology.hl7.org/CodeSystem/diagnosis-role',
            //                 'code' => $diagnosisRoleCode,
            //                 'display' => $diagnosisRoleDisplay,
            //             ],
            //         ],
            //     ],
            // ];

            $diagnosis = [
                [
                    "condition" => [
                        "reference" => "Condition/bb11f135-c5b6-49e0-bf99-5f7c16f0b834",
                        "display" => "Pedestrian injured in unspecified traffic accident"
                    ],
                    "use" => [
                        "coding" => [
                            [
                                "system" => "http://terminology.hl7.org/CodeSystem/diagnosis-role",
                                "code" => "DD",
                                "display" => "Discharge diagnosis "
                            ]
                        ]
                    ]
                ],
                [
                    "condition" => [
                        "reference" => "Condition/0983473b-1e91-4478-9da6-40c6c796e4ab"
                    ],
                    "use" => [
                        "coding" => [
                            [
                                "system" => "http://terminology.hl7.org/CodeSystem/diagnosis-role",
                                "code" => "CC",
                                "display" => "Chief Complaint"
                            ]
                        ]
                    ]
                ]
            ];

            $encounter->diagnosis = $diagnosis;

            // Hitung lama kunjungan dalam menit
            $durasiMenit = $waktuRegistrasi->diffInMinutes(
                $waktuMeninggal
            );

            $encounter->length = [
                'value' => $durasiMenit,
                'unit' => 'min',
                'system' => 'http://unitsofmeasure.org',
                'code' => 'min',
            ];

            // Lengkapi riwayat status
            $encounter->statusHistory = [
                [
                    'status' => 'arrived',
                    'period' => [
                        'start' => $awal,
                        'end' => $awal,
                    ],
                ],
                [
                    'status' => 'in-progress',
                    'period' => [
                        'start' => $awal,
                        'end' => $akhir,
                    ],
                ],
                [
                    'status' => 'finished',
                    'period' => [
                        'start' => $akhir,
                        'end' => $akhir,
                    ],
                ],
            ];

            // Status akhir
            $encounter->status = 'finished';

            // Lengkapi dischargeDisposition
            if (
                !isset($encounter->hospitalization) ||
                !is_object($encounter->hospitalization)
            ) {
                $encounter->hospitalization = new \stdClass();
            }

            $encounter->hospitalization->dischargeDisposition = [
                'coding' => [
                    [
                        'system' =>
                        'http://terminology.kemkes.go.id/CodeSystem/discharge-disposition',
                        'code' => $dischargeCode,
                        'display' => $dischargeDisplay,
                    ],
                ],
                'text' => 'Pasien meninggal',
            ];

            //Tembak dulu diagnosanya


            // PUT seluruh Encounter hasil GET yang sudah dilengkapi
            // $responsePut = $client->put(
            //     $baseUrl . '/Encounter/' . $encounter->id,
            //     [
            //         'headers' => [
            //             'Authorization' => 'Bearer ' . $accessToken,
            //             'Accept' => 'application/fhir+json',
            //             'Content-Type' => 'application/fhir+json',
            //         ],
            //         'json' => $encounter,
            //     ]
            // );
            // dd($encounter);
            $responsePut = $client->request('PUT', 'fhir-r4/v1/Encounter/' . $encounterId, [
                'headers' => [
                    'Authorization' => "Bearer {$access_token}"
                ],
                'json' => $encounter
            ]);

            $hasilPut = json_decode(
                $responsePut->getBody()->getContents()
            );

            if (
                !isset($hasilPut->resourceType) ||
                $hasilPut->resourceType !== 'Encounter' ||
                !isset($hasilPut->id)
            ) {
                throw new RuntimeException(
                    'Respons PUT Encounter tidak valid.'
                );
            }

            return [
                'success' => true,
                'message' => 'Encounter berhasil diperbarui.',
                'encounter_id' => $hasilPut->id,
                'skipped' => false,
            ];
        } catch (RequestException $e) {
            $errorBody = null;

            if ($e->hasResponse()) {
                $errorBody = (string) $e->getResponse()->getBody();
            }

            return [
                'success' => false,
                'message' => 'Request Encounter ke SATUSEHAT gagal.',
                'http_status' => $e->hasResponse()
                    ? $e->getResponse()->getStatusCode()
                    : null,
                'error' => $errorBody ?: $e->getMessage(),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }
}
