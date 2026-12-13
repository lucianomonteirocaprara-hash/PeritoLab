<?php
declare(strict_types=1);

class CustodyController extends Controller
{
    public function index(): void
    {
        $this->render('custody', [
            'pageTitle'  => 'Cadeia de Custódia',
            'activeMenu' => 'custody',
        ]);
    }

    public function process(): void
    {
        $error = null;
        $doc   = null;

        // campo => [rótulo, tamanho máximo em caracteres]
        $fields = [
            'process_number' => ['Número do Processo', 100],
            'responsible'    => ['Responsável pela Coleta', 150],
            'date'           => ['Data', 30],
            'description'    => ['Descrição da Evidência', 2000],
        ];

        $data = [];
        foreach ($fields as $key => [$label, $maxLength]) {
            $raw = $_POST[$key] ?? '';
            // Campo enviado como array (responsible[]=x) não pode quebrar
            // o trim() com TypeError: trata como vazio.
            $val = is_string($raw) ? trim($raw) : '';
            if ($val === '') {
                $error = "O campo \"{$label}\" é obrigatório.";
                break;
            }
            if (mb_strlen($val, 'UTF-8') > $maxLength) {
                $error = "O campo \"{$label}\" excede o limite de {$maxLength} caracteres.";
                break;
            }
            $data[$key] = htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
        }

        if (!$error) {
            $doc = [
                'process_number'  => $data['process_number'],
                'responsible'     => $data['responsible'],
                'date'            => $data['date'],
                'description'     => $data['description'],
                'generated_at'    => date('d/m/Y \à\s H:i:s'),
                'protocol'        => strtoupper(bin2hex(random_bytes(8))),
            ];
        }

        $this->render('custody', [
            'pageTitle'  => 'Cadeia de Custódia',
            'activeMenu' => 'custody',
            'doc'        => $doc,
            'error'      => $error,
            // Só strings voltam para a view (array em $_POST quebraria o
            // htmlspecialchars do formulário).
            'post'       => array_filter($_POST, 'is_string'),
        ]);
    }
}
