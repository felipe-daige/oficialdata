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
 * Portal da Transparência — CEIS (Empresas Inidôneas e Suspensas).
 *
 * O shape do envelope que esta fonte normaliza (ver trait `RelacaoSancaoCgu`) é o da **revenda
 * InfoSimples** (`provider() === 'infosimples'`, default). Com `provider() === 'portal_transparencia'`
 * o shape de origem é o da API oficial da CGU — ver `PortalTransparenciaTradutor` e
 * `docs/provedores/portal-transparencia/README.md` §4 (shapes medidos).
 */
class CeisFonte extends FonteListaInfoSimples implements FonteComercial, FonteSemComprovanteDaOrigem
{
    use AdotaComprovanteOficialCgu;
    use RelacaoSancaoCgu;

    public function chave(): string
    {
        return 'ceis';
    }

    public function slug(): string
    {
        return 'portal-transparencia/ceis';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.ceis', 1.00);
    }

    /**
     * De quem a sanção vem HOJE. Troca STAGED per-fonte: `infosimples` (revenda, default) até a
     * API oficial da CGU estar provada em prod; então `CONSULTAS_CEIS_PROVIDER=portal_transparencia`,
     * reversível sem deploy. `slug()` e `custoCreditos()` seguem válidos — o slug InfoSimples só é
     * usado enquanto este valor é `infosimples`. Contrato: `docs/provedores/portal-transparencia/README.md`.
     */
    public function provider(): string
    {
        return (string) config('consultas.ceis_provider', 'infosimples');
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
            nomePublico: 'CEIS — Cadastro de Empresas Inidôneas e Suspensas (Portal da Transparência/CGU)',
            orgao: 'Controladoria-Geral da União — CGU',
            descricao: 'Consulta o Cadastro de Empresas Inidôneas e Suspensas por CPF ou CNPJ na API '
                .'oficial de dados abertos do Portal da Transparência, varrendo todas as páginas da '
                .'relação de sanções vigentes.',
            jurisdicao: ['BR'],
            entradaDto: SancaoCguConsultaV1::class,
            saidaDto: SancaoCguV1::class,
            codigos: [
                new ManifestoCodigo(200, 'sucesso', 'veredito emitido (Negativa = nada consta; Positiva = constam N sanções)', estorna: false, retenta: false),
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
            exemplo: 'tests/Fixtures/Consultas/portal-transparencia/ceis-positivo.json',
        );
    }

    public function aceitaPessoa(): array
    {
        return $this->tiposPessoaComPfValidado();
    }

    /**
     * Alias => caminho no registro da origem. Os aliases são os que JÁ têm rótulo em
     * `ResultadoDetalhePresenter::blocoConsultaPublica()` — chave sem rótulo é descartada em
     * silêncio, e era o segundo modo de a sanção paga não chegar à tela.
     */
    protected function camposResumo(): array
    {
        return [
            // Nome que o ÓRGÃO informou, que nem sempre é a razão social atual (a Receita fica no
            // `nome` do bloco): é por ele que se reconhece a empresa no edital sancionador.
            'nome_informado' => 'nome_informado',
            'tipo' => 'sancao.tipo',
            'orgao_sancionador' => 'orgao_sancionador.nome',
            'uf' => 'orgao_sancionador.uf',
            'data_inicio' => 'sancao.inicio_data',
            'data_termino' => 'sancao.fim_data',
            'processo' => 'sancao.processo',
            'fundamentacao_legal' => 'sancao.fundamentacao_legal',
            'data_transito_julgado' => 'sancao.transito_julgado_data',
        ];
    }

    /**
     * A CGU não emite certidão por esta API — o comprovante é NOSSO, montado do bloco já
     * normalizado (`ProcessarConsultaJob` chama `arquivarEvidenciaNadaConsta` para os DOIS
     * desfechos). As colunas espelham `camposResumo()`: chave que não aparecer em nenhum registro
     * não vira coluna.
     */
    public function colunasComprovante(): array
    {
        return [
            'nome_informado' => 'Nome informado pelo órgão',
            'tipo' => 'Tipo de sanção',
            'orgao_sancionador' => 'Órgão sancionador',
            'uf' => 'UF',
            'data_inicio' => 'Início',
            'data_termino' => 'Término',
            'processo' => 'Processo',
            'fundamentacao_legal' => 'Fundamentação legal',
            'data_transito_julgado' => 'Trânsito em julgado',
        ];
    }
}
