<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteComercial;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Dto\SancaoCguConsultaV1;
use App\Services\Consultas\Dto\SancaoCguV1;
use App\Services\Consultas\Fontes\Concerns\AdotaComprovanteOficialCgu;
use App\Services\Consultas\Fontes\Concerns\SancaoPortalTransparencia;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;
use App\Services\Consultas\Manifesto\ManifestoCodigo;
use App\Services\Consultas\Manifesto\ManifestoFonte;

/**
 * Portal da Transparência — Acordos de Leniência (Lei Anticorrupção).
 *
 * Complementa o CNEP: lá está a punição aplicada, aqui o acordo firmado com a CGU. Presença é
 * fato relevante de integridade sem ser sanção — o veredito segue o vocabulário das listas
 * (`Positiva` = consta acordo) porque é o que `CertidaoBadge` sabe classificar, e o texto do
 * registro é que qualifica.
 *
 * PJ-only: acordo de leniência é firmado com pessoa jurídica.
 *
 * Contrato CONFIRMADO no smoke pago de 2026-07-29 (Novonor, ex-Odebrecht — `200`, R$ 0,24,
 * billable): `data[0]` = {cnpj, nome, orgao_sancionador, motivo, convenio, uf, sancoes} e `sancoes`
 * é lista de ESCALARES (`3 - ACORDO DE LENIÊNCIA – LEI 12.846/2013`). O comprovante do `200` é a
 * página de detalhe da sanção no portal — evidência forte, não a tela de busca.
 *
 * Provider STAGED por flip: `infosimples` (revenda, default) até a API oficial da CGU estar provada
 * em prod; então `CONSULTAS_LENIENCIA_PROVIDER=portal_transparencia`, reversível sem deploy.
 *
 * O shape descrito acima (`data[0]` = registro + `sancoes[]` de escalares, ver `SancaoPortalTransparencia`)
 * é o da **revenda InfoSimples**. Com `provider() === 'portal_transparencia'` o shape de origem é o
 * da API oficial da CGU (1 item = 1 acordo no `data[]` do topo; o alvo aparece dentro de `sancoes[]`)
 * — ver `PortalTransparenciaTradutor` e `docs/provedores/portal-transparencia/README.md` §4.
 */
class LenienciaFonte extends FonteListaInfoSimples implements FonteComercial, FonteSemComprovanteDaOrigem
{
    use AdotaComprovanteOficialCgu;
    use SancaoPortalTransparencia;

    public function chave(): string
    {
        return 'leniencia';
    }

    public function slug(): string
    {
        return 'portal-transparencia/leniencia';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.leniencia', 1.00);
    }

    public function provider(): string
    {
        return (string) config('consultas.leniencia_provider', 'infosimples');
    }

    /** Preserva o gate extra `validadaParaPublico()` nas DUAS pontas (fonte inteiramente nova). */
    public function pronta(): bool
    {
        if ($this->provider() === 'portal_transparencia') {
            $temChave = trim((string) config('consultas.providers.portal_transparencia.api_key', '')) !== '';

            return $temChave && $this->validadaParaPublico();
        }

        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    /** `sancoes` primeiro: é a chave que o smoke confirmou. O resto é hedge herdado. */
    protected function chavesLista(): array
    {
        return ['sancoes', 'acordos', 'registros', 'ocorrencias'];
    }

    /**
     * Ramo nativo: a API da CGU entrega 1 item = 1 acordo (`data[]` do topo), não um `data[0]`
     * com `sancoes[]` de escalares. `relacaoNoTopo()` roteia `normalizar()` para `mapearRelacaoTopo()`
     * e o `mapearSucesso()` do trait `SancaoPortalTransparencia` (revenda) fica inerte.
     */
    protected function relacaoNoTopo(): bool
    {
        return $this->provider() === 'portal_transparencia';
    }

    protected function tetoRegistrosOrigem(): ?int
    {
        return $this->provider() === 'portal_transparencia'
            ? (int) config('consultas.providers.portal_transparencia.max_registros', 2000)
            : null;
    }

    /**
     * Teto de PERSISTÊNCIA dos registros resumidos. No ramo nativo a varredura entrega a relação
     * inteira — persistir só 20 deixaria `registros` menor que `total_registros`/`mensagem` e
     * mentiria o "relação completa". Na revenda o herdado (20) basta.
     */
    protected function maxRegistros(): int
    {
        return $this->provider() === 'portal_transparencia'
            ? (int) config('consultas.providers.portal_transparencia.max_registros', 2000)
            : parent::maxRegistros();
    }

    /**
     * Ramo nativo: a API dá objeto estruturado, então o resumo é REAL (na revenda é `[]` de
     * propósito — a relação vem como lista de escalares e o que qualifica o registro chega no
     * nível do `data[0]`, onde `SancaoPortalTransparencia` faz o merge). Aliases já rotulados em
     * `ResultadoDetalhePresenter::blocoConsultaPublica()`.
     */
    protected function camposResumo(): array
    {
        if ($this->provider() === 'portal_transparencia') {
            return [
                'orgao_responsavel' => 'orgao_responsavel',
                'situacao' => 'situacao',
                'data_inicio' => 'data_inicio',
                'data_termino' => 'data_termino',
                'empresas' => 'empresas',
            ];
        }

        return [];
    }

    /**
     * A CGU não emite certidão por esta API — o comprovante é NOSSO, montado do bloco já
     * normalizado. Colunas do ramo nativo (na revenda `camposResumo()` é vazio e o `site_receipt`
     * cobre o documento); chave ausente em todos os registros não vira coluna.
     */
    public function colunasComprovante(): array
    {
        return [
            'orgao_responsavel' => 'Órgão responsável',
            'situacao' => 'Situação do acordo',
            'data_inicio' => 'Início',
            'data_termino' => 'Término',
            'empresas' => 'Empresas do acordo',
        ];
    }

    /**
     * Ramo nativo: leva a razão social do alvo (`data[0].cadastro_receita`, emitida pelo tradutor)
     * ao `nome` do bloco em `Positiva` — o mesmo que `RelacaoSancaoCgu` faz para CEIS/CNEP; sem
     * isto o "Nome" do card regride. Só roda no nativo (na revenda `relacaoNoTopo()` é `false`).
     */
    protected function mapearRelacaoTopo(array $raw): array
    {
        $bloco = parent::mapearRelacaoTopo($raw);
        $nome = trim((string) ($raw['data'][0]['cadastro_receita'] ?? ($raw['nome'] ?? '')));

        if (($bloco['status'] ?? null) === 'Positiva' && $nome !== '') {
            $bloco['nome'] = $nome;
        }

        return $bloco;
    }

    public function manifesto(): ManifestoFonte
    {
        return new ManifestoFonte(
            chave: $this->chave(),
            versao: 'v1',
            nomePublico: 'Acordos de Leniência (Lei Anticorrupção, Portal da Transparência/CGU)',
            orgao: 'Controladoria-Geral da União — CGU',
            descricao: 'Consulta os acordos de leniência firmados com a CGU (Lei 12.846/2013) por '
                .'CNPJ na API oficial de dados abertos do Portal da Transparência. A relação traz '
                .'1 acordo por item; o alvo consultado aparece entre as empresas do acordo.',
            jurisdicao: ['BR'],
            entradaDto: SancaoCguConsultaV1::class,
            saidaDto: SancaoCguV1::class,
            codigos: [
                new ManifestoCodigo(200, 'sucesso', 'veredito emitido (Negativa = nada consta; Positiva = constam N acordos)', estorna: false, retenta: false),
                new ManifestoCodigo(613, 'retry', 'API da CGU instável, 403/429 (rate-limit), timeout, chave ausente/401, ou varredura interrompida numa página > 1', estorna: true, retenta: true),
                new ManifestoCodigo(606, 'fatal', 'alvo sem CNPJ válido, ou registro devolvido não bate com o alvo — defeito nosso, nunca acusa o participante', estorna: true, retenta: false),
            ],
            marcadores: [
                'origem gratuita: a CGU não cobra; o preço cobre a automação e a varredura completa',
                'sem fallback: falha do caminho nativo vira retry sem cobrar',
                'PJ-only: acordo de leniência é firmado com pessoa jurídica',
                'sem certidão oficial: o comprovante é o print do motor',
            ],
            latenciaP50Segundos: config('consultas.providers.portal_transparencia.latencia_p50_s'),
            latenciaP95Segundos: config('consultas.providers.portal_transparencia.latencia_p95_s'),
            exemplo: 'tests/Fixtures/Consultas/portal-transparencia/leniencia-positivo.json',
        );
    }
}
