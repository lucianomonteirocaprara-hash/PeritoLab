<?php
declare(strict_types=1);

class MetadataController extends Controller
{
    public function index(): void
    {
        $this->render('metadata', [
            'pageTitle'  => 'Metadata Inspector',
            'activeMenu' => 'metadata',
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
            $tmp  = $file['tmp_name'];
            $name = is_string($file['name'] ?? null) ? $file['name'] : 'arquivo';
            $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));

            $allowed = ['pdf', 'docx', 'jpg', 'jpeg', 'png'];
            if (!in_array($ext, $allowed, true)) {
                $error = 'Formato não suportado. Use PDF, DOCX, JPG ou PNG.';
            } elseif (!$this->contentMatchesExtension($tmp, $ext)) {
                $error = 'O conteúdo do arquivo não corresponde à extensão informada.';
            } else {
                $result = $this->extractMetadata($tmp, $ext, $name);
            }
        }

        $this->render('metadata', [
            'pageTitle'  => 'Metadata Inspector',
            'activeMenu' => 'metadata',
            'result'     => $result,
            'error'      => $error,
        ]);
    }

    private function extractMetadata(string $tmp, string $ext, string $filename): array
    {
        $meta = [
            'filename'  => htmlspecialchars($filename, ENT_QUOTES, 'UTF-8'),
            'extension' => strtoupper($ext),
            'filesize'  => $this->formatBytes(filesize($tmp) ?: 0),
            'fields'    => [],
            'gps'       => null,
        ];

        match ($ext) {
            'jpg', 'jpeg' => $this->readJpegMeta($tmp, $meta),
            'png'         => $this->readPngMeta($tmp, $meta),
            'pdf'         => $this->readPdfMeta($tmp, $meta),
            'docx'        => $this->readDocxMeta($tmp, $meta),
            default       => null,
        };

        return $meta;
    }

    private function readJpegMeta(string $tmp, array &$meta): void
    {
        $info = @getimagesize($tmp);
        if ($info) {
            $meta['fields']['Dimensões']    = $info[0] . ' x ' . $info[1] . ' px';
            $meta['fields']['Tipo MIME']    = $info['mime'];
        }

        if (!function_exists('exif_read_data')) {
            $meta['fields']['EXIF'] = 'Este arquivo não contém informações EXIF.';
            return;
        }

        $exif = @exif_read_data($tmp, null, false);
        if (!$exif) {
            $meta['fields']['EXIF'] = 'Sem dados EXIF';
            return;
        }

        $map = [
            'Make'             => 'Fabricante',
            'Model'            => 'Modelo da Câmera',
            'Software'         => 'Software',
            'Artist'           => 'Autor',
            'Copyright'        => 'Copyright',
            'DateTime'         => 'Data de Criação',
            'DateTimeOriginal' => 'Data Original',
            'DateTimeDigitized'=> 'Data Digitalização',
            'ExposureTime'     => 'Tempo de Exposição',
            'FNumber'          => 'Abertura (f)',
            'ISOSpeedRatings'  => 'ISO',
            'Flash'            => 'Flash',
            'FocalLength'      => 'Distância Focal',
            'MeteringMode'     => 'Modo de Medição',
            'Orientation'      => 'Orientação',
            'XResolution'      => 'Resolução X',
            'YResolution'      => 'Resolução Y',
        ];

        foreach ($map as $key => $label) {
            if (!empty($exif[$key])) {
                $val = $exif[$key];
                if (is_array($val)) {
                    // EXIF aninhado pode conter arrays dentro de arrays;
                    // só escalares entram, sem "Array to string conversion".
                    $flat = [];
                    array_walk_recursive($val, static function ($item) use (&$flat): void {
                        if (is_scalar($item)) {
                            $flat[] = (string)$item;
                        }
                    });
                    $val = implode(', ', $flat);
                }
                $meta['fields'][$label] = htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
            }
        }

        if (!empty($exif['GPSLatitude']) && !empty($exif['GPSLongitude'])) {
            $latRef = is_string($exif['GPSLatitudeRef'] ?? null) ? $exif['GPSLatitudeRef'] : 'N';
            $lonRef = is_string($exif['GPSLongitudeRef'] ?? null) ? $exif['GPSLongitudeRef'] : 'E';
            $lat = $this->gpsToDecimal(is_array($exif['GPSLatitude']) ? $exif['GPSLatitude'] : [], $latRef);
            $lon = $this->gpsToDecimal(is_array($exif['GPSLongitude']) ? $exif['GPSLongitude'] : [], $lonRef);
            $meta['gps'] = ['lat' => $lat, 'lon' => $lon];
            $meta['fields']['GPS Latitude']  = $lat;
            $meta['fields']['GPS Longitude'] = $lon;
            if (!empty($exif['GPSAltitude']) && is_scalar($exif['GPSAltitude'])) {
                // fracToFloat já trata denominador zero (EXIF malformado
                // não pode gerar DivisionByZeroError).
                $alt = round($this->fracToFloat((string)$exif['GPSAltitude']), 2);
                $meta['fields']['GPS Altitude'] = $alt . ' m';
            }
        }
    }

    private function readPngMeta(string $tmp, array &$meta): void
    {
        $info = @getimagesize($tmp);
        if ($info) {
            $meta['fields']['Dimensões'] = $info[0] . ' x ' . $info[1] . ' px';
            $meta['fields']['Tipo MIME'] = $info['mime'];
        }

        // Leitura em fluxo: só os chunks de texto são lidos; os demais
        // são pulados com fseek. Chunk de texto acima de 1 MB é ignorado
        // (metadado legítimo tem poucos KB).
        $handle = @fopen($tmp, 'rb');
        if ($handle === false) return;

        $signature = fread($handle, 8);
        if ($signature !== "\x89PNG\r\n\x1a\n") {
            fclose($handle);
            return;
        }

        while (!feof($handle)) {
            $header = fread($handle, 8);
            if ($header === false || strlen($header) < 8) break;

            $chunkLen  = unpack('N', substr($header, 0, 4))[1];
            $chunkType = substr($header, 4, 4);

            $isText = in_array($chunkType, ['tEXt', 'iTXt'], true);
            if ($isText && $chunkLen <= 1048576) {
                $chunkData = $chunkLen > 0 ? fread($handle, $chunkLen) : '';
                if ($chunkData === false) break;

                if ($chunkType === 'tEXt') {
                    $parts = explode("\0", $chunkData, 2);
                    if (count($parts) === 2) {
                        $key = htmlspecialchars($parts[0], ENT_QUOTES, 'UTF-8');
                        $val = htmlspecialchars($parts[1], ENT_QUOTES, 'UTF-8');
                        $meta['fields'][$key] = $val;
                    }
                } else {
                    $null1 = strpos($chunkData, "\0");
                    if ($null1 !== false && strlen($chunkData) > $null1 + 3) {
                        $key = substr($chunkData, 0, $null1);
                        $val = substr($chunkData, $null1 + 3);
                        $meta['fields'][htmlspecialchars($key, ENT_QUOTES, 'UTF-8')] =
                            htmlspecialchars(trim($val), ENT_QUOTES, 'UTF-8');
                    }
                }
            } else {
                // Pula o chunk sem ler (fseek pode falhar em arquivo
                // truncado: nesse caso encerra a leitura).
                if (fseek($handle, $chunkLen, SEEK_CUR) !== 0) break;
            }

            // CRC de 4 bytes após cada chunk.
            if (fseek($handle, 4, SEEK_CUR) !== 0) break;
            if ($chunkType === 'IEND') break;
        }
        fclose($handle);

        if (count($meta['fields']) <= 2) {
            $meta['fields']['Metadados Adicionais'] = 'Nenhum chunk de texto encontrado';
        }
    }

    private function readPdfMeta(string $tmp, array &$meta): void
    {
        $raw = file_get_contents($tmp, false, null, 0, 65536);
        if ($raw === false) {
            $meta['fields']['Erro'] = 'Não foi possível ler o arquivo PDF';
            return;
        }

        if (!str_starts_with($raw, '%PDF')) {
            $meta['fields']['Erro'] = 'Arquivo inválido ou corrompido';
            return;
        }

        preg_match('/%PDF-(\d+\.\d+)/', $raw, $ver);
        $meta['fields']['Versão PDF'] = $ver[1] ?? 'Desconhecida';

        $pdfMap = [
            '/Title'    => 'Título',
            '/Author'   => 'Autor',
            '/Subject'  => 'Assunto',
            '/Keywords' => 'Palavras-chave',
            '/Creator'  => 'Criado por',
            '/Producer' => 'Gerado por',
            '/CreationDate' => 'Data de Criação',
            '/ModDate'      => 'Última Modificação',
        ];

        foreach ($pdfMap as $key => $label) {
            if (preg_match('/' . preg_quote($key, '/') . '\s*\(([^)]+)\)/', $raw, $m)) {
                $val = $this->decodePdfString($m[1]);
                if ($val !== '') {
                    $meta['fields'][$label] = htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
                }
            }
        }

        if (count($meta['fields']) <= 1) {
            $meta['fields']['Metadados'] = 'Nenhum metadado encontrado no PDF';
        }
    }

    private function readDocxMeta(string $tmp, array &$meta): void
    {
        if (!class_exists('ZipArchive')) {
            $meta['fields']['Erro'] = 'Extensão ZipArchive não disponível';
            return;
        }

        $zip = new ZipArchive();
        if ($zip->open($tmp) !== true) {
            $meta['fields']['Erro'] = 'Não foi possível abrir o arquivo DOCX';
            return;
        }

        $coreXml = $this->zipEntryLimited($zip, 'docProps/core.xml', $meta);
        $appXml  = $this->zipEntryLimited($zip, 'docProps/app.xml', $meta);
        $zip->close();

        if ($coreXml) {
            $xml = $this->parseXml($coreXml);
            if ($xml !== null) {
                $ns   = $xml->getNamespaces(true);
                $dc   = $xml->children($ns['dc'] ?? 'http://purl.org/dc/elements/1.1/');
                $cp   = $xml->children($ns['cp'] ?? 'http://schemas.openxmlformats.org/package/2006/metadata/core-properties');
                $dcterms = $xml->children($ns['dcterms'] ?? 'http://purl.org/dc/terms/');

                $map = [
                    (string)($dc->title      ?? '') => 'Título',
                    (string)($dc->creator    ?? '') => 'Autor',
                    (string)($dc->subject    ?? '') => 'Assunto',
                    (string)($dc->description?? '') => 'Descrição',
                    (string)($cp->keywords   ?? '') => 'Palavras-chave',
                    (string)($cp->lastModifiedBy ?? '') => 'Última Modificação por',
                    (string)($cp->revision   ?? '') => 'Revisão',
                    (string)($dcterms->created  ?? '') => 'Data de Criação',
                    (string)($dcterms->modified ?? '') => 'Última Modificação',
                ];

                foreach ($map as $val => $label) {
                    if ($val !== '') {
                        $meta['fields'][$label] = htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
                    }
                }
            }
        }

        if ($appXml) {
            $xml = $this->parseXml($appXml);
            if ($xml !== null) {
                $appMap = [
                    'Application'   => 'Aplicativo',
                    'AppVersion'    => 'Versão do Aplicativo',
                    'Company'       => 'Empresa',
                    'Pages'         => 'Páginas',
                    'Words'         => 'Palavras',
                    'Characters'    => 'Caracteres',
                ];
                foreach ($appMap as $tag => $label) {
                    $val = (string)($xml->$tag ?? '');
                    if ($val !== '') {
                        $meta['fields'][$label] = htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
                    }
                }
            }
        }

        if (count($meta['fields']) === 0) {
            $meta['fields']['Metadados'] = 'Nenhum metadado encontrado no documento';
        }
    }

    private function gpsToDecimal(array $coords, string $ref): float
    {
        $deg = $this->fracToFloat($coords[0] ?? '0/1');
        $min = $this->fracToFloat($coords[1] ?? '0/1');
        $sec = $this->fracToFloat($coords[2] ?? '0/1');

        $decimal = $deg + ($min / 60) + ($sec / 3600);

        if (in_array(strtoupper($ref), ['S', 'W'], true)) {
            $decimal *= -1;
        }

        return round($decimal, 6);
    }

    private function fracToFloat(mixed $frac): float
    {
        if (!is_scalar($frac)) {
            return 0.0;
        }
        $frac  = (string)$frac;
        $parts = explode('/', $frac);
        if (count($parts) === 2 && (float)$parts[1] !== 0.0) {
            return (float)$parts[0] / (float)$parts[1];
        }
        return (float)$frac;
    }

    private function decodePdfString(string $str): string
    {
        if (str_starts_with($str, "\xfe\xff")) {
            return mb_convert_encoding(substr($str, 2), 'UTF-8', 'UTF-16BE');
        }
        $str = preg_replace('/D:(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})(\d{2}).*/', '$1-$2-$3 $4:$5:$6', $str);
        return $str ?? '';
    }

    /**
     * Lê uma entrada do ZIP somente se o tamanho descomprimido declarado
     * estiver dentro do teto. Sem isso, um DOCX pequeno com core.xml de
     * centenas de MB (zip bomb) estoura a memória ao descomprimir.
     */
    private function zipEntryLimited(ZipArchive $zip, string $name, array &$meta): ?string
    {
        $stat = $zip->statName($name);
        if ($stat === false) {
            return null;
        }

        if (($stat['size'] ?? 0) > 1048576) {
            $meta['fields']['Aviso'] = 'Metadado ignorado: ' . $name . ' excede o limite de 1 MB descomprimido.';
            return null;
        }

        $content = $zip->getFromName($name);
        return $content === false ? null : $content;
    }

    /**
     * XML de metadado sem DOCTYPE e sem acesso à rede/entidades externas
     * (defesa em profundidade contra XXE e entity expansion).
     */
    private function parseXml(string $xml): ?SimpleXMLElement
    {
        if (stripos($xml, '<!DOCTYPE') !== false) {
            return null;
        }

        $parsed = @simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        return $parsed === false ? null : $parsed;
    }

    /** Confere os magic bytes do arquivo contra a extensão informada. */
    private function contentMatchesExtension(string $tmp, string $ext): bool
    {
        $handle = @fopen($tmp, 'rb');
        if ($handle === false) {
            return false;
        }
        $head = fread($handle, 8);
        fclose($handle);

        if ($head === false) {
            return false;
        }

        return match ($ext) {
            'pdf'         => str_starts_with($head, '%PDF'),
            'docx'        => str_starts_with($head, "PK\x03\x04"),
            'jpg', 'jpeg' => str_starts_with($head, "\xFF\xD8"),
            'png'         => $head === "\x89PNG\r\n\x1a\n",
            default       => false,
        };
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1073741824) return round($bytes / 1073741824, 2) . ' GB';
        if ($bytes >= 1048576)   return round($bytes / 1048576, 2) . ' MB';
        if ($bytes >= 1024)      return round($bytes / 1024, 2) . ' KB';
        return $bytes . ' B';
    }
}
