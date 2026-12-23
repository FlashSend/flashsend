<?php

namespace App\Services;

use App\Support\PrimaryInstallation;
use Aws\S3\S3Client;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;

/**
 * Operazioni S3 di basso livello su Cloudflare R2 che Flysystem non espone:
 * multipart upload e URL presigned per singola parte.
 *
 * Nessun metodo legge o scrive byte del file: sono solo chiamate di controllo
 * (create/complete/abort/head) o firme locali di URL (nessuna rete).
 */
class R2Multipart
{
    public function __construct(private readonly ?string $disk = null) {}

    private function adapter(): AwsS3V3Adapter
    {
        /** @var AwsS3V3Adapter $adapter */
        $adapter = Storage::disk($this->disk ?? config('filedrop.disk'));

        return $adapter;
    }

    private function client(): S3Client
    {
        return $this->adapter()->getClient();
    }

    private function bucket(): string
    {
        return $this->adapter()->getConfig()['bucket'];
    }

    /** Avvia il multipart upload e restituisce l'UploadId di R2. */
    public function create(string $key): string
    {
        $result = $this->client()->createMultipartUpload([
            'Bucket' => $this->bucket(),
            'Key' => $key,
            // Il contenuto è cifrato: per R2 è solo una sequenza di byte opachi.
            'ContentType' => 'application/octet-stream',
        ]);

        return $result['UploadId'];
    }

    /**
     * URL PUT firmato per una singola parte (firma locale, nessuna chiamata di rete).
     *
     * Con $contentLength la dimensione esatta della parte entra nella firma:
     * R2 rifiuta (403) un corpo più grande o più piccolo di quello dichiarato.
     */
    public function presignPart(string $key, string $uploadId, int $partNumber, int $ttlMinutes, ?int $contentLength = null): string
    {
        $client = $this->client();
        $params = [
            'Bucket' => $this->bucket(),
            'Key' => $key,
            'UploadId' => $uploadId,
            'PartNumber' => $partNumber,
        ];

        if ($contentLength === null) {
            $command = $client->getCommand('UploadPart', $params);

            return (string) $client->createPresignedRequest($command, "+{$ttlMinutes} minutes")->getUri();
        }

        $command = $client->getCommand('UploadPart', $params + ['ContentLength' => $contentLength]);

        // Stessa preparazione di S3Client::createPresignedRequest, ma con un firmatario
        // che include Content-Length negli header firmati.
        $list = $command->getHandlerList();
        $list->remove('signer');
        $list->remove('s3.checksum');
        $request = \Aws\serialize($command);

        $signer = new LengthSigningS3SignatureV4('s3', $client->getConfig('signing_region') ?: $client->getRegion());

        return (string) $signer->presign($request, $client->getCredentials()->wait(), "+{$ttlMinutes} minutes")->getUri();
    }

    /**
     * Chiude il multipart upload.
     *
     * @param  array<int, array{PartNumber:int, ETag:string}>  $parts  ordinate per PartNumber
     */
    public function complete(string $key, string $uploadId, array $parts): void
    {
        $this->client()->completeMultipartUpload([
            'Bucket' => $this->bucket(),
            'Key' => $key,
            'UploadId' => $uploadId,
            'MultipartUpload' => ['Parts' => $parts],
        ]);
    }

    /** Annulla il multipart upload: R2 elimina le parti già caricate (che altrimenti si pagano). */
    public function abort(string $key, string $uploadId): void
    {
        PrimaryInstallation::ensureCanDelete();
        $this->client()->abortMultipartUpload([
            'Bucket' => $this->bucket(),
            'Key' => $key,
            'UploadId' => $uploadId,
        ]);
    }

    /**
     * Byte già caricati in un multipart non ancora completato (ListParts, nessun byte trasferito).
     * Serve a capire se un upload sta andando avanti o è fermo.
     */
    public function uploadedBytes(string $key, string $uploadId): int
    {
        return array_sum(array_column($this->listParts($key, $uploadId), 'Size'));
    }

    /**
     * Parti già caricate in un multipart non ancora completato (ListParts): per riprendere un upload
     * basta caricare quelle che mancano.
     *
     * @return array<int, array{PartNumber:int, ETag:string, Size:int, Modified:?int}>
     */
    public function listParts(string $key, string $uploadId): array
    {
        $client = $this->client();
        $parts = [];
        $marker = null;

        do {
            $result = $client->listParts(array_filter([
                'Bucket' => $this->bucket(),
                'Key' => $key,
                'UploadId' => $uploadId,
                'MaxParts' => 1000,
                'PartNumberMarker' => $marker,
            ], fn ($v) => $v !== null));

            foreach ($result['Parts'] ?? [] as $part) {
                $parts[] = ['PartNumber' => (int) $part['PartNumber'], 'ETag' => (string) $part['ETag'], 'Size' => (int) ($part['Size'] ?? 0),
                    'Modified' => isset($part['LastModified']) ? strtotime((string) $part['LastModified']) : null]; // ora della parte (admin: ultimo progresso)
            }

            $marker = $result['NextPartNumberMarker'] ?? null;
        } while (! empty($result['IsTruncated']) && $marker !== null);

        return $parts;
    }

    /**
     * Oggetti sotto un prefisso, una pagina (max 1000) alla volta.
     *
     * @return \Generator<int, array<int, array{key:string, size:int, modified:int}>>
     */
    public function listObjects(string $prefix): \Generator
    {
        $token = null;
        do {
            $result = $this->client()->listObjectsV2(array_filter(['Bucket' => $this->bucket(), 'Prefix' => $prefix, 'ContinuationToken' => $token]));
            yield array_map(fn ($o) => ['key' => (string) $o['Key'], 'size' => (int) $o['Size'], 'modified' => strtotime((string) $o['LastModified'])], $result['Contents'] ?? []);
            $token = $result['NextContinuationToken'] ?? null;
        } while ($token);
    }

    /**
     * Upload multipart aperti sotto un prefisso, una pagina alla volta.
     *
     * @return \Generator<int, array<int, array{key:string, upload_id:string, initiated:int}>>
     */
    public function listMultipartUploads(string $prefix): \Generator
    {
        $keyMarker = $idMarker = null;
        do {
            $result = $this->client()->listMultipartUploads(array_filter(['Bucket' => $this->bucket(), 'Prefix' => $prefix, 'KeyMarker' => $keyMarker, 'UploadIdMarker' => $idMarker]));
            yield array_map(fn ($u) => ['key' => (string) $u['Key'], 'upload_id' => (string) $u['UploadId'], 'initiated' => strtotime((string) $u['Initiated'])], $result['Uploads'] ?? []);
            $keyMarker = $result['NextKeyMarker'] ?? null;
            $idMarker = $result['NextUploadIdMarker'] ?? null;
        } while (! empty($result['IsTruncated']) && $keyMarker);
    }

    /** Dimensione dell'oggetto con una HEAD (zero byte trasferiti), null se non esiste. */
    public function size(string $key): ?int
    {
        $adapter = $this->adapter();

        return $adapter->exists($key) ? $adapter->size($key) : null;
    }

    /**
     * Copia un oggetto dentro il bucket: i byte restano su R2 e non passano da questo server.
     * Una singola copia arriva a 5 GiB, quindi oltre $partSize si copia a parti (UploadPartCopy).
     */
    public function copy(string $from, string $to, int $size, int $partSize = 268435456): void
    {
        $client = $this->client();
        $bucket = $this->bucket();
        $source = $bucket.'/'.implode('/', array_map('rawurlencode', explode('/', $from)));

        if ($size <= $partSize) {
            $client->copyObject(['Bucket' => $bucket, 'Key' => $to, 'CopySource' => $source]);

            return;
        }

        $uploadId = $this->create($to);

        try {
            $parts = [];
            for ($n = 1, $start = 0; $start < $size; $n++, $start += $partSize) {
                $result = $client->uploadPartCopy([
                    'Bucket' => $bucket,
                    'Key' => $to,
                    'UploadId' => $uploadId,
                    'PartNumber' => $n,
                    'CopySource' => $source,
                    'CopySourceRange' => sprintf('bytes=%d-%d', $start, min($start + $partSize, $size) - 1),
                ]);
                $parts[] = ['PartNumber' => $n, 'ETag' => $result['CopyPartResult']['ETag']];
            }
            $this->complete($to, $uploadId, $parts);
        } catch (\Throwable $e) {
            try {
                $this->abort($to, $uploadId);
            } catch (\Throwable) {
                // Ci pensa la lifecycle rule "abort incomplete multipart".
            }

            throw $e;
        }
    }

    public function delete(string $key): void
    {
        PrimaryInstallation::ensureCanDelete();
        $this->adapter()->delete($key);
    }

    /** URL GET firmato per il download. */
    public function presignGet(string $key, int $ttlMinutes, array $options = []): string
    {
        return $this->adapter()->temporaryUrl($key, now()->addMinutes($ttlMinutes), $options);
    }
}
