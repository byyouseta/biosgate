<?php

namespace App\Services\Dicom;

use App\DicomForwardLog;
use App\Jobs\SendStudyToDicomRouter;
use App\ResponseRadiologiSatuSehat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Pengiriman DICOM otomatis:
 * - Hanya untuk log radiologi (ResponseRadiologiSatuSehat) yang sudah memiliki Service Request ID.
 * - Cek studi ke API PACS berdasarkan Accession No.
 * - Jika ada, kirim C-MOVE ke DCM Router (tujuan tetap dari config).
 * - Tidak mengirim ulang jika sudah pernah sukses / sedang diproses.
 */
class DicomAutoForwarder
{
    protected $lookup;

    public function __construct(PacsOrderLookup $lookup)
    {
        $this->lookup = $lookup;
    }

    public function isEnabled()
    {
        return (bool) config('dicom.auto_forward', false);
    }

    /**
     * @param string $accession
     * @param int|null $userId null = proses otomatis/sistem
     * @return array{status:string, message:string, log:?DicomForwardLog}
     */
    public function forwardIfEligible($accession, $userId = null)
    {
        $accession = trim((string) $accession);

        if (!$this->isEnabled()) {
            return $this->result('skipped_disabled', 'Pengiriman DICOM otomatis nonaktif.');
        }

        if ($accession === '') {
            return $this->result('skipped', 'Accession No kosong.');
        }

        $radiologyLog = ResponseRadiologiSatuSehat::where('accession_no', $accession)->first();

        if (!$radiologyLog || trim((string) $radiologyLog->service_request_id) === '') {
            return $this->result('skipped_no_service_request', 'Log radiologi belum memiliki Service Request ID.');
        }

        // ImagingStudy ID sudah ada di SATUSEHAT -> studi sudah pernah terkirim lewat DCM Router.
        if (trim((string) $radiologyLog->imaging_study_id) !== '') {
            return $this->result('skipped_has_imaging_study', 'Log radiologi accession ' . $accession . ' sudah memiliki Imaging Study ID.');
        }

        // Sudah sukses sebelumnya -> jangan kirim ulang.
        if (DicomForwardLog::where('accession_no', $accession)
            ->where('status', 'success')
            ->exists()
        ) {
            return $this->result('skipped_done', 'Studi accession ' . $accession . ' sudah pernah terkirim.');
        }

        // Masih dalam antrean / sedang diproses -> jangan buat job baru.
        if (DicomForwardLog::where('accession_no', $accession)
            ->whereIn('status', ['queued', 'running'])
            ->exists()
        ) {
            return $this->result('skipped_running', 'Studi accession ' . $accession . ' sedang diproses.');
        }

        $cooldown = (int) config('dicom.auto_retry_minutes', 10);
        $missingCacheKey = 'dicom:auto:missing:' . $accession;

        if ($cooldown > 0) {
            // Jangan ulangi percobaan otomatis terlalu cepat setelah gagal.
            $lastFailed = DicomForwardLog::where('accession_no', $accession)
                ->where('status', 'failed')
                ->orderBy('id', 'desc')
                ->first();

            if ($lastFailed && $lastFailed->updated_at && $lastFailed->updated_at->gt(now()->subMinutes($cooldown))) {
                return $this->result('skipped_cooldown', 'Menunggu jeda sebelum mencoba ulang accession ' . $accession . '.');
            }

            // Baru dicek ke PACS dan belum ditemukan -> jangan panggil API lagi sampai jeda habis.
            if (Cache::has($missingCacheKey)) {
                return $this->result('not_found', 'Studi accession ' . $accession . ' belum tersedia di PACS.');
            }
        }

        $lockKey = 'dicom:auto:lock:' . $accession;
        $lockSeconds = (int) config('dicom.timeout', 120) + 60;
        if (!Cache::add($lockKey, 1, now()->addSeconds($lockSeconds))) {
            return $this->result('skipped_running', 'Proses accession ' . $accession . ' sedang berjalan di proses lain.');
        }

        try {
            $study = $this->lookup->findByAccession($accession);

            if (!$study['found']) {
                if ($cooldown > 0) {
                    Cache::put($missingCacheKey, 1, $cooldown);
                }

                return $this->result('not_found', 'Studi accession ' . $accession . ' belum tersedia di PACS. ' . $study['message']);
            }

            // Cek ulang setelah lock untuk mencegah duplikasi dari proses paralel.
            if (DicomForwardLog::where('accession_no', $accession)
                ->whereIn('status', ['queued', 'running', 'success'])
                ->exists()
            ) {
                return $this->result('skipped_done', 'Studi accession ' . $accession . ' sudah dikirim/sedang diproses.');
            }

            $log = DicomForwardLog::create([
                'user_id' => $userId,
                'accession_no' => $accession,
                'patient_name' => $study['patient_name'],
                'modality' => $study['modality'],
                'study_instance_uid' => $study['study_instance_uid'],
                'destination_aet' => config('dicom.move_destination_aet'),
                'status' => 'queued',
            ]);

            if (config('dicom.queue')) {
                SendStudyToDicomRouter::dispatch($log->id)
                    ->onQueue(config('dicom.queue_name', 'dicom'));

                return $this->result('queued', 'Studi accession ' . $accession . ' masuk antrean kirim ke DCM Router.', $log);
            }

            SendStudyToDicomRouter::dispatchNow($log->id);
            $log->refresh();

            if ($log->status === 'success') {
                return $this->result('sent', 'Studi accession ' . $accession . ' berhasil dikirim ke DCM Router.', $log);
            }

            return $this->result(
                'failed',
                'Gagal mengirim studi accession ' . $accession . ': ' . ($log->error_message ?: 'status ' . $log->c_move_status),
                $log
            );
        } catch (\Throwable $e) {
            if ($cooldown > 0) {
                // Jangan ulangi lookup yang error (mis. API PACS timeout) di setiap refresh halaman.
                Cache::put($missingCacheKey, 1, $cooldown);
            }

            Log::error('DICOM auto forward gagal', [
                'accession_no' => $accession,
                'error' => $e->getMessage(),
            ]);

            return $this->result('error', $e->getMessage());
        } finally {
            Cache::forget($lockKey);
        }
    }

    protected function result($status, $message, $log = null)
    {
        return [
            'status' => $status,
            'message' => $message,
            'log' => $log,
        ];
    }
}
