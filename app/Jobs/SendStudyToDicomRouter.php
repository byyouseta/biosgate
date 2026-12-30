<?php

namespace App\Jobs;

use App\DicomForwardLog;
use App\Services\Dicom\DicomMoveScu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendStudyToDicomRouter implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;
    public $timeout = 180;

    protected $logId;

    public function __construct($logId)
    {
        $this->logId = $logId;
        // Pastikan timeout worker lebih lama dari timeout C-MOVE
        $this->timeout = (int) config('dicom.timeout', 120) + 60;
    }

    public function handle(DicomMoveScu $client)
    {
        $log = DicomForwardLog::find($this->logId);
        if (!$log || $log->status === 'success') {
            return;
        }

        $log->status = 'running';
        $log->started_at = now();
        $log->error_message = null;
        $log->save();

        try {
            $result = $client->moveStudy($log->study_instance_uid);

            $log->status = $result['success'] ? 'success' : 'failed';
            $log->c_move_status = $result['status_hex'];
            $log->completed = $result['completed'];
            $log->failed = $result['failed'];
            $log->warning = $result['warning'];
            $log->remaining = $result['remaining'];
            if ($result['success']) {
                $log->error_message = null;
            } elseif ($result['status'] === 0x0000 && $result['completed'] === 0) {
                $log->error_message = 'Tidak ada instance yang terkirim (completed=0). StudyInstanceUID tidak ditemukan di PACS atau studi tidak memiliki instance.';
            } else {
                $log->error_message = $result['error_comment'] ?: sprintf(
                    'C-MOVE %s (completed=%d failed=%d warning=%d)',
                    $result['status_hex'],
                    $result['completed'],
                    $result['failed'],
                    $result['warning']
                );
            }
            $log->finished_at = now();
            $log->save();
        } catch (\Throwable $e) {
            $log->status = 'failed';
            $log->error_message = $e->getMessage();
            $log->finished_at = now();
            $log->save();

            Log::error('DICOM forward gagal', [
                'log_id' => $log->id,
                'accession_no' => $log->accession_no,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function failed(\Throwable $exception)
    {
        $log = DicomForwardLog::find($this->logId);
        if ($log && $log->status !== 'success') {
            $log->status = 'failed';
            $log->error_message = $exception->getMessage();
            $log->finished_at = now();
            $log->save();
        }
    }
}
