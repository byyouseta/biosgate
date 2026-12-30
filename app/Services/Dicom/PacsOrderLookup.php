<?php

namespace App\Services\Dicom;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

/**
 * Mengambil StudyInstanceUID dari API PACS FreedomNano berdasarkan Accession No.
 * Endpoint sama dengan yang dipakai RadiologiController::checkPacs().
 */
class PacsOrderLookup
{
    public function findByAccession($accession)
    {
        $baseUrl = rtrim((string) config('dicom.api_url'), '/');
        if ($baseUrl === '') {
            throw new RuntimeException('URL API PACS belum dikonfigurasi (URL_APIPACS).');
        }

        $timeout = (float) config('dicom.api_timeout', 15);

        $client = new Client([
            'base_uri' => $baseUrl . '/freedomorderapi/api/v1/',
            'timeout' => $timeout,
            'connect_timeout' => $timeout,
        ]);

        try {
            $response = $client->request('GET', 'order', [
                'query' => ['accessionNo' => $accession],
            ]);
        } catch (GuzzleException $e) {
            throw new RuntimeException('Gagal menghubungi API PACS FreedomNano: ' . $e->getMessage(), 0, $e);
        }

        $body = json_decode((string) $response->getBody());
        $detail = null;
        if (is_object($body) && !empty($body->StudyDetails) && is_array($body->StudyDetails)) {
            $detail = $body->StudyDetails[0];
        }

        $uid = is_object($detail) && !empty($detail->StudyInstanceUid)
            ? trim((string) $detail->StudyInstanceUid)
            : null;

        if ($uid === null || $uid === '' || !preg_match('/^[0-9]+(\.[0-9]+)*$/', $uid)) {
            $message = is_object($detail) && !empty($detail->Message)
                ? trim((string) $detail->Message)
                : 'Accession Number tidak tersedia di PACS.';

            return [
                'found' => false,
                'study_instance_uid' => null,
                'patient_name' => is_object($detail) && isset($detail->PatientName) ? $detail->PatientName : null,
                'modality' => is_object($detail) && isset($detail->ModalityType) ? $detail->ModalityType : null,
                'message' => $message,
            ];
        }

        return [
            'found' => true,
            'study_instance_uid' => $uid,
            'patient_name' => isset($detail->PatientName) ? $detail->PatientName : null,
            'modality' => isset($detail->ModalityType) ? $detail->ModalityType : null,
            'message' => '',
        ];
    }
}
