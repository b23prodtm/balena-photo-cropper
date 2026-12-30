<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Http\Client;
use Cake\Http\Exception\MethodNotAllowedException;
use Psr\Http\Message\UploadedFileInterface;

class UploadsController extends AppController
{
    /** Input types the Python ScannerProcessor accepts (cropper/app.py). */
    private const SUPPORTED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'bmp', 'pdf', 'tif', 'tiff'];

    /** Image types the manual CropperJS interface can display. */
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'bmp'];

    public function initialize(): void
    {
        parent::initialize();
        // Désactive CSRF pour les endpoints API
        $this->loadComponent('FormProtection', [
            'unlockedActions' => ['upload', 'saveCrop', 'crop']
        ]);
    }

    /**
     * Human-readable detail for a PHP upload error code, so the
     * user sees why an upload failed instead of a generic message.
     */
    private function uploadErrorDetail(?UploadedFileInterface $file): ?string
    {
        if ($file === null) {
            return __('Aucun fichier reçu : le formulaire n\'a transmis aucun fichier.');
        }
        $messages = [
            UPLOAD_ERR_INI_SIZE => __('Fichier trop volumineux pour la limite serveur (upload_max_filesize).'),
            UPLOAD_ERR_FORM_SIZE => __('Fichier trop volumineux pour la limite du formulaire.'),
            UPLOAD_ERR_PARTIAL => __('Envoi interrompu : le fichier n\'est arrivé qu\'en partie, réessayez.'),
            UPLOAD_ERR_NO_FILE => __('Aucun fichier sélectionné.'),
            UPLOAD_ERR_NO_TMP_DIR => __('Dossier temporaire manquant côté serveur.'),
            UPLOAD_ERR_CANT_WRITE => __('Écriture du fichier impossible côté serveur (disque ou permissions).'),
            UPLOAD_ERR_EXTENSION => __('Envoi bloqué par une extension PHP côté serveur.'),
        ];
        $code = $file->getError();
        if ($code === UPLOAD_ERR_OK) {
            return null;
        }
        return ($messages[$code] ?? __('Erreur d\'envoi inconnue.'))
            . ' ' . __('(code PHP {0})', $code);
    }

    private function extensionOf(UploadedFileInterface $file): string
    {
        return strtolower(pathinfo($file->getClientFilename() ?? '', PATHINFO_EXTENSION));
    }

    private function unsupportedDetail(string $ext, array $allowed): string
    {
        return __('Type de fichier « .{0} » non pris en charge. Types acceptés : {1}.',
            $ext !== '' ? $ext : '?',
            implode(', ', array_map(fn($e) => '.' . $e, $allowed)));
    }

    private function jsonError(string $error, string $detail, int $status)
    {
        $this->log("Upload error: {$error} - {$detail}", 'error');
        return $this->response->withStatus($status)
            ->withType('application/json')
            ->withStringBody(json_encode([
                'success' => false,
                'error' => $error,
                'detail' => $detail,
            ]));
    }

    /**
     * Interface CropperJS - GET /cropper
     */
    public function cropper()
    {
        $this->viewBuilder()->setLayout('default');
    }

    /**
     * Upload + découpage - GET/POST /uploads/add
     *
     * Modes, mirroring ScannerProcessor.batch_process():
     * - single : one photo, first detected crop kept.
     * - multi  : every photo detected, e.g. several photos on one
     *            scanned page, multipage PDF/TIFF page by page.
     */
    public function add()
    {
        if (!$this->request->is('post')) {
            return;
        }
        $file = $this->request->getData('scan_file');
        $mode = $this->request->getData('mode', 'multi');
        if (!in_array($mode, ['single', 'multi'], true)) {
            $this->Flash->error(__('Mode inconnu « {0} » : choisissez single ou multi batch.', $mode));
            return;
        }
        $detail = $this->uploadErrorDetail($file instanceof UploadedFileInterface ? $file : null);
        if ($detail !== null) {
            $this->log('Upload rejected: ' . $detail, 'error');
            $this->Flash->error(__('Erreur lors de l\'envoi : {0}', $detail));
            return;
        }
        $ext = $this->extensionOf($file);
        if (!in_array($ext, self::SUPPORTED_EXTENSIONS, true)) {
            $detail = $this->unsupportedDetail($ext, self::SUPPORTED_EXTENSIONS);
            $this->log('Upload rejected: ' . $detail, 'error');
            $this->Flash->error($detail);
            return;
        }

        $uploadPath = WWW_ROOT . 'uploads' . DS;
        if (!is_dir($uploadPath) && !mkdir($uploadPath, 0775, true) && !is_dir($uploadPath)) {
            $this->Flash->error(__('Dossier d\'envoi introuvable et impossible à créer côté serveur.'));
            return;
        }
        $base = pathinfo($file->getClientFilename() ?? 'scan', PATHINFO_FILENAME);
        $base = preg_replace('/[^A-Za-z0-9_-]+/', '_', $base) ?: 'scan';
        $filename = time() . '_' . $base . '.' . $ext;
        $targetPath = $uploadPath . $filename;
        try {
            $file->moveTo($targetPath);
        } catch (\Throwable $e) {
            $this->log('Upload move failed: ' . $e->getMessage(), 'error');
            $this->Flash->error(__('Impossible d\'enregistrer le fichier envoyé : {0}', $e->getMessage()));
            return;
        }

        try {
            $http = new Client(['timeout' => 900]);
            $cropperServiceUrl = env('CROPPER_SERVICE_URL', 'http://cropper:5000');
            $handle = fopen($targetPath, 'r');
            // CakePHP Http\Client form data: a file handle value is
            // sent as a multipart file part. The Guzzle-style
            // ['multipart' => [['name'=>...,'contents'=>...]]] shape
            // is NOT understood here: it went out as nested fields
            // and Flask received no file at all (upload always
            // failed with the form re-displayed).
            $response = $http->post($cropperServiceUrl . '/process-batch', [
                'file' => $handle,
                'mode' => $mode,
            ]);
            if (is_resource($handle)) {
                fclose($handle);
            }
            $result = $response->getJson();
            if (!$response->isOk() || empty($result['crops'])) {
                $error = $result['error'] ?? __('Réponse illisible du service de découpage');
                $detail = $result['detail'] ?? $response->getStringBody();
                $this->log("Cropper service HTTP {$response->getStatusCode()}: {$error} - {$detail}", 'error');
                $this->Flash->error(__('Découpage impossible (HTTP {0}) : {1} — {2}',
                    $response->getStatusCode(), $error, $detail));
                return;
            }

            $saved = [];
            foreach ($result['crops'] as $i => $crop) {
                $binary = base64_decode($crop['image'] ?? '', true);
                if ($binary === false) {
                    $this->log("Crop {$i} returned by cropper service is not valid base64", 'error');
                    continue;
                }
                $cropName = 'crop_' . time() . '_' . $base . '_' . ($i + 1) . '.jpg';
                if (file_put_contents($uploadPath . $cropName, $binary) === false) {
                    $this->log("Could not save crop {$cropName}", 'error');
                    continue;
                }
                $saved[] = $cropName;
            }
            if ($saved === []) {
                $this->Flash->error(__('Le service a détecté des photos mais aucune n\'a pu être enregistrée côté serveur.'));
                return;
            }
            $this->Flash->success(__('Traitement terminé ({0}) : {1} photo(s) extraite(s) : {2}',
                $mode, count($saved), implode(', ', $saved)));
            // Hand the just-created files to the history page through
            // the session (not the URL). history.js records them in
            // localStorage only if the functional consent category
            // was accepted; otherwise they are simply discarded.
            $this->request->getSession()->write('pendingHistory', [
                'urls' => array_map(fn($name) => '/uploads/' . $name, $saved),
                'source' => $mode,
            ]);
            return $this->redirect(['action' => 'index']);
        } catch (\Throwable $e) {
            $this->log('Cropper service call failed: ' . $e->getMessage(), 'error');
            $this->Flash->error(__('Service de découpage injoignable ou en erreur : {0}', $e->getMessage()));
        }
    }

    /**
     * API Upload simple - POST /uploads/upload
     * Pour CropperJS (mode single, image affichable)
     */
    public function upload()
    {
        $this->request->allowMethod(['post']);
        $this->viewBuilder()->setClassName('Json');

        $file = $this->request->getData('file');
        $detail = $this->uploadErrorDetail($file instanceof UploadedFileInterface ? $file : null);
        if ($detail !== null) {
            return $this->jsonError('Upload failed', $detail, 400);
        }
        $ext = $this->extensionOf($file);
        if (!in_array($ext, self::IMAGE_EXTENSIONS, true)) {
            return $this->jsonError('Unsupported file type',
                $this->unsupportedDetail($ext, self::IMAGE_EXTENSIONS)
                . ' ' . __('Pour PDF/TIFF ou plusieurs photos par page, utilisez le mode multi batch.'),
                415);
        }
        $uploadPath = WWW_ROOT . 'uploads' . DS;
        if (!is_dir($uploadPath) && !mkdir($uploadPath, 0775, true) && !is_dir($uploadPath)) {
            return $this->jsonError('Upload failed',
                __('Dossier d\'envoi introuvable et impossible à créer côté serveur.'), 500);
        }
        $filename = uniqid() . '_' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $file->getClientFilename() ?? 'image');
        try {
            $file->moveTo($uploadPath . $filename);
        } catch (\Throwable $e) {
            return $this->jsonError('Upload failed',
                __('Impossible d\'enregistrer le fichier envoyé : {0}', $e->getMessage()), 500);
        }

        return $this->response->withType('application/json')
            ->withStringBody(json_encode([
                'success' => true,
                'pages' => ['/uploads/' . $filename]
            ]));
    }

    /**
     * API Save Crop - POST /uploads/save-crop
     * Pour CropperJS
     */
    public function saveCrop()
    {
        $this->request->allowMethod(['post']);
        $this->viewBuilder()->setClassName('Json');

        $file = $this->request->getData('crop');
        $detail = $this->uploadErrorDetail($file instanceof UploadedFileInterface ? $file : null);
        if ($detail !== null) {
            return $this->jsonError('Save crop failed', $detail, 400);
        }
        $uploadPath = WWW_ROOT . 'uploads' . DS;
        if (!is_dir($uploadPath) && !mkdir($uploadPath, 0775, true) && !is_dir($uploadPath)) {
            return $this->jsonError('Save crop failed',
                __('Dossier d\'envoi introuvable et impossible à créer côté serveur.'), 500);
        }
        $filename = 'crop_' . uniqid() . '.jpg';
        try {
            $file->moveTo($uploadPath . $filename);
        } catch (\Throwable $e) {
            return $this->jsonError('Save crop failed',
                __('Impossible d\'enregistrer le crop : {0}', $e->getMessage()), 500);
        }

        return $this->response->withType('application/json')
            ->withStringBody(json_encode([
                'success' => true,
                'file' => '/uploads/' . $filename
            ]));
    }

    /**
     * Proxy vers service Python - POST /uploads/crop
     */
    public function crop()
    {
        if (!$this->request->is('post')) {
            throw new MethodNotAllowedException();
        }

        $this->viewBuilder()->setClassName('Json');
        $cropperServiceUrl = env('CROPPER_SERVICE_URL', 'http://cropper:5000');

        try {
            // Same Guzzle-shape trap as /process-batch: CakePHP
            // needs the JSON body itself plus a Content-Type,
            // not ['json' => ...] / ['timeout' => ...] fields.
            $client = new Client(['timeout' => 60]);
            $response = $client->post(
                $cropperServiceUrl . '/crop',
                json_encode($this->request->getData()),
                ['headers' => ['Content-Type' => 'application/json', 'Accept' => 'application/json']]
            );

            return $this->response
                ->withStatus($response->getStatusCode())
                ->withType('application/json')
                ->withStringBody($response->getStringBody());
        } catch (\Throwable $e) {
            $this->log('Crop operation failed: ' . $e->getMessage(), 'error');
            return $this->jsonError('Crop operation failed',
                __('Service de découpage injoignable ou en erreur : {0}', $e->getMessage()), 502);
        }
    }

    /**
     * Historique des uploads de ce navigateur - GET /uploads
     *
     * No server-side listing: the page only renders the visitor's
     * own history from localStorage, recorded after functional
     * consent (issue #49). Listing every file in WWW_ROOT/uploads
     * showed other visitors' scans; old public files are not purged
     * by this, they are simply no longer listed here.
     */
    public function index()
    {
        $session = $this->request->getSession();
        $pending = $session->read('pendingHistory');
        $session->delete('pendingHistory');
        $this->set('pendingHistory', is_array($pending) ? $pending : null);
    }
}
