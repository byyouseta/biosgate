<?php

namespace App\Console\Commands;

use App\Services\Dicom\DicomAutoForwarder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AutoForwardDicom extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'dicom:auto-forward
                            {--days= : Batasi log radiologi N hari terakhir (0 = semua, default dari config)}
                            {--limit= : Maksimal accession yang diproses sekali jalan}
                            {--accession= : Proses hanya accession tertentu}
                            {--force : Tetap jalankan walau DICOM_AUTO_FORWARD=false}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cek PACS untuk log radiologi yang sudah memiliki Service Request, lalu kirim DICOM ke DCM Router bila studi sudah tersedia';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(DicomAutoForwarder $forwarder)
    {
        if (!$forwarder->isEnabled() && !$this->option('force')) {
            $this->info('Pengiriman DICOM otomatis nonaktif (DICOM_AUTO_FORWARD=false).');

            return 0;
        }

        if ($this->option('force')) {
            config(['dicom.auto_forward' => true]);
        }

        $days = $this->option('days');
        $days = ($days === null || $days === '')
            ? (int) config('dicom.auto_lookback_days', 7)
            : (int) $days;

        $limit = $this->option('limit');
        $limit = ($limit === null || $limit === '')
            ? (int) config('dicom.auto_batch_limit', 100)
            : (int) $limit;
        $limit = $limit > 0 ? $limit : 100;

        $query = DB::table('response_radiologi_satu_sehats')
            ->whereNotNull('service_request_id')
            ->where('service_request_id', '<>', '')
            ->whereNotNull('accession_no')
            ->where('accession_no', '<>', '')
            ->where(function ($q) {
                $q->whereNull('imaging_study_id')
                    ->orWhere('imaging_study_id', '');
            })
            ->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('dicom_forward_logs')
                    ->whereColumn('dicom_forward_logs.accession_no', 'response_radiologi_satu_sehats.accession_no')
                    ->whereIn('dicom_forward_logs.status', ['queued', 'running', 'success']);
            });

        if ($days > 0) {
            $query->where('updated_at', '>=', now()->subDays($days));
        }

        if ($this->option('accession')) {
            $query->where('accession_no', $this->option('accession'));
        }

        $accessions = $query->orderBy('updated_at', 'asc')
            ->limit($limit)
            ->pluck('accession_no')
            ->unique()
            ->values();

        if ($accessions->isEmpty()) {
            $this->info('Tidak ada log radiologi dengan Service Request yang perlu diproses.');

            return 0;
        }

        $counts = [
            'sent' => 0,
            'queued' => 0,
            'failed' => 0,
            'not_found' => 0,
            'skipped' => 0,
            'error' => 0,
        ];

        foreach ($accessions as $accession) {
            $result = $forwarder->forwardIfEligible($accession);

            $status = $result['status'];
            if (in_array($status, ['sent', 'queued', 'failed', 'not_found', 'error'], true)) {
                $counts[$status]++;
            } else {
                $counts['skipped']++;
            }

            if ($this->output->isVerbose()) {
                $this->line($accession . ' -> ' . $status . ': ' . $result['message']);
            }
        }

        $this->info(sprintf(
            'Selesai: %d diproses (terkirim=%d, antrean=%d, gagal=%d, belum ada di PACS=%d, dilewati=%d, error=%d).',
            $accessions->count(),
            $counts['sent'],
            $counts['queued'],
            $counts['failed'],
            $counts['not_found'],
            $counts['skipped'],
            $counts['error']
        ));

        return 0;
    }
}
