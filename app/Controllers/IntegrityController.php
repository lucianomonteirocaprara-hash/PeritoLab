<?php
declare(strict_types=1);

class IntegrityController extends Controller
{
    public function index(): void
    {
        $this->render('integrity', [
            'pageTitle'  => 'Verificador de Integridade',
            'activeMenu' => 'integrity',
        ]);
    }

    public function process(): void
    {
        $error  = null;
        $result = null;

        $f1 = $this->uploadedFile('file1');
        $f2 = $this->uploadedFile('file2');

        if ($f1 === null || $f2 === null) {
            $error = 'Envie os dois arquivos para comparação.';
        } elseif ($f1['size'] > MAX_UPLOAD_BYTES || $f2['size'] > MAX_UPLOAD_BYTES) {
            $error = 'Arquivo acima do limite de ' . $this->formatBytes(MAX_UPLOAD_BYTES) . '.';
        } else {
            $hash1 = @hash_file('sha256', $f1['tmp_name']);
            $hash2 = @hash_file('sha256', $f2['tmp_name']);

            if ($hash1 === false || $hash2 === false) {
                $error = 'Não foi possível ler um dos arquivos enviados.';
            } else {
                $result = [
                    'file1'     => htmlspecialchars($f1['name'], ENT_QUOTES, 'UTF-8'),
                    'file2'     => htmlspecialchars($f2['name'], ENT_QUOTES, 'UTF-8'),
                    'size1'     => $this->formatBytes($f1['size']),
                    'size2'     => $this->formatBytes($f2['size']),
                    'hash1'     => $hash1,
                    'hash2'     => $hash2,
                    'identical' => hash_equals($hash1, $hash2),
                    'datetime'  => date('d/m/Y H:i:s'),
                ];
            }
        }

        $this->render('integrity', [
            'pageTitle'  => 'Verificador de Integridade',
            'activeMenu' => 'integrity',
            'result'     => $result,
            'error'      => $error,
        ]);
    }

    /** @return array{tmp_name:string,name:string,size:int}|null */
    private function uploadedFile(string $key): ?array
    {
        $file = $_FILES[$key] ?? null;

        if (!is_array($file)
            || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || !is_string($file['tmp_name'] ?? null)
            || !is_uploaded_file($file['tmp_name'])
            || !is_int($file['size'] ?? null)) {
            return null;
        }

        return [
            'tmp_name' => $file['tmp_name'],
            'name'     => is_string($file['name'] ?? null) ? $file['name'] : 'arquivo',
            'size'     => $file['size'],
        ];
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1073741824) return round($bytes / 1073741824, 2) . ' GB';
        if ($bytes >= 1048576)   return round($bytes / 1048576, 2) . ' MB';
        if ($bytes >= 1024)      return round($bytes / 1024, 2) . ' KB';
        return $bytes . ' B';
    }
}
