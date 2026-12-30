<?php

namespace App\Services\Dicom;

use InvalidArgumentException;
use RuntimeException;

/**
 * DICOM C-MOVE SCU sederhana via socket PHP (tanpa extension tambahan).
 * Mengirim perintah C-MOVE (level STUDY) ke Q/R SCP PACS dengan
 * Move Destination tertentu, lalu menunggu C-MOVE-RSP final.
 */
class DicomMoveScu
{
    private const APP_CONTEXT = '1.2.840.10008.3.1.1.1';
    private const MOVE_SOP_CLASS = '1.2.840.10008.5.1.4.1.2.2.2';
    private const IMPLICIT_VR_LE = '1.2.840.10008.1.2';
    private const IMPLEMENTATION_UID = '1.2.826.0.1.3680043.8.498.1';

    private const C_MOVE_RQ = 0x0021;
    private const C_MOVE_RSP = 0x8021;
    private const STATUS_PENDING = 0xFF00;

    private $host;
    private $port;
    private $calledAet;
    private $callingAet;
    private $moveDestinationAet;
    private $timeout;

    public function __construct(
        string $host,
        int $port,
        string $calledAet,
        string $callingAet,
        string $moveDestinationAet,
        int $timeout = 120
    ) {
        $this->host = $host;
        $this->port = $port;
        $this->calledAet = $calledAet;
        $this->callingAet = $callingAet;
        $this->moveDestinationAet = $moveDestinationAet;
        $this->timeout = $timeout;
    }

    /**
     * @return array{status:int, status_hex:string, completed:int, failed:int, warning:int, remaining:int, error_comment:?string, success:bool}
     */
    public function moveStudy(string $studyInstanceUid): array
    {
        if (!preg_match('/^[0-9]+(\.[0-9]+)*$/', $studyInstanceUid) || strlen($studyInstanceUid) > 64) {
            throw new InvalidArgumentException('StudyInstanceUID tidak valid');
        }

        foreach ([$this->calledAet, $this->callingAet, $this->moveDestinationAet] as $aet) {
            if (strlen($aet) < 1 || strlen($aet) > 16) {
                throw new InvalidArgumentException('AE Title harus 1-16 karakter: ' . $aet);
            }
        }

        $fp = $this->connect();

        try {
            $this->writeAll($fp, $this->buildAssociateRq());

            list($type, $body) = $this->readPdu($fp);
            if ($type === 0x03) {
                throw new RuntimeException('Association ditolak oleh PACS');
            }
            if ($type !== 0x02) {
                throw new RuntimeException(sprintf('Respons asosiasi tidak dikenali (PDU 0x%02X)', $type));
            }

            $this->assertPresentationContextAccepted($body);

            $this->writeAll($fp, $this->buildMoveRequest($studyInstanceUid));

            $result = $this->readMoveResponses($fp);
            $this->release($fp);

            return $result;
        } finally {
            @fclose($fp);
        }
    }

    private function buildAssociateRq(): string
    {
        $variable = $this->item(0x10, $this->uid(self::APP_CONTEXT));

        $presentationContext = chr(1) . str_repeat("\0", 3)
            . $this->item(0x30, $this->uid(self::MOVE_SOP_CLASS))
            . $this->item(0x40, $this->uid(self::IMPLICIT_VR_LE));
        $variable .= $this->item(0x20, $presentationContext);

        $userInfo = $this->item(0x51, pack('N', 16384))
            . $this->item(0x52, $this->uid(self::IMPLEMENTATION_UID))
            . $this->item(0x55, 'LARAVEL_MOVE');
        $variable .= $this->item(0x50, $userInfo);

        $fixed = pack('nn', 1, 0)
            . $this->fixedAe($this->calledAet)
            . $this->fixedAe($this->callingAet)
            . str_repeat("\0", 32);

        return $this->pdu(0x01, $fixed . $variable);
    }

    private function assertPresentationContextAccepted(string $body): void
    {
        if (strlen($body) < 68) {
            throw new RuntimeException('A-ASSOCIATE-AC tidak valid');
        }

        $offset = 68;
        $length = strlen($body);
        $accepted = false;
        $results = [];

        while ($offset + 4 <= $length) {
            $type = ord($body[$offset]);
            $itemLength = unpack('n', substr($body, $offset + 2, 2))[1];
            $itemBody = substr($body, $offset + 4, $itemLength);
            $offset += 4 + $itemLength;

            if ($type === 0x21 && strlen($itemBody) >= 4) {
                $result = ord($itemBody[2]);
                $results[] = $result;
                if ($result === 0) {
                    $accepted = true;
                }
            }
        }

        if (!$accepted) {
            throw new RuntimeException('Presentation context ditolak (result: ' . implode(',', $results) . ')');
        }
    }

    private function buildMoveRequest(string $studyInstanceUid): string
    {
        $commandRest = $this->element(0x0000, 0x0002, $this->uid(self::MOVE_SOP_CLASS))
            . $this->element(0x0000, 0x0100, pack('v', self::C_MOVE_RQ))
            . $this->element(0x0000, 0x0110, pack('v', 1))
            . $this->element(0x0000, 0x0600, $this->evenSpace($this->moveDestinationAet))
            . $this->element(0x0000, 0x0700, pack('v', 0))
            . $this->element(0x0000, 0x0800, pack('v', 0x0102));

        $command = $this->element(0x0000, 0x0000, pack('V', strlen($commandRest))) . $commandRest;

        $dataset = $this->element(0x0008, 0x0052, $this->evenSpace('STUDY'))
            . $this->element(0x0020, 0x000D, $this->uid($studyInstanceUid));

        $commandPdv = chr(1) . chr(0x03) . $command;
        $datasetPdv = chr(1) . chr(0x02) . $dataset;

        $body = pack('N', strlen($commandPdv)) . $commandPdv
            . pack('N', strlen($datasetPdv)) . $datasetPdv;

        return $this->pdu(0x04, $body);
    }

    /**
     * @return array{status:int, status_hex:string, completed:int, failed:int, warning:int, remaining:int, error_comment:?string, success:bool}
     */
    private function readMoveResponses($fp): array
    {
        $commandBuffer = '';
        $deadline = microtime(true) + $this->timeout;

        while (microtime(true) < $deadline) {
            list($type, $body) = $this->readPdu($fp);

            if ($type === 0x04) {
                $offset = 0;
                $length = strlen($body);

                while ($offset + 4 <= $length) {
                    $itemLength = unpack('N', substr($body, $offset, 4))[1];
                    if ($itemLength < 2 || $offset + 4 + $itemLength > $length) {
                        break;
                    }

                    $messageControl = ord($body[$offset + 5]);
                    $fragment = substr($body, $offset + 6, $itemLength - 2);
                    $offset += 4 + $itemLength;

                    // Hanya proses PDV command (bit 1 = 0x02), abaikan dataset.
                    if (($messageControl & 0x02) === 0) {
                        continue;
                    }

                    $commandBuffer .= $fragment;
                    if (($messageControl & 0x01) === 0) {
                        continue;
                    }

                    $fields = $this->parseCommand($commandBuffer);
                    $commandBuffer = '';

                    $commandField = $this->us($fields, '0000,0100');
                    $status = $this->us($fields, '0000,0900');

                    if ($commandField !== self::C_MOVE_RSP) {
                        continue;
                    }

                    if ($status !== self::STATUS_PENDING) {
                        $result = [
                            'status' => $status,
                            'status_hex' => sprintf('0x%04X', $status),
                            'completed' => $this->us($fields, '0000,1021'),
                            'failed' => $this->us($fields, '0000,1022'),
                            'warning' => $this->us($fields, '0000,1023'),
                            'remaining' => $this->us($fields, '0000,1020'),
                            'error_comment' => isset($fields['0000,0902']) ? trim($fields['0000,0902']) : null,
                        ];
                        $result['success'] = $status === 0x0000 && $result['failed'] === 0 && $result['completed'] > 0;

                        return $result;
                    }
                }
            } elseif ($type === 0x05) {
                $this->writeAll($fp, $this->pdu(0x06, str_repeat("\0", 4)));
                throw new RuntimeException('PACS meminta release sebelum C-MOVE selesai');
            } elseif ($type === 0x07) {
                throw new RuntimeException('Association di-abort oleh PACS');
            }
        }

        throw new RuntimeException('Timeout menunggu C-MOVE-RSP final');
    }

    private function parseCommand(string $command): array
    {
        $fields = [];
        $offset = 0;
        $length = strlen($command);

        while ($offset + 8 <= $length) {
            $u = unpack('vgroup/velement/Vlength', substr($command, $offset, 8));
            $valueLength = $u['length'];

            if ($offset + 8 + $valueLength > $length) {
                break;
            }

            $key = sprintf('%04X,%04X', $u['group'], $u['element']);
            $fields[$key] = substr($command, $offset + 8, $valueLength);
            $offset += 8 + $valueLength;
        }

        return $fields;
    }

    private function us(array $fields, string $key): int
    {
        if (!isset($fields[$key]) || strlen($fields[$key]) < 2) {
            return 0;
        }

        return unpack('v', substr($fields[$key], 0, 2))[1];
    }

    private function connect()
    {
        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client(
            sprintf('tcp://%s:%d', $this->host, $this->port),
            $errno,
            $errstr,
            $this->timeout
        );

        if ($fp === false) {
            throw new RuntimeException(
                sprintf('Gagal connect ke PACS %s:%d (%s)', $this->host, $this->port, $errstr ?: 'unknown')
            );
        }

        stream_set_timeout($fp, $this->timeout);

        return $fp;
    }

    private function readPdu($fp): array
    {
        $header = $this->readExact($fp, 6);
        $u = unpack('Ctype/Creserved/Nlength', $header);

        return [$u['type'], $this->readExact($fp, $u['length'])];
    }

    private function readExact($fp, int $length): string
    {
        $buffer = '';
        $deadline = microtime(true) + $this->timeout;

        while (strlen($buffer) < $length) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Timeout membaca data dari PACS');
            }

            $chunk = @fread($fp, $length - strlen($buffer));
            if ($chunk === false) {
                throw new RuntimeException('Gagal membaca data dari PACS');
            }
            if ($chunk === '') {
                $meta = stream_get_meta_data($fp);
                if (!empty($meta['eof'])) {
                    throw new RuntimeException('Koneksi ditutup oleh PACS');
                }
                if (!empty($meta['timed_out'])) {
                    throw new RuntimeException('Timeout membaca data dari PACS');
                }
                usleep(1000);
                continue;
            }

            $buffer .= $chunk;
        }

        return $buffer;
    }

    private function writeAll($fp, string $data): void
    {
        $written = 0;
        $total = strlen($data);
        $deadline = microtime(true) + $this->timeout;

        while ($written < $total) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Timeout mengirim data ke PACS');
            }

            $n = @fwrite($fp, substr($data, $written));
            if ($n === false || $n === 0) {
                $meta = stream_get_meta_data($fp);
                if (!empty($meta['timed_out'])) {
                    throw new RuntimeException('Timeout mengirim data ke PACS');
                }
                throw new RuntimeException('Gagal mengirim data ke PACS');
            }

            $written += $n;
        }
    }

    private function release($fp): void
    {
        try {
            $this->writeAll($fp, $this->pdu(0x05, str_repeat("\0", 4)));
            $this->readPdu($fp);
        } catch (\Throwable $e) {
            // release bersifat best effort
        }
    }

    private function element(int $group, int $element, string $value): string
    {
        return pack('vvV', $group, $element, strlen($value)) . $value;
    }

    private function item(int $type, string $body): string
    {
        return pack('CCn', $type, 0, strlen($body)) . $body;
    }

    private function pdu(int $type, string $body): string
    {
        return pack('CCN', $type, 0, strlen($body)) . $body;
    }

    private function uid(string $value): string
    {
        return (strlen($value) % 2) ? $value . "\0" : $value;
    }

    private function evenSpace(string $value): string
    {
        return (strlen($value) % 2) ? $value . ' ' : $value;
    }

    private function fixedAe(string $aet): string
    {
        return str_pad($aet, 16, ' ');
    }
}
