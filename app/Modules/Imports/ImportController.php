<?php
declare(strict_types=1);

namespace App\Modules\Imports;

use App\Core\Controller;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Importer;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

final class ImportController extends Controller
{
    public function index(): void
    {
        $types = Importer::types();
        if (!$types) {
            throw new HttpException(403, 'You do not have permission to import any data.');
        }
        $this->view('imports::index', ['title' => 'Import data', 'types' => $types]);
    }

    public function show(string $type): void
    {
        $this->view('imports::show', ['title' => 'Import ' . Importer::definition($type)['label'], 'def' => Importer::definition($type)]);
    }

    public function template(string $type): void
    {
        Importer::template(Importer::definition($type));
    }

    public function preview(string $type): void
    {
        $def = Importer::definition($type);
        $file = $_FILES['file'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            Flash::set('danger', 'Choose an Excel (.xlsx, .xls) or CSV file.');
            $this->redirect(route('imports.show', ['type' => $type]));
        }
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
            Flash::set('danger', 'Only .xlsx, .xls or .csv files can be imported.');
            $this->redirect(route('imports.show', ['type' => $type]));
        }

        // Keep the file between preview and commit; the token ties it to this user's session.
        $token = bin2hex(random_bytes(16));
        $path = BASE_PATH . "/storage/tmp/import_$token.$ext";
        move_uploaded_file($file['tmp_name'], $path);
        $_SESSION['imports'][$token] = ['type' => $type, 'path' => $path, 'name' => $file['name']];

        try {
            $read = Importer::read($def, $path);
        } catch (HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            @unlink($path);
            Flash::set('danger', 'The file could not be read. Save it as .xlsx and try again.');
            $this->redirect(route('imports.show', ['type' => $type]));
        }
        $errors = $read['missing'] ? [] : Importer::validate($def, $read['rows']);

        $this->view('imports::preview', [
            'title' => 'Check import — ' . $def['label'],
            'def' => $def,
            'token' => $token,
            'fileName' => $file['name'],
            'rows' => $read['rows'],
            'unmatched' => $read['unmatched'],
            'missing' => $read['missing'],
            'errors' => $errors,
        ]);
    }

    public function commit(string $type): void
    {
        $def = Importer::definition($type);
        $token = (string) ($_POST['token'] ?? '');
        $job = $_SESSION['imports'][$token] ?? null;
        if (!$job || $job['type'] !== $type || !is_file($job['path'])) {
            Flash::set('danger', 'The uploaded file expired. Upload it again.');
            $this->redirect(route('imports.show', ['type' => $type]));
        }
        $read = Importer::read($def, $job['path']);
        $errors = Importer::validate($def, $read['rows']);
        if ($read['missing'] || $errors || !$read['rows']) {
            Flash::set('danger', 'The file still has errors. Nothing was imported.');
            $this->redirect(route('imports.show', ['type' => $type]));
        }

        $ctx = Importer::commit($def, $read['rows']);
        @unlink($job['path']);
        unset($_SESSION['imports'][$token]);

        $message = $ctx['created'] . ' ' . strtolower($def['label']) . ' imported.';
        if (!empty($ctx['credentials'])) {
            $credToken = bin2hex(random_bytes(16));
            $this->writeCredentials($credToken, $ctx['credentials']);
            $_SESSION['import_credentials'][$credToken] = true;
            Flash::set('success', $message);
            Flash::set('warning', 'Temporary passwords were generated. Download them now — the file can be downloaded once.');
            $this->redirect(route('imports.show', ['type' => $type], ['credentials' => $credToken]));
        }
        Flash::set('success', $message);
        $this->redirect(route('imports.show', ['type' => $type]));
    }

    /** One-time download of generated temporary passwords. */
    public function credentials(string $token): void
    {
        $path = BASE_PATH . '/storage/tmp/credentials_' . preg_replace('/[^a-f0-9]/', '', $token) . '.xlsx';
        if (empty($_SESSION['import_credentials'][$token]) || !is_file($path)) {
            throw new HttpException(404, 'This file was already downloaded or has expired.');
        }
        unset($_SESSION['import_credentials'][$token]);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="new-user-passwords.xlsx"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        unlink($path);
        exit;
    }

    private function writeCredentials(string $token, array $rows): void
    {
        $writer = new XlsxWriter();
        $writer->openToFile(BASE_PATH . "/storage/tmp/credentials_$token.xlsx");
        $writer->addRow(Row::fromValues(['Name', 'Username', 'Temporary password', 'Note'], (new Style())->setFontBold()));
        foreach ($rows as $r) {
            $writer->addRow(Row::fromValues([$r['name'], $r['username'], $r['password'], 'Must be changed at first sign-in']));
        }
        $writer->close();
    }
}
