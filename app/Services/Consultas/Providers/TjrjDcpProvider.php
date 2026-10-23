<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Support\Egresso\Egresso;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * TJRJ — sistema antigo (DCP), 1º grau, pela API pública da Consulta Processual. Medido em 2026-10-23.
 *
 * O acervo de numeração `0…` anterior ao eproc segue no DCP: o eproc não acha esses números (responde
 * `retry` por número) e o monitoramento mostrava "o tribunal não respondeu" para sempre. A Consulta
 * Processual (`www3.tjrj.jus.br/consultaprocessual`) é uma SPA Angular sobre uma API JSON:
 *
 * 1. `processos/por-numeracao-unica` — CNJ → número interno (`2022.001.034880-2`) ou o endereço de
 *    outro sistema (eproc, PJe, Projudi, SEEU), que aqui é "não está no DCP";
 * 2. `processos/por-numero/movimentos` — cabeçalho, partes e a trilha INTEIRA, cada ato com `ordem`.
 *
 * O cliente da SPA manda `recaptcha-token` quando a API devolve uma chave de site; em 2026-10-23
 * `security/recuperar-site-key` respondeu `204` (sem chave) e as duas chamadas responderam sem token.
 * Se o captcha voltar, a recusa vira `retry` — nunca "não encontrado".
 *
 * Só por número. Sem custo de origem. Contrato: docs/provedores/tjrj/dcp.md.
 */
class TjrjDcpProvider implements ConsultaProvider
{
    /** Ponto do `Egresso`: a chave da fonte. Sem declaração própria, sai direto. */
    private const PONTO = 'tjrj_dcp_processos';

    /** Detalhes que não entram no texto do ato: datas (já estão no ato) e a situação, que muda. */
    private const DETALHE_FORA_DO_TEXTO = '/^\s*(data|situa[çc][ãa]o)\b/iu';

    public function nome(): string
    {
        return 'tjrj_dcp';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if ($slug !== 'tjrj-dcp/primeiro-grau' || ! config('consultas.providers.tjrj_dcp.habilitado', false)) {
            return $this->resposta('fatal', 'Consulta DCP TJRJ desabilitada ou slug inválido.');
        }

        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? '')) ?? '';
        if (strlen($numero) !== 20 || substr($numero, 13, 3) !== '819') {
            return $this->resposta('fatal', 'O sistema antigo do TJRJ é consultado só pelo número CNJ de um processo do TJRJ.');
        }

        if (Egresso::para(self::PONTO)->recusa()) {
            return $this->resposta('retry', 'A saída de rede para o TJRJ está recusada pela operação.');
        }

        $cnj = substr($numero, 0, 7).'-'.substr($numero, 7, 2).'.'.substr($numero, 9, 4).'.8.19.'.substr($numero, 16, 4);

        $local = $this->tentar(fn () => $this->localizar($cnj));
        if ($local === null) {
            return $this->resposta('retry', 'O TJRJ não respondeu à consulta pelo número. Tente novamente.');
        }
        if ($local['interno'] === null) {
            return $this->resposta('nao_encontrado', $local['mensagem'], $this->raw([]));
        }

        $ficha = $this->tentar(fn () => $this->ficha($cnj, $local['interno']));
        if ($ficha === null) {
            return $this->resposta('retry', 'O TJRJ não abriu os movimentos do processo. Tente novamente.');
        }

        return $this->resposta('sucesso', null, $this->raw([$ficha]));
    }

    /**
     * CNJ → número interno do DCP. `interno` nulo = o TJRJ respondeu que o processo não está no DCP.
     *
     * @return array{interno: ?string, mensagem: ?string}
     */
    private function localizar(string $cnj): array
    {
        $r = $this->post('processos/por-numeracao-unica', ['tipoProcesso' => '1', 'codigoProcesso' => $cnj]);

        if ($r->status() === 412) {
            $texto = mb_strtolower(implode(' ', array_map('strval', (array) $r->json())));
            if (str_contains($texto, 'não foi encontrado')) {
                return ['interno' => null, 'mensagem' => 'Processo não localizado no TJRJ.'];
            }
            if (str_contains($texto, 'número do processo inválido')) {
                return ['interno' => null, 'mensagem' => 'Número do processo inválido para o TJRJ.'];
            }

            // Captcha e qualquer recusa desconhecida: a origem não disse que o processo não existe.
            throw new \RuntimeException('O TJRJ recusou a consulta.');
        }

        $lista = $r->successful() ? $r->json() : null;
        if (! is_array($lista) || $lista === [] || ! array_is_list($lista)) {
            throw new \RuntimeException('Resposta da numeração única não reconhecida.');
        }

        foreach ($lista as $item) {
            if ((string) ($item['tipoProcesso'] ?? '') === '1' && trim((string) ($item['url'] ?? '')) === ''
                && trim((string) ($item['numProcesso'] ?? '')) !== '') {
                return ['interno' => trim((string) $item['numProcesso']), 'mensagem' => null];
            }
        }

        $destino = (string) ($lista[0]['url'] ?? '');
        $sistema = match (true) {
            str_contains($destino, 'eproc') => 'eproc',
            str_contains($destino, 'pje') => 'PJe',
            str_contains($destino, 'projudi') => 'Projudi',
            str_contains($destino, 'seeu') => 'SEEU',
            default => 'outro sistema',
        };

        return ['interno' => null, 'mensagem' => "O processo não está no sistema antigo do TJRJ, e sim no {$sistema}."];
    }

    /** @return array<string, mixed> */
    private function ficha(string $cnj, string $interno): array
    {
        $r = $this->post('processos/por-numero/movimentos', [
            'tipoProcesso' => '1', 'codigoProcesso' => $interno, 'indProcVolumoso' => 'N', 'ultimaOrdemExibida' => null,
        ]);
        $d = $r->successful() ? $r->json() : null;

        if (! is_array($d) || ($d['codCnj'] ?? null) !== $cnj || ! is_array($d['movimentosProc'] ?? null)) {
            throw new \RuntimeException('Movimentos não confirmaram o processo pedido.');
        }

        $registro = array_filter([
            'processo' => $cnj,
            'outros_numeros' => [$interno],
            'classe' => $this->texto($d['descRito'] ?? null),
            'assunto' => $this->texto($d['txtAssunto'] ?? null),
            'foro' => $this->texto($d['nome'] ?? null),
            'vara' => $this->texto($d['descVara'] ?? null),
            'distribuicao' => $this->texto($d['dataDis'] ?? null),
            'situacao' => $this->texto($d['descSit'] ?? null),
        ], fn ($v) => $v !== null && $v !== '');

        [$polos, $rotulos] = $this->polos((array) ($d['personagensProcesso'] ?? []));

        $ficha = $registro + $polos + [
            'partes_rotulos' => $rotulos,
            'grau' => 1,
            'sistema_origem' => 'DCP',
            'identidade_confirmada' => true,
            'ultimas_movimentacoes' => $this->movimentos($d['movimentosProc']),
            'movimentacoes_nao_servidas' => false,
        ];

        // Processo volumoso pagina os movimentos (`ultimaOrdemExibida`), contrato ainda não medido:
        // declara a janela em vez de afirmar trilha completa.
        if (($d['processoVolumoso'] ?? false) === true || ($d['exibePaginacaoProcessoVolumoso'] ?? false) === true) {
            $ficha['janela_movimentacoes'] = 'eventos_publicos_parciais';
        }

        return $ficha;
    }

    /**
     * Um ato por `ordem`. O texto junta os eventos do ato (`Recebidos os autos | Remessa - …`) com os
     * detalhes estáveis; `ordem` vai como `evento` para dois atos iguais no mesmo dia não virarem um.
     *
     * @param  list<array<string, mixed>>  $movimentos
     * @return list<array{data: string, movimento: string, evento?: int}>
     */
    private function movimentos(array $movimentos): array
    {
        $out = [];
        foreach ($movimentos as $m) {
            $data = $this->texto($m['dtMovimento'] ?? null) ?? $this->texto($m['dt'] ?? null) ?? $this->texto($m['dtAtualizacao'] ?? null);
            $eventos = [];
            foreach ((array) ($m['movimentosExibicao'] ?? []) as $e) {
                $tipo = $this->texto($e['tipoMovimento'] ?? null);
                if ($tipo === null) {
                    continue;
                }
                $detalhes = [];
                foreach ((array) ($e['detalhesMovimento'] ?? []) as $det) {
                    $codigo = $this->texto($det['codigo'] ?? null);
                    $valor = $this->texto($det['descricao'] ?? null);
                    if ($codigo === null || $valor === null || preg_match(self::DETALHE_FORA_DO_TEXTO, $codigo)) {
                        continue;
                    }
                    $detalhes[] = rtrim($codigo, ': ').': '.$valor;
                }
                $eventos[] = $tipo.($detalhes === [] ? '' : ' - '.implode('; ', $detalhes));
            }

            $texto = implode(' | ', $eventos) ?: $this->texto($m['descrMov'] ?? null);
            if ($data === null || $texto === null) {
                continue;
            }

            $ato = ['data' => $data, 'movimento' => $texto];
            if (is_int($m['ordem'] ?? null) && $m['ordem'] > 0) {
                $ato['evento'] = $m['ordem'];
            }
            $out[] = $ato;
        }

        return $out;
    }

    /**
     * Partes por papel, com o rótulo da origem (`Autor`, `Impetrado`, `Executado`…) e os advogados
     * por último. Parte com situação diferente de ativa fica de fora.
     *
     * @param  list<array<string, mixed>>  $personagens
     * @return array{0: array<string, string>, 1: list<string>}
     */
    private function polos(array $personagens): array
    {
        $grupos = [];
        foreach ($personagens as $p) {
            $nome = $this->texto($p['nome'] ?? null);
            $papel = $this->texto($p['descPers'] ?? null);
            if ($nome === null || $papel === null || (isset($p['sitPers']) && $p['sitPers'] !== 'A')) {
                continue;
            }
            $grupos[mb_strtolower($papel)][] = $nome;
        }

        $advogados = $grupos['advogado'] ?? null;
        unset($grupos['advogado']);
        if ($advogados !== null) {
            $grupos['advogado'] = $advogados;
        }

        return [array_map(fn (array $nomes) => implode(', ', $nomes), $grupos), array_keys($grupos)];
    }

    private function post(string $caminho, array $corpo): Response
    {
        $base = rtrim((string) config('consultas.providers.tjrj_dcp.url', 'https://www3.tjrj.jus.br/consultaprocessual/api'), '/');

        return $this->cliente()->post("{$base}/{$caminho}", $corpo);
    }

    /**
     * 🔴 `decode_content: false` é medição, não gosto: o `412` da API ("O processo informado não foi
     * encontrado.") vem com `content-encoding: UTF-8`, que não é codificação nenhuma, e o cURL aborta
     * com o erro 61 quando pedimos decodificação. Sem isto o processo inexistente virava `retry`. As
     * respostas `200` não declaram codificação, e sem `Accept-Encoding` a origem não comprime.
     */
    private function cliente(): PendingRequest
    {
        $proxy = Egresso::para(self::PONTO)->url();

        return Http::withOptions(['force_ip_resolve' => 'v4', 'decode_content' => false] + ($proxy === null ? [] : ['proxy' => $proxy]))
            ->withHeaders([
                'User-Agent' => (string) config('consultas.providers.tjrj_dcp.user_agent',
                    'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36'),
                'Accept-Language' => 'pt-BR,pt;q=0.9',
                'Origin' => 'https://www3.tjrj.jus.br',
                'Referer' => 'https://www3.tjrj.jus.br/consultaprocessual/',
            ])
            ->connectTimeout(10)
            ->timeout((int) config('consultas.providers.tjrj_dcp.timeout', 60))
            ->asJson();
    }

    /** @return array<string, mixed>|null */
    private function tentar(\Closure $passo): ?array
    {
        for ($t = 1; $t <= 3; $t++) {
            try {
                return $passo();
            } catch (\Throwable) {
                if ($t < 3) {
                    usleep(1000 * $t * max(0, (int) config('consultas.providers.tjrj_dcp.pausa_retentativa_ms', 3000)));
                }
            }
        }

        return null;
    }

    private function texto(mixed $valor): ?string
    {
        if (! is_scalar($valor)) {
            return null;
        }
        $t = trim((string) preg_replace('/\s+/u', ' ', (string) $valor));

        return $t === '' ? null : $t;
    }

    /**
     * @param  list<array<string, mixed>>  $processos
     * @return array<string, mixed>
     */
    private function raw(array $processos): array
    {
        return ['data' => [[
            'processos' => $processos, 'pagina_atual' => 1, 'paginas' => 1,
            'total_encontrado' => count($processos), 'fichas_truncadas' => 0,
        ]]];
    }

    private function resposta(string $status, ?string $mensagem, array $raw = []): RespostaProvider
    {
        return new RespostaProvider($status, 200, $raw, $mensagem, billable: false, price: 0.0,
            origemRespondeu: in_array($status, ['sucesso', 'nao_encontrado'], true) ? true : null);
    }
}
