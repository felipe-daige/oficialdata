<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TencentCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PjeLegado\PonteNavegadorPje;
use App\Services\Consultas\PjeParticaoPorAutuacao;
use App\Support\Documento;
use App\Support\Egresso\Egresso;
use App\Support\Egresso\Saida;
use App\Support\Oab;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * PJe **Consulta Pública 2.x** — a API REST por trás da SPA Angular dos tribunais que migraram.
 *
 * Contrato e medições: `docs/plataforma/rpa/pje-consulta-publica-v2.md`.
 *
 * ## 🔴 Não confundir com as outras duas famílias de PJe
 *
 * | família | como busca | onde vive |
 * |---|---|---|
 * | PJe 1.x (RichFaces `fPP:`) | por CPF/CNPJ, mas **30 numa tela sem paginação** | `src/pje/consulta.js` no RPA — fora de venda desde 2026-09-11 |
 * | `pje-consulta-api` (22 TRTs) | **só por número** (`consultaterceiros` exige login) | `PjeConsultaApiProvider` |
 * | **2.x, esta** | **por CPF/CNPJ, paginando** | aqui, por HTTP puro |
 *
 * ## Por que HTTP direto, e não o container de RPA
 *
 * Porque a origem responde a `curl` — medido em 2026-09-19 no TJDFT, do egresso de produção, sem
 * navegador, sem captcha e sem proxy. Mesma natureza do `esaj`, do `cetesb` e do `siam`: origem
 * pública que fala, e que por isso custa **R$ 0,00**.
 *
 * ⚠️ Não vale para toda instalação da família: o TRF3 roda a MESMA API atrás do **Akamai Bot
 * Manager**, que mata `curl` e deixa passar o Chrome honesto. Por isso o portal é configurado um a
 * um, com a medição no `config/consultas.php` — e é só isso que separa um tribunal que entra de um
 * que precisaria do container.
 *
 * ## O contrato
 *
 * `GET {base}/v1/processos?page={0-based}&documento={sem máscara}` →
 * `{status, code, messages[], result[], pageInfo{current,last,size,count}}`.
 *
 * 🔴 **`messages[]` é o que torna esta família vendável.** Quando a busca bate no teto a origem
 * ESCREVE que truncou; a 1.x cortava em silêncio, e relação cortada calada é "nada consta" falso —
 * o pior defeito possível deste produto. Aqui o teto vira `total_encontrado` e o
 * `FonteTetoDeRelacao` transforma isso em `relacao_limitada`.
 */
class PjeConsultaPublicaProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'pje_consulta_publica';
    }

    /** O portal desta consulta (transporte, fichas e janela são por portal). @var array<string, mixed> */
    private array $portalAtual = [];

    private ?string $sessaoNavegador = null;

    private ?Saida $saida = null;

    private ?CookieJar $cookies = null;

    private float $custoCaptcha = 0.0;

    private ?float $prazo = null;

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $portal = $this->portalDe($slug);

        if ($portal === []) {
            return $this->falha('Tribunal sem portal `pje_consulta_publica` configurado.');
        }

        if (isset($portal['config_consulta'])) {
            $politica = (array) config($portal['config_consulta'], []);
            $portal += [
                'habilitado' => $politica['habilitado'] ?? false,
                'busca_documento' => $politica['busca_partes_habilitada'] ?? false,
                'custo_captcha' => $politica['custo_captcha'] ?? 0.04,
                'max_fichas' => $politica['max_fichas'] ?? 3,
                'max_buscas' => $politica['max_buscas_particao'] ?? 40,
                'buscas_paralelas' => $politica['buscas_paralelas'] ?? 8,
                'tempo_max_s' => $politica['tempo_max_s'] ?? 700,
            ];
        }

        $this->portalAtual = $portal;
        $this->sessaoNavegador = null;
        $this->custoCaptcha = 0.0;
        $this->cookies = ($portal['captcha'] ?? false) ? new CookieJar : null;
        $this->saida = isset($portal['ponto_egresso']) ? Egresso::para($portal['ponto_egresso']) : null;
        $this->prazo = isset($portal['tempo_max_s']) ? microtime(true) + $portal['tempo_max_s'] : null;

        if (! ($portal['habilitado'] ?? true)) {
            return $this->falha('A consulta pública deste portal do PJe está desabilitada.');
        }

        if ($this->saida?->recusa()) {
            return $this->retry('A saída de rede configurada para este portal do PJe está indisponível.');
        }

        if (! $this->aguardarRitmo(implode('.', array_slice(explode('/', $slug), 1, 2)))) {
            return new RespostaProvider('retry', 0, [], 'O tribunal limita o ritmo de consultas; tente de novo em instantes.', false, 0.0);
        }

        try {
            return $this->executar($portal, $params);
        } finally {
            // Uma aba por consulta (busca e fichas na mesma sessão); fecha ao terminar.
            if ($this->sessaoNavegador !== null) {
                app(PonteNavegadorPje::class)->fechar($this->sessaoNavegador);
            }
        }
    }

    /** @param  array<string, mixed>  $portal */
    private function executar(array $portal, array $params): RespostaProvider
    {
        $tamanho = $this->tamanhoDaPagina($portal);
        $url = rtrim((string) $portal['url'], '/').'/v1/processos';

        if (isset($params['nome_advogado'])) {
            return $this->porAdvogado($url, $tamanho, $params);
        }

        /*
         * 🔴 ENDEREÇAR UM PROCESSO vem antes de varrer a parte — e é o que faz esta fonte servir o
         * MONITORAMENTO, que endereça por número, não por documento.
         *
         * Sem este ramo o `TribunalRouter` escolhia a fonte para um número `8.07` (ele só olha
         * tribunal e grau) e a consulta morria em `fatal` — tribunal "coberto" que falha sempre,
         * exatamente o que a base do eproc existe para impedir.
         */
        $processo = (string) ($params['processo'] ?? '');
        $numero = $this->numeroCnj($processo);
        $tribunal = $portal['codigo_tribunal'] ?? null;
        if ($tribunal !== null && $processo !== '' && ($numero === '' || substr($numero, 16, 4) !== $tribunal)) {
            return $this->falha('Informe um número CNJ deste tribunal.');
        }
        if ($numero !== '') {
            return $this->porNumero($url, $numero, $tamanho, $params);
        }

        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));

        if ($documento === '') {
            return $this->falha('A consulta pública do PJe endereça a parte por CPF/CNPJ ou o processo pelo número, e nenhum foi informado.');
        }

        // 🔴 `page` é BASE ZERO na origem; o motor pagina a partir de 1. Sem o `-1` a primeira
        // página do cliente seria a segunda do tribunal e os 30 mais antigos sumiriam calados.
        if (isset($portal['max_paginas'])) {
            if (! ($portal['busca_documento'] ?? true)) {
                return $this->falha('A busca por documento está desabilitada neste portal do PJe.');
            }

            if (! preg_match('/^\d{11}(?:\d{3})?$/D', $documento)) {
                return $this->falha('Informe CPF ou CNPJ numérico.');
            }

            return $this->relacaoPaginada($url, $documento, $tamanho, $params);
        }

        $pagina = max(1, (int) ($params['pagina'] ?? 1));

        $primeira = $this->buscar($url, ['page' => $pagina - 1, 'size' => $tamanho, 'documento' => $documento]);

        if ($primeira instanceof RespostaProvider) {
            return $primeira;  // retry/fatal já classificado
        }

        [$relacao, $info, $paginas] = $primeira;

        $janela = null;

        /*
         * 🔴 O TETO É POR BUSCA, E O CORTE É SEMPRE NO RECENTE.
         *
         * A origem devolve no máximo `size` registros e ordena do MAIS ANTIGO para o mais novo —
         * e não aceita inversão: `sort`, `orderBy`, `ordenacao` e `direction` foram testados em
         * 2026-09-19 e todos são ignorados em silêncio. Num réu de massa (Banco do Brasil no DF)
         * isso entrega 1991–2019 e **esconde o que foi distribuído depois**, que é justamente o
         * que o advogado compra.
         *
         * Quando o teto é atingido, a busca é refeita filtrando as autuações recentes e os dois
         * conjuntos são somados. Medido no mesmo alvo: 2.000 + 2.000 = **3.892 distintos**, com
         * apenas 108 em comum — a segunda busca quase não repete a primeira.
         *
         * ⚠️ Só dispara NO TETO. Alvo normal cabe inteiro na primeira busca (Brasil Salomão: 2;
         * CEMIG: 12), e uma segunda chamada ali seria carga à toa num servidor público gratuito.
         */
        // Portal que recusa rajada (Akamai do TRF3) declara `janela_recente: false`: a relação no teto
        // fica marcada como limitada, sem as buscas extras.
        if (count($relacao) >= $tamanho && ($portal['janela_recente'] ?? true)) {
            $janela = $this->janelaRecente($url, $documento, $tamanho, $portal, $relacao, $paginas);
        }

        $processos = array_values(array_map(fn (array $p) => $this->processo($p), $relacao));
        $truncadas = $this->completarFichas($url, $relacao, $processos, $documento);

        $data = [
            // Tudo cabe numa passagem: o `size` alto substitui a paginação, que só existia para
            // contornar o default de 30 da origem.
            'pagina_atual' => 1,
            'paginas' => 1,
            'total_encontrado' => count($relacao),
            'fichas_truncadas' => $truncadas,
            'processos' => $processos,
        ];

        if ($janela !== null) {
            $data['janela_recente'] = $janela;
        }

        return new RespostaProvider(
            $relacao === [] ? 'nao_encontrado' : 'sucesso',
            200,
            ['data' => [$data]],
            null,
            // Origem pública: ninguém fatura. Mas ela FALOU — sem `origemRespondeu` o breaker leria
            // o `billable: false` como queda e tiraria a fonte da venda por alvo sem processo.
            false,
            0.0,
            $paginas,
            true,
        );
    }

    /**
     * A configuração é lida a cada pesquisa. O ticket só é reutilizado entre páginas do
     * mesmo filtro. Se a origem rejeitar uma página, a lista já recebida fica parcial.
     *
     * @return array<string, string>|RespostaProvider
     */
    private function resolverCaptcha(array $params): array|RespostaProvider
    {
        if (! ($this->portalAtual['captcha'] ?? false)) {
            return [];
        }

        if ((int) ($params['max_buscas'] ?? 1) < 1) {
            return $this->falha('O orçamento desta consulta não cobre a verificação de segurança do PJe.');
        }

        $configuracao = $this->configuracaoCaptcha();
        if ($configuracao instanceof RespostaProvider) {
            return $configuracao;
        }
        [$chave, $frontend] = $configuracao;

        // O 2º grau consulta pelo ISP e aceita o ticket do solver obtido sem proxy.
        $solucao = app(TencentCaptcha::class)->resolver($chave, $frontend);
        if ($solucao === null) {
            return $this->retry('O captcha da consulta pública do PJe não foi resolvido.');
        }

        return $this->queryCaptcha($solucao);
    }

    private function configuracaoCaptcha(): array|RespostaProvider
    {
        $base = rtrim((string) $this->portalAtual['url'], '/');
        $frontend = (string) ($this->portalAtual['frontend'] ?? '');
        $configuracao = $this->json($base.'/v1/captcha/configuracao');
        $chave = $configuracao['chave'] ?? null;
        $provedor = $configuracao['provedor'] ?? null;

        if (! is_string($chave) || trim($chave) === '' || $frontend === '') {
            return $this->retry('A consulta pública do PJe não informou uma configuração de captcha válida.');
        }

        if ($provedor !== 'TENCENT') {
            return $this->retry('A consulta pública do PJe usa um provedor de captcha ainda sem suporte.');
        }

        return [$chave, $frontend];
    }

    private function queryCaptcha(array $solucao): array
    {
        $this->custoCaptcha += (float) ($this->portalAtual['custo_captcha'] ?? 0);

        return ['tencentTicket' => $solucao['ticket'], 'tencentRandstr' => $solucao['randstr']];
    }

    /** Exclusivo da carteira BA. O nome da Militância localiza candidatos, nunca prova o vínculo. */
    private function porAdvogado(string $url, int $tamanho, array $params): RespostaProvider
    {
        $nome = trim((string) $params['nome_advogado']);
        $oab = Oab::de($params['oab'] ?? null);
        if (($this->portalAtual['codigo_tribunal'] ?? null) !== '8.05' || ($params['carteira_oab'] ?? false) !== true
            || $oab === null || ! preg_match('/^\S+\s+\S+/u', $nome)
            || ! empty($params['processo']) || ! empty($params['documento'])) {
            return $this->falha('A carteira do TJBA exige a OAB sem complemento e o nome completo da Militância.');
        }

        $orcamento = min((int) $this->portalAtual['max_buscas'], (int) ($params['max_buscas'] ?? 1));
        $tempo = min((int) $this->portalAtual['tempo_max_s'], (int) ($params['tempo_max_s'] ?? PHP_INT_MAX));
        if ($orcamento < 1 || $tempo < 1 || (int) config('consultas.providers.tjba_pje.max_conferencias_ficha', 300) < 1) {
            return $this->falha('A carteira não tem orçamento para pesquisar e conferir as fichas do TJBA.');
        }
        $this->prazo = min($this->prazo, microtime(true) + $tempo);

        // O formulário admite 12 meses por nome. A Militância cobre o histórico desde 1900.
        $hoje = now('America/Sao_Paulo');
        $janela = ['de' => $hoje->copy()->subYearNoOverflow()->toDateString(), 'ate' => $hoje->toDateString(), 'filtrar' => true];

        return $this->relacaoParticionada($url, ['size' => $tamanho, 'nomeAdvogado' => $nome],
            $this->portalAtual['max_paginas'], [$janela], $orcamento, $params, $oab);
    }

    private function relacaoPaginada(string $url, string $documento, int $tamanho, array $params): RespostaProvider
    {
        $complemento = array_key_exists('periodos', $params);
        $hoje = now('America/Sao_Paulo')->toDateString();
        $periodos = $complemento ? (array) $params['periodos'] : [
            ['de' => $params['autuacao_desde'] ?? null, 'ate' => isset($params['autuacao_desde']) ? $hoje : null],
        ];
        if ($periodos === [] || count($periodos) > 50) {
            return $this->falha('Períodos de autuação inválidos.');
        }
        foreach ($periodos as $periodo) {
            if (! $complemento && ($periodo['de'] ?? null) === null) {
                continue;
            }
            $de = $periodo['de'] ?? null;
            $ate = $periodo['ate'] ?? null;
            if (! is_string($de) || ! is_string($ate)
                || ! $this->dataDeAutuacaoValida($de) || ! $this->dataDeAutuacaoValida($ate) || $de > $ate) {
                return $this->falha('Período de autuação inválido.');
            }
        }

        $limitePaginas = max(1, min((int) $this->portalAtual['max_paginas'], (int) ($params['max_paginas'] ?? PHP_INT_MAX)));
        $orcamento = min((int) ($this->portalAtual['max_buscas'] ?? 1), (int) ($params['max_buscas'] ?? PHP_INT_MAX));
        if ($orcamento < 1) {
            return $this->falha('O orçamento desta consulta não cobre a verificação de segurança do PJe.');
        }

        $inicio = max(1, (int) ($params['pagina'] ?? 1));
        if (($this->portalAtual['particionar_por_autuacao'] ?? false) && $inicio === 1 && ! isset($params['max_paginas'])) {
            $janelas = array_map(fn (array $p) => [
                'de' => $p['de'] ?? '1900-01-01',
                'ate' => $p['ate'] ?? $hoje,
                'filtrar' => $p['de'] !== null,
            ], array_values($periodos));

            return $this->relacaoParticionada($url, ['size' => $tamanho, 'documento' => $documento], $limitePaginas, $janelas, $orcamento, $params);
        }

        $relacao = $evidencias = $pendentes = [];
        $respondidos = $total = 0;
        $incompleta = false;
        $erro = null;

        foreach (array_values($periodos) as $i => $periodo) {
            $de = $periodo['de'];
            $ate = $periodo['ate'];
            if ($i >= $orcamento || $erro !== null || ($i > 0 && $this->prazo !== null
                && $this->prazo - microtime(true) <= (int) config('services.twocaptcha.espera_maxima_segundos', 180) + 60)) {
                $pendentes[] = ['de' => $de, 'ate' => $ate, 'motivo' => 'nao_pesquisado'];

                continue;
            }

            $query = ['size' => $tamanho, 'documento' => $documento];
            if ($de !== null) {
                $query += ['dataAutuacaoInicio' => $de, 'dataAutuacaoFim' => $ate];
            }
            $busca = $this->paginasDaBusca($url, $query, $inicio, $limitePaginas, $params);
            if ($busca instanceof RespostaProvider) {
                $erro = $busca;
                $pendentes[] = ['de' => $de, 'ate' => $ate, 'motivo' => 'falhou'];

                continue;
            }

            [$linhas, $paginas, $declarados, $faltam, $corteOrigem] = $busca;
            $respondidos++;
            $relacao = $this->somar($relacao, $linhas);
            $evidencias = array_merge($evidencias, $paginas);
            $total = max($total, $faltam ? $declarados : count($linhas));
            $incompleta = $incompleta || $faltam;

            if ($faltam && $complemento) {
                $pendentes[] = ['de' => $de, 'ate' => $ate, 'declarados' => $declarados,
                    'entregues' => count($linhas), 'limitada' => $corteOrigem, 'motivo' => 'contado'];
            }
        }

        if ($relacao === [] && ($respondidos === 0 || $incompleta || $pendentes !== [])) {
            return $erro ?? $this->retry(
                'A consulta pública do PJe não confirmou uma relação completa.',
                $respondidos > 0 ? 200 : 0,
                $evidencias,
            );
        }

        return $this->respostaDaRelacao($url, $documento, $relacao, $evidencias, $params, [
            'total_encontrado' => max($total, count($relacao)),
            'relacao_paginada_incompleta' => $incompleta,
            'relacao_truncada' => $pendentes !== [],
            'periodos_pendentes' => $pendentes,
        ]);
    }

    private function dataDeAutuacaoValida(string $data): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $data, $partes) === 1
            && checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1]);
    }

    private function relacaoParticionada(string $url, array $filtro, int $limitePaginas, array $janelas, int $orcamento, array $params, ?Oab $oab = null): RespostaProvider
    {
        $particao = (new PjeParticaoPorAutuacao)->executar(
            $janelas,
            $orcamento,
            max(1, (int) ($this->portalAtual['buscas_paralelas'] ?? 8)),
            $this->prazo,
            fn (array $lote) => $this->buscarLoteDeAutuacoes($url, $filtro, $limitePaginas, $lote),
        );
        $linhas = $particao['linhas'];
        $pendentes = $particao['periodos_pendentes'];
        $raiz = $particao['relacao_raiz'];
        $data = [
            'total_encontrado' => $pendentes === [] ? count($linhas) : max(count($linhas), $raiz['declarados'] ?? 0),
            'relacao_truncada' => $pendentes !== [],
            'periodos_pendentes' => $pendentes,
            'relacao_raiz' => $raiz,
            'faixas_pesquisadas' => $particao['faixas_pesquisadas'],
        ];

        if ($linhas === [] && $pendentes !== []) {
            $erro = $particao['erro'];

            return new RespostaProvider('retry', $erro?->httpCode ?? ($particao['respondidos'] ? 200 : 0),
                ['data' => [$data]], $erro?->mensagem ?? 'A consulta pública do PJe não confirmou uma relação completa.',
                false, $this->custoCaptcha, $oab === null ? $particao['evidencias'] : []);
        }

        if ($oab !== null) {
            return $this->conferirOabNaFicha($url, $linhas, $oab, $data);
        }

        return $this->respostaDaRelacao($url, $filtro['documento'], $linhas, $particao['evidencias'], $params, $data);
    }

    /** Não devolver candidatos, nomes ou identificadores efêmeros à carteira. */
    private function conferirOabNaFicha(string $url, array $linhas, Oab $oab, array $data): RespostaProvider
    {
        $limite = (int) config('consultas.providers.tjba_pje.max_conferencias_ficha', 300);
        $processos = [];
        $descartados = $pendentes = 0;
        foreach ($linhas as $i => $linha) {
            $cnj = $linha['numeroProcesso'];
            $id = $linha['idProcesso'] ?? null;
            if (! preg_match('/^(?:\d{13}805\d{4}|\d{7}-\d{2}\.\d{4}\.8\.05\.\d{4})(?:R[1-3])?$/D', $cnj)
                || (! is_string($id) && ! is_int($id)) || trim((string) $id) === ''
                || $i >= $limite || microtime(true) >= $this->prazo) {
                $pendentes++;

                continue;
            }
            $confere = $this->oabNosPolos($url.'/'.rawurlencode((string) $id), $oab);
            if ($confere === null) {
                $pendentes++;
            } elseif (! $confere) {
                $descartados++;
            } else {
                // Os recursos R1 a R3 usam o mesmo CNJ base que a Militância.
                $numero = $this->numeroCnj(preg_replace('/R[1-3]$/D', '', $cnj));
                $processos[$numero] = ['processo' => $numero, 'oab_na_ficha' => true, 'identidade_confirmada' => true];
            }
        }

        $data['processos'] = array_values($processos);
        $data['total_encontrado'] = count($processos);
        $data['homonimos_descartados'] = $descartados;
        $data['fichas_truncadas'] = $pendentes;
        $data['relacao_truncada'] = $data['relacao_truncada'] || $pendentes > 0;
        $status = $processos !== [] ? 'sucesso' : ($data['relacao_truncada'] ? 'retry' : 'nao_encontrado');

        return new RespostaProvider($status, 200, ['data' => [$data]],
            $status === 'retry' ? 'O PJe não confirmou a relação da OAB.' : null, false, $this->custoCaptcha, [], true);
    }

    /** A ficha não exige novo captcha. Sem os dois polos legíveis só uma confirmação é conclusiva. */
    private function oabNosPolos(string $base, Oab $oab): ?bool
    {
        // Compare a matrícula inteira. BA25 não casa com BA25.510, nem BA25510 com BA25510 A.
        $padrao = '/\bOAB\s*([A-Z]{2}\s*[\d.]+(?:[\s\/-]*[A-Z]\b)?)(?=\s*(?:[-(,;]|$))/iu';
        $integra = true;
        $leuInscricao = false;
        foreach (['poloAtivo', 'poloPassivo'] as $polo) {
            $partes = $this->json($base.'/'.$polo.'?page=0&size='.$this->tamanhoDaFicha(), exigirListaCompleta: true);
            if ($partes === null) {
                $integra = false;

                continue;
            }
            foreach ($partes as $parte) {
                if (! is_array($parte) || ! is_string($parte['tipo'] ?? null)) {
                    $integra = false;

                    continue;
                }
                if (! preg_match('/ADVOGAD|PROCURADOR|DEFENSOR/i', $parte['tipo'])) {
                    continue;
                }
                if (! is_string($parte['participante'] ?? null) || ! preg_match($padrao, $parte['participante'], $m)
                    || ($inscricao = Oab::completa($m[1])) === null) {
                    $integra = false;

                    continue;
                }
                $leuInscricao = true;
                if ($inscricao->paraDjen() === $oab->paraDjen()) {
                    return true;
                }
            }
        }

        return $integra && $leuInscricao ? false : null;
    }

    private function buscarLoteDeAutuacoes(string $url, array $filtro, int $limitePaginas, array $lote): array
    {
        $configuracao = $this->configuracaoCaptcha();
        if ($configuracao instanceof RespostaProvider) {
            return array_fill(0, count($lote), $configuracao);
        }

        // A configuração também levou tempo. Não encomende outro lote perto do fim da carteira.
        if (isset($filtro['nomeAdvogado']) && $this->prazo - microtime(true) <= max(30, (int) config('services.twocaptcha.intervalo_segundos', 5))) {
            return array_fill(0, count($lote), null);
        }

        [$chave, $frontend] = $configuracao;
        $solucoes = app(TencentCaptcha::class)->resolverVarios($chave, $frontend, count($lote), prazo: $this->prazo);
        $respostas = [];
        foreach ($lote as $i => $faixa) {
            $solucao = $solucoes[$i] ?? null;
            $desafio = $solucao === null ? null : $this->queryCaptcha($solucao);
            if ($this->prazo !== null && microtime(true) >= $this->prazo) {
                $respostas[] = null;

                continue;
            }
            if ($desafio === null) {
                $respostas[] = $this->retry('O captcha da consulta pública do PJe não foi resolvido.');

                continue;
            }
            $query = $faixa['filtrar'] ? $filtro + ['dataAutuacaoInicio' => $faixa['de'], 'dataAutuacaoFim' => $faixa['ate']] : $filtro;
            $busca = $this->paginasDaBusca($url, $query, 1, $limitePaginas, [], $desafio);
            $respostas[] = $busca instanceof RespostaProvider ? $busca
                : array_combine(['linhas', 'evidencias', 'declarados', 'incompleta', 'cortada'], $busca);
        }

        return $respostas;
    }

    private function respostaDaRelacao(string $url, string $documento, array $relacao, array $evidencias, array $params, array $data): RespostaProvider
    {
        $processos = array_map(fn (array $p) => $this->processo($p), $relacao);
        $truncadas = $this->completarFichas($url, $relacao, $processos, $documento, ($params['somente_relacao'] ?? false) ? 0 : null);

        return new RespostaProvider(
            $relacao === [] ? 'nao_encontrado' : 'sucesso',
            200,
            ['data' => [$data + [
                'processos' => $processos,
                'pagina_atual' => 1,
                'paginas' => 1,
                'fichas_truncadas' => $truncadas,
            ]]],
            null,
            false,
            $this->custoCaptcha,
            $evidencias,
            true,
        );
    }

    private function paginasDaBusca(string $url, array $query, int $inicio, int $limite, array $params, ?array $desafio = null): array|RespostaProvider
    {
        $desafio ??= $this->resolverCaptcha($params);
        if ($desafio instanceof RespostaProvider) {
            return $desafio;
        }

        $relacao = $evidencias = [];
        $total = 0;
        $ultima = 0;
        $corteOrigem = false;
        $linhasRecebidas = 0;
        for ($pagina = $inicio; $pagina < $inicio + $limite; $pagina++) {
            $busca = $this->buscar($url, $query + ['page' => $pagina - 1], $desafio);
            if ($busca instanceof RespostaProvider) {
                if ($evidencias === []) {
                    return $busca;
                }

                break;
            }
            [$linhas, $info, $paginas, $mensagens] = $busca;
            if ($pagina > $inicio && ($info['last'] !== $ultima || $info['count'] !== $total)) {
                break;
            }

            $novos = $this->somar($relacao, $linhas);
            if ($pagina > $inicio && $novos === $relacao) {
                break; // a origem repetiu a página
            }
            $relacao = $novos;
            $linhasRecebidas += count($linhas);
            $evidencias = array_merge($evidencias, $paginas);
            $ultima = $info['last'];
            $total = $info['count'];
            foreach ($mensagens as $mensagem) {
                $corteOrigem = $corteOrigem || (is_string($mensagem)
                    && preg_match('/refine|somente os|apenas os|limitad|truncad/iu', $mensagem) === 1);
            }
            if ($pagina >= $ultima) {
                break;
            }
        }

        // O portal pode cortar a relação sem dizer: parar exatamente no corte medido é parcial.
        $corte = (int) ($this->portalAtual['corte_relacao'] ?? 0);
        $corteOrigem = $corteOrigem || ($corte > 0 && $linhasRecebidas === $corte);

        $incompleta = $corteOrigem || $total > $linhasRecebidas || ($ultima > 0 && $inicio + count($evidencias) - 1 < $ultima);

        return [$relacao, $evidencias, $total, $incompleta, $corteOrigem];
    }

    /**
     * Abre a FICHA dos primeiros processos e enriquece a linha com o que a relação não traz.
     *
     * 🔴 **Sem isto a fonte não serve o monitoramento.** A relação carrega 6 campos e a ÚLTIMA
     * movimentação; o processo gravado sai com `foro`, `vara`, `distribuicao_em` e `valor_acao`
     * nulos e **1 movimentação**. Medido em produção em 2026-09-19, nos processos 11264/11265:
     * a tela do processo ficava vazia, enquanto um processo do eproc na mesma tela trazia 59
     * movimentações, foro, vara e valor.
     *
     * A ficha são 3 chamadas por processo (`dados`, `movimentacoes`, `poloAtivo`+`poloPassivo`),
     * todas R$ 0,00. Teto de 25, o MESMO do e-SAJ e do eproc, e pelo mesmo motivo: uma parte grande
     * devolve milhares de processos, e abrir ficha de todos viraria dezenas de milhares de
     * navegações num servidor público gratuito — é assim que se perde a porta.
     *
     * @param  list<array<string, mixed>>  $relacao  cru da origem (é onde vive o `idProcesso`)
     * @param  list<array<string, mixed>>  $processos  já mapeado, enriquecido POR REFERÊNCIA
     * @return int quantas ficaram sem abrir
     */
    private function completarFichas(string $url, array $relacao, array &$processos, string $documentoAlvo = '', ?int $limite = null): int
    {
        $teto = $limite ?? max(0, (int) ($this->portalAtual['max_fichas'] ?? config('consultas.providers.pje_consulta_publica.max_fichas', 25)));
        $abertas = 0;

        foreach ($relacao as $i => $bruto) {
            if ($abertas >= $teto || ! isset($processos[$i])) {
                break;
            }

            $id = (string) ($bruto['idProcesso'] ?? '');

            if ($id === '') {
                continue;
            }

            $ficha = $this->ficha($url, $id, $documentoAlvo);

            if ($ficha !== []) {
                $processos[$i] = $ficha + $processos[$i];
            }

            $abertas++;
        }

        if ($this->portalAtual['ficha_por_numero_obrigatoria'] ?? false) {
            return count(array_filter($processos, fn (array $p) => $p['movimentacoes_nao_servidas'] ?? true));
        }

        return max(0, count($relacao) - $abertas);
    }

    /**
     * A ficha de UM processo, no vocabulário que `EsajProcessosFonteBase::linha()` lê.
     *
     * ⚠️ O `idProcesso` é **efêmero** — muda entre chamadas para o mesmo processo —, então a ficha
     * só se abre na MESMA passagem que trouxe a relação. Guardar o id para completar depois
     * devolveria `404`; quem precisa completar mais tarde refaz a busca pelo número.
     *
     * @return array<string, mixed>
     */
    private function ficha(string $url, string $id, string $documentoAlvo = ''): array
    {
        $base = $url.'/'.rawurlencode($id);
        $dados = $this->json($base.'/dados');

        $saida = [];

        if (is_array($dados)) {
            // `jurisdicao` é o FORO (o fórum e a cidade) e `orgaoJulgador` é a VARA — os dois campos
            // que a relação não traz e que respondem "onde isso corre?".
            $saida = array_filter([
                'foro' => trim((string) ($dados['jurisdicao'] ?? '')),
                'vara' => trim((string) ($dados['orgaoJulgador'] ?? '')),
                'distribuicao' => $this->dataBr((string) ($dados['dataDistribuicao'] ?? '')),
                // O assunto da ficha é o COMPLETO, com a árvore e os códigos do CNJ; o da relação é
                // só a folha. Quem tem mais informação vence.
                'assunto' => trim((string) ($dados['assunto'] ?? '')),
                'colegiado' => trim((string) ($dados['orgaoJulgadorColegiado'] ?? '')),
            ], fn (string $v) => $v !== '');
        }

        // 🔴 `size` ALTO, e não o default. A origem pagina de 15 em 15: sem isto o processo medido
        // gravava 15 movimentações de **132** — 11% da trilha, com cara de trilha inteira. É o
        // mesmo erro do `size` da relação, repetido dentro da ficha.
        $movimentos = $this->json($base.'/movimentacoes?page=0&size='.$this->tamanhoDaFicha());
        $trilha = is_array($movimentos) ? $this->movimentacoesDaFicha($movimentos) : [];

        if ($this->portalAtual['ficha_por_numero_obrigatoria'] ?? false) {
            $saida['movimentacoes_nao_servidas'] = ! is_array($dados) || $dados === []
                || ! is_array($movimentos) || ! array_is_list($movimentos) || count($trilha) !== count($movimentos);
        }

        // 🔴 Só SUBSTITUI quando há trilha lida. Ficha ilegível (contrato mudou, página de
        // manutenção, item sem data) devolveria lista vazia e apagaria a última movimentação que a
        // RELAÇÃO já tinha trazido — o processo passaria a exibir "0 movimentações", que é uma
        // afirmação sobre trilha que a origem serviu. Menos dado nunca vence mais dado.
        if ($trilha !== []) {
            $saida['ultimas_movimentacoes'] = $trilha;

            // O juiz não tem campo próprio nesta origem, mas o movimento PADRONIZADO do CNJ o
            // nomeia — ver `juizDaTrilha()`.
            if (($juiz = $this->juizDaTrilha($trilha)) !== '') {
                $saida['juiz'] = $juiz;
            }
        }

        // Idem: o default das partes é 10, e um processo com mais de 10 partes truncaria em
        // silêncio — o medido tem 8 no polo passivo, então o corte estava a duas partes de
        // distância e ninguém veria.
        $tamanho = $this->tamanhoDaFicha();
        $ativo = $this->json($base.'/poloAtivo?page=0&size='.$tamanho);
        $passivo = $this->json($base.'/poloPassivo?page=0&size='.$tamanho);

        // 🔴 Aqui a ficha resolve o que a relação não permitia: ela traz o DOCUMENTO de cada parte,
        // então dá para dizer em que polo o alvo está sem casar nome por semelhança — que seria
        // chute com cara de dado.
        if (($polo = $this->poloDoAlvo($ativo, $passivo, $documentoAlvo)) !== '') {
            $saida['parte_consultada'] = $polo;
        }

        // TODAS as partes de cada polo, não só a primeira. A relação traz o nome principal e um
        // contador ("e outros (7)"); aqui os 7 têm nome, papel e documento.
        foreach (['polo ativo' => $ativo, 'polo passivo' => $passivo] as $rotulo => $polo) {
            if (($nomes = $this->partesDoPolo($polo)) !== '') {
                $saida[$rotulo] = $nomes;
            }

            if (($advogados = $this->advogadosDoPolo($polo)) !== '') {
                $saida[$rotulo === 'polo ativo' ? 'advogados_ativo' : 'advogados_passivo'] = $advogados;
            }
        }

        // As peças públicas do processo: data, tipo e nome, na ordem em que a origem serve (mais
        // recente primeiro). O `idDocumento` NÃO é guardado — é efêmero como o `idProcesso`, e um
        // ponteiro que expira em jsonb é pior que ausência.
        $documentos = $this->json($base.'/documentos?page=0&size='.$tamanho);

        if (is_array($documentos) && $documentos !== []) {
            $descricoes = [];

            foreach ($documentos as $d) {
                $texto = is_array($d) ? trim((string) ($d['descricao'] ?? '')) : '';

                if ($texto !== '') {
                    $descricoes[] = $texto;
                }
            }

            if ($descricoes !== []) {
                $saida['documentos'] = $descricoes;
            }
        }

        return $saida;
    }

    /**
     * Os nomes das partes PRINCIPAIS de um polo, em uma string.
     *
     * ⚠️ Só `principal: true` — advogado e procurador também vêm nesta lista e vão para campo
     * próprio. Misturá-los faria "Polo passivo: FULANO; DR. SICRANO", como se o advogado fosse réu.
     *
     * @param  mixed  $polo
     */
    private function partesDoPolo($polo): string
    {
        $nomes = [];

        foreach (is_array($polo) ? $polo : [] as $parte) {
            if (! is_array($parte) || ($parte['principal'] ?? false) !== true) {
                continue;
            }

            $nome = trim((string) ($parte['nome'] ?? ''));

            if ($nome === '') {
                continue;
            }

            $tipo = trim((string) ($parte['tipo'] ?? ''));
            $nomes[] = $tipo === '' ? $nome : $nome.' ('.$tipo.')';
        }

        // `; ` e não ` · `: o `_registro-estruturado.blade.php` quebra a linha do card em ` · `
        // para montar a grade rótulo/valor, e um ` · ` aqui viraria campo sem rótulo.
        return implode('; ', array_unique($nomes));
    }

    /**
     * Os advogados de um polo, com a OAB que a origem publica.
     *
     * @param  mixed  $polo
     */
    private function advogadosDoPolo($polo): string
    {
        $nomes = [];

        foreach (is_array($polo) ? $polo : [] as $parte) {
            if (! is_array($parte) || ! preg_match('/ADVOGAD|PROCURADOR|DEFENSOR/i', (string) ($parte['tipo'] ?? ''))) {
                continue;
            }

            $nome = trim((string) ($parte['nome'] ?? ''));

            if ($nome === '') {
                continue;
            }

            // A OAB vem só dentro da string `participante`: "NOME - OAB SP320144 - CPF: ...".
            $oab = preg_match('/OAB\s*([A-Z]{2}\s*\d+)/i', (string) ($parte['participante'] ?? ''), $m)
                ? ' (OAB '.preg_replace('/\s+/', '', $m[1]).')'
                : '';

            $nomes[] = $nome.$oab;
        }

        return implode('; ', array_unique($nomes));
    }

    /**
     * Teto por coleção DENTRO da ficha — movimentações, partes e documentos.
     *
     * 🔴 Alto de propósito: a origem pagina de 15 em 15 (partes, de 10 em 10) e pedir o default
     * entrega uma fatia com cara de total. Medido em 2026-09-19: um processo tem **132**
     * movimentações e **73** documentos, e a ficha trazia 15 de cada.
     *
     * ⚠️ Pedir alto NÃO multiplica requisição — ao contrário, evita 9 idas para montar a trilha.
     */
    private function tamanhoDaFicha(): int
    {
        return max(1, (int) config('consultas.providers.pje_consulta_publica.tamanho_ficha', 500));
    }

    /**
     * O juiz, lido do movimento PADRONIZADO que o nomeia.
     *
     * 🔴 A ficha desta origem não tem campo de juiz nem de relator — mas a tabela de movimentos do
     * CNJ tem os "Conclusos para … Juiz(a) NOME" (1º grau) e "Conclusos para Relator(a) -
     * Magistrado(a) NOME" (2º grau), que são texto GERADO pelo sistema, não redação de servidor. É
     * por isso que extrair daqui não é heurística sobre texto livre: o formato é do CNJ.
     *
     * ⚠️ A base do e-SAJ publica isto como `juiz` no 1º grau e como `relator` no 2º — ver
     * `EsajProcessosFonteBase::linha()`. Aqui só se preenche `juiz`; quem traduz é ela.
     *
     * ⚠️ Vence o mais RECENTE, porque o juiz muda ao longo do processo (substituição, promoção,
     * redistribuição). Medido em 2026-09-19: 13 de 167 movimentações nomeiam o juiz, sempre o
     * mesmo nome no mesmo processo.
     *
     * ⚠️ Nada consta ⇒ campo AUSENTE, nunca um chute. A trilha vem do mais recente para o mais
     * antigo, então o primeiro casamento já é o vigente.
     *
     * @param  list<array<string, string>>  $trilha
     */
    private function juizDaTrilha(array $trilha): string
    {
        foreach ($trilha as $m) {
            $texto = (string) ($m['movimento'] ?? '');

            /*
             * Três grafias do MESMO movimento padronizado, e as três foram medidas:
             *   1º grau → "Conclusos para decisão para Juiz(a) LIVIA LOURENCO GONCALVES."
             *   2º grau → "Conclusos para Relator(a) - Magistrado(a) ROMULO DE ARAUJO MENDES"
             *
             * ⚠️ O `.*` inicial é GULOSO de propósito, e não é enfeite: no 2º grau os dois rótulos
             * aparecem na mesma frase ("Relator(a) - Magistrado(a) NOME"), e a alternância sozinha
             * casaria o mais à ESQUERDA — devolvendo o literal "- Magistrado(a) ROMULO…" como se
             * fosse o nome. Guloso, o motor recua até o ÚLTIMO rótulo, que é o vizinho do nome.
             */
            if (! preg_match('/.*(?:Magistrado\(a\)|Ju[íi]z\(a\)|Relator\(a\))\s*-?\s*([^.;]{3,70})/iu', $texto, $achado)) {
                continue;
            }

            $nome = trim($achado[1]);

            // Um nome não tem dígito nem vírgula: "Juiz(a) de Direito, nos termos do art. 93" é
            // continuação de frase, não identificação de pessoa. E sobra do rótulo vizinho
            // ("- Magistrado(a) …") também não é nome.
            if ($nome === '' || preg_match('/[\d,]/', $nome) || preg_match('/^-|Magistrado|Relator/i', $nome)) {
                continue;
            }

            /*
             * 🔴 ÓRGÃO não é relator, e a origem usa o mesmo rótulo para os dois.
             *
             * Medido no `0743720-33.2025.8.07.0000`: o movimento mais RECENTE é "Conclusos para
             * admissibilidade recursal - Magistrado(a) **Presidência do Tribunal**" (no REsp quem
             * faz o juízo de admissibilidade é a Presidência), enquanto o relator do feito é o
             * desembargador nomeado nas conclusões para julgamento. Sem este guard o card exibia
             * "Relator: Presidência do Tribunal" — que é o estágio atual, não quem relata.
             *
             * Pular o órgão faz a busca seguir para o movimento seguinte e achar a pessoa.
             */
            if (preg_match('/Presid[êe]ncia|Tribunal|C[âa]mara|Turma|Vara|Gabinete|Secretaria|[ÓO]rg[ãa]o|Ju[íi]zo/iu', $nome)) {
                continue;
            }

            return $nome;
        }

        return '';
    }

    /**
     * `Exequente: BRASIL SALOMAO E MATTHES ADVOCACIA` — o alvo e o papel dele, lidos do DOCUMENTO.
     *
     * @param  mixed  $ativo
     * @param  mixed  $passivo
     */
    private function poloDoAlvo($ativo, $passivo, string $documentoAlvo): string
    {
        $alvo = preg_replace('/\D/', '', $documentoAlvo) ?? '';

        if ($alvo === '') {
            return '';
        }

        foreach ([$ativo, $passivo] as $polo) {
            foreach (is_array($polo) ? $polo : [] as $parte) {
                if (! is_array($parte)) {
                    continue;
                }

                // O documento vem DENTRO da string `participante`: "NOME - CNPJ: 44.230.464/0001-60 (EXEQUENTE)".
                $texto = (string) ($parte['participante'] ?? '');
                $digitos = preg_replace('/\D/', '', $texto) ?? '';

                if ($digitos === '' || ! str_contains($digitos, $alvo)) {
                    continue;
                }

                $nome = trim((string) ($parte['nome'] ?? ''));
                $tipo = trim((string) ($parte['tipo'] ?? ''));

                if ($nome === '') {
                    continue;
                }

                return $tipo === ''
                    ? $nome
                    : mb_strtoupper(mb_substr($tipo, 0, 1)).mb_strtolower(mb_substr($tipo, 1)).': '.$nome;
            }
        }

        return '';
    }

    /**
     * A trilha da ficha: `{movimento, data}`, com o teor quando a origem nomeia o documento.
     *
     * @param  list<mixed>  $movimentos
     * @return list<array<string, string>>
     */
    private function movimentacoesDaFicha(array $movimentos): array
    {
        $saida = [];

        foreach ($movimentos as $m) {
            if (! is_array($m)) {
                continue;
            }

            $texto = trim((string) ($m['movimento'] ?? ''));
            $data = $this->dataBr((string) ($m['dataAtualizacao'] ?? ''));

            if ($texto === '' || $data === '') {
                continue;
            }

            $saida[] = array_filter([
                'movimento' => $texto,
                'data' => $data,
                // `teor` viaja AO LADO do texto, nunca dentro: o hash de deduplicação é
                // `data|texto`, e concatenar faria o mesmo ato nascer com identidade diferente.
                'teor' => trim((string) ($m['documento'] ?? '')) ?: null,
            ], fn ($v) => $v !== null);
        }

        return $saida;
    }

    /**
     * `2024-05-23T18:28:10.948` ou `06/01/2026 19:27:42` → `23/05/2024`.
     *
     * A origem usa os DOIS formatos na mesma ficha (ISO em `/dados`, BR em `/movimentacoes`), e o
     * `DataBr::parse` do consumidor lê `d/m/Y`. Normalizar aqui evita que um `Carbon::parse` leia
     * `06/01/2026` como 1º de junho — o bug de [[project-databr-parse-icone-painel]].
     */
    private function dataBr(string $bruta): string
    {
        $bruta = trim($bruta);

        if ($bruta === '') {
            return '';
        }

        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})/', $bruta, $m)) {
            return $m[1].'/'.$m[2].'/'.$m[3];
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $bruta, $m)) {
            return $m[3].'/'.$m[2].'/'.$m[1];
        }

        return '';
    }

    /**
     * GET que devolve só o `result`, ou `null`. Ficha que falha não derruba a relação.
     *
     * @return mixed
     */
    private function json(string $url, bool $exigirListaCompleta = false)
    {
        try {
            $resposta = $this->obter($url);
        } catch (\Throwable) {
            return null;
        }

        if (! $resposta->successful()) {
            return null;
        }

        $corpo = $resposta->json();

        $resultado = is_array($corpo) ? ($corpo['result'] ?? null) : null;
        if ($exigirListaCompleta && (! is_array($resultado) || ! array_is_list($resultado)
            || ($corpo['status'] ?? 'ok') !== 'ok' || ($corpo['pageInfo']['last'] ?? 1) > 1
            || ($corpo['pageInfo']['count'] ?? count($resultado)) !== count($resultado))) {
            return null;
        }

        return $resultado;
    }

    /**
     * UM processo, endereçado pelo número CNJ. É o caminho do monitoramento.
     */
    private function porNumero(string $url, string $numero, int $tamanho, array $params): RespostaProvider
    {
        $query = ['page' => 0, 'size' => $tamanho, 'numeroProcesso' => $numero];
        $desafio = $this->resolverCaptcha($params);
        if ($desafio instanceof RespostaProvider) {
            return $desafio;
        }
        $busca = $this->buscar($url, $query, $desafio);

        if ($busca instanceof RespostaProvider) {
            return $busca;
        }

        [$relacao, , $paginas] = $busca;

        $obrigatoria = $this->portalAtual['ficha_por_numero_obrigatoria'] ?? false;
        if ($obrigatoria && $relacao !== [] && (count($relacao) !== 1 || $busca[1]['count'] !== 1
            || $this->numeroCnj($relacao[0]['numeroProcesso']) !== $numero)) {
            return $this->retry('A consulta pública do PJe não confirmou o número consultado.', 200, $paginas);
        }

        $processos = array_values(array_map(fn (array $p) => $this->processo($p), $relacao));

        // 🔴 A ficha importa MAIS aqui do que na busca por parte: este é o caminho do
        // monitoramento, e processo monitorado sem trilha de movimentação não monitora nada.
        $truncadas = $this->completarFichas($url, $relacao, $processos, limite: $obrigatoria ? 1 : null);
        if ($obrigatoria && $truncadas > 0) {
            return $this->retry('A consulta pública do PJe não serviu a ficha e as movimentações do processo.', 200, $paginas);
        }

        return new RespostaProvider(
            $relacao === [] ? 'nao_encontrado' : 'sucesso',
            200,
            ['data' => [[
                'pagina_atual' => 1,
                'paginas' => 1,
                'total_encontrado' => count($relacao),
                'processos' => $processos,
            ]]],
            null,
            false,
            $this->custoCaptcha,
            $paginas,
            true,
        );
    }

    /**
     * Devolve o número CNJ **com máscara**, que é a única forma que a origem aceita.
     *
     * 🔴 Medido em 2026-09-19: `numeroProcesso=0712075-03.2024.8.07.0007` devolve o processo;
     * `numeroProcesso=07120750320248070007`, os mesmos 20 dígitos sem pontuação, devolve **zero**.
     * E o `params()` da base entrega justamente a versão sem máscara (`preg_replace('/\D/', '')`),
     * então remontar aqui não é preciosismo: sem isto a busca por número devolve vazio em silêncio,
     * que num monitoramento vira "o processo sumiu do tribunal".
     *
     * Formato: `NNNNNNN-DD.AAAA.J.TR.OOOO` — 20 dígitos. O que não tiver 20 não é CNJ e volta vazio,
     * em vez de virar uma máscara inventada.
     */
    private function numeroCnj(string $bruto): string
    {
        $digitos = preg_replace('/\D/', '', $bruto) ?? '';

        if (strlen($digitos) !== 20) {
            return '';
        }

        return sprintf(
            '%s-%s.%s.%s.%s.%s',
            substr($digitos, 0, 7),
            substr($digitos, 7, 2),
            substr($digitos, 9, 4),
            substr($digitos, 13, 1),
            substr($digitos, 14, 2),
            substr($digitos, 16, 4),
        );
    }

    /**
     * A busca do RECENTE, estreitando a janela até ela caber no teto.
     *
     * 🔴 **Janela fixa não resolve, e isso foi medido.** No Banco do Brasil (DF), em 2026-09-19:
     *
     * | janela | processos | coube? |
     * |---|---|---|
     * | 24 meses | 2.000 | ❌ cortou — e **2026 não apareceu** |
     * | 12 meses | 2.000 | ❌ cortou |
     * | 6 meses | 2.000 | ❌ cortou |
     * | **3 meses** | **1.320** | ✅ |
     *
     * Uma janela que estoura o teto sofre o MESMO corte pelo mais antigo que a busca sem janela —
     * ou seja, ela volta a esconder o recente, que é a única razão de existir. Por isso a janela
     * estreita até caber, e o que couber é o conjunto RECENTE COMPLETO daquele período.
     *
     * ⚠️ Nenhuma tentativa é desperdiçada: cada resposta é somada, então mesmo a janela que
     * estourou contribui com o que trouxe. E o `acervo_excede` diz ao card, sem rodeio, quando nem
     * a janela mais estreita coube — aí o tribunal tem mais processo recente do que ele entrega.
     *
     * @param  list<array<string, mixed>>  $relacao
     * @param  list<array<string, mixed>>  $paginas
     * @param  array<string, mixed>  $portal
     * @return array<string, mixed>|null
     */
    private function janelaRecente(string $url, string $documento, int $tamanho, array $portal, array &$relacao, array &$paginas): ?array
    {
        $antes = count($relacao);
        $hoje = now()->toDateString();
        $janela = null;

        foreach ($this->janelasEmMeses($portal) as $meses) {
            $desde = now()->subMonths($meses)->toDateString();

            $busca = $this->buscar($url, [
                'page' => 0,
                'size' => $tamanho,
                'documento' => $documento,
                'dataAutuacaoInicio' => $desde,
                'dataAutuacaoFim' => $hoje,
            ]);

            // Falha aqui NÃO derruba a primeira busca: o que já veio é verdadeiro, e perder a
            // janela é menos grave que transformar uma relação boa em erro de consulta.
            if (! is_array($busca)) {
                break;
            }

            $relacao = $this->somar($relacao, $busca[0]);
            $paginas = array_merge($paginas, $busca[2]);

            $coube = count($busca[0]) < $tamanho;
            $janela = [
                'desde' => $desde,
                'meses' => $meses,
                'teto_por_busca' => $tamanho,
                'acrescentados' => count($relacao) - $antes,
                // `true` = nem a janela mais estreita coube: há recente que a origem não entrega.
                'acervo_excede' => ! $coube,
            ];

            if ($coube) {
                break;
            }
        }

        return $janela;
    }

    /**
     * Uma busca na origem. Devolve `[relacao, pageInfo, paginas, mensagens]` ou a `RespostaProvider` do erro.
     *
     * @param  array<string, mixed>  $query
     * @return array{0: list<array<string, mixed>>, 1: array<string, mixed>, 2: list<array<string, mixed>>, 3: array}|RespostaProvider
     */
    private function buscar(string $url, array $query, array $desafio = []): array|RespostaProvider
    {
        $inicio = microtime(true);
        try {
            $resposta = $this->obter($url, $query + $desafio);
        } catch (\Throwable $e) {
            // Só classe, código e tempo: a mensagem da exceção leva a URL, com documento e ticket.
            Log::warning('pje_consulta_publica.transporte', [
                'host' => parse_url($url, PHP_URL_HOST),
                'erro' => class_basename($e),
                'curl' => preg_match('/cURL error (\d+)/', $e->getMessage(), $m) === 1 ? (int) $m[1] : null,
                'segundos' => round(microtime(true) - $inicio, 1),
            ]);

            // A exceção do cliente HTTP pode conter o ticket na URL.
            $detalhe = $desafio === [] ? ': '.$e->getMessage() : '.';

            return $this->retry('A consulta pública do PJe não respondeu'.$detalhe);
        }

        if (! $resposta->successful()) {
            return $this->retry('A consulta pública do PJe respondeu HTTP '.$resposta->status().'.', $resposta->status());
        }

        $corpo = $resposta->json();

        // Forma inesperada é `retry`, jamais negativa. Um JSON sem `result` pode ser manutenção,
        // mudança de contrato ou página de bloqueio — nenhuma dessas afirma ausência de processo.
        if (! is_array($corpo) || ! is_array($corpo['result'] ?? null) || ! array_is_list($corpo['result'])
            || count(array_filter($corpo['result'], fn ($item) => is_array($item)
                && is_string($item['numeroProcesso'] ?? null) && trim($item['numeroProcesso']) !== '')) !== count($corpo['result'])) {
            return $this->retry(
                'A consulta pública do PJe respondeu num formato que não reconhecemos.',
                $resposta->status(),
                [$this->procedencia($url, $query, $resposta)],
            );
        }

        $info = is_array($corpo['pageInfo'] ?? null) ? $corpo['pageInfo'] : [];
        if (isset($this->portalAtual['max_paginas'])
            && (($corpo['status'] ?? 'ok') !== 'ok' || ! $this->paginaConfirmada($info, $corpo['result'], $query['page'] + 1))) {
            return $this->retry('A consulta pública do PJe não confirmou a paginação da pesquisa.', 200, [
                $this->procedencia($url, $query, $resposta),
            ]);
        }

        return [
            $corpo['result'],
            $info,
            [$this->procedencia($url, $query, $resposta)],
            (array) ($corpo['messages'] ?? []),
        ];
    }

    private function paginaConfirmada(array $info, array $linhas, int $pagina): bool
    {
        $total = $info['count'] ?? null;
        $ultima = $info['last'] ?? null;
        if (! is_int($total) || ! is_int($ultima) || $total < count($linhas) || $ultima < 0) {
            return false;
        }

        return $linhas === []
            ? $total === 0 && $ultima <= 1
            : ($info['current'] ?? null) === $pagina && $ultima >= $pagina;
    }

    /**
     * Soma a segunda relação na primeira, sem repetir processo.
     *
     * A deduplicação é pelo NÚMERO CNJ e não pelo `idProcesso`: aquele é token efêmero, que muda
     * entre chamadas para o mesmo processo (medido em 2026-09-19) — usá-lo como identidade faria
     * o mesmo processo entrar duas vezes na relação.
     *
     * @param  list<array<string, mixed>>  $base
     * @param  list<array<string, mixed>>  $novos
     * @return list<array<string, mixed>>
     */
    private function somar(array $base, array $novos): array
    {
        $vistos = [];

        foreach ($base as $p) {
            $vistos[(string) ($p['numeroProcesso'] ?? '')] = true;
        }

        foreach ($novos as $p) {
            $numero = (string) ($p['numeroProcesso'] ?? '');

            if ($numero === '' || isset($vistos[$numero])) {
                continue;
            }

            $vistos[$numero] = true;
            $base[] = $p;
        }

        return $base;
    }

    /**
     * Quantos registros pedir por busca.
     *
     * 🔴 **2.000 é o teto MEDIDO da origem, não um chute**: `size=5000` devolve os mesmos 2.000
     * bytes a bytes. E pedir alto não custa nada a mais em alvo pequeno — `size` é limite, não
     * enchimento: o Brasil Salomão devolve 2 registros com `size=2000`.
     *
     * @param  array<string, mixed>  $portal
     */
    private function tamanhoDaPagina(array $portal): int
    {
        $tamanho = (int) ($portal['tamanho_busca'] ?? config('consultas.providers.pje_consulta_publica.tamanho_busca', 2000));

        return max(1, $tamanho);
    }

    /**
     * As janelas a tentar, da mais larga para a mais estreita — para no primeiro que couber.
     *
     * @param  array<string, mixed>  $portal
     * @return list<int>
     */
    private function janelasEmMeses(array $portal): array
    {
        $janelas = $portal['janelas_recentes_meses']
            ?? config('consultas.providers.pje_consulta_publica.janelas_recentes_meses', [24, 12, 6, 3]);

        $janelas = array_values(array_filter(array_map('intval', (array) $janelas), fn (int $m) => $m > 0));

        // Ordem DECRESCENTE é o contrato: começar estreito devolveria pouco em alvo médio, que é
        // justamente quem a janela deveria atender inteiro numa tentativa só.
        rsort($janelas);

        return $janelas ?: [24, 12, 6, 3];
    }

    /**
     * Uma linha da relação, no vocabulário que `EsajProcessosFonteBase::linha()` já lê.
     *
     * @param  array<string, mixed>  $bruto
     * @return array<string, mixed>
     */
    private function processo(array $bruto): array
    {
        $partes = is_array($bruto['partes'] ?? null) ? $bruto['partes'] : [];

        $origem = [];
        if (isset($this->portalAtual['grau'])) {
            $grau = $this->portalAtual['grau'];
            $origem = ['grau' => $grau, 'sistema_origem' => 'PJE'.$grau.'G',
                'identidade_confirmada' => true, 'busca_nominal' => false, 'movimentacoes_nao_servidas' => true];
        }

        return $origem + array_filter([
            'processo' => (string) ($bruto['numeroProcesso'] ?? ''),
            'classe' => (string) ($bruto['classe'] ?? ''),
            'assunto' => (string) ($bruto['assunto'] ?? ''),
            // Os rótulos viajam com o registro porque o PJe nomeia os polos, não os papéis: chamar
            // de "Autor" quem a origem chama de polo ativo inventaria o papel processual numa
            // execução, num cumprimento de sentença ou num recurso.
            'partes_rotulos' => ['polo ativo', 'polo passivo'],
            'polo ativo' => $this->parte($partes['poloAtivo'] ?? null),
            'polo passivo' => $this->parte($partes['poloPassivo'] ?? null),
            'ultimas_movimentacoes' => $this->movimentacao((string) ($bruto['ultimaMovimentacao'] ?? '')),
            'classe_sigla' => (string) ($bruto['classeSigla'] ?? ''),
        ], fn ($v) => $v !== '' && $v !== [] && $v !== null);
    }

    /**
     * `ANTONIO RENOR ZAPELINI e outros (1)` — o nome mais quantos a origem escondeu atrás dele.
     *
     * ⚠️ `qntOutros` não é decoração: uma execução contra 8 réus sai com UM nome, e sem o contador
     * a linha afirma um litisconsórcio que não existe.
     *
     * @param  mixed  $polo
     */
    private function parte($polo): string
    {
        if (! is_array($polo)) {
            return '';
        }

        $nome = trim((string) ($polo['nomeParte'] ?? ''));

        if ($nome === '') {
            return '';
        }

        $outros = (int) ($polo['qntOutros'] ?? 0);

        return $outros > 0 ? $nome.' e outros ('.$outros.')' : $nome;
    }

    /**
     * `Juntada de Petição de petição (09/09/2026 17:17:16)` → `{movimento, data}`.
     *
     * A origem serve UMA movimentação por linha (a última), com a data dentro de parênteses no fim
     * do texto. A data sai dali e o texto fica sem ela — concatenados, o mesmo ato nasceria com
     * identidade diferente a cada leitura, e o hash de deduplicação é `data|texto`.
     *
     * 🔴 Sem data reconhecível a movimentação NÃO entra: `movimentacoesDe()` a descartaria adiante,
     * e uma linha com texto e sem data viraria `total_movimentacoes: 0` — afirmação sobre trilha
     * que a origem serviu.
     *
     * @return list<array<string, string>>
     */
    private function movimentacao(string $bruta): array
    {
        $bruta = trim($bruta);

        if ($bruta === '' || ! preg_match('/^(.*?)\s*\((\d{2}\/\d{2}\/\d{4})(?:\s[\d:]+)?\)\s*$/u', $bruta, $m)) {
            return [];
        }

        $texto = trim($m[1]);

        return $texto === '' ? [] : [['movimento' => $texto, 'data' => $m[2]]];
    }

    /**
     * A evidência desta origem é o PAYLOAD, não uma tela — `formato: json` é o que impede o job de
     * captura de fotografar isto e legendar como "a tela do tribunal".
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function procedencia(string $url, array $query, Response $resposta): array
    {
        $corpo = $resposta->body();

        return [
            'titulo' => 'PJe Consulta Pública: página '.((int) ($query['page'] ?? 0) + 1),
            'url' => $url,
            'metodo' => 'GET',
            'params' => $query,
            'http' => $resposta->status(),
            'bytes' => strlen($corpo),
            'sha256' => hash('sha256', $corpo),
            'formato' => 'json',
            'corpo' => $corpo,
        ];
    }

    /**
     * `pje-consulta-publica/{tribunal}/{caderno}` → o portal medido daquele grau.
     *
     * @return array<string, mixed>
     */
    private function portalDe(string $slug): array
    {
        $partes = explode('/', $slug);

        if (count($partes) < 3 || $partes[0] !== 'pje-consulta-publica') {
            return [];
        }

        $portal = config('consultas.providers.pje_consulta_publica.portais.'.$partes[1].'.'.$partes[2]);

        return is_array($portal) && (string) ($portal['url'] ?? '') !== '' ? $portal : [];
    }

    /**
     * Um GET na origem: HTTP direto, ou a ponte do navegador honesto quando o portal declara
     * `via_navegador` (o Akamai do TRF3 segura o TLS de quem não é navegador, 15/11/2026).
     *
     * @param  array<string, mixed>  $query
     */
    private function obter(string $url, array $query = []): Response
    {
        $timeout = (int) config('consultas.providers.pje_consulta_publica.timeout', 45);

        if (($this->portalAtual['via_navegador'] ?? false) === true) {
            // Ritmo de gente entre as chamadas da mesma consulta: rajada derruba o Akamai do TRF3.
            $pausa = (int) ($this->portalAtual['pausa_entre_requisicoes_ms'] ?? 0);
            if ($pausa > 0 && $this->sessaoNavegador !== null) {
                usleep($pausa * 1000);
            }
            $this->sessaoNavegador ??= Str::random(10);
            $alvo = $query === [] ? $url : $url.(str_contains($url, '?') ? '&' : '?').http_build_query($query);
            $r = app(PonteNavegadorPje::class)->requisitar($this->sessaoNavegador, $alvo, null, max(10, $timeout + 15));

            if ($r === null) {
                throw new \RuntimeException('O navegador não trouxe a resposta da origem.');
            }

            return new Response(new PsrResponse($r['http'], ['Content-Type' => 'application/json'], $r['corpo']));
        }

        if ($this->prazo !== null) {
            $restante = $this->prazo - microtime(true);
            if ($restante <= 0) {
                throw new \RuntimeException('Tempo da consulta ao PJe esgotado.');
            }
            $timeout = min($timeout, $restante);
        }

        $http = Http::timeout($timeout)
            ->acceptJson()
            ->withHeaders(['User-Agent' => (string) config('consultas.providers.pje_consulta_publica.user_agent', 'Mozilla/5.0')]);
        if ($this->saida !== null) {
            $http = $this->saida->aplicar($http);
        }
        if ($this->cookies !== null) {
            $front = rtrim((string) ($this->portalAtual['frontend'] ?? ''), '/');
            $http->withOptions(['cookies' => $this->cookies, 'allow_redirects' => false]);
            if ($front !== '') {
                $http->withHeaders(['Origin' => $front, 'Referer' => $front.'/']);
            }
        }

        return $http
            // `null`, nunca `[]`: com array vazio o Guzzle SUBSTITUI a query da URL e a ficha perdia
            // `?page=0&size=500` (pegou no teste do TJDFT, 16/11/2026).
            ->get($url, $query === [] ? null : $query);
    }

    /**
     * Uma consulta por `intervalo_minimo_s` no sistema inteiro, para o portal que recusa rajada.
     * Espera até `espera_ritmo_max_s` pela vez; depois, `retry` sem tocar a origem.
     */
    private function aguardarRitmo(string $portal): bool
    {
        $intervalo = (int) ($this->portalAtual['intervalo_minimo_s'] ?? 0);
        if ($intervalo <= 0) {
            return true;
        }
        $limite = microtime(true) + max(0, (int) ($this->portalAtual['espera_ritmo_max_s'] ?? 0));
        while (! Cache::add('pje_consulta_publica:ritmo:'.$portal, 1, $intervalo)) {
            if (microtime(true) >= $limite) {
                return false;
            }
            usleep(2_000_000);
        }

        return true;
    }

    private function retry(string $mensagem, int $http = 0, array $paginas = []): RespostaProvider
    {
        return new RespostaProvider('retry', $http, [], $mensagem, false, $this->custoCaptcha, $paginas);
    }

    private function falha(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('fatal', 0, [], $mensagem, false, 0.0);
    }
}
