<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Scanned documents and files attached to any record (polymorphic: entity_type + entity_id).
 * Which permission guards which entity type is declared in module manifests:
 *   'attachments' => ['vendor' => ['view' => 'vendors.view', 'manage' => 'vendors.edit']]
 */
final class Attachments
{
    public const CATEGORIES = [
        'document' => 'Document',
        'scan' => 'Scanned paper',
        'commercial_register' => 'Commercial register',
        'tax_card' => 'Tax card',
        'photo' => 'Photo',
        'drawing' => 'Drawing',
        'contract' => 'Contract',
        'invoice' => 'Invoice',
        'other' => 'Other',
    ];

    public static function rules(string $entityType): array
    {
        $rules = Modules::collect('attachments')[$entityType] ?? null;
        if (!$rules) {
            throw new HttpException(400, "Attachments are not enabled for [$entityType].");
        }
        return $rules;
    }

    public static function canView(string $entityType): bool
    {
        return can(self::rules($entityType)['view']);
    }

    public static function canManage(string $entityType, ?int $entityId = null): bool
    {
        $rules = self::rules($entityType);
        return can($rules['manage']) && ($entityId === null || !isset($rules['can_manage']) || ($rules['can_manage'])($entityId));
    }

    public static function canDelete(string $entityType, int $entityId): bool
    {
        $rules = self::rules($entityType);
        return self::canManage($entityType, $entityId) && (!isset($rules['can_delete']) || ($rules['can_delete'])($entityId));
    }

    /** Modules can reject files on missing or deleted business records. */
    public static function assertRecord(string $entityType, int $entityId): void
    {
        $rules = self::rules($entityType);
        if (isset($rules['exists']) && !($rules['exists'])($entityId)) {
            throw new HttpException(404, 'Attachment record not found.');
        }
    }

    public static function forRecord(string $entityType, int $entityId): array
    {
        return DB::all(
            'SELECT a.*, u.name AS uploaded_by_name FROM attachments a LEFT JOIN users u ON u.id = a.uploaded_by
              WHERE a.entity_type = ? AND a.entity_id = ? AND a.deleted_at IS NULL ORDER BY a.id DESC',
            [$entityType, $entityId]
        );
    }

    public static function count(string $entityType, int $entityId, ?string $category = null): int
    {
        $sql = 'SELECT COUNT(*) FROM attachments WHERE entity_type = ? AND entity_id = ? AND deleted_at IS NULL';
        $params = [$entityType, $entityId];
        if ($category) {
            $sql .= ' AND category = ?';
            $params[] = $category;
        }
        return (int) DB::value($sql, $params);
    }

    /** Normalise $_FILES['field'] (single or multiple) into a list of file arrays. */
    public static function fromRequest(string $field): array
    {
        $f = $_FILES[$field] ?? null;
        if (!$f) {
            return [];
        }
        if (!is_array($f['name'])) {
            return $f['error'] === UPLOAD_ERR_NO_FILE ? [] : [$f];
        }
        $out = [];
        foreach ($f['name'] as $i => $name) {
            if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $out[] = ['name' => $name, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
        }
        return $out;
    }

    /**
     * Validate and store one uploaded file. Returns [attachmentId, warning|null].
     * @throws HttpException on invalid files
     */
    public static function store(array $file, string $entityType, int $entityId, string $category = 'document', ?string $note = null): array
    {
        return self::manageTransaction($entityType, $entityId, fn () => self::storeValidated($file, $entityType, $entityId, $category, $note));
    }

    /** Keep document mutations atomic with workflows that lock their owning record. */
    public static function manageTransaction(string $entityType, int $entityId, callable $write): mixed
    {
        return DB::transaction(function () use ($entityType, $entityId, $write) {
            $rules = self::rules($entityType);
            if (isset($rules['lock_manage'])) { ($rules['lock_manage'])($entityId); }
            if (!self::canManage($entityType, $entityId)) { throw new HttpException(403, 'You cannot change files on this record.'); }
            self::assertRecord($entityType, $entityId);
            return $write();
        });
    }

    private static function storeValidated(array $file, string $entityType, int $entityId, string $category, ?string $note): array
    {
        self::assertRecord($entityType, $entityId);
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new HttpException(400, self::uploadError((int) $file['error'], $file['name']));
        }
        if (!is_uploaded_file($file['tmp_name']) && PHP_SAPI !== 'cli') {
            throw new HttpException(400, 'Invalid upload.');
        }
        $maxBytes = (int) setting('uploads.max_mb', 20) * 1024 * 1024;
        if ($file['size'] > $maxBytes) {
            throw new HttpException(400, "{$file['name']} is larger than " . setting('uploads.max_mb', 20) . ' MB.');
        }
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = array_map('strtolower', (array) setting('uploads.allowed_types', []));
        if ($ext === '' || !in_array($ext, $allowed, true)) {
            throw new HttpException(400, "{$file['name']}: .$ext files are not allowed. Allowed: " . implode(', ', $allowed) . '.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: 'application/octet-stream';
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) && !str_starts_with($mime, 'image/')) {
            throw new HttpException(400, "{$file['name']} is not a valid image.");
        }
        if ($ext === 'pdf' && $mime !== 'application/pdf') {
            throw new HttpException(400, "{$file['name']} is not a valid PDF.");
        }
        if (!array_key_exists($category, self::CATEGORIES)) {
            $category = 'document';
        }

        $hash = hash_file('sha256', $file['tmp_name']);
        $path = date('Y/m/') . bin2hex(random_bytes(16)) . '.' . $ext;
        $disk = Storage::defaultDisk();
        $stream = fopen($file['tmp_name'], 'rb');
        Storage::disk($disk)->writeStream($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }

        $originalName = mb_substr(preg_replace('/[\x00-\x1F\/\\\\]/u', '_', $file['name']), 0, 255);
        $id = DB::insert('attachments', [
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'category' => $category,
            'disk' => $disk,
            'path' => $path,
            'original_name' => $originalName,
            'mime' => $mime,
            'size' => (int) $file['size'],
            'sha256' => $hash,
            'note' => $note ? mb_substr($note, 0, 500) : null,
            'uploaded_by' => Auth::id(),
        ]);
        Audit::log($entityType, $entityId, 'attachment_added', null, ['file' => $originalName, 'category' => $category, 'attachment_id' => $id]);

        $dup = DB::one(
            'SELECT entity_type, entity_id FROM attachments WHERE sha256 = ? AND id <> ? AND deleted_at IS NULL LIMIT 1',
            [$hash, $id]
        );
        $warning = $dup ? "{$originalName} was already uploaded to {$dup['entity_type']} #{$dup['entity_id']}." : null;
        return [$id, $warning];
    }

    public static function find(int $id): ?array
    {
        return DB::one('SELECT * FROM attachments WHERE id = ? AND deleted_at IS NULL', [$id]);
    }

    public static function isPreviewable(string $mime): bool
    {
        return str_starts_with($mime, 'image/') || $mime === 'application/pdf';
    }

    public static function humanSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $size = (float) $bytes;
        while ($size >= 1024 && $i < 3) {
            $size /= 1024;
            $i++;
        }
        return ($i === 0 ? (string) $bytes : number_format($size, 1)) . ' ' . $units[$i];
    }

    private static function uploadError(int $code, string $name): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "$name is larger than the server allows.",
            UPLOAD_ERR_PARTIAL => "$name was only partly uploaded. Try again.",
            default => "$name could not be uploaded (error $code).",
        };
    }
}
