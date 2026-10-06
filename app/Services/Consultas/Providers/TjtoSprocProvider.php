<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Sproc\TjtoSprocParser;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** SPROC histórico; nome descobre cadastros, documento exato confirma a parte. */
class TjtoSprocProvider implements ConsultaProvider
{
    private const BASE = 'http://sproc.tjto.jus.br/SPROCNEWCONSULTAS/Juridico/';

    public function __construct(private TjtoSprocParser $parser) {}

    public function nome(): string
    {
        return 'tjto_sproc';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if (! config('consultas.providers.tjto_sproc.habilitado', false) || $slug !== 'tjto-sproc/historico') {
            return $this->resposta('fatal', 'Consulta histórica SPROC desabilitada.');
        }
        $numero = trim((string) ($params['processo'] ?? ''));
        $nome = trim((string) ($params['nome_parte'] ?? ''));
        $documento = preg_replace('/\D/', '', (string) ($params['documento'] ?? ''));
        if ($numero !== '' && ! preg_match('/^\d{4}\.\d{4}\.\d{4}-\d\/\d{1,3}$/', $numero)) {
            return $this->resposta('erro_participante', 'Informe o protocolo SPROC com recurso, como 2009.0005.5892-8/0.');
        }
        if ($numero === '' && (! preg_match('/^\d{14}$/', $documento) || mb_strlen($nome) < 5 || mb_strlen($nome) > 40)) {
            return $this->resposta('erro_participante', 'A busca histórica exige CNPJ e razão social de 5 a 40 caracteres, ou protocolo SPROC.');
        }
        $paginas = [];
        $limiteTempo = microtime(true) + (int) config('consultas.providers.tjto_sproc.tempo_max_s', 240);
        try {
            if ($numero !== '') {
                $registro = $this->ficha($numero, $paginas, $limiteTempo);

                return $this->resposta('sucesso', 'Ficha histórica do SPROC; não comprova atualização após migração.',
                    ['processos' => [$registro], 'total_encontrado' => 1], $paginas);
            }
            // Enumerar todas as páginas de cadastros: só depois é possível escolher por CNPJ.
            $cadastros = [];
            $totalPartes = null;
            for ($pagina = 1; ; $pagina++) {
                $this->limite($pagina, 50);
                $p = ['TXT_NOMEPARTE' => $nome, 'Natureza' => '2'];
                if ($pagina > 1) {
                    $p += ['TipoOperacao' => 3, 'NRAbsolutePage' => $pagina - 1];
                }
                $r = $this->parser->partes($this->get('ResConProcParte_Certidao.asp', $p, $paginas, $limiteTempo));
                if ($r['pagina'] !== $pagina || ($pagina === 1 && $r['total'] === null)) {
                    throw new RuntimeException('Paginação de cadastros SPROC não confirmada.');
                }
                $totalPartes ??= $r['total'];
                foreach ($r['partes'] as $parte) {
                    if (isset($cadastros[$parte['id']])) {
                        throw new RuntimeException('A origem repetiu uma página de cadastros.');
                    }
                    $cadastros[$parte['id']] = $parte;
                }
                if (! $r['tem_proxima']) {
                    break;
                }
            }
            if (count($cadastros) !== $totalPartes) {
                throw new RuntimeException('Relação de cadastros SPROC incompleta.');
            }
            $confirmados = array_filter($cadastros, fn ($p) => $p['documento'] === $documento);
            if ($confirmados === []) {
                return $this->resposta('indeterminado', 'Nenhum cadastro com CNPJ exato foi confirmado nessa busca por razão social. Isso não afirma ausência de processos.', [], $paginas);
            }
            $processos = [];
            foreach ($confirmados as $parte) {
                $vistos = [];
                $total = null;
                for ($pagina = 1; ; $pagina++) {
                    $this->limite($pagina, 100);
                    $p = ['TXT_PARAM1' => $parte['id'], 'TXT_PARAM2' => '', 'TXT_SOURCE' => 'ResConProcParte', 'CMB_NUMMOV' => 99, 'CHK_PARTE' => ''];
                    if ($pagina > 1) {
                        $p += ['TipoOperacao' => 3, 'NRAbsolutePage' => $pagina - 1];
                    }
                    $r = $this->parser->processos($this->get($pagina === 1 ? 'ResConProc01_Certidao.asp' : 'ResConProc01.asp', $p, $paginas, $limiteTempo));
                    if ($pagina === 1 && $r['documento_parte'] !== $documento) {
                        throw new RuntimeException('O documento da relação diverge do cadastro selecionado.');
                    }
                    $total ??= $r['total'];
                    if ($r['pagina'] !== $pagina || $total === null || ($r['total'] !== null && $r['total'] !== $total)) {
                        throw new RuntimeException('Total ou página SPROC mudou durante a captura.');
                    }
                    foreach ($r['processos'] as $registro) {
                        if (isset($vistos[$registro['processo']])) {
                            throw new RuntimeException('A origem repetiu uma página de processos.');
                        }
                        $vistos[$registro['processo']] = true;
                        $registro += ['identidade_confirmada' => true, 'parte_consultada' => $parte['nome'], 'documento_parte_consultada' => $documento];
                        $processos[$registro['processo']] = $registro;
                    }
                    if (! $r['tem_proxima']) {
                        break;
                    }
                }
                if (count($vistos) !== $total) {
                    throw new RuntimeException('Relação de processos SPROC incompleta.');
                }
            }
            // Completar a primeira ficha sem perder a relação confirmada se o detalhe falhar.
            $detalhadas = 0;
            if ($processos !== []) {
                $primeiro = array_key_first($processos);
                try {
                    $processos[$primeiro] = array_replace($processos[$primeiro], $this->ficha($primeiro, $paginas, $limiteTempo));
                    $detalhadas = 1;
                } catch (RuntimeException|\Illuminate\Http\Client\ConnectionException $e) {
                    // A relação segue válida; as fichas não lidas são declaradas abaixo.
                }
            }

            return $this->resposta('sucesso', 'Histórico cível do SPROC encontrado por razão social e confirmado pelo CNPJ publicado; não representa toda a carteira do tribunal.',
                ['processos' => array_values($processos), 'total_encontrado' => count($processos),
                    'fichas_truncadas' => count($processos) - $detalhadas, 'cadastros_confirmados' => count($confirmados)], $paginas);
        } catch (RuntimeException|\Illuminate\Http\Client\ConnectionException $e) {
            return $this->resposta('retry', 'Não foi possível confirmar a leitura completa do SPROC. Nenhuma ausência de processo foi concluída.', [], $paginas);
        }
    }

    private function limite(int $pagina, int $max): void
    {
        if ($pagina > $max) {
            throw new RuntimeException('Limite operacional atingido.');
        }
    }

    private function ficha(string $numero, array &$paginas, float $limite): array
    {
        [$protocolo, $recurso] = explode('/', $numero);
        $params = ['TXT_PARAM1' => $protocolo, 'TXT_PARAM2' => $recurso, 'CMB_NUMMOV' => 99, 'TXT_SOURCE' => 'ResConProcNum', 'CHK_PARTE' => ''];

        return $this->parser->ficha($this->get('ResConProc02.asp', $params, $paginas, $limite), $numero)
            + ['url_origem' => self::BASE.'ResConProc02.asp?'.http_build_query($params)];
    }

    private function get(string $path, array $params, array &$paginas, float $limite): string
    {
        if (microtime(true) >= $limite) {
            throw new RuntimeException('Tempo de leitura esgotado.');
        }
        $r = Http::timeout(min(30, max(1, (int) ($limite - microtime(true)))))->withoutRedirecting()->get(self::BASE.$path, $params);
        if ($r->status() !== 200 || strlen($r->body()) > 5000000) {
            throw new RuntimeException('SPROC indisponível.');
        }
        $paginas[] = ['titulo' => 'TJTO — SPROC histórico', 'url' => self::BASE.$path, 'metodo' => 'GET', 'params' => $params,
            'http' => 200, 'bytes' => strlen($r->body()), 'sha256' => hash('sha256', $r->body()),
            'formato' => 'html', 'html' => $r->body(), 'principal' => true];

        return $r->body();
    }

    private function resposta(string $status, string $mensagem, array $data = [], array $paginas = []): RespostaProvider
    {
        return new RespostaProvider($status, $status === 'retry' ? 503 : 200,
            ['data' => [$data + ['processos' => [], 'acervo_historico' => true, 'paginas' => 1, 'pagina_atual' => 1]]],
            $mensagem, billable: false, price: 0.0, paginas: $paginas,
            origemRespondeu: in_array($status, ['sucesso', 'indeterminado'], true) ? true : null);
    }
}
