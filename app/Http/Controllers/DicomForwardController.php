<?php

namespace App\Http\Controllers;

use App\DicomForwardLog;
use App\Jobs\SendStudyToDicomRouter;
use App\ResponseRadiologiSatuSehat;
use App\Services\Dicom\PacsOrderLookup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class DicomForwardController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function store(Request $request, PacsOrderLookup $lookup)
    {
        $data = $request->validate([
            'accession_no' => 'required|string|max:64',
        ], [
            'accession_no.required' => 'Accession No wajib diisi.',
            'accession_no.max' => 'Accession No maksimal 64 karakter.',
        ]);

        $accession = trim($data['accession_no']);

        $radiologyLog = ResponseRadiologiSatuSehat::where('accession_no', $accession)->first();
        if ($radiologyLog && trim((string) $radiologyLog->imaging_study_id) !== '') {
            return $this->respond(
                $request,
                false,
                'Accession No ' . $accession . ' sudah memiliki Imaging Study ID di SATUSEHAT, tidak dikirim ulang.',
                null,
                422
            );
        }

        try {
            $study = $lookup->findByAccession($accession);
        } catch (\Throwable $e) {
            Log::error('DICOM forward lookup gagal', [
                'accession_no' => $accession,
                'error' => $e->getMessage(),
            ]);

            return $this->respond($request, false, 'Gagal mengambil data studi dari PACS: ' . $e->getMessage(), null, 422);
        }

        if (!$study['found']) {
            return $this->respond(
                $request,
                false,
                'Accession No ' . $accession . ' tidak ditemukan di PACS. ' . $study['message'],
                null,
                422
            );
        }

        $log = DicomForwardLog::create([
            'user_id' => $request->user() ? $request->user()->id : null,
            'accession_no' => $accession,
            'patient_name' => $study['patient_name'],
            'modality' => $study['modality'],
            'study_instance_uid' => $study['study_instance_uid'],
            'destination_aet' => config('dicom.move_destination_aet'),
            'status' => 'queued',
        ]);

        if (config('dicom.queue')) {
            SendStudyToDicomRouter::dispatch($log->id)->onQueue(config('dicom.queue_name', 'dicom'));

            return $this->respond(
                $request,
                true,
                'Permintaan kirim studi accession ' . $accession . ' ke ' . $log->destination_aet . ' sudah masuk antrean.',
                $log
            );
        }

        set_time_limit(0);
        try {
            SendStudyToDicomRouter::dispatchNow($log->id);
        } catch (\Throwable $e) {
            Log::error('DICOM forward error', [
                'log_id' => $log->id,
                'error' => $e->getMessage(),
            ]);
        }
        $log->refresh();

        if ($log->status === 'success') {
            return $this->respond(
                $request,
                true,
                'Studi accession ' . $accession . ' berhasil dikirim ke ' . $log->destination_aet
                    . ' (completed: ' . $log->completed . ', failed: ' . $log->failed . ').',
                $log
            );
        }

        return $this->respond(
            $request,
            false,
            'Gagal mengirim studi accession ' . $accession . ' ke ' . $log->destination_aet . ': '
                . ($log->error_message ?: 'status ' . $log->c_move_status),
            $log,
            422
        );
    }

    public function status(DicomForwardLog $log)
    {
        return response()->json([
            'id' => $log->id,
            'status' => $log->status,
            'status_label' => $this->statusLabel($log->status),
            'c_move_status' => $log->c_move_status,
            'completed' => (int) $log->completed,
            'failed' => (int) $log->failed,
            'warning' => (int) $log->warning,
            'error_message' => $log->error_message,
        ]);
    }

    protected function respond(Request $request, $success, $message, $log = null, $statusCode = 200)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'success' => $success,
                'message' => $message,
                'log' => $log,
            ], $statusCode);
        }

        $query = array_filter($request->only('tanggal'), function ($value) {
            return $value !== null && $value !== '';
        });

        $redirect = redirect()->route('satuSehat.radiologi', $query);

        if ($success) {
            return $redirect->with('sukses', $message);
        }

        return $redirect->with('error', $message)->withInput();
    }

    protected function statusLabel($status)
    {
        $labels = [
            'queued' => 'Queued',
            'running' => 'Running',
            'success' => 'Success',
            'failed' => 'Failed',
        ];

        return isset($labels[$status]) ? $labels[$status] : ucfirst($status);
    }
}
