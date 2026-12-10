<?php
// File storage for capsule attachments. The rest of the app uses only these functions.

use Aws\S3\S3Client;

function storage_s3_client(): S3Client
{
    static $client = null;
    if ($client === null) {
        $region = config('AWS_REGION');
        if ($region === null) {
            throw new RuntimeException('AWS_REGION is not configured.');
        }

        $client = new S3Client(['region' => $region, 'version' => 'latest']);
    }
    return $client;
}

function storage_bucket(): string
{
    $bucket = config('S3_BUCKET');
    if ($bucket === null) {
        throw new RuntimeException('S3_BUCKET is not configured.');
    }
    return $bucket;
}

// Save an upload under an unguessable name in the bucket's uploads/ prefix.
function storage_save(array $uploadedFile, string $extension): string
{
    $storedName = bin2hex(random_bytes(16)) . '.' . $extension;
    $mime = mime_content_type($uploadedFile['tmp_name']);
    if ($mime === false) {
        $mime = 'application/octet-stream';
    }

    storage_s3_client()->putObject([
        'Bucket' => storage_bucket(),
        'Key' => 'uploads/' . $storedName,
        'SourceFile' => $uploadedFile['tmp_name'],
        'ContentType' => $mime,
    ]);

    return $storedName;
}

function storage_delete(?string $storedName): void
{
    if ($storedName === null || $storedName === '') {
        return;
    }

    storage_s3_client()->deleteObject([
        'Bucket' => storage_bucket(),
        'Key' => 'uploads/' . basename($storedName),
    ]);
}

// Redirect the authorized browser to a short-lived, signed S3 URL.
function storage_stream(string $storedName, string $mime, string $downloadName, string $disposition): void
{
    if (!in_array($disposition, ['inline', 'attachment'], true)) {
        throw new InvalidArgumentException('Invalid content disposition.');
    }

    // Preserve the original UTF-8 filename while keeping the fallback ASCII-safe.
    $asciiName = preg_replace('/[^A-Za-z0-9._ -]/', '_', basename($downloadName));
    $contentDisposition = sprintf(
        '%s; filename="%s"; filename*=UTF-8\'\'%s',
        $disposition,
        $asciiName,
        rawurlencode(basename($downloadName))
    );

    $command = storage_s3_client()->getCommand('GetObject', [
        'Bucket' => storage_bucket(),
        'Key' => 'uploads/' . basename($storedName),
        'ResponseContentType' => $mime,
        'ResponseContentDisposition' => $contentDisposition,
    ]);
    $request = storage_s3_client()->createPresignedRequest($command, '+5 minutes');

    header('Location: ' . (string) $request->getUri(), true, 302);
    exit;
}
