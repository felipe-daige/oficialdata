<?php

namespace App\Services\Consultas\Fontes;

class CrfFgtsFonte extends FonteCertidaoInfoSimples
{
    public function chave(): string
    {
        return 'crf_fgts';
    }

    public function slug(): string
    {
        return 'caixa/regularidade';
    }

    /**
     * De quem o CRF vem HOJE: `infosimples` (revenda, default) ou `rpa_crf_fgts` (robô próprio na
     * CAIXA, R$ 0 de provedor). Troca STAGED como a da CNDT, reversível sem deploy.
     *
     * A chave `crf_fgts`, o preço e o veredito são os MESMOS nos dois ramos: o `RpaCrfFgtsProvider`
     * devolve o envelope no formato da InfoSimples, e as regras abaixo (`620` sem empregador vira
     * Sem registro cobrado, `620` com PGFN vira INDETERMINADO) valem para os dois sem cópia. Ver docs/provedores/caixa/crf-fgts.md.
     */
    public function provider(): string
    {
        return (string) config('consultas.crf_fgts_provider', 'infosimples');
    }

    /**
     * O gate segue o provider ativo. No ramo do robô, depender do token da InfoSimples seria tirar a
     * fonte da venda por um fornecedor que ela não usa — a lição da CNDT (2026-09-05). O proxy ISP
     * mora no nó, então aqui só dá para exigir o RPA configurado; nó sem proxy devolve
     * `CREDENCIAL_AUSENTE` (fatal) na primeira consulta, e o breaker faz o resto.
     */
    public function pronta(): bool
    {
        if ($this->provider() === 'rpa_crf_fgts') {
            return app(\App\Services\Rpa\RpaClient::class)->configurado();
        }

        return parent::pronta();
    }

    /**
     * O contrato do painel (colado 2026-08-24) aceita `cnpj`, `cpf` **e** `cei` — o exemplo de `200`
     * é literalmente por CPF, devolvendo `nome`, `data_nascimento`, `inscricao` e `situacao`. Em PF
     * o titular é o **empregador doméstico/individual inscrito no FGTS**, não o cidadão comum.
     *
     * ⚠️ **SMOKE PF 2026-08-24 (R$ 0,26, `620` billable):** o param `cpf` foi ACEITO — nada de
     * `606`/`607` —, e a CAIXA respondeu *"Não foi possível verificar a regularidade junto à
     * CAIXA"*. É a resposta esperada para CPF que não é empregador inscrito; **não** prova defeito
     * do caminho PF, e também não prova que ele entrega. Falta um CPF de empregador FGTS real.
     * Por isso PF fica atrás de `tiposPessoaComPfValidado()`: liberação é decisão de env.
     *
     * ⚠️ O contrato traz `aceita_resultado_parcial` (default `"0"`), que **transforma resultado
     * parcial em `620`**. Não enviamos o param, e a decisão (2026-08-30) é **continuar não
     * enviando** — o parcial é recuperado do próprio `620` por `blocoSituacaoEmpregador()`, de
     * graça, sem mudar o que a origem devolve.
     *
     * Mandar `"1"` seria pior, e o caminho é rastreável: o `200` parcial cairia em
     * `mapearSucesso()`, que põe `status = situacao` e `conseguiu_emitir = false`. Em
     * `CndFederal::analisar` (linha ~42) um status que CONTÉM "REGULAR" liga `$statusRegular` e
     * desliga o indeterminado — então o empregador REGULAR na PGFN e IMPEDIDO na CAIXA, que é
     * exatamente o caso do lote 450, ganharia badge VERDE de regular sem CRF nenhum emitido.
     * Trocar 620-âmbar por 200-verde num alvo que não consegue o certificado é o erro que toda a
     * regra de "sem certidão emitida não há veredito" existe para impedir.
     *
     * Reabrir isso exige smoke pago (~R$ 0,26) que prove o shape do `200` parcial E um mapeamento
     * que não derive `status` da `situacao` crua.
     */
    public function aceitaPessoa(): array
    {
        return $this->tiposPessoaComPfValidado();
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.crf_fgts', 0.40);
    }

    /**
     * A Caixa recusa o CRF FGTS com código 620 quando há IMPEDIMENTOS REAIS (débitos com a
     * PGFN/CAIXA) — não é falha passageira, é o próprio resultado da consulta. A doc oficial
     * da InfoSimples (docs/provedores/infosimples/catalogo.md) descreve 620 como "o site emitiu um erro que
     * provavelmente não mudará em breve — leia-o para saber mais" (cobrado, não repetir em
     * curto prazo) — diferente de 608/619, que são sobre PARÂMETRO recusado/alterado no site
     * de origem (mais perto de um problema de requisição nosso do que de um resultado sobre a
     * empresa). Restrito a 620 até validarmos o comportamento real de 608/619 nessa fonte.
     *
     * Sem isso, o app tratava 620 como falha técnica e oferecia reconsulta ilimitada que nunca
     * teria êxito (lote #220: 15 chamadas pagas em sequência com a MESMA mensagem).
     *
     * Vira `indeterminado` (não "Irregular") pela mesma regra canônica da CND Federal
     * (CndFederal::analisar): sem certidão de fato EMITIDA (nº/data), a recusa sozinha não
     * comprova irregularidade — só que aqui a mensagem já vem específica e conclusiva da
     * Caixa/PGFN, então preservá-la (via `mensagem()`) é mais informativo que descartar tudo.
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'erro_participante' && (int) ($raw['code'] ?? 0) === 620) {
            return $this->blocoSituacaoEmpregador($raw)
                ?? $this->blocoSemEmpregador($raw)
                ?? parent::normalizar($raw, 'indeterminado');
        }

        return parent::normalizar($raw, $status);
    }

    /**
     * Parte dos `620` desta fonte é a "Situação de Regularidade do Empregador" LIDA com sucesso e
     * o certificado não gerado — o `aceita_resultado_parcial` (default `"0"`, ver acima) converte
     * esse parcial em erro. Medido no lote 450 (2026-08-28): o comprovante arquivado no mesmo
     * resultado trazia inscrição, nome e veredito da CAIXA, enquanto o bloco exibia apenas
     * "INDETERMINADO" precedido do jargão do provedor. O PDF anexado contradizia a própria tela.
     *
     * Aqui o veredito lido é preservado em campos próprios e a mensagem passa a ser só o texto da
     * CAIXA. O `status` canônico continua `INDETERMINADO` de propósito: nenhum CRF foi emitido, e
     * pela mesma regra da CND Federal a recusa sozinha não comprova irregularidade — `situacao_fgts`
     * descreve o que a origem disse, não um veredito nosso sobre o alvo.
     *
     * Só reconhece o 620 que traz a frase da PGFN. O `620` do smoke de 2026-08-24 ("Não foi possível
     * verificar a regularidade junto à CAIXA", CPF sem inscrição de empregador) não traz página
     * nenhuma e continua caindo no INDETERMINADO puro — inventar veredito ali seria pior que calar.
     *
     * @return array<string,mixed>|null
     */
    private function blocoSituacaoEmpregador(array $raw): ?array
    {
        $erros = trim(implode('; ', array_map('strval', (array) ($raw['errors'] ?? []))));

        // `IRREGULAR` antes de `REGULAR` na alternância, e `\b` nas duas pontas: sem isso o
        // "REGULAR" contido em "IRREGULAR" faria o inadimplente passar por regular.
        if (! preg_match('/\b(IRREGULAR|REGULAR)\b[^.]*?(?:PGFN|Procuradoria-Geral da Fazenda Nacional)/iu', $erros, $m)) {
            return null;
        }

        return $this->blocoFiltrado([
            'status' => 'INDETERMINADO',
            'situacao_pgfn' => strcasecmp($m[1], 'IRREGULAR') === 0 ? 'Irregular' : 'Regular',
            'situacao_fgts' => preg_match('/impedimento/iu', $erros) ? 'Impedimentos na CAIXA' : null,
            'mensagem' => $erros ?: null,
            'comprovante' => $this->comprovanteDe($raw),
        ]);
    }

    /**
     * O `620` "Não foi possível verificar a regularidade junto à CAIXA", SEM a página de situação
     * da PGFN, é a CAIXA dizendo que não tem empregador a verificar — nada foi emitido porque não
     * há inscrição. Visto no smoke de 2026-08-24, no lote 748 (2026-09-24, CPF) e no lote 853
     * (CNPJ da casa, micro sem empregado). O texto da origem manda "tentar mais tarde", e a tela
     * mostrava isso como falha temporária, convidando a pagar de novo pela mesma resposta.
     *
     * 🔴 **Desde 2026-10-15 é resposta COBRADA, não estorno** (decisão do dono: "veio resultado e
     * não veio certidão, o resultado basta"). A CAIXA respondeu sobre o alvo, e a resposta é o
     * dado: não há inscrição de empregador. Entre 2026-09-24 e 2026-10-15 isto ia pelo
     * `blocoDedupReembolsavel()` e estornava. Sai como `SEM_REGISTRO`, o desfecho neutro do CTF do
     * IBAMA (`IbamaRegularidadeFonte`): nem falha, nem irregularidade, nunca "Regular". Como o bloco
     * não é vazio, o `erro_participante` conta como resposta entregue
     * (`ResultadoFonte::entregouResposta`): fica fora de `_fontes_erro`, sem estorno e sem
     * reconsulta. O `620` que TRAZ a situação da PGFN (lote 450) cai antes, no
     * `blocoSituacaoEmpregador()`.
     *
     * @return array<string,mixed>|null
     */
    private function blocoSemEmpregador(array $raw): ?array
    {
        $erros = trim(implode(' ', array_map('strval', (array) ($raw['errors'] ?? []))));

        if (! preg_match('/n[ãa]o foi poss[íi]vel verificar a regularidade junto [àa] CAIXA/iu', $erros)
            || preg_match('/PGFN|Procuradoria-Geral da Fazenda Nacional/iu', $erros)) {
            return null;
        }

        return $this->blocoFiltrado([
            'status' => 'SEM_REGISTRO',
            'conseguiu_emitir' => false,
            'mensagem' => 'A CAIXA não encontrou inscrição de empregador no FGTS para este documento, '
                .'então não há certificado a emitir. Para pessoa física, o CRF só existe quando o CPF '
                .'é empregador (por exemplo, de empregado doméstico).',
            'mensagem_origem' => $erros,
            'comprovante' => $this->comprovanteDe($raw),
        ]);
    }

    protected function mapearSucesso(array $data): array
    {
        $bloco = [
            'status' => $data['situacao'] ?? ($data['tipo'] ?? null), // Regular / Irregular
            'certidao_codigo' => $data['numero_certificado'] ?? null,
            'emissao_data' => $data['emissao_data'] ?? null,
            'data_validade' => $data['validade_data'] ?? null,
            'conseguiu_emitir' => (bool) ($data['conseguiu_emitir_certidao_negativa'] ?? false),
            'mensagem' => $data['mensagem'] ?? null,
        ];

        // Só o ramo do robô traz o PDF no volume. Condicional para o ramo InfoSimples não persistir
        // `arquivo_rpa: null` em todo resultado.
        if (filled($data['arquivo_rpa'] ?? null)) {
            $bloco['arquivo_rpa'] = trim((string) $data['arquivo_rpa']);
        }

        return $bloco;
    }

    /**
     * Onde o nó de RPA deixou o PDF, relativo a `storage/app` (começa em `rpa/`). O job adota o
     * arquivo e escreve o `arquivo_path` de verdade. `null` no ramo InfoSimples, que arquiva pelo
     * `site_receipt`.
     */
    public function arquivoDoRpa(array $bloco): ?string
    {
        return $bloco['arquivo_rpa'] ?? null;
    }

    /**
     * Bloco no vocabulário do `CertidaoRegistro` — igual à CNDT: no ramo do robô o PDF adotado vira
     * `comprovante_arquivo`; no ramo InfoSimples o job já preencheu a partir do `site_receipt`.
     */
    public function blocoCertidao(array $bloco): array
    {
        if (! empty($bloco['arquivo_path'])) {
            return $bloco + ['comprovante_arquivo' => $bloco['arquivo_path']];
        }

        return $bloco;
    }
}
