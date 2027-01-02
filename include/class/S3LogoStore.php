<?php

use AsyncAws\S3\S3Client;

/** Biller logos kept in S3, or in storage that works like it (MinIO, R2, ...). */
class S3LogoStore
{
    private const TYPES = [
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
    ];

    private static ?S3Client $client = null;
    private static ?bool $s3Configured = null;

    public static function isConfigured(): bool
    {
        if (self::$s3Configured !== null) {
            return self::$s3Configured;
        }
        global $config;
        $enabled = trim((string)($config->s3->enabled ?? ''));
        $endpoint = trim((string)($config->s3->endpoint ?? ''));
        $key = trim((string)($config->s3->key ?? ''));
        $secret = trim((string)($config->s3->secret ?? ''));
        $bucket = trim((string)($config->s3->bucket ?? ''));
        self::$s3Configured = in_array(strtolower($enabled), ['true', '1', 'yes', 'on'])
            && $endpoint !== ''
            && $key !== ''
            && $secret !== ''
            && $bucket !== '';
        return self::$s3Configured;
    }

    private static function client(): S3Client
    {
        global $config;
        return self::$client ??= new S3Client([
            'accessKeyId'       => trim((string) $config->s3->key),
            'accessKeySecret'   => trim((string) $config->s3->secret),
            'region'            => trim((string) ($config->s3->region ?? '')) ?: 'us-east-1',
            'endpoint'          => trim((string) $config->s3->endpoint),
            'pathStyleEndpoint' => true,
        ]);
    }

    private static function bucket(): string
    {
        global $config;
        return trim((string) $config->s3->bucket);
    }

    /** Where a logo is kept: bucket and key. */
    private static function object(int $domain_id, string $filename): array
    {
        return ['Bucket' => self::bucket(), 'Key' => $domain_id . '/' . $filename];
    }

    /** Save a logo under a new name and return that name. Throws when the storage refuses it. */
    public static function upload(int $domain_id, string $tmpPath, string $originalName): ?string
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!self::isConfigured() || !isset(self::TYPES[$ext])) {
            return null;
        }
        $content = file_get_contents($tmpPath);
        if ($content === false) {
            return null;
        }
        $name = bin2hex(random_bytes(18)) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
        try {
            if (!self::client()->bucketExists(['Bucket' => self::bucket()])->isSuccess()) {
                self::client()->createBucket(['Bucket' => self::bucket()])->resolve();
            }
        } catch (\Throwable $e) {
            // The key may not be allowed to look at or create buckets. The upload shows whether it works.
            error_log('S3LogoStore bucket check: ' . $e->getMessage());
        }
        self::client()->putObject(self::object($domain_id, $name) + [
            'Body'        => $content,
            'ContentType' => self::TYPES[$ext],
        ])->resolve();
        return $name;
    }

    public static function delete(int $domain_id, string $filename): bool
    {
        if (!self::isConfigured()) {
            return false;
        }
        try {
            self::client()->deleteObject(self::object($domain_id, $filename))->resolve();
            return true;
        } catch (\Throwable $e) {
            error_log('S3LogoStore::delete error: ' . $e->getMessage());
            return false;
        }
    }

    public static function list(int $domain_id): array
    {
        if (!self::isConfigured()) {
            return [];
        }
        $prefix = $domain_id . '/';
        try {
            $files = [];
            foreach (self::client()->listObjectsV2(['Bucket' => self::bucket(), 'Prefix' => $prefix, 'Delimiter' => '/'])->getContents() as $item) {
                $files[] = basename((string) $item->getKey());
            }
            sort($files);
            return $files;
        } catch (\Throwable $e) {
            error_log('S3LogoStore::list error: ' . $e->getMessage());
            return [];
        }
    }

    /** @return resource|null */
    public static function getStream(int $domain_id, string $filename)
    {
        if (!self::isConfigured()) {
            return null;
        }
        try {
            return self::client()->getObject(self::object($domain_id, $filename))->getBody()->getContentAsResource();
        } catch (\Throwable $e) {
            error_log('S3LogoStore::getStream error: ' . $e->getMessage());
            return null;
        }
    }

    /** Copy a logo into the cache and return its path. Each upload has its own name, so a copy stays correct. */
    public static function localCopy(int $domain_id, string $filename): ?string
    {
        if (!preg_match('/^[a-f0-9]{36}\.(png|jpg|jpeg|gif|webp)$/i', $filename)) {
            return null;
        }
        $path = 'tmp/cache/logo_' . $domain_id . '_' . $filename;
        if (!is_file($path)) {
            $stream = self::getStream($domain_id, $filename);
            if (!is_resource($stream) || file_put_contents($path, $stream) === false) {
                return null;
            }
        }
        return $path;
    }

    public static function getMimeType(string $filename): ?string
    {
        return self::TYPES[strtolower(pathinfo($filename, PATHINFO_EXTENSION))] ?? null;
    }
}
