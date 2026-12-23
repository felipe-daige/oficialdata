<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
use App\Services\Consultas\Pdpj\ConferenciaPorGrau;
use App\Services\Consultas\Pdpj\PdpjTransporte;
use App\Support\Documento;

/**
 * Processos por CPF/CNPJ no PDPJ (Portal de Serviços do CNJ), um tribunal por vez — 18/11/2026.
 *
 * A base do PDPJ é nacional: a busca por `cpfCnpjParte` sem filtro conta a parte no país inteiro.
 * Cada fonte pede UM tribunal (`tribunal=<JTR>`), e esta classe confere que toda linha devolvida é
 * dele — filtro ignorado pela origem devolveria processos de outros tribunais sob o rótulo errado,
 * e isso é recusado, nunca entregue. Medições em docs/provedores/cnj/README.md.
 *
 * - `404` "Não foram encontrados registros" é negativo real (medido no nosso CNPJ).
 * - 100 processos por página; a continuação é um cursor (`searchAfter`), não um número de página:
 *   a página N custa N chamadas encadeadas (~0,6 s cada, R$ 0).
 * - O PDPJ entrega a capa de cada tramitação (classe, assunto, órgão, partes, último ato), não a
 *   trilha de movimentos — por isso a fonte é `FonteSemMovimentacoes`.
 * - Documento das partes vem inteiro da origem: serve só para apontar qual parte é o alvo e não
 *   sai desta classe.
 */
class PdpjProvider implements ConsultaProvider
{
    private const POR_PAGINA = 100;

    public function __construct(private PdpjTransporte $transporte) {}

    public function nome(): string
    {
        return 'pdpj';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $tribunal = preg_match('#^pdpj/processos/([a-z0-9]+)(?:/g([12]))?$#', $slug, $m) ? $m[1] : '';
        $grau = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : null;
        $jtr = (string) (config('consultas.providers.pdpj.tribunais.'.$tribunal.'.jtr') ?? '');
        if (! config('consultas.providers.pdpj.habilitado', false) || $jtr === '') {
            return $this->resposta('fatal', 'Consulta processual pelo PDPJ desabilitada ou tribunal não homologado.');
        }
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));
        if (! preg_match('/^(\d{11}|\d{14})$/', (string) $documento)) {
            return $this->resposta('fatal', 'Informe o CPF ou o CNPJ da parte.');
        }
        $pagina = max(1, (int) ($params['pagina'] ?? 1));
        $maxima = (int) config('consultas.providers.pdpj.pagina_maxima', 20);
        if ($pagina > $maxima) {
            return $this->resposta('fatal', "A consulta pelo PDPJ vai até a página {$maxima} ({$maxima}00 processos).");
        }

        $conferencia = null;
        if (PdpjProcessosFonte::confereRelacaoPorGrau($tribunal, $grau)) {
            if ($jtr !== str_replace('.', '', PdpjProcessosFonte::TRIBUNAIS[$tribunal][0])) {
                return $this->resposta('retry', 'Código do tribunal divergente no PDPJ. Nada foi cobrado.');
            }
            $conferencia = new ConferenciaPorGrau(strtoupper($tribunal), $grau);
        }
        if ($grau !== null) {
            return $this->porGrau($tribunal, $jtr, (string) $documento, $grau, $maxima, $conferencia);
        }

        $cursor = null;
        $corpo = null;
        for ($p = 1; $p <= $pagina; $p++) {
            $r = $this->transporte->buscar((string) $documento, $jtr, $cursor);
            if ($r === null || isset($r['erro'])) {
                return $this->resposta('retry', $this->motivoFora());
            }
            $http = (int) ($r['http'] ?? 0);
            $corpo = is_array($r['corpo'] ?? null) ? $r['corpo'] : null;
            if ($http === 404 && is_string($corpo['message'] ?? null) && preg_match('/n[ãa]o foram encontrados registros/iu', $corpo['message'])) {
                if ($conferencia && (! empty($corpo['content']) || ! empty($corpo['total']))) {
                    return $this->resposta('retry', 'O PDPJ informou uma ausência incompatível com a relação.');
                }

                return $p === 1
                    ? $this->resposta('nao_encontrado', null, $this->raw([], 0, $pagina), true)
                    : $this->resposta('fatal', 'A relação terminou antes da página pedida.', [], true);
            }
            if ($http !== 200 || ! is_array($corpo['content'] ?? null) || ! is_numeric($corpo['total'] ?? null)
                || ($conferencia && ! $conferencia->estruturaValida($corpo))) {
                return $this->resposta('retry', $http >= 500
                    // 503 do CNJ é por tribunal (20/11/2026): a sessão vale, este tribunal não respondeu.
                    ? 'O CNJ não respondeu para este tribunal agora. Nada foi cobrado; tente de novo em alguns minutos.'
                    : 'O PDPJ respondeu fora do contrato medido. Nada foi cobrado.');
            }
            if ($p < $pagina) {
                $prox = $corpo['searchAfter'] ?? null;
                if (! is_array($prox) || $prox === [] || count($corpo['content']) < self::POR_PAGINA) {
                    return $this->resposta('fatal', 'A relação terminou antes da página pedida.', [], true);
                }
                $cursor = implode(',', array_map('strval', $prox));
            }
        }

        $sigla = strtoupper($tribunal);
        if (! $this->doTribunal($corpo['content'], $sigla)) {
            return $this->resposta('retry', 'O PDPJ devolveu processos fora do tribunal pedido; a relação foi descartada. Nada foi cobrado.');
        }

        $total = (int) $corpo['total'];
        if ($conferencia) {
            // Na consulta combinada, cada CNJ conserva os graus confirmados na tramitação.
            // Uma página vazia contraditória não autoriza uma negativa.
            if (filter_var($corpo['total'], FILTER_VALIDATE_INT) === false || $total < count($corpo['content'])
                || ($total > 0 && $corpo['content'] === [])) {
                return $this->resposta('retry', 'O PDPJ informou uma contagem incompatível com a relação.');
            }
            $processos = [];
            foreach ($corpo['content'] as $item) {
                $tramitacoes = $conferencia->tramitacoes($item);
                if ($tramitacoes !== []) {
                    $item['tramitacoes'] = $tramitacoes;
                    $processos[$item['numeroProcesso']] = $this->linha($item, (string) $documento, $sigla);
                }
            }
            if ($conferencia->parcial() && $processos === []) {
                return $this->resposta('retry', 'O PDPJ não confirmou as tramitações do tribunal.');
            }
            $raw = $this->raw(array_values($processos), $total, $pagina);
            $raw['data'][0]['relacao_parcial'] = $conferencia->parcial() || count($processos) < $total;

            return $this->resposta($processos === [] ? 'nao_encontrado' : 'sucesso', null, $raw, true);
        }

        $processos = array_map(fn (array $i) => $this->linha($i, (string) $documento, $sigla), $corpo['content']);

        return $this->resposta($processos === [] ? 'nao_encontrado' : 'sucesso', null, $this->raw($processos, $total, $pagina), true);
    }

    /**
     * Reserva por grau (18/11/2026): o PDPJ não filtra grau, então varre a relação do tribunal (até
     * `pagina_maxima` páginas) e guarda só os processos com tramitação no grau pedido, mostrando a dele.
     * Uma página sem o grau não é negativo — só a relação inteira. Sem paginação para o cliente.
     */
    private function porGrau(string $tribunal, string $jtr, string $documento, int $grau, int $maxima, ?ConferenciaPorGrau $conferencia): RespostaProvider
    {
        $sigla = strtoupper($tribunal);
        $cursor = null;
        $processos = [];
        $parcial = false;
        for ($p = 1; $p <= $maxima; $p++) {
            $r = $this->transporte->buscar($documento, $jtr, $cursor);
            if ($r === null || isset($r['erro'])) {
                if ($conferencia && $processos !== []) {
                    $parcial = true;
                    break;
                }

                return $this->resposta('retry', $this->motivoFora());
            }
            $http = (int) ($r['http'] ?? 0);
            $corpo = is_array($r['corpo'] ?? null) ? $r['corpo'] : null;
            if ($http === 404 && is_string($corpo['message'] ?? null) && preg_match('/n[ãa]o foram encontrados registros/iu', $corpo['message'])) {
                $parcial = $conferencia && ($p > 1 || ! empty($corpo['content']) || ! empty($corpo['total']));
                break;
            }
            if ($http !== 200 || ! is_array($corpo['content'] ?? null) || ! is_numeric($corpo['total'] ?? null)
                || ($conferencia && ! $conferencia->estruturaValida($corpo))) {
                if ($conferencia && $processos !== []) {
                    $parcial = true;
                    break;
                }

                return $this->resposta('retry', $http >= 500
                    // 503 do CNJ é por tribunal (20/11/2026): a sessão vale, este tribunal não respondeu.
                    ? 'O CNJ não respondeu para este tribunal agora. Nada foi cobrado; tente de novo em alguns minutos.'
                    : 'O PDPJ respondeu fora do contrato medido. Nada foi cobrado.');
            }
            if (! $this->doTribunal($corpo['content'], $sigla)) {
                return $this->resposta('retry', 'O PDPJ devolveu processos fora do tribunal pedido; a relação foi descartada. Nada foi cobrado.');
            }
            foreach ($corpo['content'] as $item) {
                $doGrau = $conferencia?->tramitacoes($item) ?? array_values(array_filter(
                    $this->tramitacoesDe($item, $sigla),
                    fn (array $t) => (int) ($t['grau']['numero'] ?? 0) === $grau,
                ));
                if ($doGrau !== []) {
                    $indice = $conferencia ? $item['numeroProcesso'] : count($processos);
                    $processos[$indice] = $this->linha(array_replace($item, ['tramitacoes' => $doGrau]), $documento, $sigla);
                }
            }
            if ($conferencia) {
                $cursor = $conferencia->proximoCursor($corpo);
                if ($cursor === null || $p === $maxima) {
                    $parcial = $conferencia->parcial() || $cursor !== null;
                    break;
                }

                continue;
            }
            $prox = $corpo['searchAfter'] ?? null;
            if (! is_array($prox) || $prox === [] || count($corpo['content']) < self::POR_PAGINA) {
                break;
            }
            if ($p === $maxima) {
                $parcial = true;
                break;
            }
            $cursor = implode(',', array_map('strval', $prox));
        }

        if ($conferencia && $parcial && $processos === []) {
            return $this->resposta('retry', "O PDPJ não confirmou a relação do {$sigla} no {$grau}º grau. Nada foi cobrado.");
        }
        $processos = array_values($processos);

        // Até 2.000 linhas cabem na varredura; a RESERVA detalha as 100 primeiras e conta todas (o
        // TJRO do controle deu 1.962 no 1º grau, 18/11/2026). O card vendido por grau (02/12/2026) traz
        // todas: a varredura já as leu, e a consulta de um grau não tem compra de páginas.
        $vendida = in_array($tribunal, PdpjProcessosFonte::VITRINE_POR_GRAU, true);
        $raw = $this->raw($vendida ? $processos : array_slice($processos, 0, self::POR_PAGINA), count($processos), 1);
        $raw['data'][0]['paginas'] = 1;
        $raw['data'][0]['relacao_parcial'] = $parcial;

        return $this->resposta($processos === [] && ! $parcial ? 'nao_encontrado' : 'sucesso', null, $raw, true);
    }

    /**
     * 🔴 Linha sem a sigla do tribunal pedido e sem tramitação dele = filtro ignorado pela origem.
     *
     * @param  list<mixed>  $content
     */
    private function doTribunal(array $content, string $sigla): bool
    {
        foreach ($content as $item) {
            // 🔴 Linha sem tramitação do tribunal pedido = filtro ignorado pela origem. Não se entrega
            // relação nacional sob o rótulo de um tribunal. O critério é a TRAMITAÇÃO, não o
            // `siglaTribunal` (que é a origem do processo): no STJ as 100 linhas medidas em 18/11/2026
            // vinham de TJs e TRFs, todas com tramitação `STJ`.
            // Linha sem tramitação nenhuma (2 de 100 no TJRR) vale pela sigla do processo.
            if (! is_array($item)
                || (strtoupper((string) ($item['siglaTribunal'] ?? '')) !== $sigla && $this->tramitacoesDe($item, $sigla) === [])
                || ! preg_match('/^\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4}$/', (string) ($item['numeroProcesso'] ?? ''))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Linha no contrato `data[0].processos[]` da família e-SAJ (ver `EsajProcessosFonteBase`).
     * A tramitação mostrada é a ativa de grau mais alto DO TRIBUNAL PEDIDO; as outras dele ficam
     * contadas em `graus`. Tramitação de outro tribunal (o recurso que subiu ao STJ) não entra: o
     * card do TJAM mostrava a Presidência do STJ (1 em 100 no TJAM e no TJPR, 18/11/2026).
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public function linha(array $item, string $documento, ?string $sigla = null): array
    {
        $tramitacoes = $sigla !== null
            ? $this->tramitacoesDe($item, $sigla)
            : array_values(array_filter((array) ($item['tramitacoes'] ?? []), 'is_array'));
        usort($tramitacoes, fn ($a, $b) => [! empty($b['ativo']), (int) ($b['grau']['numero'] ?? 0)]
            <=> [! empty($a['ativo']), (int) ($a['grau']['numero'] ?? 0)]);
        $t = $tramitacoes[0] ?? [];
        $sigiloso = (int) ($item['nivelSigilo'] ?? 0) > 0 || (int) ($t['nivelSigilo'] ?? 0) > 0;
        $data = fn ($v) => is_string($v) && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m) ? "{$m[3]}/{$m[2]}/{$m[1]}" : null;

        $ultimo = (array) ($t['ultimoMovimento'] ?? []);
        $situacao = (! empty($t['ativo']) ? 'Em tramitação' : 'Sem tramitação ativa')
            .(($ultimo['descricao'] ?? '') !== '' ? ' · último ato'.(($d = $data($ultimo['dataHora'] ?? null)) ? " em {$d}" : '').': '.trim((string) $ultimo['descricao']) : '');

        $partes = $sigiloso ? ['rotulos' => [], 'polos' => [], 'advogados' => [], 'alvo' => null] : $this->partes((array) ($t['partes'] ?? []), $documento);

        return array_filter(array_merge([
            'processo' => (string) $item['numeroProcesso'],
            'classe' => $t['classe'][0]['descricao'] ?? null,
            'assunto' => $t['assunto'][0]['descricao'] ?? null,
            'vara' => $t['orgaoJulgador']['nome'] ?? null,
            'normalizado_valor_acao' => is_numeric($t['valorAcao'] ?? null) && (float) $t['valorAcao'] > 0 ? (float) $t['valorAcao'] : null,
            'valor_acao' => is_numeric($t['valorAcao'] ?? null) && (float) $t['valorAcao'] > 0
                ? 'R$ '.number_format((float) $t['valorAcao'], 2, ',', '.') : null,
            'distribuicao' => $data($t['dataHoraUltimaDistribuicao'] ?? null) ?? $data($t['dataHoraAjuizamento'] ?? null),
            'situacao' => $situacao,
            'grau' => (int) ($t['grau']['numero'] ?? 1) ?: 1,
            'graus' => array_values(array_unique(array_filter(array_map(fn ($x) => (int) ($x['grau']['numero'] ?? 0), $tramitacoes)))),
            'partes_rotulos' => $partes['rotulos'] ?: null,
            'advogados' => $partes['advogados'] ?: null,
            'parte_consultada' => $partes['alvo']['nome'] ?? null,
            'parte_consultada_polo' => $partes['alvo']['rotulo'] ?? null,
            'sigiloso' => $sigiloso ?: null,
            'sistema_origem' => 'PDPJ',
            'movimentacoes_nao_servidas' => true,
            // A origem filtrou pelo documento: a identidade da parte vem do próprio índice.
            'identidade_confirmada' => true,
        ], $partes['polos']), fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /**
     * Tramitações de UM tribunal. Sem `tribunal` na tramitação, vale a sigla do processo.
     *
     * @param  array<string, mixed>  $item
     * @return list<array<string, mixed>>
     */
    private function tramitacoesDe(array $item, string $sigla): array
    {
        return array_values(array_filter(
            (array) ($item['tramitacoes'] ?? []),
            fn ($t) => is_array($t)
                && strtoupper((string) ($t['tribunal']['sigla'] ?? $item['siglaTribunal'] ?? '')) === $sigla,
        ));
    }

    /**
     * Partes agrupadas pelo rótulo da origem ("Requerente", "Réu"…), advogados à parte, e qual parte
     * é o documento consultado.
     *
     * @param  list<array<string, mixed>>  $partes
     * @return array{rotulos: list<string>, polos: array<string, string>, advogados: list<string>, alvo: array{nome: string, rotulo: string}|null}
     */
    private function partes(array $partes, string $documento): array
    {
        $polos = [];
        $advogados = [];
        $alvo = null;
        foreach ($partes as $parte) {
            $nome = trim((string) ($parte['nome'] ?? ''));
            if ($nome === '' || ! empty($parte['sigilosa'])) {
                continue;
            }
            $tipo = trim((string) ($parte['tipoParte'] ?? ''));
            $polo = (string) ($parte['polo'] ?? '');
            $rotulo = $tipo !== ''
                ? mb_convert_case(mb_strtolower($tipo), MB_CASE_TITLE, 'UTF-8')
                : match ($polo) {
                    'ATIVO' => 'Polo ativo', 'PASSIVO' => 'Polo passivo', default => 'Outros participantes'
                };
            $polos[$rotulo][] = $nome;
            foreach ((array) ($parte['documentosPrincipais'] ?? []) as $doc) {
                if ($alvo === null && preg_replace('/\D/', '', (string) ($doc['numero'] ?? '')) === $documento) {
                    $alvo = ['nome' => $nome, 'rotulo' => $rotulo];
                }
            }
            foreach ((array) ($parte['representantes'] ?? []) as $rep) {
                if (($rep['tipoRepresentacao'] ?? '') === 'ADVOGADO' && trim((string) ($rep['nome'] ?? '')) !== '') {
                    $oab = collect((array) ($rep['oab'] ?? []))->map(fn ($o) => trim(($o['numero'] ?? '').'/'.($o['uf'] ?? ''), '/'))->filter()->implode(', ');
                    $advogados[] = trim($rep['nome']).($oab !== '' ? " (OAB {$oab})" : '');
                }
            }
        }
        $linhas = array_map(fn ($nomes) => implode(', ', array_values(array_unique($nomes))), $polos);

        return ['rotulos' => array_keys($linhas), 'polos' => $linhas, 'advogados' => array_values(array_unique($advogados)), 'alvo' => $alvo];
    }

    /**
     * @param  list<array<string, mixed>>  $processos
     * @return array<string, mixed>
     */
    private function raw(array $processos, int $total, int $pagina): array
    {
        $paginas = max(1, (int) ceil($total / self::POR_PAGINA));

        return ['data' => [[
            'processos' => $processos,
            'total_encontrado' => $total,
            'pagina_atual' => $pagina,
            'paginas' => min($paginas, (int) config('consultas.providers.pdpj.pagina_maxima', 20)),
            'fichas_truncadas' => 0,
        ]]];
    }

    /** @param array<string, mixed> $raw */
    /** Quem está fora: o CNJ (sessão válida, origem com erro) ou a nossa sessão. */
    private function motivoFora(): string
    {
        return $this->transporte->sessaoValida()
            ? 'O PDPJ (CNJ) está instável agora e não respondeu. Nada foi cobrado; tente de novo em alguns minutos.'
            : 'A sessão do PDPJ não está disponível agora. Nada foi cobrado; tente de novo.';
    }

    private function resposta(string $status, ?string $mensagem, array $raw = [], ?bool $origemRespondeu = null): RespostaProvider
    {
        $http = match ($status) {
            'sucesso', 'nao_encontrado' => 200, 'fatal' => 422, default => 503
        };

        return new RespostaProvider($status, $http, $raw, $mensagem, false, 0.0, origemRespondeu: $origemRespondeu);
    }
}
