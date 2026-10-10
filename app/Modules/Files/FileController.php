<?php
declare(strict_types=1);

namespace App\Modules\Files;

use App\Core\Attachments;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\DB;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Storage;

final class FileController extends Controller
{
    public function upload(): void
    {
        $entityType = (string) ($_POST['entity_type'] ?? '');
        $entityId = (int) ($_POST['entity_id'] ?? 0);
        if (!Attachments::canManage($entityType, $entityId) || $entityId <= 0) {
            throw new HttpException(403, 'You cannot add files to this record.');
        }
        Attachments::assertRecord($entityType, $entityId);
        $files = Attachments::fromRequest('files');
        if (!$files) {
            Flash::set('warning', 'Choose at least one file.');
            $this->back();
        }
        $category = (string) ($_POST['category'] ?? 'document');
        $note = trim((string) ($_POST['note'] ?? '')) ?: null;

        $saved = 0;
        $messages = [];
        foreach ($files as $file) {
            try {
                [, $warning] = Attachments::store($file, $entityType, $entityId, $category, $note);
                $saved++;
                if ($warning) {
                    $messages[] = $warning;
                }
            } catch (HttpException $e) {
                $messages[] = $e->getMessage();
            }
        }
        if ($saved) {
            Flash::set('success', $saved === 1 ? 'File uploaded.' : "$saved files uploaded.");
        }
        foreach ($messages as $m) {
            Flash::set('warning', $m);
        }
        $this->back();
    }

    public function download(int $id): void
    {
        $file = Attachments::find($id) ?? throw new HttpException(404, 'File not found.');
        if (!Attachments::canView($file['entity_type'])) {
            throw new HttpException(403, 'You cannot open this file.');
        }
        Attachments::assertRecord($file['entity_type'], (int) $file['entity_id']);
        $disk = Storage::disk($file['disk']);
        if (!$disk->fileExists($file['path'])) {
            throw new HttpException(404, 'The file is missing from storage.');
        }
        $inline = !empty($_GET['inline']) && Attachments::isPreviewable($file['mime']);
        $fallback = preg_replace('/[^A-Za-z0-9._-]/', '_', $file['original_name']);

        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: ' . $file['mime']);
        header('Content-Length: ' . $file['size']);
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($file['original_name']));
        header('Cache-Control: private, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        if ($inline && $file['mime'] === 'application/pdf') {
            header('Content-Security-Policy: default-src \'none\'; style-src \'unsafe-inline\'; frame-ancestors \'self\'');
        }
        $stream = $disk->readStream($file['path']);
        fpassthru($stream);
        fclose($stream);
        exit;
    }

    public function destroy(int $id): void
    {
        $file = Attachments::find($id) ?? throw new HttpException(404, 'File not found.');
        if (!Attachments::canDelete($file['entity_type'], (int) $file['entity_id'])) {
            throw new HttpException(403, 'You cannot remove this file.');
        }
        Attachments::assertRecord($file['entity_type'], (int) $file['entity_id']);
        $reason = trim((string) ($_POST['reason'] ?? ''));
        $min = (int) setting('justification.min_length', 15);
        if (mb_strlen($reason) < $min) {
            Flash::set('danger', "Give a reason of at least $min characters to remove a file.");
            $this->back();
        }
        // Soft delete: the stored file is kept for the audit trail.
        Attachments::manageTransaction($file['entity_type'], (int) $file['entity_id'], function () use ($file, $id, $reason) {
            if (!Attachments::canDelete($file['entity_type'], (int) $file['entity_id'])) { throw new HttpException(403, 'This evidence cannot be removed.'); }
            DB::update('attachments', ['deleted_at' => date('Y-m-d H:i:s'), 'deleted_by' => Auth::id()], 'id = ?', [$id]);
            Audit::log($file['entity_type'], (int) $file['entity_id'], 'attachment_removed', ['file' => $file['original_name'], 'attachment_id' => $id], null, $reason);
        });
        Flash::set('success', 'File removed.');
        $this->back();
    }
}
