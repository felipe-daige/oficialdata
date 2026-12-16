<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

class SubscriptionPlanSeeder extends Seeder
{
    /**
     * Fonte da composição comercial. Editável no painel admin (`/app/admin/planos`);
     * aqui é o seed canônico — o mesmo array alimenta os fallbacks em memória do
     * `SubscriptionPlan::free()` e `::allActive()` quando a tabela está vazia.
     *
     * **Escada 2026-10** (`docs/comercial/precos-planos/README.md`): `codigo` é
     * reaproveitado dos tiers antigos (é a chave de `capabilities`, dos gates de
     * entitlement, de `config('arquivos.quota_por_plano_mb.*')` e dos
     * `preapproval_plan` já criados no Mercado Pago), mas `nome`, preço e cotas são
     * novos — quem exibe plano lê `nome`, quem decide permissão lê `codigo`, e os dois
     * não precisam concordar.
     *
     * Cota substitui saldo incluso: os quatro planos pagos zeram `creditos_inclusos` e
     * passam a declarar `consultas_inclusas_mes`, `certidoes_inclusas_mes`,
     * `processos_monitorados_inclusos` e `oabs_monitoradas` — o incluso do plano é
     * contado em uso, não em R$ pré-carregado. `margem_avulsa` (desconto % sobre o Gratuito, piso de custo + 20%; vem de `config('planos.escada.*.desconto')`, o mesmo % dos relatórios — 15/30/50/80 desde 2026-10-14, era 10/20/40/80)
     * precifica o que passa da cota; `api_tokens` agora é gate de tier (fora do
     * Essencial) em vez de disponível a partir dele.
     *
     * `enterprise` é o plano do TRIAL (`config('trial.plano_codigo')`), não um tier à
     * venda: sai da vitrine (`is_active => false`, fora de `SubscriptionPlan::allActive()`)
     * mas continua resolvível por `codigo` para quem já está nele — o teto de OAB do
     * trial (`oabs_monitoradas => 3`) é lido pelo plano EFETIVO, trial-aware.
     *
     * - **Clearance em lote é de todos**, inclusive Free: a chamada externa é a mesma
     *   da busca avulsa (R$ 0,26) e já é paga por documento. Gatear o lote só empurrava
     *   volume pro caminho unitário, sem receita nova.
     * - O wedge do Essencial → Profissional é analítico (BI completo, XLSX, retenção
     *   ilimitada, histórico de score), não operacional: nada que o cliente já paga por
     *   uso é bloqueado por tier.
     * - `desconto_pct` é o incentivo dos tiers caros: percentual sobre consultas avulsas
     *   e mensalidades de monitoramento. **Nunca** incide sobre fonte de repasse
     *   (`FontePrecoDinamico` — matrícula/certidão registral), onde o preço é emolumento
     *   de cartório e o desconto sairia do nosso caixa.
     * - `margem_onr_pct` (2026-08-21) é a margem sobre repasse ONR (emolumento de cartório/pesquisa
     *   prévia + custo de API), eixo PRÓPRIO e separado do `desconto_pct`, escalonada por `codigo`
     *   do mais barato ao mais caro: 25% nos tiers de entrada, descendo até 0% no `corporativo`.
     *   Zero no topo é decisão comercial explícita: o tier paga o emolumento do cartório pelo
     *   custo real, sem nada nosso por cima — o dinheiro vem da assinatura. Substitui a margem fixa
     *   global (60% flat / R$20 por documento) que existia antes — repasse não cabia em desconto
     *   percentual genérico (`EntitlementService::descontoPercentual` nunca incide em
     *   `FontePrecoDinamico`), então ganhou escada própria. Lido por `MargemOnrResolver`.
     * - `preco_avulsa_infosimples` (2026-08-22, escada real desde 2026-09-14 — D21) é o preço FIXO
     *   por plano das fontes avulsas InfoSimples da vitrine (`CatalogoFontesAvulsas`) — eixo
     *   PRÓPRIO, substitui `desconto_pct` só para esta categoria (todos os tiers levam valor
     *   explícito). `corporativo` declara valor aqui mas nunca o paga: está em
     *   `advocacia.planos_ao_custo`, que vence e cobra o repasse medido — o valor da capability é
     *   só o fallback conservador se a lista for esvaziada. Piso simétrico no CUSTO
     *   (`CatalogoFontesAvulsas::precoFixoPlanoPara`, D20): nenhum tier vende abaixo do que a fonte
     *   custa, mesmo com a escada baixando no topo.
     *   Exclui fonte de repasse (`FontePrecoDinamico`, mesma exclusão do `margem_onr_pct`) e
     *   `vinculos_societarios` (provedor Direct Data, não InfoSimples — `config('advocacia.preco_plano_excecoes')`).
     *   Lido por `PrecoAvulsaInfosimplesResolver`.
     * - `fontes_inclusas` (2026-08-23) lista, por CHAVE, as fontes que o plano dá a preço ZERO —
     *   vence preço fixo, `fonte_precos` e tabela. Só o `corporativo` usa hoje, com
     *   `participacao_societaria` (CPF → empresas em que é sócio): ela sai do dump da RFB carregado
     *   aqui dentro (`rfb:socios-sync`, ~28 mi de linhas), custo marginal ZERO. Desde 2026-09-01,
     *   inclui também todas as cinco fontes da ponte Telegram/Skynet: `investigativa_cpf`,
     *   `busca_cpf_por_nome`, `titular_telefone`, `titular_email` e `confirmacao_veicular`.
     *   Desde 2026-09-02 a lista é TODA fonte de robô/integração própria — as seis do e-SAJ, as
     *   três do contêiner de RPA (TJMG cível e criminal) e as cinco de HTTP direto (CETESB
     *   ×2, SIAM, CND municipal e CND estadual de MG), mais `cnd_federal` (2026-09-04). Desde
     *   2026-09-05 inclui também `cndt` (voltou — provider staged, mesmo padrão do TCU abaixo,
     *   risco de rollback aceito pelo Felipe) e as 4 fontes do pacote TCU/CEAF
     *   (`certidao_tcu`, `tcu_cni_inidoneo`, `tcu_cni_inabilitado`, `ceaf` — ver
     *   `docs/plataforma/camada-consultas/fontes-sancao-caminho-proprio.md`). O critério é a
     *   FATURA: fonte sem provedor cobrando por chamada não tem por que ser cobrada de quem já
     *   paga a assinatura do topo.
     *   ⚠️ A API é outro canal e não segue esta lista — lá vale `config('api.preco_consulta')`,
     *   R$ 0,15 para todo plano (ver `CatalogoFontesAvulsas::precoDe`).
     *   Precisou ser eixo próprio porque `preco_avulsa_infosimples` é UM número para a categoria
     *   inteira: zerá-lo daria TODAS as avulsas de graça, não só as fontes escolhidas.
     *   🔴 Fonte de repasse (`FontePrecoDinamico`) é recusada mesmo se listada — emolumento de
     *   cartório incluso sairia do nosso caixa. Lido por `FontesInclusasResolver`.
     * - `preco_varredura_processo` (2026-08-22) é o preço FIXO por plano da VARREDURA de
     *   monitoramento processual (`PrecoMonitoramento::porVarreduraDe`) — 3ª aplicação do mesmo
     *   padrão, MESMA escada de `preco_avulsa_infosimples` por `codigo`, do mais barato ao mais
     *   caro. Substitui `desconto_pct` só aqui (não soma). Custo real R$0,20/varredura — margem
     *   50% a 80% em todo degrau. `por_varredura` (config, R$0,60) continua sendo só o preço de
     *   TABELA/referência, não o cobrado.
     */
    public function run(): void
    {
        foreach ($this->definitions() as $def) {
            SubscriptionPlan::updateOrCreate(['codigo' => $def['codigo']], $def);
        }
    }

    /** @return array<int, array<string, mixed>> */
    public static function definitions(): array
    {
        $planos = [
            [
                'codigo' => 'free', 'nome' => 'Gratuito', 'ordem' => 1,
                'preco_mensal_centavos' => 0, 'preco_anual_centavos' => 0,
                'creditos_inclusos' => 0, 'faixa_slug' => 'base',
                'limite_clientes' => null, 'limite_cnpjs_monitorados' => 1,
                'frequencia_padrao_dias' => 30, 'profundidade_auto_monitor' => 'cadastral',
                'assentos_inclusos' => 1, 'preco_assento_extra_centavos' => 0,
                'rollover_cap_multiplicador' => 1, 'is_active' => true,
                'capabilities' => [
                    'bi' => 'basico', 'export' => [], 'pdf_executivo' => true,
                    'api_tokens' => false,
                    'clearance_lote' => true, 'clearance_full' => false,
                    'score_historico' => false, 'retencao_meses' => 6,
                    'frequencia_minima_dias' => 30,
                    'armazenamento_mb' => 250,
                    'agenda_ics' => false, 'desconto_pct' => 0, 'margem_onr_pct' => 25,
                    'preco_avulsa_infosimples' => 1.00, 'preco_varredura_processo' => 1.00,
                    // 1 OAB só de ALERTAS no Gratuito (2026-10-08, era 0): intimações do DJEN (API
                    // pública, R$ 0), sem a busca da carteira nos tribunais, que gasta captcha. A
                    // carteira, os estados e a 2ª OAB são dos planos pagos.
                    'oabs_monitoradas' => 1,
                    'oab_somente_alertas' => true,
                    // Monitoramento de processo por MÊS (2026-10-08 no Gratuito, 2026-10-31 em toda
                    // a escada): R$ 1,10 a cada 30 dias por processo, sem cota inclusa — o Gratuito
                    // é isca, não degrau. Era R$ 4,90, preço de uma unidade que o mercado não vende.
                    // A consulta única segue avulsa (`preco_varredura_processo`).
                    // Regra do número: `PrecoMonitoramento` §escada.
                    'preco_mensal_processo' => 1.10,
                ],
            ],
            [
                'codigo' => 'essencial', 'nome' => 'Essencial', 'ordem' => 2,
                'preco_mensal_centavos' => 4900, 'preco_anual_centavos' => 58800,
                'creditos_inclusos' => 0, 'faixa_slug' => 'base',
                'limite_clientes' => null, 'limite_cnpjs_monitorados' => null,
                // Semanal, não diário (2026-08-20): o Essencial é o degrau de entrada pago, e a
                // CADÊNCIA passou a ser o que separa ele do Pro. O padrão acompanha o mínimo —
                // default mais rápido que o próprio teto seria uma promessa que o gate recusa.
                'frequencia_padrao_dias' => 1, 'profundidade_auto_monitor' => 'due_diligence',
                'assentos_inclusos' => 1, 'preco_assento_extra_centavos' => 3900,
                'rollover_cap_multiplicador' => 1, 'is_active' => true,
                'capabilities' => [
                    'bi' => 'completo', 'export' => ['csv', 'excel'], 'pdf_executivo' => true,
                    // Escada 2026-10: API só a partir do Pro — Essencial perde o token próprio.
                    'api_tokens' => false,
                    'clearance_lote' => true, 'clearance_full' => false,
                    'score_historico' => true, 'retencao_meses' => null,
                    'frequencia_minima_dias' => 1,
                    'armazenamento_mb' => 5120,
                    'agenda_ics' => true, 'desconto_pct' => 5, 'margem_onr_pct' => 25,
                    'preco_avulsa_infosimples' => 0.80, 'preco_varredura_processo' => 1.00,
                    // Cotas mensais (escada 2026-10 §3) — substituem o saldo incluso.
                    'consultas_inclusas_mes' => 10,
                    'certidoes_inclusas_mes' => 10,
                    // Cesta "Protesto e dívida ativa" (repasse 2026-10-08): `advocacia.cesta_protesto_divida`.
                    'protesto_divida_inclusas_mes' => 5,
                    // 🔴 A cota de processos NÃO se declara aqui: ela mora em
                    // `planos.escada.essencial.processos` e entra por `array_replace` no fim deste
                    // método (`EscadaPlanos::capabilities`). Escrever o número nos dois lugares foi
                    // o que deixou 10/25/60/150 no seeder enquanto a produção rodava com 0.
                    // Monitoramento por processo/mês (2026-10-31): R$ 1,05 acima dos 5 inclusos.
                    'preco_mensal_processo' => 1.05,
                    'oabs_monitoradas' => 1,
                    'reunioes' => false,
                ],
            ],
            [
                'codigo' => 'profissional', 'nome' => 'Profissional', 'ordem' => 3,
                'preco_mensal_centavos' => 10900, 'preco_anual_centavos' => 130800,
                'creditos_inclusos' => 0, 'faixa_slug' => 'x',
                'limite_clientes' => null, 'limite_cnpjs_monitorados' => null,
                'frequencia_padrao_dias' => 1, 'profundidade_auto_monitor' => 'due_diligence',
                'assentos_inclusos' => 3, 'preco_assento_extra_centavos' => 3900,
                'rollover_cap_multiplicador' => 1, 'is_active' => true,
                'capabilities' => [
                    'bi' => 'completo', 'export' => ['csv', 'excel', 'api'], 'pdf_executivo' => true,
                    'api_tokens' => true,
                    'clearance_lote' => true, 'clearance_full' => true,
                    'score_historico' => true, 'retencao_meses' => null,
                    'frequencia_minima_dias' => 1,
                    'armazenamento_mb' => 15360,
                    'agenda_ics' => true, 'desconto_pct' => 12, 'margem_onr_pct' => 15,
                    'preco_avulsa_infosimples' => 0.60, 'preco_varredura_processo' => 0.80,
                    'consultas_inclusas_mes' => 20,
                    'certidoes_inclusas_mes' => 20,
                    // Cesta "Protesto e dívida ativa" (repasse 2026-10-08): `advocacia.cesta_protesto_divida`.
                    'protesto_divida_inclusas_mes' => 10,
                    // Cota em `planos.escada.profissional.processos` (15), não aqui.
                    'preco_mensal_processo' => 0.95,
                    'oabs_monitoradas' => 3,
                    'reunioes' => false,
                ],
            ],
            [
                'codigo' => 'escritorio', 'nome' => 'Escritório', 'ordem' => 4,
                'preco_mensal_centavos' => 29700, 'preco_anual_centavos' => 356400,
                'creditos_inclusos' => 0, 'faixa_slug' => 'y',
                'limite_clientes' => null, 'limite_cnpjs_monitorados' => null,
                'frequencia_padrao_dias' => 1, 'profundidade_auto_monitor' => 'due_diligence',
                'assentos_inclusos' => 5, 'preco_assento_extra_centavos' => 3900,
                'rollover_cap_multiplicador' => 1, 'is_active' => true,
                'capabilities' => [
                    'bi' => 'completo', 'export' => ['csv', 'excel', 'api'], 'pdf_executivo' => true,
                    'api_tokens' => true,
                    'clearance_lote' => true, 'clearance_full' => true,
                    'score_historico' => true, 'retencao_meses' => null,
                    'frequencia_minima_dias' => 1,
                    'armazenamento_mb' => 51200,
                    'agenda_ics' => true, 'desconto_pct' => 18, 'margem_onr_pct' => 10,
                    'preco_avulsa_infosimples' => 0.40, 'preco_varredura_processo' => 0.60,
                    'consultas_inclusas_mes' => 60,
                    'certidoes_inclusas_mes' => 60,
                    // Cesta "Protesto e dívida ativa" (repasse 2026-10-08): `advocacia.cesta_protesto_divida`.
                    'protesto_divida_inclusas_mes' => 25,
                    // Cota em `planos.escada.escritorio.processos` (40), não aqui.
                    'preco_mensal_processo' => 0.80,
                    'oabs_monitoradas' => 5, // 2026-10-08: OAB acompanha os usuários (era 10).
                    'reunioes' => false,
                ],
            ],
            [
                'codigo' => 'corporativo', 'nome' => 'Comercial', 'ordem' => 5,
                'preco_mensal_centavos' => 89900, 'preco_anual_centavos' => 1078800,
                'creditos_inclusos' => 0, 'faixa_slug' => 'z',
                'limite_clientes' => null, 'limite_cnpjs_monitorados' => null,
                'frequencia_padrao_dias' => 1, 'profundidade_auto_monitor' => 'due_diligence',
                'assentos_inclusos' => 9999, 'preco_assento_extra_centavos' => 3900,
                'rollover_cap_multiplicador' => 1, 'is_active' => true,
                'capabilities' => [
                    'bi' => 'completo', 'export' => ['csv', 'excel', 'api'], 'pdf_executivo' => true,
                    'api_tokens' => true,
                    'clearance_lote' => true, 'clearance_full' => true,
                    'score_historico' => true, 'retencao_meses' => null,
                    'frequencia_minima_dias' => 1,
                    'armazenamento_mb' => 204800,
                    'agenda_ics' => true, 'desconto_pct' => 25, 'margem_onr_pct' => 5,
                    'preco_avulsa_infosimples' => 0.40, 'preco_varredura_processo' => 0.40,
                    'consultas_inclusas_mes' => 200,
                    'certidoes_inclusas_mes' => 200,
                    // Cesta "Protesto e dívida ativa" (repasse 2026-10-08): `advocacia.cesta_protesto_divida`.
                    'protesto_divida_inclusas_mes' => 100,
                    // Cota em `planos.escada.corporativo.processos` (100), não aqui.
                    // R$ 0,65 é o degrau mais barato da escada, e é ELE quem define
                    // `PrecoMonitoramento::ORCAMENTO_LEITURA_MES` — o freio de cadência vale igual
                    // em todo plano para que este não venda abaixo do custo.
                    'preco_mensal_processo' => 0.65,
                    'oabs_monitoradas' => 10, // 2026-10-08: teto final aprovado para o Comercial.
                    'reunioes' => true,
                    // Gratuidades condicionadas a fonte própria sem custo e não sensível. Desceram do topo
                    // (`enterprise`) na cascata de 2026-09-14 (D2), itens e comentários intactos.
                    'fontes_inclusas' => [
                        'participacao_societaria',
                        // e-SAJ lido direto do portal público — origem R$ 0,00.
                        'tjsp_esaj_primeiro_grau',
                        'tjsp_esaj_segundo_grau',
                        'tjal_esaj_primeiro_grau',
                        'tjce_esaj_primeiro_grau',
                        'tjac_esaj_primeiro_grau',
                        'tjam_esaj_primeiro_grau',
                        // Robôs do contêiner de RPA (TJMG/RUPE).
                        //
                        // 🔴 A `cndt` SAIU daqui em 2026-09-02 (provider troca por env,
                        // `CONSULTAS_CNDT_PROVIDER`, staged) e VOLTOU em 2026-09-05: decisão do
                        // Felipe de aceitar o mesmo risco que `certidao_tcu`/`ceaf` abaixo — se
                        // algum dia o flip reverter pra InfoSimples, ela volta a custar R$ 0,24 por
                        // chamada faturada a zero até alguém perceber. Aceito conscientemente
                        // porque as 5 (`cndt`, `certidao_tcu`, `tcu_cni_inidoneo`,
                        // `tcu_cni_inabilitado`, `ceaf`) já rodam com integração NOSSA em produção
                        // hoje — a política do Corporativo é "assinatura paga a fatura de quem é
                        // nosso", e reverter um provider staged é evento raro e visível (a origem
                        // some do ar antes de alguém trocar a env de volta).
                        'cndt',
                        'certidao_tjmg_civel',
                        'certidao_tjmg_criminal',
                        // Integração própria por HTTP direto, sem provedor no caminho.
                        'cetesb_licenciamento',
                        'cetesb_areas_contaminadas',
                        'siam_processos',
                        'cnd_municipal_direta',
                        'cnd_estadual_direta_mg',
                        // 🔴 CND Federal pelo robô próprio (2026-09-04). A chave é a de VENDA
                        // (`cnd_federal`), NÃO a do caminho de execução (`cnd_federal_direta`).
                        //
                        // A precificação acontece ANTES de o `CaminhoDiretoResolver` trocar a
                        // instância: a vitrine e o `precificar()` só conhecem `cnd_federal`, que é
                        // o que o cliente compra. Listar `cnd_federal_direta` aqui não zera preço
                        // nenhum — foi o erro cometido na primeira tentativa, e ele só apareceu
                        // quando o Felipe olhou a tela e viu "R$ 1,00 R$ 0,30/alvo" onde deveria
                        // estar grátis. Chave de execução nunca chega à loja.
                        //
                        // ⚠️ Difere das outras inclusas num ponto, e a diferença foi decidida com
                        // o número na mão: ela cai no fallback pago em ~2 de 10 (medido, 8/10 de
                        // entrega própria em 2026-09-04), então essas 2 custam R$ 0,30 e são
                        // faturadas a zero — a mesma armadilha que tirou a `cndt` desta lista. A
                        // escala é que muda: num Corporativo que faça 100 CNDs/mês, são R$ 6
                        // contra R$ 3.000 de assinatura. Decisão do Felipe em 2026-09-04.
                        //
                        // ⚠️ Se a taxa do robô CAIR (origem endurecer o captcha, contêiner amd64
                        // sair do ar), o custo sobe sem nada avisar — no limite, 10 de 10 pagas e
                        // faturadas a zero. `RfbCertidoesProvider` marca a via em
                        // `raw['via'] = 'infosimples'`: é por ali que se mede quantas precisaram do
                        // caminho pago antes de a conta doer.
                        'cnd_federal',
                        // TCU (2026-09-05): API pública SEM AUTENTICAÇÃO, custo de provedor R$ 0.
                        // `provider()` das 3 troca por env (`CONSULTAS_{CERTIDAO_TCU,
                        // TCU_CNI_INIDONEO,TCU_CNI_INABILITADO}_PROVIDER`, staged, default
                        // `infosimples`) — mesmo risco de rollback silencioso que a `cndt` acima;
                        // aceito pelo mesmo motivo (ver comentário da `cndt`).
                        'certidao_tcu',
                        'tcu_cni_inidoneo',
                        'tcu_cni_inabilitado',
                        // CEAF (2026-09-05): 5ª fonte da família Portal da Transparência/CGU
                        // (`provider() === 'portal_transparencia'`). Mesmo risco de flip staged
                        // que `cndt`/TCU acima.
                        'ceaf',
                    ],
                ],
            ],
            [
                'codigo' => 'enterprise', 'nome' => 'Corporativo', 'ordem' => 6,
                'preco_mensal_centavos' => 300000, 'preco_anual_centavos' => 3000000,
                'creditos_inclusos' => 400.00, 'faixa_slug' => 'z',
                'limite_clientes' => null, 'limite_cnpjs_monitorados' => null,
                'frequencia_padrao_dias' => 1, 'profundidade_auto_monitor' => 'due_diligence',
                // Assentos ilimitados (D9) = 9999, não `null`: `AccountService` e `AddonService` fazem
                // aritmética com o campo (`max(1, (int) $plan->assentos_inclusos + $extras)`), e
                // `null` viraria 0 no cast. `MatrizPlanos` já exibe `>= 9999` como "Sob medida".
                'assentos_inclusos' => 9999, 'preco_assento_extra_centavos' => 3900,
                // Escada 2026-10: fora da vitrine (`SubscriptionPlan::allActive()` não lista mais
                // `enterprise`) — é o plano do trial (`config('trial.plano_codigo')`), não um tier
                // à venda. A linha fica para quem já está nela e para o motor trial-aware resolver.
                'rollover_cap_multiplicador' => 1, 'is_active' => false,
                'capabilities' => [
                    'bi' => 'completo', 'export' => ['csv', 'excel', 'api'], 'pdf_executivo' => true,
                    'api_tokens' => true,
                    'clearance_lote' => true, 'clearance_full' => true,
                    'score_historico' => true, 'retencao_meses' => null,
                    'frequencia_minima_dias' => 1,
                    'armazenamento_mb' => 1024 * 1024,
                    'agenda_ics' => true, 'desconto_pct' => 25, 'margem_onr_pct' => 0,
                    'preco_avulsa_infosimples' => 0.40, 'preco_varredura_processo' => 0.00,
                    // Franquias do topo (D13, D16). Só este tier declara — capability ausente é
                    // "sem franquia", nunca "ilimitado". A de consultas é em unidades COM PESO
                    // (`App\Support\Consultas\PesoConsulta`); a de processos conta
                    // `processos.monitorado`, porque a varredura agrupa processos por chamada.
                    'consultas_inclusas_mes' => 3000,
                    'processos_monitorados_inclusos' => 100,
                    // Teto de OAB do trial (escada 2026-10): `oabsMonitoradasInclusas` lê o plano
                    // EFETIVO (trial-aware), então quem está no trial experimenta 3 OABs.
                    'oabs_monitoradas' => 3,
                    // Sem `fontes_inclusas` de propósito: a gratuidade do topo vem da CORTESIA
                    // (`CatalogoFontesAvulsas::regraComercial()`), não de lista. `fontesInclusas()`
                    // filtra por `permiteGratuidade()`, que exige custo ZERO — fonte InfoSimples
                    // custa mais que isso e seria descartada em silêncio. A lista que vivia aqui
                    // desceu para o `corporativo` (Comercial) na cascata de 2026-09-14 (D2).
                ],
            ],
        ];
        foreach ($planos as &$plano) {
            $oferta = \App\Support\Planos\EscadaPlanos::oferta($plano['codigo']);
            if (is_array($oferta)) {
                $plano['capabilities'] = array_replace($plano['capabilities'], \App\Support\Planos\EscadaPlanos::capabilities($oferta));
                // Mesmo % das extras e dos relatórios (`planos.escada.*.desconto`, 2026-10-14).
                // ⚠️ Com a cota diária (08/12/2026) a CONSULTA ignora esta margem (revenda pelo preço
                // do Gratuito, `CatalogoFontesAvulsas::regraComercial`), mas ela continua gravada:
                // relatórios e a Ficha a leem e ficam fora desta mudança.
                $plano['capabilities']['margem_avulsa'] = ['tipo' => 'desconto', 'valor' => (int) $oferta['desconto']];
            }
            // Comercial a R$ 599 com a cota diária (Felipe, 08/12/2026; era R$ 899).
            if ($plano['codigo'] === 'corporativo') {
                $plano['preco_mensal_centavos'] = (int) config('planos.cota_diaria.mensal_corporativo', 59900);
                $plano['preco_anual_centavos'] = $plano['preco_mensal_centavos'] * 12;
            }
        }
        unset($plano);

        $free = collect($planos)->firstWhere('codigo', 'free');
        foreach ((array) config('planos.investigativos', []) as $codigo => $o) {
            $planos[] = [
                'codigo' => $codigo, 'nome' => $o['nome'], 'ordem' => (int) $o['ordem'],
                'preco_mensal_centavos' => (int) $o['mensal'], 'preco_anual_centavos' => (int) $o['mensal'] * 12,
                'creditos_inclusos' => 0, 'faixa_slug' => 'base',
                'limite_clientes' => null, 'limite_cnpjs_monitorados' => $free['limite_cnpjs_monitorados'],
                'frequencia_padrao_dias' => $free['frequencia_padrao_dias'], 'profundidade_auto_monitor' => $free['profundidade_auto_monitor'],
                'assentos_inclusos' => (int) $o['assentos'], 'preco_assento_extra_centavos' => 3900,
                'rollover_cap_multiplicador' => 1, 'is_active' => true,
                // Investigativo = Gratuito + cotas investigativas + descontos de consultas e relatórios.
                'capabilities' => array_replace($free['capabilities'], [
                    'categoria' => \App\Models\SubscriptionPlan::CATEGORIA_INVESTIGATIVO,
                    'localizacao_inclusas_mes' => ($o['localizacao'] ?? null) === null ? null : (int) $o['localizacao'],
                    // Cota diária de localização (08/12/2026): 5 e 15 por dia.
                    'localizacao_inclusas_dia' => ($o['localizacao_dia'] ?? null) === null ? null : (int) $o['localizacao_dia'],
                    'localizacao_ilimitada' => $o['teto_dia'] !== null,
                    'localizacao_teto_dia' => $o['teto_dia'] === null ? null : (int) $o['teto_dia'],
                    'credito_inclusas_mes' => (int) $o['credito'],
                    'desconto_relatorios_pct' => (int) $o['desconto'],
                    'margem_avulsa' => ['tipo' => 'desconto', 'valor' => (int) $o['desconto_consultas']],
                ]),
            ];
        }

        // Integrador: Gratuito + mensalidade sem crédito de saldo + taxa de atacado do
        // cartório. Sem cota ordinária de propósito — o que ele compra é o preço do ato, e a cota
        // é o que faria `degrauCartorio` pôr o cartório na franquia por outra taxa.
        foreach ((array) config('planos.integradores', []) as $codigo => $o) {
            $planos[] = [
                'codigo' => $codigo, 'nome' => $o['nome'], 'ordem' => (int) $o['ordem'],
                'preco_mensal_centavos' => (int) $o['mensal'], 'preco_anual_centavos' => (int) $o['mensal'] * 12,
                // Sem crédito de volta desde 31/10/2026: a mensalidade é receita, não adiantamento.
                'creditos_inclusos' => 0.0, 'faixa_slug' => 'base',
                'limite_clientes' => null, 'limite_cnpjs_monitorados' => $free['limite_cnpjs_monitorados'],
                'frequencia_padrao_dias' => $free['frequencia_padrao_dias'], 'profundidade_auto_monitor' => $free['profundidade_auto_monitor'],
                'assentos_inclusos' => (int) $o['assentos'], 'preco_assento_extra_centavos' => 3900,
                // Sem saldo incluso, o rollover fica zerado.
                // Fora da venda desde 07/12/2026 (Felipe): o desconto por volume no mês ocupa o lugar.
                // Inativo = fora da vitrine e do checkout; a assinatura existente segue por `codigo`.
                'rollover_cap_multiplicador' => (float) $o['rollover'], 'is_active' => false,
                'capabilities' => array_replace($free['capabilities'], [
                    'categoria' => \App\Models\SubscriptionPlan::CATEGORIA_INTEGRADOR,
                    // O plano É o acesso à API (2026-10-30): sem isto a matriz comparativa
                    // anunciaria "sem integração por API" no plano que só serve para integrar.
                    'api_tokens' => true,
                ]),
            ];
        }

        // Ficha do Imóvel: `creditos_inclusos` é o crédito do mês, mas ele entra como crédito que
        // não paga cartório ({@see \App\Services\Ficha\AssinaturaFicha::concederCredito}), nunca
        // como saldo próprio. Fora de `CODIGOS_VITRINE`: não aparece nas vitrines da OficialData.
        foreach ((array) config('planos.ficha', []) as $codigo => $o) {
            $planos[] = [
                'codigo' => $codigo, 'nome' => $o['nome'], 'ordem' => (int) $o['ordem'],
                'preco_mensal_centavos' => (int) $o['mensal'], 'preco_anual_centavos' => 0,
                'creditos_inclusos' => (float) $o['credito'], 'faixa_slug' => 'base',
                'limite_clientes' => null, 'limite_cnpjs_monitorados' => $free['limite_cnpjs_monitorados'],
                'frequencia_padrao_dias' => $free['frequencia_padrao_dias'], 'profundidade_auto_monitor' => $free['profundidade_auto_monitor'],
                'assentos_inclusos' => (int) $o['assentos'], 'preco_assento_extra_centavos' => 0,
                'rollover_cap_multiplicador' => 1, 'is_active' => true,
                'capabilities' => array_replace($free['capabilities'], [
                    'categoria' => \App\Models\SubscriptionPlan::CATEGORIA_FICHA,
                    'margem_avulsa' => ['tipo' => 'desconto', 'valor' => (int) $o['desconto']],
                ]),
            ];
        }

        return $planos;
    }
}
