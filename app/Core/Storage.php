<?php
declare(strict_types=1);

namespace App\Core;

use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;

/**
 * File storage behind Flysystem. Each attachment row records its disk, so switching `storage.driver`
 * to s3 later only affects new uploads; existing local files keep working.
 */
final class Storage
{
    private static array $disks = [];

    public static function defaultDisk(): string
    {
        return (string) setting('storage.driver', 'local');
    }

    public static function disk(?string $name = null): Filesystem
    {
        $name ??= self::defaultDisk();
        return self::$disks[$name] ??= match ($name) {
            'local' => new Filesystem(new LocalFilesystemAdapter(BASE_PATH . '/storage/uploads')),
            's3' => self::s3(),
            default => throw new \RuntimeException("Unknown storage disk [$name]"),
        };
    }

    private static function s3(): Filesystem
    {
        $adapter = 'League\\Flysystem\\AwsS3V3\\AwsS3V3Adapter';
        if (!class_exists($adapter)) {
            throw new \RuntimeException('S3 storage needs `composer require league/flysystem-aws-s3-v3`.');
        }
        $config = [
            'version' => 'latest',
            'region' => (string) setting('storage.s3.region', ''),
            'credentials' => ['key' => (string) setting('storage.s3.key', ''), 'secret' => (string) setting('storage.s3.secret', '')],
        ];
        if ($endpoint = (string) setting('storage.s3.endpoint', '')) {
            $config['endpoint'] = $endpoint;
            $config['use_path_style_endpoint'] = true;
        }
        $client = new \Aws\S3\S3Client($config);
        return new Filesystem(new $adapter($client, (string) setting('storage.s3.bucket', ''), (string) setting('storage.s3.prefix', '')));
    }
}
