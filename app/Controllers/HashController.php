<?php
declare(strict_types=1);

class HashController extends Controller
{
    public function index(): void
    {
        $this->render('hash', [
            'pageTitle'  => 'Gerador de Hash',
            'activeMenu' => 'hash',
        ]);
    }

    public function process(): void
    {
        $error  = null;
        $result = null;

        $file = $_FILES['file'] ?? null;

        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
            $error = 'Nenhum arquivo enviado ou erro no upload.';
        } elseif (!is_int($file['size'] ?? null) || $file['size'] > MAX_UPLOAD_BYTES) {
            $error = 'Arquivo acima do limite de ' . $this->formatBytes(MAX_UPLOAD_BYTES) . '.';
        } else {
            $hashes = $this->hashAll($file['tmp_name']);

            if ($hashes === null) {
                $error = 'Não foi possível ler o arquivo enviado.';
            } else {
                $result = [
                    'filename' => htmlspecialchars(is_string($file['name'] ?? null) ? $file['name'] : 'arquivo', ENT_QUOTES, 'UTF-8'),
                    'size'     => $this->formatBytes($file['size']),
                    'md5'      => $hashes['md5'],
                    'sha1'     => $hashes['sha1'],
                    'sha256'   => $hashes['sha256'],
                    'sha512'   => $hashes['sha512'],
                    'datetime' => date('d/m/Y H:i:s'),
                ];
            }
        }

        $this->render('hash', [
            'pageTitle'  => 'Gerador de Hash',
            'activeMenu' => 'hash',
            'result'     => $result,
            'error'      => $error,
        ]);
    }

    /**
     * Calcula os 4 hashes numa única leitura do arquivo (antes eram
     * 4 leituras completas com hash_file).
     *
     * @return array{md5:string,sha1:string,sha256:string,sha512:string}|null
     */
    private function hashAll(string $tmp): ?array
    {
        $handle = @fopen($tmp, 'rb');
        if ($handle === false) {
            return null;
        }

        $contexts = [
            'md5'    => hash_init('md5'),
            'sha1'   => hash_init('sha1'),
            'sha256' => hash_init('sha256'),
            'sha512' => hash_init('sha512'),
        ];

        while (!feof($handle)) {
            $chunk = fread($handle, 1024 * 1024);
            if ($chunk === false) {
                fclose($handle);
                return null;
            }
            if ($chunk === '') {
                break;
            }
            foreach ($contexts as $context) {
                hash_update($context, $chunk);
            }
        }
        fclose($handle);

        $hashes = [];
        foreach ($contexts as $algo => $context) {
            $hashes[$algo] = hash_final($context);
        }

        return $hashes;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1073741824) return round($bytes / 1073741824, 2) . ' GB';
        if ($bytes >= 1048576)   return round($bytes / 1048576, 2) . ' MB';
        if ($bytes >= 1024)      return round($bytes / 1024, 2) . ' KB';
        return $bytes . ' B';
    }
}
