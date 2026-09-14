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
     * Escada revisada em 2026-08-17 para concentrar a demanda em Profissional e
     * Escritório (docs/comercial/precos-planos/README.md):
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
     * - Saldo incluso é ~15% do preço nos tiers de entrada e sobe até 25% no topo:
     *   a escada de saldo é o argumento de subida, não a de recursos.
     * - `margem_onr_pct` (2026-08-21) é a margem sobre repasse ONR (emolumento de cartório/pesquisa
     *   prévia + custo de API), eixo PRÓPRIO e separado do `desconto_pct`: Corporativo (R$3.000)
     *   **0%** desde 2026-09-02 · Escritório (R$1.200) 10% · Equipe (R$799) 15% · demais 25%. Zero
     *   no topo é decisão comercial explícita: o Corporativo paga o emolumento do cartório pelo
     *   custo real, sem nada nosso por cima — o dinheiro vem da assinatura. Substitui a margem fixa
     *   global (60% flat / R$20 por documento) que existia antes — repasse não cabia em desconto
     *   percentual genérico (`EntitlementService::descontoPercentual` nunca incide em
     *   `FontePrecoDinamico`), então ganhou escada própria. Lido por `MargemOnrResolver`.
     * - `preco_avulsa_infosimples` (2026-08-22, escada real desde 2026-09-14 — D21) é o preço FIXO
     *   por plano das fontes avulsas InfoSimples da vitrine (`CatalogoFontesAvulsas`) — eixo
     *   PRÓPRIO, substitui `desconto_pct` só para esta categoria (todos os tiers levam valor
     *   explícito, inclusive Pro, que perde o desconto de 5% aqui): Gratuito R$1,00 (piso, único
     *   tier onde `AcordoComercial::piso()` ainda morde) · Essencial R$0,80 · Pro R$0,60 · Equipe
     *   R$0,40. Escritório e Corporativo declaram R$0,40 aqui mas nunca o pagam: estão em
     *   `advocacia.planos_ao_custo`, que vence e cobra o repasse medido — o valor da capability é
     *   só o fallback conservador se a lista for esvaziada. Piso simétrico no CUSTO
     *   (`CatalogoFontesAvulsas::precoFixoPlanoPara`, D20): nenhum tier vende abaixo do que a fonte
     *   custa, mesmo com a escada baixando até R$0,40.
     *   Exclui fonte de repasse (`FontePrecoDinamico`, mesma exclusão do `margem_onr_pct`) e
     *   `vinculos_societarios` (provedor Direct Data, não InfoSimples — `config('advocacia.preco_plano_excecoes')`).
     *   Lido por `PrecoAvulsaInfosimplesResolver`.
     * - `fontes_inclusas` (2026-08-23) lista, por CHAVE, as fontes que o plano dá a preço ZERO —
     *   vence preço fixo, `fonte_precos` e tabela. Só o Corporativo usa hoje, com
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
     *   padrão, MESMA escada de `preco_avulsa_infosimples` por `codigo`: Corporativo R$0,40 ·
     *   Escritório R$0,60 · Equipe R$0,80 · demais R$1,00. Substitui `desconto_pct` só aqui (não
     *   soma). Custo real R$0,20/varredura — margem 50% a 80% em todo degrau. `por_varredura`
     *   (config, R$0,60) continua sendo só o preço de TABELA/referência, não o cobrado.
     *
     * 🔴 **`codigo` NÃO é rótulo — não leia um pelo outro.** O rebatismo de 2026-08-18 trocou
     * só o `nome` (a escada dizia "grande" três vezes: Escritório, Corporativo e Enterprise,
     * sendo os dois últimos a mesma palavra em duas línguas; e `Free` era o único nome em
     * inglês). O `codigo` ficou intacto porque é a chave de `capabilities`, dos gates de
     * entitlement, de `config('arquivos.quota_por_plano_mb.*')` e dos `preapproval_plan` já
     * criados no Mercado Pago. Resultado: três tiers têm `codigo` deslocado um degrau do nome.
     *
     * | `codigo` | nome exibido | assentos |
     * |---|---|---|
     * | `free` | Gratuito | 1 |
     * | `essencial` | Essencial | 1 |
     * | `profissional` | Pro | 2 |
     * | `escritorio` | **Equipe** | 5 |
     * | `corporativo` | **Escritório** | 12 |
     * | `enterprise` | **Corporativo** | 25 |
     *
     * Quem exibe plano lê `nome`; quem decide permissão lê `codigo`. Nenhum ramo do sistema
     * compara `nome` (verificado: zero ocorrências de `nome ===` sobre plano).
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
        return [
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
                ],
            ],
            [
                'codigo' => 'essencial', 'nome' => 'Essencial', 'ordem' => 2,
                'preco_mensal_centavos' => 9900, 'preco_anual_centavos' => 99000,
                'creditos_inclusos' => 20.00, 'faixa_slug' => 'base',
                'limite_clientes' => null, 'limite_cnpjs_monitorados' => null,
                // Semanal, não diário (2026-08-20): o Essencial é o degrau de entrada pago, e a
                // CADÊNCIA passou a ser o que separa ele do Pro. O padrão acompanha o mínimo —
                // default mais rápido que o próprio teto seria uma promessa que o gate recusa.
                'frequencia_padrao_dias' => 1, 'profundidade_auto_monitor' => 'due_diligence',
                'assentos_inclusos' => 2, 'preco_assento_extra_centavos' => 3900,
                'rollover_cap_multiplicador' => 1, 'is_active' => true,
                'capabilities' => [
                    'bi' => 'completo', 'export' => ['csv', 'excel'], 'pdf_executivo' => true,
                    'api_tokens' => true,
                    'clearance_lote' => true, 'clearance_full' => false,
                    'score_historico' => true, 'retencao_meses' => null,
                    'frequencia_minima_dias' => 1,
                    'armazenamento_mb' => 20 * 1024,
                    'agenda_ics' => true, 'desconto_pct' => 5, 'margem_onr_pct' => 25,
                    'preco_avulsa_infosimples' => 0.80, 'preco_varredura_processo' => 1.00,
                ],
            ],
            [
                'codigo' => 'profissional', 'nome' => 'Pro', 'ordem' => 3,
                'preco_mensal_centavos' => 29900, 'preco_anual_centavos' => 299000,
                'creditos_inclusos' => 50.00, 'faixa_slug' => 'x',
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
                    'armazenamento_mb' => 60 * 1024,
                    'agenda_ics' => true, 'desconto_pct' => 12, 'margem_onr_pct' => 15,
                    'preco_avulsa_infosimples' => 0.60, 'preco_varredura_processo' => 0.80,
                ],
            ],
            [
                'codigo' => 'escritorio', 'nome' => 'Equipe', 'ordem' => 4,
                'preco_mensal_centavos' => 79900, 'preco_anual_centavos' => 799000,
                'creditos_inclusos' => 100.00, 'faixa_slug' => 'y',
                'limite_clientes' => null, 'limite_cnpjs_monitorados' => null,
                'frequencia_padrao_dias' => 1, 'profundidade_auto_monitor' => 'due_diligence',
                'assentos_inclusos' => 12, 'preco_assento_extra_centavos' => 3900,
                'rollover_cap_multiplicador' => 1, 'is_active' => true,
                'capabilities' => [
                    'bi' => 'completo', 'export' => ['csv', 'excel', 'api'], 'pdf_executivo' => true,
                    'api_tokens' => true,
                    'clearance_lote' => true, 'clearance_full' => true,
                    'score_historico' => true, 'retencao_meses' => null,
                    'frequencia_minima_dias' => 1,
                    'armazenamento_mb' => 150 * 1024,
                    'agenda_ics' => true, 'desconto_pct' => 18, 'margem_onr_pct' => 10,
                    'preco_avulsa_infosimples' => 0.40, 'preco_varredura_processo' => 0.60,
                ],
            ],
            [
                'codigo' => 'corporativo', 'nome' => 'Escritório', 'ordem' => 5,
                'preco_mensal_centavos' => 120000, 'preco_anual_centavos' => 1200000,
                'creditos_inclusos' => 200.00, 'faixa_slug' => 'z',
                'limite_clientes' => null, 'limite_cnpjs_monitorados' => null,
                'frequencia_padrao_dias' => 1, 'profundidade_auto_monitor' => 'due_diligence',
                'assentos_inclusos' => 25, 'preco_assento_extra_centavos' => 3900,
                'rollover_cap_multiplicador' => 1, 'is_active' => true,
                'capabilities' => [
                    'bi' => 'completo', 'export' => ['csv', 'excel', 'api'], 'pdf_executivo' => true,
                    'api_tokens' => true,
                    'clearance_lote' => true, 'clearance_full' => true,
                    'score_historico' => true, 'retencao_meses' => null,
                    'frequencia_minima_dias' => 1,
                    'armazenamento_mb' => 500 * 1024,
                    'agenda_ics' => true, 'desconto_pct' => 25, 'margem_onr_pct' => 5,
                    'preco_avulsa_infosimples' => 0.40, 'preco_varredura_processo' => 0.40,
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
                'rollover_cap_multiplicador' => 1, 'is_active' => true,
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
                    // Sem `fontes_inclusas` de propósito: a gratuidade do topo vem da CORTESIA
                    // (`CatalogoFontesAvulsas::regraComercial()`), não de lista. `fontesInclusas()`
                    // filtra por `permiteGratuidade()`, que exige custo ZERO — fonte InfoSimples
                    // custa mais que isso e seria descartada em silêncio. A lista que vivia aqui
                    // desceu para o `corporativo` (Escritório) na cascata de 2026-09-14 (D2).
                ],
            ],
        ];
    }
}
