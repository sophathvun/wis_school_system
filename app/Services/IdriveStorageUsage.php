<?php

namespace App\Services;

use Illuminate\Support\Facades\{Cache, Storage};
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/** Lists current object sizes only, one page per request. Never reads or changes object contents. */
class IdriveStorageUsage
{
    public function overview(): array
    {
        $scope = $this->scope();
        $last = $scope ? Cache::get('idrive-usage:last:'.$scope) : null;
        return $this->present(is_array($last) ? $last : [], $scope !== null);
    }

    public function page(int $userId, ?string $token = null): array
    {
        $scope = $this->scope();
        if (!$scope || $userId < 1) throw new RuntimeException('Cloud storage usage is unavailable.');
        if ($token !== null && !preg_match('/^[A-Za-z0-9]{40}$/D', $token)) throw new InvalidArgumentException('Invalid scan. Start again.');
        $fresh = $token === null;
        $token ??= Str::random(40);
        $cacheKey = 'idrive-usage:scan:'.$token;
        $lock = Cache::lock($cacheKey.':lock', 45);
        if (!$lock->get()) throw new InvalidArgumentException('A calculation is already running. Please retry.');
        try {
            $state = $fresh ? ['owner' => $userId, 'scope' => $scope, 'bytes' => 0, 'objects' => 0, 'pages' => 0,
                'next' => null, 'complete' => false] : Cache::get($cacheKey);
            if (!is_array($state) || $state['owner'] !== $userId || $state['scope'] !== $scope) {
                throw new InvalidArgumentException('Calculation expired or storage changed. Start again.');
            }
            if (!$state['complete']) {
                $result = $this->listPage($state['next']);
                $contents = $result['Contents'] ?? [];
                if (!is_array($contents) || count($contents) > 1000) throw new RuntimeException('Invalid cloud listing.');
                foreach ($contents as $object) {
                    $size = $object['Size'] ?? null;
                    // S3 SDK versions may decode XML long values as decimal strings.
                    if (is_string($size) && preg_match('/^[0-9]+$/D', $size)) {
                        $decimal = ltrim($size, '0');
                        $decimal = $decimal === '' ? '0' : $decimal;
                        $maximum = (string) PHP_INT_MAX;
                        if (strlen($decimal) > strlen($maximum)
                            || (strlen($decimal) === strlen($maximum) && strcmp($decimal, $maximum) > 0)) {
                            throw new RuntimeException('Invalid cloud object size.');
                        }
                        $size = (int) $decimal;
                    }
                    if (!is_int($size) || $size < 0 || $size > PHP_INT_MAX - $state['bytes']) throw new RuntimeException('Invalid cloud object size.');
                    $state['bytes'] += $size; ++$state['objects'];
                }
                if (!array_key_exists('IsTruncated', $result)) throw new RuntimeException('Cloud listing completion is missing.');
                $truncated = $result['IsTruncated'];
                if (!is_bool($truncated)) throw new RuntimeException('Invalid cloud listing state.');
                $next = $truncated ? ($result['NextContinuationToken'] ?? null) : null;
                if ($truncated && (!is_string($next) || $next === '' || strlen($next) > 8192 || $next === $state['next'])) throw new RuntimeException('Invalid cloud listing cursor.');
                if ($this->scope() !== $scope) throw new InvalidArgumentException('Storage changed. Start again.');
                ++$state['pages']; $state['next'] = $next; $state['complete'] = !$truncated;
                if ($state['complete']) {
                    $state['measured_at'] = now()->toIso8601String();
                    Cache::forever('idrive-usage:last:'.$scope, array_intersect_key($state, array_flip(['bytes', 'objects', 'measured_at'])));
                }
                Cache::put($cacheKey, $state, now()->addMinutes(15));
            }
            return $this->present($state, true) + ['scan' => $token, 'complete' => $state['complete'], 'pages' => $state['pages']];
        } finally { $lock->release(); }
    }

    protected function listPage(?string $continuation): array
    {
        $disk = Storage::disk('idrive_documents');
        if (!method_exists($disk, 'getClient')) throw new RuntimeException('S3 storage adapter unavailable.');
        $options = ['Bucket' => config('filesystems.disks.idrive_documents.bucket'), 'MaxKeys' => 1000,
            '@http' => ['timeout' => 20, 'connect_timeout' => 5]];
        if ($continuation !== null) $options['ContinuationToken'] = $continuation;
        return $disk->getClient()->listObjectsV2($options)->toArray();
    }

    private function scope(): ?string
    {
        $disk = config('filesystems.disks.idrive_documents', []);
        foreach (['key', 'secret', 'region', 'bucket', 'endpoint'] as $field) if (blank($disk[$field] ?? null)) return null;
        return hash('sha256', json_encode([$disk['endpoint'], $disk['bucket'], $disk['region'], $disk['key'], $disk['secret']], JSON_THROW_ON_ERROR));
    }

    private function present(array $state, bool $configured): array
    {
        $rawLimit = (string) config('backups.idrive_storage_limit_bytes', '');
        $limit = ctype_digit($rawLimit) && (int) $rawLimit > 0 && (string) (int) $rawLimit === $rawLimit ? (int) $rawLimit : null;
        $bytes = $state['bytes'] ?? null;
        return ['configured' => $configured, 'bytes' => $bytes, 'objects' => $state['objects'] ?? null,
            'limit' => $limit, 'available' => $limit !== null && $bytes !== null ? max(0, $limit - $bytes) : null,
            'used_percent' => $limit !== null && $bytes !== null ? round($bytes / $limit * 100, 1) : null,
            'measured_at' => $state['measured_at'] ?? null];
    }
}
