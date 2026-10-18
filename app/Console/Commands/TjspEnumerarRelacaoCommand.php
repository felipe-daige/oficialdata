<?php

namespace App\Console\Commands;

use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Esaj\EnumerarRelacaoTjsp;
use Illuminate\Console\Command;

class TjspEnumerarRelacaoCommand extends Command
{
    protected $signature = 'tjsp:enumerar-relacao {documento : CPF/CNPJ de controle autorizado}
        {--acervo= : cpopg, cposg ou cposgcr}
        {--execucao= : identificador da medição, somente letras, números, hífen e sublinhado}
        {--paginas=3 : orçamento desta chamada, de 1 a 10}
        {--foro= : partição cpopg comprovada: 506 (Ribeirão Preto), alcance parcial}
        {--executar : permite leituras diretas gratuitas; sem esta opção apenas mostra o plano}';

    protected $description = 'Mede a relação TJSP com retomada por acervo, duas passagens e evidência privada, sem solver, proxy ou contratação';

    public function handle(EnumerarRelacaoTjsp $enumerador): int
    {
        $acervo = (string) $this->option('acervo');
        $execucao = (string) $this->option('execucao');
        $orcamento = filter_var($this->option('paginas'), FILTER_VALIDATE_INT);
        $foro = $this->option('foro') === null ? null : filter_var($this->option('foro'), FILTER_VALIDATE_INT);
        if (! in_array($acervo, ['cpopg', 'cposg', 'cposgcr'], true)
            || ! preg_match('/\A[a-zA-Z0-9_-]{1,80}\z/', $execucao)
            || $orcamento === false || $orcamento < 1 || $orcamento > 10
            || ($foro !== null && ($acervo !== 'cpopg' || $foro !== 506))) {
            $this->error('Informe acervo, identificador de execução e orçamento entre 1 e 10.');

            return self::FAILURE;
        }

        $this->line("Acervo {$acervo}; até {$orcamento} leituras diretas; teto financeiro R$ 0,00.");
        if ($foro !== null) {
            $this->warn("Somente foro {$foro}; demais foros e eproc não conferidos. Cobertura integral: não.");
        }
        if (! $this->option('executar')) {
            $this->line('Prévia: nenhuma leitura externa ou escrita realizada. Adicione --executar para medir.');

            return self::SUCCESS;
        }

        $diretorio = base_path('assets-privados/tjsp-vigilancia-20261017/'.$execucao.'/'.$acervo.($foro === null ? '' : '/foro-'.$foro));
        if (! is_dir($diretorio) && ! mkdir($diretorio, 0700, true) && ! is_dir($diretorio)) {
            throw new \RuntimeException('Não foi possível criar diretório privado de evidências.');
        }
        $trava = fopen($diretorio.'/.lock', 'c');
        if ($trava === false) {
            throw new \RuntimeException('Não foi possível abrir trava da medição.');
        }
        if (! flock($trava, LOCK_EX | LOCK_NB)) {
            fclose($trava);
            $this->error('Esta medição já está sendo executada.');

            return self::FAILURE;
        }

        try {
            $arquivo = $diretorio.'/estado.json';
            $estado = is_file($arquivo) ? json_decode(file_get_contents($arquivo), true, flags: JSON_THROW_ON_ERROR) : [];
            $estado = $enumerador->executar(
                (string) $this->argument('documento'), $acervo, $orcamento, $estado,
                function (array $estado, RespostaProvider $resposta) use ($diretorio, $arquivo) {
                    // Whitelist: sem cookies, headers, HTML, tokens, campos de formulário ou
                    // parâmetros da requisição. O hash permite confrontar com a captura da origem.
                    $evidencia = [
                        'observado_em' => $estado['ultima_tentativa_em'],
                        'chamada' => $estado['chamadas'], 'status' => $resposta->status,
                        'http' => $resposta->httpCode, 'custo' => $resposta->price,
                        'resposta' => [
                            'total' => $resposta->raw['data'][0]['total_encontrado'] ?? null,
                            'paginas' => $resposta->raw['data'][0]['paginas'] ?? null,
                            'pagina' => $resposta->raw['data'][0]['pagina_atual'] ?? null,
                            'pagina_publicada' => $resposta->raw['data'][0]['pagina_publicada'] ?? null,
                            'documento_nao_indexado' => $resposta->raw['data'][0]['documento_nao_indexado'] ?? false,
                            'numeros' => array_values(array_map(
                                fn (array $p) => preg_replace('/\D/', '', (string) ($p['processo'] ?? '')),
                                $resposta->raw['data'][0]['processos'] ?? [],
                            )),
                            'registros' => array_map(fn (array $p) => array_intersect_key($p, array_flip([
                                'processo', 'codigo', 'foro',
                            ])), $resposta->raw['data'][0]['processos'] ?? []),
                        ],
                        'origem' => array_map(fn (array $p) => array_intersect_key($p, array_flip([
                            'metodo', 'http', 'bytes', 'sha256',
                        ])), $resposta->paginas),
                    ];
                    foreach ($resposta->paginas as $i => $pagina) {
                        if (is_string($pagina['html'] ?? null)) {
                            $captura = $this->htmlSanitizado($pagina['html']);
                            $nome = 'leitura-'.str_pad((string) $estado['chamadas'], 5, '0', STR_PAD_LEFT).'-'.$i.'.html';
                            if (file_put_contents($diretorio.'/'.$nome, $captura, LOCK_EX) === false) {
                                throw new \RuntimeException('Falha ao guardar captura sanitizada.');
                            }
                            chmod($diretorio.'/'.$nome, 0600);
                            $evidencia['origem'][$i]['captura_sanitizada'] = $nome;
                            $evidencia['origem'][$i]['sha256_sanitizado'] = hash('sha256', $captura);
                        }
                    }
                    $this->gravarJson($diretorio.'/leitura-'.str_pad((string) $estado['chamadas'], 5, '0', STR_PAD_LEFT).'.json', $evidencia);
                    $this->gravarJson($arquivo, $estado);
                }, foro: $foro,
            );
            $this->line(json_encode(array_intersect_key($estado, array_flip([
                'status', 'passagem', 'pagina', 'chamadas', 'problemas', 'motivo', 'cobertura_integral', 'foro', 'alcance', 'ressalva',
            ])), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $this->line('Checkpoint e evidências: '.$diretorio);

            return in_array($estado['status'], ['indisponivel', 'parcial'], true) ? self::FAILURE : self::SUCCESS;
        } finally {
            flock($trava, LOCK_UN);
            fclose($trava);
        }
    }

    private function gravarJson(string $arquivo, array $dados): void
    {
        $temporario = $arquivo.'.'.bin2hex(random_bytes(6)).'.tmp';
        try {
            if (file_put_contents($temporario, json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), LOCK_EX) === false) {
                throw new \RuntimeException('Falha ao gravar checkpoint.');
            }
            chmod($temporario, 0600);
            if (! rename($temporario, $arquivo)) {
                throw new \RuntimeException('Falha ao publicar checkpoint.');
            }
        } finally {
            if (is_file($temporario)) {
                unlink($temporario);
            }
        }
    }

    private function htmlSanitizado(string $html): string
    {
        $dom = new \DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($dom);
            foreach ($xpath->query('//script|//style|//input|//textarea|//meta|//link|//iframe|//object|//embed|//comment()|//processing-instruction()') as $node) {
                $node->parentNode?->removeChild($node);
            }
            foreach ($xpath->query('//*') as $node) {
                foreach (iterator_to_array($node->attributes) as $attr) {
                    if (! in_array($attr->name, ['id', 'class', 'colspan', 'rowspan'], true)) {
                        $node->removeAttribute($attr->name);
                    }
                }
            }

            return $dom->saveHTML();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }
    }
}
