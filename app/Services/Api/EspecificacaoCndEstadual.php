<?php

namespace App\Services\Api;

/**
 * CND Estadual — a API UNIFICADA: um endpoint, a UF como parâmetro.
 *
 * ✅ **ABERTA a cliente em 2026-11-09**, com smoke pago autorizado no alvo próprio: protocolo 1098,
 * `uf = MG`, `200` com **certidão NEGATIVA da SEFAZ-MG emitida** (código
 * `2F99F9BECF6359BBFEC0A248D4412060`, válida até 2027-02-07).
 *
 * 🔴 **Este canal revendia NADA até 10/11/2026, e nessa data o Felipe abriu uma exceção de sete
 * UFs.** A regra segue escrita no `CaminhoDiretoResolver` — *"Recusa defensiva: API própria nunca
 * executa o provider de revenda herdado"* — e continua valendo para as **14** UFs cujo caminho nosso
 * existe e está com o gate fechado: essas devolvem `CndEstadualApiIndisponivelFonte`, `602`, **sem
 * cobrar**. O que mudou é que as UFs de `api.cnd_estadual_revenda_ufs` (AC PA PE RJ RN RO TO, as
 * sete provadas em sondagem paga) passaram a sair pela revenda em vez de recusar.
 *
 * Por isso `jurisdicao()` é DERIVADA do resolver, não escrita à mão. 🔴 E por isso a lista de
 * CANDIDATAS dela virou as 27 UFs: enquanto tinha só as 17 de caminho próprio, o endpoint passou a
 * **atender 13 e anunciar 3** no instante em que a revenda foi autorizada — UF que o resolver aceita
 * ficava fora da página porque nunca era sequer perguntada. Candidata não é promessa; quem decide é
 * o `pronta() && aplicavelPara()`.
 *
 * 🔴 **Preço POR UF, não por chave** (`api.faixa_por_uf_chaves`): caminho nosso R$ 0,33 / R$ 0,19,
 * revenda R$ 0,66 / R$ 0,39. A chave SAIU de `api.faixa_propria_chaves` em 10/11 — aquele atalho
 * respondia faixa própria antes de olhar o provider, o que era certo enquanto o pior caminho não
 * podia acontecer, e passou a cobrar R$ 0,19 do assinante por uma chamada que custa R$ 0,28 ao
 * provedor. Hoje a {@see \App\Support\Api\FaixaPrecoApi} pergunta ao resolver qual fonte de fato
 * roda no alvo e lê o `provider()` dela.
 *
 * ✅ **A versão isolada por UF existe desde 10/11/2026** — vinte e sete endpoints
 * (`cnd-estadual-mg`, `cnd-estadual-sp`, …), um por UF, em
 * {@see EspecificacaoCndEstadualPorUfBase} e, nas de revenda,
 * {@see EspecificacaoCndEstadualRevendaPorUfBase}. O que faltava e foi feito: a spec passou a poder FIXAR
 * a UF no servidor (`EspecificacaoApiBase::alvoFixo()`, lido por `CamposDeAlvo`) e os **sete** mapas
 * que iam de chave de fonte para UMA spec passaram a pedir a CANÔNICA
 * (`CatalogoApisProprias::canonicas()`) em vez de ficar com a última do laço.
 *
 * 🔴 **Esta spec é a CANÔNICA da chave `cnd_estadual`** (`canonicaDaFonte()` default `true`,
 * enquanto as dezessete devolvem `false`), e é o que mantém peça comercial, PDF do catálogo,
 * vitrine, portal de chamadas, consumo, webhook e acompanhamento de protocolo apontando para o
 * endpoint que serve qualquer UF. Ela continua sendo a recomendada a quem integra mais de um
 * estado: as irmãs existem para quem quer a UF no endereço, e não no corpo.
 */
class EspecificacaoCndEstadual extends EspecificacaoApiBase
{
    /** @var list<string>|null */
    private static ?array $ufsQueAtendemMemo = null;

    public function slug(): string
    {
        return 'cnd-estadual';
    }

    public function chaveFonte(): ?string
    {
        return 'cnd_estadual';
    }

    public function nome(): string
    {
        return 'CND Estadual: execução própria por UF';
    }

    public function integravel(): bool
    {
        return true;
    }

    public function estado(): string
    {
        return self::BETA;
    }

    public function resumo(): string
    {
        return 'Certidão de débitos estaduais com o PDF oficial do estado, emitida pela nossa própria credencial. Um endpoint, a UF como parâmetro.';
    }

    public function descricao(): array
    {
        $ufs = $this->jurisdicao();

        return [
            'Emite a certidão de débitos da Fazenda estadual para CPF ou CNPJ e devolve o veredito já '
                .'lido, com o PDF oficial do estado quando você pede o documento.',
            sprintf(
                'Atende hoje %s. A cobertura é essa porque cada SEFAZ é um sistema diferente, com login '
                    .'próprio, e aqui só roda o que integramos na origem: UF fora da lista é recusada na '
                    .'entrada, com código próprio e SEM cobrança, nunca cai num caminho revendido por baixo.',
                count($ufs) === 1 ? $ufs[0] : implode(', ', array_slice($ufs, 0, -1)).' e '.end($ufs),
            ),
            'Escopo, identidade, prazo e ressalvas são os do documento de cada estado: uma negativa não '
                .'comprova cobertura integral, e "positiva com efeitos de negativa" não é negativa.',
        ];
    }

    /**
     * 🔴 **DERIVADA, não escrita:** as UFs em que a API de fato emite hoje.
     *
     * Pergunta ao `CaminhoDiretoResolver`, no canal API, quais UFs devolvem instância `pronta()` —
     * as demais são recusa defensiva (`CndEstadualApiIndisponivelFonte`). Lista à mão aqui
     * envelheceria calada e anunciaria cobertura que ninguém tem: foi medido em 09/11/2026 que das
     * 17 UFs da vitrine só MG e RS respondem.
     *
     * Memoizada por processo porque `precos()` itera a lista e cada item instancia o resolver.
     */
    protected function jurisdicao(): array
    {
        if (self::$ufsQueAtendemMemo !== null) {
            return self::$ufsQueAtendemMemo;
        }

        $resolver = app(\App\Services\Consultas\CaminhoDiretoResolver::class);

        // 🔴 **As 27, não "as da vitrine" — corrigido em 10/11/2026.** Esta lista tinha só as 17 UFs
        // com caminho nosso escrito, e no dia em que dez UFs passaram a sair pela revenda
        // (`api.cnd_estadual_revenda_ufs`) o endpoint começou a ATENDER 13 e a ANUNCIAR 3: UF que o
        // resolver aceita ficava fora da página porque nunca era sequer perguntada. Candidata não é
        // promessa — quem decide é o `pronta() && aplicavelPara()` abaixo. Uma lista de candidatas
        // curta não protege de anunciar demais; faz anunciar de MENOS, que é perder venda calado.
        $candidatas = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG',
            'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];

        $atendem = [];
        foreach ($candidatas as $uf) {
            $alvo = ['uf' => $uf, 'canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API];
            $efetiva = $resolver->efetiva(new \App\Services\Consultas\Fontes\CndEstadualFonte, $alvo);

            if ($efetiva->pronta() && $efetiva->aplicavelPara($alvo + ['documento' => '00000000000191'])) {
                $atendem[] = $uf;
            }
        }

        // Nenhuma pronta não pode devolver lista vazia: `precos()` indexa por UF e a página ficaria
        // sem nenhuma linha, parecendo erro de render em vez de indisponibilidade.
        return self::$ufsQueAtendemMemo = $atendem ?: ['MG'];
    }

    protected function nomeOrgao(): string
    {
        return 'Fazendas e Procuradorias estaduais';
    }

    public function parametros(): array
    {
        return $this->comDocumentoOficial([
            ['nome' => 'cpf_cnpj', 'tipo' => 'string', 'obrigatorio' => true,
                'descricao' => 'Documento válido do alvo. Cada UF admite somente os tipos e alvos homologados.', 'exemplo' => '63112970000107'],
            ['nome' => 'uf', 'tipo' => 'string', 'obrigatorio' => true,
                'descricao' => 'UF da certidão; orçamento recusa UF sem caminho próprio liberado.', 'exemplo' => 'PB'],
            // `finalidade` saiu da API em 09/11/2026 (decisão do Felipe) — não recolocar.
        ], 'o PDF oficial do estado');
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'versao', 'tipo' => 'string', 'descricao' => 'v1.'],
            ['caminho' => 'uf', 'tipo' => 'string', 'descricao' => 'UF efetivamente consultada.'],
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => 'Classificação do documento; pode haver restrição ou desfecho sem PDF.'],
            ['caminho' => 'certidao_codigo', 'tipo' => 'string', 'nulo' => true, 'descricao' => 'Controle do documento original.'],
            ['caminho' => 'emissao_data', 'tipo' => 'date', 'nulo' => true, 'descricao' => 'Data de emissão ISO-8601.'],
            ['caminho' => 'data_validade', 'tipo' => 'date', 'nulo' => true, 'descricao' => 'Data ISO-8601; quando calculada, validade_calculada informa.'],
            ['caminho' => 'validade_calculada', 'tipo' => 'boolean', 'nulo' => true, 'descricao' => 'Indica cálculo pelo prazo literal do original.'],
            ['caminho' => 'escopo', 'tipo' => 'string', 'nulo' => true, 'descricao' => 'Escopo estruturado quando medido. Consulte também mensagem e PDF.'],
            ['caminho' => 'situacao_origem', 'tipo' => 'string', 'nulo' => true, 'descricao' => 'Situação literal quando disponível.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Escopo e ressalvas, inclusive restrições de licitação.'],
            ['caminho' => 'documento_url', 'tipo' => 'string', 'nulo' => true, 'descricao' => 'Download autenticado do documento arquivado; em AM/CE é impressão PDF derivada. Não emite nem cobra novamente.'],
            ['caminho' => 'documento_formato_original', 'tipo' => 'string', 'nulo' => true, 'descricao' => 'Em AM/CE, html: bytes oficiais preservados.'],
            ['caminho' => 'documento_pdf_tipo', 'tipo' => 'string', 'nulo' => true, 'descricao' => 'Em AM/CE, impressao_derivada; documento_url baixa esta impressão.'],
            ['caminho' => 'documento_original_url', 'tipo' => 'string', 'nulo' => true, 'descricao' => 'Em AM/CE, download autenticado do HTML original, sem emitir.'],
        ];
    }

    public function projetarResposta(array $dados): array
    {
        $r = ['versao' => 'v1', 'uf' => $dados['uf'] ?? null, 'status' => $dados['status'] ?? 'INDETERMINADO',
            'certidao_codigo' => $dados['certidao_codigo'] ?? null, 'emissao_data' => $this->dataIso($dados['emissao_data'] ?? null),
            'data_validade' => $this->dataIso($dados['data_validade'] ?? null), 'validade_calculada' => $dados['validade_calculada'] ?? null,
            'escopo' => $dados['escopo'] ?? null, 'situacao_origem' => $dados['situacao_origem'] ?? null,
            'mensagem' => $dados['mensagem'] ?? '', 'documento_url' => $dados['documento_url'] ?? null];
        $r += ['documento_formato_original' => $dados['documento_formato_original'] ?? null,
            'documento_pdf_tipo' => $dados['documento_pdf_tipo'] ?? null,
            'documento_original_url' => $dados['documento_original_url'] ?? null];

        return $r;
    }

    private function dataIso(mixed $data): ?string
    {
        if (! is_string($data)) {
            return null;
        }
        foreach (['Y-m-d', 'd/m/Y'] as $formato) {
            $d = \DateTimeImmutable::createFromFormat('!'.$formato, $data);
            if ($d && $d->format($formato) === $data) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '63112970000107', 'uf' => 'PB'];
    }

    public function exemploResposta(): array
    {
        return ['code' => 202, 'code_message' => 'Consulta aceita e em execução.',
            'data' => [['protocolo' => '123', 'estado' => 'processando', 'consultar_em' => '/v1/consultas/123']]];
    }

    public function notas(): array
    {
        return [['titulo' => 'Operação e manutenção', 'nivel' => 'atencao', 'paragrafos' => [
            'Orçar não emite. POST aceito inicia uma operação; GET acompanha e baixa sem emitir novamente.',
            'Gates fechados e abertura conjunta pendente. Integração em teste interno não comprova capacidade, disponibilidade ou equivalência de cobertura.',
        ]]];
    }
}
