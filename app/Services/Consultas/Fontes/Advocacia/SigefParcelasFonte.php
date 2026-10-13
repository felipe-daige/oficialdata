<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FontePaginada;
use App\Services\Consultas\Fontes\FonteGovBrInfoSimples;

/**
 * INCRA/SIGEF — parcelas georreferenciadas certificadas em nome do alvo (imóvel rural).
 * Provider próprio selecionado usa a sessão Chrome/SSO e a fila SIGEF existentes;
 * não envia credenciais do solicitante. A revenda exige GOV.BR e só é usada por
 * seleção explícita. Entrada por CPF/CNPJ do detentor; detalhe da parcela usa outra fonte.
 * Contrato próprio e evidências: docs/provedores/incra/sigef.md.
 */
class SigefParcelasFonte extends FonteGovBrInfoSimples implements FontePaginada
{
    public function provider(): string
    {
        return (string) config('sigef.provider', 'infosimples');
    }

    public function pronta(): bool
    {
        if ($this->provider() === 'infosimples') {
            return parent::pronta();
        }

        return $this->provider() === 'rpa_sigef_parcelas'
            && config('sigef.habilitado', false)
            && app(\App\Services\Rpa\RpaClient::class)->configurado();
    }

    public function chave(): string
    {
        return 'sigef_parcelas';
    }

    public function slug(): string
    {
        return 'incra/sigef/parcelas';
    }

    /** SIGEF indexa por CPF e CNPJ do titular — smoke 2026-07-24 validou os dois ramos. */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.sigef_parcelas', 1.00);
    }

    /** Uma página por pedido; a restrição legada de cinco páginas permanece separada. */
    public function params(array $alvo): array
    {
        $pagina = is_numeric($alvo['pagina'] ?? null) ? max(1, (int) $alvo['pagina']) : 1;

        if ($this->provider() === 'rpa_sigef_parcelas') {
            $campo = strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) === 'PF' ? 'cpf' : 'cnpj';

            return [$campo => preg_replace('/\D/', '', (string) ($alvo[$campo] ?? $alvo['documento'] ?? '')),
                'pagina' => $pagina];
        }

        return parent::params($alvo) + ['pagina' => $pagina];
    }

    public function paginasPorChamada(): int
    {
        // O contrato de FontePaginada pede registros por página, não páginas por pedido.
        // A relação própria homologada entrega dez parcelas por página, como a revenda.
        return 10;
    }

    public function itemPaginadoSingular(): string
    {
        return 'parcela';
    }

    public function itemPaginadoPlural(): string
    {
        return 'parcelas';
    }

    public function paginaMaximaConsultavel(): ?int
    {
        return 5;
    }

    public function mesclarPagina(array $bloco, array $novo, int $pagina): array
    {
        $parcelas = (array) ($bloco['parcelas'] ?? []);
        $indice = [];
        foreach ($parcelas as $parcela) {
            $codigo = trim((string) (((array) $parcela)['codigo_parcela'] ?? ''));
            if ($codigo !== '') {
                $indice[$codigo] = true;
            }
        }

        foreach ((array) ($novo['parcelas'] ?? []) as $parcela) {
            $parcela = (array) $parcela;
            $codigo = trim((string) ($parcela['codigo_parcela'] ?? ''));
            if ($codigo !== '' && isset($indice[$codigo])) {
                continue;
            }
            if ($codigo !== '') {
                $indice[$codigo] = true;
            }
            $parcelas[] = $parcela;
        }

        $coletadas = array_values(array_unique(array_merge(
            array_map('intval', (array) ($bloco['paginas_coletadas'] ?? [])),
            [(int) ($bloco['pagina_atual'] ?? 1), $pagina],
        )));
        sort($coletadas);

        $totalPaginas = (int) ($bloco['total_paginas'] ?? 1);
        $totalEncontrado = max((int) ($bloco['total_registros'] ?? 0), count($parcelas));
        $totalRecebido = count($parcelas);
        $limite = min($totalPaginas, $this->paginaMaximaConsultavel() ?? $totalPaginas);
        $atingiuLimite = count(array_intersect($coletadas, range(1, max(1, $limite)))) >= $limite;
        $completa = count($coletadas) >= $totalPaginas;

        $bloco['parcelas'] = $parcelas;
        $bloco['total_registros'] = $totalEncontrado;
        $bloco['total_recebidos'] = $totalRecebido;
        $bloco['paginas_coletadas'] = $coletadas;
        $bloco['tem_mais_paginas'] = ! $completa;
        $bloco['status'] = $totalEncontrado === 0 ? 'Negativa' : 'Positiva';
        $bloco['nada_consta'] = $totalEncontrado === 0;
        $bloco['mensagem'] = "{$totalEncontrado} ".($totalEncontrado === 1 ? 'parcela certificada encontrada' : 'parcelas certificadas encontradas')
            .". Esta consulta trouxe {$totalRecebido} ".($totalRecebido === 1 ? 'parcela' : 'parcelas')
            .($atingiuLimite && ! $completa
                ? ". A API permite coletar somente as {$limite} primeiras páginas."
                : '.');

        return $bloco;
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        // 612 do SIGEF = "não foram encontradas parcelas" = nada consta = Negativa (o alvo não
        // tem imóvel rural certificado). Não é falha nem indeterminação — confirmado no smoke
        // 2026-07-24 (CPF sem imóvel: 612 billable). Sem isto cairia em NAO_ENCONTRADA (ambíguo).
        if ($status === 'nao_encontrado') {
            return $this->bloco([
                'status' => 'Negativa',
                'nada_consta' => true,
                'total_registros' => 0,
                'parcelas' => [],
                'mensagem' => $this->mensagem($raw),
                // 🔴 O comprovante VALE no nada consta. A chamada foi faturada igual, e a página
                // "não foram encontradas parcelas" é a ÚNICA evidência arquivável de que se
                // procurou. A base injeta em todos os ramos; este override esquecia, e o cliente
                // pagava sem levar prova ([[project-consultas-612-comprovante-e-status]]).
                'comprovante' => $this->comprovanteDe($raw),
            ]);
        }

        return parent::normalizar($raw, $status);
    }

    /** Teto de parcelas devolvidas por chamada. A origem pagina; o lote nunca vai além da 1ª. */
    private const MAX_PARCELAS = 20;

    /**
     * Shape do sucesso confirmado em 2026-08-15 pela doc pública da InfoSimples (sem custo):
     *
     *   envelope:   resultados · resultados_retornados · paginas · paginas_retornadas
     *   parcelas[]: codigo_parcela · matricula · cns · detentor · nome · area_ha · pagina
     *
     * 🔴 Três defeitos corrigidos aqui, todos invisíveis com alvo "nada consta" — que era o único
     * tipo já testado. Ver docs/provedores/infosimples/README.md §4.9.
     *
     * 1. Lia `total_registros`, chave que a origem NUNCA manda. O `?? count($parcelas)` sempre
     *    vencia, então detentor com 200 parcelas era reportado como 20 — o número exibido era o
     *    tamanho do nosso corte, não o acervo.
     * 2. Cortava em 20 sem expor `tem_mais_paginas`. Consequência fora desta classe: o aviso de
     *    "relação truncada" do dossiê de bens lê exatamente esse campo, então a Busca de Bens
     *    mostrava N fazendas como se fossem todas. Mesmo defeito que a paginação do INPI já tinha
     *    resolvido do lado dele.
     * 3. `codigo_parcela` é o que liga esta fonte ao `incra/sigef/detalhes-parcela`, e `matricula`
     *    /`cns` são a ponte para o cartório — o corte cego podia derrubar justamente a parcela que
     *    o usuário ia aprofundar. Continua cortando (é preciso), mas agora dizendo que cortou.
     *
     * 🔴 **A `matricula` daqui vem SUJA** — medido no smoke de 2026-08-15: `"4528 (1 de 12)"`, com
     * o sufixo de "parcela N de M". A limpa (`"4528"`) só vem no `sigef_detalhes_parcela`. Nunca
     * alimentar `registradores/matric/pedido` com o valor deste bloco: a validação recusa, e se
     * passasse o cartório não reconheceria. A matrícula utilizável é a do detalhe.
     *
     * ✅ `pagina` foi confirmado na página pública oficial em 2026-08-30. A mesma documentação
     * limita a coleta às 5 primeiras páginas porque o site fica instável acima disso; o contrato
     * `FontePaginada` expõe esse teto para a oferta nunca cobrar páginas 6 em diante.
     */
    protected function mapearSucesso(array $data): array
    {
        $parcelas = is_array($data['parcelas'] ?? null) ? $data['parcelas'] : [];

        // `resultados` é o acervo do detentor; `resultados_retornados`, o que a origem mandou nesta
        // página. Sem nenhum dos dois (origem mudou o contrato), o fallback é o que veio na mão —
        // e aí `tem_mais_paginas` abaixo continua sinalizando o corte, que é o que não pode faltar.
        $total = is_numeric($data['resultados'] ?? null)
            ? (int) $data['resultados']
            : count($parcelas);

        $totalPaginas = is_numeric($data['paginas'] ?? null) ? max(1, (int) $data['paginas']) : 1;

        // ⚠️ `paginas_retornadas` é CONTAGEM, não índice — por simetria com
        // `resultados`/`resultados_retornados` no mesmo envelope. Expor esse número como
        // `pagina_atual` faria a UI dizer "página 1 de 10" por coincidência (traz 1 página) e
        // mentir assim que a origem devolvesse duas. O lote nunca vai além da primeira.
        $paginaAtual = collect($parcelas)
            ->pluck('pagina')
            ->first(fn ($pagina) => is_numeric($pagina));
        $paginaAtual = is_numeric($paginaAtual) ? max(1, (int) $paginaAtual) : 1;

        $exibidas = array_slice($parcelas, 0, self::MAX_PARCELAS);

        // Duas causas de relação incompleta, e as duas contam: a origem tem mais páginas, OU o
        // nosso próprio teto cortou o que ela mandou. Olhar só a paginação esconderia a segunda.
        $temMais = $paginaAtual < $totalPaginas
            || count($exibidas) < count($parcelas)
            || count($exibidas) < $total;

        $quantidadeExibida = count($exibidas);
        $mensagemPadrao = $total === 0
            ? 'Nenhuma parcela certificada encontrada para este detentor.'
            : $total.' '.($total === 1 ? 'parcela certificada encontrada' : 'parcelas certificadas encontradas')
                .'. Esta consulta trouxe '.$quantidadeExibida.' '
                .($quantidadeExibida === 1 ? 'parcela' : 'parcelas').'.';

        $bloco = [
            'status' => $total === 0 ? 'Negativa' : 'Positiva',
            'nada_consta' => $total === 0,
            'total_registros' => $total,
            'parcelas' => $exibidas,
            'pagina_atual' => $paginaAtual,
            'total_paginas' => $totalPaginas,
            'tem_mais_paginas' => $temMais,
            'mensagem' => $data['mensagem'] ?? $mensagemPadrao,
        ];

        if (is_string($data['arquivo_rpa'] ?? null)) {
            $bloco['arquivo_rpa'] = $data['arquivo_rpa'];
        }

        return $bloco;
    }

    public function arquivoDoRpa(array $bloco): ?string
    {
        return $bloco['arquivo_rpa'] ?? null;
    }
}
