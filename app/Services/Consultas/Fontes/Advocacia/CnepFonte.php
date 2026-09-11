<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteComercial;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Dto\SancaoCguConsultaV1;
use App\Services\Consultas\Dto\SancaoCguV1;
use App\Services\Consultas\Fontes\Concerns\AdotaComprovanteOficialCgu;
use App\Services\Consultas\Fontes\Concerns\RelacaoSancaoCgu;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;
use App\Services\Consultas\Manifesto\ManifestoCodigo;
use App\Services\Consultas\Manifesto\ManifestoFonte;

/**
 * Portal da Transparência — CNEP (Empresas Punidas, Lei Anticorrupção).
 *
 * O shape do envelope que esta fonte normaliza (ver trait `RelacaoSancaoCgu`) é o da **revenda
 * InfoSimples** (`provider() === 'infosimples'`, default). Com `provider() === 'portal_transparencia'`
 * o shape de origem é o da API oficial da CGU — ver `PortalTransparenciaTradutor` e
 * `docs/provedores/portal-transparencia/README.md` §4 (shapes medidos).
 */
class CnepFonte extends FonteListaInfoSimples implements FonteComercial, FonteSemComprovanteDaOrigem
{
    use AdotaComprovanteOficialCgu;
    use RelacaoSancaoCgu;

    public function chave(): string
    {
        return 'cnep';
    }

    public function slug(): string
    {
        return 'portal-transparencia/cnep';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cnep', 1.00);
    }

    /**
     * De quem a punição vem HOJE. Troca STAGED per-fonte: `infosimples` (revenda, default) até a
     * API oficial da CGU estar provada em prod; então `CONSULTAS_CNEP_PROVIDER=portal_transparencia`,
     * reversível sem deploy. `slug()` e `custoCreditos()` seguem válidos — o slug InfoSimples só é
     * usado enquanto este valor é `infosimples`. Contrato: `docs/provedores/portal-transparencia/README.md`.
     */
    public function provider(): string
    {
        return (string) config('consultas.cnep_provider', 'infosimples');
    }

    /**
     * O gate segue o provider ativo.
     * - `portal_transparencia`: basta a chave da API (`chave-api-dados`). Origem pública e gratuita.
     * - `infosimples` (default): o gate herdado (`infosimples_ativo` + token).
     */
    public function pronta(): bool
    {
        if ($this->provider() === 'portal_transparencia') {
            return trim((string) config('consultas.providers.portal_transparencia.api_key', '')) !== '';
        }

        return parent::pronta();
    }

    /**
     * Revenda InfoSimples: trunca em 15 sem paginar (ver `RelacaoSancaoCgu`). API oficial: pagina de
     * verdade — o teto passa a ser o nosso `max_registros`, e a relação só se declara incompleta se
     * a varredura o atingir.
     */
    protected function tetoRegistrosOrigem(): ?int
    {
        return $this->provider() === 'portal_transparencia'
            ? (int) config('consultas.providers.portal_transparencia.max_registros', 2000)
            : 15;
    }

    /**
     * Teto de PERSISTÊNCIA dos registros resumidos. No ramo nativo a varredura entrega a relação
     * inteira — persistir só 20 deixaria `registros` menor que `total_registros`/`mensagem` e
     * mentiria o "relação completa". Na revenda o herdado (20) basta: a origem trunca em 15.
     */
    protected function maxRegistros(): int
    {
        return $this->provider() === 'portal_transparencia'
            ? (int) config('consultas.providers.portal_transparencia.max_registros', 2000)
            : parent::maxRegistros();
    }

    /**
     * Declaração comercial (playbook Fase 9). Vale para o ramo `portal_transparencia`; a InfoSimples
     * é fallback legado por flip e antecede o contrato tipado.
     *
     * Borda por AUSÊNCIA: não implementa `FonteNaoIdempotente` — reconsultar a CGU é grátis e
     * idempotente (a base atualiza 1×/dia). `latencia*` fica `null` até o 1º lote real
     * (`PORTAL_TRANSPARENCIA_LATENCIA_P50_S`/`_P95_S` preenchem sem deploy).
     */
    public function manifesto(): ManifestoFonte
    {
        return new ManifestoFonte(
            chave: $this->chave(),
            versao: 'v1',
            nomePublico: 'CNEP — Cadastro Nacional de Empresas Punidas (Lei Anticorrupção, Portal da Transparência/CGU)',
            orgao: 'Controladoria-Geral da União — CGU',
            descricao: 'Consulta o Cadastro Nacional de Empresas Punidas pela Lei 12.846/2013 (Lei '
                .'Anticorrupção) por CPF ou CNPJ na API oficial de dados abertos do Portal da '
                .'Transparência, varrendo todas as páginas da relação de punições vigentes.',
            jurisdicao: ['BR'],
            entradaDto: SancaoCguConsultaV1::class,
            saidaDto: SancaoCguV1::class,
            codigos: [
                new ManifestoCodigo(200, 'sucesso', 'veredito emitido (Negativa = nada consta; Positiva = constam N punições)', estorna: false, retenta: false),
                new ManifestoCodigo(613, 'retry', 'API da CGU instável, 403/429 (rate-limit), timeout, chave ausente/401, ou varredura interrompida numa página > 1', estorna: true, retenta: true),
                new ManifestoCodigo(606, 'fatal', 'alvo sem CPF/CNPJ válido, ou registro devolvido não bate com o alvo (a API não valida entrada) — defeito nosso, nunca acusa o participante', estorna: true, retenta: false),
            ],
            marcadores: [
                'origem gratuita: a CGU não cobra; o preço cobre a automação e a varredura completa de páginas',
                'sem fallback: falha do caminho nativo vira retry sem cobrar — não compõe a InfoSimples',
                'relação completa: varre todas as páginas; no teto de segurança marca "constam pelo menos N"',
                'sem certidão oficial: a CGU não emite certidão por esta API; o comprovante é o print do motor',
            ],
            latenciaP50Segundos: config('consultas.providers.portal_transparencia.latencia_p50_s'),
            latenciaP95Segundos: config('consultas.providers.portal_transparencia.latencia_p95_s'),
            exemplo: 'tests/Fixtures/Consultas/portal-transparencia/cnep-positivo.json',
        );
    }

    public function aceitaPessoa(): array
    {
        return $this->tiposPessoaComPfValidado();
    }

    /**
     * Endpoint-irmão do CEIS, mesmo shape — ver `RelacaoSancaoCgu`. Confirmado no smoke pago de
     * 2026-09-02 (CNPJ 10.435.582/0001-92, 10 punições da Lei Anticorrupção): `data_count = 10`,
     * `data[]` com uma punição por item e o mesmo `sancao{}`/`orgao_sancionador{}` do CEIS.
     *
     * `fim_data` volta `**` em multa e publicação extraordinária — punição sem prazo de fim, não
     * campo perdido. O filtro de placeholder do trait tira a linha "Término: **" do card.
     */
    protected function camposResumo(): array
    {
        return [
            'nome_informado' => 'nome_informado',
            'tipo' => 'sancao.tipo',
            'orgao_sancionador' => 'orgao_sancionador.nome',
            'uf' => 'orgao_sancionador.uf',
            'data_inicio' => 'sancao.inicio_data',
            'data_termino' => 'sancao.fim_data',
            'processo' => 'sancao.processo',
            'fundamentacao_legal' => 'sancao.fundamentacao_legal',
            'valor_multa' => 'sancao.valor_multa',
        ];
    }

    /**
     * A CGU não emite certidão por esta API — o comprovante é NOSSO, montado do bloco já
     * normalizado. Colunas espelham `camposResumo()`; chave ausente em todos os registros não vira
     * coluna.
     */
    public function colunasComprovante(): array
    {
        return [
            'nome_informado' => 'Nome informado pelo órgão',
            'tipo' => 'Tipo de punição',
            'orgao_sancionador' => 'Órgão sancionador',
            'uf' => 'UF',
            'data_inicio' => 'Início',
            'data_termino' => 'Término',
            'processo' => 'Processo',
            'fundamentacao_legal' => 'Fundamentação legal',
            'valor_multa' => 'Valor da multa',
        ];
    }
}
