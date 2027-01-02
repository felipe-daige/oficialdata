<?php

namespace App\Services\Consultas;

use App\Models\Cliente;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Services\Consultas\Contracts\FontePaginada;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrfDiretaFonteBase;
use App\Services\Consultas\Fontes\Advocacia\FonteSancaoNominal;
use App\Services\Consultas\Fontes\Advocacia\GarantiaSafraFonte;
use App\Services\Consultas\Fontes\Advocacia\PepCguFonte;
use App\Services\Consultas\ValoresReceber\TelaSvr;
use App\Services\Investigacao\AlvosDoCadastro;
use App\Services\Investigacao\Cruzamento\EnderecoMaisProvavel;
use App\Services\Rfb\NomeCanonico;
use App\Support\CertidaoBadge;
use App\Support\Cnpj;
use App\Support\Consultas\FontesRetiradas;
use App\Support\Consultas\MetadadosFonte;
use App\Support\Consultas\MotivoCepim;
use App\Support\Cpf;
use App\Support\DataBr;
use App\Support\Documento;
use App\Support\FonteSemVeredito;
use App\Support\MensagemPublica;
use App\Support\ParametrosConsulta;
use App\Support\Parentesco;
use App\Support\TelefoneBr;
use App\Support\TextoOficial;
use App\Support\Veiculo;

/**
 * Transforma o `resultado_dados` (jsonb por fonte) de um ConsultaResultado em blocos
 * exibíveis no detalhe expansível por CNPJ. Cada fonte vira um card com badge, itens
 * (label/valor/tooltip), listas (CNAEs, QSA...), mensagem oficial e
 * link de comprovante quando houver.
 *
 * Objetivo: exibir TUDO que a consulta trouxe — inclusive fontes que a tabela resumida
 * não mostra (CND Estadual/Municipal, SINTEGRA).
 *
 * Bloco:
 *   ['chave','titulo','badge'(array|null),'itens'[],'listas'[],'mensagem'(?string),'comprovante_url'(?string),
 *    'comprovante_rotulo'(string),'comprovante_entrega'(bool)]
 */
class ResultadoDetalhePresenter
{
    /**
     * Documentos DESTE resultado que já estão no cadastro de quem consultou.
     *
     * 🔴 Preenchido uma vez por `blocos()`, em UMA query. Consultar por bloco faria três a cinco
     * idas ao banco por card numa tela que desenha dezenas.
     *
     * ⚠️ `carregarCruzamento()` ZERA os dois campos na entrada, sempre. A mesma instância do
     * presenter atende vários resultados no mesmo request (o detalhe do participante percorre a
     * carteira), e um mapa que sobrevivesse de um alvo para o seguinte carimbaria "seu cliente"
     * num documento que o resultado atual nem cita.
     *
     * @var array<string, array<string, mixed>>
     */
    private array $cruzamentoCadastro = [];

    /** @var array<int, array<string, mixed>|null> Endereço mais provável por resultado (dois cards leem o mesmo). */
    private array $enderecoProvavel = [];

    /** Documento do ALVO do resultado — nunca é "cruzamento": o card inteiro já é dele. */
    private ?string $documentoDoAlvo = null;

    /**
     * Onde um documento DESCOBERTO por este resultado seria arquivado se o usuário o guardasse.
     *
     * 🔴 É o cliente do ALVO, não o alvo. A pergunta que a oferta responde é "sob quem isto fica
     * arquivado?", e participante existe no contexto de um cliente — ver `VinculoParticipante`.
     * Alvo Cliente é o próprio; alvo Participante empresta o cliente dele.
     *
     * @var array{cliente_id: int, rotulo: string}|null
     */
    private ?array $arquivoDoAlvo = null;

    /** Matrículas da Pesquisa Prévia escritas na tela e no PDF do lote; a lista inteira sai na planilha. */
    private const PREVIA_LINHAS_EXIBIDAS = 300;

    /** Ordem canônica dos blocos (cadastro sempre primeiro). */
    private const ORDEM = [
        // Antes de tudo, e antes até da ficha investigativa: é a única fonte que PRODUZ o documento
        // em vez de partir dele. Lida de cima para baixo, a sequência é "quem é essa pessoa" → "o
        // que se sabe do CPF dela" → "o CPF existe na Receita".
        'busca_cpf_por_nome',
        // As irmãs da busca por nome: partem de um contato e chegam à pessoa. Vêm juntas e antes da
        // ficha, pela mesma razão — respondem "quem é", não "o que se sabe sobre".
        'titular_telefone',
        'titular_email',
        'investigativa_cpf',
        'cadastro_pf',
        // Logo depois do cadastro: a sequência da leitura é "o CPF existe" → "o titular vive" →
        // "quem são os parentes". Fora de `ORDEM` a fonte roda, cobra e não aparece no detalhe —
        // o defeito das 10 fontes de [[project-fonte-dado-sem-veredito]].
        'obito',
        'obito_parentescos',
        // Fecha a sequência: "o titular morreu" → "aqui está a certidão". Vem antes das
        // CNDs porque é a leitura do MESMO fato, e não o começo do bloco de regularidade.
        'obito_registro',
        'certidao_obito',
        'cnd_federal',
        'cnd_estadual',
        'cnd_estadual_propria',
        // Caminho DIRETO da `cnd_estadual` em MG (CDT da SEFAZ-MG). Fica ao lado dela porque é o
        // mesmo produto — quem lê o detalhe vê "CND Estadual", não dois cards concorrentes.
        'cnd_estadual_direta_mg',
        'cnd_federal_direta',
        'cnd_municipal',
        'cnd_municipal_direta',
        // Certidão do IMÓVEL (IPTU), não da pessoa: fica fora de CERTIDOES_BADGE para um débito do
        // imóvel não pintar de irregular a situação fiscal do consultado no monitoramento.
        'cnd_imovel_municipal',
        'crf_fgts',
        'cndt',
        'sintegra',
        'ccc_ie',
        // Vertical advocacia (lote avulso) — shape de certidão/lista normalizado p/ o mesmo pipeline.
        'certidao_stj',
        // Caminho DIRETO dela (formulário público do STJ): mesmo produto, ao lado.
        'certidao_stj_direta',
        'certidao_trf',
        'certidao_trf_criminal',
        // Caminho DIRETO das duas acima (robô no CJF): mesmo produto, ao lado delas.
        'certidao_trf_direta',
        'certidao_trf_criminal_direta',
        'certidao_trf_eleitoral',
        'certidao_trf3',
        // Caminho DIRETO dela (robô no formulário do TRF3): mesmo produto, ao lado.
        'certidao_trf3_direta',
        // TJES (robô próprio no nó `rpa-tjes`): 1ª instância cobre cinco naturezas; o 2º grau é
        // cível e criminal em emissões separadas.
        'certidao_tjes',
        'certidao_tjes_civel_2g',
        'certidao_tjes_criminal_2g',
        'certidao_tjpa_civel',
        'certidao_trf3_criminal',
        'certidao_trf3_eleitoral',
        'ceat_trt',
        'ceat_trt_digital',
        // Caminho DIRETO dela (app de certidões do PJe): mesmo produto, ao lado.
        'ceat_trt_digital_direta',
        'ceat_trt_direta',
        'certidao_mpt',
        // Caminho DIRETO dela (site da PRT): mesmo produto, ao lado.
        'certidao_mpt_direta',
        'certidao_mpf',
        // Caminho DIRETO dela (robô no portal do MPF): mesmo produto, ao lado.
        'certidao_mpf_direta',
        'certidao_tjms',
        'certidao_tjms_direta',
        'certidao_tjms_criminal',
        'certidao_tjms_falencia',
        'certidao_tjms_crime_militar',
        'certidao_tjms_inventarios',
        'certidao_tjal_civel',
        'certidao_tjal_criminal',
        'certidao_tjal_falencia',
        'certidao_tjrs_civel',
        'certidao_tjrs_falencia',
        'certidao_tjrs_familia',
        'certidao_tjrs_orfanologica',
        'certidao_tjrs_insolvencia',
        'certidao_tjrs_execucao_patrimonial',
        'certidao_tjrs_execucao_fiscal',
        'certidao_tjrs_folha_corrida',
        'certidao_tjrs_criminal',
        'certidao_tjrs_inelegibilidade_criminal',
        'certidao_tjrs_inelegibilidade_civel',
        'certidao_tjba_civel',
        'certidao_tjba_falencia',
        'certidao_tjba_criminal',
        'certidao_tjba_criminal_2g',
        'certidao_tjba_juizado_civel',
        'certidao_tjba_inventario',
        'certidao_tjba_interdicao',
        'certidao_tjba_eleitoral_2g',
        'certidao_tjba_juizado_criminal',
        'certidao_tjmt_civel',
        'certidao_tjmt_criminal',
        'certidao_tjmt_civel_2g',
        'certidao_tjmt_criminal_2g',
        'certidao_tjmt_eleitoral_1g',
        'certidao_tjmt_eleitoral_2g',
        'certidao_tjgo_civel_1g_pf',
        'certidao_tjgo_criminal_1g_pf',
        'certidao_tjgo_civel_2g_pf',
        'certidao_tjgo_criminal_2g_pf',
        'certidao_tjgo_civel_2g_pj',
        'certidao_tjgo_criminal_2g_pj',
        'certidao_tjgo_civel_1g_pj',
        'certidao_tjgo_criminal_1g_pj',
        'certidao_tjgo_licitacao',
        'certidao_tjgo_manual_1g_pf',
        'certidao_tjgo_manual_2g_pf',
        'certidao_tjgo_manual_2g_pj',
        'certidao_tjgo_autoria_pf',
        'certidao_tjgo_autoria_pj',
        'certidao_tjgo_execucao',
        'certidao_tjgo_interdicao',
        'certidao_tjgo_pratica_forense',
        'certidao_tjgo_narrativa_digital',
        'certidao_tjgo_narrativa_fisica',
        'certidao_tjto_civel_1g',
        'certidao_tjto_criminal_1g',
        'certidao_tjto_falencia_1g',
        'certidao_tjto_execucao_fiscal_1g',
        'certidao_tjto_geral_1g',
        'certidao_tjto_tutela_curatela_1g',
        'certidao_tjto_civel_2g',
        'certidao_tjto_criminal_2g',
        'certidao_tjto_geral_2g',
        'certidao_tjdft_civel',
        'certidao_tjdft_falencia',
        'certidao_tjdft_criminal',
        'certidao_tjdft_especial',
        'certidao_tjrj_civel',
        'certidao_tjrj_falencia',
        'certidao_tjrj_criminal',
        'certidao_tjrj_fazendaria',
        'certidao_tjsp',
        'certidao_tjsp_civel_2grau',
        'certidao_tjsp_criminal_2grau',
        'certidao_tjsp_criminal_eproc',
        // As 5 de distribuição do TJSP ficam ao lado da cível antiga: mesmo tribunal, mesma leitura.
        // Fora de `ORDEM` a fonte roda, cobra e NÃO aparece no detalhe.
        'certidao_tjsp_falencias',
        'certidao_tjsp_inventarios',
        'certidao_tjsp_civel',
        'certidao_tjsp_criminal',
        'certidao_tjsp_execucao_penal',
        // Caminhos DIRETOS das 5 (SAJ lido por nós). Ao lado delas: é o mesmo produto, e o
        // `CAMINHOS_DIRETOS` garante UM card — sem a chave aqui a certidão entregue sumia.
        'certidao_tjsp_falencias_direta',
        'certidao_tjsp_inventarios_direta',
        'certidao_tjsp_civel_direta',
        'certidao_tjsp_criminal_direta',
        'certidao_tjsp_execucao_penal_direta',
        // Caminhos DIRETOS das 3 do EPROC (2026-09-18). Ao lado das vendidas pelo mesmo motivo:
        // é o mesmo produto, e sem a chave aqui a certidão CONFERIDA por nós sumiria do detalhe.
        'certidao_tjsp_direta',
        'certidao_tjsp_civel_2grau_direta',
        'certidao_tjsp_criminal_eproc_direta',
        'certidao_tjsc',
        'certidao_tcu',
        'tcu_cnp',
        'tcu_cni_inidoneo',
        'tcu_cni_inabilitado',
        'tcu_contas_irregulares',
        'tcu_contas_irregulares_eleitoral',
        'improbidade',
        'cgu_cnc',
        'cgu_cnc_agente_publico',
        'ceis',
        'cnep',
        'protestos',
        'protestos_resumo',
        'falencias',
        'pgfn_devedores',
        'cadin_nacional',
        // Bureau de crédito (Sollos, 2026-10-07), logo depois do passivo como na vitrine.
        'credito_score_pf',
        'credito_score_pj',
        'cadastro_quod',
        'quod_restritivo_acoes',
        'renda_presumida',
        'serasa',
        'ambiental_documento',
        'ibama_embargos',
        'ibama_debitos',
        'ibama_regularidade',
        'ibama_autuacoes',
        'cetesb_licenciamento',
        'cetesb_areas_contaminadas',
        'siam_processos',
        'geosampa_melhoramento_viario',
        'geosampa_tombamento',
        'geosampa_areas_contaminadas',
        'geosampa_geotecnico',
        'geosampa_desapropriacao',
        'geosampa_metro_cptm',
        'geosampa_imovel_notificado',
        'geosampa_tca',
        'geosampa_vegetacao_significativa',
        // Fecha o bloco do IMÓVEL: as seis linhas acima são dado cartográfico do Município, esta é
        // a certidão federal da obra. Longe das CNDs de propósito — o veredito dela é sobre a OBRA,
        // e ler "Positiva" ao lado da CND Federal do consulente sugeriria que ele é o devedor.
        'cnd_obra',
        'certidao_trf6_civel',
        'certidao_trf6_criminal',
        // Caminhos DIRETOS delas (os dois portais do TRF6): mesmo produto, ao lado.
        'certidao_trf6_civel_direta',
        'certidao_trf6_criminal_direta',
        'certidao_trf6_eleitoral',
        // Certidão ESTADUAL de Minas (TJMG/RUPE) — vem logo depois da federal do mesmo estado, que
        // é como o advogado lê o par: primeiro a Justiça Federal, depois a Estadual.
        'certidao_tjmg_civel',
        'certidao_tjmg_criminal',
        'tjmg_processos',
        'sefaz_mg_cadin',
        'sefaz_sp_cadin',
        'certidao_florestal_mg',
        'cetesb_cnd',
        'cartorio_pj_certidao',
        'svma_certidao_ambiental',
        'pref_sp_multas_unai',
        'certidao_mpsp_civel',
        'certidao_mpsp_criminal',
        'sefaz_mg_protesto',
        'bcb_valores_receber',
        'inpi_marcas_titular',
        'sigef_parcelas',
        'sigef_detalhes_parcela',
        'vinculos_societarios',
        // Veículo por CPF/CNPJ (Direct Data). Fora daqui a fonte roda, cobra e não aparece no
        // detalhe — o defeito das 10 fontes de [[project-fonte-dado-sem-veredito]].
        'historico_veicular',
        // Logo depois dela, e nunca antes: a leitura é "que placas o documento puxa" → "de quem
        // essa placa é hoje". Invertido, o card do veredito apareceria antes do bem que ele julga.
        'confirmacao_veicular',
        // As 13 veiculares por placa da AppConsultaAi (21/11/2026), fora de venda: o que a placa
        // diz do bem vem depois de quem é o dono. Card genérico, ver `blocoAppConsultaAi()`.
        ...self::VEICULARES_PLACA,
        // Busca inversa pelo dump da RFB (`ParticipacaoSocietariaFonte`): responde a MESMA pergunta
        // de `vinculos_societarios` — em que empresas o alvo é sócio — de graça e com resolução
        // mensal. Estava registrada e fora daqui: rodava, cobrava e não aparecia no detalhe.
        'participacao_societaria',
        // Pesquisa Prévia do ONR: acha a MATRÍCULA pelo documento do titular. É a única fonte do
        // catálogo que debita emolumento no ato, então aparecer no detalhe não é acabamento — é
        // onde o cliente vê o que o dinheiro comprou.
        'pesquisa_previa_bens',
        'quitacao_eleitoral',
        'antecedentes_pf',
        'antecedentes_sp',
        'mandado_prisao',
        // Verticais São Paulo F7–F10. Mesmo gated, toda fonte já implementada precisa nascer
        // renderizável: ao abrir o gate, 200/611/612 e falhas não podem sumir do detalhe pago.
        'mte_certidao_debitos',
        // Caminho DIRETO dela (eProcesso da SIT pela aba logada): mesmo produto, ao lado.
        'mte_certidao_debitos_direta',
        'sit_trabalho_escravo',
        'rfb_representacao_penal',
        // Integridade (Portal da Transparência + TCE-SP), 2026-07-29/30.
        'cepim',
        'leniencia',
        'ceaf',
        'tce_sp_apenados',
        'pref_sp_ccm',
        'pref_sp_divida_ativa',
        'pref_sp_cadin',
        'cenprot_sp_protestos',
        'mp_sp_inquerito_civil',
        'pge_sp_divida_ativa',
        'pge_sp_cndt',
        'carf_processo',
        'comprot_processo',
        'cade_processos',
        'cvm_processo_administrativo',
        'cnj_seeu_processos',
        'ofac_sancoes',
        'onu_sancoes',
        'ue_sancoes',
        'uk_sancoes',
        'pep_cgu',
        'icij_offshore_leaks',
        'receita_situacao_fiscal',
        // Processuais (relação de processos por parte).
        'tse_processos',
        'trf2_processos',
        'trf5_processos',
        'tjsp_primeiro_grau',
        'tjsp_segundo_grau',
        'tjrj_processos',
        'tjrj_eproc_processos',
        // TJSP lido DIRETO do e-SAJ público (R$ 0,00). Mesmo acervo do `tjsp_primeiro_grau`
        // pago, mesmo bloco de resultado — o que muda é a origem, não o que o cliente vê.
        'tjsp_esaj_primeiro_grau',
        // O outro acervo do MESMO portal (`cposg`), pelo mesmo motivo: troca a origem de algo que
        // já se vendia, sem mudar o que o cliente vê.
        'tjsp_esaj_segundo_grau',
        // TJAL pelo mesmo motor. Aqui a fonte não troca origem, ABRE cobertura: Alagoas não
        // existe no catálogo do provedor pago.
        'tjal_esaj_primeiro_grau',
        // TJCE, TJAC e TJAM — 2026-09-02, mesma família, mesma natureza do TJAL: cobertura nova,
        // nenhum deles existe no catálogo pago.
        'tjce_esaj_primeiro_grau',
        'tjac_esaj_primeiro_grau',
        'tjam_esaj_primeiro_grau',
        // 2º grau do mesmo motor (2026-09-02) — acervo separado, card próprio, como no TJSP.
        'tjal_esaj_segundo_grau',
        'tjce_esaj_segundo_grau',
        'tjac_esaj_segundo_grau',
        'tjam_esaj_segundo_grau',
        // TJAL pelo eproc (02/11/2026, nascida fechada por 403): registrada, então tem card.
        'tjal_eproc_primeiro_grau',
        'tjal_eproc_segundo_grau',
        // TJMS — tribunal novo. O 1º grau entra na ORDEM mesmo nascendo desligado: a fonte está
        // registrada, e chave registrada fora daqui é resultado invisível no dia em que ligarem.
        'tjms_esaj_primeiro_grau',
        'tjms_esaj_segundo_grau',
        // ⛔ As cinco leituras pelo PJe saíram do PROJETO em 2026-09-14 (classes, provider e rota
        // do RPA). Chave na ORDEM sem fonte registrada é linha morta — `TodaFonteRenderizavelTest`
        // é quem cobra isso.
        // As 44 do TRT pelo `pjekz` — 22 regiões × 2 graus. Entram na ORDEM ainda desligadas na
        // vitrine: fora dela a fonte roda, cobra e o card NÃO aparece, e a família nasceu grande
        // demais para descobrir isso na primeira venda ([[project-fonte-dado-sem-veredito]]).
        'trt1_pje_consulta_api_primeiro_grau',
        'trt1_pje_consulta_api_segundo_grau',
        'trt2_pje_consulta_api_primeiro_grau',
        'trt2_pje_consulta_api_segundo_grau',
        'trt4_pje_consulta_api_primeiro_grau',
        'trt4_pje_consulta_api_segundo_grau',
        'trt5_pje_consulta_api_primeiro_grau',
        'trt5_pje_consulta_api_segundo_grau',
        'trt6_pje_consulta_api_primeiro_grau',
        'trt6_pje_consulta_api_segundo_grau',
        'trt7_pje_consulta_api_primeiro_grau',
        'trt7_pje_consulta_api_segundo_grau',
        'trt8_pje_consulta_api_primeiro_grau',
        'trt8_pje_consulta_api_segundo_grau',
        'trt9_pje_consulta_api_primeiro_grau',
        'trt9_pje_consulta_api_segundo_grau',
        'trt10_pje_consulta_api_primeiro_grau',
        'trt10_pje_consulta_api_segundo_grau',
        'trt11_pje_consulta_api_primeiro_grau',
        'trt11_pje_consulta_api_segundo_grau',
        'trt12_pje_consulta_api_primeiro_grau',
        'trt13_pje_consulta_api_primeiro_grau',
        'trt12_pje_consulta_api_segundo_grau',
        'trt13_pje_consulta_api_segundo_grau',
        'trt14_pje_consulta_api_primeiro_grau',
        'trt14_pje_consulta_api_segundo_grau',
        'trt15_pje_consulta_api_primeiro_grau',
        'trt15_pje_consulta_api_segundo_grau',
        'trt16_pje_consulta_api_primeiro_grau',
        'trt16_pje_consulta_api_segundo_grau',
        'trt17_pje_consulta_api_primeiro_grau',
        'trt17_pje_consulta_api_segundo_grau',
        'trt18_pje_consulta_api_primeiro_grau',
        'trt18_pje_consulta_api_segundo_grau',
        'trt19_pje_consulta_api_primeiro_grau',
        'trt19_pje_consulta_api_segundo_grau',
        'trt20_pje_consulta_api_primeiro_grau',
        'trt20_pje_consulta_api_segundo_grau',
        'trt21_pje_consulta_api_primeiro_grau',
        'trt21_pje_consulta_api_segundo_grau',
        'trt22_pje_consulta_api_primeiro_grau',
        'trt22_pje_consulta_api_segundo_grau',
        'trt23_pje_consulta_api_primeiro_grau',
        'trt23_pje_consulta_api_segundo_grau',
        'trt24_pje_consulta_api_primeiro_grau',
        'trt24_pje_consulta_api_segundo_grau',
        // TRF6 pelo eproc — acervo DIFERENTE do que a PJe do mesmo tribunal lê, não duplicata.
        'trf6_eproc_processos',
        'trf6_eproc_segundo_grau',
        'trf2_eproc_rj_primeiro_grau',
        'trf2_eproc_es_primeiro_grau',
        'trf2_eproc_segundo_grau',
        'tjto_eproc_primeiro_grau',
        'tjto_eproc_segundo_grau',
        'trf4_processos_primeiro_grau',
        'trf4_processos_segundo_grau',
        'tjsp_eproc_distribuicao',
        'tjsp_eproc_distribuicao_primeiro_grau',
        'tjsp_eproc_distribuicao_segundo_grau',
        'tjsp_eproc_primeiro_grau',
        'tjsp_eproc_segundo_grau',
        // TJMG pelo eproc, os dois graus (2026-09-14) — mesma relação por parte das e-SAJ.
        'tjmg_eproc_primeiro_grau',
        // TJMG pelo PJe (2026-10-23), só por número: o `5…` que não migrou para o eproc.
        'tjmg_pje_processos',
        // TJRJ pelo sistema antigo (2026-10-23), só por número: o `0…` anterior ao eproc.
        'tjrj_dcp_processos',
        // TJCE pelo PJe (2026-10-23), só por número, 1º e 2º grau.
        'tjce_pje_primeiro_grau',
        'tjce_pje_segundo_grau',
        // AP, MA e RO pelo PJe (14/11/2026), por número e por CPF/CNPJ.
        'tjap_pje_primeiro_grau',
        'tjap_pje_segundo_grau',
        'tjma_pje_primeiro_grau',
        'tjma_pje_segundo_grau',
        'tjro_pje_primeiro_grau',
        'tjro_pje_segundo_grau',
        'tjpe_pje_primeiro_grau',
        'tjpe_pje_segundo_grau',
        'trf5_pje_segundo_grau',
        'trf5_pje_primeiro_grau',
        'trf3_pje_primeiro_grau',
        'trf3_pje_segundo_grau',
        'tjrn_pje_primeiro_grau',
        'tjrn_pje_segundo_grau',
        'tjpb_pje_primeiro_grau',
        'tjrr_projudi_primeiro_grau',
        'tjpa_processos_primeiro_grau',
        'pdpj_processos_tjes',
        'pdpj_processos_tjpi',
        'pdpj_processos_tjrs',
        'pdpj_processos_tjam',
        'pdpj_processos_tjpr',
        'pdpj_processos_stj',
        'pdpj_processos_tse',
        'pdpj_processos_tjmsp',
        'pdpj_processos_tjmmg',
        'pdpj_processos_tjmrs',
        'pdpj_processos_tjac',
        'pdpj_processos_tjal',
        'pdpj_processos_tjap',
        'pdpj_processos_tjba',
        'pdpj_processos_tjce',
        'pdpj_processos_tjdft',
        'pdpj_processos_tjgo',
        'pdpj_processos_tjma',
        'pdpj_processos_tjmt',
        'pdpj_processos_tjms',
        'pdpj_processos_tjmg',
        'pdpj_processos_tjpa',
        'pdpj_processos_tjpb',
        'pdpj_processos_tjpe',
        'pdpj_processos_tjrj',
        'pdpj_processos_tjrn',
        'pdpj_processos_tjro',
        'pdpj_processos_tjrr',
        'pdpj_processos_tjsc',
        'pdpj_processos_tjse',
        'pdpj_processos_tjsp',
        'pdpj_processos_tjto',
        'pdpj_processos_trf1',
        'pdpj_processos_trf2',
        'pdpj_processos_trf3',
        'pdpj_processos_trf4',
        'pdpj_processos_trf5',
        'pdpj_processos_trf6',
        'tjpr_scmpp_primeiro_grau',
        'tjpr_scmpp_segundo_grau',
        // 🔴 A consulta PÚBLICA do Projudi (2026-09-21) é outra porta do mesmo TJPR — e foi ao
        // ar sem estas duas linhas: a fonte cobrava e o resultado não a mostrava.
        'tjpr_projudi_primeiro_grau',
        'tjpr_projudi_segundo_grau',
        // 🔴 MESMO BUG, TJGO desta vez (2026-09-22, achado ao investigar "não tem nada" numa
        // consulta real): Projudi público do TJGO foi ao ar sem entrar nesta lista.
        'tjgo_projudi_processos',
        'tjgo_projudi_processos_primeiro_grau',
        'tjgo_projudi_processos_segundo_grau',
        // TJMT pela Consulta Processual unificada (2026-10-15); por grau desde 01/12/2026.
        'tjmt_processos',
        'tjmt_processos_primeiro_grau',
        'tjmt_processos_segundo_grau',
        // TRF1 pelo PJe 1.x (2026-10-16), card único 1º/2º grau.
        'trf1_pje_primeiro_grau',
        'trf1_pje_segundo_grau',
        'tjrs_eproc_primeiro_grau',
        'tjsc_eproc_primeiro_grau',
        'tjmg_eproc_segundo_grau',
        'tjrs_eproc_segundo_grau',
        'tjsc_eproc_segundo_grau',
        // eproc de TJAC/TJMS/TJSE (2026-10-01).
        'tjpr_eproc_primeiro_grau',
        'tjpr_eproc_segundo_grau',
        'tjac_eproc_primeiro_grau',
        'tjac_eproc_segundo_grau',
        'tjms_eproc_primeiro_grau',
        'tjms_eproc_segundo_grau',
        'tjse_eproc_primeiro_grau',
        'tjba_eproc_primeiro_grau',
        'tjto_sproc_historico',
        'tjba_saj_primeiro_grau',
        'tjba_saj_segundo_grau',
        'tjba_pje_primeiro_grau',
        'tjba_projudi_primeiro_grau',
        'tjba_pje_segundo_grau',
        // Carteiras do TJBA por CNPJ (lista documental adicional do e-SAJ).
        'tjba_carteira_cnpj',
        'tjba_carteira_falencias_cnpj',
        // TJRJ pelo eproc, os dois graus (2026-09-17).
        'tjrj_eproc_primeiro_grau',
        'tjrj_eproc_segundo_grau',
        // TJDFT pelo PJe 2.x (2026-09-19) — mesma relação por parte, outra família de portal.
        'tjdft_pje_primeiro_grau',
        'tjdft_pje_segundo_grau',
        // Histórico do CNJ: mesmo bloco das processuais — é relação de movimentos de UM processo.
        'datajud_historico',
        // Trabalhista: drill de UM processo pelo número, não relação por parte — por isso é fonte
        // de DADO (sem veredito de regularidade), ao contrário das processuais acima.
        'trt_processos',
        // Vertical imóvel/rural — fontes de DADO, sem veredito de regularidade.
        'pref_sp_valor_referencia',
        'mapa_propriedade',
        'valor_imovel_vendas',
        'car_imovel',
        'cib_imovel',
        'cafir_imovel',
        'nirf_imovel',
        // Caminho DIRETO dela (robô da Receita): mesmo produto, ao lado.
        'nirf_imovel_direta',
        'sncr_ccir',
        'sncr_ccir_direta',
        'garantia_safra',
        // Societária, licenças e autorizações — fontes de DADO (2026-07-29/30).
        'jucesp_ficha',
        'jucesp_completa',
        'jucesp_simplificada',
        'jucesp_documentos',
        'jucesp_documento',
        'jucesp_nire_socio',
        // Caminho DIRETO da linha acima (robô próprio, R$ 0,00). A chave PERSISTIDA é a do
        // caminho que rodou, então sem esta linha a entrega some do detalhe.
        'jucesp_nire_socio_direta',
        'anvisa_empresa',
        'pm_sp_licenca_bombeiros',
        'avcb_imovel',
        // Situação fiscal do imóvel (07/12/2026): dado, não certidão.
        'situacao_fiscal_imovel',
        'imoveis_iptu',
        'sivisa_sp',
        // Imóvel: registro, ambiental e patrimônio da União (2026-07-30).
        'car_demonstrativo',
        'onr_mapa_registro',
        'spu_dados_imoveis',
        'spu_certidao_imoveis',
        // Visualização de matrícula (2026-08-11). É fonte de DADO por decisão de produto: o PDF sai
        // carimbado "PARA SIMPLES CONSULTA — NÃO VALE COMO CERTIDÃO", então não pode ganhar veredito
        // verde/vermelho nem alimentar alerta de vencimento.
        'registradores_matricula',
        // Certidão de inteiro teor (2026-08-12). Também entra como fonte de DADO, e não como
        // certidão do motor: ela TEM fé pública, mas não emite veredito de regularidade
        // (negativa/positiva) — é conteúdo. E o alerta de vencimento fica fora enquanto a VALIDADE
        // do documento não for medida: ela está na camada de imagem do PDF.
        'registradores_certidao',
        // Certidão de cadeia dominial (BETA, 24/11/2026): mesma família e mesma regra da irmã acima.
        // Ficou fora daqui até 30/11/2026, e a tela própria manda o cliente ao detalhe do lote: o
        // documento pago não aparecia.
        'registradores_cadeia_dominial',
        // Produtos do RI Digital pedidos pelas TELAS PRÓPRIAS (certidões por tipo, qualificada, nacional,
        // monitor, e-Protocolo): o pedido cria um lote com o bloco sob a própria chave, e fora daqui o
        // lote abria vazio (06/12/2026). Mesmo card da cadeia dominial.
        'registradores_certidao_onus',
        'registradores_certidao_vintenaria',
        'registradores_certidao_transcricao',
        'registradores_documento_arquivado',
        'registradores_certidao_propriedade',
        'registradores_certidao_pacto',
        'registradores_certidao_condominio',
        'registradores_certidao_livro3_garantias',
        'registradores_certidao_livro3_auxiliar',
        'registradores_certidao_situacao_juridica',
        'registradores_certidao_agronegocio',
        'registradores_certidao_quesitos',
        'registradores_certidao_negativa_penhor',
        'registradores_certidao_usucapiao',
        'registradores_pesquisa_qualificada',
        'pesquisa_previa_nacional',
        'registradores_monitor_registral',
        'registradores_eprotocolo',
    ];

    /**
     * Fontes de DADO no strip da tabela. Não têm veredito (ficha societária, AFE, AVCB), então
     * ganham chip NEUTRO com o `status_consulta` — nunca um verde/vermelho que insinuaria
     * regularidade. Sem isto a coluna CERTIDÕES exibia "—" num lote que o cliente acabou de pagar,
     * e a linha inteira parecia vazia (relato do lote 275).
     */
    /**
     * `ORDEM` + as variantes por grau do PDPJ de reserva (18/11/2026), geradas da própria fonte: são 56
     * chaves e fora da ordem a fonte roda, cobra e não aparece no detalhe.
     *
     * @return list<string>
     */
    private static function ordem(): array
    {
        static $ordem = null;

        return $ordem ??= [...self::ORDEM, ...\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::reservasPorGrau(), ...\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::vitrinePorGrau()];
    }

    /**
     * `SIGLAS` + as variantes por grau do PDPJ de reserva (`TRF5-PDPJ-1`), pelo mesmo motivo de `ordem()`.
     *
     * @return array<string, string>
     */
    private static function siglas(): array
    {
        static $siglas = null;

        return $siglas ??= [...self::SIGLAS, ...\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::porGrau(
            fn (string $s, int $g) => strtoupper($s).'-PDPJ-'.$g,
        )];
    }

    private const SIGLAS_DADOS = [
        'busca_cpf_por_nome' => 'NOME→CPF',
        'titular_telefone' => 'TEL→CPF',
        'titular_email' => 'MAIL→CPF',
        'investigativa_cpf' => 'INVEST',
        'jucesp_ficha' => 'JUCESP',
        'jucesp_completa' => 'JUCESP-HIST',
        'jucesp_simplificada' => 'JUCESP-CS',
        'jucesp_documentos' => 'JUCESP-DOC',
        'jucesp_documento' => 'JUCESP-ATO',
        'jucesp_nire_socio' => 'JUCESP-SÓC',
        'jucesp_nire_socio_direta' => 'JUCESP-SÓC',
        'anvisa_empresa' => 'ANVISA',
        'pm_sp_licenca_bombeiros' => 'AVCB',
        'avcb_imovel' => 'AVCB',
        'situacao_fiscal_imovel' => 'IPTU',
        'imoveis_iptu' => 'IPTU-IMÓVEIS',
        'sivisa_sp' => 'SIVISA',
        'car_demonstrativo' => 'CAR-DEM',
        'onr_mapa_registro' => 'RI',
        'ambiental_documento' => 'AMB-DOC',
        'spu_dados_imoveis' => 'SPU',
        'sigef_detalhes_parcela' => 'SIGEF-REG',
        'vinculos_societarios' => 'SOCIET',
        'participacao_societaria' => 'SOCIET-RFB',
        // 🔴 `SIGLAS_DADOS` e não `SIGLAS`: óbito é FATO sobre a pessoa, não certidão de
        // regularidade. Em `SIGLAS` o `CertidaoBadge` leria `status: "Positiva"` e carimbaria
        // **"Irregular" em vermelho** sobre um falecimento — pessoa morta não é irregular.
        'obito' => 'ÓBITO',
        'obito_parentescos' => 'ÓBITO-FAM',
        // Cargo público é FATO sobre a pessoa, não regularidade: mesmo motivo do óbito acima.
        'pep_cgu' => 'PEP',
        'pesquisa_previa_bens' => 'IMÓVEL',
        'pref_sp_ccm' => 'CCM',
        'receita_situacao_fiscal' => 'SIT-FISCAL',
        // 🔴 Ambientais estaduais: estavam em `SIGLAS`, a lista de REGULARIDADE, e o preço foi o
        // lote 372 — 54 processos entregues, chip CINZA e a análise anunciando "1 sem fontes de
        // regularidade" com a fonte na coluna N/Consult. `CertidaoBadge` não tem o que classificar
        // aqui (não há `status`), e cinza é a cor de "nunca rodou". Licenciar e ter processo
        // ambiental é o NORMAL de quem opera atividade regulada — é dado, não veredito.
        'cetesb_licenciamento' => 'CETESB',
        // Irmã do licenciamento e igualmente sem veredito: área contaminada casada por NOME
        // não pode virar chip verde/vermelho sobre o documento consultado.
        'cetesb_areas_contaminadas' => 'CETESB-AC',
        'ccc_ie' => 'CCC',
        'geosampa_melhoramento_viario' => 'GeoSampa-MV',
        'geosampa_tombamento' => 'GeoSampa-Tomb',
        'geosampa_imovel_notificado' => 'PEUC',
        'geosampa_tca' => 'TCA',
        'geosampa_vegetacao_significativa' => 'VEG',
        'geosampa_areas_contaminadas' => 'GeoSampa-AC',
        'geosampa_geotecnico' => 'GeoSampa-Geo',
        'geosampa_desapropriacao' => 'GeoSampa-Desap',
        'geosampa_metro_cptm' => 'GeoSampa-Metro',
        'siam_processos' => 'SIAM-MG',
        // Vertical imóvel/rural. Estavam de fora desde que foram escritas: todas dormentes atrás do
        // gate, então nunca cobraram invisíveis — mas ligar qualquer uma sem a sigla repetiria o
        // lote 275. `TodaFonteRenderizavelTest` não pegava porque só cobria a ORDEM.
        'trt_processos' => 'TRT-PROC',
        'pref_sp_valor_referencia' => 'VVR',
        'mapa_propriedade' => 'MAPA-RURAL',
        'valor_imovel_vendas' => 'VALOR',
        'car_imovel' => 'CAR',
        'cib_imovel' => 'CIB',
        'cafir_imovel' => 'CAFIR',
        'sncr_ccir' => 'CCIR',
        'sncr_ccir_direta' => 'CCIR',
        'garantia_safra' => 'SAFRA',
        // Sigla por extenso: 'MATRIC' lia como abreviação cortada no chip da tabela. Cabe — o
        // strip já carrega siglas maiores ('JUCESP-HIST', 'TJRJ-EPROC').
        'registradores_matricula' => 'MATRÍCULA',
        // Precisa distinguir da irmã na fita: as duas são do mesmo imóvel e no mesmo lote.
        'registradores_certidao' => 'CERTIDÃO INT. TEOR',
        'registradores_cadeia_dominial' => 'CADEIA DOMINIAL',
        // Telas próprias do RI Digital: dado, como a cadeia dominial (06/12/2026).
        'registradores_certidao_onus' => 'CERT. ÔNUS',
        'registradores_certidao_vintenaria' => 'CERT. VINTENÁRIA',
        'registradores_certidao_transcricao' => 'CERT. TRANSCRIÇÃO',
        'registradores_documento_arquivado' => 'DOC. ARQUIVADO',
        'registradores_certidao_propriedade' => 'CERT. PROPRIEDADE',
        'registradores_certidao_pacto' => 'CERT. PACTO',
        'registradores_certidao_condominio' => 'CERT. CONDOMÍNIO',
        'registradores_certidao_livro3_garantias' => 'CERT. GARANTIAS',
        'registradores_certidao_livro3_auxiliar' => 'CERT. LIVRO 3',
        'registradores_certidao_situacao_juridica' => 'CERT. SITUAÇÃO',
        'registradores_certidao_agronegocio' => 'CERT. AGRO',
        'registradores_certidao_quesitos' => 'CERT. QUESITOS',
        'registradores_certidao_negativa_penhor' => 'CERT. PENHOR',
        'registradores_certidao_usucapiao' => 'CERT. USUCAPIÃO',
        'registradores_pesquisa_qualificada' => 'PESQ. QUALIFICADA',
        'pesquisa_previa_nacional' => 'PESQ. NACIONAL',
        'registradores_monitor_registral' => 'MONITOR RI',
        'registradores_eprotocolo' => 'E-PROTOCOLO',
        // Família AppConsultaAi, fora de venda: chip NEUTRO até alguém decidir, ao abrir a venda,
        // se a fonte afirma regularidade (Serasa) ou só descreve o bem (veiculares).
        'serasa' => 'SERASA',
        'veicular_base_nacional' => 'PLACA-NAC',
        'veicular_buskar_total' => 'PLACA-DOSSIÊ',
        'veicular_recall' => 'RECALL',
        'veicular_fipe' => 'FIPE',
        'veicular_proprietario_atual' => 'PLACA-DONO',
        'veicular_agregados' => 'PLACA-FICHA',
        'veicular_sinistro' => 'SINISTRO',
        'veicular_renajud' => 'RENAJUD',
        'veicular_renainf' => 'RENAINF',
        'veicular_gravame' => 'GRAVAME',
        'veicular_endereco_telefone_placa' => 'PLACA-END',
        'veicular_roubo_furto' => 'ROUBO-FURTO',
        'veicular_leilao_score' => 'LEILÃO',
    ];

    /**
     * Veiculares por PLACA da AppConsultaAi (21/11/2026). Fora de venda; estão aqui para a ORDEM e o
     * card genérico não repetirem a lista.
     */
    private const VEICULARES_PLACA = [
        'veicular_base_nacional',
        'veicular_buskar_total',
        'veicular_recall',
        'veicular_fipe',
        'veicular_proprietario_atual',
        'veicular_agregados',
        'veicular_sinistro',
        'veicular_renajud',
        'veicular_renainf',
        'veicular_gravame',
        'veicular_endereco_telefone_placa',
        'veicular_roubo_furto',
        'veicular_leilao_score',
    ];

    /** Fontes de regularidade exibidas no strip agrupado da tabela (sigla compacta). */
    private const SIGLAS = [
        'certidao_tjgo_civel_1g_pf' => 'TJGO',
        'certidao_tjgo_criminal_1g_pf' => 'TJGO',
        'certidao_tjgo_civel_2g_pf' => 'TJGO',
        'certidao_tjgo_criminal_2g_pf' => 'TJGO',
        'certidao_tjgo_civel_2g_pj' => 'TJGO',
        'certidao_tjgo_criminal_2g_pj' => 'TJGO',
        'certidao_tjgo_civel_1g_pj' => 'TJGO',
        'certidao_tjgo_criminal_1g_pj' => 'TJGO',
        'certidao_tjgo_licitacao' => 'TJGO',
        'certidao_tjgo_manual_1g_pf' => 'TJGO',
        'certidao_tjgo_manual_2g_pf' => 'TJGO',
        'certidao_tjgo_manual_2g_pj' => 'TJGO',
        'certidao_tjgo_autoria_pf' => 'TJGO',
        'certidao_tjgo_autoria_pj' => 'TJGO',
        'certidao_tjgo_execucao' => 'TJGO',
        'certidao_tjgo_interdicao' => 'TJGO',
        'certidao_tjgo_pratica_forense' => 'TJGO',
        'certidao_tjgo_narrativa_digital' => 'TJGO',
        'certidao_tjgo_narrativa_fisica' => 'TJGO',
        'certidao_tjto_civel_1g' => 'TJTO',
        'certidao_tjto_criminal_1g' => 'TJTO',
        'certidao_tjto_falencia_1g' => 'TJTO',
        'certidao_tjto_execucao_fiscal_1g' => 'TJTO',
        'certidao_tjto_geral_1g' => 'TJTO',
        'certidao_tjto_tutela_curatela_1g' => 'TJTO',
        'certidao_tjto_civel_2g' => 'TJTO',
        'certidao_tjto_criminal_2g' => 'TJTO',
        'certidao_tjto_geral_2g' => 'TJTO',
        'cnd_federal' => 'FED',
        'cnd_estadual' => 'EST',
        'cnd_estadual_propria' => 'EST',
        'cnd_municipal' => 'MUN',
        'cnd_municipal_direta' => 'MUN',
        'cnd_imovel_municipal' => 'IPTU',
        'cnd_estadual_direta_mg' => 'EST',
        // Mesma sigla da `cnd_federal`: para o cliente é a MESMA certidão, e o caminho não é
        // assunto dele.
        'cnd_federal_direta' => 'FED',
        // Certidão da OBRA. Sigla própria, nunca 'FED': é outro documento, sobre outro sujeito.
        'cnd_obra' => 'OBRA',
        'crf_fgts' => 'FGTS',
        'cndt' => 'CNDT',
        'sintegra' => 'SINT',
        'certidao_stj' => 'STJ',
        'certidao_stj_direta' => 'STJ',
        'certidao_trf' => 'TRF',
        'certidao_trf_criminal' => 'TRF-CRI',
        'certidao_trf_direta' => 'TRF',
        'certidao_trf_criminal_direta' => 'TRF-CRI',
        'certidao_trf_eleitoral' => 'TRF-ELE',
        'ceat_trt' => 'CEAT',
        'ceat_trt_digital' => 'CEAT-E',
        'ceat_trt_digital_direta' => 'CEAT-E',
        'ceat_trt_direta' => 'CEAT',
        'certidao_tjms' => 'TJMS',
        'certidao_tjms_direta' => 'TJMS',
        'certidao_tjms_criminal' => 'TJMS',
        'certidao_tjms_falencia' => 'TJMS',
        'certidao_tjms_crime_militar' => 'TJMS',
        'certidao_tjms_inventarios' => 'TJMS',
        'certidao_tjal_civel' => 'TJAL',
        'certidao_tjal_criminal' => 'TJAL',
        'certidao_tjal_falencia' => 'TJAL',
        'certidao_tjrs_civel' => 'TJRS',
        'certidao_tjrs_falencia' => 'TJRS-FAL',
        'certidao_tjrs_familia' => 'TJRS-FAM',
        'certidao_tjrs_orfanologica' => 'TJRS-ORF',
        'certidao_tjrs_insolvencia' => 'TJRS-INS',
        'certidao_tjrs_execucao_patrimonial' => 'TJRS-EXP',
        'certidao_tjrs_execucao_fiscal' => 'TJRS-EXF',
        'certidao_tjrs_folha_corrida' => 'TJRS-ALV',
        'certidao_tjrs_criminal' => 'TJRS-CRI',
        'certidao_tjrs_inelegibilidade_criminal' => 'TJRS-LC135-CRI',
        'certidao_tjrs_inelegibilidade_civel' => 'TJRS-LC135-CIV',
        'certidao_tjba_civel' => 'TJBA',
        'certidao_tjba_falencia' => 'TJBA-FAL',
        'certidao_tjba_criminal' => 'TJBA-CRI',
        'certidao_tjba_criminal_2g' => 'TJBA-CRI-2G',
        'certidao_tjba_juizado_civel' => 'TJBA-JEC',
        'certidao_tjba_inventario' => 'TJBA-INV',
        'certidao_tjba_interdicao' => 'TJBA-INT',
        'certidao_tjba_eleitoral_2g' => 'TJBA-ELE',
        'certidao_tjba_juizado_criminal' => 'TJBA-JEC-CRI',
        'certidao_tjmt_civel' => 'TJMT',
        'certidao_tjmt_criminal' => 'TJMT-CRI',
        'certidao_tjmt_civel_2g' => 'TJMT-2G',
        'certidao_tjmt_criminal_2g' => 'TJMT-CRI-2G',
        'certidao_tjmt_eleitoral_1g' => 'TJMT-ELE',
        'certidao_tjmt_eleitoral_2g' => 'TJMT-ELE-2G',
        'certidao_tjdft_civel' => 'TJDFT',
        'certidao_tjdft_falencia' => 'TJDFT-FAL',
        'certidao_tjdft_criminal' => 'TJDFT-CRI',
        'certidao_tjdft_especial' => 'TJDFT-ESP',
        'certidao_tjrj_civel' => 'TJRJ',
        'certidao_tjrj_falencia' => 'TJRJ-FAL',
        'certidao_tjrj_criminal' => 'TJRJ-CRI',
        'certidao_tjrj_fazendaria' => 'TJRJ-FAZ',
        'certidao_florestal_mg' => 'IEF-MG',
        'cetesb_cnd' => 'CETESB-CND',
        'cartorio_pj_certidao' => 'RCPJ',
        'svma_certidao_ambiental' => 'SVMA',
        'pref_sp_multas_unai' => 'UNAI',
        'certidao_mpsp_civel' => 'MPSP-CIV',
        'certidao_mpsp_criminal' => 'MPSP-CRI',
        'obito_registro' => 'ÓBITO-REG',
        'certidao_obito' => 'ÓBITO-CERT',
        'certidao_tjsp' => 'TJSP-CERT',
        'certidao_tjsp_civel_2grau' => 'TJSP-2G',
        'certidao_tjsp_criminal_2grau' => 'TJSP-CRIM-2G',
        'certidao_tjsp_criminal_eproc' => 'TJSP-CRIM-EP',
        'certidao_tjsp_falencias' => 'TJSP-FAL',
        'certidao_tjsp_inventarios' => 'TJSP-INV',
        'certidao_tjsp_civel' => 'TJSP-CIV',
        'certidao_tjsp_criminal' => 'TJSP-CRIM',
        'certidao_tjsp_execucao_penal' => 'TJSP-EXEC',
        // Mesma sigla da vendida: para o cliente é a MESMA certidão.
        'certidao_tjsp_direta' => 'TJSP-EPROC',
        'certidao_tjsp_civel_2grau_direta' => 'TJSP-2G',
        'certidao_tjsp_criminal_eproc_direta' => 'TJSP-CRE',
        'certidao_tjsp_falencias_direta' => 'TJSP-FAL',
        'certidao_tjsp_inventarios_direta' => 'TJSP-INV',
        'certidao_tjsp_civel_direta' => 'TJSP-CIV',
        'certidao_tjsp_criminal_direta' => 'TJSP-CRIM',
        'certidao_tjsp_execucao_penal_direta' => 'TJSP-EXEC',
        'certidao_tjsc' => 'TJSC',
        'certidao_mpt' => 'MPT',
        'certidao_mpt_direta' => 'MPT',
        'certidao_mpf' => 'MPF',
        'certidao_mpf_direta' => 'MPF',
        'certidao_tcu' => 'TCU',
        'tcu_cnp' => 'TCU-CNP',
        'tcu_cni_inidoneo' => 'TCU-INID',
        'tcu_cni_inabilitado' => 'TCU-INAB',
        'tcu_contas_irregulares' => 'TCU-CJI',
        'tcu_contas_irregulares_eleitoral' => 'TCU-ELEIT',
        'improbidade' => 'IMPR',
        'cgu_cnc' => 'CGU-CNC',
        'cgu_cnc_agente_publico' => 'CGU-AGP',
        'ceis' => 'CEIS',
        'cnep' => 'CNEP',
        'protestos' => 'PROT',
        'protestos_resumo' => 'PROT',
        'falencias' => 'FALÊN',
        'pgfn_devedores' => 'PGFN',
        'cadin_nacional' => 'CADIN',
        'credito_score_pf' => 'SCORE-PF',
        'credito_score_pj' => 'SCORE-PJ',
        'cadastro_quod' => 'QUOD',
        'quod_restritivo_acoes' => 'COBR',
        'renda_presumida' => 'RENDA',
        'ibama_embargos' => 'IBAMA-EMB',
        'ibama_debitos' => 'IBAMA-DEB',
        'ibama_regularidade' => 'IBAMA-REG',
        'ibama_autuacoes' => 'IBAMA-AUT',
        'certidao_trf6_civel' => 'TRF6-CIV',
        'certidao_trf6_criminal' => 'TRF6-CRI',
        'certidao_trf6_civel_direta' => 'TRF6-CIV',
        'certidao_trf6_criminal_direta' => 'TRF6-CRI',
        'certidao_trf6_eleitoral' => 'TRF6-ELE',
        'certidao_tjmg_civel' => 'TJMG-CIV',
        'certidao_tjmg_criminal' => 'TJMG-CRI',
        'tjmg_processos' => 'TJMG',
        'sefaz_mg_cadin' => 'CADIN-MG',
        'sefaz_sp_cadin' => 'CADIN-SP',
        'sefaz_mg_protesto' => 'PROT-MG',
        'bcb_valores_receber' => 'BCB',
        'inpi_marcas_titular' => 'INPI',
        'historico_veicular' => 'VEÍC',
        'confirmacao_veicular' => 'PLACA',
        'sigef_parcelas' => 'SIGEF',
        'cadastro_pf' => 'CPF',
        'quitacao_eleitoral' => 'TSE',
        'antecedentes_pf' => 'ANT',
        'mandado_prisao' => 'BNMP',
        'mte_certidao_debitos' => 'MTE',
        'mte_certidao_debitos_direta' => 'MTE',
        'sit_trabalho_escravo' => 'SIT',
        'rfb_representacao_penal' => 'RFFP',
        'pref_sp_divida_ativa' => 'DA-SP',
        'pref_sp_cadin' => 'CADIN',
        'mp_sp_inquerito_civil' => 'MP-SP',
        'pge_sp_divida_ativa' => 'PGE-DA',
        'pge_sp_cndt' => 'PGE-CND',
        'carf_processo' => 'CARF',
        'comprot_processo' => 'COMPROT',
        'cade_processos' => 'CADE',
        'cvm_processo_administrativo' => 'CVM',
        'cnj_seeu_processos' => 'SEEU',
        'ofac_sancoes' => 'OFAC',
        'onu_sancoes' => 'ONU',
        'ue_sancoes' => 'UE',
        'uk_sancoes' => 'UK',
        'icij_offshore_leaks' => 'ICIJ',
        'tjsp_primeiro_grau' => 'TJSP-1',
        'tjsp_esaj_primeiro_grau' => 'TJSP-1',
        'tjsp_esaj_segundo_grau' => 'TJSP-2',
        'tjal_esaj_primeiro_grau' => 'TJAL-1',
        'tjce_esaj_primeiro_grau' => 'TJCE-1',
        'tjal_esaj_segundo_grau' => 'TJAL-2',
        'tjal_eproc_primeiro_grau' => 'TJAL-E1',
        'tjal_eproc_segundo_grau' => 'TJAL-E2',
        'tjce_esaj_segundo_grau' => 'TJCE-2',
        'tjac_esaj_segundo_grau' => 'TJAC-2',
        'tjam_esaj_segundo_grau' => 'TJAM-2',
        'tjms_esaj_primeiro_grau' => 'TJMS-1',
        'tjms_esaj_segundo_grau' => 'TJMS-2',
        'tjac_esaj_primeiro_grau' => 'TJAC-1',
        'tjam_esaj_primeiro_grau' => 'TJAM-1',
        // O sufixo PJE separa do acervo clássico do MESMO tribunal: em Minas as duas convivem.
        // TRT pelo `pjekz`: 22 regiões × 2 graus. `TRT<n>-<grau>`, como o eSAJ.
        'trt1_pje_consulta_api_primeiro_grau' => 'TRT1-1',
        'trt1_pje_consulta_api_segundo_grau' => 'TRT1-2',
        'trt2_pje_consulta_api_primeiro_grau' => 'TRT2-1',
        'trt2_pje_consulta_api_segundo_grau' => 'TRT2-2',
        'trt4_pje_consulta_api_primeiro_grau' => 'TRT4-1',
        'trt4_pje_consulta_api_segundo_grau' => 'TRT4-2',
        'trt5_pje_consulta_api_primeiro_grau' => 'TRT5-1',
        'trt5_pje_consulta_api_segundo_grau' => 'TRT5-2',
        'trt6_pje_consulta_api_primeiro_grau' => 'TRT6-1',
        'trt6_pje_consulta_api_segundo_grau' => 'TRT6-2',
        'trt7_pje_consulta_api_primeiro_grau' => 'TRT7-1',
        'trt7_pje_consulta_api_segundo_grau' => 'TRT7-2',
        'trt8_pje_consulta_api_primeiro_grau' => 'TRT8-1',
        'trt8_pje_consulta_api_segundo_grau' => 'TRT8-2',
        'trt9_pje_consulta_api_primeiro_grau' => 'TRT9-1',
        'trt9_pje_consulta_api_segundo_grau' => 'TRT9-2',
        'trt10_pje_consulta_api_primeiro_grau' => 'TRT10-1',
        'trt10_pje_consulta_api_segundo_grau' => 'TRT10-2',
        'trt11_pje_consulta_api_primeiro_grau' => 'TRT11-1',
        'trt11_pje_consulta_api_segundo_grau' => 'TRT11-2',
        'trt12_pje_consulta_api_primeiro_grau' => 'TRT12-1',
        'trt13_pje_consulta_api_primeiro_grau' => 'TRT13-1',
        'trt12_pje_consulta_api_segundo_grau' => 'TRT12-2',
        'trt13_pje_consulta_api_segundo_grau' => 'TRT13-2',
        'trt14_pje_consulta_api_primeiro_grau' => 'TRT14-1',
        'trt14_pje_consulta_api_segundo_grau' => 'TRT14-2',
        'trt15_pje_consulta_api_primeiro_grau' => 'TRT15-1',
        'trt15_pje_consulta_api_segundo_grau' => 'TRT15-2',
        'trt16_pje_consulta_api_primeiro_grau' => 'TRT16-1',
        'trt16_pje_consulta_api_segundo_grau' => 'TRT16-2',
        'trt17_pje_consulta_api_primeiro_grau' => 'TRT17-1',
        'trt17_pje_consulta_api_segundo_grau' => 'TRT17-2',
        'trt18_pje_consulta_api_primeiro_grau' => 'TRT18-1',
        'trt18_pje_consulta_api_segundo_grau' => 'TRT18-2',
        'trt19_pje_consulta_api_primeiro_grau' => 'TRT19-1',
        'trt19_pje_consulta_api_segundo_grau' => 'TRT19-2',
        'trt20_pje_consulta_api_primeiro_grau' => 'TRT20-1',
        'trt20_pje_consulta_api_segundo_grau' => 'TRT20-2',
        'trt21_pje_consulta_api_primeiro_grau' => 'TRT21-1',
        'trt21_pje_consulta_api_segundo_grau' => 'TRT21-2',
        'trt22_pje_consulta_api_primeiro_grau' => 'TRT22-1',
        'trt22_pje_consulta_api_segundo_grau' => 'TRT22-2',
        'trt23_pje_consulta_api_primeiro_grau' => 'TRT23-1',
        'trt23_pje_consulta_api_segundo_grau' => 'TRT23-2',
        'trt24_pje_consulta_api_primeiro_grau' => 'TRT24-1',
        'trt24_pje_consulta_api_segundo_grau' => 'TRT24-2',
        // O sufixo diz o SISTEMA de propósito: os dois são TRF6 e leem acervos distintos, e a
        // fita precisa mostrar por qual porta a resposta veio.
        'trf6_eproc_processos' => 'TRF6-EPR',
        'trf6_eproc_segundo_grau' => 'TRF6-EPR-2G',
        'trf2_eproc_rj_primeiro_grau' => 'TRF2-RJ',
        'trf2_eproc_es_primeiro_grau' => 'TRF2-ES',
        'trf2_eproc_segundo_grau' => 'TRF2-2G',
        'tjto_eproc_primeiro_grau' => 'TJTO-EPR-1G',
        'tjto_eproc_segundo_grau' => 'TJTO-EPR-2G',
        'trf4_processos_primeiro_grau' => 'TRF4-1',
        'trf4_processos_segundo_grau' => 'TRF4-2',
        'tjsp_eproc_distribuicao' => 'TJSP-EPR',
        'tjsp_eproc_distribuicao_primeiro_grau' => 'TJSP-EPR-1',
        'tjsp_eproc_distribuicao_segundo_grau' => 'TJSP-EPR-2',
        'tjsp_eproc_primeiro_grau' => 'TJSP-E1',
        'tjsp_eproc_segundo_grau' => 'TJSP-E2',
        'tjmg_eproc_primeiro_grau' => 'TJMG-1',
        'tjmg_pje_processos' => 'TJMG-P1',
        'tjrj_dcp_processos' => 'TJRJ-D1',
        'tjce_pje_primeiro_grau' => 'TJCE-P1',
        'tjce_pje_segundo_grau' => 'TJCE-P2',
        'tjap_pje_primeiro_grau' => 'TJAP-P1',
        'tjap_pje_segundo_grau' => 'TJAP-P2',
        'tjma_pje_primeiro_grau' => 'TJMA-P1',
        'tjma_pje_segundo_grau' => 'TJMA-P2',
        'tjro_pje_primeiro_grau' => 'TJRO-P1',
        'tjro_pje_segundo_grau' => 'TJRO-P2',
        'tjpe_pje_primeiro_grau' => 'TJPE-P1',
        'tjpe_pje_segundo_grau' => 'TJPE-P2',
        'trf5_pje_segundo_grau' => 'TRF5-P2',
        'trf5_pje_primeiro_grau' => 'TRF5-P1',
        'trf3_pje_primeiro_grau' => 'TRF3-P1',
        'trf3_pje_segundo_grau' => 'TRF3-P2',
        'tjrn_pje_primeiro_grau' => 'TJRN-P1',
        'tjrn_pje_segundo_grau' => 'TJRN-P2',
        'tjpb_pje_primeiro_grau' => 'TJPB-P1',
        'tjrr_projudi_primeiro_grau' => 'TJRR-J1',
        'tjpa_processos_primeiro_grau' => 'TJPA-P1',
        'pdpj_processos_tjes' => 'TJES-PDPJ',
        'pdpj_processos_tjpi' => 'TJPI-PDPJ',
        'pdpj_processos_tjrs' => 'TJRS-PDPJ',
        'pdpj_processos_tjam' => 'TJAM-PDPJ',
        'pdpj_processos_tjpr' => 'TJPR-PDPJ',
        'pdpj_processos_stj' => 'STJ-PDPJ',
        'pdpj_processos_tse' => 'TSE-PDPJ',
        'pdpj_processos_tjmsp' => 'TJMSP-PDPJ',
        'pdpj_processos_tjmmg' => 'TJMMG-PDPJ',
        'pdpj_processos_tjmrs' => 'TJMRS-PDPJ',
        'pdpj_processos_tjac' => 'TJAC-PDPJ',
        'pdpj_processos_tjal' => 'TJAL-PDPJ',
        'pdpj_processos_tjap' => 'TJAP-PDPJ',
        'pdpj_processos_tjba' => 'TJBA-PDPJ',
        'pdpj_processos_tjce' => 'TJCE-PDPJ',
        'pdpj_processos_tjdft' => 'TJDFT-PDPJ',
        'pdpj_processos_tjgo' => 'TJGO-PDPJ',
        'pdpj_processos_tjma' => 'TJMA-PDPJ',
        'pdpj_processos_tjmt' => 'TJMT-PDPJ',
        'pdpj_processos_tjms' => 'TJMS-PDPJ',
        'pdpj_processos_tjmg' => 'TJMG-PDPJ',
        'pdpj_processos_tjpa' => 'TJPA-PDPJ',
        'pdpj_processos_tjpb' => 'TJPB-PDPJ',
        'pdpj_processos_tjpe' => 'TJPE-PDPJ',
        'pdpj_processos_tjrj' => 'TJRJ-PDPJ',
        'pdpj_processos_tjrn' => 'TJRN-PDPJ',
        'pdpj_processos_tjro' => 'TJRO-PDPJ',
        'pdpj_processos_tjrr' => 'TJRR-PDPJ',
        'pdpj_processos_tjsc' => 'TJSC-PDPJ',
        'pdpj_processos_tjse' => 'TJSE-PDPJ',
        'pdpj_processos_tjsp' => 'TJSP-PDPJ',
        'pdpj_processos_tjto' => 'TJTO-PDPJ',
        'pdpj_processos_trf1' => 'TRF1-PDPJ',
        'pdpj_processos_trf2' => 'TRF2-PDPJ',
        'pdpj_processos_trf3' => 'TRF3-PDPJ',
        'pdpj_processos_trf4' => 'TRF4-PDPJ',
        'pdpj_processos_trf5' => 'TRF5-PDPJ',
        'pdpj_processos_trf6' => 'TRF6-PDPJ',
        'tjpr_scmpp_primeiro_grau' => 'TJPR-1',
        'tjpr_scmpp_segundo_grau' => 'TJPR-2',
        'tjpr_projudi_primeiro_grau' => 'TJPR-PJ-1',
        'tjpr_projudi_segundo_grau' => 'TJPR-PJ-2',
        'tjgo_projudi_processos' => 'TJGO-PJ',
        'tjgo_projudi_processos_primeiro_grau' => 'TJGO-1',
        'tjgo_projudi_processos_segundo_grau' => 'TJGO-2',
        'tjmt_processos' => 'TJMT',
        'tjmt_processos_primeiro_grau' => 'TJMT-1',
        'tjmt_processos_segundo_grau' => 'TJMT-2',
        'trf1_pje_primeiro_grau' => 'TRF1-1',
        'trf1_pje_segundo_grau' => 'TRF1-2',
        'tjrs_eproc_primeiro_grau' => 'TJRS-1',
        'tjsc_eproc_primeiro_grau' => 'TJSC-1',
        'tjmg_eproc_segundo_grau' => 'TJMG-2',
        'tjrs_eproc_segundo_grau' => 'TJRS-2',
        'tjsc_eproc_segundo_grau' => 'TJSC-2',
        'tjpr_eproc_primeiro_grau' => 'TJPR-E1',
        'tjpr_eproc_segundo_grau' => 'TJPR-E2',
        'tjac_eproc_primeiro_grau' => 'TJAC-1',
        'tjac_eproc_segundo_grau' => 'TJAC-2',
        'tjms_eproc_primeiro_grau' => 'TJMS-1',
        'tjms_eproc_segundo_grau' => 'TJMS-2',
        'tjse_eproc_primeiro_grau' => 'TJSE-1',
        'tjba_eproc_primeiro_grau' => 'TJBA-E1',
        'tjto_sproc_historico' => 'TJTO-SPROC',
        'tjba_saj_primeiro_grau' => 'TJBA-S1',
        'tjba_saj_segundo_grau' => 'TJBA-S2',
        'tjba_pje_primeiro_grau' => 'TJBA-P1',
        'tjba_projudi_primeiro_grau' => 'TJBA-J1',
        'tjba_pje_segundo_grau' => 'TJBA-P2',
        'tjba_carteira_cnpj' => 'TJBA-CART',
        'tjba_carteira_falencias_cnpj' => 'TJBA-FAL',
        'tjrj_eproc_primeiro_grau' => 'TJRJ-1',
        'tjrj_eproc_segundo_grau' => 'TJRJ-2',
        'tjdft_pje_primeiro_grau' => 'TJDFT-1',
        'tjdft_pje_segundo_grau' => 'TJDFT-2',
        'datajud_historico' => 'CNJ-HIST',
        'tjsp_segundo_grau' => 'TJSP-2',
        'tjrj_processos' => 'TJRJ-PROC',
        'tjrj_eproc_processos' => 'TJRJ-EPROC',
        // 2026-07-30: sem estarem aqui, a coluna CERTIDÕES da tabela mostrava "—" e a análise do
        // lote dizia "1 sem fontes de regularidade" para quem acabou de PAGAR por uma delas. O card
        // aparecia, mas o resumo da linha negava a consulta.
        'cepim' => 'CEPIM',
        'leniencia' => 'LENIÊNCIA',
        'ceaf' => 'CEAF',
        'tce_sp_apenados' => 'TCE-SP',
        'cenprot_sp_protestos' => 'PROT-SP',
        'antecedentes_sp' => 'ANTEC-SP',
        // 2026-07-30, mesma varredura: estas nunca tiveram sigla desde que foram escritas. Todas
        // dormentes atrás do gate — `certidao_tjrj` está liberada mas PAUSADA na origem
        // (`CONSULTAS_FONTES_PAUSADAS`), então nenhuma chegou a cobrar invisível. Guard novo em
        // `TodaFonteRenderizavelTest` impede a próxima.
        'certidao_tjes' => 'TJES',
        'certidao_tjes_civel_2g' => 'TJES-CIV-2G',
        'certidao_tjes_criminal_2g' => 'TJES-CRI-2G',
        'certidao_tjpa_civel' => 'TJPA-CIV',
        'certidao_trf3' => 'TRF3',
        'certidao_trf3_direta' => 'TRF3',
        'certidao_trf3_criminal' => 'TRF3-CRI',
        'certidao_trf3_eleitoral' => 'TRF3-ELE',
        'trf2_processos' => 'TRF2-PROC',
        'trf5_processos' => 'TRF5-PROC',
        // `quitacao_eleitoral` já ocupa 'TSE' — esta é a busca de PROCESSOS no TSE, outra fonte.
        'tse_processos' => 'TSE-PROC',
        'nirf_imovel' => 'NIRF',
        'nirf_imovel_direta' => 'NIRF',
        // Certidão da SPU: documento com código de controle, não ficha (a ficha é `spu_dados_imoveis`).
        'spu_certidao_imoveis' => 'SPU-CERT',
    ];

    // Órgão oficial dono de cada fonte — nomeado na mensagem de falha p/ deixar claro que a
    // indisponibilidade é na ORIGEM (governo/Caixa/etc.), não no OficialData. Público: fonte
    // única também do campo `orgao` do registro de certidões (CertidaoRegistro).
    public const ORGAO = [
        'certidao_tjpa_civel' => 'O Tribunal de Justiça do Estado do Pará (TJPA)',
        'certidao_tjgo_civel_1g_pf' => 'O Tribunal de Justiça do Estado de Goiás',
        'certidao_tjgo_criminal_1g_pf' => 'O Tribunal de Justiça do Estado de Goiás',
        'certidao_tjgo_civel_2g_pf' => 'O Tribunal de Justiça do Estado de Goiás',
        'certidao_tjgo_criminal_2g_pf' => 'O Tribunal de Justiça do Estado de Goiás',
        'certidao_tjgo_civel_2g_pj' => 'O Tribunal de Justiça do Estado de Goiás',
        'certidao_tjgo_criminal_2g_pj' => 'O Tribunal de Justiça do Estado de Goiás (TJGO)',
        'certidao_tjgo_civel_1g_pj' => 'O Tribunal de Justiça do Estado de Goiás (TJGO)',
        'certidao_tjgo_criminal_1g_pj' => 'O Tribunal de Justiça do Estado de Goiás (TJGO)',
        'certidao_tjgo_licitacao' => 'O Tribunal de Justiça do Estado de Goiás (TJGO)',
        'certidao_tjgo_manual_1g_pf' => 'O Tribunal de Justiça do Estado de Goiás (TJGO)',
        'certidao_tjgo_manual_2g_pf' => 'O Tribunal de Justiça do Estado de Goiás (TJGO)',
        'certidao_tjgo_manual_2g_pj' => 'O Tribunal de Justiça do Estado de Goiás (TJGO)',
        'certidao_tjgo_autoria_pf' => 'O Tribunal de Justiça do Estado de Goiás (TJGO)',
        'certidao_tjgo_autoria_pj' => 'O Tribunal de Justiça do Estado de Goiás (TJGO)',
        'certidao_tjgo_execucao' => 'O Tribunal de Justiça do Estado de Goiás (TJGO)',
        'certidao_tjgo_interdicao' => 'O Tribunal de Justiça do Estado de Goiás (TJGO)',
        'certidao_tjgo_pratica_forense' => 'O Tribunal de Justiça do Estado de Goiás (TJGO)',
        'certidao_tjgo_narrativa_digital' => 'O Tribunal de Justiça do Estado de Goiás (TJGO)',
        'certidao_tjgo_narrativa_fisica' => 'O Tribunal de Justiça do Estado de Goiás (TJGO)',
        'certidao_tjto_civel_1g' => 'O Tribunal de Justiça do Estado do Tocantins (TJTO)',
        'certidao_tjto_criminal_1g' => 'O Tribunal de Justiça do Estado do Tocantins (TJTO)',
        'certidao_tjto_falencia_1g' => 'O Tribunal de Justiça do Estado do Tocantins (TJTO)',
        'certidao_tjto_execucao_fiscal_1g' => 'O Tribunal de Justiça do Estado do Tocantins (TJTO)',
        'certidao_tjto_geral_1g' => 'O Tribunal de Justiça do Estado do Tocantins (TJTO)',
        'certidao_tjto_tutela_curatela_1g' => 'O Tribunal de Justiça do Estado do Tocantins (TJTO)',
        'certidao_tjto_civel_2g' => 'O Tribunal de Justiça do Estado do Tocantins (TJTO)',
        'certidao_tjto_criminal_2g' => 'O Tribunal de Justiça do Estado do Tocantins (TJTO)',
        'certidao_tjto_geral_2g' => 'O Tribunal de Justiça do Estado do Tocantins (TJTO)',
        'cnd_federal' => 'A Receita Federal/PGFN',
        'cnd_estadual' => 'A Secretaria da Fazenda Estadual (SEFAZ)',
        'cnd_estadual_propria' => 'A Secretaria da Fazenda Estadual (SEFAZ)',
        'cnd_municipal' => 'A Prefeitura',
        'cnd_municipal_direta' => 'A Prefeitura',
        'cnd_imovel_municipal' => 'A Prefeitura',
        'cnd_estadual_direta_mg' => 'A Secretaria de Estado de Fazenda de Minas Gerais (SEFAZ-MG)',
        'cnd_federal_direta' => 'A Receita Federal/PGFN',
        'cnd_obra' => 'A Receita Federal (Cadastro Nacional de Obras)',
        'cndt' => 'O Tribunal Superior do Trabalho (TST)',
        'crf_fgts' => 'A Caixa Econômica Federal',
        'sintegra' => 'O SINTEGRA (SEFAZ)',
        'certidao_stj' => 'O Superior Tribunal de Justiça (STJ)',
        'certidao_stj_direta' => 'O Superior Tribunal de Justiça (STJ)',
        'certidao_trf' => 'A Justiça Federal (TRFs)',
        'certidao_trf_criminal' => 'A Justiça Federal (TRFs), no criminal',
        'certidao_trf_direta' => 'A Justiça Federal (TRFs)',
        'certidao_trf_criminal_direta' => 'A Justiça Federal (TRFs), no criminal',
        'certidao_trf_eleitoral' => 'A Justiça Federal (TRFs), para fins eleitorais',
        'ceat_trt' => 'O Tribunal Regional do Trabalho (TRT)',
        'ceat_trt_digital' => 'O Tribunal Regional do Trabalho (TRT), no acervo eletrônico',
        'ceat_trt_digital_direta' => 'O Tribunal Regional do Trabalho (TRT), no acervo eletrônico',
        'ceat_trt_direta' => 'O Tribunal Regional do Trabalho (TRT)',
        'certidao_tjms' => 'O Tribunal de Justiça de Mato Grosso do Sul (TJMS)',
        'certidao_tjms_direta' => 'O Tribunal de Justiça de Mato Grosso do Sul (TJMS)',
        'certidao_tjms_criminal' => 'O Tribunal de Justiça de Mato Grosso do Sul (TJMS)',
        'certidao_tjms_falencia' => 'O Tribunal de Justiça de Mato Grosso do Sul (TJMS)',
        'certidao_tjms_crime_militar' => 'O Tribunal de Justiça de Mato Grosso do Sul (TJMS)',
        'certidao_tjms_inventarios' => 'O Tribunal de Justiça de Mato Grosso do Sul (TJMS)',
        'certidao_tjrs_civel' => 'O Tribunal de Justiça do Rio Grande do Sul (TJRS)',
        'certidao_tjrs_falencia' => 'O Tribunal de Justiça do Rio Grande do Sul (TJRS)',
        'certidao_tjrs_familia' => 'O Tribunal de Justiça do Rio Grande do Sul (TJRS)',
        'certidao_tjrs_orfanologica' => 'O Tribunal de Justiça do Rio Grande do Sul (TJRS)',
        'certidao_tjrs_insolvencia' => 'O Tribunal de Justiça do Rio Grande do Sul (TJRS)',
        'certidao_tjrs_execucao_patrimonial' => 'O Tribunal de Justiça do Rio Grande do Sul (TJRS)',
        'certidao_tjrs_execucao_fiscal' => 'O Tribunal de Justiça do Rio Grande do Sul (TJRS)',
        'certidao_tjrs_folha_corrida' => 'O Tribunal de Justiça do Rio Grande do Sul (TJRS)',
        'certidao_tjrs_criminal' => 'O Tribunal de Justiça do Rio Grande do Sul (TJRS)',
        'certidao_tjrs_inelegibilidade_criminal' => 'O Tribunal de Justiça do Rio Grande do Sul (TJRS)',
        'certidao_tjrs_inelegibilidade_civel' => 'O Tribunal de Justiça do Rio Grande do Sul (TJRS)',
        'certidao_tjba_civel' => 'O Tribunal de Justiça do Estado da Bahia (TJBA)',
        'certidao_tjba_falencia' => 'O Tribunal de Justiça do Estado da Bahia (TJBA)',
        'certidao_tjba_criminal' => 'O Tribunal de Justiça do Estado da Bahia (TJBA)',
        'certidao_tjba_criminal_2g' => 'O Tribunal de Justiça do Estado da Bahia (TJBA)',
        'certidao_tjba_juizado_civel' => 'O Tribunal de Justiça do Estado da Bahia (TJBA)',
        'certidao_tjba_inventario' => 'O Tribunal de Justiça do Estado da Bahia (TJBA)',
        'certidao_tjba_interdicao' => 'O Tribunal de Justiça do Estado da Bahia (TJBA)',
        'certidao_tjba_eleitoral_2g' => 'O Tribunal de Justiça do Estado da Bahia (TJBA)',
        'certidao_tjba_juizado_criminal' => 'O Tribunal de Justiça do Estado da Bahia (TJBA)',
        'certidao_tjmt_civel' => 'O Tribunal de Justiça do Estado de Mato Grosso (TJMT)',
        'certidao_tjmt_criminal' => 'O Tribunal de Justiça do Estado de Mato Grosso (TJMT)',
        'certidao_tjmt_civel_2g' => 'O Tribunal de Justiça do Estado de Mato Grosso (TJMT)',
        'certidao_tjmt_criminal_2g' => 'O Tribunal de Justiça do Estado de Mato Grosso (TJMT)',
        'certidao_tjmt_eleitoral_1g' => 'O Tribunal de Justiça do Estado de Mato Grosso (TJMT)',
        'certidao_tjmt_eleitoral_2g' => 'O Tribunal de Justiça do Estado de Mato Grosso (TJMT)',
        'certidao_tjdft_civel' => 'O Tribunal de Justiça do Distrito Federal e dos Territórios (TJDFT)',
        'certidao_tjdft_falencia' => 'O Tribunal de Justiça do Distrito Federal e dos Territórios (TJDFT)',
        'certidao_tjdft_criminal' => 'O Tribunal de Justiça do Distrito Federal e dos Territórios (TJDFT)',
        'certidao_tjdft_especial' => 'O Tribunal de Justiça do Distrito Federal e dos Territórios (TJDFT)',
        'certidao_tjrj_civel' => 'O Tribunal de Justiça do Rio de Janeiro (TJRJ)',
        'certidao_tjrj_falencia' => 'O Tribunal de Justiça do Rio de Janeiro (TJRJ)',
        'certidao_tjrj_criminal' => 'O Tribunal de Justiça do Rio de Janeiro (TJRJ)',
        'certidao_tjrj_fazendaria' => 'O Tribunal de Justiça do Rio de Janeiro (TJRJ)',
        'certidao_florestal_mg' => 'O Instituto Estadual de Florestas de Minas Gerais (IEF)',
        'cetesb_cnd' => 'A CETESB (Companhia Ambiental do Estado de São Paulo)',
        'cartorio_pj_certidao' => 'O Cartório de Registro Civil de Pessoa Jurídica',
        'svma_certidao_ambiental' => 'A Secretaria do Verde e do Meio Ambiente de São Paulo (SVMA)',
        'pref_sp_multas_unai' => 'A Subprefeitura da Prefeitura de São Paulo (UNAI)',
        'certidao_mpsp_civel' => 'O Ministério Público de São Paulo (MPSP)',
        'certidao_mpsp_criminal' => 'O Ministério Público de São Paulo (MPSP), no criminal',
        'obito_registro' => 'A base nacional do registro civil (CRC/ON-RCPN)',
        'certidao_obito' => 'O cartório de registro civil das pessoas naturais (CRC/ON-RCPN)',
        'certidao_tjsp' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'certidao_tjsp_civel_2grau' => 'O Tribunal de Justiça de São Paulo (TJSP), no 2º grau',
        'certidao_tjsp_criminal_2grau' => 'O Tribunal de Justiça de São Paulo (TJSP), no 2º grau criminal',
        'certidao_tjsp_criminal_eproc' => 'O Tribunal de Justiça de São Paulo (TJSP), no eproc criminal',
        'certidao_tjsp_falencias' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'certidao_tjsp_inventarios' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'certidao_tjsp_civel' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'certidao_tjsp_criminal' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'certidao_tjsp_execucao_penal' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'certidao_tjsp_direta' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'certidao_tjsp_civel_2grau_direta' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'certidao_tjsp_criminal_eproc_direta' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'certidao_tjsp_falencias_direta' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'certidao_tjsp_inventarios_direta' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'certidao_tjsp_civel_direta' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'certidao_tjsp_criminal_direta' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'certidao_tjsp_execucao_penal_direta' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'certidao_tjsc' => 'O Tribunal de Justiça de Santa Catarina (TJSC)',
        'certidao_mpt' => 'O Ministério Público do Trabalho (MPT)',
        'certidao_mpt_direta' => 'O Ministério Público do Trabalho (MPT)',
        'certidao_mpf' => 'O Ministério Público Federal (MPF)',
        'certidao_mpf_direta' => 'O Ministério Público Federal (MPF)',
        'certidao_tcu' => 'O Tribunal de Contas da União (TCU)',
        'tcu_cnp' => 'O Tribunal de Contas da União (TCU)',
        'tcu_cni_inidoneo' => 'O Tribunal de Contas da União (TCU)',
        'tcu_cni_inabilitado' => 'O Tribunal de Contas da União (TCU)',
        'tcu_contas_irregulares' => 'O Tribunal de Contas da União (TCU)',
        'tcu_contas_irregulares_eleitoral' => 'O Tribunal de Contas da União (TCU)',
        // Quem emite a certidão de inteiro teor é o CARTÓRIO, não um tribunal — o ONR só é o portal
        // por onde ela é pedida. Sem esta linha, o registro canônico ficava sem órgão e o aviso de
        // "origem fora do ar" dizia "o órgão oficial responsável".
        'registradores_certidao' => 'O Registro de Imóveis (Registro de Imóveis)',
        'registradores_cadeia_dominial' => 'O Registro de Imóveis (Registro de Imóveis)',
        'registradores_certidao_onus' => 'O Registro de Imóveis (Registro de Imóveis)',
        'registradores_certidao_vintenaria' => 'O Registro de Imóveis (Registro de Imóveis)',
        'registradores_certidao_transcricao' => 'O Registro de Imóveis (Registro de Imóveis)',
        'registradores_documento_arquivado' => 'O Registro de Imóveis (Registro de Imóveis)',
        'registradores_certidao_propriedade' => 'O Registro de Imóveis (Registro de Imóveis)',
        'registradores_certidao_pacto' => 'O Registro de Imóveis (Registro de Imóveis)',
        'registradores_certidao_condominio' => 'O Registro de Imóveis (Registro de Imóveis)',
        'registradores_certidao_livro3_garantias' => 'O Registro de Imóveis (Registro de Imóveis)',
        'registradores_certidao_livro3_auxiliar' => 'O Registro de Imóveis (Registro de Imóveis)',
        'registradores_certidao_situacao_juridica' => 'O Registro de Imóveis (Registro de Imóveis)',
        'registradores_certidao_agronegocio' => 'O Registro de Imóveis (Registro de Imóveis)',
        'registradores_certidao_quesitos' => 'O Registro de Imóveis (Registro de Imóveis)',
        'registradores_certidao_negativa_penhor' => 'O Registro de Imóveis (Registro de Imóveis)',
        'registradores_certidao_usucapiao' => 'O Registro de Imóveis (Registro de Imóveis)',
        'registradores_pesquisa_qualificada' => 'O Registro de Imóveis (Registro de Imóveis)',
        'pesquisa_previa_nacional' => 'O Registro de Imóveis (Registro de Imóveis)',
        'registradores_monitor_registral' => 'O Registro de Imóveis (Registro de Imóveis)',
        'registradores_eprotocolo' => 'O Registro de Imóveis (Registro de Imóveis)',
        'improbidade' => 'O Conselho Nacional de Justiça (CNJ)',
        'cgu_cnc' => 'A Controladoria-Geral da União (CGU)',
        'cgu_cnc_agente_publico' => 'A Controladoria-Geral da União (CGU)',
        'ceis' => 'O Portal da Transparência (CGU)',
        'cnep' => 'O Portal da Transparência (CGU)',
        'protestos' => 'A base nacional de protestos (cartórios de protesto)',
        'protestos_resumo' => 'A base nacional de protestos (cartórios de protesto)',
        // Quem registra óbito é o CARTÓRIO de registro civil — a base consultada é revendida, mas
        // o aviso de "origem fora do ar" tem de nomear quem detém o registro, não o revendedor.
        'garantia_safra' => 'O Portal da Transparência da CGU',
        'obito' => 'O cartório de registro civil (base nacional de óbitos)',
        'obito_parentescos' => 'A base cadastral de pessoas físicas e o registro civil',
        'falencias' => 'O Tribunal Superior do Trabalho (TST)',
        'pgfn_devedores' => 'A Procuradoria-Geral da Fazenda Nacional (PGFN)',
        'cadin_nacional' => 'A base nacional de dívida ativa',
        // Base privada: o aviso de "origem fora do ar" nomeia o bureau, nunca um órgão.
        'credito_score_pf' => 'O bureau de crédito (base privada)',
        'credito_score_pj' => 'O bureau de crédito (base privada)',
        'cadastro_quod' => 'O bureau de crédito Quod (base privada)',
        'quod_restritivo_acoes' => 'O bureau de crédito Quod (base privada)',
        'renda_presumida' => 'O bureau de crédito (base privada)',
        'valor_imovel_vendas' => 'A prefeitura, nos dados públicos do ITBI',
        'mapa_propriedade' => 'SICAR, Ibama, ICMBio, Incra, MMA, Funai, INPE, IBGE e Banco Central (via MapBiomas)',
        'ambiental_documento' => 'O Ibama e o ICMBio',
        'ibama_embargos' => 'O Instituto Brasileiro do Meio Ambiente (IBAMA)',
        'ibama_debitos' => 'O Instituto Brasileiro do Meio Ambiente (IBAMA)',
        'ibama_regularidade' => 'O Instituto Brasileiro do Meio Ambiente (IBAMA)',
        'ibama_autuacoes' => 'O Instituto Brasileiro do Meio Ambiente (IBAMA)',
        'cetesb_licenciamento' => 'A CETESB (órgão ambiental de São Paulo)',
        'cetesb_areas_contaminadas' => 'A CETESB (órgão ambiental de São Paulo)',
        'ccc_ie' => 'O Cadastro Centralizado de Contribuintes (SVRS/SEFAZ)',
        'geosampa_melhoramento_viario' => 'A Prefeitura de São Paulo (base cartográfica do Município)',
        'geosampa_tombamento' => 'A Prefeitura de São Paulo (CONPRESP, CONDEPHAAT e IPHAN)',
        'geosampa_imovel_notificado' => 'A Prefeitura de São Paulo (SMUL: função social da propriedade)',
        'geosampa_tca' => 'A Prefeitura de São Paulo (SVMA)',
        'geosampa_vegetacao_significativa' => 'A Prefeitura de São Paulo (SVMA)',
        'geosampa_areas_contaminadas' => 'A Prefeitura de São Paulo (SVMA e SIGAC)',
        'geosampa_geotecnico' => 'A Prefeitura de São Paulo (carta geotécnica e Defesa Civil)',
        'geosampa_desapropriacao' => 'A Prefeitura de São Paulo (acervo de plantas de desapropriação)',
        'geosampa_metro_cptm' => 'A Prefeitura de São Paulo (base cartográfica de Metrô e CPTM)',
        'siam_processos' => 'O SIAM/MG (sistema ambiental de Minas Gerais)',
        'certidao_trf6_civel' => 'A Justiça Federal de Minas Gerais (TRF6)',
        'certidao_trf6_criminal' => 'A Justiça Federal de Minas Gerais (TRF6)',
        'certidao_trf6_civel_direta' => 'A Justiça Federal de Minas Gerais (TRF6)',
        'certidao_trf6_criminal_direta' => 'A Justiça Federal de Minas Gerais (TRF6)',
        'certidao_trf6_eleitoral' => 'A Justiça Federal de Minas Gerais (TRF6), para fins eleitorais',
        'certidao_trf3_criminal' => 'A Justiça Federal de São Paulo e Mato Grosso do Sul (TRF3)',
        'certidao_trf3_eleitoral' => 'A Justiça Federal de São Paulo e Mato Grosso do Sul (TRF3), para fins eleitorais',
        'certidao_tjmg_civel' => 'O Tribunal de Justiça de Minas Gerais (TJMG)',
        'certidao_tjmg_criminal' => 'O Tribunal de Justiça de Minas Gerais (TJMG)',
        'tjmg_processos' => 'O Tribunal de Justiça de Minas Gerais (TJMG)',
        'sefaz_mg_cadin' => 'O CADIN de Minas Gerais (SEFAZ-MG)',
        'sefaz_sp_cadin' => 'O CADIN do estado de São Paulo (SEFAZ-SP)',
        'sefaz_mg_protesto' => 'A Fazenda de Minas Gerais (SEFAZ-MG)',
        'bcb_valores_receber' => 'O Banco Central do Brasil (BCB)',
        'inpi_marcas_titular' => 'O Instituto Nacional da Propriedade Industrial (INPI)',
        'sigef_parcelas' => 'O INCRA (SIGEF)',
        'sigef_detalhes_parcela' => 'O INCRA (SIGEF)',
        'vinculos_societarios' => 'A base de vínculos societários',
        // Sem nome de órgão de propósito: a origem é FORNECEDOR EXTERNO, base revendida, e
        // não o RENAVAM. Escrever "O DETRAN" aqui daria fé pública a um agregador.
        'historico_veicular' => 'A base nacional de veículos por documento',
        // Mesma regra da linha acima: o dado nasce no Detran, mas chega por agregador. Escrever
        // "O DETRAN" daria fé pública a quem revende — e é justamente a fé pública que falta aqui.
        'confirmacao_veicular' => 'O registro de veículos consultado por placa',
        // Família AppConsultaAi (fora de venda): base agregada, nunca o órgão nem o revendedor.
        'serasa' => 'O bureau de crédito Serasa (base privada)',
        'veicular_base_nacional' => 'O registro de veículos consultado por placa',
        'veicular_buskar_total' => 'O registro de veículos consultado por placa',
        'veicular_recall' => 'O registro de veículos consultado por placa',
        'veicular_fipe' => 'O registro de veículos consultado por placa',
        'veicular_proprietario_atual' => 'O registro de veículos consultado por placa',
        'veicular_agregados' => 'O registro de veículos consultado por placa',
        'veicular_sinistro' => 'O registro de veículos consultado por placa',
        'veicular_renajud' => 'O registro de veículos consultado por placa',
        'veicular_renainf' => 'O registro de veículos consultado por placa',
        'veicular_gravame' => 'O registro de veículos consultado por placa',
        'veicular_endereco_telefone_placa' => 'O registro de veículos consultado por placa',
        'veicular_roubo_furto' => 'O registro de veículos consultado por placa',
        'veicular_leilao_score' => 'O registro de veículos consultado por placa',
        // Mesma regra das duas linhas acima, e aqui não há sequer um órgão por trás para tentar
        // nomear: quem responde é uma base agregada de cadastro de pessoas físicas.
        'busca_cpf_por_nome' => 'A base de cadastro de pessoas físicas consultada por nome',
        'titular_telefone' => 'A base de titularidade de linhas telefônicas',
        'titular_email' => 'A base de cadastro consultada por e-mail',
        'participacao_societaria' => 'A base de sócios da Receita Federal',
        'pesquisa_previa_bens' => 'O Registro de Imóveis',
        'cadastro_pf' => 'A Receita Federal',
        'quitacao_eleitoral' => 'O Tribunal Superior Eleitoral (TSE)',
        'antecedentes_pf' => 'A Polícia Federal',
        'mandado_prisao' => 'O Conselho Nacional de Justiça (CNJ/BNMP)',
        'mte_certidao_debitos' => 'O Ministério do Trabalho e Emprego (MTE)',
        'mte_certidao_debitos_direta' => 'O Ministério do Trabalho e Emprego (MTE)',
        'sit_trabalho_escravo' => 'A Secretaria de Inspeção do Trabalho (SIT/MTE)',
        'rfb_representacao_penal' => 'A Receita Federal',
        'pref_sp_ccm' => 'A Prefeitura de São Paulo',
        'pref_sp_divida_ativa' => 'A Prefeitura de São Paulo',
        'pref_sp_cadin' => 'A Prefeitura de São Paulo',
        'mp_sp_inquerito_civil' => 'O Ministério Público do Estado de São Paulo (MP-SP)',
        'pge_sp_divida_ativa' => 'A Procuradoria-Geral do Estado de São Paulo (PGE-SP)',
        'pge_sp_cndt' => 'A Procuradoria-Geral do Estado de São Paulo (PGE-SP)',
        'sivisa_sp' => 'A Vigilância Sanitária do Estado de São Paulo (SIVISA)',
        'carf_processo' => 'O Conselho Administrativo de Recursos Fiscais (CARF)',
        'comprot_processo' => 'O sistema COMPROT do Ministério da Fazenda',
        'cade_processos' => 'O Conselho Administrativo de Defesa Econômica (CADE)',
        'cvm_processo_administrativo' => 'A Comissão de Valores Mobiliários (CVM)',
        'cnj_seeu_processos' => 'O Sistema Eletrônico de Execução Unificado (SEEU/CNJ)',
        'ofac_sancoes' => 'O serviço de sanções do Tesouro dos Estados Unidos (OFAC)',
        'onu_sancoes' => 'O Conselho de Segurança das Nações Unidas (ONU)',
        'ue_sancoes' => 'A lista de sanções da União Europeia',
        'uk_sancoes' => 'A lista de sanções do Reino Unido',
        'pep_cgu' => 'A Controladoria-Geral da União (CGU)',
        'icij_offshore_leaks' => 'A base Offshore Leaks do ICIJ',
        'tjsp_primeiro_grau' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'tjsp_esaj_primeiro_grau' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'tjsp_esaj_segundo_grau' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'tjsp_eproc_primeiro_grau' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'tjsp_eproc_segundo_grau' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'tjal_esaj_primeiro_grau' => 'O Tribunal de Justiça de Alagoas (TJAL)',
        'tjal_eproc_primeiro_grau' => 'O Tribunal de Justiça de Alagoas (TJAL)',
        'tjal_eproc_segundo_grau' => 'O Tribunal de Justiça de Alagoas (TJAL)',
        'tjce_esaj_primeiro_grau' => 'O Tribunal de Justiça do Ceará (TJCE)',
        'tjac_esaj_primeiro_grau' => 'O Tribunal de Justiça do Acre (TJAC)',
        'tjam_esaj_primeiro_grau' => 'O Tribunal de Justiça do Amazonas (TJAM)',
        // As federais dizem o ALCANCE: "TRF1" não diz a um advogado de Goiás que ele está incluído.
        // TRT pelo `pjekz`: a região por extenso já diz o ALCANCE (a sigla sozinha não diz).
        'trt1_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 1ª Região (Rio de Janeiro)',
        'trt1_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 1ª Região (Rio de Janeiro)',
        'trt2_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 2ª Região (São Paulo, capital e Grande São Paulo)',
        'trt2_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 2ª Região (São Paulo, capital e Grande São Paulo)',
        'trt4_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 4ª Região (Rio Grande do Sul)',
        'trt4_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 4ª Região (Rio Grande do Sul)',
        'trt5_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 5ª Região (Bahia)',
        'trt5_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 5ª Região (Bahia)',
        'trt6_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 6ª Região (Pernambuco)',
        'trt6_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 6ª Região (Pernambuco)',
        'trt7_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 7ª Região (Ceará)',
        'trt7_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 7ª Região (Ceará)',
        'trt8_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 8ª Região (Pará e Amapá)',
        'trt8_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 8ª Região (Pará e Amapá)',
        'trt9_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 9ª Região (Paraná)',
        'trt9_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 9ª Região (Paraná)',
        'trt10_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 10ª Região (Distrito Federal e Tocantins)',
        'trt10_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 10ª Região (Distrito Federal e Tocantins)',
        'trt11_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 11ª Região (Amazonas e Roraima)',
        'trt11_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 11ª Região (Amazonas e Roraima)',
        'trt12_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 12ª Região (Santa Catarina)',
        'trt13_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 13ª Região (Paraíba)',
        'trt12_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 12ª Região (Santa Catarina)',
        'trt13_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 13ª Região (Paraíba)',
        'trt14_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 14ª Região (Rondônia e Acre)',
        'trt14_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 14ª Região (Rondônia e Acre)',
        'trt15_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 15ª Região (São Paulo: Campinas e interior)',
        'trt15_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 15ª Região (São Paulo: Campinas e interior)',
        'trt16_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 16ª Região (Maranhão)',
        'trt16_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 16ª Região (Maranhão)',
        'trt17_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 17ª Região (Espírito Santo)',
        'trt17_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 17ª Região (Espírito Santo)',
        'trt18_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 18ª Região (Goiás)',
        'trt18_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 18ª Região (Goiás)',
        'trt19_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 19ª Região (Alagoas)',
        'trt19_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 19ª Região (Alagoas)',
        'trt20_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 20ª Região (Sergipe)',
        'trt20_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 20ª Região (Sergipe)',
        'trt21_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 21ª Região (Rio Grande do Norte)',
        'trt21_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 21ª Região (Rio Grande do Norte)',
        'trt22_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 22ª Região (Piauí)',
        'trt22_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 22ª Região (Piauí)',
        'trt23_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 23ª Região (Mato Grosso)',
        'trt23_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 23ª Região (Mato Grosso)',
        'trt24_pje_consulta_api_primeiro_grau' => 'O Tribunal Regional do Trabalho da 24ª Região (Mato Grosso do Sul)',
        'trt24_pje_consulta_api_segundo_grau' => 'O Tribunal Regional do Trabalho da 24ª Região (Mato Grosso do Sul)',
        'datajud_historico' => 'A base processual do Conselho Nacional de Justiça (DataJud)',
        'tjsp_segundo_grau' => 'O Tribunal de Justiça de São Paulo (TJSP)',
        'tjrj_processos' => 'O Tribunal de Justiça do Rio de Janeiro (TJRJ)',
        'tjrj_eproc_processos' => 'O Tribunal de Justiça do Rio de Janeiro (TJRJ: acervo eproc)',
    ];

    /**
     * Certidões de regularidade que viram badge (CertidaoBadge) no resumo/situação geral.
     * Distinta de SIGLAS: exclui `sintegra` (inscrição estadual, não certidão de regularidade).
     */
    /**
     * Fontes renderizadas por `blocoConsultaPublica` que NÃO admitem badge de regularidade.
     *
     * 🔴 `CertidaoBadge` lê `status: "Positiva"` como dívida, e nestas fontes achar é o produto —
     * ou não é notícia nenhuma. Sem o badge, `analiseLote` cai no ramo de fonte de DADO e a fonte
     * conta em "Consultada"; com ele, ela caía em `neutro` (cinza) e o lote anunciava
     * "sem fontes de regularidade" sobre uma consulta paga que respondeu (lotes 275 e 372).
     */
    /**
     * Fonte de DADO cujo chip na fita mostra a CONTAGEM do que a origem devolveu.
     * `[campo do total, singular, plural]`.
     */
    private const CONTAGEM_STRIP = [
        'siam_processos' => ['total_processos', 'processo', 'processos'],
        'cetesb_licenciamento' => ['total_solicitacoes', 'solicitação', 'solicitações'],
        'cetesb_areas_contaminadas' => ['total_areas', 'área', 'áreas'],
        'geosampa_melhoramento_viario' => ['total_incidencias', 'lei de melhoramento', 'leis de melhoramento'],
        'geosampa_tombamento' => ['total_registros', 'proteção', 'proteções'],
        'geosampa_imovel_notificado' => ['total_registros', 'notificação', 'notificações'],
        'geosampa_tca' => ['total_registros', 'TCA', 'TCAs'],
        'geosampa_vegetacao_significativa' => ['total_registros', 'registro de vegetação', 'registros de vegetação'],
        'geosampa_areas_contaminadas' => ['total_registros', 'registro ambiental', 'registros ambientais'],
        'geosampa_geotecnico' => ['total_registros', 'condição do terreno', 'condições do terreno'],
        'geosampa_desapropriacao' => ['total_registros', 'registro de desapropriação', 'registros de desapropriação'],
        'geosampa_metro_cptm' => ['total_registros', 'incidência de Metrô/CPTM', 'incidências de Metrô/CPTM'],
        // 🔴 Óbito entra AQUI e não em `CONTAGEM_LISTA` por causa da COR. A `CONTAGEM_LISTA` pinta
        // verde no achado e âmbar no zero, e aqui achar não é boa notícia nem não achar é má: o
        // chip é teal nos dois desfechos e quem separa é o texto — a mesma regra que os ambientais
        // já usam. Verde sobre "1 óbito registrado" seria o sinal invertido do lote 401 ao avesso.
        'obito' => ['total_registros', 'óbito registrado', 'óbitos registrados'],
        'garantia_safra' => ['total_registros', 'pagamento', 'pagamentos'],
        'pep_cgu' => ['total_registros', 'possível cargo', 'possíveis cargos'],
    ];

    /**
     * Fonte de LISTA (`FonteListaInfoSimples` e irmãs) cujo chip mostra QUANTOS achados vieram.
     * `[singular, plural, frase do zero]` — o total sai sempre de `total_registros`, e o gatilho é
     * `nada_consta`, porque estas fontes não falam o vocabulário `status_consulta` de
     * `CONTAGEM_STRIP`. A frase do zero é escrita à mão: derivar o gênero do substantivo produz
     * "Nenhuma veículo".
     *
     * 🔴 Aqui achar é o produto: verde no achado, âmbar na ausência, NUNCA vermelho. Sem este ramo
     * elas caíam no `default` e saíam "Consultada" em cinza — a cor de "não sei se rodou" — sobre
     * uma consulta paga que respondeu.
     */
    private const CONTAGEM_LISTA = [
        // Homônimo é o normal, não a exceção: o chip precisa dizer QUANTOS vieram, senão "Consultada"
        // esconde a diferença entre um CPF único (que se pode seguir) e onze (que exigem escolha).
        'busca_cpf_por_nome' => ['CPF encontrado', 'CPFs encontrados', 'Nenhum CPF encontrado'],
        // "cadastro", não "titular": a origem não declara COMO ligou o e-mail à pessoa, e o smoke
        // de 2026-08-27 devolveu quem não era o dono do endereço. O substantivo é o teto do que a
        // fonte pode afirmar.
        'titular_email' => ['cadastro associado', 'cadastros associados', 'Nenhum cadastro associado'],
        'participacao_societaria' => ['participação', 'participações', 'Nenhuma participação'],
        'inpi_marcas_titular' => ['marca', 'marcas', 'Nenhuma marca'],
        'sigef_parcelas' => ['parcela', 'parcelas', 'Nenhuma parcela'],
        'vinculos_societarios' => ['vínculo', 'vínculos', 'Nenhum vínculo'],
        'historico_veicular' => ['veículo', 'veículos', 'Nenhum veículo'],
        // Aqui achar É o produto (é o que abre a sucessão), então vale a regra verde/âmbar. O
        // total soma parentes e sociedades — a linha diz "vínculo" porque é o que as duas são.
        'obito_parentescos' => ['vínculo', 'vínculos', 'Nenhum parente ou sociedade'],
    ];

    /**
     * Campos cujo valor é NOME de gente, empresa ou órgão — passam pelo `TextoOficial::nomeProprio()`
     * na leitura. A lista é do CAMPO, não da fonte: origem legada grita em qualquer vertical, e o
     * helper só age quando não há minúscula nenhuma, então quem já vem bem escrito nunca é tocado.
     *
     * `convenio` fica FORA de propósito: `CV FNMA 019/2005` é código, e vira "Cv Fnma 019/2005".
     */
    private const CAMPOS_NOME_PROPRIO = [
        'nome_informado', 'cadastro_receita', 'razao_social', 'empresas',
        'orgao', 'orgao_sancionador', 'orgao_superior', 'orgao_responsavel', 'orgao_apenador',
        'nome_beneficiario', 'empregador', 'detentor', 'titular',
    ];

    /**
     * Campos que são TRANSCRIÇÃO de texto oficial longo — só espaço normalizado, grafia intocada.
     * Ver `TextoOficial::transcricao()` para o porquê de não reescrever.
     */
    private const CAMPOS_TRANSCRICAO = [
        'convenio_objeto', 'fundamentacao_legal', 'condenacao', 'objeto',
    ];

    /**
     * A lista canônica mora em {@see FonteSemVeredito} — ela também governa o e-mail de entrega
     * do lote, que carimbava "Apontamentos encontrados" sobre a ficha investigativa que o cliente
     * pagou para encontrar. Alias local para não reescrever os usos (e a reflexão dos testes).
     */
    private const SEM_VEREDITO = FonteSemVeredito::CHAVES;

    /** Fontes de bureau de crédito (Sollos, 2026-10-07): o card diz o fato, não o código Positiva/Negativa. */
    private const CREDITO_BUREAU = ['credito_score_pf', 'credito_score_pj', 'serasa', 'cadastro_quod', 'quod_restritivo_acoes', 'renda_presumida'];

    /**
     * Chave VENDIDA → chave do caminho de execução DIRETO (portal do órgão, sem provedor).
     *
     * 🔴 São UM produto com DOIS caminhos, e quem escolhe é o alvo, no `ProcessarConsultaJob`. Sem
     * este mapa o detalhe mostrava OS DOIS: o card real, entregue pela via direta, e ao lado o card
     * vazio da chave vendida dizendo *"ainda não foi realizada"* — mais um chip cinza na fita, do
     * mesmo nome. O cliente pediu uma certidão, recebeu uma, e a tela dizia que faltava.
     *
     * Visto no lote 451 (2026-08-28) na CND Estadual de MG. Vale igual para a municipal, que tinha
     * o mesmo defeito desde 2026-08-27 e nunca fora renderizada num teste.
     *
     * 🔴 A federal repetiu o MESMO defeito no lote 553 (2026-09-04), o terceiro caso: o robô
     * entregou a certidão (`via: segunda-via`, "Positiva com efeitos de negativa"), a consulta levou
     * 6 min — e a tela não mostrou NADA, porque `cnd_federal_direta` não existia em nenhum dos
     * registros deste presenter. Fonte que entrega e não aparece é pior que fonte que falha: o
     * cliente esperou, foi cobrado e concluiu que o produto não funciona.
     *
     * O mapa em si mora no `CaminhoDiretoResolver`, que é quem DECIDE a troca. Aqui era uma cópia,
     * e cópia de pareamento envelhece torto: o lote 571 (2026-09-04) mostrou um terceiro lugar
     * precisando do mesmo mapa (o preço da reconsulta), com a tela certa e o preço R$ 0,00.
     */
    private const CAMINHOS_DIRETOS = CaminhoDiretoResolver::CAMINHOS_DIRETOS;

    private const CERTIDOES_BADGE = ['cnd_federal', 'cnd_federal_direta', 'cnd_estadual', 'cnd_estadual_propria', 'cnd_estadual_direta_mg', 'cnd_municipal', 'cnd_municipal_direta', 'crf_fgts', 'cndt'];

    /**
     * Fontes que por construção não têm badge de regularidade (alias de {@see FonteSemVeredito}).
     * Público para o gate de monitoramento e o diff por contagem derivarem daqui, sem lista própria.
     *
     * @return list<string>
     */
    public static function chavesSemVeredito(): array
    {
        return array_values(self::SEM_VEREDITO);
    }

    /**
     * Fontes cujo chip mostra uma contagem (união de `CONTAGEM_STRIP` e `CONTAGEM_LISTA`).
     *
     * @return list<string>
     */
    public static function chavesComContagem(): array
    {
        return array_values(array_unique(array_merge(array_keys(self::CONTAGEM_STRIP), array_keys(self::CONTAGEM_LISTA))));
    }

    /**
     * Campo do payload que carrega o total daquela fonte de contagem, ou null se a fonte não tem
     * contagem. `CONTAGEM_STRIP` declara o campo por fonte; `CONTAGEM_LISTA` sempre usa
     * `total_registros`.
     */
    public static function campoContagem(string $chave): ?string
    {
        if (isset(self::CONTAGEM_STRIP[$chave])) {
            return self::CONTAGEM_STRIP[$chave][0];
        }

        return isset(self::CONTAGEM_LISTA[$chave]) ? 'total_registros' : null;
    }

    /**
     * Certidões de regularidade (dentre as canônicas) que um plano inclui — usar como
     * `$esperadas` em blocos()/certidoes() para não marcar como "erro na integração" uma
     * certidão que nunca fez parte do plano contratado (nunca foi consultada). Fonte única
     * do filtro: chamadores não devem repetir a lista de certidões inline.
     *
     * @param  array<int, string>|null  $consultasIncluidas  ex.: $lote->plano?->consultas_incluidas
     * @return array<int, string>
     */
    public function esperadasDoPlano(?array $consultasIncluidas): array
    {
        return array_values(array_intersect($consultasIncluidas ?? [], self::ordem()));
    }

    /**
     * Universo de TODAS as consultas de regularidade que o partial sabe renderizar (chaves de
     * SIGLAS/ORDEM). Passar isto como `esperadas` faz o detalhe mostrar TODA consulta possível —
     * as consultadas com dado, as não-consultadas como placeholder "disponível". No modelo à la
     * carte substitui o `consultas_incluidas` do plano (que morreu). Intersecção opcional com
     * `$restringirA` (ex.: só as fontes prontas/à venda do catálogo) pra não listar fonte pausada.
     *
     * @param  array<int,string>|null  $restringirA
     * @return array<int,string>
     */
    public function esperadasTodas(?array $restringirA = null): array
    {
        // A ordem de leitura mantém o histórico. Só fontes atuais recebem oferta na tela.
        $todas = FontesRetiradas::filtrar(self::ordem());

        return $restringirA === null
            ? $todas
            : array_values(array_intersect($todas, $restringirA));
    }

    /**
     * Atalho de esperadasDoPlano() a partir do próprio resultado (via lote->plano). Sem
     * lote/plano associado (dado legado) devolve vazio: fonte ausente fica neutra, não erro.
     *
     * @return array<int, string>
     */
    public function esperadasDoResultado(ConsultaResultado $resultado): array
    {
        return $this->esperadasDoPlano($resultado->lote?->plano?->consultas_incluidas);
    }

    /** Cadastro já entregue à mesma conta antes desta consulta; somente leitura local. */
    public function cadastroSalvo(int $userId, string $documento, \Carbon\CarbonInterface $ate): ?array
    {
        $documento = Documento::normalizar($documento);
        if (! Documento::ehCnpj($documento)) {
            return null;
        }
        $anterior = ConsultaResultado::query()
            ->whereHas('lote', fn ($q) => $q->where('user_id', $userId))
            ->where('resultado_dados->_fontes_meta->cadastro->status', 'sucesso')
            ->where('consultado_em', '<=', $ate)
            ->where(function ($q) use ($documento, $userId) {
                $q->where('alvo_documento', $documento)
                    ->orWhere(function ($legado) use ($documento, $userId) {
                        $legado->where(fn ($vazio) => $vazio->whereNull('alvo_documento')->orWhere('alvo_documento', ''))
                            ->where(fn ($ref) => $ref
                                ->whereHas('participante', fn ($p) => $p->where('user_id', $userId)->where('documento', $documento))
                                ->orWhereHas('cliente', fn ($c) => $c->where('user_id', $userId)->where('documento', $documento)));
                    });
            })
            ->orderByDesc('consultado_em')->orderByDesc('id')->first();
        $bloco = $anterior ? $this->blocoCadastro($anterior->resultado_dados ?? []) : null;
        if (! $bloco) {
            return null;
        }
        $bloco['reaproveitado'] = true;
        $bloco['nota'] = 'Dados salvos em '.$anterior->consultado_em->copy()->timezone('America/Sao_Paulo')->format('d/m/Y H:i').'.';

        return $bloco;
    }

    /**
     * Detalhe COMPLETO da última consulta bem-sucedida de um participante, no contrato do partial
     * `autenticado.consulta.partials.detalhe-blocos` — o mesmo conteúdo do "Ver detalhes" da
     * Consulta CNPJ e do Score de Risco.
     *
     * FONTE ÚNICA: quem precisa mostrar o resultado de um CNPJ (Consulta CNPJ, Score de Risco,
     * Clearance completo) monta por aqui e renderiza o MESMO partial — as telas não podem divergir
     * na leitura de `consulta_resultados` (ver memory feedback_fonte_unica_entre_features).
     *
     * Null = participante nunca consultado com sucesso.
     *
     * @param  bool  $somenteConsultadas  true = mostra APENAS as fontes que trouxeram dado.
     *                                    Por padrão (false) as fontes que o PLANO pedia mas que não
     *                                    voltaram viram placeholder de falha — é o que o Score de Risco
     *                                    quer (distinguir "pediu e falhou" de "não pediu").
     * @param  array<int,string>|null  $somenteFontes  Restringe a estas chaves de fonte (o `cadastro`
     *                                                 entra sempre — é a identidade do CNPJ). Serve pra um produto
     *                                                 não exibir fonte que ELE não cobre: a última consulta do
     *                                                 participante pode ser de uma Consulta CNPJ de plano maior,
     *                                                 e o Clearance completo (3 fontes) mostraria EST/MUN/FGTS/CNDT
     *                                                 que ele nunca consultou.
     * @return array{blocos: array, resumo: ?string, certidoes: array, cabecalho: array}|null
     */
    public function detalheDoParticipante(Participante $participante, bool $somenteConsultadas = false, ?array $somenteFontes = null, ?array $esperadasOverride = null): ?array
    {
        $ultima = ConsultaResultado::where('participante_id', $participante->id)
            ->where('status', ConsultaResultado::STATUS_SUCESSO)
            ->whereHas('lote', fn ($query) => $query->where('user_id', $participante->user_id))
            ->with('lote.plano')
            ->orderByDesc('consultado_em')
            ->first();

        if (! $ultima) {
            return null;
        }

        return $this->montarDetalhe(
            $ultima,
            [
                'razao' => $participante->razao_social,
                'documento' => $participante->cnpj_formatado ?? $participante->documento,
                'uf' => $participante->uf,
                'situacao' => $participante->situacao_cadastral
                    ?? ($ultima->resultado_dados['situacao_cadastral']
                    ?? ($ultima->resultado_dados['cadastro_pf']['situacao_cadastral'] ?? null)),
            ],
            $somenteConsultadas,
            $somenteFontes,
            $esperadasOverride,
        );
    }

    /**
     * Detalhe montado a partir do REGISTRO canônico de certidões (`certidoes`), para o alvo que
     * não tem resultado de lote.
     *
     * 🔴 Por que existe: `detalheDoParticipante`/`detalheDoCliente` partem de `ConsultaResultado`,
     * ou seja, de um LOTE. Certidão que chegou por outro caminho — pedido de 2 etapas cujo lote foi
     * apagado, trilha de e-mail do tribunal, ou emissão avulsa — fica registrada em `certidoes`,
     * com PDF em Meus Arquivos e alerta de vencimento ativo, e mesmo assim a ficha do alvo dizia
     * "nenhuma consulta". O documento pago existia e o produto não o mostrava.
     *
     * Não substitui o caminho do lote: só responde quando ele não tem o que dizer. Onde há lote, o
     * mosaico continua vindo dele, que é mais rico (traz também o que falhou e o que não foi
     * consultado). Aqui só existe o que foi de fato EMITIDO.
     *
     * @return array{blocos: array, resumo: ?string, certidoes: array, cabecalho: array, consultado_em: mixed}|null
     */
    public function detalheDoRegistro(string $alvoTipo, int $alvoId, int $userId): ?array
    {
        $coluna = $alvoTipo === 'participante' ? 'participante_id' : 'cliente_id';

        $registros = \App\Models\Certidao::query()
            ->where('user_id', $userId)
            ->where($coluna, $alvoId)
            ->orderByDesc('emitida_em')
            ->orderByDesc('id')
            ->get();

        if ($registros->isEmpty()) {
            return null;
        }

        $blocos = [];
        $chips = [];
        $maisRecente = null;

        // A ORDEM canônica do mosaico manda aqui também: o registro guarda uma linha por
        // (alvo, tipo), e ordenar por data de emissão poria a CND Federal depois de uma judicial
        // só porque saiu primeiro. `ORDEM` é a sequência de leitura que o resto do produto usa.
        $porChave = $registros->keyBy('tipo');

        foreach (self::ordem() as $chave) {
            $registro = $porChave->get($chave);
            if ($registro === null) {
                continue;
            }

            $dados = $this->certidaoRegistroComoBloco($registro);
            $blocos[] = $this->blocoCertidao($chave, $dados);

            $badge = CertidaoBadge::classificar($dados, true);
            $chips[] = [
                'chave' => $chave,
                // Fonte que se autodescreve responde antes do truncamento em 4 letras — sem isso,
                // um tribunal novo apareceria ao cliente como `TJCE` virando `TJCE` por acaso, ou
                // como `CERT` no caso geral. Ver `MetadadosFonte`.
                'sigla' => self::siglas()[$chave] ?? MetadadosFonte::sigla($chave) ?? mb_strtoupper(mb_substr($chave, 0, 4)),
                'titulo' => $this->tituloCertidao($chave),
                'label' => $badge['label'] ?? ($registro->status ?: '-'),
                'hex' => $badge['hex'] ?? CertidaoBadge::HEX_NEUTRO,
                'estado' => $this->bucketHex($badge['hex'] ?? null),
                'motivo' => $badge['motivo'] ?? null,
                'descricao' => 'Documento emitido e arquivado em Meus Arquivos.',
            ];

            $emitida = $registro->emitida_em;
            if ($emitida !== null && ($maisRecente === null || $emitida->gt($maisRecente))) {
                $maisRecente = $emitida;
            }
        }

        if ($blocos === []) {
            return null;
        }

        return [
            'blocos' => $blocos,
            // Sem parecer: o parecer resume uma CONSULTA (o que se pediu, o que falhou, o que
            // ficou de fora). Aqui não houve consulta — há documentos guardados, e afirmar
            // regularidade a partir de um recorte do acervo seria dizer mais do que se sabe.
            'resumo' => null,
            'certidoes' => $chips,
            'cabecalho' => [],
            'consultado_em' => $maisRecente,
        ];
    }

    /**
     * Completa um detalhe vindo do LOTE com os documentos do registro canônico que ele não tem.
     *
     * 🔴 O caso que forçou isto: certidão de 2 etapas fecha DIAS depois do lote que a pediu. Se o
     * cliente consultar o mesmo alvo de novo, a ficha passa a mostrar o lote mais recente — e a
     * certidão emitida, paga e vigente, volta a aparecer como **"Não consultada"**. O produto
     * afirmando que não existe um documento que ele próprio emitiu e guardou.
     *
     * O registro só preenche o que o lote deixou VAZIO (placeholder "Não consultada" ou chave
     * ausente). Onde o lote tem dado, o lote vence: ele é a leitura daquela consulta, com o que
     * falhou e o que ficou indeterminado, e sobrescrever isso com o registro apagaria a diferença
     * entre "consultei e deu isto" e "tenho um documento guardado".
     */
    public function complementarComRegistro(array $detalhe, string $alvoTipo, int $alvoId, int $userId): array
    {
        $registro = $this->detalheDoRegistro($alvoTipo, $alvoId, $userId);
        if ($registro === null) {
            return $detalhe;
        }

        $vazio = fn (?string $label) => $label === null || $label === 'Não consultada';

        $blocosRegistro = collect($registro['blocos'])->keyBy('chave');
        $blocos = collect($detalhe['blocos'] ?? [])
            ->map(function (array $bloco) use ($blocosRegistro, $vazio) {
                $doRegistro = $blocosRegistro->get($bloco['chave'] ?? '');

                return $doRegistro !== null && $vazio($bloco['badge']['label'] ?? null)
                    ? $doRegistro
                    : $bloco;
            });

        $jaPresentes = $blocos->pluck('chave')->all();
        $blocos = $blocos
            ->concat($blocosRegistro->reject(fn ($b, $chave) => in_array($chave, $jaPresentes, true))->values())
            ->sortBy(fn (array $b) => array_search($b['chave'] ?? '', self::ordem(), true) ?: PHP_INT_MAX)
            ->values()
            ->all();

        $chipsRegistro = collect($registro['certidoes'])->keyBy('chave');
        $chips = collect($detalhe['certidoes'] ?? [])
            ->map(function (array $chip) use ($chipsRegistro, $vazio) {
                $doRegistro = $chipsRegistro->get($chip['chave'] ?? '');

                return $doRegistro !== null && $vazio($chip['label'] ?? null) ? $doRegistro : $chip;
            });

        $chavesChips = $chips->pluck('chave')->all();
        $chips = $chips
            ->concat($chipsRegistro->reject(fn ($c, $chave) => in_array($chave, $chavesChips, true))->values())
            ->values()
            ->all();

        return ['blocos' => $blocos, 'certidoes' => $chips] + $detalhe;
    }

    /**
     * Linha de `certidoes` no shape que `blocoCertidao()`/`CertidaoBadge` esperam.
     *
     * O comprovante aponta para Meus Arquivos (o id do arquivo é o base64url do path, mesma
     * convenção do `ArquivoUsuarioService`), e não para a rota de comprovante do lote: sem
     * resultado de lote aquela rota não tem o que endereçar.
     *
     * @return array<string,mixed>
     */
    public function blocoDoRegistro(\App\Models\Certidao $registro): array
    {
        return $this->certidaoRegistroComoBloco($registro);
    }

    private function certidaoRegistroComoBloco(\App\Models\Certidao $registro): array
    {
        $path = trim((string) $registro->arquivo_path);

        return [
            'status' => $registro->status,
            'nada_consta' => mb_strtolower((string) $registro->status) === 'negativa',
            'certidao_codigo' => $registro->certidao_codigo,
            'emissao_data' => $registro->emitida_em?->format('d/m/Y'),
            'data_validade' => $registro->valida_ate?->format('d/m/Y'),
            'comprovante' => $path !== ''
                ? route('app.arquivos.download', ['arquivo' => rtrim(strtr(base64_encode($path), '+/', '-_'), '=')])
                : null,
            // 🔴 O PONTEIRO, não só a URL. Este bloco é o único do presenter que vai PARA O BANCO
            // (`certidoes:vincular-orfaos` o grava em `resultado_dados`), e sem ele o card nasce
            // fora da convenção que o resto do sistema lê: `preservarComprovanteAnterior()` não
            // tem o que preservar numa reemissão, o mapa de origem da central cai no fallback da
            // tabela `certidoes` (que acha o arquivo, mas não o liga ao lote) e todo consumidor
            // que resolve documento por `comprovante_arquivo` não enxerga nada. Eram 6 blocos
            // `certidao_tjsp_*` assim em 2026-09-09.
            'comprovante_arquivo' => $path !== '' ? $path : null,
        ];
    }

    /**
     * Detalhe da consulta mais recente do cliente. Considera tanto resultados vinculados
     * diretamente ao cliente quanto o participante equivalente pelo mesmo CNPJ.
     *
     * @param  array<int,string>|null  $somenteFontes
     * @return array{blocos: array, resumo: ?string, certidoes: array, cabecalho: array, consultado_em: mixed}|null
     */
    public function detalheDoCliente(Cliente $cliente, bool $somenteConsultadas = false, ?array $somenteFontes = null, ?array $esperadasOverride = null): ?array
    {
        $documento = Cnpj::digitos((string) $cliente->documento);
        $participanteIds = strlen($documento) === 14
            ? Participante::query()
                ->where('user_id', $cliente->user_id)
                ->where('documento', $documento)
                ->pluck('id')
            : collect();

        $ultima = ConsultaResultado::query()
            ->where('status', ConsultaResultado::STATUS_SUCESSO)
            ->whereHas('lote', fn ($query) => $query->where('user_id', $cliente->user_id))
            ->where(function ($query) use ($cliente, $participanteIds) {
                $query->where('cliente_id', $cliente->id);

                if ($participanteIds->isNotEmpty()) {
                    $query->orWhereIn('participante_id', $participanteIds);
                }
            })
            ->with('lote.plano')
            ->orderByDesc('consultado_em')
            ->first();

        if (! $ultima) {
            return null;
        }

        return $this->montarDetalhe(
            $ultima,
            [
                'razao' => $cliente->razao_social ?? $cliente->nome,
                'documento' => $cliente->documento_formatado ?? $cliente->documento,
                'uf' => $cliente->uf,
                'situacao' => $cliente->situacao_cadastral
                    ?? ($ultima->resultado_dados['situacao_cadastral']
                    ?? ($ultima->resultado_dados['cadastro_pf']['situacao_cadastral'] ?? null)),
            ],
            $somenteConsultadas,
            $somenteFontes,
            $esperadasOverride,
        );
    }

    /**
     * @param  array<string, mixed>  $cabecalho
     * @param  array<int,string>|null  $somenteFontes
     * @return array{blocos: array, resumo: ?string, certidoes: array, cabecalho: array, consultado_em: mixed}
     */
    private function montarDetalhe(
        ConsultaResultado $ultima,
        array $cabecalho,
        bool $somenteConsultadas,
        ?array $somenteFontes,
        ?array $esperadasOverride = null,
    ): array {
        // esperadas vazio = fonte sem dado simplesmente não aparece (nem card, nem chip).
        // Override (ex.: "todas as consultas possíveis" da tela de seleção) vence o do plano.
        $esperadas = $esperadasOverride
            ?? ($somenteConsultadas ? [] : $this->esperadasDoResultado($ultima));

        return [
            'blocos' => $this->filtrarPorFonte($this->blocos($ultima, $esperadas), $somenteFontes),
            'resumo' => $this->resumoTextual($ultima),
            'certidoes' => $this->filtrarPorFonte($this->certidoes($ultima, $esperadas), $somenteFontes),
            'cabecalho' => $cabecalho,
            'consultado_em' => $ultima->consultado_em,
        ];
    }

    /**
     * Mantém só os itens (blocos ou certidões) cujas chaves de fonte o produto cobre.
     * `cadastro` nunca é filtrado: é a identidade do CNPJ, não uma certidão.
     *
     * @param  array<int, array<string, mixed>>  $itens
     * @param  array<int, string>|null  $fontes  null = não filtra
     * @return array<int, array<string, mixed>>
     */
    private function filtrarPorFonte(array $itens, ?array $fontes): array
    {
        if ($fontes === null) {
            return $itens;
        }

        $permitidas = array_merge(['cadastro'], $fontes);

        return array_values(array_filter(
            $itens,
            fn (array $item) => in_array($item['chave'] ?? null, $permitidas, true),
        ));
    }

    /**
     * @param  array<int, string>  $esperadas  chaves de fonte que o plano do lote inclui.
     *                                         Quando informado, certidões pedidas mas ausentes
     *                                         no resultado viram placeholder de erro (em vez de
     *                                         sumir) — separando erro interno × falha na integração.
     * @return array<int, array<string, mixed>>
     */
    /**
     * A chave vendida foi entregue pelo CAMINHO DIRETO? Então ela não é uma pendência — é a mesma
     * consulta, saída por outra porta, e o card dela já está na tela.
     *
     * @param  array<string, mixed>  $dados
     */
    private function entregueViaCaminhoDireto(string $chave, array $dados): bool
    {
        $direta = self::CAMINHOS_DIRETOS[$chave] ?? null;

        return $direta !== null && is_array($dados[$direta] ?? null) && $dados[$direta] !== [];
    }

    /**
     * O INVERSO: esta chave é a de um caminho DIRETO cujo produto já foi entregue pela chave
     * VENDIDA? Então o bloco dela não vira card — a certidão está no card da vendida.
     *
     * 🔴 Sem isto o lote 573 (2026-09-04) mostrou DOIS cards de CND Federal para o mesmo CNPJ: o
     * robô tentou primeiro e gravou "Sem emissão online" (INDETERMINADO), a fonte paga entregou
     * depois a "Positiva com efeitos de negativa", e os dois blocos existiam não-vazios. O cliente
     * comprou UMA certidão e viu duas respostas contraditórias com o mesmo nome — pior que ver a
     * errada, porque não há como saber qual vale.
     *
     * O bloco da vendida só existe quando ela ROdou de verdade: o `CaminhoDiretoResolver` troca a
     * instância ANTES da execução, então os dois blocos juntos significam sempre "o robô não
     * entregou e a paga entrou no lugar". Quem manda é a vendida, que é a que fechou o produto.
     *
     * @param  array<string, mixed>  $dados
     */
    private function suplantadaPelaVendida(string $chave, array $dados): bool
    {
        $vendida = array_search($chave, self::CAMINHOS_DIRETOS, true);

        return $vendida !== false && is_array($dados[$vendida] ?? null) && $dados[$vendida] !== [];
    }

    public function blocos(ConsultaResultado $resultado, array $esperadas = [], bool $somenteClassificacao = false): array
    {
        $dados = is_array($resultado->resultado_dados) ? $resultado->resultado_dados : [];
        $blocos = [];

        // A situação cadastral do CPF exige consulta à Receita, inclusive em lotes antigos.
        if (isset($dados['cadastro_quod']['situacao_origem'])) {
            $alvo = $resultado->alvo_documento ?: ($resultado->participante?->documento ?: $resultado->cliente?->documento);
            if (strlen((string) Documento::normalizar((string) $alvo)) !== 14) {
                unset($dados['cadastro_quod']['situacao_origem']);
            }
        }

        // "Este documento é gente minha?" — perguntado UMA vez, para todos os documentos que as
        // fontes deste resultado nomearam. Ver `carregarCruzamento()`.
        if (! $somenteClassificacao) {
            $this->carregarCruzamento($resultado, $dados);
        }

        // UF p/ completar certidões cuja resposta vem sem UF (ex.: SEFAZ/CND Estadual costuma
        // retornar uf=null). Ver `ufConsultada()`: é a UF onde a consulta FOI feita, não a sede.
        $ufFallback = $this->ufConsultada($dados);
        $errosFonte = is_array($dados['_fontes_erro'] ?? null) ? $dados['_fontes_erro'] : [];
        // Quando o alvo é filial, a CND Federal é emitida para a matriz (regra RFB) — explica no card.
        $notaFederal = $somenteClassificacao ? null : $this->notaMatrizFederal($resultado);

        // Busca endereçada por telefone, placa, e-mail, nome ou matrícula: o cadastro gravado é o
        // de quem PEDIU, não o do assunto. O motor já não o consulta desde 06/11/2026
        // (`dados_receita.alvo_nao_e_assunto`); isto cala o card nos lotes anteriores (871, 1059).
        $semAssuntoCadastral = \App\Support\Consultas\BuscaReversa::semAssuntoCadastral($resultado->lote?->fontes_selecionadas);

        if ($semAssuntoCadastral) {
            // nada a exibir: nem o card nem a falha do cadastro pertencem a esta busca
        } elseif ($cadastro = $this->blocoCadastro($dados)) {
            $blocos[] = $cadastro;
        } elseif (isset($errosFonte['cadastro'])) {
            $blocos[] = $this->blocoFalhou('cadastro', $errosFonte['cadastro']);
        }

        foreach (self::ordem() as $chave) {
            // Caminho direto que não fechou o produto: quem responde é a chave vendida, e o card
            // dela já está (ou estará) nesta mesma lista.
            if ($this->suplantadaPelaVendida($chave, $dados)) {
                continue;
            }

            $temDado = array_key_exists($chave, $dados) && is_array($dados[$chave]) && ! empty($dados[$chave]);

            if (! $temDado) {
                if (in_array($chave, $esperadas, true) && ! $this->entregueViaCaminhoDireto($chave, $dados)) {
                    // Distingue FALHA real de NUNCA CONSULTADA: só há falha quando existe registro
                    // de erro (`_fontes_erro`). Sem ele, a fonte esperada nunca foi de fato pedida
                    // (caso do "todas as consultas possíveis" da tela de seleção) → card neutro.
                    // Também aqui: no card de FALHA os parâmetros são o que mais importa — é onde
                    // o cliente pergunta "de qual matrícula você está falando?". O `605` do lote
                    // #354 não dizia.
                    $blocos[] = $this->comParametros(
                        isset($errosFonte[$chave])
                            ? $this->blocoFalhou($chave, $errosFonte[$chave])
                            : $this->blocoNaoConsultada($chave, $dados['_fontes_excluidas'][$chave] ?? null),
                        $chave,
                        $dados,
                    );
                }

                continue;
            }

            $bloco = match ($chave) {
                // 🔴 O `$resultadoId` é o que dá acesso ao comprovante. Estas cinco fontes não
                // recebem documento da ORIGEM, então o PDF é o sintético que o job arquiva — e
                // sem o id ele ficava no disco sem link nenhum no card: o cliente pagava, o
                // arquivo existia e a tela não oferecia. Medido em 2026-09-03 (lotes 507 e 520).
                'busca_cpf_por_nome' => $this->blocoBuscaCpfPorNome($dados[$chave], $resultado->getKey()),
                'titular_telefone' => $this->blocoTitularTelefone($dados[$chave], $resultado->getKey()),
                'titular_email' => $this->blocoTitularEmail($dados[$chave], $resultado->getKey()),
                'investigativa_cpf' => $this->blocoInvestigativaCpf($dados[$chave], $resultado->getKey(), $resultado),
                'confirmacao_veicular' => $this->blocoConfirmacaoVeicular($dados[$chave], $resultado->getKey()),
                'serasa' => $this->blocoConsultaPublica($chave, $dados[$chave], $resultado->getKey()),
                'veicular_base_nacional',
                'veicular_buskar_total',
                'veicular_recall',
                'veicular_fipe',
                'veicular_proprietario_atual',
                'veicular_agregados',
                'veicular_sinistro',
                'veicular_renajud',
                'veicular_renainf',
                'veicular_gravame',
                'veicular_endereco_telefone_placa',
                'veicular_roubo_furto',
                'veicular_leilao_score' => $this->blocoAppConsultaAi($chave, $dados[$chave], $resultado->getKey()),
                'sintegra' => $this->blocoSintegra($dados[$chave], $ufFallback, $resultado->getKey()),
                'ccc_ie' => $this->blocoCccIe($dados[$chave]),
                'cadastro_pf' => $this->blocoCadastroPf($dados[$chave], $resultado->getKey()),
                'quitacao_eleitoral' => $this->blocoQuitacaoEleitoral($dados[$chave], $resultado->getKey()),
                'mandado_prisao' => $this->blocoMandadoPrisao($dados[$chave]),
                'pref_sp_ccm',
                'pref_sp_valor_referencia',
                'mapa_propriedade',
                'valor_imovel_vendas',
                'car_imovel',
                'cib_imovel',
                'cafir_imovel',
                'sncr_ccir',
                'sncr_ccir_direta',
                'jucesp_ficha',
                'jucesp_completa',
                'jucesp_simplificada',
                'jucesp_documentos',
                'jucesp_documento',
                'jucesp_nire_socio',
                // O robô grava sob a chave DIRETA; sem ela aqui o resultado caía no ramo de
                // certidão — "—" e nenhuma empresa na tela e no PDF (lote 755, 2026-09-24).
                'jucesp_nire_socio_direta',
                'anvisa_empresa',
                'pm_sp_licenca_bombeiros',
                'avcb_imovel',
                'situacao_fiscal_imovel',
                'imoveis_iptu',
                'sivisa_sp',
                'car_demonstrativo',
                'onr_mapa_registro',
                'ambiental_documento',
                'spu_dados_imoveis',
                'registradores_matricula',
                'registradores_certidao',
                'registradores_cadeia_dominial',
                'registradores_certidao_onus',
                'registradores_certidao_vintenaria',
                'registradores_certidao_transcricao',
                'registradores_documento_arquivado',
                'registradores_certidao_propriedade',
                'registradores_certidao_pacto',
                'registradores_certidao_condominio',
                'registradores_certidao_livro3_garantias',
                'registradores_certidao_livro3_auxiliar',
                'registradores_certidao_situacao_juridica',
                'registradores_certidao_agronegocio',
                'registradores_certidao_quesitos',
                'registradores_certidao_negativa_penhor',
                'registradores_certidao_usucapiao',
                'registradores_pesquisa_qualificada',
                'pesquisa_previa_nacional',
                'registradores_monitor_registral',
                'registradores_eprotocolo',
                // 🔴 Fonte de DADO, nunca certidão. No `default` ela caía em `blocoCertidao`, e o
                // vocabulário de certidão inverte o sinal deste produto: `CertidaoBadge` lê
                // `status: "Positiva"` como dívida e carimbava **"Irregular" em vermelho** sobre o
                // resultado que o cliente pagou para obter — achar o imóvel. Aqui achar é a boa
                // notícia, e não achar não é irregularidade de ninguém.
                'pesquisa_previa_bens',
                'trt_processos',
                'receita_situacao_fiscal' => $this->blocoFonteDados(
                    $chave,
                    $dados[$chave],
                    $resultado->getKey(),
                    $resultado,
                ),
                // Societária do dump da RFB: 15 campos por empresa (ficha, quadro societário,
                // endereço) que o renderizador genérico achatava numa linha só, DESCARTANDO tudo
                // o que não tivesse rótulo — a qualificação saía como o código cru "49" e o
                // "Sócio-Administrador" ao lado dele ia para o lixo.
                'participacao_societaria' => $this->blocoParticipacaoSocietaria(
                    $dados[$chave],
                    $resultado->getKey(),
                ),
                // Dívida ativa: `registros[]` é uma linha por NATUREZA com as inscrições aninhadas em
                // `debitos[]`. No renderizador genérico `debitos` e `total` não tinham rótulo e eram
                // descartados — o card mostrava só o nome da natureza (lote 772, e a revenda idem).
                'pgfn_devedores' => $this->blocoPgfnDevedores($dados[$chave], $resultado->getKey()),
                'sigef_detalhes_parcela' => $this->blocoSigefDetalhes($dados[$chave], $resultado->getKey()),
                'tcu_cnp',
                'tcu_cni_inidoneo',
                'tcu_cni_inabilitado',
                // Contas irregulares: a positiva lista os processos (lista pública do TCU, lote 795).
                'tcu_contas_irregulares',
                'tcu_contas_irregulares_eleitoral',
                'ibama_embargos',
                'ibama_debitos',
                'ibama_regularidade',
                'ibama_autuacoes',
                // Licenciamento da CETESB: `registros[]` é unidade × solicitação achatada. Sem
                // estar aqui cai no `blocoCertidao`, que descarta a relação inteira.
                'cetesb_licenciamento',
                // Áreas contaminadas da CETESB: `registros[]` é uma linha por área. Mesma
                // armadilha da linha acima — fora daqui o card sai sem nenhuma das áreas.
                'cetesb_areas_contaminadas',
                // SIAM/MG: `registros[]` é a união achatada dos dois papéis (empreendedor e
                // empreendimento). Mesma armadilha da linha acima.
                'siam_processos',
                // GeoSampa: `registros[]` é uma linha por lei de melhoramento incidente. Mesma
                // armadilha das linhas acima — fora daqui o card sai sem nenhuma das leis.
                'geosampa_melhoramento_viario',
                // Tombamento: `registros[]` é uma linha por proteção (bem tombado + envoltórias).
                'geosampa_tombamento',
                // Passivo ambiental: `registros[]` é uma linha por área/processo.
                'geosampa_areas_contaminadas',
                // Geotécnico: `registros[]` é uma linha por condição do terreno.
                'geosampa_geotecnico',
                // Desapropriação: `registros[]` é uma linha por planta/decreto.
                'geosampa_desapropriacao',
                'geosampa_imovel_notificado',
                'geosampa_tca',
                'geosampa_vegetacao_significativa',
                // Metrô/CPTM: `registros[]` é uma linha por incidência.
                'geosampa_metro_cptm',
                'bcb_valores_receber',
                // Óbito: fato booleano, como o `bcb_valores_receber` logo acima. No `default`
                // cairia em `blocoCertidao`, que fala o vocabulário de regularidade.
                'garantia_safra',
                'obito',
                // `registros[]` é a união achatada de parentes e sociedades. No `default` a
                // relação inteira seria DESCARTADA — e a relação é o que se comprou.
                'obito_parentescos',
                'inpi_marcas_titular',
                'sigef_parcelas',
                'vinculos_societarios',
                // `registros[]` é uma linha por VEÍCULO. No `default` cairia no
                // `blocoCertidao`, que descarta a relação — e a relação de placas É o produto.
                'historico_veicular',
                // Lista de imóveis (`imoveis[]`) — sem estar aqui cairia no `blocoCertidao`, que
                // descarta os registros e mostraria um card sem as matrículas pagas.
                'pesquisa_previa_bens',
                'sit_trabalho_escravo',
                // Representações fiscais para fins penais: a relação de processos enviados ao MPF é o produto.
                'rfb_representacao_penal',
                // Fontes de LISTA de 2026-07-29/30. Sem estarem aqui caem no `default`
                // (`blocoCertidao`), que renderiza badge + situação e DESCARTA `registros` — o card
                // saía sem os apontamentos que o cliente pagou para ver (lote 275).
                'cepim',
                'leniencia',
                'ceaf',
                // CEIS e CNEP entram aqui pelo MESMO motivo, e só em 2026-09-02: até então nenhuma
                // consulta de sanção tinha voltado `200` (17 chamadas de CEIS, 17 `612`), então
                // ninguém viu que no `default` o `blocoCertidao` descartava a relação inteira — o
                // card diria "Positiva" sem UMA linha do impedimento que o cliente pagou para ver.
                'ceis',
                'cnep',
                // Improbidade (CNJ) pelo mesmo motivo, e achado pela mesma medição: no `default` o
                // `blocoCertidao` descarta `registros`, então uma condenação por improbidade — o
                // apontamento mais grave do kit — apareceria como badge sem UMA linha do processo.
                'improbidade',
                'tce_sp_apenados',
                'cenprot_sp_protestos',
                // IEPTB nacional (Direct Data): `registros[]` é uma linha por TÍTULO protestado.
                // No `default` cairia em `blocoCertidao`, que descarta a relação — e a relação É o
                // produto: sem ela o card diz "Positiva" sem dizer onde nem quanto.
                'protestos',
                'protestos_resumo',
                // CADIN Nacional (Sollos): `registros[]` é uma linha por INSCRIÇÃO em dívida ativa.
                'cadin_nacional',
                // Bureau de crédito (Sollos): `registros[]` é uma linha por NEGATIVAÇÃO (score) ou por
                // endereço/telefone (Quod). No `default` a relação seria descartada.
                'credito_score_pf',
                'credito_score_pj',
                'cadastro_quod',
                'quod_restritivo_acoes',
                'renda_presumida',
                'tjmg_processos',
                'sefaz_mg_cadin',
                'sefaz_sp_cadin',
                'sefaz_mg_protesto',
                'pref_sp_divida_ativa',
                'pref_sp_cadin',
                'mp_sp_inquerito_civil',
                'pge_sp_divida_ativa',
                'carf_processo',
                'comprot_processo',
                'cade_processos',
                'cvm_processo_administrativo',
                'cnj_seeu_processos',
                'ofac_sancoes',
                'onu_sancoes',
                'ue_sancoes',
                'uk_sancoes',
                'pep_cgu',
                'tse_processos',
                'trf2_processos',
                'trf5_processos',
                'tjsp_primeiro_grau',
                'tjsp_esaj_primeiro_grau',
                'tjsp_esaj_segundo_grau',
                'tjal_esaj_primeiro_grau',
                'tjce_esaj_primeiro_grau',
                'tjac_esaj_primeiro_grau',
                'tjam_esaj_primeiro_grau',
                // TRT pelo `pjekz` — mesmo shape de lista de processos das demais PJe.
                'trt1_pje_consulta_api_primeiro_grau',
                'trt1_pje_consulta_api_segundo_grau',
                'trt2_pje_consulta_api_primeiro_grau',
                'trt2_pje_consulta_api_segundo_grau',
                'trt4_pje_consulta_api_primeiro_grau',
                'trt4_pje_consulta_api_segundo_grau',
                'trt5_pje_consulta_api_primeiro_grau',
                'trt5_pje_consulta_api_segundo_grau',
                'trt6_pje_consulta_api_primeiro_grau',
                'trt6_pje_consulta_api_segundo_grau',
                'trt7_pje_consulta_api_primeiro_grau',
                'trt7_pje_consulta_api_segundo_grau',
                'trt8_pje_consulta_api_primeiro_grau',
                'trt8_pje_consulta_api_segundo_grau',
                'trt9_pje_consulta_api_primeiro_grau',
                'trt9_pje_consulta_api_segundo_grau',
                'trt10_pje_consulta_api_primeiro_grau',
                'trt10_pje_consulta_api_segundo_grau',
                'trt11_pje_consulta_api_primeiro_grau',
                'trt11_pje_consulta_api_segundo_grau',
                'trt12_pje_consulta_api_primeiro_grau',
                'trt13_pje_consulta_api_primeiro_grau',
                'trt12_pje_consulta_api_segundo_grau',
                'trt13_pje_consulta_api_segundo_grau',
                'trt14_pje_consulta_api_primeiro_grau',
                'trt14_pje_consulta_api_segundo_grau',
                'trt15_pje_consulta_api_primeiro_grau',
                'trt15_pje_consulta_api_segundo_grau',
                'trt16_pje_consulta_api_primeiro_grau',
                'trt16_pje_consulta_api_segundo_grau',
                'trt17_pje_consulta_api_primeiro_grau',
                'trt17_pje_consulta_api_segundo_grau',
                'trt18_pje_consulta_api_primeiro_grau',
                'trt18_pje_consulta_api_segundo_grau',
                'trt19_pje_consulta_api_primeiro_grau',
                'trt19_pje_consulta_api_segundo_grau',
                'trt20_pje_consulta_api_primeiro_grau',
                'trt20_pje_consulta_api_segundo_grau',
                'trt21_pje_consulta_api_primeiro_grau',
                'trt21_pje_consulta_api_segundo_grau',
                'trt22_pje_consulta_api_primeiro_grau',
                'trt22_pje_consulta_api_segundo_grau',
                'trt23_pje_consulta_api_primeiro_grau',
                'trt23_pje_consulta_api_segundo_grau',
                'trt24_pje_consulta_api_primeiro_grau',
                'trt24_pje_consulta_api_segundo_grau',
                'datajud_historico',
                'tjsp_segundo_grau',
                'tjrj_processos',
                'tjrj_eproc_processos',
                // Fora da vitrine (fechada por 403), então fora do grupo que `ehPesquisaProcessual` lê.
                'tjal_eproc_primeiro_grau',
                'tjal_eproc_segundo_grau',
                'icij_offshore_leaks' => $this->blocoConsultaPublica(
                    $chave,
                    $dados[$chave],
                    $resultado->getKey(),
                ),
                // 🔴 Pesquisa processual que não está na lista acima é PESQUISA, não certidão. A lista
                // é manual e ficou para trás (lote 739, 2026-09-23): TJGO, TJMG, TJRJ, TJRS, TJSC,
                // TJPR, TJMS, TJDFT… caíam no `blocoCertidao` — selo "Irregular" numa relação de
                // processos e SEM a oferta de páginas. `ehPesquisaProcessual` lê o grupo da fonte,
                // então tribunal novo nasce certo sem ninguém lembrar desta lista.
                default => $this->ehPesquisaProcessual($chave)
                    ? $this->blocoConsultaPublica($chave, $dados[$chave], $resultado->getKey())
                    : $this->blocoCertidao(
                        $chave,
                        $dados[$chave],
                        $ufFallback,
                        in_array($chave, ['cnd_federal', 'cnd_federal_direta'], true) ? $notaFederal : null,
                        $resultado->getKey(),
                    ),
            };

            if ($bloco) {
                if ($somenteClassificacao) {
                    $blocos[] = $bloco;

                    continue;
                }
                $bloco['comprovante_sintetico'] = ! empty($dados[$chave]['comprovante_sintetico']);
                if ($chave === EnderecoMaisProvavel::BUREAU || $chave === EnderecoMaisProvavel::LOCALIZACAO) {
                    $bloco = $this->comEnderecoProvavel($bloco, $chave, $dados, $resultado);
                }
                // 🔴 Painel de espera para CERTIDÃO em fila — aqui, e não dentro de
                // `blocoCertidao()`, porque aquele construtor não recebe o `ConsultaResultado` (só
                // o id) e a próxima etapa vive no `certidao_pedidos`. Enganchado no ponto em que
                // TODA fonte passa: as de dado já ganhavam o painel dentro de `blocoFonteDados`, e
                // as certidões ficavam só com o banner "aguardando emissão" — sem data nenhuma,
                // inclusive nas de 30 dias. `??=` para não sobrescrever quem já montou o seu.
                // O badge "Em andamento" vale como gate junto do `status_consulta`: os blocos já
                // PERSISTIDOS antes de as fontes de e-mail passarem a gravar `EM_EMISSAO` não têm o
                // campo, e sem esta segunda porta o cliente que já estava esperando ficaria com o
                // card mudo até o fim do pedido — justamente quem mais precisa do painel.
                $emFila = ($dados[$chave]['status_consulta'] ?? null) === 'EM_EMISSAO'
                    || ($dados[$chave]['status'] ?? null) === CertidaoBadge::STATUS_EM_ANDAMENTO;

                if ($emFila && ! isset($bloco['acompanhamento'])) {
                    $acompanhamento = $this->acompanhamentoPedido($chave, $dados[$chave], $resultado);

                    if ($acompanhamento !== null) {
                        $bloco['acompanhamento'] = $acompanhamento;
                    }
                }

                // BCB com valores: o valor, o banco e o tipo só saem pela tela que o titular salva
                // no SVR. Aqui, e não no construtor do bloco, porque precisa do resultado inteiro
                // (id para as rotas, `_alvo_contexto` para a mensagem). Ver `TelaSvr`.
                if ($chave === TelaSvr::FONTE && ($svr = app(TelaSvr::class)->secao($resultado)) !== null) {
                    $bloco['svr'] = $svr;
                    // O parágrafo da origem ("Você precisa ter Conta gov.br…") repete o que o bloco
                    // do SVR diz, e no celular eram 8 linhas em itálico. Continua no comprovante.
                    $bloco['mensagem'] = null;
                }

                // 🔴 O ALCANCE da certidão entregue, no topo do card — ver `RessalvaDeLeitura`. O chip
                // da vitrine não sobrevive à compra, e a mesma frase que já vai nos e-mails de entrega
                // tem de estar onde o cliente LÊ o resultado: sem ela "Negativa" do TJMG vira "não tem
                // processo em Minas", e a do 2º grau do TJSP vira "não tem processo no TJSP". Aqui, e
                // não em cada `bloco*()`, pela mesma razão da falha destacada acima: é a mesma pergunta
                // em qualquer fonte, e fonte nova que declara `leitura` no chip já nasce coberta.
                // Chave PRÓPRIA, e não `alerta_interpretacao`: aquele esconde a nota azul da fonte e
                // traz um "entender por que" que aqui abriria vazio.
                $ressalvas = \App\Support\RessalvaDeLeitura::paraDesfecho(
                    $chave,
                    $dados[$chave]['status'] ?? $dados[$chave]['status_consulta'] ?? null,
                );

                if ($ressalvas !== []) {
                    $bloco['ressalvas_leitura'] = $ressalvas;
                }

                // 🔴 O ALCANCE da certidão entregue, no topo do card — ver `RessalvaDeLeitura`. O chip
                // da vitrine não sobrevive à compra, e a mesma frase que já vai nos e-mails de entrega
                // tem de estar onde o cliente LÊ o resultado: sem ela "Negativa" do TJMG vira "não tem
                // processo em Minas", e a do 2º grau do TJSP vira "não tem processo no TJSP". Aqui, e
                // não em cada `bloco*()`, pela mesma razão da falha destacada acima: é a mesma pergunta
                // em qualquer fonte, e fonte nova que declara `leitura` no chip já nasce coberta.
                // Chave PRÓPRIA, e não `alerta_interpretacao`: aquele esconde a nota azul da fonte e
                // traz um "entender por que" que aqui abriria vazio.
                $ressalvas = \App\Support\RessalvaDeLeitura::itensParaDesfecho(
                    $chave,
                    $dados[$chave]['status'] ?? $dados[$chave]['status_consulta'] ?? null,
                );

                if ($ressalvas !== []) {
                    $bloco['ressalvas_leitura'] = array_map(
                        fn (array $item) => $item + ['acao' => $this->acaoComplementar($item['complemento'] ?? null, $dados, $resultado)],
                        $ressalvas,
                    );
                }

                if (($local = $this->ressalvaLocalConsultado($chave, $dados)) !== null) {
                    $bloco['ressalvas_leitura'] = array_merge($bloco['ressalvas_leitura'] ?? [], [['texto' => $local]]);
                }

                $blocos[] = $this->comParametros($bloco, $chave, $dados);
            }
        }

        // Algumas certidões/cadastros não propagavam o status efetivo para o bloco visual.
        $blocos = array_map(function (array $bloco) use ($dados) {
            $chave = $bloco['chave'];
            $valor = $dados[$chave] ?? [];
            $meta = strtoupper((string) ($dados['_fontes_meta'][$chave]['status'] ?? ''));
            $status = is_array($valor) ? ($valor['status_consulta'] ?? null) : null;
            if (in_array($meta, ['RETRY', 'FATAL', 'ERRO', 'FALHA', 'INDETERMINADO', 'NAO_ENCONTRADO'], true)) {
                $status = $meta;
            } elseif (isset($dados['_fontes_erro'][$chave]) && $meta !== 'SUCESSO') {
                $status = 'FALHA';
            }
            $bloco['status_consulta'] = $status ?? ($bloco['status_consulta'] ?? ($meta ?: null));
            // A consulta nacional usa NAO_ENCONTRADO também para uma negativa explícita.
            // Preserva o status técnico e exige que a resposta confirme a ausência de títulos.
            if (in_array($chave, ['protestos', 'protestos_resumo'], true)
                && in_array($bloco['status_consulta'], ['SUCESSO', 'NAO_ENCONTRADO'], true)
                && in_array($meta, ['', 'SUCESSO', 'NAO_ENCONTRADO'], true)
                && empty($dados['_fontes_erro'][$chave])
                && ($valor['status'] ?? null) === 'Negativa' && ($valor['nada_consta'] ?? null) === true
                && ($valor['total_titulos'] ?? null) === 0 && ($valor['total_registros'] ?? 0) === 0
                && empty($valor['registros']) && empty($valor['protestos']) && empty($bloco['falha_destacada'])) {
                $bloco['badge'] = ['label' => 'Sem protestos', 'hex' => CertidaoBadge::HEX_REGULAR];
            }
            if ($marca = \App\Support\Consultas\MarcaCnd::para($chave, $dados)) {
                $bloco['marca_institucional'] = $marca;
            }

            return $bloco;
        }, $blocos);
        if ($somenteClassificacao) {
            return array_map(fn (array $bloco) => $this->comDocumentoOficial($this->comLapide($bloco, $dados), $dados), $blocos);
        }

        return array_map(fn (array $bloco) => $this->comLeituraMatricula($this->comProcessosMonitoraveis(
            $this->comDocumentoOficial($this->comLapide($bloco, $dados), $dados),
            $resultado,
        ), $dados, $resultado), $blocos);
    }

    /**
     * Leitura da matrícula por IA logo abaixo do PDF (docs/produtos/leitura-matricula.md §3).
     *
     * Só quando o resultado TEM `comprovante_arquivo` (a leitura nunca chama cartório) e o ator
     * passa no gate do produto. A leitura existente da conta para o MESMO arquivo vem junto — o
     * card mostra o conteúdo, e não o botão de compra, a quem já pagou.
     */
    private function comLeituraMatricula(array $bloco, array $dados, ConsultaResultado $resultado): array
    {
        $chave = (string) ($bloco['chave'] ?? '');
        if (! in_array($chave, \App\Services\Cartorio\LeituraMatriculaService::FONTES, true)
            || empty($bloco['comprovante_url'])
            || ! \App\Services\Cartorio\LeituraMatriculaService::liberadoPara(auth()->user())) {
            return $bloco;
        }

        $path = (string) data_get($dados, $chave.'.comprovante_arquivo', '');
        if ($path === '' || ! empty(data_get($dados, $chave.'.comprovante_excluido_em'))) {
            return $bloco;
        }

        $bloco['leitura_matricula'] = [
            'resultado_id' => $resultado->id,
            'leitura' => \App\Models\MatriculaLeitura::query()
                ->where('arquivo_path', $path)
                ->whereHas('account', fn ($q) => $q->where('owner_user_id', $resultado->lote?->user_id))
                ->latest('id')
                ->first(),
        ];

        return $bloco;
    }

    /**
     * O número CNJ de cada linha de lista, ESTRUTURADO ao lado do texto — é o que desenha o botão
     * "Monitorar" do card (docs/produtos/monitoramento-processos/monitorar-a-partir-do-card.md).
     *
     * Passa por AQUI, e não por cada `bloco*()`, pelo mesmo motivo da lápide: CNI do TCU, STJ,
     * CEAT, certidões de TJ e TRF listam processo cada uma com seu construtor, e a pergunta "esta
     * linha é um processo?" é a mesma em todas. Fonte nova que liste processo nasce com o botão.
     *
     * `processos` é esparso e indexado como `linhas` — linha sem número CNJ válido não tem
     * entrada. O que o botão pode oferecer (cobertura, preço, vigilância) NÃO é decidido aqui: a
     * prévia pergunta às fontes na hora do clique, e o card fica barato de montar.
     */
    /**
     * Os outros campos da linha (UF, município, classe, acórdão…) para o modal do botão — lidos da
     * gramática que o próprio presenter escreve (`camposEmLinha`: `Rótulo: valor · …`). O número
     * fica de fora: ele já é o título do modal.
     *
     * @return list<array{rotulo:string,valor:string}>
     */
    /**
     * Linha posicional da certidão do TRF3 (`número · classe · situação · juízo · posição`) em
     * CAMPOS rotulados — sem rótulo, `_registro-estruturado` cai no texto corrido e o card virava
     * uma fila de cinco dados sem nome (lote 796). Feito na leitura, não na fonte, para valer
     * também para as certidões já gravadas. Formato diferente de 5 trechos passa intacto.
     */
    private function linhaProcessoTrf3(string $linha): string
    {
        $partes = array_map('trim', preg_split('/\s+·\s+/u', $linha) ?: []);

        if (count($partes) !== 5 || str_contains($linha, ': ')) {
            return $linha;
        }

        [$numero, $classe, $situacao, $juizo, $posicao] = $partes;
        $frase = fn (string $t) => $t === '' ? '' : mb_strtoupper(mb_substr($t, 0, 1)).mb_substr(mb_strtolower($t), 1);

        return $this->camposEmLinha([
            'Processo' => $numero,
            // "7 - PROCEDIMENTO COMUM CÍVEL": o código da tabela do CNJ não diz nada ao cliente.
            'Classe' => $frase((string) preg_replace('/^\d+\s*-\s*/', '', $classe)),
            'Situação' => mb_strtoupper($situacao) === 'ANDAMENTO' ? 'Em andamento' : $frase($situacao),
            'Juízo' => $juizo,
            'Posição da parte' => ['REU' => 'Réu', 'AUTOR' => 'Autor'][mb_strtoupper($posicao)] ?? $frase($posicao),
        ]);
    }

    private function camposDaLinha(string $linha): array
    {
        $campos = [];

        foreach (preg_split('/\s+[·;]\s+/u', $linha) ?: [] as $segmento) {
            if (! preg_match('/^([^:]{1,60}):\s*(.+)$/u', trim($segmento), $m)) {
                continue;
            }

            $rotulo = trim($m[1]);
            $valor = trim($m[2]);

            if ($valor === '' || preg_match('/^(n[ºo°]\s*(do\s+)?)?processo$/iu', $rotulo)) {
                continue;
            }

            $campos[] = ['rotulo' => $rotulo, 'valor' => mb_substr($valor, 0, 160)];

            if (count($campos) === 8) {
                break;
            }
        }

        return $campos;
    }

    private function comProcessosMonitoraveis(array $bloco, ConsultaResultado $resultado): array
    {
        if (($bloco['chave'] ?? null) === 'cadastro'
            || ($resultado->resultado_dados[$bloco['chave'] ?? '']['acervo_historico'] ?? false)) {
            return $bloco;
        }

        foreach ((array) ($bloco['listas'] ?? []) as $i => $lista) {
            $processos = [];

            foreach ((array) ($lista['linhas'] ?? []) as $j => $linha) {
                if (! is_string($linha)) {
                    continue;
                }

                $numero = \App\Support\Monitoramento\NumeroCnj::extrair($linha);

                if ($numero !== null) {
                    $processos[$j] = [
                        'numero' => $numero,
                        'numero_formatado' => \App\Models\Processo::formatarNumero($numero),
                        'cnj' => true,
                        'resultado_id' => $resultado->getKey(),
                        'campos' => $this->camposDaLinha($linha),
                    ];

                    continue;
                }

                // Processo fora do padrão CNJ (TCU: `015.398/2002-5`) ainda é processo: a linha
                // ganha o botão, e a prévia diz com todas as letras que o órgão não é acompanhado.
                // Sem isto o card do TCU ficava sem saída nenhuma — nem a vigilância da parte.
                $rotulado = \App\Support\Monitoramento\NumeroCnj::rotulado($linha);

                if ($rotulado !== null) {
                    $processos[$j] = [
                        'numero' => $rotulado,
                        'numero_formatado' => $rotulado,
                        'cnj' => false,
                        'resultado_id' => $resultado->getKey(),
                        'campos' => $this->camposDaLinha($linha),
                    ];
                }
            }

            if ($processos !== []) {
                $bloco['listas'][$i]['processos'] = $processos;
                // A vigilância é do ALVO, não da linha: um atalho por lista, não um por processo.
                $bloco['listas'][$i]['vigilancia_resultado_id'] = $resultado->getKey();
            }
        }

        return $bloco;
    }

    /**
     * O atalho da ressalva: a fonte que preenche a lacuna, já marcada na tela de seleção.
     *
     * 🔴 **Pré-seleciona, nunca compra.** Vai para `/app/consultas?fonte=…&documento=…` — o mesmo
     * caminho que o alerta de vencimento usa —, então o cliente ainda vê o preço e confirma. Fan-out
     * automático é proibido em fonte paga, e um botão que gastasse o saldo a partir de um aviso seria
     * a pior forma de descobrir isso.
     *
     * 🔴 **Pesquisa processual NUNCA se anuncia como certidão** — cicatriz do lote 324, em que o
     * cliente comprou a pesquisa achando que levava o documento. O rótulo diz o que ele recebe.
     *
     * Devolve `null` quando o atalho seria ruído ou promessa falsa: sem complemento declarado
     * (a criminal do TJDFT avisa sobre processo em curso e não existe pesquisa processual do TJDFT),
     * fonte fora do ar ou em janela de admin, alvo sem documento, ou — o caso mais comum — quando a
     * complementar JÁ foi consultada neste mesmo resultado.
     *
     * @param  array<string, mixed>  $dados
     * @return array{url: string, rotulo: string, preco: ?float}|null
     */
    private function acaoComplementar(?string $complemento, array $dados, ConsultaResultado $resultado): ?array
    {
        $complemento = trim((string) $complemento);

        if ($complemento === '' || array_key_exists($complemento, $dados)) {
            return null;
        }

        $documento = \App\Support\Documento::normalizar((string) ($resultado->alvo_documento ?? ''));
        $fonte = $this->registry()->get($complemento);

        if ($documento === '' || $fonte === null || ! $fonte->pronta() || ! \App\Support\JanelaFonte::liberada($complemento)) {
            return null;
        }

        $processual = in_array($complemento, (array) config('advocacia.grupos.processual.fontes', []), true);
        $preco = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe($complemento);

        return [
            'url' => route('app.consulta.nova', ['fonte' => $complemento, 'documento' => $documento], false),
            'rotulo' => ($processual ? 'Pesquisar processos: ' : 'Pedir também: ').\App\Support\NomeFonte::de($complemento),
            'nao_e_certidao' => $processual,
            'preco' => is_numeric($preco) ? (float) $preco : null,
        ];
    }

    /**
     * O documento OFICIAL que ainda não chegou, ou que não vai chegar — o card diz qual dos dois.
     *
     * 🔴 Existe para o TJBA, onde o PDF é gerado pelo portal do tribunal e pode sair DEPOIS do
     * veredito (`BaixarDocumentoTjbaJob`). Pedido do dono do produto (2026-09-18): *"o botão de
     * comprovante fica ali opaco sem poder clicar até chegar o pdf"*. Por isso `comprovante_pendente`
     * desenha o botão desabilitado, e a tela o troca sozinha quando o arquivo chega. Mora aqui, e não
     * no construtor de bloco da fonte, pela mesma razão da lápide: é a mesma pergunta em qualquer card.
     *
     * Documento que já chegou vence o "a caminho" — `comprovante_arquivo` preenchido encerra a espera
     * mesmo que uma flag velha tenha ficado para trás.
     */
    private function comDocumentoOficial(array $bloco, array $dados): array
    {
        $fonte = $dados[$bloco['chave'] ?? ''] ?? null;

        if (! is_array($fonte) || ! empty($fonte['comprovante_excluido_em'])) {
            return $bloco;
        }

        // Alvo estável para a tela trocar o botão quando o PDF chegar: o NÚMERO da certidão é o mesmo
        // antes e depois, e é único — a chave da fonte sozinha não é (a partial se repete por alvo).
        if (! empty($fonte['comprovante_do_tribunal']) && filled($fonte['certidao_codigo'] ?? null)) {
            $bloco['comprovante_slot'] = ($bloco['chave'] ?? '').':'.$fonte['certidao_codigo'];
        }

        if (! empty($fonte['comprovante_pendente']) && empty($fonte['comprovante_arquivo'])) {
            $bloco['comprovante_url'] = null;
            $bloco['comprovante_pendente'] = true;

            return $bloco;
        }

        if (filled($fonte['comprovante_indisponivel'] ?? null) && empty($fonte['comprovante_arquivo'])) {
            $bloco['comprovante_url'] = null;
            $bloco['comprovante_indisponivel'] = (string) $fonte['comprovante_indisponivel'];
        }

        return $bloco;
    }

    /**
     * O arquivo foi apagado pelo próprio cliente na central de arquivos — o card conta isso.
     *
     * Passa por AQUI, e não por cada `bloco*()`, porque a lápide é a mesma pergunta em qualquer
     * fonte ("cadê o documento que estava neste card?") e há uma dúzia de construtores de bloco.
     *
     * 🔴 Some o link JUNTO com a lápide. Sem isso `comprovanteUrl()` cairia de volta na
     * `comprovante` da origem — ressuscitando, no card, o arquivo que o cliente acabou de apagar, e
     * apontando para uma URL assinada que morre em 7 dias. Silêncio também não serve: numa conta
     * com equipe, quem não apagou merece saber por que o botão sumiu.
     */
    private function comLapide(array $bloco, array $dados): array
    {
        $fonte = $dados[$bloco['chave'] ?? ''] ?? null;

        if (! is_array($fonte) || empty($fonte['comprovante_excluido_em'])) {
            return $bloco;
        }

        $quando = $this->dataHoraBr((string) $fonte['comprovante_excluido_em']) ?? '';
        $quem = trim((string) ($fonte['comprovante_excluido_por_nome'] ?? ''));

        $bloco['comprovante_url'] = null;
        $bloco['comprovante_excluido'] = $quem !== ''
            ? "Arquivo excluído por {$quem} em {$quando}."
            : "Arquivo excluído em {$quando}.";

        return $bloco;
    }

    /**
     * Anexa ao card O QUE FOI PEDIDO — os parâmetros que endereçaram esta consulta.
     *
     * Pedido do dono do produto (2026-08-21): *"no resultado da consulta deixa ver também os
     * parâmetros usados na consulta junto com o resultado"*. Serve a três coisas que hoje exigem
     * abrir o banco: conferir que o pedido saiu com o dado certo, diagnosticar uma falha (o `605` do
     * lote #354 não dizia de qual matrícula falava) e saber o que redigitar ao pedir de novo.
     *
     * 🔴 **Não sai de `params()`.** Aquele array é o que vai ao provedor e carrega CREDENCIAL
     * (`email`/`senha` do portal do ONR, `login_cpf`/senha do GOV.BR): renderizá-lo na tela vazaria
     * a senha da conta da empresa num card que também é export e PDF. Aqui a fonte da verdade é
     * outra e é segura por construção — `advocacia.requisitos_alvo`/`requisitos_pf` listam apenas
     * campos de ALVO, e os valores vêm do `_alvo_contexto`, que nunca guardou credencial.
     *
     * Efeito colateral bom: os rótulos são os MESMOS de `advocacia.rotulos_campos` usados pelo
     * formulário e pelas mensagens de validação, então o cliente lê no resultado a mesma palavra que
     * leu em cima do input — e `RotulosCamposCompletosTest` já garante que todo requisito tem rótulo.
     *
     * @param  array<string, mixed>  $dados  `resultado_dados` inteiro (traz o `_alvo_contexto`)
     */
    private function comParametros(array $bloco, string $chave, array $dados): array
    {
        $contexto = (array) ($dados['_alvo_contexto'] ?? []);

        // Fonte única com o modal do "Consultar novamente" (App\Support\ParametrosConsulta): as
        // duas telas respondem à mesma pergunta — "com que dados isto saiu / vai sair?" — e
        // divergirem seria o pior tipo de divergência, a que só aparece quando o cliente compara.
        $campos = ParametrosConsulta::campos($chave, $contexto['tipo_pessoa'] ?? null);

        // Fonte que não endereça por parâmetro (a maioria consulta só pelo CPF/CNPJ do alvo) não
        // ganha bloco nenhum — nem os valores, nem a nota de ausência. Não há o que explicar.
        if ($campos === []) {
            return $bloco;
        }

        $parametros = array_map(
            fn (array $par) => ['label' => $par['label'], 'valor' => $par['valor']],
            ParametrosConsulta::daFonte($chave, $contexto),
        );

        if ($parametros !== []) {
            $bloco['parametros'] = $parametros;

            return $bloco;
        }

        // 🔴 O VAZIO PRECISA SE EXPLICAR. A fonte endereça por parâmetro, o pedido saiu com algum
        // valor — e o card não tem nenhum para mostrar. Omitir em silêncio deixa quem olha sem
        // saber se é defeito da tela ou dado que nunca existiu, e a pergunta cai no suporte.
        //
        // É o caso de todo lote anterior a 2026-08-21: os `imovel_*` só passaram a entrar no
        // `_alvo_contexto` naquele dia (antes, `PersistenciaCnpj::gravarContextoAlvo` gravava só
        // identidade). Conferido no lote #354 — a matrícula pedida não sobreviveu em lugar nenhum:
        // nem no contexto, nem no log de produção (que não grava body), nem na trilha de conta (só
        // rota), nem em `cartorio_documentos_pedidos` (nada foi protocolado), nem no cache (expirou).
        // Irrecuperável, e inventar um valor plausível seria pior que admitir a lacuna.
        // Texto que afirma sobre o COMPORTAMENTO NOVO, não sobre esta consulta. Dizer "esta consulta
        // é anterior a 21/08" seria um diagnóstico que este método não tem como fazer: o contexto
        // vazio é o sintoma, e a data do lote não chega aqui. Um lote novo que perdesse o contexto
        // por outro motivo receberia uma explicação falsa.
        $bloco['parametros_ausentes'] = 'O que foi pedido não ficou guardado nesta consulta. '
            .'Consultas feitas a partir de 21/08/2026 mostram os parâmetros aqui.';

        return $bloco;
    }

    /**
     * Strip compacto de certidões pra coluna agrupada da tabela do lote: 1 mini-badge por
     * fonte de regularidade (sigla + glyph + cor). Inclui o estado "Falhou" pra fonte que o
     * plano pediu mas que não retornou (sem isso a coluna fica "—", indistinguível de "fora
     * do plano"). Reusa a MESMA classificação dos cards (CertidaoBadge) p/ não divergir.
     *
     * @param  array<int, string>  $esperadas  chaves de fonte que o plano do lote inclui
     * @return array<int, array{chave: string, sigla: string, titulo: string, label: string, hex: string, estado: string, tooltip: string, motivo: ?string}>
     */
    public function certidoes(ConsultaResultado $resultado, array $esperadas = []): array
    {
        $dados = is_array($resultado->resultado_dados) ? $resultado->resultado_dados : [];
        $ufFallback = $this->ufConsultada($dados);
        $errosFonte = is_array($dados['_fontes_erro'] ?? null) ? $dados['_fontes_erro'] : [];

        $strip = [];

        foreach (self::siglas() as $chave => $sigla) {
            // Mesma regra do laço de cards: um produto, um chip. O da via direta que não fechou
            // contradiria o da vendida, com o mesmo nome e a mesma sigla.
            if ($this->suplantadaPelaVendida($chave, $dados)) {
                continue;
            }

            $temDado = array_key_exists($chave, $dados) && is_array($dados[$chave]) && ! empty($dados[$chave]);

            if (! $temDado) {
                if (! in_array($chave, $esperadas, true)) {
                    continue; // fora do universo esperado e ausente → não mostra
                }

                // Entregue pela via direta: o chip dela já está na fita, com o mesmo nome e a mesma
                // sigla. Um segundo chip cinza ao lado só contradiz o primeiro.
                if ($this->entregueViaCaminhoDireto($chave, $dados)) {
                    continue;
                }

                // Sem registro de erro = nunca consultada (neutra), não falha. Excluída pela compra
                // (tipo de pessoa, dado faltando) diz POR QUÊ — não é pendência.
                if (! isset($errosFonte[$chave])) {
                    $naoSeAplica = $this->naoSeAplica($dados['_fontes_excluidas'][$chave] ?? null);
                    $strip[] = [
                        'chave' => $chave,
                        'sigla' => $sigla,
                        'titulo' => $this->tituloCertidao($chave),
                        'label' => $naoSeAplica !== null ? 'Não se aplica' : 'Não consultada',
                        'hex' => '#9ca3af',
                        'estado' => 'neutro',
                        'motivo' => null,
                        'descricao' => $naoSeAplica ?? 'Esta consulta ainda não foi realizada para este documento.',
                    ];

                    continue;
                }

                $erro = $this->erroCert($errosFonte[$chave], $chave);
                $strip[] = [
                    'chave' => $chave,
                    'sigla' => $sigla,
                    'titulo' => $this->tituloCertidao($chave),
                    'label' => $erro['label'],
                    'hex' => $erro['hex'],
                    'estado' => $erro['estado'],
                    'motivo' => $erro['descricao'],
                    'descricao' => $erro['descricao'],
                ];

                continue;
            }

            $d = $dados[$chave];

            // 🔴 Fonte de LISTA que mora em `SIGLAS` por acidente de catalogação (INPI, veículo,
            // SIGEF): ela NÃO é certidão e não pode receber o vocabulário de regularidade.
            // O ramo é o mesmo do loop de `SIGLAS_DADOS` logo abaixo — repetido aqui, e não
            // resolvido movendo a chave de mapa, porque `SIGLAS` também alimenta `ORDEM` e as
            // `esperadas` do plano. Sem ele o chip do INPI saía **"Regular"** por o titular não ter
            // marca nenhuma, e "Irregular" vermelho quando tinha.
            if (isset(self::CONTAGEM_LISTA[$chave]) && array_key_exists('nada_consta', $d)) {
                $strip[] = $this->chipContagemLista($chave, $sigla, $d);

                continue;
            }

            // aplicarIndeterminado em TODA certidão: fonte que não emitiu (conseguiu_emitir=false,
            // sem documento) é INDETERMINADA, nunca irregular — mesma regra canônica da Federal.
            $badge = $chave === 'sintegra'
                ? $this->badgeSintegra($d)
                : CertidaoBadge::classificar($d, true);

            $estado = $this->bucketHex($badge['hex'] ?? null);
            $uf = in_array($chave, ['cnd_estadual', 'cnd_estadual_propria', 'cnd_estadual_direta_mg', 'cnd_municipal', 'cnd_municipal_direta'], true)
                ? (trim((string) ($d['uf'] ?? '')) ?: $ufFallback)
                : null;

            // Pesquisa processual mora neste strip porque o resultado É útil de relance (achou ou
            // não achou processo), mas não pode falar como certidão: "Negativa" + "Situação
            // regular, sem pendências" é o vocabulário que fez o usuário 533 tomar o espelho do
            // e-SAJ por certidão do TJSP. Cor e `estado` ficam como estão — o veredito de fundo não
            // muda, só o texto que o descreve.
            $labelProcessual = $this->ehPesquisaProcessual($chave)
                ? $this->rotuloPesquisaProcessual($d, $badge)
                : null;

            if ($labelProcessual !== null) {
                $total = (int) ($d['total_registros'] ?? $d['total_processos'] ?? 0);
                $label = $labelProcessual;
                $strip[] = [
                    'chave' => $chave,
                    'sigla' => $sigla,
                    'titulo' => $this->nomeFonte($chave),
                    'label' => $label,
                    'hex' => $badge['hex'] ?? CertidaoBadge::HEX_NEUTRO,
                    'estado' => $estado,
                    'motivo' => $badge['motivo'] ?? null,
                    'descricao' => 'Pesquisa no acervo do órgão, não certidão. '
                        .($total === 0
                            ? 'Nenhum processo localizado para este documento.'
                            : $label.' em que o documento figura como parte.'),
                ];

                continue;
            }

            // Certidão Unificada do CJF: o chip diz QUANTAS regiões já responderam, não "Indeterminada".
            $badge = $this->badgeTrfUnificada($d) ?? $badge;
            $estado = $this->bucketHex($badge['hex'] ?? null);

            $strip[] = [
                'chave' => $chave,
                'sigla' => $sigla,
                'titulo' => $this->tituloCertidao($chave, $uf),
                'label' => $badge['label'] ?? '-',
                'hex' => $badge['hex'] ?? CertidaoBadge::HEX_NEUTRO,
                'estado' => $estado,
                'motivo' => $badge['motivo'] ?? null,
                'descricao' => $this->descricaoCert($estado, $badge['label'] ?? '', $badge['motivo'] ?? null, $d['mensagem'] ?? null),
            ];
        }

        foreach (self::SIGLAS_DADOS as $chave => $sigla) {
            $d = $dados[$chave] ?? null;

            if (! is_array($d) || $d === []) {
                // Ausente e fora do que o lote pediu: nada a mostrar.
                if (! in_array($chave, $esperadas, true)) {
                    continue;
                }

                // Fonte de dado PEDIDA que não voltou. Sem este ramo a linha ficava sem etiqueta
                // nenhuma — a mesma falha silenciosa que este strip existe para corrigir, e pior
                // que na certidão: aqui não havia nem o "Não consultada" cinza.
                if (! isset($errosFonte[$chave])) {
                    $strip[] = [
                        'chave' => $chave,
                        'sigla' => $sigla,
                        'titulo' => $this->nomeFonte($chave),
                        'label' => 'Não consultada',
                        'hex' => '#9ca3af',
                        'estado' => 'neutro',
                        'motivo' => null,
                        'descricao' => 'Esta consulta ainda não foi realizada para este documento.',
                    ];

                    continue;
                }

                $erro = $this->erroCert($errosFonte[$chave], $chave);
                $strip[] = [
                    'chave' => $chave,
                    'sigla' => $sigla,
                    'titulo' => $this->nomeFonte($chave),
                    'label' => $erro['label'],
                    'hex' => $erro['hex'],
                    // Falha de integração é falha, não veredito de regularidade — mas também não é
                    // "neutro": some da contagem de risco e continua visível como problema.
                    'estado' => $erro['estado'],
                    'motivo' => $erro['descricao'],
                    'descricao' => $erro['descricao'],
                ];

                continue;
            }

            // `status_consulta` é o vocabulário das fontes de dado (FonteDadosInfoSimples).
            $situacao = (string) ($d['status_consulta'] ?? '');

            // 🔴 Busca de BENS inverte o sinal das certidões, e o vocabulário genérico erra os dois
            // lados. Numa certidão, "nada consta" é a boa notícia; aqui o cliente pagou para ACHAR,
            // e voltar de mãos vazias é o desfecho que ele não queria — sem ser irregularidade de
            // ninguém, então nunca vermelho. Verde no achado, âmbar na ausência.
            //
            // O rótulo genérico também mentia: `NAO_ENCONTRADO` renderiza "Sem cadastro", frase que
            // não descreve imóvel nenhum — a busca varreu 328 cartórios e não achou matrícula, que
            // é outra coisa.
            if ($chave === 'pesquisa_previa_bens' && in_array($situacao, ['SUCESSO', 'NAO_ENCONTRADO'], true)) {
                $achou = $situacao === 'SUCESSO';
                $total = (int) ($d['total_registros'] ?? 0);

                $strip[] = [
                    'chave' => $chave,
                    'sigla' => $sigla,
                    'titulo' => $this->nomeFonte($chave),
                    'label' => $achou
                        ? $total.' '.($total === 1 ? 'matrícula' : 'matrículas')
                        : 'Nenhuma matrícula',
                    'estado' => 'neutro',
                    'hex' => $achou ? '#047857' : '#b45309',
                ];

                continue;
            }

            // 🔴 Societária do dump da RFB: mesma inversão de sinal da Pesquisa Prévia, e o mesmo
            // motivo de ter ramo próprio — ela não fala o vocabulário `status_consulta` da
            // InfoSimples, então caía no `default` e saía CINZA CLARO ("Consultada", #9ca3af), que
            // é a cor de "não sei se rodou". Uma consulta paga, concluída e com empresa achada
            // aparecia na fita igual a uma que nunca aconteceu.
            //
            // Verde no achado, âmbar na ausência, nunca vermelho: aqui o cliente pagou para ACHAR,
            // e não ter empresa não é irregularidade de ninguém.
            if (isset(self::CONTAGEM_LISTA[$chave]) && array_key_exists('nada_consta', $d)) {
                $strip[] = $this->chipContagemLista($chave, $sigla, $d);

                continue;
            }

            // 🔴 Ambiental estadual: o chip mostra a CONTAGEM, não "Consultada". Um lote com 54
            // processos e outro com zero saíam com a mesma etiqueta — e a fita existe justamente
            // para dizer de relance o que a fonte apurou. Sem veredito nos dois casos: nem achar
            // nem não achar processo ambiental é irregularidade de ninguém, então a cor é a mesma
            // (teal de "consultada") e quem separa os desfechos é o texto.
            if (isset(self::CONTAGEM_STRIP[$chave]) && in_array($situacao, ['SUCESSO', 'NAO_ENCONTRADO'], true)) {
                [$campo, $singular, $plural] = self::CONTAGEM_STRIP[$chave];
                $total = (int) ($d[$campo] ?? 0);
                $rotulo = $total > 0 ? $total.' '.($total === 1 ? $singular : $plural) : 'Nenhum registro';
                if ($chave === 'garantia_safra' && ! empty($d['relacao_parcial'])) {
                    $rotulo .= ' na lista parcial';
                }

                $strip[] = [
                    'chave' => $chave,
                    'sigla' => $sigla,
                    'titulo' => $this->nomeFonte($chave),
                    'label' => $rotulo,
                    'hex' => '#0f766e',
                    'estado' => 'neutro',
                    'motivo' => null,
                    'descricao' => (string) ($d['mensagem'] ?? ''),
                ];

                continue;
            }

            [$label, $hex] = match ($situacao) {
                'SUCESSO' => ['Consultada', '#0f766e'],
                // Documento PAGO e ainda não entregue (certidão de inteiro teor: ~4 h úteis de fila
                // no cartório). Sem este caso o `default` pintava "Consultada" em cinza — dizendo ao
                // cliente que acabou, sobre um pedido que ainda está correndo.
                'EM_EMISSAO' => ['Em emissão', '#b45309'],
                // 🔴 Mesma cor de `SUCESSO`: a consulta CONCLUIU e a origem respondeu "não há
                // cadastro". Isso é resultado, não falha — e o cinza `#9ca3af` é o do `default`
                // ("não sei"), o que fazia uma consulta bem-sucedida parecer que não rodou.
                // Quem de fato não concluiu já tem âmbar próprio (INDETERMINADO, AUTORIZACAO).
                // A distinção continua no RÓTULO; a cor diz só que a consulta terminou — não
                // insinua regularidade, que é o que a regra da fonte de DADO proíbe.
                'NAO_ENCONTRADO' => ['Sem cadastro', '#0f766e'],
                'AUTORIZACAO_PENDENTE' => ['Autorizar', '#b45309'],
                'INDETERMINADO' => ['Não concluiu', '#b45309'],
                // 🔴 Chegar aqui significa que o bloco TEM conteúdo — o ramo de ausência já ficou
                // para trás. Pintar isso de `#9ca3af` era dizer "não sei se rodou" sobre uma
                // consulta paga que rodou e respondeu, e deixava a fita cinza para toda fonte que
                // não fala o vocabulário `status_consulta` da InfoSimples (o dump da RFB, entre
                // outras). Quem de fato não concluiu tem âmbar próprio logo acima.
                default => array_key_exists('nada_consta', $d)
                    // Fonte de DESCOBERTA: achar é a boa notícia (verde), não achar é âmbar —
                    // nunca vermelho, porque ausência não é irregularidade de ninguém.
                    ? (empty($d['nada_consta']) ? ['Com registros', '#047857'] : ['Sem registros', '#b45309'])
                    : ['Consultada', '#0f766e'],
            };

            $strip[] = [
                'chave' => $chave,
                'sigla' => $sigla,
                'titulo' => $this->nomeFonte($chave),
                'label' => $label,
                // `estado` neutro de propósito: fonte de dado não afirma regularidade, então não
                // entra na contagem de risco nem colore a linha como certidão.
                'estado' => 'neutro',
                'hex' => $hex,
                'motivo' => null,
                'descricao' => (string) ($d['mensagem'] ?? 'Consulta cadastral, sem veredito de regularidade.'),
            ];
        }

        // Normalização única dos DOIS campos que toda view do chip consome.
        //
        // 🔴 `descricao` vinha capada (140) só no ramo das certidões; o ramo das fontes de dado
        // passava a mensagem crua, e a de um pedido em emissão tem 400+ caracteres. Cada consumidor
        // remendava por conta: o card mobile com um `Str::limit` na view, o balão e o `aria-label`
        // com nada — este último lido inteiro em voz alta. Capar aqui conserta os quatro de uma vez.
        //
        // O `tooltip` existe porque as duas views montavam o próprio, divergindo: a do lote sem a
        // descrição e sem `aria-label`, a do detalhe com ambos. Uma fonte só, e sem o separador
        // solto de "CND Federal ·" quando o label vem vazio (`??` não pega string vazia).
        return array_map(function (array $item) {
            $item['descricao'] = $this->trecho($item['descricao'] ?? null) ?? '';

            $item['tooltip'] = trim(implode(' · ', array_filter([
                trim((string) ($item['titulo'] ?? '')),
                trim((string) ($item['label'] ?? '')),
            ], fn ($p) => $p !== ''))
                .($item['descricao'] !== '' ? "\n".$item['descricao'] : ''));

            return $item;
        }, $strip);
    }

    /**
     * Classifica a falha de uma fonte pedida que não retornou. Default = integração: no pipeline
     * atual a chave só fica ausente quando a fonte externa falhou (retry/fatal). 'interno' só
     * quando o job registra exceção nossa (mapa `_fontes_erro`).
     *
     * O TEXTO em si não mora mais aqui: a tabela global e o override por fonte vivem no
     * `DiagnosticoFonteResolver`. Era um `const DIAGNOSTICO_CODIGO` chaveado SÓ pelo código, o que
     * fazia toda origem que reinterpreta um número entregar orientação errada ao cliente que já
     * pagou a consulta (docs/plataforma/camada-consultas/diagnostico-por-fonte.md).
     *
     * @return array{estado: string, label: string, hex: string, descricao: string}
     */
    private function erroCert(string|array|null $origem, ?string $chave = null): array
    {
        // _fontes_erro migrou pra objeto {origem, codigo, status, tentativas} (feature de retry);
        // aceita tanto o objeto quanto a string legada.
        $codigo = is_array($origem) ? (int) ($origem['codigo'] ?? 0) : 0;
        $status = is_array($origem) ? (string) ($origem['status'] ?? '') : '';
        // O registro fino inteiro segue para o override da fonte: além de `codigo`, ele carrega
        // `reconciliado` — o veredito da origem sobre o emolumento —, e é o que separa "o cartório
        // pode ter registrado o pedido" de "conferimos e não registrou".
        $registro = is_array($origem) ? $origem : [];
        $origem = is_array($origem) ? ($origem['origem'] ?? null) : $origem;

        if ($origem === 'interno') {
            return [
                'estado' => 'erro_interno',
                'label' => 'Erro interno',
                'hex' => CertidaoBadge::HEX_ERRO_INTERNO,
                'descricao' => 'Erro interno no processamento desta consulta.',
            ];
        }

        // A FONTE tem a palavra final sobre o que o código significa NELA (`FonteComDiagnostico`):
        // o mesmo número muda de sentido entre origens — o `620` do GOV.BR é "autorize uma vez no
        // portal", o `620` da certidão de imóvel rural é "a Receita não tem dados suficientes", e
        // mandar o cliente autorizar num portal que não existe é orientação errada depois de uma
        // consulta PAGA. Fonte sem override cai no global, byte a byte igual ao de sempre.
        //
        // Vem ANTES do ramo de "órgão fora do ar" porque foi aqui que morava o `if ($codigo === 608)`
        // hardcoded, que também precedia — precedência preservada na migração.
        $diagnostico = app(DiagnosticoFonteResolver::class);
        if ($override = $diagnostico->override($chave, $codigo, $registro)) {
            return [
                // Override muda TEXTO e AÇÃO, nunca ESTADO: o estado do bloco é decisão do
                // `normalizar()` da fonte, que é quem persiste. Card de falha segue falha.
                'estado' => 'erro_integracao',
                'label' => $override['rotulo'],
                'hex' => CertidaoBadge::HEX_FALHOU,
                'descricao' => $override['texto'],
            ];
        }

        // 615 (e demais códigos de retry da InfoSimples) = o site do órgão oficial está fora do ar.
        // Nomeia o órgão dono da fonte e deixa claro que a indisponibilidade é NA ORIGEM (governo/
        // Caixa/etc.), não no OficialData. Mantém estado/hex de falha de integração p/ o rollup do lote.
        if ($status === 'retry' || $codigo === 615) {
            // A fonte responde por si antes de cairmos no genérico — um tribunal novo diz o
            // próprio nome em vez de virar "O órgão oficial responsável".
            $orgao = self::ORGAO[$chave] ?? MetadadosFonte::origem($chave) ?? 'O órgão oficial responsável';

            return [
                'estado' => 'erro_integracao',
                'label' => 'Órgão fora do ar',
                'hex' => CertidaoBadge::HEX_FALHOU,
                'descricao' => $orgao.' está fora do ar no momento: a indisponibilidade é no '
                    .'sistema do próprio órgão, não no OficialData. Já tentamos algumas vezes '
                    .'automaticamente sem retorno. Refaça a consulta mais tarde; se o problema '
                    .'persistir, entre em contato com o suporte.',
            ];
        }

        $global = $diagnostico->globalDe($codigo) ?? $diagnostico->generico();

        return [
            'estado' => 'erro_integracao',
            'label' => $global['rotulo'],
            'hex' => CertidaoBadge::HEX_FALHOU,
            'descricao' => $global['texto'],
        ];
    }

    /** Texto curto p/ o tooltip rápido do badge (status + breve resumo). */
    private function descricaoCert(string $estado, string $label, ?string $motivo, ?string $mensagem): string
    {
        $msg = $this->trecho($mensagem);

        return match ($estado) {
            'regular' => $msg ?: 'Situação regular, sem pendências.',
            'atencao' => $msg ?: 'Pendência identificada na consulta.',
            'indeterminado' => $motivo ?: ($msg ?: 'Não foi possível emitir a certidão.'),
            default => $motivo ?: ($msg ?: ($label !== '' ? $label : 'Sem informação disponível.')),
        };
    }

    private function trecho(?string $texto): ?string
    {
        $t = $this->limpar($texto);

        return $t !== null ? \Illuminate\Support\Str::limit($t, 140) : null;
    }

    private function blocoFalhou(string $chave, string|array|null $origem = null): array
    {
        $erro = $this->erroCert($origem, $chave);

        $bloco = $this->bloco(
            $chave,
            $this->tituloCertidao($chave),
            ['label' => $erro['label'], 'hex' => $erro['hex']],
            [],
            [],
            $erro['descricao'],
        );

        // 🔴 Falha de fonte cuja repetição gasta na ORIGEM não pode sair em cinza-itálico.
        //
        // O card monta a mensagem de falha no mesmo ramo discreto de qualquer observação — foi o
        // defeito que o `EM_EMISSAO` já corrigiu logo acima dele ("nenhum aviso, nenhum motivo,
        // nenhuma saída"). Aqui o texto explica que houve COBRANÇA e ESTORNO, e é a única coisa na
        // tela que diz ao cliente o que houve com o dinheiro dele: itálico cinza é a tipografia
        // errada para a informação mais cara do card.
        //
        // A marca também carrega a AÇÃO. "Não repetimos sozinho" nunca significou "você não pode
        // repetir" — significa que repetir é COMPRA NOVA, com preço cheio, e por isso não entra no
        // fluxo de reconsulta com desconto.
        if ($this->registry()->get($chave) instanceof \App\Services\Consultas\Contracts\FonteNaoIdempotente) {
            // Sem `acao_rotulo`: o rótulo é do botão que JÁ existe ("Consultar novamente") e mora na
            // view junto dele. Um segundo nome para a mesma ação, definido em outro arquivo, é
            // exatamente como as duas variantes divergem depois.
            $bloco['falha_destacada'] = ['titulo' => $erro['label']];
        }

        return $bloco;
    }

    private function registry(): FonteRegistry
    {
        return app(FonteRegistry::class);
    }

    /**
     * Card NEUTRO de fonte que nunca foi consultada (esperada no universo "todas as consultas",
     * mas sem registro de resultado nem de erro). Diferente de FALHA: é oferta, não problema.
     */
    private function blocoNaoConsultada(string $chave, ?array $exclusao = null): array
    {
        $naoSeAplica = $this->naoSeAplica($exclusao);

        return $this->bloco(
            $chave,
            $this->tituloCertidao($chave),
            ['label' => $naoSeAplica !== null ? 'Não se aplica' : 'Não consultada', 'hex' => '#9ca3af'],
            [],
            [],
            $naoSeAplica ?? 'Esta consulta ainda não foi realizada para este documento.',
        );
    }

    /**
     * Frase para a fonte que a COMPRA excluiu deste alvo (`_fontes_excluidas`, gravado pela matriz
     * de aplicabilidade) — `null` quando não houve exclusão.
     *
     * "Não consultada — ainda não foi realizada" sugeria pendência: no lote 786 a eleitoral do CNPJ
     * aparecia assim, quando o CJF só emite para CPF e ela nem foi pedida nem cobrada.
     */
    private function naoSeAplica(?array $exclusao): ?string
    {
        if ($exclusao === null) {
            return null;
        }

        $detalhe = rtrim(trim((string) ($exclusao['detalhe'] ?? '')), '.');

        return ($detalhe !== '' ? $detalhe.'. ' : '').'Por isso não foi pedida nem cobrada para este documento.';
    }

    /** Buckets canônicos por cor do badge (usados na análise agregada e no rollup por CNPJ). */
    private const RANK = ['atencao' => 3, 'indeterminado' => 2, 'regular' => 1, 'neutro' => 0, 'falha' => 0];

    /**
     * Resumo escrito (1 parágrafo) da situação de UM participante — leitura rápida do que a
     * consulta apurou: situação cadastral e regularidade das certidões.
     */
    public function resumoTextual(ConsultaResultado $resultado): ?string
    {
        $dados = is_array($resultado->resultado_dados) ? $resultado->resultado_dados : [];
        if (empty($dados)) {
            return null;
        }

        $frases = [];

        $situacao = trim((string) ($dados['situacao_cadastral'] ?? ''));
        if ($situacao !== '') {
            $regime = trim((string) $this->regimeDisplay($dados));
            $frase = "Situação cadastral {$situacao} na Receita Federal";
            $frase .= $regime !== '' ? " ({$regime})." : '.';
            $frases[] = $frase;
        }

        // Certidões/fontes com veredito PRESENTES no resultado → regulares × pendência ×
        // indeterminadas. Lê os mesmos blocos de "Certidões & comprovantes" (não uma lista fixa
        // de 5 chaves fiscais) — cobre qualquer vertical: fiscal (CND/FGTS/CNDT), advocacia
        // (TJSP/CEIS/protestos...) ou imobiliária (CAR/SPU...) sem precisar listar chave aqui.
        $regulares = [];
        $pendencias = [];
        $indeterminadas = [];
        foreach ($this->blocos($resultado) as $bloco) {
            if (empty($bloco['badge']) || ($bloco['chave'] ?? null) === 'cadastro') {
                continue;
            }
            $bucket = $this->bucketHex($bloco['badge']['hex'] ?? null);
            $nome = $bloco['titulo'] ?? $this->tituloCertidao((string) $bloco['chave']);
            match ($bucket) {
                'regular' => $regulares[] = $nome,
                'atencao' => $pendencias[] = $nome,
                'indeterminado' => $indeterminadas[] = $nome,
                default => null,
            };
        }

        if ($pendencias) {
            $frases[] = 'Pendências em: '.implode(', ', $pendencias).'.';
        }
        if ($regulares && ! $pendencias) {
            $frases[] = 'Certidões consultadas regulares ('.implode(', ', $regulares).').';
        } elseif ($regulares) {
            $frases[] = 'Regulares: '.implode(', ', $regulares).'.';
        }
        if ($indeterminadas) {
            $frases[] = 'Sem emissão (indeterminada): '.implode(', ', $indeterminadas).'.';
        }

        $texto = trim(implode(' ', array_filter($frases)));

        return $texto !== '' ? $texto : null;
    }

    /**
     * Deriva a situação geral (regular/atencao/irregular) e se há pendências
     * a partir do resultado_dados, reusando a mesma classificação de certidões
     * (CertidaoBadge) do resumo. Usado pelo monitoramento contínuo.
     *
     * @return array{situacao_geral: string, tem_pendencias: bool}
     */
    public function situacaoGeral(ConsultaResultado $resultado): array
    {
        $dados = is_array($resultado->resultado_dados) ? $resultado->resultado_dados : [];

        $temPendencia = false;      // certidão com pendência (atenção)
        $temIndeterminada = false;  // certidão sem emissão
        foreach (self::CERTIDOES_BADGE as $chave) {
            if (! isset($dados[$chave]) || ! is_array($dados[$chave])) {
                continue;
            }
            $bucket = $this->bucketHex(CertidaoBadge::classificar($dados[$chave], true)['hex'] ?? null);
            if ($bucket === 'atencao') {
                $temPendencia = true;
            } elseif ($bucket === 'indeterminado') {
                $temIndeterminada = true;
            }
        }

        // Situações cadastrais irregulares da Receita Federal (null/ATIVA não contam).
        $cadastral = strtoupper(trim((string) ($dados['situacao_cadastral'] ?? '')));
        $cadastralIrregular = in_array($cadastral, ['BAIXADA', 'INAPTA', 'SUSPENSA', 'NULA'], true);

        $situacaoGeral = match (true) {
            $temPendencia || $cadastralIrregular => 'irregular',
            $temIndeterminada => 'atencao',
            default => 'regular',
        };

        return [
            'situacao_geral' => $situacaoGeral,
            'tem_pendencias' => $temPendencia,
        ];
    }

    /**
     * Análise agregada do lote: contagem por fonte (regular/atenção/indeterminado/neutro),
     * rollup por CNPJ (pior status) e uma frase-resumo. Alimenta tabela + gráfico do topo.
     *
     * @param  iterable<array{detalhe_blocos?: array}>  $rows  linhas de detalhe (com detalhe_blocos)
     */
    public function analiseLote(iterable $rows): array
    {
        $rows = is_array($rows) ? $rows : iterator_to_array($rows);
        $total = count($rows);

        $fonteAgg = [];
        // `dados` existe porque nem toda fonte tem veredito: JUCESP, ANVISA, AVCB, CCM e situação
        // fiscal entregam CADASTRO, não regularidade. Sem este bucket elas caíam em `sem_info`, e o
        // lote de quem acabou de pagar uma ficha da JUCESP anunciava "1 sem fontes de regularidade"
        // — verdade literal, leitura de "nada foi consultado" (lote 275, 2026-07-30).
        // `aguardando` = documento PAGO e ainda na fila da origem (certidão de inteiro teor: ~4 h
        // úteis no cartório). Ficava dentro de `dados` pelo `default` do match abaixo, e o lote
        // anunciava "1 com dados cadastrais consultados" — verde, barra cheia, coluna Consultada —
        // sobre um documento que ainda não existe. O cliente lê "pronto" e vai procurar o download.
        $cnpjs = ['regular' => 0, 'pendencia' => 0, 'indeterminado' => 0, 'dados' => 0, 'aguardando' => 0, 'sem_info' => 0];
        // Falhas de integração (retry/fatal/erro interno) são contadas por FONTE, não por CNPJ:
        // não dizem nada sobre regularidade (consulta nem rodou), mas precisam aparecer no gráfico
        // distintas de "não consultado". O rollup por CNPJ (regular/pendência/...) ignora falha.
        $falhasFontes = 0;
        // Falhas de fonte cuja repetição gasta dinheiro NA ORIGEM (emolumento de cartório). Elas
        // NÃO podem ser anunciadas como "podem ser reconsultadas": o `RetryConsultaService` as marca
        // inelegíveis (`nao_idempotente`) e o painel logo abaixo diz "Não repetimos sozinho" — o
        // texto do resumo prometia o oposto do que a própria tela entrega (lote #354).
        $falhasNaoRepetiveis = 0;

        foreach ($rows as $row) {
            $blocos = $row['detalhe_blocos'] ?? [];
            $piorRank = -1;
            $temDados = false;
            $temAguardando = false;

            foreach ($blocos as $b) {
                $chave = $b['chave'] ?? null;
                if ($chave === null || $chave === 'cadastro') {
                    continue;
                }

                // Fonte de DADO (sem badge): não entra no rollup de regularidade, mas ENTRA na
                // tabela por fonte. Sem isso o lote comprado só de JUCESP/ANVISA/AVCB exibia a
                // "Análise da Consulta" vazia — a fonte paga não aparecia em lugar nenhum do resumo.
                if (empty($b['badge'])) {
                    $bucket = match ($b['status_consulta'] ?? null) {
                        // Rodou e respondeu. "Não encontrado" também respondeu: a ausência de
                        // cadastro é o achado, e foi cobrada.
                        'SUCESSO', 'NAO_ENCONTRADO' => 'dados',
                        // Pago, protocolado, ainda em fila na origem. NÃO é resultado entregue.
                        'EM_EMISSAO' => 'aguardando',
                        // Gate de saúde da origem: não rodou e não cobrou.
                        'INDISPONIVEL' => 'neutro',
                        // `INDETERMINADO` NÃO pode virar o bucket de regularidade homônimo: é o
                        // retorno do caso MAJORITÁRIO da JUCESP (a Junta acha a empresa e não emite
                        // a ficha — 3 de 4 CNPJs medidos), e mandava o lote anunciar
                        // "1 indeterminado", veredito de regularidade que fonte cadastral não dá.
                        default => $this->blocoTemConteudo($b) ? 'dados' : 'neutro',
                    };

                    $temDados = $temDados || $bucket === 'dados';
                    $temAguardando = $temAguardando || $bucket === 'aguardando';
                } else {
                    $bucket = $this->bucketHex($b['badge']['hex'] ?? null);
                }

                if (! isset($fonteAgg[$chave])) {
                    $fonteAgg[$chave] = [
                        'chave' => $chave,
                        'titulo' => $b['titulo'] ?? $this->nomeFonte($chave),
                        'regular' => 0, 'atencao' => 0, 'indeterminado' => 0, 'dados' => 0,
                        'aguardando' => 0, 'falha' => 0, 'neutro' => 0, 'total' => 0,
                    ];
                }
                $fonteAgg[$chave][$bucket]++;
                $fonteAgg[$chave]['total']++;

                if ($bucket === 'falha') {
                    $falhasFontes++;

                    if (app(FonteRegistry::class)->get($chave) instanceof \App\Services\Consultas\Contracts\FonteNaoIdempotente) {
                        $falhasNaoRepetiveis++;
                    }
                }

                // `dados` e `aguardando` ficam FORA do rollup de regularidade: uma ficha da JUCESP
                // não torna o CNPJ regular nem irregular, e uma certidão ainda em emissão não
                // afirma nada sobre ele. O rollup só cai neles quando nenhuma fonte de veredito
                // participou (o match do bucket por CNPJ, abaixo).
                if (! in_array($bucket, ['dados', 'aguardando'], true)) {
                    $piorRank = max($piorRank, self::RANK[$bucket]);
                }
            }

            $cnpjs[match (true) {
                // 🔴 ANTES de qualquer veredito. Enquanto um documento pago está na fila da origem,
                // a consulta deste alvo NÃO terminou, e todo veredito é provisório. Ranqueado
                // abaixo de `regular`, um alvo com CND regular + certidão em emissão era anunciado
                // como "1 totalmente regular" enquanto a própria linha da tabela dizia "Em emissão"
                // — duas afirmações contraditórias na mesma tela.
                $temAguardando => 'aguardando',
                $piorRank === self::RANK['atencao'] => 'pendencia',
                $piorRank === self::RANK['indeterminado'] => 'indeterminado',
                $piorRank === self::RANK['regular'] => 'regular',
                $temDados => 'dados',
                default => 'sem_info',
            }]++;
        }

        // Ordena por_fonte na ordem canônica.
        $porFonte = [];
        foreach (self::ordem() as $chave) {
            if (isset($fonteAgg[$chave])) {
                $porFonte[] = $fonteAgg[$chave];
            }
        }

        return [
            'total' => $total,
            'por_fonte' => $porFonte,
            'cnpjs' => $cnpjs,
            'falhas' => $falhasFontes,
            'texto' => $this->textoAnalise($total, $cnpjs, $falhasFontes, $falhasNaoRepetiveis),
        ];
    }

    /**
     * O bloco entregou algo ao usuário? Item com valor ou lista com linha. Distingue a fonte de
     * dado que RESPONDEU da que veio vazia — a segunda não pode virar "consultada" no resumo.
     */
    private function blocoTemConteudo(array $bloco): bool
    {
        foreach ((array) ($bloco['itens'] ?? []) as $item) {
            if (($item['valor'] ?? null) !== null && $item['valor'] !== '') {
                return true;
            }
        }

        foreach ((array) ($bloco['listas'] ?? []) as $lista) {
            if ((array) ($lista['linhas'] ?? []) !== []) {
                return true;
            }
        }

        return false;
    }

    private function textoAnalise(int $total, array $cnpjs, int $falhas = 0, int $falhasNaoRepetiveis = 0): string
    {
        if ($total === 0) {
            return 'Nenhum documento consultado neste lote.';
        }

        $plural = $total > 1 ? 'documentos consultados' : 'documento consultado';
        $partes = [];
        if ($cnpjs['regular'] > 0) {
            $partes[] = $cnpjs['regular'].' totalmente '.($cnpjs['regular'] > 1 ? 'regulares' : 'regular');
        }
        if ($cnpjs['pendencia'] > 0) {
            $partes[] = $cnpjs['pendencia'].' com '.($cnpjs['pendencia'] > 1 ? 'pendências' : 'pendência');
        }
        if ($cnpjs['indeterminado'] > 0) {
            $partes[] = $cnpjs['indeterminado'].' '.($cnpjs['indeterminado'] > 1 ? 'indeterminados' : 'indeterminado');
        }
        if (($cnpjs['dados'] ?? 0) > 0) {
            $partes[] = $cnpjs['dados'].' com dados cadastrais consultados';
        }
        if (($cnpjs['aguardando'] ?? 0) > 0) {
            $partes[] = $cnpjs['aguardando'].' com documento em emissão no cartório';
        }
        if ($cnpjs['sem_info'] > 0) {
            $partes[] = $cnpjs['sem_info'].' sem fontes de regularidade';
        }

        $detalhe = $partes ? ': '.$this->juntar($partes).'.' : '.';

        // "por instabilidade e podem ser reconsultadas" só vale quando repetir é de fato uma opção
        // que o sistema oferece. Numa fonte cuja repetição paga emolumento de cartório, prometer
        // isso contradiz o painel de reconsulta da MESMA tela, que a lista como inelegível.
        $sufixoFalha = match (true) {
            $falhas === 0 => '',
            $falhasNaoRepetiveis >= $falhas => ' '.$falhas.' '.($falhas > 1 ? 'consultas não foram concluídas' : 'consulta não foi concluída')
                .' e '.($falhas > 1 ? 'tiveram' : 'teve').' o valor devolvido ao saldo, veja o motivo no detalhe.',
            $falhasNaoRepetiveis > 0 => ' '.$falhas.' consultas falharam; '.$falhasNaoRepetiveis
                .' não são repetidas automaticamente (cobrança da origem), veja o motivo no detalhe.',
            default => ' '.$falhas.' '.($falhas > 1 ? 'consultas falharam' : 'consulta falhou').' por instabilidade e podem ser reconsultadas.',
        };

        return "{$total} {$plural}{$detalhe}{$sufixoFalha}";
    }

    private function juntar(array $partes): string
    {
        if (count($partes) <= 1) {
            return implode('', $partes);
        }
        $ultimo = array_pop($partes);

        return implode(', ', $partes).' e '.$ultimo;
    }

    private function bucketHex(?string $hex): string
    {
        return match ($hex) {
            CertidaoBadge::HEX_REGULAR => 'regular',
            CertidaoBadge::HEX_IRREGULAR => 'atencao',
            CertidaoBadge::HEX_INDETERMINADO => 'indeterminado',
            CertidaoBadge::HEX_FALHOU, CertidaoBadge::HEX_ERRO_INTERNO => 'falha',
            default => 'neutro',
        };
    }

    private function nomeFonte(string $chave): string
    {
        return \App\Support\NomeFonte::de($chave);
    }

    private function bloco(string $chave, string $titulo, ?array $badge, array $itens, array $listas = [], ?string $mensagem = null, ?string $comprovante = null, ?string $nota = null): array
    {
        return [
            'chave' => $chave,
            'titulo' => $titulo,
            'badge' => $badge,
            'itens' => array_values(array_filter($itens, fn ($i) => ($i['valor'] ?? null) !== null && $i['valor'] !== '')),
            'listas' => array_values(array_filter($listas, fn ($l) => ! empty($l['linhas']))),
            'mensagem' => $this->limpar($mensagem),
            'comprovante_url' => $this->urlValida($comprovante),
            'comprovante_rotulo' => self::ROTULO_COMPROVANTE[$chave] ?? 'Ver comprovante',
            // O card mostra o botão "Baixar" ao lado do "Ver" só quando o arquivo é a ENTREGA — quem
            // pagou veio buscar este PDF. No comprovante comum um link basta: ali o arquivo prova
            // que a consulta aconteceu, e ninguém guarda recibo no celular.
            //
            // Quem responde é a própria fonte (`FonteDocumentoEntrega`), pelo mesmo motivo que o
            // teto de bytes: uma segunda lista de chaves aqui envelheceria calada na primeira fonte
            // de cartório nova.
            'comprovante_entrega' => \App\Services\Consultas\ComprovanteArquivador::ehDocumentoEntrega($chave),
            'nota' => $this->limpar($nota),
            // Aviso de INTERPRETAÇÃO do resultado — não é a nota didática azul do rodapé.
            // Mora no topo do corpo do card, antes dos itens, porque a leitura errada acontece
            // na primeira olhada: o cliente vê "18 matrículas" e conclui "18 imóveis" antes de
            // chegar ao rodapé. Ver `ALERTA_INTERPRETACAO`.
            'alerta_interpretacao' => self::ALERTA_INTERPRETACAO[$chave] ?? null,
        ];
    }

    /**
     * Aviso de INTERPRETAÇÃO, no topo do card e antes de qualquer número.
     *
     * Existe para a Pesquisa Prévia do ONR e nasceu de um caso real (lote 353, 2026-08-21): 18
     * matrículas devolvidas para uma senhora que tem um imóvel. As duas coisas são verdadeiras ao
     * mesmo tempo, e a tela não dizia isso em lugar nenhum que o olho alcançasse primeiro.
     *
     * A forma resolve o conflito entre "o cliente PRECISA saber tudo" e "não poluir a tela":
     *   - `titulo` + `resumo` ficam SEMPRE à vista (duas linhas, faixa âmbar, ícone);
     *   - `papeis` são as etiquetas do que aquele nome pode ser ali — é o que converte o aviso
     *     abstrato em algo concreto sem gastar parágrafo;
     *   - `detalhes` e `saida` abrem em um clique, e só então ocupam altura.
     *
     * O texto corrido equivalente continua em `NOTA_FONTE_DADOS`, que é o que vai para o PDF do
     * lote e para a API — lá não existe "abrir".
     */
    private const ALERTA_INTERPRETACAO = [
        'pesquisa_previa_bens' => [
            'titulo' => 'Aparecer aqui NÃO significa ser dono do imóvel',
            'resumo' => 'A lista mostra as matrículas em que o CPF/CNPJ aparece: em qualquer '
                .'papel e de qualquer época. É indício, não prova de propriedade.',
            'papeis_titulo' => 'O nome pode estar ali como',
            'papeis' => [
                'proprietário atual',
                'ex-proprietário',
                'cônjuge que deu anuência',
                'fiador',
                'usufrutuário',
                'credor de hipoteca',
                'herdeiro em inventário',
                'parte em penhora',
            ],
            'detalhes' => [
                [
                    'titulo' => 'Por que o nome fica depois da venda',
                    'texto' => 'A busca lê o Indicador Pessoal (Livro nº 5), índice dos nomes de '
                        .'todos que figuram nos livros do cartório, "ativa ou passivamente" (Lei '
                        .'6.015/73, art. 180). O nome entra na compra e não sai na venda.',
                ],
                [
                    'titulo' => 'Não há data de ato',
                    'texto' => 'O serviço de registro de imóveis não informa quando cada apontamento nasceu. A data no '
                        .'relatório é a da pesquisa, não a do registro.',
                ],
                [
                    'titulo' => 'Muitas matrículas para um imóvel é normal',
                    'texto' => 'Quem comprou, vendeu, assinou como cônjuge ou foi fiador acumula '
                        .'apontamentos. Uma pessoa com um imóvel hoje pode aparecer em dezenas.',
                ],
            ],
            'saida_titulo' => 'Como confirmar a titularidade de hoje',
            'saida' => [
                'Pesquisa Qualificada no cartório indicado: responde por direitos ainda vigentes, '
                    .'até 5 dias úteis, alcança registros desde 01/01/1976.',
                'Certidão de inteiro teor, mostra a cadeia de atos e o proprietário atual.',
            ],
        ],
    ];

    /**
     * Rótulo do botão do arquivo, quando "comprovante" descreve mal o que o cliente vai baixar.
     *
     * Na matrícula o arquivo **é a entrega** — não o recibo de uma consulta feita, e sim o documento
     * de R$ 44,00 que motivou o pedido. "Ver comprovante" fazia o produto parecer um anexo
     * secundário do card.
     *
     * 🔴 O verbo é VER, não "baixar". O clique abre o visualizador (modal no desktop, aba nativa no
     * celular) — quem prometia download e abria uma prévia estava mentindo sobre o próprio botão. O
     * download continua a um toque, no botão "Baixar" ao lado, que aparece nas fontes marcadas
     * {@see \App\Services\Consultas\Contracts\FonteDocumentoEntrega}.
     */
    private const ROTULO_COMPROVANTE = [
        'registradores_matricula' => 'Ver matrícula (PDF)',
        'registradores_certidao' => 'Ver certidão (PDF)',
        'registradores_cadeia_dominial' => 'Ver certidão (PDF)',
        'registradores_certidao_onus' => 'Ver certidão (PDF)',
        'registradores_certidao_vintenaria' => 'Ver certidão (PDF)',
        'registradores_certidao_transcricao' => 'Ver certidão (PDF)',
        'registradores_documento_arquivado' => 'Ver certidão (PDF)',
        'registradores_certidao_propriedade' => 'Ver certidão (PDF)',
        'registradores_certidao_pacto' => 'Ver certidão (PDF)',
        'registradores_certidao_condominio' => 'Ver certidão (PDF)',
        'registradores_certidao_livro3_garantias' => 'Ver certidão (PDF)',
        'registradores_certidao_livro3_auxiliar' => 'Ver certidão (PDF)',
        'registradores_certidao_situacao_juridica' => 'Ver certidão (PDF)',
        'registradores_certidao_agronegocio' => 'Ver certidão (PDF)',
        'registradores_certidao_quesitos' => 'Ver certidão (PDF)',
        'registradores_certidao_negativa_penhor' => 'Ver certidão (PDF)',
        'registradores_certidao_usucapiao' => 'Ver certidão (PDF)',
        'pesquisa_previa_bens' => 'Ver relatório da pesquisa (PDF)',
    ];

    /**
     * Nota didática permanente da fonte de dado — o slot azul do card, que já existia para traduzir
     * mensagem oficial.
     *
     * A visualização de matrícula precisa desta: o PDF sai carimbado "PARA SIMPLES CONSULTA — NÃO
     * VALE COMO CERTIDÃO", e quem leva um documento sem fé pública ao tabelião ou ao banco descobre
     * isso no balcão. Antes o aviso vivia na `mensagem`, em itálico cinza-claro no rodapé do card:
     * a informação mais cara de errar estava na tipografia mais apagada da tela.
     */
    private const NOTA_FONTE_DADOS = [
        'situacao_fiscal_imovel' => 'Consulta à situação do imóvel na prefeitura: mostra o que está em aberto, mas não '
            .'é certidão (não tem número, validade nem fé pública). Para escritura ou financiamento, peça a '
            .'certidão de débitos do imóvel.',
        'registradores_matricula' => 'Este PDF é uma VISUALIZAÇÃO: serve para conferir o teor da '
            .'matrícula (proprietário, ônus, penhoras, cadeia de atos), mas sai carimbado "para '
            .'simples consulta" e NÃO tem fé pública. Para escritura, financiamento, processo '
            .'judicial ou qualquer ato que precise de documento oponível a terceiros, peça a '
            .'certidão de inteiro teor, é outro produto do cartório, com validade e custo próprios.',
        // A afirmativa da irmã. Aqui o risco é o inverso: o cliente subestimar o que tem na mão e
        // pedir de novo, pagando outro emolumento não estornável por um documento que já serve.
        'registradores_certidao' => 'Esta é a CERTIDÃO DE INTEIRO TEOR: documento oficial do '
            .'cartório, com fé pública e assinatura digital, conferível no validador do serviço de registro de imóveis. Vale '
            .'para escritura, financiamento e processo judicial, não é preciso pedir nada além '
            .'dela. O conteúdo vem digitalizado do livro de registro, para leitura humana.',
        // 🔴 A nota mais importante do produto, e a que faltava.
        //
        // O cliente lê uma lista de matrículas e conclui "o alvo tem N imóveis". Está errado, e o
        // erro é caro nos dois sentidos: leva a executar bem que não é do devedor, e leva a
        // desmentir uma pessoa que sabe quantos imóveis tem. Caso real (lote 353): 18 matrículas
        // para uma senhora com um imóvel — as duas coisas verdadeiras ao mesmo tempo.
        //
        // A causa é legal, não é defeito do ONR: a busca lê o Indicador Pessoal, Livro nº 5, que a
        // Lei 6.015/73, art. 180 define como "o repositório dos nomes de todas as pessoas que,
        // individual ou coletivamente, ATIVA OU PASSIVAMENTE, direta ou indiretamente, figurarem
        // nos demais livros". É índice de nomes, não cadastro de donos, e nada apaga o nome quando
        // a pessoa vende. O próprio ONR publica a ressalva no portal.
        'pesquisa_previa_bens' => 'LEIA ANTES DE CONCLUIR: esta lista NÃO é uma lista de imóveis do '
            .'pesquisado. Ela mostra as matrículas em que o CPF/CNPJ APARECE, e o serviço de registro de imóveis não qualifica '
            .'em que papel ele aparece, pode ser proprietário atual, mas também ex-proprietário '
            .'que vendeu há décadas, cônjuge que apenas assinou dando anuência, fiador, '
            .'usufrutuário, credor de hipoteca, herdeiro em inventário ou parte em penhora. A busca '
            .'lê o Indicador Pessoal do cartório (Livro nº 5), que por lei guarda o nome de TODAS '
            .'as pessoas que já figuraram nos livros, ativa ou passivamente, e o nome nunca é '
            .'apagado depois da venda. Some-se que o retorno NÃO traz a data do ato: não há como '
            .'saber, por aqui, se o apontamento é de 1980 ou de ontem: a data que aparece no '
            .'relatório é a da pesquisa. Por isso é normal um alvo com um único imóvel devolver '
            .'muitas matrículas. Para saber o que ainda está em nome dele HOJE, peça a Pesquisa '
            .'Qualificada no cartório indicado (responde "direitos ainda vigentes", até 5 dias '
            .'úteis, alcança registros a partir de 01/01/1976) ou a certidão de inteiro teor de '
            .'cada matrícula, que mostra a cadeia completa de atos.',
    ];

    /**
     * Nota do card das PESQUISAS PROCESSUAIS. Elas vivem no mesmo detalhe das certidões e a origem
     * devolve o ESPELHO da tela de consulta do tribunal (o TJSP manda `.html`, que o
     * `ComprovanteArquivador` converte em PDF) — visualmente indistinguível de uma certidão baixada.
     *
     * Mesmo remédio já aplicado à visualização de matrícula em NOTA_FONTE_DADOS, e pelo mesmo
     * motivo: quem leva um documento sem fé pública ao balcão descobre no balcão. Caso concreto:
     * usuário 533, lote 324 (2026-08-17), comprou `tjsp_primeiro_grau` esperando a certidão do TJSP.
     */
    private const NOTA_PESQUISA_PROCESSUAL = 'Esta consulta é uma PESQUISA no acervo do órgão, '
        .'não uma certidão. O arquivo é o espelho da tela de consulta: não tem número de certidão, '
        .'validade nem fé pública, e não serve para instruir processo, licitação ou cartório. Para '
        .'documento oficial, use a certidão do próprio tribunal, quando disponível no catálogo.';

    /**
     * Nota do card da participação societária. Diz os três limites que a fonte tem, e nenhum deles
     * é evidente olhando para uma lista de empresas com CNPJ e razão social — que é justamente o
     * que faz esta tela parecer mais definitiva do que ela é:
     *
     * 1. o casamento é máscara de CPF + nome, então é indício e não prova;
     * 2. a base é republicada uma vez por mês, então movimento recente não está aqui;
     * 3. a saída sai do diff entre snapshots, com resolução mensal — não é a data do arquivamento.
     *
     * E fecha apontando o caminho da prova, que existe: a ficha da junta comercial.
     */
    private const NOTA_PARTICIPACAO_SOCIETARIA = 'A Receita Federal publica o CPF do sócio '
        .'mascarado, então este resultado é INDÍCIO: o casamento é feito por máscara mais nome '
        .'completo, e homônimo de nome comum pode aparecer. A base é republicada uma vez por mês, '
        .'entrada ou saída recente pode ainda não constar, e a data de saída é a competência em que '
        .'a linha sumiu, não a do arquivamento na junta. Para elevar uma participação a registro '
        .'oficial, use a ficha da junta comercial do estado da empresa.';

    /**
     * Fonte de pesquisa processual (relação de processos por parte). Deriva do GRUPO da vitrine —
     * `advocacia.grupos.processual` — em vez de uma segunda lista aqui: as duas divergiriam, e a
     * vitrine já é a autoridade sobre o que é pesquisa e o que é certidão.
     *
     * 🔴 Mas a vitrine é a autoridade sobre o que se VENDE HOJE, e este presenter também desenha
     * resultado ANTIGO. Fonte aposentada por troca de origem (paga → robô próprio) sai da vitrine
     * e continua registrada; sem a segunda leitura abaixo, todo resultado já gravado por ela
     * passava a ser desenhado com o vocabulário de CERTIDÃO — o lote 585, com 24 processos no
     * `tjsp_segundo_grau`, virava "Irregular". Foi o que aconteceu de forma silenciosa com
     * `tjsp_primeiro_grau` e `tjmg_processos` na troca de 2026-09-03, e o que a troca do 2º grau
     * do TJSP (2026-09-06) teria repetido.
     *
     * Quem responde é a PRÓPRIA FONTE, pelo `grupoDaVitrine()` — a mesma peça que o
     * `CatalogoFontesAvulsas` já usa para o chip "Não é certidão". A lista continua valendo
     * primeiro porque é barata e cobre a fonte que nem está mais registrada.
     */
    public function ehPesquisaProcessual(string $chave): bool
    {
        if (in_array($chave, (array) config('advocacia.grupos.processual.fontes', []), true)) {
            return true;
        }

        $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get($chave);

        return $fonte instanceof \App\Services\Consultas\Contracts\FonteAutoDescrita
            && $fonte->grupoDaVitrine() === 'processual';
    }

    /**
     * Rótulo do veredito de uma pesquisa processual: diz o ACHADO ("Sem processos", "3 processos"),
     * não a regularidade. "Regular"/"Negativa" no card e no chip é o vocabulário de certidão, e é
     * o que fazia a pesquisa passar por uma. A COR não muda junto — quem classifica risco lê o
     * `hex` do badge (`bucketHex`, `analiseLote`), e o veredito de fundo continua o mesmo.
     */
    private function rotuloPesquisaProcessual(array $d, ?array $badge): ?string
    {
        // 🔴 Só quando a consulta CONCLUIU. `Indeterminada` (a origem não respondeu / não conseguiu
        // pesquisar) virando "Sem processos" afirmaria um achado que ninguém fez — troca de
        // vocabulário que mente pior do que a que se está corrigindo. Pego pelo
        // ResultadoDetalhePresenterTest no `mp_sp_inquerito_civil`.
        if (! in_array($this->bucketHex($badge['hex'] ?? null), ['regular', 'atencao'], true)) {
            return null;
        }

        $total = (int) ($d['total_registros'] ?? $d['total_processos'] ?? 0);

        if ($total === 0) {
            return 'Sem processos';
        }

        // 🔴 "30+", não "30", quando a fonte declara que a relação bateu no corte da origem
        // (`relacao_limitada`). O chip é a superfície mais visível do card: a contagem exata aqui
        // repetia, em letra grande, a afirmação que a mensagem deixou de fazer.
        //
        // Duas famílias declaram a chave, por medições diferentes:
        //   • PJe legado — `PjeProcessosFonteBase::LIMITE_DA_TELA` (30, o que a tela pública exibe);
        //   • e-SAJ — `FonteTetoDeRelacao` (o teto por tribunal: TJAL 2.000, TJCE 3.000, TJMS 500,
        //     TJSP 1.000, medidos em 2026-09-12 com dois litigantes sem relação entre si).
        // Quem declarar a chave é atendido sem mexer aqui — é por isso que o chip pergunta pelo
        // bloco e não pela família.
        if (($d['relacao_limitada'] ?? false) === true) {
            return $total.'+ processos';
        }

        return $total.' '.($total === 1 ? 'processo' : 'processos');
    }

    /**
     * Chip de fita de uma fonte de LISTA: diz QUANTO a origem achou, nunca se o alvo é regular.
     *
     * Verde no achado, âmbar no zero, NUNCA vermelho — nestas fontes achar é o produto, e não
     * achar não é irregularidade de ninguém. Vive num método só porque os dois loops de
     * `certidoes()` (`SIGLAS` e `SIGLAS_DADOS`) precisam do MESMO chip: duas cópias divergiriam,
     * e foi exatamente uma ausência dessas que deixou o INPI carimbado de "Regular".
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function chipContagemLista(string $chave, string $sigla, array $d): array
    {
        [$singular, $plural, $vazio] = self::CONTAGEM_LISTA[$chave];
        $total = (int) ($d['total_registros'] ?? 0);

        return [
            'chave' => $chave,
            'sigla' => $sigla,
            'titulo' => $this->nomeFonte($chave),
            'label' => $total > 0
                ? $total.' '.($total === 1 ? $singular : $plural)
                : $vazio,
            'estado' => 'neutro',
            'hex' => $total > 0 ? '#047857' : '#b45309',
            'motivo' => null,
            'descricao' => (string) ($d['mensagem'] ?? ''),
        ];
    }

    /**
     * Quem, entre os documentos que as fontes deste resultado NOMEARAM, já é gente do usuário.
     *
     * 🔴 **É a mesma lacuna que a placa tinha até 2026-09-04, uma camada antes.** A
     * `titular_telefone` devolve o CPF do titular da linha, a `titular_email` devolve uma lista de
     * cadastros e a `investigativa_cpf` devolve os parentes com CPF — e os três só eram impressos.
     * Ninguém perguntava se aquele documento já é cliente, participante ou empresa própria de quem
     * está consultando, que é a pergunta que decide a diligência.
     *
     * ⚠️ **O selo diz QUEM é, nunca o quanto vale.** A força de cada afirmação continua vindo do
     * rótulo em volta: "CPF/CNPJ do titular" é a origem nomeando UMA pessoa; "Pessoas ligadas a
     * este e-mail" é uma lista sem método declarado, que o smoke de 2026-08-27 provou trazer quem
     * não é o titular. Um selo idêntico nos dois seria a tela achatando essa diferença.
     *
     * @param  array<string,mixed>  $dados
     */
    private function carregarCruzamento(ConsultaResultado $resultado, array $dados): void
    {
        $this->cruzamentoCadastro = [];
        $this->documentoDoAlvo = null;
        $this->arquivoDoAlvo = null;

        // 🔴 A conta sai do ALVO, não do resultado: `consulta_resultados` não tem `user_id` — a
        // dona da consulta é a ficha (participante ou cliente), que é de onde
        // `PatrimonioService::persistir()` também tira o escopo. Ler uma coluna inexistente
        // devolvia 0 e o cruzamento nunca acontecia, em silêncio.
        $alvo = $resultado->participante ?: $resultado->cliente;
        $userId = (int) ($alvo->user_id ?? 0);

        if ($userId === 0) {
            return;
        }

        $this->documentoDoAlvo = Documento::normalizar((string) ($alvo->documento ?? '')) ?: null;

        // Alvo Cliente arquiva sob si; alvo Participante arquiva sob o cliente dele. Participante
        // órfão (sem `cliente_id`) não oferece destino — a tela cai no fluxo de escolha manual em
        // vez de inventar um arquivamento que o usuário não pediu.
        $clienteDoAlvo = $alvo instanceof Cliente ? (int) $alvo->id : (int) ($alvo->cliente_id ?? 0);

        if ($clienteDoAlvo > 0) {
            $this->arquivoDoAlvo = [
                'cliente_id' => $clienteDoAlvo,
                'rotulo' => $alvo instanceof Cliente
                    ? (trim((string) $alvo->nomeExibicao()) ?: 'este cliente')
                    : (trim((string) ($alvo->cliente->nomeExibicao() ?? '')) ?: 'o cliente deste alvo'),
                // Arquivo = empresa própria: o vínculo se diz "sua empresa", não o nome da pessoa.
                'propria' => $alvo instanceof Cliente ? (bool) $alvo->is_empresa_propria : (bool) ($alvo->cliente?->is_empresa_propria ?? false),
            ];
        }

        // 🔴 A lista dos documentos nomeados mora em `DocumentosNomeados`, não aqui. O
        // `resolverAlvoDoResultado` usa a MESMA lista como guard antes de criar cadastro com a
        // finalidade LGPD do lote — duas cópias fariam a porta aceitar um documento que esta tela
        // nunca ofereceu. Até 2026-09-06 este trecho lia `busca_cpf_por_nome.documento`, chave que
        // a fonte nunca gravou (ela devolve `candidatos`): o selo jamais acendia na busca por nome,
        // que é onde ele mais decide — homônimo é o caso normal dela.
        $docs = DocumentosNomeados::de($dados);

        if ($docs === []) {
            return;
        }

        $this->cruzamentoCadastro = app(AlvosDoCadastro::class)->porDocumento($userId, $docs);
    }

    /**
     * "MARIA SILVA (seu cliente)" — ou `null` quando o documento não é ninguém do cadastro.
     *
     * 🔴 O documento do PRÓPRIO alvo nunca devolve selo: o card inteiro já é dele, e escrever
     * "seu participante FULANO" ao lado do nome dele é ruído que ensina o leitor a ignorar o selo
     * justamente onde ele significa alguma coisa.
     */
    private function seloCadastro(mixed $documento, mixed $nomeDaOrigem = null): ?string
    {
        $doc = Documento::normalizar((string) ($documento ?? '')) ?: null;

        if ($doc === null || $doc === $this->documentoDoAlvo) {
            return null;
        }

        $alvo = $this->cruzamentoCadastro[$doc] ?? null;

        if ($alvo === null) {
            return null;
        }

        $papel = match (true) {
            (bool) $alvo['empresa_propria'] => 'sua empresa',
            $alvo['tipo'] === 'cliente' => 'seu cliente',
            default => 'seu participante',
        };

        // ⚠️ Nome repetido é ruído. Medido em produção (resultado 1358): a linha saía
        // "Nome: JOAO VICTOR ... · No seu cadastro: JOAO VICTOR ... (seu cliente)" — o campo novo
        // gastava metade da linha para dizer o que a linha já dizia. Quando os dois nomes são o
        // mesmo, só o PAPEL é informação nova; quando divergem, o nome do cadastro é justamente o
        // que o leitor precisa ver, porque a base abrevia e ele não reconheceria a pessoa.
        $daOrigem = trim((string) ($nomeDaOrigem ?? ''));

        if ($daOrigem !== '' && NomeCanonico::normalizar($daOrigem) === NomeCanonico::normalizar($alvo['nome'])) {
            return $papel;
        }

        return $alvo['nome'].' ('.$papel.')';
    }

    private function empregador(array $dados): array
    {
        $nome = $this->textoRegistro($dados['empregador'] ?? null);
        $tipo = (string) (($dados['documento'] ?? null) ?: 'PJ');

        return $this->item('Empregador', TextoOficial::nomeEntidade($nome, $tipo));
    }

    private function item(string $label, mixed $valor, ?string $tooltip = null): array
    {
        return ['label' => $label, 'valor' => \App\Support\RegistroImoveisApresentacao::texto($this->texto($valor)), 'tooltip' => $this->limpar($tooltip)];
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Cadastro (minhareceita)
    // ──────────────────────────────────────────────────────────────────────────

    private function blocoCadastro(array $d): ?array
    {
        $temCadastro = isset($d['razao_social']) || isset($d['situacao_cadastral']) || isset($d['cnaes']) || isset($d['qsa']);
        if (! $temCadastro) {
            return null;
        }

        $situacao = trim((string) ($d['situacao_cadastral'] ?? ''));
        $motivo = trim((string) ($d['motivo_situacao_cadastral'] ?? ''));

        $itens = [
            $this->item('Nome fantasia', $d['nome_fantasia'] ?? null),
            $this->item('Situação cadastral', $situacao !== '' ? $situacao : null, $motivo !== '' ? "Motivo: {$motivo}" : null),
            $this->item('Natureza jurídica', $d['natureza_juridica'] ?? null),
            $this->item('Porte', $d['porte'] ?? null),
            $this->item('Capital social', $this->moeda($d['capital_social'] ?? null)),
            $this->item('Matriz/Filial', isset($d['matriz_filial']) ? ucfirst((string) $d['matriz_filial']) : null),
            $this->item('Início de atividade', $d['data_inicio_atividade'] ?? null),
            $this->item('Regime tributário', $this->regimeDisplay($d), match ($d['regime_tributario_origem'] ?? null) {
                'matriz' => 'Publicado pela RFB no CNPJ da matriz (regime é da empresa).',
                'estimado' => (string) ($d['regime_tributario_nota'] ?? 'Estimado pelo sistema, a RFB não publica o regime deste CNPJ.'),
                default => null,
            }),
            ...$this->itensEndereco($d['endereco'] ?? null),
            $this->item('Telefone', $d['telefone_1'] ?? null),
        ];

        $listas = [
            $this->lista('CNAEs', array_map(function ($c) {
                $cod = trim((string) ($c['codigo'] ?? ''));
                $desc = trim((string) ($c['descricao'] ?? ''));
                $marca = ! empty($c['principal']) ? ' (principal)' : '';

                return trim(($cod !== '' ? "{$cod}: " : '').$desc).$marca;
            }, is_array($d['cnaes'] ?? null) ? $d['cnaes'] : [])),
            $this->lista('Quadro societário (QSA)', array_map(function ($s) {
                $nome = trim((string) ($s['nome'] ?? ''));
                $qual = trim((string) ($s['qualificacao'] ?? ''));
                $entrada = trim((string) ($s['data_entrada'] ?? ''));
                $extra = array_filter([$qual, $entrada !== '' ? "desde {$entrada}" : '']);

                return $nome.(! empty($extra) ? ' - '.implode(', ', $extra) : '');
            }, is_array($d['qsa'] ?? null) ? $d['qsa'] : [])),
            $this->lista('Histórico de regime (RFB)', array_map(function ($r) {
                $ano = trim((string) ($r['ano'] ?? ''));
                $forma = trim((string) ($r['forma'] ?? ''));

                return trim("{$ano}: {$forma}", ' :');
            }, is_array($d['regime_tributario_historico'] ?? null) ? $d['regime_tributario_historico'] : [])),
        ];

        // Badge da situação cadastral — mesma régua do RiskScoreService::scoreCadastral
        // (ATIVA=0, SUSPENSA=50, INAPTA/BAIXADA/NULA=100): a situação já pesa 15% no
        // score, então ganha badge em "Regularidade & Score" como as certidões.
        $badge = null;
        if ($situacao !== '') {
            $badge = match (mb_strtoupper($situacao)) {
                'ATIVA' => ['label' => 'Ativa', 'hex' => CertidaoBadge::HEX_REGULAR],
                'SUSPENSA' => ['label' => 'Suspensa', 'hex' => CertidaoBadge::HEX_INDETERMINADO],
                'INAPTA', 'BAIXADA', 'NULA' => ['label' => ucfirst(mb_strtolower($situacao)), 'hex' => CertidaoBadge::HEX_IRREGULAR],
                default => ['label' => mb_strtoupper($situacao), 'hex' => CertidaoBadge::HEX_OUTRO],
            };
        }

        return $this->bloco('cadastro', 'Dados cadastrais', $badge, $itens, $listas);
    }

    private function blocoCadastroPf(array $d, int|string|null $resultadoId = null): array
    {
        $situacao = trim((string) ($d['situacao_cadastral'] ?? $d['status'] ?? ''));
        $badge = ! empty($d['falecido'])
            ? ['label' => 'Óbito informado', 'hex' => CertidaoBadge::HEX_IRREGULAR]
            : CertidaoBadge::classificar(['status' => $situacao], true);

        return $this->bloco(
            'cadastro_pf',
            'Cadastro e situação do CPF',
            $badge,
            [
                $this->item('Nome', $d['nome'] ?? null),
                $this->item('Nome civil', $d['nome_civil'] ?? null),
                $this->item('Nome social', $d['nome_social'] ?? null),
                $this->item('CPF', isset($d['cpf']) ? Cpf::formatar((string) $d['cpf']) : null),
                $this->item('Situação cadastral', $situacao !== '' ? $situacao : null),
                $this->item('Nascimento', $d['data_nascimento'] ?? null),
                $this->item('Inscrição no CPF', $d['data_inscricao'] ?? null),
                $this->item('Ano do óbito', $d['ano_obito'] ?? null),
                $this->item('Consulta realizada em', $d['consulta_em'] ?? null),
                // Código de controle da RFB: é o que valida o comprovante no site oficial.
                // Vinha persistido em `comprovante` (onde era lixo, porque não é URL) e não
                // aparecia em lugar nenhum da ficha. O fallback resgata os resultados ANTIGOS,
                // gravados antes da correção: lá o código ainda está em `comprovante`.
                $this->item('Código de controle', $d['certidao_codigo'] ?? $this->codigoNaoUrl($d['comprovante'] ?? null)),
            ],
            [],
            // O ANO entra na frase: o card do canvas mostra só ela, e "informa ano de óbito"
            // sem dizer o ano obrigava a abrir a ficha para a única informação que importa.
            ! empty($d['falecido'])
                ? (trim((string) ($d['ano_obito'] ?? '')) !== ''
                    ? 'A Receita Federal informa óbito em '.trim((string) $d['ano_obito']).' para este CPF.'
                    : 'A Receita Federal informa óbito para este CPF.')
                : null,
            $this->comprovanteUrl($resultadoId, 'cadastro_pf', $d),
        );
    }

    /**
     * Os CPFs que correspondem ao nome pesquisado.
     *
     * 🔴 **Vai como LISTA, e cada linha carrega nascimento e sexo junto do documento.** Homônimo é
     * o caso normal desta busca, não a exceção: sem os desempatadores na mesma linha, o card
     * ofereceria três CPFs indistinguíveis e o usuário escolheria no chute — gastando a fonte
     * seguinte no documento errado. Os campos que a origem manda de graça são exatamente os que
     * fazem a escolha, e é por isso que nenhum deles é acabamento.
     *
     * ⚠️ **O total da origem é item próprio, e não some quando bate com o exibido.** Ele é a única
     * coisa que separa "estes são todos" de "estes são os primeiros de quarenta" — e a segunda
     * leitura, se ficar implícita, vira a conclusão errada de que o homônimo procurado não existe.
     */
    private function blocoBuscaCpfPorNome(array $d, int|string|null $resultadoId = null): array
    {
        $candidatos = (array) ($d['candidatos'] ?? []);
        $total = (int) ($d['total_origem'] ?? count($candidatos));
        $situacao = match (strtoupper(trim((string) ($d['status_consulta'] ?? $d['status'] ?? '')))) {
            'SUCESSO', 'POSITIVA' => 'Busca concluída',
            'NAO_ENCONTRADO', 'NAO_ENCONTRADA', 'NEGATIVA' => 'Nenhum resultado',
            'INDISPONIVEL', 'NAO_CONSULTADA' => 'Não concluída',
            default => null,
        };

        $itens = [
            $this->item('Situação da busca', $situacao),
            $this->item('CPFs correspondentes', count($candidatos) === 0 ? null : (string) count($candidatos)),
            $this->item(
                'Resultados na origem',
                $total > count($candidatos) ? (string) $total : null,
                'A origem informou mais resultados do que devolveu na resposta. Um nome mais '
                    .'específico reduz a lista; a busca não tem paginação.',
            ),
        ];

        $listas = [$this->lista('Pessoas com este nome', array_map(function ($candidato): string {
            return $this->camposEmLinha([
                'Nome' => $candidato['nome'] ?? null,
                'CPF' => $candidato['cpf_formatado'] ?? null,
                'Nascimento' => $candidato['nascimento'] ?? null,
                'Sexo' => $candidato['sexo'] ?? null,
                // O selo é o que desempata o homônimo: entre onze CPFs, o que já é gente do
                // usuário é o candidato que ele reconhece. Mesma peça das outras buscas inversas.
                'No seu cadastro' => $this->seloCadastro($candidato['cpf'] ?? null, $candidato['nome'] ?? null),
            ]);
        }, $candidatos))];

        $bloco = $this->bloco(
            'busca_cpf_por_nome',
            $this->nomeFonte('busca_cpf_por_nome'),
            null,
            $itens,
            $listas,
            $d['mensagem'] ?? null,
            $this->comprovanteUrl($resultadoId, 'busca_cpf_por_nome', $d),
            'Busca por nome em base agregada privada, sem fé pública e sem documento anexável. '
                .'Nome igual não é a mesma pessoa: confirme o CPF por outra fonte antes de usá-lo.',
        );

        $bloco['acoes_cadastro'] = $this->acoesCadastroDeCandidatos(array_map(fn ($candidato) => [
            'documento' => $candidato['cpf'] ?? null,
            'nome' => $candidato['nome'] ?? null,
            // Os desempatadores viajam junto para a confirmação: a tela pergunta "guardar
            // ESTE?" e quem confirma precisa reconhecer a pessoa sem voltar à lista.
            'detalhe' => [
                'Nascimento' => $candidato['nascimento'] ?? null,
                'Sexo' => $candidato['sexo'] ?? null,
            ],
        ], $candidatos), $resultadoId);

        return $bloco;
    }

    /**
     * A saída do CPF descoberto: guardá-lo no cadastro, um a um e por decisão explícita.
     *
     * 🔴 **Existe porque o achado morria na tela.** Quem paga esta fonte paga para descobrir um
     * CPF, e até 2026-09-06 o único destino dele era o copiar-e-colar: o usuário recadastrava o
     * documento à mão em outra tela, redigitando o nome que a origem já tinha devolvido — e
     * digitação à mão de CPF é como nasce cadastro sobre documento errado.
     *
     * 🔴 **Nunca automático, e a razão é o próprio produto da fonte.** Homônimo é o caso NORMAL
     * aqui: promover sozinha o primeiro candidato faria o sistema afirmar uma identidade que ele
     * não tem como sustentar. Quem escolhe entre os onze é quem responde pela escolha — e é
     * exatamente essa decisão que o comprovante da fonte registra ({@see
     * \App\Services\Consultas\Fontes\Investigacao\BuscaCpfPorNomeFonte::fichasComprovante()}).
     * A regra é a mesma de `BuscarCpfPorNome::promoveSozinha()`, que só grava identidade quando os
     * seis dígitos publicados pela Receita deixam UM candidato de pé; aqui não há máscara nenhuma
     * para desempatar, então não há promoção automática.
     *
     * ⚠️ **Candidato que já é gente do usuário não vira botão.** Ele já tem ficha, e oferecer
     * "guardar" ali convidaria à duplicata que a invariante de identidade proíbe — o selo na linha
     * já diz o que precisa ser dito.
     *
     * O mesmo botão serve às outras buscas que NOMEIAM gente: o titular do telefone, os donos da
     * placa, os cadastros do e-mail e os parentes. Cada fonte entrega as pessoas já normalizadas
     * (`documento`, `nome`, `detalhe`); quem aceita o POST é `DocumentosNomeados`, que precisa
     * conhecer a mesma fonte — botão sem entrada lá devolveria 422.
     *
     * @param  list<array{documento: mixed, nome: mixed, detalhe?: array<string, mixed>}>  $pessoas
     * @return array{titulo: string, ajuda: string, resultado_id: int|string, cliente_id: int|null, cliente_rotulo: string|null, itens: list<array<string,mixed>>}|null
     */
    private function acoesCadastroDeCandidatos(array $pessoas, int|string|null $resultadoId, bool $umClique = false, bool $mostraGuardados = false): ?array
    {
        if ($resultadoId === null || $pessoas === []) {
            return null;
        }

        $itens = [];
        $vistos = [];
        // Quem o job JÁ guardou sozinho por este resultado (titular automático, pacote D): vira a
        // linha "guardada como… · Desfazer" no lugar do botão. docs/produtos/consulta-cnpj/titular-automatico.md
        $guardados = [];

        foreach ($pessoas as $pessoa) {
            $doc = Documento::normalizar((string) ($pessoa['documento'] ?? '')) ?? '';
            $formatado = $this->documento($doc);

            if ($formatado === null || isset($vistos[$doc]) || $doc === $this->documentoDoAlvo) {
                continue;
            }

            $cadastrado = $this->cruzamentoCadastro[$doc] ?? null;
            if ($cadastrado !== null) {
                $vistos[$doc] = true;
                // Só o bloco da fonte que GUARDOU (telefone/placa) diz "Guardamos…": a mesma pessoa
                // nomeada por outra fonte do mesmo resultado repetia a linha (resultado 1372).
                if ($mostraGuardados && ($cadastrado['tipo'] ?? null) === 'participante') {
                    $p = \App\Models\Participante::with('cliente')->find($cadastrado['id'] ?? 0);
                    $ref = (array) ($p?->origem_ref ?? []);
                    if ($p && ($ref['automatico'] ?? false) === true && (int) ($ref['resultado_id'] ?? 0) === (int) $resultadoId) {
                        $guardados[] = [
                            'participante_id' => $p->id,
                            'nome' => $p->razao_social ?: ($pessoa['nome'] ?? $formatado),
                            'documento_rotulo' => (strlen($doc) === 14 ? 'CNPJ ' : 'CPF ').$formatado,
                            'vinculo_rotulo' => $p->cliente?->is_empresa_propria
                                ? 'sua empresa'
                                : ($p->cliente?->razao_social ?: ($p->cliente?->nome ?: 'seu cliente')),
                            'ficha_url' => '/app/participante/'.$p->id,
                        ];
                    }
                }

                continue;
            }

            $vistos[$doc] = true;

            $itens[] = [
                'documento' => $doc,
                'documento_formatado' => $formatado,
                'documento_rotulo' => (strlen($doc) === 14 ? 'CNPJ ' : 'CPF ').$formatado,
                'nome' => trim((string) ($pessoa['nome'] ?? '')) ?: null,
                'detalhe' => $this->camposEmLinha((array) ($pessoa['detalhe'] ?? [])) ?: null,
            ];
        }

        if ($itens === [] && $guardados === []) {
            return null;
        }

        return [
            'titulo' => 'Guardar no cadastro',
            'ajuda' => 'Guardar cria a ficha da pessoa e nada mais, não afirma que ela é a que '
                .'você procura, e não executa consulta nenhuma.',
            'resultado_id' => $resultadoId,
            'cliente_id' => $this->arquivoDoAlvo['cliente_id'] ?? null,
            'cliente_rotulo' => $this->arquivoDoAlvo['rotulo'] ?? null,
            'cliente_propria' => (bool) ($this->arquivoDoAlvo['propria'] ?? false),
            'itens' => $itens,
            'guardados' => $guardados,
            // Sem o seletor de 3 opções: o vínculo segue a regra do alvo (cliente do alvo, ou a
            // empresa própria). O leigo pulava o seletor e a pessoa morria na tela.
            'um_clique' => $umClique,
        ];
    }

    /**
     * O titular de um telefone e onde ele mora.
     *
     * 🔴 **O endereço aparece duas vezes de propósito: montado numa linha e depois campo a campo.**
     * A linha é para ler e copiar para a petição; os campos são para conferir e para o dossiê, que
     * endereça ofício por CEP e município. Uma só das duas formas obrigaria a tela a remontar a
     * outra — e remontar endereço em cada tela é como as três telas divergem.
     *
     * ⚠️ A nota do rodapé não é acabamento: a base não declara COMO o número foi vinculado, e
     * linha portada produz exatamente o mesmo registro que linha ativa há dez anos.
     */
    private function blocoTitularTelefone(array $d, int|string|null $resultadoId = null): array
    {
        $itens = [
            $this->item('Situação da busca', $d['status'] ?? null),
            $this->item('Telefone consultado', $d['telefone'] ?? null),
            $this->item('Cadastro do titular', $d['cadastro_titular'] ?? null),
            $this->item('Titular', $d['titular_nome'] ?? null),
            $this->item('CPF/CNPJ do titular', $this->documento($d['titular_documento'] ?? null)),
            // 🔴 Aqui a origem nomeia UMA pessoa, com endereço — é o indício que
            // `ResolverAlvoPorSemente::promoveSozinha()` aceita. Se ela já está no cadastro de
            // quem consultou, isso é o achado da consulta, não um detalhe do rodapé.
            $this->item(
                'No seu cadastro',
                $this->seloCadastro($d['titular_documento'] ?? null, $d['titular_nome'] ?? null),
                'Este documento já está no seu cadastro. Quem afirma a titularidade da linha é a '
                    .'base; o seu cadastro só diz quem é a pessoa.',
            ),
            ...$this->itensEndereco(
                $d['endereco'] ?? null,
                'O endereço vem do cadastro associado à linha, não de registro público. Serve para '
                    .'localizar e conferir; a citação exige a diligência de sempre.',
            ),
            $this->item('Logradouro', $d['logradouro'] ?? null),
            $this->item('Número', $d['numero'] ?? null),
            $this->item('Complemento', $d['complemento'] ?? null),
            $this->item('Bairro', $d['bairro'] ?? null),
            $this->item('Município', $this->municipioUf($d['municipio'] ?? null, $d['uf'] ?? null)),
            $this->item('CEP', $d['cep'] ?? null),
        ];

        $bloco = $this->bloco(
            'titular_telefone',
            $this->nomeFonte('titular_telefone'),
            null,
            $itens,
            [],
            $d['mensagem'] ?? null,
            $this->comprovanteUrl($resultadoId, 'titular_telefone', $d),
            'Busca reversa em base agregada privada, sem fé pública e sem documento anexável. A '
                .'origem não informa desde quando a linha é do titular: número portado ou '
                .'reaproveitado gera o mesmo registro.',
        );

        // Guardar leva o endereço da linha para a ficha (`DocumentosNomeados::ficha`): mesmo
        // antigo, é onde citar e procurar bem.
        $bloco['acoes_cadastro'] = $this->acoesCadastroDeCandidatos([[
            'documento' => $d['titular_documento'] ?? null,
            'nome' => $d['titular_nome'] ?? null,
            'detalhe' => ['Telefone' => $d['telefone'] ?? null, 'Endereço' => $d['endereco'] ?? null],
        ]], $resultadoId, umClique: true, mostraGuardados: true);

        return $bloco;
    }

    /**
     * Os cadastros associados a um e-mail.
     *
     * 🔴 **Vai como LISTA, e nunca promove o primeiro a "titular".** É a diferença de natureza para
     * o `titular_telefone` e a `confirmacao_veicular`: lá existe um registro que nomeia UMA pessoa,
     * aqui existe uma associação sem método declarado. O smoke de 2026-08-27 devolveu, para um
     * endereço pessoal conhecido, alguém que não é o titular — um nome sozinho num campo chamado
     * "titular" seria lido como fato.
     */
    private function blocoTitularEmail(array $d, int|string|null $resultadoId = null): array
    {
        $candidatos = (array) ($d['candidatos'] ?? []);
        $total = (int) ($d['total_origem'] ?? count($candidatos));

        $itens = [
            $this->item('Situação da busca', $d['status'] ?? null),
            $this->item('Cadastros associados', count($candidatos) === 0 ? null : (string) count($candidatos)),
            $this->item(
                'Resultados na origem',
                $total > count($candidatos) ? (string) $total : null,
                'A origem informou mais resultados do que devolveu na resposta. A busca não tem paginação.',
            ),
        ];

        $listas = [$this->lista('Pessoas ligadas a este e-mail', array_map(function ($candidato): string {
            return $this->camposEmLinha([
                'Nome' => $candidato['nome'] ?? null,
                'CPF/CNPJ' => $this->documento($candidato['documento'] ?? null),
                'Nascimento' => $candidato['nascimento'] ?? null,
                'Sexo' => $candidato['sexo'] ?? null,
                // ⚠️ Vai como CAMPO da linha, e não como selo do bloco: a lista continua sendo
                // lista. Destacar o candidato que está no cadastro promoveria a "titular" quem a
                // origem não chamou de titular — o defeito que este bloco existe para evitar.
                'No seu cadastro' => $this->seloCadastro($candidato['documento'] ?? null, $candidato['nome'] ?? null),
            ]);
        }, $candidatos))];

        $bloco = $this->bloco(
            'titular_email',
            $this->nomeFonte('titular_email'),
            null,
            $itens,
            $listas,
            $d['mensagem'] ?? null,
            $this->comprovanteUrl($resultadoId, 'titular_email', $d),
            'Busca reversa em base agregada privada, sem fé pública e sem documento anexável. A '
                .'origem não declara como o endereço foi vinculado a cada cadastro: é o indício '
                .'mais fraco do catálogo, e serve para orientar a diligência, não para identificar.',
        );

        // Um botão por cadastro, como na busca por nome: guardar arquiva a pessoa, não a promove
        // a titular do e-mail.
        $bloco['acoes_cadastro'] = $this->acoesCadastroDeCandidatos(array_map(fn ($candidato) => [
            'documento' => $candidato['documento'] ?? null,
            'nome' => $candidato['nome'] ?? null,
            'detalhe' => ['Nascimento' => $candidato['nascimento'] ?? null, 'Sexo' => $candidato['sexo'] ?? null],
        ], $candidatos), $resultadoId, umClique: true);

        return $bloco;
    }

    /** Ficha agregada de descoberta: sem badge de regularidade e sem promessa de fé pública. */
    /**
     * "Endereço mais provável" e o convite para a fonte que falta (17/12/2026).
     *
     * O bloco sai UMA vez por resultado: no card do bureau quando ele está aqui, porque é ele que
     * traz a data; senão no da busca de localização. O convite vai no card da fonte consultada e
     * aponta a outra: a localização convida para o bureau (endereço com data) e o bureau convida
     * para a localização (mais endereços, telefones e parentes). Só pré-marca a consulta: o preço
     * aparece na tela antes de confirmar.
     */
    private function comEnderecoProvavel(array $bloco, string $chave, array $dados, ConsultaResultado $resultado): array
    {
        $id = (int) $resultado->getKey();
        if (! array_key_exists($id, $this->enderecoProvavel)) {
            $this->enderecoProvavel[$id] = app(EnderecoMaisProvavel::class)->doResultado($resultado);
        }
        $cruzamento = $this->enderecoProvavel[$id];
        if ($cruzamento === null) {
            return $bloco;
        }

        $bureauAqui = is_array($dados[EnderecoMaisProvavel::BUREAU] ?? null) && $dados[EnderecoMaisProvavel::BUREAU] !== [];
        $cardDoBloco = $bureauAqui ? EnderecoMaisProvavel::BUREAU : EnderecoMaisProvavel::LOCALIZACAO;
        if ($chave === $cardDoBloco && $cruzamento['principal'] !== null) {
            $bloco['endereco_provavel'] = $cruzamento;
        }

        $convite = match (true) {
            $chave === EnderecoMaisProvavel::LOCALIZACAO && ! $cruzamento['tem_bureau'] => [
                'fonte' => EnderecoMaisProvavel::BUREAU,
                'titulo' => 'Descubra qual endereço é o mais recente',
                'texto' => 'Com a data de cada endereço e aviso de óbito.',
                'rotulo' => 'Ver endereços com data',
                'icone' => 'calendario',
            ],
            $chave === EnderecoMaisProvavel::BUREAU && ! $cruzamento['tem_localizacao'] => [
                'fonte' => EnderecoMaisProvavel::LOCALIZACAO,
                'titulo' => 'Encontre mais endereços, telefones e parentes',
                'texto' => 'A busca de localização também traz e-mails.',
                'rotulo' => 'Ver mais contatos',
                'icone' => 'contatos',
            ],
            default => null,
        };

        $userId = (int) ($resultado->lote?->user_id ?? 0);
        if ($convite !== null
            && app(\App\Services\Consultas\FonteRegistry::class)->get($convite['fonte'])?->pronta()) {
            $convite['url'] = '/app/consultas?'.http_build_query(['fonte' => $convite['fonte'], 'documento' => $cruzamento['documento']]);
            $bloco['convite'] = $convite;
        }

        return $bloco;
    }

    private function blocoInvestigativaCpf(array $d, int|string|null $resultadoId = null, ?ConsultaResultado $resultado = null): array
    {
        $itens = [
            $this->item('Situação da busca', $d['status'] ?? null),
            $this->item('Nome', $d['nome'] ?? null),
            $this->item('Nascimento', $d['nascimento'] ?? null),
            // 🔴 `idade` NÃO é exibida, embora a origem mande e o acervo guarde: é número derivado
            // que APODRECE. O resultado é lido meses depois — no aniversário seguinte o card
            // afirmaria uma idade errada, ao lado da data de nascimento que a desmente. Quem quer
            // a idade tem a data logo acima, e ela nunca envelhece.
            $this->item('Sexo', $d['sexo'] ?? null),
            $this->item('Mãe', $d['mae'] ?? null),
            $this->item('Pai', $d['pai'] ?? null),
            $this->item('Estado civil', $d['estado_civil'] ?? null),
            $this->item('Profissão', $d['profissao'] ?? null),
            $this->item('Título eleitoral', $d['titulo_eleitoral'] ?? null),
            // Renda presumida saiu daqui em 2026-08-27 e não volta como item escondido: resultado
            // antigo pode ter a chave no jsonb, e não exibi-la é justamente o ponto.
        ];

        $listas = [];
        $listas[] = $this->lista('Endereços associados', array_map(
            fn ($endereco) => (string) $endereco,
            (array) ($d['enderecos'] ?? []),
        ));
        $telefones = (array) ($d['telefones'] ?? []);
        $listaTelefones = $this->lista('Telefones associados', $this->telefonesInvestigativos($telefones));
        $documento = $resultado?->participante?->documento ?: $resultado?->cliente?->documento ?: $resultado?->alvo_documento;
        $numeros = array_values(array_unique(array_filter(array_map(
            fn ($telefone) => TelefoneBr::canonico((string) ($telefone['numero'] ?? '')),
            $telefones,
        ), fn (string $numero) => $numero !== '')));
        $listaTelefones['acoes'] = array_map(function (string $numero) use ($documento): array {
            $url = TelefoneBr::linkTitularidade($numero, $documento);

            return $url ? [[
                'estado' => 'cotar',
                'url' => $url,
                'titulo' => 'Consultar titularidade de '.TelefoneBr::formatar($numero),
                'rotulo' => 'Buscar titularidade',
                'preco_label' => null,
            ]] : [];
        }, $numeros);
        $listas[] = $listaTelefones;
        $listas[] = $this->lista('E-mails associados', array_map(
            fn ($email) => (string) $email,
            (array) ($d['emails'] ?? []),
        ));
        $listas[] = $this->lista('Possíveis parentes', array_map(function ($parente): string {
            $cpf = Cpf::digitos((string) ($parente['cpf'] ?? ''));

            return $this->camposEmLinha([
                'Nome' => $parente['nome'] ?? null,
                'Parentesco' => $this->parentesco($parente['parentesco'] ?? null),
                'CPF' => Cpf::valido($cpf) ? Cpf::formatar($cpf) : null,
                // Parentesco é indício de base agregada; o cadastro é fato do usuário. Os dois na
                // mesma linha porque a pergunta que o leitor faz é uma só: "eu já conheço essa
                // pessoa?".
                'No seu cadastro' => $this->seloCadastro($parente['cpf'] ?? null, $parente['nome'] ?? null),
            ]);
        }, (array) ($d['parentes'] ?? [])));

        $bloco = $this->bloco(
            'investigativa_cpf',
            $this->nomeFonte('investigativa_cpf'),
            null,
            $itens,
            $listas,
            $d['mensagem'] ?? null,
            $this->comprovanteUrl($resultadoId, 'investigativa_cpf', $d),
            'Fonte privada de descoberta, sujeita a desatualização. Os dados não têm fé pública e devem ser conferidos antes de uso probatório.',
        );

        $bloco['acoes_cadastro'] = $this->acoesCadastroDeCandidatos(array_map(fn ($parente) => [
            'documento' => $parente['cpf'] ?? null,
            'nome' => $parente['nome'] ?? null,
            'detalhe' => ['Parentesco' => $this->parentesco($parente['parentesco'] ?? null)],
        ], (array) ($d['parentes'] ?? [])), $resultadoId);

        return $bloco;
    }

    /**
     * Confirmação de proprietário pela placa.
     *
     * 🔴 **O proprietário vai por extenso, nome e documento, e isso é o produto — não um vazamento
     * colateral.** É a mesma posição que o card de `/cpf3` já pratica com os parentes: quem pagou
     * esta consulta pagou exatamente para saber de quem o carro é hoje, e em fraude à execução
     * (art. 792 CPC) o adquirente é PARTE. Mascarar o CPF ao lado do nome completo não protegeria
     * ninguém — protegeria a aparência. O controle real está antes: a fonte é sensível
     * (`advocacia.fontes_sensiveis`) e exige finalidade declarada e registrada.
     *
     * ⚠️ A emissão do CRV leva tooltip obrigatório. Sem ele a data lida sozinha vira "data da
     * venda" na cabeça de quem lê, e ela não é isso — é o teto da posse do dono atual.
     */
    /**
     * Família AppConsultaAi (21/11/2026): as 13 veiculares por placa. Estão FORA de venda e
     * ganharam card em 06/12/2026 (decisão do Felipe) para nenhuma fonte registrada rodar sem
     * aparecer no detalhe, o defeito do lote 275.
     *
     * Cada fonte devolve um resumo próprio, então o card é genérico e não descarta nada: escalar vira
     * item, mapa vira itens com o rótulo do pai e lista vira lista em campos. Sem badge e com sigla
     * neutra (`SIGLAS_DADOS`): o selo certo fica para quando a fonte entrar em venda.
     */
    private function blocoAppConsultaAi(string $chave, array $d, int|string|null $resultadoId = null): array
    {
        $itens = [$this->item('Situação da busca', match ($d['status'] ?? null) {
            'Positiva' => 'Com registro',
            'Negativa' => 'Nada consta',
            'INDETERMINADO' => 'Resultado indeterminado',
            'INDISPONIVEL' => 'Indisponível',
            default => $d['status'] ?? null,
        })];
        $listas = [];
        $this->achatarAppConsultaAi($d, '', $itens, $listas);

        return $this->bloco(
            $chave,
            $this->nomeFonte($chave),
            null,
            $itens,
            $listas,
            $d['mensagem'] ?? null,
            $this->comprovanteUrl($resultadoId, $chave, $d),
            'Consulta em base privada, sem fé pública e sem documento anexável.',
        );
    }

    /** Campos do envelope da fonte que já têm lugar próprio no card (ou nenhum). */
    private const APPCONSULTAAI_FORA_DO_CARD = ['status', 'mensagem', 'nada_consta', 'comprovante', 'comprovante_url', 'comprovante_sintetico', 'comprovante_excluido_em', 'site_receipt', 'site_receipts'];

    /**
     * @param  list<array<string,mixed>>  $itens
     * @param  list<array<string,mixed>>  $listas
     */
    private function achatarAppConsultaAi(array $d, string $prefixo, array &$itens, array &$listas): void
    {
        foreach ($d as $campo => $valor) {
            $campo = (string) $campo;
            if ($valor === null || $valor === [] || str_starts_with($campo, '_')
                || ($prefixo === '' && in_array($campo, self::APPCONSULTAAI_FORA_DO_CARD, true))) {
                continue;
            }
            $rotulo = ($prefixo === '' ? '' : $prefixo.': ').$this->rotuloDeCampo($campo);
            if (! is_array($valor)) {
                $itens[] = $this->item($rotulo, $valor);
            } elseif (! array_is_list($valor)) {
                $this->achatarAppConsultaAi($valor, $rotulo, $itens, $listas);
            } else {
                $listas[] = $this->lista($rotulo, array_map(
                    fn ($linha) => is_array($linha) ? $this->camposEmLinha($this->camposPlanos($linha)) : (string) $this->texto($linha),
                    $valor,
                ));
            }
        }
    }

    /**
     * Uma linha de registro em `rótulo => escalar`, descendo nos mapas aninhados (o rótulo do pai vai
     * na frente) e juntando listas por vírgula: `camposEmLinha()` descarta o que não é escalar.
     *
     * @return array<string, mixed>
     */
    private function camposPlanos(array $linha, string $prefixo = ''): array
    {
        $campos = [];
        foreach ($linha as $campo => $valor) {
            $rotulo = ($prefixo === '' ? '' : $prefixo.' ').$this->rotuloDeCampo((string) $campo);
            if (! is_array($valor)) {
                $campos[$rotulo] = $valor;
            } elseif (! array_is_list($valor)) {
                $campos += $this->camposPlanos($valor, $rotulo);
            } else {
                $campos[$rotulo] = implode(', ', array_filter(array_map(
                    fn ($v) => is_array($v) ? implode(' ', array_filter(array_map(fn ($x) => is_scalar($x) ? (string) $x : null, $v))) : $this->texto($v),
                    $valor,
                )));
            }
        }

        return $campos;
    }

    /** `ano_modelo` → "Ano modelo"; siglas conhecidas em caixa alta. */
    private function rotuloDeCampo(string $campo): string
    {
        $texto = ucfirst(str_replace('_', ' ', $campo));

        return (string) preg_replace_callback(
            '/\b(uf|cpf|cnpj|fipe|renavam|renajud|renainf|crv|ipva|cep)\b/i',
            fn ($m) => strtoupper($m[1]),
            $texto,
        );
    }

    private function blocoConfirmacaoVeicular(array $d, int|string|null $resultadoId = null): array
    {
        // Resultado já gravado guarda o enum cru do bot (`EM_CIRCULACAO`). A tradução é de leitura:
        // o `resultado_dados` é o que a origem respondeu e não se reescreve.
        $d = Veiculo::detalhesLegiveis($d);

        $itens = [
            $this->item('Situação da busca', $d['status'] ?? null),
            $this->item('Placa', $d['placa'] ?? null),
            $this->item('Proprietário atual', $d['proprietario_nome'] ?? null),
            $this->item('CPF/CNPJ do proprietário', $this->documento($d['proprietario_documento'] ?? null)),
            // Só aparece quando DIVERGE do proprietário — a fonte já resolve isso e manda `null`
            // caso contrário. Divergência é alienação fiduciária, leasing ou consórcio: é o caso em
            // que o carro está com o alvo e não é dele, e a penhora não presta.
            $this->item('Possuidor', $d['possuidor_nome'] ?? null),
            $this->item('CPF/CNPJ do possuidor', $this->documento($d['possuidor_documento'] ?? null)),
            $this->item(
                'Emissão do último CRV',
                $d['emissao_ultimo_crv'] ?? null,
                'O Certificado de Registro do Veículo é reemitido a cada transferência, mas também '
                    .'em segunda via, mudança de característica e mudança de município. A data diz '
                    .'que o proprietário atual detém o veículo desde, no máximo, esse dia. É indício '
                    .'de transferência, não prova: a prova é o prontuário do Detran.',
            ),
            $this->item('Situação do veículo', $d['situacao'] ?? null),
            $this->item('Marca e modelo', $d['marca_modelo'] ?? null),
            $this->item('Ano de fabricação', $d['ano_fabricacao'] ?? null),
            $this->item('Ano do modelo', $d['ano_modelo'] ?? null),
            $this->item('Cor', $d['cor'] ?? null),
            $this->item('Município', $this->municipioUf($d['municipio'] ?? null, $d['uf'] ?? null)),
            $this->item('Chassi', $d['chassi'] ?? null),
            $this->item('RENAVAM', $d['renavam'] ?? null),
            $this->item('Tipo de veículo', $d['tipo_veiculo'] ?? null),
            $this->item('Espécie', $d['especie'] ?? null),
            $this->item('Combustível', $d['combustivel'] ?? null),
            $this->item('Origem do veículo', $d['origem'] ?? null),
            $this->item('Base atualizada em', $d['atualizado_em'] ?? null),
        ];

        // Restrição é o que decide se o bem presta: alienação fiduciária significa que o dono é o
        // banco, e bloqueio judicial significa que outro credor chegou antes. Vai como LISTA porque
        // são várias e nenhuma resume as outras.
        $listas = [$this->lista('Restrições no registro', array_map(
            fn ($restricao) => (string) $restricao,
            (array) ($d['restricoes'] ?? []),
        ))];

        $bloco = $this->bloco(
            'confirmacao_veicular',
            $this->nomeFonte('confirmacao_veicular'),
            null,
            $itens,
            $listas,
            $d['mensagem'] ?? null,
            $this->comprovanteUrl($resultadoId, 'confirmacao_veicular', $d),
            'Consulta por placa em base privada, sem fé pública e sem documento anexável. '
                .'Confirma quem consta como proprietário hoje; a prova de titularidade é o '
                .'prontuário do Detran.',
        );

        // Proprietário e, quando diverge, possuidor. O alvo cai fora sozinho: é o caso comum de a
        // placa só confirmar que o carro ainda é dele.
        $bloco['acoes_cadastro'] = $this->acoesCadastroDeCandidatos([
            [
                'documento' => $d['proprietario_documento'] ?? null,
                'nome' => $d['proprietario_nome'] ?? null,
                'detalhe' => ['Proprietário da placa' => $d['placa'] ?? null],
            ],
            [
                'documento' => $d['possuidor_documento'] ?? null,
                'nome' => $d['possuidor_nome'] ?? null,
                'detalhe' => ['Possuidor da placa' => $d['placa'] ?? null],
            ],
        ], $resultadoId, umClique: true, mostraGuardados: true);

        return $bloco;
    }

    /** CPF ou CNPJ formatado, conforme o tamanho. Documento que não é nenhum dos dois some. */
    private function documento(mixed $bruto): ?string
    {
        $digitos = Documento::normalizar((string) ($bruto ?? '')) ?? '';

        return match (strlen($digitos)) {
            11 => Cpf::valido($digitos) ? Cpf::formatar($digitos) : $digitos,
            14 => Cnpj::valido($digitos) ? Cnpj::formatar($digitos) : $digitos,
            default => null,
        };
    }

    /** `DOURADOS/MS`, ou só o que existir. */
    private function municipioUf(mixed $municipio, mixed $uf): ?string
    {
        $partes = array_filter([$this->texto($municipio), $this->texto($uf)]);

        return $partes === [] ? null : implode('/', $partes);
    }

    /**
     * Grau de parentesco em português de gente.
     *
     * Delega à peça canônica: o MESMO grau é impresso no card do canvas, na aresta, no drawer do nó
     * e aqui, e quando o mapa vivia privado nesta classe só o relatório saía bonito — o canvas
     * mostrava o `MAE` cru da origem ao lado do `Mãe` que a filiação escrevia à mão.
     */
    private function parentesco(?string $bruto): ?string
    {
        return Parentesco::rotulo($bruto);
    }

    /**
     * Telefones da ficha investigativa, sem repetir o mesmo aparelho.
     *
     * 🔴 A origem guarda o celular nas DUAS formas — antes e depois do nono dígito — e a lista
     * saía com `(67) 98162-5058 · CLARO` e `(67) 8162-5058 · VIVO`: um número só, duas linhas e
     * duas operadoras conflitantes. `TelefoneBr::canonico` é a chave da dedupe, e a primeira
     * ocorrência vence (a forma de hoje vem antes na resposta).
     *
     * `proprietario` sai do rótulo por ser o tipo PADRÃO: repetido em toda linha, vira ruído que
     * empurra a operadora para fora do olho. Comercial e referencial ficam, porque aí o tipo
     * informa de quem é o telefone.
     *
     * @param  list<array<string, mixed>>  $telefones
     * @return list<string>
     */
    private function telefonesInvestigativos(array $telefones): array
    {
        $linhas = [];

        foreach ($telefones as $telefone) {
            $canonico = TelefoneBr::canonico((string) ($telefone['numero'] ?? ''));

            if ($canonico === '' || isset($linhas[$canonico])) {
                continue;
            }

            $tipo = (string) ($telefone['tipo'] ?? '');

            $linhas[$canonico] = $this->camposEmLinha([
                'Telefone' => TelefoneBr::formatar($canonico),
                'Vínculo' => $tipo === 'proprietario' ? null : ucfirst($tipo),
                'Operadora' => $telefone['operadora'] ?? null,
            ]);
        }

        return array_values($linhas);
    }

    private function blocoQuitacaoEleitoral(array $d, int|string|null $resultadoId = null): array
    {
        $domicilio = is_array($d['domicilio_eleitoral'] ?? null) ? $d['domicilio_eleitoral'] : [];
        $domicilioTexto = $this->juntar(array_values(array_filter([
            $domicilio['municipio'] ?? null,
            $domicilio['uf'] ?? null,
            isset($domicilio['zona']) ? 'Zona '.$domicilio['zona'] : null,
            isset($domicilio['secao']) ? 'Seção '.$domicilio['secao'] : null,
        ])));

        return $this->bloco(
            'quitacao_eleitoral',
            'Quitação Eleitoral (TSE)',
            CertidaoBadge::classificar($d, true),
            [
                $this->item('Situação informada', $d['status'] ?? null),
                $this->item('Nome', $d['nome'] ?? null),
                $this->item('Nascimento', $d['data_nascimento'] ?? null),
                $this->item('Título eleitoral', $d['titulo_eleitoral'] ?? null),
                $this->item('Biometria coletada', $this->simNao($d['biometria_coletada'] ?? null)),
                $this->item('Certidão nº', $d['certidao_codigo'] ?? null),
                $this->item('Emissão', $d['emissao_data'] ?? null),
                $this->item('Domicílio eleitoral', $domicilioTexto),
            ],
            [],
            $d['mensagem'] ?? null,
            $this->comprovanteUrl($resultadoId, 'quitacao_eleitoral', $d),
        );
    }

    private function blocoMandadoPrisao(array $d): array
    {
        $registros = is_array($d['registros'] ?? null) ? $d['registros'] : [];
        $linhas = array_map(function (array $registro): string {
            $linha = $this->camposEmLinha([
                'Mandado' => trim((string) ($registro['mandado'] ?? '')),
                'Processo' => trim((string) ($registro['processo'] ?? '')),
                'Situação' => $registro['situacao'] ?? null,
                'Órgão' => $registro['tribunal'] ?? $registro['orgao_judicial'] ?? null,
                'Espécie de prisão' => $registro['especie_prisao'] ?? null,
                'Validade' => $registro['normalizado_validade_data'] ?? $registro['validade_data'] ?? null,
            ]);

            return $linha !== '' ? $linha : 'Mandado';
        }, $registros);

        return $this->bloco(
            'mandado_prisao',
            'Mandados de Prisão vigentes (CNJ/BNMP)',
            CertidaoBadge::classificar($d, true),
            [
                $this->item('Situação informada', $d['status'] ?? null),
                $this->item('Mandados vigentes', $d['total_registros'] ?? count($registros)),
            ],
            [$this->lista('Mandados encontrados', $linhas)],
            $d['mensagem'] ?? null,
        );
    }

    /**
     * Card comum das fontes públicas de expansão. Preserva totais/paginação e transforma os
     * subconjuntos normalizados de registros em linhas legíveis, sem expor o payload bruto.
     */
    private function blocoConsultaPublica(
        string $chave,
        array $d,
        int|string|null $resultadoId = null,
    ): array {
        // 🔴 A chave da lista varia por fonte, e ler só duas fazia a relação PAGA sumir do card:
        // `vinculos_societarios` devolve `relacionamentos`, `sigef_parcelas` devolve `parcelas`.
        // Sem estas, "Registros encontrados" renderizava vazio num bloco que o cliente comprou.
        $registros = [];
        // `participacoes`: dump de sócios da RFB. Mesma armadilha do comentário acima — a fonte
        // roda, cobra e o bloco sairia sem uma linha sequer.
        foreach (['registros', 'processos', 'relacionamentos', 'parcelas', 'participacoes'] as $chaveLista) {
            if (is_array($d[$chaveLista] ?? null) && $d[$chaveLista] !== []) {
                $registros = $d[$chaveLista];
                break;
            }
        }
        $rotulos = [
            // Colunas de `vinculos_societarios` e do SIGEF. Chave sem rótulo é DESCARTADA pelo
            // presenter — campo pago que não aparece ([[project-portal-transparencia-sancoes]]).
            'nome' => 'Nome',
            'documento' => 'Documento',
            'cargo' => 'Cargo',
            'nivel' => 'Nível',
            'codigo_parcela' => 'Parcela',
            // Colunas do dump de sócios da RFB. Chave sem rótulo é DESCARTADA pelo presenter.
            'razao_social' => 'Empresa',
            'qualificacao' => 'Qualificação',
            'entrada_sociedade' => 'Entrada',
            // Chave real gravada pelo dump da RFB (`ParticipacaoSocietaria::linhasAtivas`) e pelo
            // SIGEF. Sem rótulo aqui a data de entrada na sociedade era DESCARTADA da linha, e o
            // card mostrava a empresa sem dizer desde quando o alvo é sócio.
            'data_entrada' => 'Entrada',
            'saida_detectada_em' => 'Saída detectada',
            'matricula' => 'Matrícula',
            'cns' => 'CNS',
            'area_ha' => 'Área (ha)',
            'detentor' => 'Detentor',
            'numero' => 'Nº',
            'numero_processo' => 'Processo',
            'numero_mp' => 'Nº MP',
            'numero_documento' => 'Documento',
            'processo' => 'Processo',
            'acordao' => 'Acórdão',
            'marca' => 'Marca',
            'registro' => 'Registro',
            'tipo' => 'Tipo',
            'type' => 'Tipo',
            'data' => 'Data',
            'data_registro' => 'Registro',
            'data_distribuicao' => 'Distribuição',
            'data_informacoes' => 'Informações',
            'ano_acao' => 'Ano da ação',
            'decisao_data' => 'Decisão',
            'inclusao_data' => 'Inclusão',
            'lista_data' => 'Lista',
            'prioridade' => 'Prioridade',
            'situacao' => 'Situação',
            // Colunas do licenciamento da CETESB. Chave sem rótulo é DESCARTADA pelo presenter.
            // `unidade` é do resultado anterior a 24/11/2026 (ASP legado); o e-CETESB grava
            // `solicitacao`/`validade`/`agencia`/`detalhe`.
            'unidade' => 'Unidade',
            'solicitacao' => 'Solicitação',
            'validade' => 'Validade',
            'agencia' => 'Agência',
            'detalhe' => 'Detalhamento',
            // Colunas das áreas contaminadas da CETESB (as demais — área, município, endereço,
            // bairro, atividade — já existem acima). `coordenadas` não é enfeite: num casamento
            // por NOME, é o que permite conferir no mapa se a área é mesmo a do alvo.
            'cep' => 'CEP',
            'classificacao' => 'Classificação',
            'classificacao_em' => 'Classificada em',
            'grupo_contaminante' => 'Contaminante',
            'meios_impactados' => 'Meios impactados',
            'coordenadas' => 'Coordenadas',
            'atualizado_em' => 'Atualizado em',
            'endereco' => 'Endereço',
            'atividade' => 'Atividade',
            'cadastro_cetesb' => 'Cadastro CETESB',
            // Colunas do SIAM/MG. `papel` é o que separa o documento que RESPONDE pelo
            // empreendimento (empreendedor) daquele que É o empreendimento — a origem responde as
            // duas perguntas com conjuntos diferentes, e sem esta coluna as linhas se confundem.
            // Colunas do melhoramento viário do GeoSampa. `norma` é o que identifica a lei
            // (tipo + número + ano juntos — o número sozinho se repete entre tipos e anos), e sem
            // rótulo a coluna paga seria descartada em silêncio.
            // Colunas do tombamento do GeoSampa. `tipo` já existe acima. Chave sem rótulo é
            // DESCARTADA pelo presenter — e aqui a coluna descartada seria justamente a resolução
            // que prova qual órgão protege o imóvel.
            'bem' => 'Bem',
            'nivel' => 'Nível de tombamento',
            'zepec' => 'ZEPEC',
            'resolucao_conpresp' => 'Resolução CONPRESP (municipal)',
            'resolucao_condephaat' => 'Resolução CONDEPHAAT (estadual)',
            'resolucao_iphan' => 'Resolução IPHAN (federal)',
            // Colunas do passivo ambiental do GeoSampa (endereço, classificação, situação e
            // atividade já existem acima). Chave sem rótulo é DESCARTADA pelo presenter.
            'contaminante' => 'Contaminante',
            'uso_anterior' => 'Uso anterior',
            'processo' => 'Processo',
            'cadastro_cetesb' => 'Consta na CETESB',
            // Colunas do geotécnico do GeoSampa (área, situação e processo já existem acima).
            'unidade' => 'Unidade geotécnica',
            'rocha' => 'Litologia',
            'relevo' => 'Relevo',
            'aptidao' => 'Aptidão à urbanização',
            'grau' => 'Grau de risco',
            'vistoria_em' => 'Vistoria',
            // Colunas da desapropriação do GeoSampa.
            'planta' => 'Planta',
            'decreto' => 'Dispositivo legal',
            'publicado_em' => 'Publicação',
            'em_vigor_desde' => 'Em vigor desde',
            'acervo' => 'Acervo',
            // Colunas do Metrô/CPTM do GeoSampa.
            'linha' => 'Linha',
            'operadora' => 'Operadora',
            'observacao' => 'Observação da origem',
            'precisao' => 'Precisão da verificação',
            'norma' => 'Norma',
            'classe' => 'Classe',
            'folha' => 'Folha',
            'complemento' => 'Complemento',
            'papel' => 'Papel',
            // Colunas de `obito_parentescos` e `obito`. Chave sem rótulo é DESCARTADA pelo
            // presenter: sem estas, a linha do parente sairia só com nome e CPF — sem o GRAU, que
            // é o que ordena a sucessão (art. 1.829 CC), e sem a data do óbito do pré-morto.
            'grau_parentesco' => 'Grau',
            'data_nascimento' => 'Nascimento',
            'data_obito' => 'Óbito',
            'ano_obito' => 'Ano do óbito',
            'situacao_origem' => 'Situação na origem',
            'empreendedor' => 'Empreendedor',
            'empreendimento' => 'Empreendimento',
            'processos_vinculados' => 'Processos vinculados',
            'sd' => 'SD',
            'objeto' => 'Objeto',
            'desde' => 'Desde',
            'status_debito' => 'Débito',
            'valor_multa' => 'Multa',
            'valor_atualizado' => 'Valor atualizado',
            'encargos' => 'Encargos',
            'estado' => 'UF',
            'uf' => 'UF',
            'municipio' => 'Município',
            'classe' => 'Classe',
            'classe_processual' => 'Classe processual',
            // Relação processual (TJSP 1º/2º grau, TRF2/TRF5): sem estes rótulos a linha do
            // processo saía só com o número, escondendo assunto, polos e vara.
            'assunto' => 'Assunto',
            'foro' => 'Foro',
            'vara' => 'Vara',
            'juiz' => 'Juiz',
            'relator' => 'Relator',
            'orgao_julgador' => 'Órgão julgador',
            'secao' => 'Seção',
            'distribuicao' => 'Distribuição',
            'valor_acao' => 'Valor da ação',
            'autor' => 'Autor',
            'reu' => 'Réu',
            'reqte' => 'Requerente',
            'reqdo' => 'Requerido',
            'exectdo' => 'Executado',
            'indiciado' => 'Indiciado',
            'fiadterc' => 'Fiador/terceiro',
            'ultimo_evento' => 'Último evento',
            'ultimo_movimento' => 'Último movimento',
            'datahora_movimento' => 'Data do movimento',
            'cnae' => 'CNAE',
            'cnpj' => 'CNPJ',
            'cpf' => 'CPF',
            'nome' => 'Nome',
            'name' => 'Nome',
            'contribuinte' => 'Contribuinte',
            'interessado' => 'Interessado',
            'interessados' => 'Interessados',
            'acusados' => 'Acusados',
            'estabelecimento' => 'Estabelecimento',
            'trabalhadores_envolvidos' => 'Trabalhadores',
            'notificacao' => 'Notificação',
            'exercicio' => 'Exercício',
            'tipo_debito' => 'Tipo de débito',
            'data_infracao' => 'Infração',
            'nr_divida' => 'Dívida',
            'orgao_responsavel' => 'Órgão responsável',
            'pendencias' => 'Pendências',
            'local_para_regularizacao' => 'Regularização',
            'unidade_administrativa' => 'Unidade',
            'area' => 'Área',
            'assuntos' => 'Assuntos',
            'origem' => 'Origem',
            'cda' => 'CDA',
            'inscricao_estadual' => 'IE',
            'tipo_ie' => 'Tipo IE',
            'situacao_cnpj' => 'Situação do CNPJ',
            'dfe_habilitados' => 'DF-e habilitados',
            'observacao' => 'Observação',
            'tributo' => 'Tributo',
            'andamentos' => 'Andamentos',
            'recursos' => 'Recursos',
            'documento_origem' => 'Documento de origem',
            'eprocesso' => 'e-Processo',
            'movimento_data' => 'Último movimento',
            'movimentos' => 'Movimentos',
            'orgao' => 'Órgão',
            'orgao_origem' => 'Órgão de origem',
            'posicionamentos' => 'Posicionamentos',
            'procedencia' => 'Procedência',
            'protocolo_data' => 'Protocolo',
            'protocolos' => 'Protocolos',
            'objeto' => 'Objeto',
            'ementa' => 'Ementa',
            'partes' => 'Partes',
            // Colunas que TODA a família processual (eSAJ, PJe, PJe-API, DataJud) grava na linha
            // e o presenter descartava por não ter rótulo: sem elas o card mostrava o processo
            // sem dizer o que aconteceu nele por último — dado pago sumindo em silêncio.
            'ultima_movimentacao' => 'Última movimentação',
            'total_movimentacoes' => 'Movimentações',
            // Os vínculos entre processos que a família e-SAJ grava na linha. Mesma armadilha das
            // duas colunas acima: sem rótulo aqui o card mostrava o processo sem dizer que ele tem
            // apenso — e apenso é onde a coisa costuma acontecer (cumprimento de sentença, IDPJ,
            // embargos). São três relações distintas: ver `EsajProcessosFonteBase::chavesExtras()`.
            'apensos' => 'Apensos',
            'apensado' => 'Apensado a',
            'processo_principal' => 'Processo principal',
            // 🔴 A parte CONSULTADA e o ingresso no tribunal, da conferência #2 (TJSP 2º grau,
            // 2026-09-11). Mesma armadilha das linhas acima, e a terceira vez que ela morde: chave
            // sem rótulo aqui é descartada em SILÊNCIO, e o card voltaria a mostrar 489 processos
            // sem dizer em nenhum se o alvo processa ou é processado.
            'parte_consultada' => 'Parte consultada',
            'recebido_em' => 'Recebido em',
            // TJGO: a busca é única para os dois graus e a instância vem da ficha, por processo
            // (`TjgoProjudiProcessosFonte::instancia()`). Não é `grau`, que aqui é "Grau de risco".
            'instancia' => 'Instância',
            'address' => 'Endereço',
            'program' => 'Programa',
            'list' => 'Lista',
            'score' => 'Score',
            'search_score' => 'Score',
            'first_name' => 'Primeiro nome',
            'second_name' => 'Segundo nome',
            'third_name' => 'Terceiro nome',
            'fourth_name' => 'Quarto nome',
            'reference_number' => 'Referência',
            'listed_on' => 'Listagem',
            'nationality' => 'Nacionalidade',
            'aliases' => 'Aliases',
            'designation' => 'Designação',
            'descricao' => 'Descrição',
            // Sanções do Portal da Transparência (CEPIM, leniência, CEAF): o `data[0]` é o próprio
            // registro e estes campos dizem quem sancionou e por quê. Sem rótulo aqui a linha sai
            // só com a etiqueta do tipo — ver Concerns\SancaoPortalTransparencia.
            'orgao_sancionador' => 'Órgão sancionador',
            'motivo' => 'Motivo',
            'convenio' => 'Convênio',
            'orgao_superior' => 'Órgão superior',
            'convenio_objeto' => 'Objeto do convênio',
            'empresas' => 'Empresas no acordo',
            // CEIS/CNEP: a relação é uma linha por SANÇÃO (ver Concerns\RelacaoSancaoCgu). O nome
            // informado pelo órgão sancionador nem sempre é a razão social atual, e a fundamentação
            // legal é o que separa um impedimento da Lei 14.133 de uma inidoneidade — sem rótulo
            // aqui os dois campos pagos sumiriam da linha.
            'nome_informado' => 'Nome informado',
            'fundamentacao_legal' => 'Fundamentação legal',
            // Improbidade (CNJ): o item de `registros_lista` traz o documento do condenado e a
            // condenação em si. Sem rótulo aqui a linha sairia só com nome e processo.
            'cpf_cnpj' => 'CPF/CNPJ',
            'condenacao' => 'Condenação',
            // CENPROT-SP: uma linha por cartório de protesto (o mapa por UF é achatado na fonte).
            'comarca' => 'Comarca',
            'cidade' => 'Cidade',
            'bairro' => 'Bairro',
            'endereco' => 'Endereço',
            'telefone' => 'Telefone',
            'codigo' => 'Código',
            'quantidade' => 'Títulos',
            'valor' => 'Valor',
            'titulos' => 'Títulos protestados',
            // IEPTB nacional (Direct Data): a linha é o TÍTULO, e data + valor são o que mede o
            // passivo e data a inadimplência. `codigo_ibge` fica DE FORA a propósito — a fonte o
            // grava no jsonb para casar município sem depender de grafia, mas na linha do card ele
            // seria um número mudo. Chave sem rótulo é descartada pelo presenter, que é o efeito
            // desejado aqui (e o defeito quando a chave importa).
            'data_protesto' => 'Protesto em',
            'valor_protestado' => 'Valor protestado',
            // Protestos pela Sollos (2026-10-07): o título carrega o NOME do cartório, que a base
            // anterior não trazia.
            'cartorio' => 'Cartório',
            // CADIN Nacional (Sollos, 2026-10-07): uma linha por inscrição. `estado_inscricao` e não
            // `estado` porque `estado` já é rótulo de UF aqui.
            'inscricao' => 'Inscrição',
            'estado_inscricao' => 'Estado da inscrição',
            'em_juizo' => 'Em juízo',
            'data_informacao' => 'Informado em',
            // Bureau de crédito (Sollos, 2026-10-07): a linha é a NEGATIVAÇÃO — quem informou, quando
            // venceu, quando entrou na base e em qual praça do SCPC. Quod: endereço/telefone e a data
            // em que a base viu cada um. `praca`, e não `cidade`, porque o valor é "SCPC SAO PAULO".
            'informante' => 'Informante',
            'data_debito' => 'Débito em',
            'natureza' => 'Natureza',
            'data_disponibilizacao' => 'Incluído em',
            'praca' => 'Base',
            'contato' => 'Contato',
            'visto_em' => 'Visto pela base em',
            // Cobranças no Quod: uma linha por relação (negativações, ações, falências, cheques).
            'relacao' => 'Relação',
            'ocorrencias' => 'Ocorrências',
            // Histórico Veicular (Direct Data): a linha é o VEÍCULO. Sem estes rótulos o presenter
            // descartava os quatro campos e imprimia "Registro retornado pela fonte." três vezes —
            // o cliente pagou, a origem devolveu placa e chassi, e a tela não mostrou nenhum dos
            // dois (lote 401). Chave sem rótulo é descartada em silêncio: é o efeito desejado para
            // `codigo_ibge` e o defeito aqui.
            'placa' => 'Placa',
            'chassi' => 'Chassi',
            'marca_modelo' => 'Marca e modelo',
            // `ano` é o ano do VEÍCULO — medido no lote 401 (2020/2016/2019 em três carros do mesmo
            // CPF). `ano_competencia` é o nome que a fonte gravou ANTES dessa medição: fica no mapa
            // para o resultado 1291, já pago, não perder a coluna.
            'ano' => 'Ano',
            'ano_competencia' => 'Ano',
            'municipio' => 'Município',
            'uf' => 'UF',
            // TCE-SP apenados: impedimento de licitação (tipo 1) e de repasse (tipo 2).
            'nome_beneficiario' => 'Beneficiário',
            'cnpj_cpf' => 'CNPJ/CPF',
            'orgao_apenador' => 'Órgão apenador',
            'data_publicacao_sentenca' => 'Publicação da sentença',
            'data_transito_julgado' => 'Trânsito em julgado',
            'tipo_apenacao' => 'Tipo de apenação',
            'data_inicio' => 'Início',
            'data_termino' => 'Término',
            'endereco_pais' => 'País/endereço',
            'entrada_cadastro' => 'Entrada',
            'saida_cadastro' => 'Saída',
            // TCU, contas irregulares para fins eleitorais: até quando o julgamento produz efeito
            // eleitoral (`dataFinalFinsEleitorais` da lista pública).
            'efeito_eleitoral_ate' => 'Efeito eleitoral até',
            // Representações fiscais para fins penais (RFFP da Receita).
            'unidade_receita' => 'Unidade da Receita',
            'encaminhamento' => 'Encaminhamento',
            'data_encaminhamento' => 'Encaminhada em',
            'responsaveis' => 'Responsáveis',
            'tipificacao' => 'Tipificação',
            'ilicito' => 'Ilícito',
        ];

        $rotulos = match ($chave) {
            'garantia_safra' => GarantiaSafraFonte::COLUNAS,
            'ue_sancoes', 'uk_sancoes' => FonteSancaoNominal::COLUNAS_BASE_PROPRIA,
            'pep_cgu' => PepCguFonte::COLUNAS,
            default => $rotulos,
        };

        $linhas = array_map(function ($registro) use ($rotulos, $chave): string {
            $partes = [];
            foreach ($rotulos as $campo => $rotulo) {
                $bruto = ((array) $registro)[$campo] ?? null;
                $valor = $chave === 'garantia_safra' && $campo === 'valor'
                    ? $this->valorMonetario($bruto)
                    : $this->textoRegistro($bruto);

                // Sem data a pessoa fica na lista; o card diz que o prazo é desconhecido, não omite.
                if ($chave === 'pep_cgu' && $campo === 'fim_carencia') {
                    $valor ??= 'não informado pela CGU';
                }

                // O grau também é normalizado na LEITURA, e não só quando a fonte grava: resultado
                // já pago antes de 2026-08-29 tem `Irmão(A)` no jsonb, e regravar consulta paga
                // para corrigir grafia não é opção.
                if ($campo === 'grau_parentesco' && $valor !== null) {
                    $valor = Parentesco::rotulo($valor);
                }

                // Origem que GRITA (CGU, TCE-SP, cadastros legados de largura fixa) devolve nome de
                // empresa e de órgão em caixa alta e sem acento. `TextoOficial` só age em texto sem
                // nenhuma minúscula, então campo que já vem bem escrito passa intacto e a regra é
                // idempotente — por isso é seguro num mapa compartilhado por dezenas de fontes.
                // Normaliza na LEITURA, como o grau acima: o lote 557 já foi pago com o valor cru.
                // Na PEP o órgão é "CIDADE-UF", que a regra escreveria "Cidade-Uf": fica como a CGU publica.
                if ($valor !== null && $chave !== 'pep_cgu' && in_array($campo, self::CAMPOS_NOME_PROPRIO, true)) {
                    $tipo = match ($campo) {
                        'razao_social', 'empresas' => 'PJ',
                        'empregador' => data_get($registro, 'documento') ?: 'PJ',
                        'nome_informado', 'cadastro_receita', 'nome_beneficiario', 'detentor', 'titular' => data_get($registro, 'documento') ?? data_get($registro, 'cnpj') ?? data_get($registro, 'cpf'),
                        default => null,
                    };
                    $valor = TextoOficial::nomeEntidade($valor, is_string($tipo) ? $tipo : null) ?? $valor;
                }

                // Vocabulário FECHADO do CEPIM (21 valores medidos): a tabela devolve o que o campo
                // de 45 caracteres cortou (`FIS.` → física, `C/PROG TRAB` → com o programa de
                // trabalho). Motivo fora do mapa cai na regra genérica, nunca é inventado.
                if ($campo === 'motivo' && $valor !== null) {
                    $valor = MotivoCepim::rotulo($valor) ?? $valor;
                }

                // Transcrição de registro público federal: só colapsa espaço. A grafia NÃO é
                // tocada — as quebras (`RELEVAN-TES`, `PANCADADO CAMAIPI`) são do cadastro de
                // origem e não têm original recuperável; reescrevê-las seria editorializar.
                if ($valor !== null && in_array($campo, self::CAMPOS_TRANSCRICAO, true)) {
                    $valor = TextoOficial::transcricao($valor) ?? $valor;
                }

                // Data ISO na tela de um produto brasileiro. `DataBr::formatar` reconhece por FORMA
                // (nunca `Carbon::parse` solto, que faz data de qualquer número), devolve intacto o
                // que já está em d/m/Y e o que não é data — então roda sem lista de campos.
                // 🔴 Regressão do caminho nativo da CGU: a revenda gravava `08/10/2025` e o
                // `SancaoCguV1` normaliza para ISO ao persistir, que é o certo no banco e errado
                // na tela. Aqui é a leitura, então o lote 559 já pago sai corrigido.
                if ($valor !== null) {
                    $valor = DataBr::formatar($valor) ?? $valor;
                }

                if ($valor !== null) {
                    $partes[] = "{$rotulo}: {$valor}";
                }
            }

            return $partes !== [] ? implode(' · ', $partes) : 'Registro retornado pela fonte.';
        }, $registros);

        // 🔴 Fonte de PATRIMÔNIO/VÍNCULO não tem veredito de regularidade, e o `CertidaoBadge` lê
        // `status: "Positiva"` como dívida: achar as empresas do alvo — que é exatamente o que o
        // cliente pagou para descobrir — saía carimbado **"Irregular" em vermelho**. Mesmo motivo
        // do `bcb_valores_receber`: sem badge é melhor que badge invertido.
        $badge = in_array($chave, self::SEM_VEREDITO, true)
            ? null
            : CertidaoBadge::classificar($d, true);

        // 🔴 BCB é a exceção dentro do `SEM_VEREDITO`, e só no achado: valor parado no Banco Central
        // é o que o cliente precisa ver primeiro, e o card saía no teal de "fonte entregue" — lido
        // como verde — sobre o primeiro positivo da base (lote 628). O rótulo diz o fato, nunca
        // "Irregular", porque a origem não afirma dívida. A ausência continua sem badge: o BCB
        // não atesta regularidade de ninguém. A lista segue intacta para o e-mail e as demais
        // superfícies.
        if ($chave === 'bcb_valores_receber' && ($d['possui_valores_receber'] ?? null) === true) {
            $badge = ['label' => 'Valores a receber', 'hex' => CertidaoBadge::HEX_IRREGULAR];
        }

        // Só o TEXTO do badge. "Regular" em cima de um card que avisa "não é certidão" era
        // contradição na mesma caixa — e o badge é o que se lê primeiro.
        if ($badge !== null && $this->ehPesquisaProcessual($chave)) {
            $badge['label'] = $this->rotuloPesquisaProcessual($d, $badge) ?? $badge['label'];
        }
        $recorteSafra = $chave === 'garantia_safra' && ! empty($d['relacao_parcial'])
            ? " nos {$d['total_registros']} primeiros"
            : '';
        $itens = [
            // No BCB o `status` é o par Positiva/Negativa gravado para o motor, e "Positiva" solta
            // na tela se lê como certidão positiva. A linha "Possui valores a receber" já diz o fato.
            // Bureau de crédito (2026-10-07) pela mesma razão: no score "Positiva" é TER negativação, e no
            // Quod e na renda é só "achou". O fato vai na linha "Negativações" e nos dados do próprio card.
            $this->item('Situação informada', in_array($chave, ['bcb_valores_receber', 'garantia_safra', 'pep_cgu', ...self::CREDITO_BUREAU], true) ? null : ($d['status'] ?? null)),
            $this->item('Negativações', in_array($chave, ['credito_score_pf', 'credito_score_pj', 'serasa'], true) && isset($d['total_registros'])
                ? ((int) $d['total_registros'] > 0 ? (string) $d['total_registros'] : 'Nenhuma')
                : null),
            // Bureau de crédito: o score é estimativa da origem, e o rótulo diz isso.
            $this->item('Score de crédito (estimativa da origem)', $d['score'] ?? null),
            $this->item('Faixa do score', $d['score_faixa'] ?? null),
            $this->item('Motivo do score', $chave === 'serasa' ? ($d['score_motivo'] ?? null) : null),
            $this->item('Probabilidade de inadimplência', $chave === 'serasa' ? ($d['probabilidade'] ?? null) : null),
            $this->item('Protestos informados', $chave === 'serasa' ? ($d['protestos_informados'] ?? null) : null),
            $this->item('Cheques sem fundo', $chave === 'serasa' ? ($d['cheques_sem_fundo'] ?? null) : null),
            $this->item('Nome', $d['nome'] ?? $d['interessado'] ?? null),
            $this->item('Nome fantasia', $d['nome_fantasia'] ?? null),
            $this->item('Data de abertura', $d['data_abertura'] ?? null),
            $this->item('Primeira negativação', $d['primeiro_debito'] ?? null),
            $this->item('Última negativação', $d['ultimo_debito'] ?? null),
            $this->item('Classe econômica (estimativa da origem)', $d['classe_economica'] ?? null),
            $this->item('Renda presumida (estimativa da origem)', $d['renda_presumida'] ?? null),
            $this->item('Renda familiar (estimativa da origem)', $d['renda_familiar'] ?? null),
            $this->item('Fonte de renda', $d['fonte_renda'] ?? null),
            $this->item('Profissão', $d['profissao'] ?? null),
            $this->item('Documento', $d['documento'] ?? $d['cpf_cnpj'] ?? $d['numero_documento'] ?? null),
            $this->empregador($d),
            $this->item('Placa', $d['placa'] ?? null),
            $this->item('Certidão nº', $d['certidao_codigo'] ?? null),
            $this->item('Emissão', $d['emissao_data'] ?? null),
            $this->item('Validade', $d['data_validade'] ?? null),
            $this->item('Recebeu o Garantia-Safra', $chave === 'garantia_safra' && isset($d['recebeu']) ? $this->simNao($d['recebeu']) : null),
            $this->item($chave === 'garantia_safra' ? 'Pagamentos'.$recorteSafra : 'Total de registros', $this->totalRegistrosComPaginas($d)),
            $this->item('Total de pendências', $d['total_pendencias'] ?? null),
            // CENPROT-SP: cartórios envolvidos e se a origem devolveu a relação completa.
            $this->item('Cartórios', $d['total_cartorios'] ?? null),
            $this->item(
                'Relação completa da origem',
                array_key_exists('relacao_completa', $d) ? $this->simNao($d['relacao_completa']) : null,
            ),
            $this->item('Protocolo da consulta', $d['protocolo_consulta'] ?? null),
            // Dinheiro sempre formatado: as fontes gravam float (CENPROT: 30304.86) e o card exibia
            // o número cru. `valorMonetario` deixa passar string já formatada em pt-BR.
            $this->item('Valor total'.$recorteSafra, $this->valorMonetario($d['valor_total'] ?? $d['valor_infracoes'] ?? $d['total_divida'] ?? null)),
            $this->item('Valor ajuizado', $this->valorMonetario($d['valor_ajuizado'] ?? null)),
            $this->item('Valor das dívidas', $this->valorMonetario($d['valor_dividas'] ?? null)),
            $this->item('Valor dos encargos', $this->valorMonetario($d['valor_encargos'] ?? null)),
            $this->item('Data das informações', $d['data_informacoes'] ?? null),
            $this->item('Consulta', $d['inquerito_civil'] ?? null),
            $this->item('Contagem informada pela origem', $d['contagem_origem'] ?? null),
            $this->item(
                'Requer revisão manual',
                array_key_exists('requer_revisao_manual', $d)
                    ? $this->simNao($d['requer_revisao_manual'])
                    : null,
            ),
            $this->item('Resumo oficial', $d['resumo_url'] ?? null),
            $this->item('Site de origem', $d['site_origem'] ?? null),
            $this->item('Competência da lista', $chave === 'pep_cgu' ? $this->competenciaBr($d['competencia'] ?? null) : null),
            $this->item(
                'Possui valores a receber',
                array_key_exists('possui_valores_receber', $d)
                    ? $this->simNao($d['possui_valores_receber'])
                    : null,
            ),
            // Óbito. Estas fontes estão em `SEM_VEREDITO` — não há badge para carregar o veredito,
            // então é AQUI que o fato aparece. Sem estas linhas o card do `obito` sairia sem uma
            // única informação: ele não tem relação para renderizar, só o fato.
            $this->item(
                'Consta óbito',
                array_key_exists('consta_obito', $d) && $d['consta_obito'] !== null
                    ? $this->simNao($d['consta_obito'])
                    : null,
            ),
            $this->item('Data do óbito', $d['data_obito'] ?? null),
            $this->item('Ano do óbito', $d['ano_obito'] ?? null),
            $this->item('Data de nascimento', $d['data_nascimento'] ?? null),
            $this->item('Situação na origem', $d['situacao_origem'] ?? null),
            $this->item('Parentescos localizados', $d['total_parentescos'] ?? null),
            $this->item('Sociedades vinculadas', $d['total_sociedades'] ?? null),
            $this->item(
                'Pessoa exposta politicamente',
                array_key_exists('pep', $d) && $d['pep'] !== null ? $this->simNao($d['pep']) : null,
            ),
        ];

        $listas = [$this->lista('Registros encontrados', $linhas)];
        foreach ([
            'cda_detalhe' => 'Detalhes da CDA',
            'primeiro_processo_listado' => 'Detalhes do primeiro processo',
            'primeiro_processo' => 'Detalhes do primeiro processo',
            // TJSP 2º grau: a origem detalha UM processo, sem declarar que é o primeiro da lista.
            'processo_detalhado' => 'Processo detalhado pela origem',
        ] as $campo => $titulo) {
            $detalhe = $this->textoRegistro($d[$campo] ?? null);
            if ($detalhe !== null) {
                $listas[] = $this->lista($titulo, [$detalhe]);
            }
        }

        // Só uma fonte que honra o contrato de paginação pode oferecer uma nova compra. O SIGEF,
        // por exemplo, informa que há mais resultados, mas ainda não tem o parâmetro de página
        // homologado; exibir o seletor ali prometia uma ação que o servidor corretamente recusava.
        $expansao = $this->ofertaPaginas($chave, $d, $resultadoId);
        // Lista incompleta por período de autuação (PJe do TJBA, 24/11/2026): "Completar" busca só o
        // que faltou, com preço exato. A oferta é a do serviço que cobra, nunca uma conta daqui.
        $complemento = $resultadoId !== null && ! empty($d['periodos_pendentes'])
            && ($linhaDoResultado = \App\Models\ConsultaResultado::find($resultadoId)) !== null
            ? app(\App\Services\Consultas\ComplementoPeriodosService::class)->oferta($linhaDoResultado, $chave)
            : null;

        // A nota da natureza da fonte vem PRIMEIRO e a da paginação depois: o slot azul é um só, e
        // "isto não é certidão" decide o que o cliente faz com o arquivo — a paginação só diz que
        // há mais do mesmo. Sem concatenar, uma calava a outra na fonte paginada (o TJSP é as duas).
        $notas = array_filter([
            $this->ehPesquisaProcessual($chave) ? self::NOTA_PESQUISA_PROCESSUAL : null,
            $this->notaPaginacao($chave, $d, $expansao),
        ]);

        $bloco = $this->bloco(
            $chave,
            $this->nomeFonte($chave),
            $badge,
            $itens,
            $listas,
            $d['mensagem'] ?? null,
            $this->comprovanteUrl($resultadoId, $chave, $d),
            $notas !== [] ? implode(' ', $notas) : null,
        );

        // Sem badge, `analiseLote` classifica a fonte pelo `status_consulta` do BLOCO — e sem esta
        // linha ele lia `null` e caía no fallback "tem conteúdo?", que trata `INDISPONIVEL` (não
        // rodou, não cobrou) igual a consulta entregue.
        $bloco['status_consulta'] = $d['status_consulta'] ?? null;
        // Estado semântico da resposta para fontes de DADO que deliberadamente não recebem badge
        // de regularidade. A view usa isto apenas no acento: Positiva/Negativa = consulta entregue.
        $bloco['status_fonte'] = $d['status'] ?? null;

        // "Ver comprovante", no meio de um detalhe cheio de certidões, prometia documento. O que
        // se baixa aqui é o print da tela do tribunal — o rótulo passa a dizer isso.
        if ($this->ehPesquisaProcessual($chave)) {
            $bloco['comprovante_rotulo'] = 'Ver espelho da consulta';
        }

        // Oferta de expansão: só aqui o preço das páginas restantes é EXATO (o total de páginas
        // veio na resposta). docs/plataforma/camada-consultas/paginacao-sob-demanda.md.
        if ($expansao !== null) {
            $bloco['expansao_paginas'] = $expansao;
        }
        if ($complemento !== null) {
            $bloco['complemento_periodos'] = $complemento;
        }

        return $bloco;
    }

    /**
     * Participação societária pelo dump da RFB — card próprio, e não o renderizador genérico.
     *
     * 🔴 O genérico (`blocoConsultaPublica`) monta UMA linha por registro concatenando só as chaves
     * que constam do seu mapa de rótulos, e **descarta silenciosamente o resto**. Nesta fonte isso
     * significava: `qualificacao: 49` impresso como o código cru enquanto o
     * `qualificacao_descricao: "Sócio-Administrador"` — que estava gravado, ao lado — ia para o
     * lixo; `nome_fantasia`, `situacao_cadastral`, porte, capital, CNAE e quadro societário
     * idem. O cliente pagava a consulta e via a empresa sem saber se ela está ativa.
     *
     * Aqui a linha é montada na ordem em que se lê uma ficha: quem é a empresa, o vínculo do alvo
     * com ela, o estado dela, e só então o acessório. Nada é descartado por falta de rótulo — campo
     * novo que a minhareceita passe a devolver entra em `ParticipacaoSocietariaFonte`, não aqui.
     *
     * @param  array<string,mixed>  $d
     */
    private function blocoParticipacaoSocietaria(array $d, int|string|null $resultadoId): array
    {
        $ativas = array_values((array) ($d['participacoes'] ?? []));
        $encerradas = array_values((array) ($d['encerradas'] ?? []));
        $detalhadas = (int) ($d['detalhadas'] ?? 0);
        $total = count($ativas) + count($encerradas);

        $itens = [
            $this->item('Situação informada', $d['status'] ?? null),
            $this->item('Competência da base (Receita Federal)', $this->competenciaBr($d['competencia'] ?? null)),
            $this->item('Participações ativas', count($ativas) ?: null),
            $this->item('Participações encerradas', count($encerradas) ?: null),
            // 🔴 O teto do que esta fonte pode afirmar, dito no card e não só no rodapé: a Receita
            // publica o CPF do sócio mascarado, e o casamento é máscara + nome completo.
            $this->item(
                'Grau de confiança',
                ($d['confianca'] ?? null) === 'INDICIO'
                    ? 'Indício: casamento por máscara de CPF e nome completo'
                    : ($d['confianca'] ?? null),
            ),
            // Só aparece quando FALTA ficha: dizer "8 de 8" em toda consulta seria ruído, e omitir
            // o corte faria a empresa sem ficha parecer empresa sem dados na origem.
            $this->item(
                'Empresas com ficha completa',
                $total > 0 && $detalhadas < $total ? "{$detalhadas} de {$total}" : null,
            ),
        ];

        $listas = array_values(array_filter([
            $ativas !== [] ? $this->lista('Participações ativas', array_map(
                fn ($p) => $this->linhaParticipacao((array) $p),
                $ativas,
            )) : null,
            $encerradas !== [] ? $this->lista('Participações encerradas', array_map(
                fn ($p) => $this->linhaParticipacao((array) $p, true),
                $encerradas,
            )) : null,
            $this->listaQuadroSocietario($ativas),
        ]));

        return $this->bloco(
            'participacao_societaria',
            $this->nomeFonte('participacao_societaria'),
            // Sem badge de propósito: `CertidaoBadge` lê `status: "Positiva"` como dívida, e achar
            // as empresas do alvo — o que o cliente pagou para descobrir — sairia carimbado
            // "Irregular" em vermelho. Mesmo motivo do `bcb_valores_receber`.
            null,
            $itens,
            $listas,
            $d['mensagem'] ?? null,
            $this->comprovanteUrl($resultadoId, 'participacao_societaria', $d),
            self::NOTA_PARTICIPACAO_SOCIETARIA,
        );
    }

    /**
     * Dívida ativa da União — revenda InfoSimples ou base própria (dados abertos da PGFN), o mesmo
     * envelope: uma lista por natureza, com TODAS as inscrições. A inscrição é o que o cliente usa
     * para negociar, parcelar ou contestar; sem ela o card dizia só que existe dívida.
     *
     * @param  array<string,mixed>  $d
     */
    private function blocoPgfnDevedores(array $d, int|string|null $resultadoId): array
    {
        $naturezas = array_values((array) ($d['registros'] ?? []));
        $outras = array_values((array) ($d['outras_inscricoes'] ?? []));
        $baseLocal = ($d['origem'] ?? null) === 'dados_abertos_pgfn';

        $nomeOrigem = $this->texto($d['nome_origem'] ?? null);

        $itens = [
            $this->item('Situação informada', $d['status'] ?? null),
            $this->item('Nome', $d['nome'] ?? null),
            $this->item(
                'Nome na PGFN',
                ($d['casamento'] ?? null) === 'aproximado' && $nomeOrigem !== null
                    ? "{$nomeOrigem} (casado por nome aproximado ao do cadastro)"
                    : null,
            ),
            $this->item('Total da dívida', $this->valorMonetario($d['total_divida'] ?? null)),
            $this->item('Tributário', $this->valorMonetario($d['total_tributario'] ?? null)),
            $this->item('Não tributário', $this->valorMonetario($d['total_nao_tributario'] ?? null)),
            $this->item(
                'Posição da base',
                $baseLocal && isset($d['posicao']) ? "{$d['posicao']}: dados abertos da PGFN (trimestral)" : null,
            ),
            $this->item('Parceladas, garantidas ou suspensas', count($outras) ?: null),
        ];

        $listas = array_map(function ($n) {
            $n = (array) $n;
            $debitos = array_values((array) ($n['debitos'] ?? []));
            $qtd = count($debitos) === 1 ? '1 inscrição' : count($debitos).' inscrições';
            $total = $this->valorMonetario($n['total'] ?? null);

            return $this->lista(
                trim((string) ($n['descricao'] ?? 'Débitos')).' - '.$qtd.($total !== null ? ", {$total}" : ''),
                array_map(fn ($x) => $this->linhaInscricaoPgfn((array) $x), $debitos),
            );
        }, $naturezas);

        if ($outras !== []) {
            $listas[] = $this->lista(
                'Parceladas, garantidas ou suspensas: fora da Lista de Devedores',
                array_map(fn ($x) => $this->linhaInscricaoPgfn((array) $x), $outras),
            );
        }

        $bloco = $this->bloco(
            'pgfn_devedores',
            $this->nomeFonte('pgfn_devedores'),
            CertidaoBadge::classificar($d, true),
            $itens,
            $listas,
            $d['mensagem'] ?? null,
            $this->comprovanteUrl($resultadoId, 'pgfn_devedores', $d),
        );
        $bloco['status_consulta'] = $d['status_consulta'] ?? null;
        $bloco['status_fonte'] = $d['status'] ?? null;

        return $bloco;
    }

    /** @param  array<string,mixed>  $x */
    private function linhaInscricaoPgfn(array $x): string
    {
        $ajuizado = $x['ajuizado'] ?? null;

        return $this->camposEmLinha([
            'Inscrição' => $this->texto($x['inscricao'] ?? null),
            'Receita' => $this->texto($x['receita'] ?? null),
            'Situação' => $this->texto($x['situacao'] ?? $x['tipo_situacao'] ?? null),
            'Inscrita em' => $this->dataBr($x['data_inscricao'] ?? null),
            'Ajuizada' => is_bool($ajuizado) ? ($ajuizado ? 'Sim' : 'Não') : null,
            'Corresponsável' => ($x['tipo_devedor'] ?? null) === 'CORRESPONSAVEL' ? 'Sim' : null,
            'Valor' => $this->valorMonetario($x['valor_divida'] ?? null),
        ]);
    }

    /**
     * Uma empresa por linha, na ordem em que se lê uma ficha: identidade, vínculo do alvo, estado
     * da empresa, depois o acessório. A saída vem no fim da linha da encerrada porque é o que a
     * distingue — e ela é a competência do diff, não o dia do arquivamento na junta.
     *
     * @param  array<string,mixed>  $p
     */
    private function linhaParticipacao(array $p, bool $encerrada = false): string
    {
        $nome = trim((string) ($p['razao_social'] ?? ''));
        $fantasia = trim((string) ($p['nome_fantasia'] ?? ''));
        if ($fantasia !== '' && mb_strtoupper($fantasia) !== mb_strtoupper($nome)) {
            $nome = trim($nome.' ('.$fantasia.')');
        }

        $cnpj = \App\Support\Cnpj::digitos((string) ($p['cnpj'] ?? ''));
        $qualificacao = trim((string) ($p['qualificacao_descricao'] ?? ''));
        // Código cru só quando a descrição não veio: "49" sozinho não diz nada a ninguém, mas
        // esconder o vínculo inteiro é pior — a tabela `rfb_qualificacao` pode não ter a linha.
        if ($qualificacao === '') {
            $codigo = trim((string) ($p['qualificacao'] ?? ''));
            $qualificacao = $codigo !== '' ? "Qualificação {$codigo}" : '';
        }

        $entrada = $this->dataBr($p['data_entrada'] ?? null);
        if ($qualificacao !== '' && $entrada !== null) {
            $qualificacao .= " desde {$entrada}";
        } elseif ($qualificacao === '' && $entrada !== null) {
            $qualificacao = "Sócio desde {$entrada}";
        }

        $regime = implode(' e ', array_filter([
            ! empty($p['simples_nacional']) ? 'Simples Nacional' : null,
            ! empty($p['mei']) ? 'MEI' : null,
        ]));

        // Campos, não frase: a empresa abre como título do registro e o resto vira grade
        // rótulo/valor. Ver `camposEmLinha()` — foi este card que motivou a regra.
        $linha = $this->camposEmLinha([
            'Empresa' => $nome !== '' ? $nome : null,
            'CNPJ' => $cnpj !== '' ? \App\Support\Cnpj::formatar($cnpj) : null,
            'Vínculo' => $qualificacao !== '' ? $qualificacao : null,
            'Situação cadastral' => $this->texto($p['situacao_cadastral'] ?? null),
            // A minhareceita devolve "matriz"/"filial" em caixa baixa; ao lado de "ATIVA" e
            // "MICRO EMPRESA" isso lê como erro de digitação.
            'Estabelecimento' => ucfirst((string) ($this->texto($p['matriz_filial'] ?? null) ?? '')) ?: null,
            'Porte' => $this->texto($p['porte'] ?? null),
            'Natureza jurídica' => $this->texto($p['natureza_juridica'] ?? null),
            'Capital social' => is_numeric($p['capital_social'] ?? null)
                ? \App\Support\Dinheiro::brl((float) $p['capital_social'])
                : null,
            'Abertura' => $this->texto($p['data_inicio_atividade'] ?? null) !== null
                ? $this->dataBr($p['data_inicio_atividade'])
                : null,
            'Regime' => $regime !== '' ? $regime : null,
            'CNAE principal' => $this->texto($p['cnae_principal'] ?? null),
            'Endereço' => $this->texto($p['endereco'] ?? null) ?? $this->cidadeUf($p),
            'Saída detectada' => $encerrada && $this->texto($p['saida_detectada_em'] ?? null) !== null
                ? $this->competenciaBr($p['saida_detectada_em'])
                : null,
        ]);

        return $linha !== '' ? $linha : 'Participação retornada pela base da Receita.';
    }

    /**
     * Quem MAIS está dentro das empresas do alvo.
     *
     * Vem de graça na mesma resposta que traz a razão social, e é o que transforma a linha de "o
     * alvo tem uma empresa" em material de trabalho: sócio oculto, cônjuge no quadro, o mesmo
     * terceiro repetido entre empresas diferentes do mesmo alvo. O CPF sai como a Receita publica
     * — mascarado.
     *
     * @param  list<mixed>  $ativas
     * @return array{titulo: string, linhas: list<string>}|null
     */
    private function listaQuadroSocietario(array $ativas): ?array
    {
        $linhas = [];

        foreach ($ativas as $participacao) {
            $p = (array) $participacao;
            $socios = (array) ($p['socios'] ?? []);

            if ($socios === []) {
                continue;
            }

            $empresa = trim((string) ($p['razao_social'] ?? ''));
            if ($empresa === '') {
                $empresa = \App\Support\Cnpj::formatar(\App\Support\Cnpj::digitos((string) ($p['cnpj'] ?? '')));
            }

            $pessoas = array_values(array_filter(array_map(
                fn ($socio) => (array) $socio,
                $socios,
            ), fn (array $s) => trim((string) ($s['nome'] ?? '')) !== ''));

            if ($pessoas === []) {
                continue;
            }

            // O quadro pode ter sido cortado pelo teto (`rfb.socios_max_por_empresa`): o número
            // cheio vai junto para a lista não passar por completa quando não é.
            $totalSocios = (int) ($p['total_socios'] ?? count($pessoas));
            $mostrados = count($pessoas);
            $cortado = $totalSocios > $mostrados;

            // Um sócio por linha, e não a empresa inteira numa frase: com 5 sócios a linha antiga
            // passava de 200 caracteres e o celular a entregava como parágrafo.
            foreach ($pessoas as $s) {
                $linhas[] = $this->camposEmLinha([
                    'Sócio' => trim((string) ($s['nome'] ?? '')),
                    'Empresa' => $empresa,
                    'Qualificação' => $this->texto($s['qualificacao'] ?? null),
                    'CPF/CNPJ' => $this->texto($s['cpf_cnpj'] ?? null),
                    'Entrada' => $this->texto($s['data_entrada'] ?? null) !== null
                        ? $this->dataBr($s['data_entrada'])
                        : null,
                    'Quadro societário' => $cortado ? "mostrando {$mostrados} de {$totalSocios}" : null,
                ]);
            }
        }

        return $linhas !== [] ? $this->lista('Quadro societário das empresas', $linhas) : null;
    }

    /** "2026-07" da carga mensal da RFB vira "07/2026"; qualquer outra coisa passa como veio. */
    private function competenciaBr(mixed $valor): ?string
    {
        $texto = $this->texto($valor);

        if ($texto === null) {
            return null;
        }

        return preg_match('/^(\d{4})-(\d{2})$/', $texto, $m) === 1 ? "{$m[2]}/{$m[1]}" : $texto;
    }

    /** Data ISO da base da RFB em pt-BR; devolve o original quando não é data legível. */
    private function dataBr(mixed $valor): ?string
    {
        $texto = $this->texto($valor);

        if ($texto === null) {
            return null;
        }

        return \App\Support\DataBr::parse($texto)?->format('d/m/Y') ?? $texto;
    }

    /** Fallback de localização quando o endereço completo não veio: "DOURADOS/MS". */
    private function cidadeUf(array $p): ?string
    {
        $texto = trim(implode('/', array_filter([
            trim((string) ($p['municipio'] ?? '')),
            trim((string) ($p['uf'] ?? '')),
        ])));

        return $texto !== '' ? $texto : null;
    }

    /**
     * "140 em 6 de 40 páginas" — a contagem sozinha não diz se a relação está completa. Em fonte
     * paginada, o número de registros só significa alguma coisa junto com quantas páginas ele
     * cobre. Fonte de página única devolve só o total: o resto seria ruído.
     */
    private function totalRegistrosComPaginas(array $d): int|string|null
    {
        $total = $d['total_registros'] ?? $d['total_processos'] ?? null;
        if ($total === null) {
            return null;
        }

        $totalPaginas = (int) ($d['total_paginas'] ?? 1);
        if ($totalPaginas < 2) {
            return $total;
        }

        $coletadas = is_array($d['paginas_coletadas'] ?? null)
            ? count($d['paginas_coletadas'])
            : 1;

        return "{$total} em {$coletadas} de {$totalPaginas} páginas";
    }

    /**
     * Dados do seletor "quantas páginas buscar". Null quando não há o que expandir. O preço
     * mostrado é derivado da quantidade escolhida na tela, mas quem decide o valor cobrado é o
     * servidor (`ExpansaoPaginasService::orcamento`) — aqui é só vitrine.
     *
     * @return array{paginas: int, disponiveis: int, max_por_vez: int, total_paginas_origem: int, total_paginas_consultaveis: int, paginas_fora_limite: int, itens_por_pagina: int, item_singular: string, item_plural: string, preco_pagina: float, preco: float, preco_label: string, url: string}|null
     */
    private function ofertaPaginas(string $chave, array $d, int|string|null $resultadoId): ?array
    {
        if (empty($d['tem_mais_paginas']) || $resultadoId === null) {
            return null;
        }

        $fonte = app(FonteRegistry::class)->get($chave);
        $resultado = \App\Models\ConsultaResultado::find($resultadoId);
        if (! $fonte instanceof FontePaginada || $resultado === null) {
            return null;
        }

        // 🔴 A MESMA oferta do `ExpansaoPaginasService`, que é quem cobra. A montagem própria que
        // vivia aqui usava o fixo `preco_pagina_adicional` (R$ 1,00/página): o card do lote 739
        // anunciava "20 páginas — R$ 20,00" enquanto a tela da busca, para o mesmo usuário, dizia
        // R$ 0,00 — que era o valor que `iniciar()` debitaria. Preço exibido ≠ preço cobrado.
        $oferta = app(\App\Services\Consultas\ExpansaoPaginasService::class)->oferta($resultado, $chave);

        if ($oferta === null || ($oferta['em_andamento'] ?? false)) {
            return null;
        }

        return $oferta + [
            'item_singular' => $fonte->itemPaginadoSingular(),
            'item_plural' => $fonte->itemPaginadoPlural(),
        ];
    }

    /** @param array<string,mixed>|null $expansao */
    private function notaPaginacao(string $chave, array $d, ?array $expansao): ?string
    {
        if (empty($d['tem_mais_paginas'])) {
            return null;
        }

        if ($expansao !== null && ! empty($expansao['teto_atingido'])) {
            // O aviso de teto (com o caminho do suporte) já diz tudo; "carregue as necessárias"
            // ofereceria uma compra que não existe.
            return null;
        }

        if ($expansao !== null) {
            return 'Há mais páginas disponíveis. Carregue somente as necessárias; cada página adicional tem cobrança separada.';
        }

        $fonte = app(FonteRegistry::class)->get($chave);
        if ($fonte instanceof FontePaginada && $fonte->paginaMaximaConsultavel() !== null) {
            $limite = $fonte->paginaMaximaConsultavel();
            $coletadas = array_values(array_unique(array_map('intval', array_merge(
                [(int) ($d['pagina_atual'] ?? 1)],
                (array) ($d['paginas_coletadas'] ?? []),
            ))));

            if (count(array_intersect($coletadas, range(1, $limite))) >= $limite) {
                return "A API da origem limita a coleta às {$limite} primeiras páginas. Os registros recebidos estão exibidos; páginas fora desse limite não foram cobradas.";
            }
        }

        return 'A origem informou mais resultados do que entregou nesta consulta. Esta tela mostra somente os registros recebidos; nenhuma página adicional foi cobrada.';
    }

    /**
     * O passo seguinte de cada matrícula da Pesquisa Prévia — visualização e inteiro teor —, uma
     * lista de ações por linha, na MESMA ordem das linhas de "Matrículas encontradas".
     *
     * 🔴 A oferta — URL, cartório E PREÇO — vem do `OfertasPatrimonio`, o mesmo que o dossiê de
     * `/app/bens` e o canvas de investigação usam. Prefill errado protocola no cartório errado e
     * emolumento pago não volta; preço copiado diverge do checkout. Nada aqui cobra: a oferta é link
     * para o painel à la carte.
     *
     * Preço: o do cartório daquela matrícula quando `OfertasPatrimonio::comPrecoDoCartorio()` o
     * identifica e já cotou; senão o piso nacional MEDIDO, com "a partir de". A 1ª versão (2026-09-24)
     * exibia um piso que era UM cartório de SP — "certidão a partir de R$ 96,83" contra R$ 72,56 no MS.
     *
     * O bem vem de `bens_encontrados` quando a prévia já foi projetada (é o que carrega o veredito
     * CONFIRMADO de um inteiro teor comprado, e aí não há mais o que oferecer); sem a linha, um bem
     * transitório com os mesmos campos que `PatrimonioService::dePesquisaPrevia()` gravaria.
     * Documento já comprado para a matrícula troca o "Cotar" por "Abrir", como no dossiê.
     *
     * @param  list<array<string, mixed>>  $imoveis
     * @return list<list<array<string, mixed>>>
     */
    private function atalhosMatriculaPrevia(array $imoveis, ConsultaResultado $resultado): array
    {
        $vazio = array_fill(0, count($imoveis), []);
        $alvo = $resultado->participante ?: $resultado->cliente;
        $documento = \App\Support\Documento::normalizar((string) ($alvo?->documento ?? '')) ?? '';
        // 🔴 Dono do LOTE, não `$alvo->user_id`: a tela do lote carrega o alvo com colunas
        // escolhidas (`cliente:id,documento,...`), sem `user_id`, e o atalho sumia em silêncio.
        // É também o filtro de `documentosRegistrais()`.
        $userId = (int) ($resultado->lote?->user_id ?? $alvo?->user_id ?? 0);

        if ($documento === '' || $userId === 0) {
            return $vazio;
        }

        $alvoTipo = $resultado->participante_id
            ? \App\Models\BemEncontrado::ALVO_PARTICIPANTE
            : \App\Models\BemEncontrado::ALVO_CLIENTE;

        $identidade = fn (array $i) => implode('/', array_filter([
            trim((string) ($i['cns'] ?? '')),
            trim((string) ($i['matricula'] ?? '')),
        ], fn ($v) => $v !== ''));

        $gravados = \App\Models\BemEncontrado::query()
            ->where('user_id', $userId)
            ->where('alvo_tipo', $alvoTipo)
            ->where('alvo_documento', $documento)
            ->where('tipo', \App\Support\Bem::TIPO_IMOVEL_MATRICULADO)
            ->whereIn('identificador', array_values(array_filter(array_map($identidade, $imoveis))))
            ->get()
            ->keyBy('identificador');

        $patrimonio = app(\App\Services\Patrimonio\PatrimonioService::class);
        $ofertas = app(\App\Services\Patrimonio\OfertasPatrimonio::class);
        $catalogo = array_values(array_filter(
            $ofertas->catalogo($documento),
            fn (array $o) => in_array($o['chave'], ['registradores_matricula', 'registradores_certidao'], true),
        ));
        $comprados = $patrimonio->documentosRegistrais($userId)[$alvoTipo.':'.$documento]['matriculas'] ?? [];

        $saida = [];

        foreach ($imoveis as $i) {
            $matricula = trim((string) ($i['matricula'] ?? ''));

            // Sem número não há pedido possível: o painel abriria com o campo obrigatório vazio.
            if ($matricula === '') {
                $saida[] = [];

                continue;
            }

            $bem = $gravados->get($identidade($i)) ?? new \App\Models\BemEncontrado([
                'user_id' => $userId,
                'tipo' => \App\Support\Bem::TIPO_IMOVEL_MATRICULADO,
                'confianca' => \App\Support\Bem::CONFIANCA_INDICIO,
                'uf' => strtoupper(trim((string) ($i['uf'] ?? ''))) ?: null,
                'detalhes' => array_filter([
                    'matricula' => $matricula,
                    'cns' => $i['cns'] ?? null,
                    'cartorio' => $i['cartorio'] ?? null,
                ]),
            ]);

            $chaveMatricula = mb_strtoupper(preg_replace('/[^\pL\pN]/u', '', $matricula) ?? '');
            $docs = collect($comprados[$chaveMatricula] ?? [])->keyBy('fonte');

            $acoes = [];
            foreach ($ofertas->paraBem($bem, $documento, $catalogo) as $oferta) {
                $fonte = (string) $oferta['chave'];
                $doc = $docs->get($fonte);
                $curto = $fonte === 'registradores_certidao' ? 'certidão' : 'visualização';

                $acoes[] = match (true) {
                    ($doc['disponivel'] ?? false) === true => [
                        'fonte' => $fonte,
                        'estado' => 'comprado',
                        'rotulo' => 'Abrir '.$curto,
                        'titulo' => $oferta['titulo'],
                        'url' => $doc['preview_url'],
                        'preco_label' => null,
                        'alerta' => null,
                    ],
                    ($doc['em_emissao'] ?? false) === true => [
                        'fonte' => $fonte,
                        'estado' => 'em_emissao',
                        'rotulo' => ucfirst($curto).' em emissão',
                        'titulo' => $oferta['titulo'],
                        'url' => null,
                        'preco_label' => null,
                        'alerta' => null,
                    ],
                    default => [
                        'fonte' => $fonte,
                        'estado' => 'cotar',
                        'rotulo' => (string) ($oferta['botao'] ?? 'Cotar'),
                        'titulo' => $oferta['titulo'],
                        'url' => (string) $oferta['url'],
                        'preco_label' => (($oferta['preco_variavel'] ?? false) ? 'a partir de ' : '')
                            .\App\Support\Dinheiro::brl((float) $oferta['preco']),
                        'alerta' => $oferta['alerta'] ?? null,
                    ],
                };
            }

            $saida[] = $acoes;
        }

        return $saida;
    }

    /**
     * Oferta de emissão da ficha da JUCESP. Só existe quando a consulta por CNPJ trouxe NIREs mas
     * NÃO a ficha — situação medida em 3 de 4 CNPJs (2026-07-30): a origem faz busca por CNPJ e só
     * emite a ficha quando endereçada por NIRE.
     *
     * A escolha do NIRE é do usuário, não nossa: um CNPJ pode ter dois registros na Junta (antigo e
     * novo) e emitir a ficha do errado é pior do que pedir um clique. Preço decidido no servidor
     * (`FichaJucespService`) — aqui é vitrine.
     *
     * @return array{nires: list<array{nire: string, nome: string|null}>, preco: float, preco_label: string, url: string}|null
     */
    private function ofertaFichaJucesp(string $chave, array $d, int|string|null $resultadoId): ?array
    {
        // A oferta vale nos DOIS blocos: a completa é a que passou a ser emitida, e a simples segue
        // aparecendo em resultado comprado antes de 2026-07-30 (ver `FichaJucespService::FONTES_ORIGEM`).
        if (! in_array($chave, \App\Services\Consultas\FichaJucespService::FONTES_ORIGEM, true) || $resultadoId === null) {
            return null;
        }

        // Ficha já em mãos (veio direto ou foi emitida antes): não há o que vender.
        if ((array) ($d['dados'] ?? []) !== [] || (array) ($d['participantes'] ?? []) !== []) {
            return null;
        }

        $nires = app(\App\Services\Consultas\FichaJucespService::class)->niresDisponiveis($d);
        if ($nires === []) {
            return null;
        }

        $preco = (float) config('advocacia.jucesp.preco_ficha_nire', 0.50);

        return [
            'nires' => $nires,
            'preco' => round($preco, 2),
            // `Dinheiro::brl` é a fonte única de formatação de dinheiro do produto (usa NBSP entre
            // símbolo e número). Montar "R$ " à mão divergia do resto da tela.
            'preco_label' => \App\Support\Dinheiro::brl($preco),
            'url' => route('app.consulta.ficha-jucesp.emitir', ['resultado' => $resultadoId]),
        ];
    }

    /**
     * Valor monetário no shape `{valor, moeda}` (capital da JUCESP, participação do sócio) em texto
     * legível. Sem isto, `textoRegistro()` serializava o array e o card pago exibia
     * "moeda: R$; valor: 10000" — visto no lote 275.
     */
    private function valorMonetario(mixed $bruto): ?string
    {
        if (is_numeric($bruto)) {
            return \App\Support\Dinheiro::brl((float) $bruto);
        }

        if (! is_array($bruto) || ! is_numeric($bruto['valor'] ?? null)) {
            return $this->textoRegistro($bruto);
        }

        $valor = (float) $bruto['valor'];
        $moeda = trim((string) ($bruto['moeda'] ?? ''));

        // Moeda estrangeira mantém o símbolo da origem; sem símbolo ou em R$, formata como real.
        // A JUCESP grava a participação do sócio com moeda "$" — é real, não dólar: a ficha é de
        // junta comercial brasileira e o capital do mesmo registro vem em R$.
        return $moeda === '' || $moeda === 'R$' || $moeda === '$'
            ? \App\Support\Dinheiro::brl($valor)
            : $moeda.' '.number_format($valor, 2, ',', '.');
    }

    /**
     * Uma linha por sócio da ficha da JUCESP, na ordem em que se lê um contrato: quem é, qual
     * documento, o que exerce, quanto integralizou, se assina — e só então o acessório (RG,
     * nacionalidade, endereço). NADA é descartado: são campos pagos, e campo pago que não aparece é
     * dinheiro que o cliente gastou e não recebeu.
     */
    /**
     * Um ato arquivado na JUCESP: "28/05/2013 · doc 111.111/11-1 · redistribuicao-capital, admissao
     * · Fulano (CPF …, SÓCIO)". A data vem primeiro porque é o que se procura no histórico — quando
     * o sócio saiu, quando o capital mudou.
     *
     * As pessoas do ato entram resumidas (nome + documento + situação): a linha completa do sócio
     * repetiria endereço e RG em cada um dos N eventos e afogaria a data, que é o dado útil aqui.
     */
    /**
     * Atos do mais recente para o mais antigo. A origem não garante ordem (o exemplo do painel e o
     * retorno real vêm embaralhados), e `Último ato` já é a MAIOR data — a lista precisa concordar
     * com ele. Ato sem data legível vai para o fim, sem sumir: é registro pago.
     */
    private function arquivamentosOrdenados(mixed $atos): array
    {
        $atos = array_values((array) $atos);

        usort($atos, function ($a, $b) {
            $ta = is_array($a) ? \App\Support\DataBr::parse($a['sessao'] ?? null)?->getTimestamp() : null;
            $tb = is_array($b) ? \App\Support\DataBr::parse($b['sessao'] ?? null)?->getTimestamp() : null;

            return match (true) {
                $ta === $tb => 0,
                $ta === null => 1,
                $tb === null => -1,
                default => $tb <=> $ta,
            };
        });

        return $atos;
    }

    /**
     * O tipo do evento vem em slug da origem (`alteracao-dados-cadastrais`) e era exibido cru.
     * Rótulo conhecido é traduzido; slug novo vira texto legível em vez de sumir — a origem pode
     * emitir tipo que ainda não vimos, e esconder ato arquivado é pior que exibi-lo sem tradução.
     */
    private function tiposArquivamento(string $tipos): string
    {
        $rotulos = [
            'admissao' => 'Admissão',
            'retirada' => 'Retirada',
            'redistribuicao-capital' => 'Redistribuição de capital',
            'alteracao-endereco-sede' => 'Alteração de endereço da sede',
            'alteracao-nome-empresarial' => 'Alteração de nome empresarial',
            'alteracao-dados-cadastrais' => 'Alteração de dados cadastrais',
        ];

        $partes = array_filter(array_map(function (string $tipo) use ($rotulos) {
            $tipo = trim($tipo);

            return $rotulos[$tipo] ?? ($tipo === '' ? '' : ucfirst(str_replace('-', ' ', $tipo)));
        }, explode(',', $tipos)), fn ($p) => $p !== '');

        return implode(', ', $partes);
    }

    private function linhaArquivamento(mixed $ato): ?string
    {
        if (! is_array($ato)) {
            return $this->textoRegistro($ato);
        }

        $pessoas = [];
        foreach ((array) ($ato['eventos'] ?? []) as $evento) {
            if (! is_array($evento)) {
                continue;
            }

            // Evento de EMPRESA, não de pessoa: a fonte separa o endereço novo e a razão social nova
            // em chaves próprias justamente porque a origem os entrega dentro de `nome` (smoke
            // 2026-07-30). Renderizar como pessoa dizia que um sócio chamado "Rodovia SP 613" entrou.
            foreach (['endereco_informado', 'nome_empresarial'] as $campo) {
                $valor = trim((string) ($evento[$campo] ?? ''));
                if ($valor !== '') {
                    $pessoas[$campo.$valor] = $valor;
                }
            }

            $nome = trim((string) ($evento['nome'] ?? ''));
            if ($nome === '') {
                continue;
            }

            $documento = trim((string) ($evento['cpf'] ?? '')) ?: trim((string) ($evento['cnpj'] ?? ''));
            $situacao = trim((string) ($evento['situacao'] ?? ''));
            // A participação do EVENTO era descartada, embora `linhaSocio()` já a exiba no quadro
            // societário: "quem saiu" sem "quanto tinha" é metade do que separa saída regular de
            // fraude à execução — e é exatamente o dado pelo qual esta fonte é comprada.
            $participacao = $this->valorMonetario($evento['participacao'] ?? null);
            $detalhe = implode(', ', array_filter([
                $documento,
                $situacao,
                $participacao !== null ? 'participação '.$participacao : '',
            ], fn ($p) => $p !== ''));

            $pessoas[$nome.$detalhe] = $detalhe === '' ? $nome : "{$nome} ({$detalhe})";
        }

        $linha = $this->camposEmLinha([
            'Sessão' => trim((string) ($ato['sessao'] ?? '')),
            'Documento' => trim((string) ($ato['numdoc'] ?? '')),
            'Ato' => $this->tiposArquivamento(trim((string) ($ato['tipos'] ?? ''))),
            // Pessoas do evento separadas por ';' e não por ' · ': o separador de CAMPO é o ponto
            // médio, e uma lista de nomes dentro de um campo não pode fingir ser campo novo.
            'Envolvidos' => implode('; ', array_values($pessoas)),
        ]);

        return $linha === '' ? null : $linha;
    }

    private function linhaSocio(mixed $socio): ?string
    {
        if (! is_array($socio)) {
            return $this->textoRegistro($socio);
        }

        // `campos_extraidos` é o envelope da origem em parte dos retornos.
        $s = is_array($socio['campos_extraidos'] ?? null) ? $socio['campos_extraidos'] : $socio;

        // `?:` e não `??`: a origem emite a chave `cpf` mesmo em sócio PJ, com string VAZIA. Com
        // `??` o CNPJ era silenciosamente descartado ("HOLDING X · SÓCIO" sem documento) — campo
        // pago que desaparece. E o rótulo sai da chave que REALMENTE trouxe o valor, não de `isset`.
        $cpf = trim((string) ($s['cpf'] ?? ''));
        $cnpj = trim((string) ($s['cnpj'] ?? ''));
        $documento = $cpf !== '' ? $cpf : $cnpj;
        $rotuloDocumento = $cpf !== '' ? 'CPF' : 'CNPJ';
        $participacao = $this->valorMonetario($s['participacao'] ?? null);

        $texto = $this->camposEmLinha([
            'Nome' => trim((string) ($s['nome'] ?? '')),
            $rotuloDocumento => $documento,
            'Cargo' => trim((string) ($s['situacao'] ?? ($s['cargo'] ?? ''))),
            'Participação' => $participacao,
            'Assina pela empresa' => array_key_exists('assina', $s) ? ($s['assina'] ? 'Sim' : 'Não') : null,
            'RG/RNE' => trim((string) ($s['rg_rne'] ?? ($s['rg'] ?? ''))),
            'Nacionalidade' => trim((string) ($s['nacionalidade'] ?? '')),
            'Endereço' => is_array($s['endereco'] ?? null)
                ? (string) $this->endereco($s['endereco'])
                : trim((string) ($s['endereco'] ?? '')),
        ]);

        return $texto !== '' ? $texto : null;
    }

    /**
     * Linha do tempo de um documento PAGO e ainda em fila na origem.
     *
     * 🔴 O problema que isto resolve não é estético. Quem comprou uma certidão de R$ 98,00 fica
     * horas olhando um card que diz "Aguardando emissão" e não diz mais nada — não sabe se está
     * andando, quando vence, se alguém está olhando, nem o que acontece se não chegar. Espera cega
     * é o que faz o cliente pedir de novo (outro emolumento de R$ 76,98, não estornável) ou abrir
     * chamado. O antídoto é horário: quando o cartório abre, quando vence o prazo dele, quando é a
     * próxima conferência automática e a partir de quando o dinheiro volta sozinho.
     *
     * Devolve instantes em ISO/UTC. O relógio de expediente fica no SERVIDOR: o navegador só conta
     * regressivamente até instantes que já vieram calculados, senão a regra de feriado e fim de
     * semana teria que ser reimplementada em JS — duas fontes de verdade para o mesmo prazo.
     */
    private function acompanhamentoPedido(string $chave, array $d, ConsultaResultado $resultado): ?array
    {
        $fonte = app(FonteRegistry::class)->get($chave);

        // Espera de MINUTOS CORRIDOS (Pesquisa Prévia do ONR): mesmo painel, outro relógio. Não dá
        // para reaproveitar o caminho de baixo — ele mede tudo em minuto de EXPEDIENTE e conta
        // conferências de `certidao_pedidos`, e nenhuma das duas coisas existe aqui: o PNB responde
        // de madrugada e quem confere é a varredura de um minuto.
        if ($fonte instanceof \App\Services\Consultas\Contracts\FonteEsperaCurta) {
            return $this->acompanhamentoRelogio($fonte, $d);
        }

        // Espera de DIAS CORRIDOS, entregue por e-mail (CJF; certidão florestal do IEF, que é
        // atendimento assistido). Não cabe no caminho de baixo: não há expediente de cartório para
        // pausar o relógio, não há conferência paga para racionar, e o prazo é do ÓRGÃO, publicado
        // em portaria. O que sobrevive é o que responde a quem já pagou — até quando, e o que
        // acontece se não chegar.
        if ($fonte instanceof \App\Services\Consultas\Contracts\FonteEntregaEmail) {
            return $this->acompanhamentoEntregaEmail($fonte, $chave, $d, $resultado);
        }

        if (! $fonte instanceof \App\Services\Consultas\Contracts\FonteEntregaEmHorasUteis
            || ! $fonte instanceof \App\Services\Consultas\Contracts\FonteDuasEtapas) {
            return null;
        }

        $janela = $fonte->expediente();
        $expediente = \App\Services\Consultas\Cartorio\ExpedienteCartorio::de($janela);
        $fuso = $expediente->timezone();
        $agora = \Carbon\CarbonImmutable::now();

        $protocolado = $this->instante($d['consultado_em'] ?? null) ?? $this->instante($resultado->consultado_em);
        $previsao = $this->instante($d['previsao_entrega_em'] ?? null);

        if ($protocolado === null || $previsao === null) {
            return null;
        }

        $pedido = $this->pedidoDoLote($resultado, $chave);

        // Prazo do cartório DESTE pedido, congelado na etapa 1. Antes de qualquer leitura de prazo:
        // a fonte é instância única do registry, e a barra de progresso, a janela de conferências e
        // a frase "prazo dele" saem todas daqui. Sem isto, um pedido de 5 dias úteis desenharia a
        // barra contra as 4 h publicadas em config e ela nasceria em 100%.
        $fonte->usarPrazoEntregaMinutos($this->prazoCongelado($pedido));

        // 🔴 Cadência, teto e devolução são de QUEM CONFERE — a mesma escolha do motor
        // (`CertidaoPedidoService::verificar()`). A própria confere em 30 s corridos e encerra por
        // data; a revenda preserva os intervalos em minutos úteis e o teto de tentativas.
        $conferente = app(CaminhoDiretoResolver::class)->conferenteDaEtapa2($fonte);
        if ($conferente instanceof \App\Services\Consultas\Contracts\FonteEntregaEmHorasUteis) {
            $conferente->usarPrazoEntregaMinutos($this->prazoCongelado($pedido));
        }

        $aberto = $expediente->aberto($agora);
        $abertura = $aberto ? null : $expediente->proximaAbertura($agora);
        $fechamento = $expediente->fechamentoDe($agora);

        // Fim da janela de conferências: passado ele o motor desiste e DEVOLVE o valor ao cliente.
        // É a informação que transforma "e se não chegar?" em uma data.
        $continua = $conferente instanceof \App\Services\Consultas\Contracts\FonteConferenciaEmSegundos;
        if ($continua) {
            $limite = $conferente->limiteConferenciaEm($protocolado);
        } else {
            $totalConferencias = $conferente->prazoInicialMinutos();
            for ($t = 1; $t < $conferente->maxVerificacoes(); $t++) {
                $totalConferencias += $conferente->intervaloVerificacaoMinutos($t);
            }
            $limite = $expediente->somarMinutosUteis($protocolado, $totalConferencias);
        }

        $proximaConferencia = $this->instante($pedido?->proxima_verificacao_em);
        $feitas = (int) ($pedido?->tentativas ?? 0);

        $uteisTotal = max(1, $fonte->prazoEntregaMinutos());
        $uteisFeitos = min($uteisTotal, $expediente->minutosUteisEntre($protocolado, $agora));

        $eventos = $this->emOrdem(array_filter([
            $abertura ? [
                'em' => $abertura->toIso8601String(),
                'rotulo' => 'Cartório abre em',
                'nota' => 'O prazo só corre com ele aberto.',
            ] : null,
            // 🔴 A próxima conferência NÃO é marco do contador (lote 888, 2026-10-08): protocolado
            // 11h35 com previsão 15h35, o número grande dizia "29m" — a conferência das 12h05 — e a
            // cliente leu como prazo de entrega. Conferência é rotina nossa; ela fica na trilha.
            // 🔴 O fechamento entra como marco para o contador NUNCA mostrar um número de relógio
            // de parede sobre um prazo de hora útil. Sem ele, às 15h de uma quinta com previsão
            // para as 11h de sexta, a tela diria "vence em 20h" — 20 horas das quais 16 são de
            // cartório fechado. Foi o número que confundiu na primeira versão.
            $fechamento !== null && $previsao->greaterThan($fechamento) ? [
                'em' => $fechamento->toIso8601String(),
                'rotulo' => 'Cartório fecha em',
                'nota' => 'O prazo pausa no fechamento e volta a correr amanhã.',
            ] : null,
            $previsao->isFuture() ? [
                'em' => $previsao->toIso8601String(),
                'rotulo' => 'Prazo do cartório vence em',
                'nota' => 'Prazo dele, não nosso.',
            ] : null,
            $limite->isFuture() ? [
                'em' => $limite->toIso8601String(),
                'rotulo' => 'Devolução automática do valor a partir de',
                'nota' => 'Se não chegar até lá, o valor volta ao seu saldo sozinho.',
            ] : null,
        ]), 'em');

        // `desde` = o marco anterior. É o que deixa a barra ENCHER durante a espera em vez de ficar
        // parada: o navegador desenha (agora − desde) / (em − desde) a cada segundo. Sem ela a única
        // barra possível seria o prazo consumido, que de madrugada não se mexe — e barra imóvel é
        // exatamente a leitura de "travou" que este painel existe para evitar.
        $anterior = $protocolado;
        foreach ($eventos as $i => $evento) {
            $eventos[$i]['desde'] = $anterior->toIso8601String();
            $anterior = \Carbon\CarbonImmutable::parse($evento['em']);
        }

        // Largura inicial da barra, já calculada: sem ela a barra abre em 0% e ANIMA até a posição
        // real no primeiro tick — meio segundo de "vazio" logo no elemento que existe para dizer
        // que a espera está andando.
        $barraInicial = 3;
        if ($eventos !== []) {
            $ini = \Carbon\CarbonImmutable::parse($eventos[0]['desde'])->getTimestamp();
            $fim = \Carbon\CarbonImmutable::parse($eventos[0]['em'])->getTimestamp();
            $barraInicial = $fim > $ini
                ? (int) min(100, max(3, round(($agora->getTimestamp() - $ini) / ($fim - $ini) * 100)))
                : 100;
        }

        return [
            'protocolo' => $d['identificadores']['numero_pedido'] ?? null,
            // Com o painel na tela, o item "Previsão de entrega" volta a ser só a data: o "cartório
            // fechado agora, abre 9h" que ele carregava passa a ser dito pelo contador, com mais
            // contexto e sem repetir a mesma frase dois centímetros acima.
            'previsao_label' => $previsao->setTimezone($fuso)->format('d/m/Y \à\s H\hi'),
            'aberto_agora' => $aberto,
            'expediente_label' => $expediente->rotulo(),
            'fuso' => $fuso,
            'progresso' => (int) round($uteisFeitos / $uteisTotal * 100),
            'prazo_de_label' => 'do cartório',
            'barra_inicial' => $barraInicial,
            // Contador já formatado: sem ele o elemento abre com "—" até o primeiro tick do JS, e o
            // primeiro quadro da tela é justamente o que diz se a espera está viva.
            'contador_inicial' => $eventos === []
                ? null
                : $this->contagem(\Carbon\CarbonImmutable::parse($eventos[0]['em'])->getTimestamp() - $agora->getTimestamp()),
            'prazo_vencido' => $previsao->isPast(),
            // Ordem cronológica: o navegador conta até o PRIMEIRO que ainda não passou e, quando
            // ele passa, recarrega a página — que é exatamente quando há algo novo para mostrar.
            // 🔴 Ordenado, não montado na ordem: uma conferência já agendada pode cair ANTES da
            // abertura (pedido feito sob a regra antiga), e o contador miraria o evento errado.
            'eventos' => $eventos,
            // Rótulo curto + uma frase de POR QUÊ. Sem a frase, a trilha é uma lista de horários que
            // não explica a regra que os produziu — e a regra ("o prazo só corre em hora útil") é
            // justamente a que faz o cliente achar que travou quando nada se move de madrugada.
            'linha' => $this->emOrdem(array_filter([
                $this->etapaPedido(
                    'Pedido protocolado', $protocolado, $fuso, $agora,
                    'Pago e registrado no cartório. Não é preciso pedir de novo.',
                ),
                // Conferências JÁ FEITAS que voltaram sem documento. É a prova de que alguém está
                // olhando: sem elas a trilha só promete futuro, e uma espera longa sem sinal de
                // trabalho é o que faz o cliente pedir de novo — outro emolumento não estornável.
                $this->etapaConferenciasFeitas($pedido, $continua ? null : $conferente->maxVerificacoes(), $fuso, $agora),
                $abertura ? $this->etapaPedido(
                    'Cartório abre', $abertura, $fuso, $agora,
                    'O prazo só corre com ele aberto: '.$expediente->rotulo().'.',
                ) : null,
                $proximaConferencia ? $this->etapaPedido(
                    // Número da conferência: "a 3ª de até 24" responde de uma vez "estão olhando?"
                    // e "até quando?" — as duas perguntas de quem espera sem saber.
                    'Conferência automática nº '.($feitas + 1),
                    $proximaConferencia, $fuso, $agora,
                    // Intervalo REAL da próxima, não o inicial: o backoff espaça depois que o prazo
                    // publicado vence, e a tela prometia "de 30 em 30" para um cliente que já estava
                    // esperando de hora em hora — justamente o que está em atraso e olhando o painel
                    // para decidir se repede a certidão.
                    $continua
                        ? 'Conferimos no portal a cada '.$conferente->intervaloVerificacaoSegundos()
                            .' segundos, inclusive fora do expediente, sem depender de e-mail. A fila pode acrescentar espera.'
                        : 'Perguntamos ao cartório sozinhos, a cada '
                        .$conferente->intervaloVerificacaoMinutos($feitas).' minutos de expediente. São até '
                        .$conferente->maxVerificacoes().' conferências no total.',
                ) : null,
                $this->etapaPedido(
                    'Prazo do cartório', $previsao, $fuso, $agora,
                    // Rótulo do relógio, não divisão por 60: o cartório publica prazo em dias para
                    // vários tipos, e "35 horas úteis" é a mesma espera que ninguém lê.
                    'Prazo dele: '.$expediente->rotuloPrazo($fonte->prazoEntregaMinutos()).', não nosso.',
                ),
                $this->etapaPedido(
                    'Devolvemos o valor', $limite, $fuso, $agora,
                    // "a partir de", não uma hora exata: este instante é um PISO. A desistência real
                    // é `tentativas >= maxVerificacoes()`, e cada reagendamento parte de `now()`
                    // (sempre ≥ o horário previsto), então o estorno acontece nesta data ou depois.
                    // Prometer a hora cravada seria prometer errado sobre dinheiro do cliente.
                    'Se não chegar até lá, o valor volta ao seu saldo sem você pedir, a partir desta data.',
                ),
            ]), 'iso'),
        ];
    }

    /**
     * Painel de espera das entregas por E-MAIL — a certidão que a origem manda quando quiser.
     *
     * 🔴 Nasceu do pior banner do produto: "Pedido em andamento — aguardando emissão", sem data
     * nenhuma, num pedido de **30 dias**. Espera cega em prazo longo é a que mais gera abandono e
     * ticket: quem pagou e não vê horizonte conclui que travou. Aqui tudo é data concreta —
     * quando pedimos, quando protocolamos no órgão, até quando ele tem para emitir e a partir de
     * quando o valor volta sozinho.
     *
     * 🔴 A previsão sai do PEDIDO (`proxima_verificacao_em`), não de `prazo + hoje`: é o mesmo
     * instante em que o sweep desiste e estorna, e ele **anda** quando o operador protocola (o
     * prazo do art. 12 conta do requerimento, não da compra). Recalcular aqui faria a tela
     * prometer uma data e o motor devolver o dinheiro em outra.
     */
    private function acompanhamentoEntregaEmail(
        \App\Services\Consultas\Contracts\FonteEntregaEmail $fonte,
        string $chave,
        array $d,
        ConsultaResultado $resultado,
    ): ?array {
        $pedido = $this->pedidoDoLote($resultado, $chave);

        $pedidoEm = $this->instante($pedido?->solicitado_em)
            ?? $this->instante($d['consultado_em'] ?? null)
            ?? $this->instante($resultado->consultado_em);

        if ($pedidoEm === null) {
            return null;
        }

        $agora = \Carbon\CarbonImmutable::now();
        $fuso = 'America/Sao_Paulo';

        // O limite REAL do pedido. Sem pedido em banco (lote antigo), cai no prazo publicado da
        // fonte — pior aproximação, mas nunca uma data inventada mais curta que a do motor.
        $limite = $this->instante($pedido?->proxima_verificacao_em)
            ?? $pedidoEm->addDays(max(1, $fonte->prazoEmailDias()));

        $correlacao = (array) ($pedido?->correlacao ?? []);
        $atendimentoTjgo = $fonte instanceof \App\Services\Consultas\Fontes\Advocacia\TjgoCertidaoAssistidaFonte;
        $prazoCotado = (int) ($correlacao['orcamento']['prazo_dias'] ?? $fonte->prazoEmailDias());
        $protocoloEm = $this->instante($correlacao['protocolado_em'] ?? null);
        $protocolo = trim((string) ($correlacao['protocolo'] ?? ''));
        // Protocolo interno (`AS-…`) é nosso número de fila, não o do órgão: exibi-lo como
        // "protocolo no órgão" faria o cliente citá-lo num balcão que nunca ouviu falar dele.
        $protocoloOrgao = $protocoloEm !== null && $protocolo !== '' && ! str_starts_with($protocolo, 'AS-')
            ? $protocolo
            : null;

        $sigla = $this->siglaDoOrgao($chave);
        $doOrgao = $sigla !== null ? 'do '.$sigla : 'da origem';
        $noOrgao = $sigla !== null ? 'no '.$sigla : 'na origem';

        $eventos = $this->emOrdem(array_filter([
            $limite->isFuture() ? [
                'em' => $limite->toIso8601String(),
                'rotulo' => $atendimentoTjgo ? 'Previsão do atendimento' : 'Prazo '.$doOrgao.' termina em',
                'nota' => 'Avisamos assim que o documento sair, e se não sair, o valor volta sozinho.',
            ] : null,
        ]), 'em');

        foreach ($eventos as $i => $evento) {
            $eventos[$i]['desde'] = $pedidoEm->toIso8601String();
        }

        $total = max(1, $limite->getTimestamp() - $pedidoEm->getTimestamp());
        $corrido = max(0, min($total, $agora->getTimestamp() - $pedidoEm->getTimestamp()));
        $progresso = (int) round($corrido / $total * 100);

        return [
            'protocolo' => $protocoloOrgao,
            'previsao_label' => $limite->setTimezone($fuso)->format('d/m/Y'),
            // Origem sem balcão de horário: não existe "aberto" nem "fechado" para anunciar, e
            // inventar o par faria o cliente esperar o expediente de uma caixa de e-mail.
            'expediente_label' => '',
            'fuso' => $fuso,
            'progresso' => $progresso,
            'prazo_de_label' => $doOrgao,
            // A barra deste painel mede o PRAZO consumido, não a distância até o próximo evento:
            // com um marco só, "quanto falta para o único marco" e "quanto do prazo já correu" são
            // a mesma coisa — e o número que o cliente quer é o segundo.
            'barra_inicial' => max(3, $progresso),
            'contador_inicial' => $eventos === []
                ? null
                : $this->contagem(\Carbon\CarbonImmutable::parse($eventos[0]['em'])->getTimestamp() - $agora->getTimestamp()),
            'prazo_vencido' => $limite->isPast(),
            'eventos' => $eventos,
            'linha' => $this->emOrdem(array_filter([
                $this->etapaPedido(
                    'Pedido recebido', $pedidoEm, $fuso, $agora,
                    'Pago e registrado. Não é preciso pedir de novo.',
                ),
                $protocoloEm !== null ? $this->etapaPedido(
                    'Protocolado '.$noOrgao, $protocoloEm, $fuso, $agora,
                    $atendimentoTjgo
                        ? 'Protocolo conferido; permanece a previsão aceita no orçamento.'
                        : ($protocoloOrgao !== null
                            ? 'Protocolo '.$protocoloOrgao.', é a partir daqui que o prazo do órgão corre.'
                            : 'É a partir daqui que o prazo do órgão corre.'),
                ) : null,
                // 🔴 Prazo e devolução são o MESMO instante nesta trilha (o sweep falha o pedido na
                // deadline), então são UMA etapa. Duas linhas com a mesma data leem como bug e
                // gastam a atenção que o cliente tem para a única data que importa.
                $this->etapaPedido(
                    $atendimentoTjgo ? 'Previsão do atendimento' : 'Prazo '.$doOrgao, $limite, $fuso, $agora,
                    ($atendimentoTjgo
                        ? 'Estimativa de '.$prazoCotado.' dias corridos aceita no orçamento, sujeita à análise do TJGO. '
                        : 'Prazo de '.$fonte->prazoEmailDias().' dias do próprio órgão, não nosso. ')
                        .'Se o documento não chegar até lá, o valor volta ao seu saldo sem você pedir.',
                ),
            ]), 'iso'),
        ];
    }

    /**
     * Sigla do órgão para caber nas frases da trilha ("Prazo do IEF-MG", "Protocolado no IEF-MG").
     * Sai da mesma tabela que a fita de consultas usa — sem ela a frase cai em "da origem", que é
     * verdadeiro em qualquer caso e não inventa nome de repartição.
     */
    private function siglaDoOrgao(string $chave): ?string
    {
        return self::siglas()[$chave] ?? self::SIGLAS_DADOS[$chave] ?? MetadadosFonte::sigla($chave);
    }

    /**
     * O mesmo painel de espera da certidão, com o relógio de PAREDE.
     *
     * A Pesquisa Prévia do ONR responde em cerca de um minuto e atende de madrugada: aqui não há
     * expediente para pausar o prazo, não há conferência paga para racionar e o cliente não espera
     * horas — espera minutos. O que sobrevive do painel original é o que responde às perguntas de
     * quem já pagou: está andando, quando exatamente, e o que acontece se não chegar.
     *
     * 🔴 A promessa de devolução aqui não é enfeite: ela é cumprida por
     * `rpa:pesquisa-previa-entregar`, que estorna o cliente quando o prazo vence. Mexer no
     * `prazo_devolucao_minutos` do config muda as duas coisas juntas — a data na tela e o estorno.
     */
    private function acompanhamentoRelogio(\App\Services\Consultas\Contracts\FonteEsperaCurta $fonte, array $d): ?array
    {
        $protocolado = $this->instante($d['consultado_em'] ?? null);
        $previsao = $this->instante($d['previsao_entrega_em'] ?? null);

        if ($protocolado === null || $previsao === null) {
            return null;
        }

        $agora = \Carbon\CarbonImmutable::now();
        // Mesmo fuso de exibição do painel da certidão (`ExpedienteCartorio::timezone`): o cliente lê
        // os dois cards na mesma tela, e horário em fuso diferente entre eles é bug de leitura.
        $fuso = 'America/Sao_Paulo';
        $limite = $protocolado->addMinutes(max(1, (int) config('rpa.onr.prazo_devolucao_minutos', 60)));

        // A varredura roda de minuto em minuto: a próxima é o próximo minuto cheio. Prometer isso é
        // honesto e é o marco que faz o contador andar quando a previsão já passou — sem ele, um
        // pedido atrasado mostraria um contador zerado, que lê como abandonado.
        $proxima = $agora->addMinute()->startOfMinute();

        $eventos = $this->emOrdem(array_filter([
            [
                'em' => $proxima->toIso8601String(),
                'rotulo' => 'Próxima conferência automática em',
                'nota' => 'Perguntamos ao serviço de registro de imóveis sozinhos, a cada minuto, você não precisa fazer nada.',
            ],
            $previsao->isFuture() ? [
                'em' => $previsao->toIso8601String(),
                'rotulo' => 'Resultado previsto para',
                'nota' => 'A varredura do estado costuma responder bem antes disso.',
            ] : null,
            $limite->isFuture() ? [
                'em' => $limite->toIso8601String(),
                'rotulo' => 'Devolução automática do valor a partir de',
                'nota' => 'Se não chegar até lá, o valor volta ao seu saldo sozinho.',
            ] : null,
        ]), 'em');

        $anterior = $protocolado;
        foreach ($eventos as $i => $evento) {
            $eventos[$i]['desde'] = $anterior->toIso8601String();
            $anterior = \Carbon\CarbonImmutable::parse($evento['em']);
        }

        $barraInicial = 3;
        if ($eventos !== []) {
            $ini = \Carbon\CarbonImmutable::parse($eventos[0]['desde'])->getTimestamp();
            $fim = \Carbon\CarbonImmutable::parse($eventos[0]['em'])->getTimestamp();
            $barraInicial = $fim > $ini
                ? (int) min(100, max(3, round(($agora->getTimestamp() - $ini) / ($fim - $ini) * 100)))
                : 100;
        }

        $totalEspera = max(1, $previsao->getTimestamp() - $protocolado->getTimestamp());
        $corrido = max(0, min($totalEspera, $agora->getTimestamp() - $protocolado->getTimestamp()));

        return [
            'protocolo' => $d['identificadores']['numero_pedido'] ?? null,
            'previsao_label' => $previsao->setTimezone($fuso)->format('d/m/Y \à\s H\hi'),
            // Não existe "fechado" numa origem que responde de madrugada — e dizer que existe faria
            // o cliente esperar o dia amanhecer por um resultado que sai em um minuto.
            'aberto_agora' => true,
            'expediente_label' => 'o serviço de registro de imóveis responde 24 h por dia',
            'fuso' => $fuso,
            'progresso' => (int) round($corrido / $totalEspera * 100),
            'prazo_de_label' => 'do serviço de registro de imóveis',
            'barra_inicial' => $barraInicial,
            'contador_inicial' => $eventos === []
                ? null
                : $this->contagem(\Carbon\CarbonImmutable::parse($eventos[0]['em'])->getTimestamp() - $agora->getTimestamp()),
            'prazo_vencido' => $previsao->isPast(),
            'eventos' => $eventos,
            'linha' => $this->emOrdem(array_filter([
                $this->etapaPedido(
                    'Pedido protocolado', $protocolado, $fuso, $agora,
                    'Pago no serviço de registro de imóveis e registrado. Pedir de novo é outro emolumento.',
                ),
                $this->etapaPedido(
                    'Conferência automática', $proxima, $fuso, $agora,
                    'Perguntamos ao serviço de registro de imóveis a cada minuto até o resultado sair.',
                ),
                $this->etapaPedido(
                    'Resultado previsto', $previsao, $fuso, $agora,
                    'Prazo típico da origem: cerca de '.$fonte->prazoEntregaMinutos().' minutos.',
                ),
                $this->etapaPedido(
                    'Devolvemos o valor', $limite, $fuso, $agora,
                    'Se não chegar até lá, o valor volta ao seu saldo sem você pedir.',
                ),
            ]), 'iso'),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $itens
     * @return array<int, array<string, mixed>>
     */
    private function emOrdem(array $itens, string $campo): array
    {
        $itens = array_values($itens);
        usort($itens, fn ($a, $b) => strtotime((string) $a[$campo]) <=> strtotime((string) $b[$campo]));

        return $itens;
    }

    /**
     * Pedido de 2 etapas deste alvo, com o LOTE INTEIRO carregado de uma vez.
     *
     * 🔴 A busca era feita por linha. `blocos()` roda uma vez por documento da página, então um lote
     * de 20 alvos com certidão em fila fazia 20 `SELECT` em `certidao_pedidos` — N+1 clássico, e
     * ele cresce com a paginação, não com o dado. Uma consulta por lote, indexada em memória.
     *
     * O cache vive na INSTÂNCIA (o controller reusa o mesmo presenter para todas as linhas) e é
     * chaveado por lote: dois lotes na mesma requisição não se misturam.
     */
    private function pedidoDoLote(ConsultaResultado $resultado, string $chave): ?\App\Models\CertidaoPedido
    {
        $loteId = $resultado->consulta_lote_id;

        if ($loteId === null) {
            return null;
        }

        if (! array_key_exists($loteId, $this->pedidosPorLote)) {
            $this->pedidosPorLote[$loteId] = \App\Models\CertidaoPedido::query()
                ->where('consulta_lote_id', $loteId)
                ->orderBy('id')
                ->get()
                // `orderBy('id')` + sobrescrita = o ÚLTIMO pedido de cada alvo/tipo fica no mapa,
                // que é o que o `latest('id')` da versão por linha devolvia.
                ->keyBy(fn ($p) => $p->tipo.'|'.($p->participante_id ?? 'c'.$p->cliente_id));
        }

        $mapa = $this->pedidosPorLote[$loteId];

        return $mapa->get($chave.'|'.($resultado->participante_id ?? 'c'.$resultado->cliente_id));
    }

    /** @var array<int, \Illuminate\Support\Collection<string, \App\Models\CertidaoPedido>> */
    private array $pedidosPorLote = [];

    /**
     * Prazo publicado que a etapa 1 congelou neste pedido, em minutos úteis. `null` (pedido antigo,
     * anterior ao congelamento, ou cartório sem prazo na tabela) volta ao publicado em config.
     */
    private function prazoCongelado(?\App\Models\CertidaoPedido $pedido): ?int
    {
        $minutos = ((array) ($pedido?->alvo_contexto ?? []))['prazo_minutos'] ?? null;

        return is_numeric($minutos) ? (int) $minutos : null;
    }

    /**
     * Etapa "já conferimos N vezes", agregada.
     *
     * Agregada e não uma linha por conferência porque o histórico não é persistido: `certidao_pedidos`
     * guarda o CONTADOR (`tentativas`) e o instante da última mexida, não a lista. Guardar cada
     * conferência exigiria coluna nova — vale a pena quando alguém precisar auditar hora a hora;
     * para o cliente, "3 conferências, a última às 11h30" já responde "vocês estão olhando?".
     */
    private function etapaConferenciasFeitas(?\App\Models\CertidaoPedido $pedido, ?int $teto, string $fuso, \Carbon\CarbonImmutable $agora): ?array
    {
        $feitas = (int) ($pedido?->tentativas ?? 0);

        if ($pedido === null || $feitas < 1) {
            return null;
        }

        $ultima = $this->instante($pedido->updated_at);

        if ($ultima === null) {
            return null;
        }

        // O texto do último erro diz se foi "ainda em fila" (esperado) ou instabilidade (também
        // esperado, mas é outra história). Sem mensagem, não inventa motivo.
        $erro = (string) ($pedido->erro ?? '');
        $motivo = match (true) {
            $erro === '' => 'O cartório ainda não tinha o documento pronto.',
            (bool) preg_match('/em aberto|ainda est[áa] com o status/iu', $erro) => 'Resposta do cartório: o pedido ainda está em fila.',
            // O motor reteve um papel provisório (pedido #85: o recibo do pedido) — não é silêncio
            // da origem, e dizer "não respondeu" esconderia por que a espera continua.
            $erro === CertidaoPedidoService::ERRO_DOCUMENTO_PROVISORIO => 'O cartório liberou só um documento provisório, como o recibo do pedido, a certidão ainda não saiu.',
            default => 'A origem não respondeu com o documento; seguimos tentando.',
        };

        // "Restam N" é a outra metade da resposta: sem ela o cliente vê o trabalho acontecendo mas
        // não sabe se tem fim — e é o fim (a devolução automática) que tira a ansiedade.
        if ($teto === null) {
            $motivo .= ' Seguimos conferindo até o fim da janela de acompanhamento.';
        } else {
            $restam = max(0, $teto - $feitas);
            $motivo .= $restam > 0
                ? ' Restam até '.$restam.' conferências antes da devolução automática.'
                : ' Foi a última conferência da janela.';
        }

        return array_merge($this->etapaPedido(
            'Já conferimos '.$feitas.'×'.($teto === null ? '' : ' de até '.$teto),
            $ultima, $fuso, $agora, $motivo,
        ), [
            // `feito` fixo: isto JÁ aconteceu, por definição. Derivar de `isPast()` faria a
            // conferência recém-terminada aparecer como "futuro" no segundo em que termina.
            'estado' => 'feito',
            // Única etapa passada que mantém a explicação à vista: nas outras a nota vira ruído,
            // aqui ela É a informação — o que o cartório respondeu na última vez.
            'nota_em_feito' => true,
        ]);
    }

    /**
     * Mesma forma do contador em JS (`formatar()` do partial): dias só quando existem, senão
     * `HhMMmSSs`. As duas implementações precisam bater — o primeiro quadro é servidor, os
     * seguintes são navegador, e um pulo de formato entre eles lê como defeito.
     */
    private function contagem(int $segundos): string
    {
        $s = max(0, $segundos);
        $d = intdiv($s, 86400);
        $s -= $d * 86400;
        $h = intdiv($s, 3600);
        $s -= $h * 3600;
        $m = intdiv($s, 60);
        $s -= $m * 60;
        $pad = fn (int $n) => str_pad((string) $n, 2, '0', STR_PAD_LEFT);

        return match (true) {
            $d > 0 => $d.'d '.$pad($h).'h '.$pad($m).'m',
            $h > 0 => $h.'h '.$pad($m).'m '.$pad($s).'s',
            default => $m.'m '.$pad($s).'s',
        };
    }

    /** @return array{label: string, nota: string, quando: string, iso: string, estado: string} */
    private function etapaPedido(string $label, \Carbon\CarbonImmutable $em, string $fuso, \Carbon\CarbonImmutable $agora, string $nota = ''): array
    {
        $local = $em->setTimezone($fuso);
        $hoje = $agora->setTimezone($fuso);

        return [
            'label' => $label,
            'nota' => $nota,
            // "hoje/amanhã" em vez de data crua: o cliente lê a trilha para saber se é hoje. Fora
            // disso, o dia da semana entra porque "17/08" não diz sozinho que é uma segunda — e é
            // o fim de semana no meio que explica por que a data está tão longe.
            // Dia por índice, não `isoFormat('ddd')`: o locale da app é `en` e saía "Mon 17/08".
            'quando' => match (true) {
                $local->isSameDay($hoje) => 'hoje, '.$local->format('H\hi'),
                $local->isSameDay($hoje->addDay()) => 'amanhã, '.$local->format('H\hi'),
                default => (['seg', 'ter', 'qua', 'qui', 'sex', 'sáb', 'dom'][$local->dayOfWeekIso - 1] ?? '')
                    .' '.$local->format('d/m, H\hi'),
            },
            'iso' => $em->toIso8601String(),
            'estado' => $em->isPast() ? 'feito' : 'futuro',
        ];
    }

    private function instante(mixed $valor): ?\Carbon\CarbonImmutable
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        try {
            return \Carbon\CarbonImmutable::parse($valor);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Previsão de entrega de documento que ficou PAGO e em fila na origem: só a DATA.
     *
     * Só aparece enquanto o pedido está em emissão: depois de entregue vira ruído, e num pedido que
     * falhou seria promessa sobre algo que não vem mais. O horário é o do CARTÓRIO, que é o relógio
     * da promessa — mostrar em UTC diria 16h sobre um prazo que vence às 13h.
     *
     * 🔴 Aqui é SÓ a data de propósito. Este método já montou três variantes ricas ("faltam 3h20 de
     * expediente", "cartório fechado agora, abre 09h00") que o painel de acompanhamento sobrescrevia
     * logo adiante — trabalho jogado fora a cada render, e uma segunda implementação da mesma regra
     * de expediente para manter em dia. O contexto mora no painel, que tem espaço para ele.
     */
    private function previsaoEntrega(string $chave, array $d): ?string
    {
        if (($d['status_consulta'] ?? null) !== 'EM_EMISSAO') {
            return null;
        }

        $iso = trim((string) ($d['previsao_entrega_em'] ?? ''));
        if ($iso === '') {
            return null;
        }

        $fonte = app(FonteRegistry::class)->get($chave);
        // Fuso vem do relógio da origem, não de um literal repetido pela quarta vez.
        $fuso = $fonte instanceof \App\Services\Consultas\Contracts\FonteEntregaEmHorasUteis
            ? \App\Services\Consultas\Cartorio\ExpedienteCartorio::de($fonte->expediente())->timezone()
            : (new \App\Services\Consultas\Cartorio\ExpedienteCartorio)->timezone();

        try {
            return \Carbon\CarbonImmutable::parse($iso)->setTimezone($fuso)->format('d/m/Y \\à\\s H\\hi');
        } catch (\Throwable) {
            return null;
        }
    }

    /** Ficha da parcela: preserva o registro informado e as máscaras da origem. */
    private function blocoSigefDetalhes(array $d, int|string|null $resultadoId): array
    {
        $registro = $this->texto($d['registro_situacao'] ?? null)
            ?? match ($d['registro_confirmado'] ?? null) {
                true => 'Confirmado',
                false => 'Não confirmado',
                default => null,
            };
        $detentores = array_values(array_filter(array_map(fn ($p) => is_array($p)
            ? $this->camposEmLinha(['Nome' => $p['nome'] ?? null, 'CPF/CNPJ' => $p['cpf_cnpj'] ?? null])
            : '', (array) ($d['detentores'] ?? []))));
        $bloco = $this->bloco('sigef_detalhes_parcela', $this->nomeFonte('sigef_detalhes_parcela'), null, [
            $this->item('Situação informada', $d['status'] ?? null),
            $this->item('Denominação da parcela', $d['denominacao'] ?? null),
            $this->item('Código da parcela', $d['codigo_parcela'] ?? null),
            $this->item('Área da parcela', $this->comUnidade($d['area'] ?? null, 'ha')),
            $this->item('Situação da parcela', $d['situacao_parcela'] ?? null),
            $this->item('Matrícula', $d['matricula'] ?? null),
            $this->item('Situação do registro', $registro),
            $this->item('Cartório', $d['cartorio'] ?? null),
            $this->item('CNS', $d['cns'] ?? null),
            $this->item('Município', $d['municipio'] ?? null),
            $this->item('UF', $d['uf'] ?? null),
            $this->item('Natureza', $d['natureza'] ?? null),
            $this->item('Código do imóvel no SNCR', $d['codigo_imovel'] ?? null),
            $this->item('Entrada no SIGEF', $d['data_entrada'] ?? null),
            $this->item('Responsável técnico', $d['responsavel_tecnico'] ?? null),
            $this->item('Documento do responsável técnico', $d['documento_rt'] ?? null),
        ], $detentores !== [] ? [$this->lista('Detentores informados pelo SIGEF', $detentores)] : [],
            $d['mensagem'] ?? null, $this->comprovanteUrl($resultadoId, 'sigef_detalhes_parcela', $d),
            'A certificação do georreferenciamento não comprova propriedade. A ficha consulta o código da parcela; não confirma o vínculo com o CPF/CNPJ usado no lote.');
        $bloco['status_consulta'] = $d['status_consulta'] ?? null;
        $bloco['status_fonte'] = $d['status'] ?? null;

        return $bloco;
    }

    private function blocoFonteDados(
        string $chave,
        array $d,
        int|string|null $resultadoId = null,
        ?ConsultaResultado $resultado = null,
    ): array {
        $identificadores = (array) ($d['identificadores'] ?? []);
        $dados = (array) ($d['dados'] ?? []);
        $endereco = (array) ($dados['endereco'] ?? []);
        // `documentos` é um MAPA (autenticidade, ficha_emitida, datahora), não lista de registros:
        // tratá-lo como lista jogava os 3 valores soltos e sem rótulo numa seção "Documentos"
        // ("296974469 / Sim / 30/07/2026 02:31:42"). Viram itens rotulados.
        $documentos = (array) ($d['documentos'] ?? []);
        $status = match ($d['status_consulta'] ?? null) {
            'SUCESSO' => 'Consulta concluída',
            'EM_EMISSAO' => 'Aguardando emissão pelo cartório',
            // "Cadastro não encontrado" não descreve uma busca de imóveis: a varredura RODOU, em
            // centenas de cartórios, e o que faltou foi matrícula — não cadastro do alvo.
            'NAO_ENCONTRADO' => $chave === 'pesquisa_previa_bens'
                ? 'Nenhuma matrícula encontrada'
                : 'Cadastro não encontrado',
            'INDETERMINADO' => 'Resultado indeterminado',
            'INDISPONIVEL' => 'Indisponível',
            default => $d['status_consulta'] ?? null,
        };

        $itens = [
            $this->item('Status da consulta', $status),
            $this->item('CCM', $identificadores['ccm'] ?? null),
            $this->item('CCM normalizado', $identificadores['ccm_normalizado'] ?? null),
            $this->item('CCM centralizador', $identificadores['ccm_centralizador'] ?? null),
            // Máscara pela fonte única (`Cnpj`/`Cpf`): parte das origens manda formatado e parte
            // manda 14 dígitos crus (SIVISA), e o card exibia os dois jeitos lado a lado. Ambos os
            // helpers devolvem o valor original quando não reconhecem o tamanho.
            $this->item('CNPJ', ($v = trim((string) ($identificadores['cnpj'] ?? ''))) !== '' ? \App\Support\Cnpj::formatar($v) : null),
            $this->item('CPF', ($v = trim((string) ($identificadores['cpf'] ?? ''))) !== '' ? \App\Support\Cpf::formatar($v) : null),
            $this->item('IPTU', $identificadores['iptu_numero'] ?? null),
            // Valor Venal de Referência da Prefeitura de SP: é a base do ITBI, não o preço de
            // mercado nem o valor venal do IPTU. Sem estas duas linhas o card saía com endereço e
            // mais nada — e o valor É a consulta (medido no smoke de 2026-08-31).
            $this->item('SQL do imóvel', $identificadores['sql'] ?? null),
            $this->item(
                'Valor venal de referência (ITBI)',
                ($v = trim((string) ($dados['valor_referencia'] ?? ''))) !== '' ? 'R$ '.$v : null,
            ),
            // Identidade ANTES dos atributos: `Razão social`/`Nome fantasia` foram acrescentadas no
            // fim da lista e por isso caíam depois de situação, licença e atividade — na SIVISA o
            // nome da empresa era o 6º campo do card.
            $this->item('Nome', $dados['nome'] ?? $identificadores['nome'] ?? null),
            $this->item('Razão social', $identificadores['razao_social'] ?? null),
            $this->item('Nome fantasia', $identificadores['nome_fantasia'] ?? null),
            // JUCESP: identificação e dados societários da ficha.
            $this->item('NIRE', $identificadores['nire'] ?? null),
            $this->item('Inscrição estadual', $identificadores['inscricao_estadual'] ?? null),
            $this->item('Tipo societário', $dados['tipo_societario'] ?? null),
            $this->item('Objeto social', $dados['objeto_social'] ?? null),
            $this->item('Capital social', $this->valorMonetario($dados['capital'] ?? null)),
            $this->item('Constituição', $dados['data_constituicao'] ?? null),
            $this->item('Sócios', $dados['total_participantes'] ?? null),
            $this->item('Empresas encontradas', $dados['total_empresas'] ?? null),
            // ANVISA (AFE) e AVCB do endereço.
            $this->item('Autorizações', $dados['total_autorizacoes'] ?? null),
            $this->item(
                'Possui autorização ativa',
                array_key_exists('possui_autorizacao_ativa', $dados)
                    ? $this->simNao($dados['possui_autorizacao_ativa'])
                    : null,
            ),
            // Situação fiscal do imóvel (07/12/2026): chaves próprias, para não herdar o rótulo
            // "Situação cadastral" da linha genérica `situacao`.
            $this->item('Inscrição do imóvel', $identificadores['inscricao_imobiliaria'] ?? null),
            $this->item('Situação fiscal', $dados['situacao_fiscal'] ?? null),
            $this->item('IPTU em aberto', $dados['total_iptu_em_aberto'] ?? null),
            $this->item('Dívida ativa', $dados['total_divida_ativa'] ?? null),
            // São Paulo sem login: há débito, mas a prefeitura não diz quanto.
            $this->item('Valores dos débitos', $dados['valores_debitos'] ?? null),
            $this->item('Licença nº', $identificadores['numero_licenca'] ?? null),
            $this->item('Tipo de licença', $identificadores['tipo_licenca'] ?? null),
            $this->item('Ocupação', $dados['ocupacao'] ?? null),
            // JUCESP ficha COMPLETA: o histórico é o produto, então os totais vêm antes do resto.
            $this->item('Atos arquivados', $dados['total_arquivamentos'] ?? null),
            $this->item('Último ato', $dados['ultimo_arquivamento'] ?? null),
            $this->item('Procuradores', $dados['total_procuradores'] ?? null),
            // SIVISA-SP: licença sanitária estadual. `situacao_licenca` é chave própria porque
            // `situacao` já está rotulada "Situação cadastral" (CCM) e licença não é cadastro.
            $this->item('Situação da licença', $dados['situacao_licenca'] ?? null),
            $this->item('Licença sanitária', $dados['licenca_sanitaria'] ?? null),
            $this->item('Atividade econômica', $dados['atividade_economica'] ?? null),
            $this->item('Vencimento', $dados['vencimento'] ?? null),
            $this->item(
                'Licença vencida',
                array_key_exists('licenca_vencida', $d) && $d['licenca_vencida'] !== null
                    ? $this->simNao($d['licenca_vencida'])
                    : null,
            ),
            $this->item('Observações', $dados['observacoes'] ?? null),
            // CAR — imóvel: o cadastro ambiental do polígono. `status_cadastro` é do CADASTRO
            // (Ativo/Pendente/Cancelado), não regularidade ambiental do titular — quem responde por
            // embargo e autuação é o `ibama_*`. Sem estas linhas o card saía só com a área
            // (medido no smoke de 2026-08-31, imóvel de Araçuaí/MG).
            $this->item('Município do imóvel', $dados['municipio'] ?? null),
            $this->item('Tipo de imóvel', $dados['tipo'] ?? null),
            $this->item('Situação do cadastro (CAR)', $dados['status_cadastro'] ?? null),
            $this->item('Vértices do polígono', $dados['coordenadas_total'] ?? null),
            // CAR — demonstrativo: as áreas ambientais são o motivo da consulta.
            $this->item('Condição do cadastro', $dados['condicao_cadastro'] ?? null),
            // Áreas em hectare, no formato brasileiro: a origem manda `817.4817`, que um leitor
            // daqui lê como "817 mil" (visto no render de 2026-07-30). Unidade explícita porque o
            // número sozinho não diz se é ha, m² ou alqueire.
            $this->item('Área do imóvel', $this->hectares($dados['area'] ?? null)),
            $this->item('Módulos fiscais', $this->numeroBr($dados['modulos_fiscais'] ?? null)),
            $this->item('APP', $this->hectares($dados['area_preservacao_permanente'] ?? null)),
            $this->item('APP: vegetação nativa', $this->hectares($dados['app_remanescente_vegetacao_nativa'] ?? null)),
            $this->item('APP: área consolidada', $this->hectares($dados['app_area_rural_consolidada'] ?? null)),
            $this->item('Área de uso restrito', $this->hectares($dados['area_uso_restrito'] ?? null)),
            $this->item('Reserva legal', $dados['reserva_legal_situacao'] ?? null),
            $this->item('Reserva legal mínima exigida', $this->hectares($dados['reserva_legal_minima'] ?? null)),
            $this->item('Reserva legal declarada', $this->hectares($dados['reserva_legal_declarada'] ?? null)),
            $this->item('Reserva legal proposta', $this->hectares($dados['reserva_legal_proposta'] ?? null)),
            $this->item('Reserva legal averbada', $this->hectares($dados['reserva_legal_averbada'] ?? null)),
            $this->item('Reserva legal não averbada', $this->hectares($dados['reserva_legal_nao_averbada'] ?? null)),
            // O sinal vira palavra no RÓTULO: a origem manda NEGATIVO para passivo (déficit), e
            // "-135,91" é ilegível para quem não conhece a convenção do SICAR.
            $this->item('Passivo de reserva legal', $this->passivoReservaLegal($dados['passivo_reserva_legal'] ?? null)),
            $this->item('Reserva legal a recompor', $this->hectares($dados['reserva_legal_recompor'] ?? null)),
            $this->item('APP a recompor', $this->hectares($dados['app_recompor'] ?? null)),
            $this->item('Vegetação nativa', $this->hectares($dados['solo_area_nativa'] ?? null)),
            $this->item('Área em uso', $this->hectares($dados['solo_area_uso'] ?? null)),
            $this->item('Servidão administrativa', $this->hectares($dados['solo_servidao_administrativa'] ?? null)),
            $this->item('Sobreposição com outros imóveis', $this->hectares($dados['sobreposicao_outros_imoveis'] ?? null)),
            $this->item('Sobreposição com terra indígena', $this->hectares($dados['sobreposicao_terra_indigena'] ?? null)),
            $this->item('Sobreposição com unidade de conservação', $this->hectares($dados['sobreposicao_unidade_conservacao'] ?? null)),
            $this->item('Sobreposição com assentamento', $this->hectares($dados['sobreposicao_assentamento'] ?? null)),
            $this->item('Restrições', $this->textoRegistro($dados['restricoes'] ?? null)),
            $this->item('Registro do CAR', $dados['registro_data'] ?? null),
            $this->item('Retificação', $dados['retificacao_data'] ?? null),
            $this->item('Análise', $dados['analise_data'] ?? null),
            // CAR pelo WFS do SICAR: as duas datas que a camada publica, com o nome que ela dá.
            $this->item('Criação no SICAR', $dados['criacao_data'] ?? null),
            $this->item('Atualização no SICAR', $dados['atualizacao_data'] ?? null),
            // SNCR/CCIR — o cadastro do IMÓVEL rural no INCRA. Nada aqui fala do titular: o CCIR
            // certifica o imóvel, e quem responde por regularidade de quem o detém é outra fonte.
            $this->item('Imóvel rural', $dados['denominacao_imovel'] ?? null),
            $this->item('Município da sede', $dados['municipio_sede'] ?? null),
            $this->item('UF do imóvel', $dados['uf'] ?? null),
            $this->item('Localização', $dados['localizacao_imovel'] ?? null),
            $this->item('Classificação fundiária', $dados['classificacao_fundiaria'] ?? null),
            // Área em hectares como a origem publica (formato brasileiro) — não reformatar: o
            // número vem do certificado e é o que o cliente confere contra o papel.
            $this->item('Área total', $this->comUnidade($dados['area_total_ha'] ?? null, 'ha')),
            // 🔴 `0,0000` num imóvel de 15 mil ha NÃO é falha de leitura: é o INCRA dizendo que
            // nada ali tem georreferenciamento certificado. Sem o rótulo próprio, o zero passaria
            // por área faltando.
            $this->item('Área certificada (georreferenciada)', $this->comUnidade($dados['area_certificada_ha'] ?? null, 'ha')),
            $this->item('Módulo fiscal', $this->comUnidade($dados['modulo_fiscal_ha'] ?? null, 'ha')),
            $this->item('Nº de módulos fiscais', $dados['numero_modulos_fiscais'] ?? null),
            $this->item('Módulo rural', $this->comUnidade($dados['modulo_rural_ha'] ?? null, 'ha')),
            $this->item('Nº de módulos rurais', $dados['numero_modulos_rurais'] ?? null),
            $this->item('Fração mínima de parcelamento', $this->comUnidade($dados['fracao_minima_parcelamento_ha'] ?? null, 'ha')),
            $this->item('Última declaração processada', $dados['ultima_declaracao'] ?? null),
            $this->item('Situação do CCIR', $dados['situacao_ccir'] ?? null),
            $this->item('Situação de pagamento', $dados['situacao_pagamento'] ?? null),
            $this->item('CCIR gerado em', $dados['data_geracao_ccir'] ?? null),
            $this->item('Lançamento', $dados['data_lancamento'] ?? null),
            $this->item('Vencimento da taxa', ($v = trim((string) ($dados['data_vencimento'] ?? ''))) !== '' && $v !== '-' ? $v : null),
            $this->item('Declarante', $dados['declarante_nome'] ?? null),
            $this->item('Documento do declarante', $dados['declarante_documento'] ?? null),
            $this->item('Pessoas relacionadas ao imóvel', $dados['total_pessoas_relacionadas'] ?? null),
            $this->item('Taxa de serviços cadastrais', $dados['taxa_valor_total'] ?? null),
            // Pesquisa Prévia do ONR — a conferência que só o cliente pode fazer: a origem diz QUEM
            // ela pesquisou, e nome ou documento divergentes invalidam a busca inteira. Ficavam só
            // no banco; na tela não havia como perceber.
            // 🔴 `$d`, não `$dados`: `$dados` é a SUB-array `$d['dados']` das fontes InfoSimples, e
            // esta fonte grava na raiz do bloco. Lendo do lugar errado os quatro campos saíam null
            // e o `item()` os descartava — o card ficava com dois itens e nenhum dado da pesquisa.
            $this->item('Buscado por (nome informado + documento)', $this->pesquisadoPrevia($d)),
            $this->item('UF pesquisada', $d['uf'] ?? null),
            $this->item('Ocorrência', $this->ocorrenciaPrevia($d)),
            // 🔴 O ALCANCE VAI PARA A TELA, não só para o PDF.
            //
            // No positivo a matrícula é o produto e o alcance é contexto. No NEGATIVO o alcance é o
            // produto inteiro: "nenhuma matrícula encontrada" sozinho não diz nada, e o cliente
            // teria de abrir o comprovante para descobrir que 328 cartórios foram varridos — ou
            // seja, para descobrir o que comprou.
            $this->item('Alcance da busca', $this->alcancePrevia($d)),
            // Resultado que a origem ainda não fechou não pode parecer definitivo na tela.
            $this->item('Situação', ($d['provisorio'] ?? false)
                ? 'PROVISÓRIA: a origem ainda tem cartório para retentar'
                : null),
            $this->item('Data da pesquisa', $this->dataHoraBr($d['data_pesquisa'] ?? null)),
            // ONR — cartório e matrícula do imóvel.
            $this->item('Cartório (CNS)', $identificadores['cns_serventia'] ?? null),
            $this->item('Matrículas', $this->textoRegistro($dados['matriculas'] ?? null)),
            $this->item('Certificado', $identificadores['numero_certificado'] ?? null),
            $this->item('Data do certificado', $dados['data_certificado'] ?? null),
            $this->item('Área (ha)', $dados['area_hectares'] ?? null),
            $this->item('Área (km²)', $dados['area_km2'] ?? null),
            $this->item('Condição', $dados['condicao'] ?? null),
            // Visualização de matrícula (RI Digital/ONR). `numero_pedido` é o protocolo do cartório:
            // é por ele que se reconcilia um emolumento pago, então precisa estar VISÍVEL no card,
            // não só no banco.
            $this->item('Protocolo do pedido', $identificadores['numero_pedido'] ?? null),
            // Documento PAGO e ainda na fila do cartório: sem uma data aqui o card fica em "Aguardando
            // emissão" por horas e o cliente lê como travado — ele acabou de pagar R$ 98,00 e não tem
            // como saber se o silêncio é normal. A previsão foi congelada no protocolo pela própria
            // fonte (em horas ÚTEIS), não é recalculada aqui.
            $this->item('Previsão de entrega', $this->previsaoEntrega($chave, $d)),
            // O monitor registral grava matrícula e cartório na RAIZ do bloco.
            $this->item('Matrícula', $identificadores['matricula'] ?? $d['matricula'] ?? null),
            $this->item('Cartório', $dados['cartorio'] ?? $d['cartorio'] ?? null),
            // Certidão de inteiro teor: o código de conferência da assinatura no ONR, extraído da
            // camada de texto do PDF. É a PROVA de fé pública, e é o que permite conferir o
            // documento sem abri-lo — quem recebe a certidão por fora (anexo de processo, e-mail
            // encaminhado) confere por este código. Vai com o endereço junto: número solto é
            // identificador que ninguém sabe usar.
            $this->item('Código de validação (serviço de registro de imóveis)', $this->codigoComValidador($identificadores)),
            // Só aparece quando o ONR CONFIRMOU o documento — nunca por inferência nossa. Sem
            // resposta da origem, a linha some em vez de afirmar autenticidade.
            $this->item('Autenticidade', $identificadores['autenticidade'] ?? null),
            // Emissão e validade vêm publicadas pela origem na mesma conferência. É o que permite
            // ao cliente saber até quando a certidão serve — antes, dado nenhum.
            $this->item('Emitida em', $d['emissao_data'] ?? null),
            $this->item('Válida até', $d['data_validade'] ?? null),
            // O card mostra o TOTAL e só. A quebra (quanto é emolumento do cartório, quanto é nossa
            // taxa) fica em `certidao_pedidos.alvo_contexto`, para nota e contabilidade — decisão
            // comercial de 2026-08-12, não esquecimento.
            $this->item('Total pago', $dados['total_pago'] ?? null),
            // SPU — imóvel da União.
            $this->item('RIP', $identificadores['rip'] ?? null),
            $this->item('Denominação da área', $identificadores['denominacao_area'] ?? null),
            $this->item('Processo', $identificadores['numero_processo'] ?? $dados['numero_processo'] ?? null),
            $this->item('Tipo de ocupação', $dados['tipo_ocupacao'] ?? null),
            $this->item('Natureza do terreno', $dados['natureza_terreno'] ?? null),
            $this->item('Tipo de terreno', $dados['tipo_terreno'] ?? null),
            $this->item('Conceituação', $dados['conceituacao'] ?? null),
            $this->item('Área total do terreno', $dados['area_terreno_total'] ?? null),
            $this->item('Área da União', $dados['area_terreno_uniao'] ?? null),
            $this->item('Fração', $dados['fracao_terreno'] ?? null),
            $this->item('Responsável', $dados['responsavel'] ?? null),
            $this->item($chave === 'imoveis_iptu' ? 'Imóveis no IPTU' : 'Imóveis da União', $dados['total_imoveis'] ?? null),
            $this->item('Situação da área', $dados['situacao_area'] ?? null),
            $this->item('Nome da área', $dados['nome_area'] ?? null),
            $this->item('Situação cadastral', $dados['situacao'] ?? null),
            $this->item('Pessoa jurídica', $dados['pessoa_juridica'] ?? null),
            $this->item('Cancelada', array_key_exists('cancelada', $dados) ? $this->simNao($dados['cancelada']) : null),
            $this->item('Atualização', $dados['atualizacao_data'] ?? null),
            $this->item('Cancelamento', $dados['cancelamento_data'] ?? null),
            $this->item('Início da atividade', $dados['inicio_data'] ?? null),
            $this->item('Inscrição', $dados['inscricao_data'] ?? null),
            $this->item('Telefone', $dados['telefone'] ?? null),
            $this->item('Tipo de unidade', $dados['tipo_unidade'] ?? null),
            ...$this->itensEndereco($endereco),
            // Comprovante da JUCESP: código de autenticidade para conferir a ficha na origem.
            $this->item('Autenticidade', $documentos['autenticidade'] ?? null),
            $this->item('Autenticado em', $documentos['autenticidade_datahora'] ?? null),
            $this->item('Emitido em', $documentos['data_emissao'] ?? null),
            // A origem manda ISO 8601 (`2026-07-30T15:52:00.000-03:00`) e o card exibia isso cru —
            // visto no render de 2026-07-30. Formata para o padrão brasileiro do resto da tela.
            $this->item('Consultado em', $this->dataHoraBr($d['consultado_em'] ?? null)),
        ];

        $listas = [];

        // Pesquisa Prévia do ONR: as matrículas achadas, uma por linha. É o que o cliente leva para
        // o passo seguinte — com matrícula + cartório + CNS em mãos ele pede a visualização ou a
        // certidão de inteiro teor. Sem o CNS, a serventia é um nome comprido que não endereça
        // pedido nenhum. As ressalvas vêm coladas na linha DAQUELE cartório: um achado vindo de
        // acervo incompleto vale menos que um achado de acervo íntegro, e o total somado na
        // cobertura não diz de qual dos dois se trata.
        $imoveisBrutos = array_values(array_filter(
            (array) ($d['imoveis'] ?? []),
            fn ($i) => is_array($i) && $i !== [],
        ));

        // 🔴 Só a EXIBIÇÃO tem teto (lote 1174: 1.810 matrículas = 6,4 MB de HTML em 13,8 s). O bloco
        // guarda tudo, a API lê o bloco, e a tela oferece a planilha com a lista inteira.
        $totalImoveis = count($imoveisBrutos);
        $cortada = $chave === 'pesquisa_previa_bens' && $totalImoveis > self::PREVIA_LINHAS_EXIBIDAS;
        if ($cortada) {
            $imoveisBrutos = array_slice($imoveisBrutos, 0, self::PREVIA_LINHAS_EXIBIDAS);
        }

        $imoveis = array_map(function ($i) {
            $i = (array) $i;
            $matricula = trim((string) ($i['matricula'] ?? ''));
            $cns = trim((string) ($i['cns'] ?? ''));
            $uf = trim((string) ($i['uf'] ?? ''));

            // A matrícula primeiro e sozinha antes do travessão: é o dado que o cliente copia para
            // pedir a certidão. O resto é endereçamento da serventia, e vem depois.
            $cartorio = $this->nomeCartorio((string) ($i['cartorio'] ?? ''), $uf);
            if ($cartorio !== '' && $uf !== '') {
                $cartorio .= '/'.$uf;
            }

            $ressalvas = array_filter([
                ($i['acervo_incompleto'] ?? false) ? 'acervo incompleto' : '',
                ($i['indisponivel'] ?? false) ? 'serventia indisponível na busca' : '',
            ]);

            return $this->camposEmLinha([
                'Matrícula' => $matricula,
                'Cartório' => $cartorio,
                // O CNS é o código que endereça o pedido no ONR — campo próprio, não sufixo do
                // nome do cartório.
                'CNS' => $cns,
                'Ressalva' => $ressalvas === [] ? null : '⚠ '.implode('; ', $ressalvas),
            ]);
        }, $imoveisBrutos);

        $lista = $this->lista($cortada
            ? 'Matrículas encontradas: primeiras '.count($imoveisBrutos).' de '.number_format($totalImoveis, 0, ',', '.')
            : 'Matrículas encontradas', $imoveis);

        if ($cortada && $resultado !== null) {
            $lista['planilha'] = [
                'url' => route('app.consulta.comprovante', ['resultado' => $resultado->getKey(), 'fonte' => $chave, 'planilha' => 1], false),
                'total' => $totalImoveis,
            ];
        }

        if ($lista['linhas'] !== []) {
            // Só na tela: sem o resultado não há alvo, e sem alvo não há para quem cotar. PDF e API
            // ignoram a chave — lá não existe botão. A contagem casada garante que a ação N é da
            // linha N (`lista()` descarta linha vazia).
            if ($chave === 'pesquisa_previa_bens' && $resultado !== null
                && count($lista['linhas']) === count($imoveisBrutos)) {
                $lista['acoes'] = $this->atalhosMatriculaPrevia($imoveisBrutos, $resultado);
            }

            $listas[] = $lista;
        }

        // Quadro societário da JUCESP: fica no topo porque é o motivo da consulta. Linha formatada
        // à mão — o textoRegistro() genérico serializava o registro inteiro ("cpf: ...; nome: ...;
        // assina: Sim; rg rne: ..."), ilegível justo no dado mais caro do card.
        $socios = array_values(array_filter(array_map(
            fn ($socio) => $this->linhaSocio($socio),
            (array) ($d['participantes'] ?? []),
        )));
        if ($socios !== []) {
            $listas[] = $this->lista('Quadro societário', $socios);
        }

        // Procuradores só existem na ficha COMPLETA. Mesmo shape do sócio, mesma linha formatada.
        $procuradores = array_values(array_filter(array_map(
            fn ($pessoa) => $this->linhaSocio($pessoa),
            (array) ($d['procuradores'] ?? []),
        )));
        if ($procuradores !== []) {
            $listas[] = $this->lista('Procuradores', $procuradores);
        }

        // Histórico de atos da Junta: o dado exclusivo da ficha completa. Linha própria porque
        // `textoRegistro()` serializaria os eventos aninhados num parágrafo ilegível.
        //
        // Ordenado AQUI, e não no normalizador: a origem entrega fora de ordem (visto no render de
        // 2026-07-31 — 2015, 2019, 2013), e uma linha do tempo que anda para trás se lê como tela
        // quebrada. Ordenar na exibição também conserta o que já está persistido.
        $atos = array_values(array_filter(array_map(
            fn ($ato) => $this->linhaArquivamento($ato),
            $this->arquivamentosOrdenados($d['arquivamentos'] ?? []),
        )));
        if ($atos !== []) {
            $listas[] = $this->lista('Histórico de atos na Junta', $atos);
        }

        // CCIR: uma linha por MATRÍCULA que compõe o imóvel. O `textoRegistro` genérico despejaria
        // "matricula: 4971; cartorio uf municipio: MS/SONORA; cns oficio: 61606; …" 28 vezes —
        // legível para quem escreveu o normalizador, não para quem vai pedir a certidão.
        $registrosCcir = array_values(array_filter(array_map(
            fn ($registro) => $this->linhaRegistroCcir($registro),
            (array) ($dados['registros'] ?? []),
        )));
        if ($registrosCcir !== []) {
            $listas[] = $this->lista('Matrículas que compõem o imóvel', $registrosCcir);
        }

        foreach ([
            'cnaes' => 'Atividades econômicas',
            'tributos' => 'Tributos municipais',
            // CCIR: quem o INCRA registra como detentor, com a fração de detenção.
            'titulares' => 'Titulares no cadastro do INCRA',
            // Busca inversa: cada linha é uma empresa e, na prática, um alvo em potencial.
            'empresas' => 'Empresas em que consta como sócio',
            // ANVISA: uma linha por autorização de funcionamento.
            'autorizacoes' => 'Autorizações de funcionamento',
            // SPU: um alvo pode ocupar vários imóveis da União — cada linha é um deles.
            'imoveis' => $chave === 'imoveis_iptu' ? 'Imóveis no IPTU' : 'Imóveis da União',
            'representantes' => 'Representantes',
            // Situação fiscal do imóvel: uma linha por exercício/tributo em aberto.
            'iptu_em_aberto' => 'IPTU em aberto',
            'divida_ativa' => 'Débitos em dívida ativa',
        ] as $campo => $titulo) {
            // A Pesquisa Prévia também usa `imoveis`, com outro significado (matrículas de cartório,
            // não bens da União) e já renderizada acima com rótulos próprios. Sem este desvio o
            // card mostrava a MESMA matrícula duas vezes, a segunda como despejo cru de campos
            // ("uf: SP; cns: 113498; ...") sob um título que fala de outro produto.
            if ($campo === 'imoveis' && $chave === 'pesquisa_previa_bens') {
                continue;
            }

            $linhas = array_values(array_filter(array_map(
                fn ($item) => $this->textoRegistro($campo === 'imoveis' && is_array($item) ? $this->comEnderecoSeparado($item) : $item),
                (array) (in_array($campo, ['empresas', 'autorizacoes', 'imoveis'], true)
                    ? ($d[$campo] ?? [])
                    : ($dados[$campo] ?? [])),
            )));
            if ($linhas !== []) {
                $listas[] = $this->lista($titulo, $linhas);
            }
        }

        $fonteComFicha = match ($chave) {
            'ambiental_documento' => new \App\Services\Consultas\Fontes\Advocacia\AmbientalDocumentoFonte,
            'cib_imovel' => new \App\Services\Consultas\Fontes\Advocacia\CibImovelFonte,
            'valor_imovel_vendas' => new \App\Services\Consultas\Fontes\Advocacia\ValorImovelVendasFonte,
            'mapa_propriedade' => new \App\Services\Consultas\Fontes\Advocacia\MapaPropriedadeFonte,
            default => null,
        };
        foreach ($fonteComFicha?->fichasComprovante($d) ?? [] as $secao) {
            foreach ($secao['itens'] as $item) {
                $itens[] = $this->item($item['rotulo'], $item['valor'], $item['nota'] ?? null);
            }
            foreach ($secao['listas'] as $lista) {
                $listas[] = $this->lista($secao['titulo'], $lista['linhas'] ?: [$secao['meta']]);
            }
        }

        $bloco = $this->bloco(
            $chave,
            $this->nomeFonte($chave),
            null,
            $itens,
            $listas,
            $d['mensagem'] ?? null,
            $this->comprovanteUrl($resultadoId, $chave, $d),
            self::NOTA_FONTE_DADOS[$chave] ?? null,
        );

        // Estado legível por máquina, para a Análise da Consulta poder contar a fonte de dado sem
        // reinterpretar o texto do item "Status da consulta".
        $bloco['status_consulta'] = $d['status_consulta'] ?? null;

        // JUCESP: a busca por CNPJ devolve NIREs, não a ficha. A emissão é 2ª chamada paga.
        $emissao = $this->ofertaFichaJucesp($chave, $d, $resultadoId);
        if ($emissao !== null) {
            $bloco['emissao_ficha'] = $emissao;
        }

        // Documento pago e em fila: o card ganha linha do tempo e contador em vez de um "aguardando"
        // mudo. Só com `$resultado` — a próxima conferência vive no `certidao_pedidos`.
        if ($resultado !== null && ($d['status_consulta'] ?? null) === 'EM_EMISSAO') {
            $acompanhamento = $this->acompanhamentoPedido($chave, $d, $resultado);

            if ($acompanhamento !== null) {
                $bloco['acompanhamento'] = $acompanhamento;

                foreach ($bloco['itens'] as $i => $item) {
                    if (($item['label'] ?? null) === 'Previsão de entrega') {
                        $bloco['itens'][$i]['valor'] = $acompanhamento['previsao_label'];
                    }
                }
            }
        }

        return $bloco;
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Certidões (CND Federal/Estadual/Municipal, FGTS, CNDT)
    // ──────────────────────────────────────────────────────────────────────────

    private function blocoCertidao(
        string $chave,
        array $d,
        ?string $ufFallback = null,
        ?string $nota = null,
        int|string|null $resultadoId = null,
    ): array {
        $badge = CertidaoBadge::classificar($d, true);
        $trfUnificada = $this->badgeTrfUnificada($d);
        $badge = $trfUnificada ?? $badge;

        // CND Estadual/Municipal: a resposta pode vir sem UF — completa com a UF do alvo.
        $uf = trim((string) ($d['uf'] ?? '')) ?: (in_array($chave, ['cnd_estadual', 'cnd_estadual_propria', 'cnd_estadual_direta_mg', 'cnd_municipal', 'cnd_municipal_direta'], true) ? $ufFallback : null);

        // O `status` das certidões sem `tipo` é DERIVADO por nós de conseguiu_emitir=false
        // ("Positiva") — quando a classificação é INDETERMINADA (nada foi emitido), exibir
        // "Positiva" engana; mostra o fato real: a fonte não emitiu online.
        // "Sem emissão online" é vocabulário de certidão FISCAL (a fonte recusou emitir pela
        // internet, e há algo que o contribuinte resolve). Na certidão JUDICIAL de 2 etapas o fato é
        // outro: o tribunal não concluiu um pedido nosso, e não há nada do lado do usuário —
        // trocado após ler o card renderizado em 2026-07-31, onde era a PRIMEIRA linha do card.
        $situacaoInformada = ! empty($badge['indeterminado'])
            ? ($this->ehCertidaoDuasEtapas($chave) ? 'Não emitida pelo tribunal' : 'Sem emissão online')
            : ($d['status'] ?? null);

        // Na unificada por região a situação é a CONTAGEM, e o detalhe vai na tabela por TRF.
        if ($trfUnificada !== null) {
            $situacaoInformada = $trfUnificada['situacao'];
        }

        $itens = [
            $this->item('Situação informada', $situacaoInformada),
            $this->item('UF', $uf),
            $this->item('Município', $d['municipio'] ?? null),
            // Certidão do IMÓVEL: diz de qual imóvel é a certidão (só a `cnd_imovel_municipal` grava).
            $this->item('Inscrição do imóvel', $d['inscricao_imobiliaria'] ?? null),
            // Quem a certidão certifica. As certidões do PROVEDOR não trazem isto (o alvo já é o
            // que foi pedido), mas as de origem PRÓPRIA trazem — e é o que confirma, olhando o
            // card, que o documento emitido é do alvo certo e não de um homônimo.
            $this->item('Contribuinte', $d['contribuinte'] ?? null),
            $this->empregador($d),
            // Certidão de OBRA: o sujeito certificado é a obra, não quem consultou. Sem estas duas
            // linhas o card não diria DE QUAL obra ele fala — e quem consultou três no mesmo lote
            // não teria como distinguir os documentos. Só a `cnd_obra` traz os campos; nas demais
            // vêm nulos e `item()` os omite, como já faz com 'Contribuinte'.
            $this->item('CNO', $d['cno'] ?? null),
            $this->item('Aferição', $d['afericao'] ?? null),
            $this->item('Certidão nº', $d['certidao_codigo'] ?? null),
            // Fica ao lado do número porque é o par que VALIDA: com os dois, um terceiro confere o
            // documento no site do emissor. O número sozinho não abre a conferência.
            $this->item('Chave de autenticidade', $d['chave_autenticidade'] ?? null),
            // Origem própria (CNDT/TST): o endereço onde o número acima se confere. Só aparece
            // quando a fonte o forneceu ({@see \App\Services\Consultas\Contracts\FonteCodigoNoPdf}).
            $this->item('Conferir autenticidade', $d['validador_url'] ?? null),
            $this->item('Emissão', $d['emissao_data'] ?? null),
            $this->item('Validade', $d['data_validade'] ?? null),
        ];

        // ⚠️ `debitos_rfb`/`debitos_pgfn` são campos que SÓ a InfoSimples devolve — o PDF da Receita
        // não os separa. No caminho direto eles vêm nulos, e `item()` já omite nulo, então a linha
        // simplesmente não aparece em vez de mostrar um "—" sem sentido.
        if (in_array($chave, ['cnd_federal', 'cnd_federal_direta'], true)) {
            $itens[] = $this->item('Débitos RFB', $this->simNao($d['debitos_rfb'] ?? null));
            $itens[] = $this->item('Débitos PGFN', $this->simNao($d['debitos_pgfn'] ?? null));
        }

        // FGTS sem CRF emitido: a Caixa responde com DOIS vereditos (PGFN e FGTS) que podem
        // divergir — o caso comum é regular na PGFN e impedido na Caixa. `CrfFgtsFonte` lê os dois
        // do `620` parcial; sem estas linhas, "Situação informada: Sem emissão online" seria tudo
        // que o cliente veria de uma consulta que a origem de fato respondeu. Só aparecem quando a
        // fonte os leu (item() nulo é filtrado em bloco()).
        if ($chave === 'crf_fgts') {
            $itens[] = $this->item('Situação na PGFN', $d['situacao_pgfn'] ?? null);
            $itens[] = $this->item('Situação no FGTS', $d['situacao_fgts'] ?? null);
        }

        // Certidões CONSOLIDADAS (CGU CNC tipo1/tipo2 e TCU): a resposta é uma lista de bases
        // verificadas, não de apontamentos. Sem dizer QUAIS bases entraram e qual acusou, o
        // usuário vê um vermelho sem causa — o veredito é a conjunção delas.
        $listas = [];
        if (in_array($chave, ['cgu_cnc', 'cgu_cnc_agente_publico', 'certidao_tcu'], true)) {
            $itens[] = $this->item('Bases consultadas', $d['total_bases'] ?? null);

            foreach ([
                'bases_com_apontamento' => 'Bases com apontamento',
                'bases_nao_classificadas' => 'Bases sem resultado legível',
            ] as $campo => $rotulo) {
                $valores = array_values(array_filter((array) ($d[$campo] ?? [])));
                if ($valores !== []) {
                    $itens[] = $this->item($rotulo, implode(', ', array_map('strval', $valores)));
                }
            }

            // `registros` é o fallback dos resultados gravados ANTES da correção de 2026-07-29,
            // quando o TCU ainda era tratado como fonte de lista.
            $linhasBases = array_values(array_filter(array_map(
                fn ($base) => $this->textoRegistro($base),
                (array) ($d['bases_consultadas'] ?? $d['registros'] ?? []),
            )));
            if ($linhasBases !== []) {
                $listas[] = $this->lista('Bases verificadas pela certidão', $linhasBases);
            }
        }

        // CND Estadual recusada com o órgão da pendência impresso na página (SEF/SC, lote 947):
        // QUEM cobra e onde ver o débito/boleto. Sem isto o card dizia "possui débitos" sem dizer de quem.
        if ($chave === 'cnd_estadual' && ($pendencias = array_filter((array) ($d['pendencias'] ?? []), 'is_array')) !== []) {
            $listas[] = $this->lista('Órgãos com pendência', array_map(
                fn (array $p) => trim((string) ($p['orgao'] ?? '')).(trim((string) ($p['contato'] ?? '')) !== '' ? ' - '.trim((string) $p['contato']) : ''),
                array_values($pendencias),
            ));
        }

        // CEAT positiva: QUAIS ações. Os processos eram gravados e nunca exibidos — o card dizia
        // "Irregular" sem dizer do quê (lote 763, 2026-09-24). Por vara quando a origem manda a
        // vara (família PJe); senão a lista simples, que no TRT15 vem lida da própria certidão.
        if (in_array($chave, ['ceat_trt', 'ceat_trt_digital', 'ceat_trt_digital_direta', 'ceat_trt_direta'], true)) {
            $porVara = array_filter((array) ($d['processos_por_vara'] ?? []), 'is_array');

            if ($porVara !== []) {
                foreach ($porVara as $grupo) {
                    $vara = trim((string) ($grupo['vara'] ?? ''));
                    $listas[] = $this->lista($vara !== '' ? 'Processos: '.$vara : 'Processos encontrados', array_values(array_map('strval', (array) ($grupo['processos'] ?? []))));
                }
            } elseif (($numeros = array_values(array_filter(array_map('strval', (array) ($d['processos_cnpj'] ?? []))))) !== []) {
                $listas[] = $this->lista('Processos encontrados', $numeros);
            }

            $itens[] = $this->item('Processos encontrados', $d['total_processos'] ?? null);
        }

        // STJ positiva (caminho direto): mesmo padrão da CEAT — a contagem e QUAIS processos,
        // lidos do próprio PDF. Sem isto o card dizia "Irregular" e mandava abrir o anexo para
        // saber do quê (lote 785, 2026-09-28).
        if ($chave === 'certidao_stj_direta') {
            $itens[] = $this->item('Processos em trâmite', $d['quantidade_processos'] ?? null);

            if (($d['segredo_justica'] ?? false) === true) {
                $itens[] = $this->item('Segredo de justiça', 'Há processo(s) não identificados pelo STJ');
            }

            if (($numeros = array_values(array_filter(array_map('strval', (array) ($d['processos'] ?? []))))) !== []) {
                $listas[] = $this->lista('Processos encontrados', $numeros);
            }
        }

        // TRF3 positiva (caminho direto): a contagem e QUAIS processos (número · classe · situação ·
        // juízo · parte), lidos da própria certidão — mesmo padrão do STJ.
        if (in_array($chave, ['certidao_trf3_direta', 'certidao_trf3_criminal', 'certidao_trf3_eleitoral'], true)) {
            if (is_string($d['abrangencia'] ?? null)) {
                $itens[] = $this->item('Abrangência', $d['abrangencia']);
            }

            if (($processos = array_values(array_filter(array_map('strval', (array) ($d['processos'] ?? []))))) !== []) {
                $itens[] = $this->item($chave === 'certidao_trf3_criminal' ? 'Processos criminais' : 'Processos cíveis', count($processos));
                $listas[] = $this->lista('Processos encontrados', array_map(fn (string $l) => $this->linhaProcessoTrf3($l), $processos));
            }
        }

        // TRF6 (caminho direto): o que CADA metade do tribunal respondeu. A certidão de um portal não
        // abrange o outro, e é por esta linha que o cliente vê que o eproc também foi olhado.
        if (in_array($chave, ['certidao_trf6_civel_direta', 'certidao_trf6_criminal_direta', 'certidao_trf6_eleitoral'], true)) {
            $rotulos = ['negativa' => 'Nada consta', 'consta' => 'Há registro (certidão só por pedido de análise)', 'ilegivel' => 'Certidão ilegível', 'indisponivel' => 'Não respondeu'];
            foreach (array_filter((array) ($d['sistemas'] ?? []), 'is_array') as $sistema) {
                $situacao = (string) ($sistema['situacao'] ?? '');
                $numero = trim((string) ($sistema['numero'] ?? ''));
                $itens[] = $this->item(
                    'Sistema '.($sistema['sistema'] ?? '?'),
                    ($rotulos[$situacao] ?? $situacao).($numero !== '' ? " · nº {$numero}" : ''),
                );
            }
        }

        // MPF positiva (caminho direto): QUAIS procedimentos, com o ofício e o membro responsável,
        // lidos do próprio PDF — mesmo padrão do STJ.
        if ($chave === 'certidao_mpf_direta'
            && ($procedimentos = array_values(array_filter(array_map('strval', (array) ($d['procedimentos'] ?? []))))) !== []) {
            $itens[] = $this->item('Procedimentos em tramitação', count($procedimentos));
            $listas[] = $this->lista('Procedimentos encontrados', $procedimentos);
        }

        // MTE positiva (caminho direto): QUAIS processos de multa, com estabelecimento, situação e
        // capitulação, lidos do anexo do próprio PDF.
        if ($chave === 'mte_certidao_debitos_direta'
            && ($processos = array_values(array_filter(array_map('strval', (array) ($d['processos'] ?? []))))) !== []) {
            $itens[] = $this->item('Processos com débito', count($processos));
            $listas[] = $this->lista('Processos encontrados', $processos);
        }

        // MPT positiva (caminho direto): a regional e QUAIS procedimentos, lidos da própria certidão.
        if ($chave === 'certidao_mpt_direta') {
            if (is_int($d['prt'] ?? null)) {
                $itens[] = $this->item('Procuradoria Regional', 'PRT '.$d['prt'].'ª Região');
            }

            if (($procedimentos = array_values(array_filter(array_map('strval', (array) ($d['procedimentos'] ?? []))))) !== []) {
                $listas[] = $this->lista('Procedimentos encontrados', $procedimentos);
            }
        }

        // SPU — certidão de imóvel da União: os campos do imóvel não existem em nenhuma outra
        // certidão, e sem estes rótulos a linha sairia só com "Situação" num card pago.
        if ($chave === 'spu_certidao_imoveis') {
            foreach ([
                'rip' => 'RIP',
                'responsavel' => 'Responsável',
                'regime_utilizacao' => 'Regime de utilização',
                'natureza' => 'Natureza',
                'conceituacao' => 'Conceituação',
                'fracao_ideal' => 'Fração ideal',
                'area_total_terreno' => 'Área total do terreno',
                'area_total_uniao' => 'Área da União',
                'endereco' => 'Endereço',
            ] as $campo => $rotulo) {
                $itens[] = $this->item($rotulo, $d[$campo] ?? null);
            }
        }

        $mensagem = $d['mensagem'] ?? ($badge['motivo'] ?? null);
        // FGTS/Caixa não devolve a frase da certidão (só `situacao`); compõe uma linha-resumo
        // equivalente à das demais certidões, a partir do status + validade do CRF.
        if (! $mensagem && $chave === 'crf_fgts') {
            $mensagem = $this->resumoFgts($d, $badge);
        }

        // Certidão INDETERMINADA (fonte recusou a emissão online): a mensagem oficial é jurídica
        // e crua — a nota traduz o que significa, onde o contribuinte verifica e o que NÃO prova.
        if (! empty($badge['indeterminado'])) {
            $notaSemEmissao = $this->notaSemEmissao($chave, $uf);
            $nota = trim(($nota ? $nota.' ' : '').$notaSemEmissao) ?: null;
        }

        $bloco = $this->bloco(
            $chave,
            $this->tituloCertidao($chave, $uf),
            $badge,
            $itens,
            $listas,
            $mensagem,
            $this->comprovanteUrl($resultadoId, $chave, $d),
            $nota,
        );

        if ($trfUnificada !== null) {
            $bloco['regioes_trf'] = $this->regioesTrf($d);
            $bloco['itens'] = $this->numerosDaUnificada($bloco['itens'], $d);
        }

        return $bloco;
    }

    /**
     * Badge da Certidão Unificada do CJF lido POR REGIÃO — `null` para qualquer outra certidão.
     *
     * "Indeterminada" sozinho escondia que 3 de 5 regiões já tinham dito "nada consta" (lote 782,
     * 2026-09-28). O badge conta as regiões; a tabela do card diz qual é qual.
     *
     * @return array{label: string, hex: string, situacao: string}|null
     */
    private function badgeTrfUnificada(array $d): ?array
    {
        $regioes = array_values(array_filter((array) ($d['regioes'] ?? []), 'is_array'));

        if ($regioes === []) {
            return null;
        }

        $conta = fn (string $r) => count(array_filter($regioes, fn ($x) => ($x['resultado'] ?? null) === $r));
        $total = count($regioes);
        $consta = $conta(CertidaoTrfDiretaFonteBase::CONSTA);
        $nada = $conta(CertidaoTrfDiretaFonteBase::NADA_CONSTA);

        return match (true) {
            $consta > 0 => [
                'label' => 'Consta processo',
                'hex' => CertidaoBadge::HEX_IRREGULAR,
                'situacao' => "Constam processos em {$consta} de {$total} regiões",
            ],
            // O CJF não emitiu região nenhuma (recusa sem PDF, lote 786): não é "parcial", é recusa.
            $nada === 0 => [
                'label' => 'Não emitida',
                'hex' => CertidaoBadge::HEX_NEUTRO,
                'situacao' => 'O CJF não emitiu esta certidão pela internet em nenhuma região',
            ],
            $nada === $total => [
                'label' => 'Nada consta',
                'hex' => CertidaoBadge::HEX_REGULAR,
                'situacao' => "Nada consta nas {$total} regiões (TRF1 a TRF5)",
            ],
            default => [
                'label' => "Parcial ({$nada} de {$total})",
                'hex' => CertidaoBadge::HEX_INDETERMINADO,
                'situacao' => "Nada consta em {$nada} de {$total} regiões; ".($total - $nada).' sem certidão ainda',
            ],
        };
    }

    /**
     * "Certidão nº" com TODOS os números da unificada, não só o primeiro.
     *
     * Cada pedido ao CJF tem número próprio: depois de uma reconsulta o PDF junta dois (lote 782:
     * 4405094/2026 para TRF1 e TRF5, 4405115/2026 para o TRF3). Mostrar só o primeiro fazia parecer
     * que ele certificava as cinco regiões. Com mais de um, cada número leva as regiões que cobre.
     */
    private function numerosDaUnificada(array $itens, array $d): array
    {
        $porNumero = [];
        foreach ((array) ($d['regioes'] ?? []) as $r) {
            if (filled($r['certidao_codigo'] ?? null)) {
                $porNumero[$r['certidao_codigo']][] = $r['sigla'];
            }
        }

        if (count($porNumero) < 2) {
            return $itens;
        }

        $valor = implode(' · ', array_map(
            fn ($numero, $siglas) => $numero.' ('.CertidaoTrfDiretaFonteBase::enumerar($siglas).')',
            array_keys($porNumero),
            $porNumero,
        ));

        return array_map(
            fn ($i) => ($i['label'] ?? null) === 'Certidão nº' ? ['label' => 'Certidões nº'] + ['valor' => $valor] + $i : $i,
            $itens,
        );
    }

    /**
     * Uma linha por TRF para a tabela do card: estados cobertos, resultado com cor, certidão, e —
     * na região que faltou — quando o OficialData tenta de novo, ou onde pedir quando desistiu.
     *
     * @return list<array{sigla: string, ufs: string, rotulo: string, hex: string, detalhe: ?string, link: ?string}>
     */
    private function regioesTrf(array $d): array
    {
        $cobertura = \App\Services\Consultas\Fontes\Advocacia\CertidaoTrfFonteBase::coberturaPorRegiao();
        $complemento = (array) ($d['complemento'] ?? []);
        $proxima = $this->instante($complemento['proxima_em'] ?? null)?->setTimezone('America/Sao_Paulo');
        $pendente = ! empty($complemento['pendente']);

        $linhas = [];
        foreach ((array) ($d['regioes'] ?? []) as $r) {
            $sigla = (string) ($r['sigla'] ?? '');
            $ufs = implode(', ', array_column((array) ($cobertura[$sigla]['ufs'] ?? []), 'sigla'));

            [$rotulo, $hex, $detalhe, $link] = match ($r['resultado'] ?? null) {
                CertidaoTrfDiretaFonteBase::NADA_CONSTA => [
                    'Nada consta', CertidaoBadge::HEX_REGULAR,
                    filled($r['certidao_codigo'] ?? null) ? 'Certidão nº '.$r['certidao_codigo'] : null, null,
                ],
                CertidaoTrfDiretaFonteBase::CONSTA => [
                    'Consta processo', CertidaoBadge::HEX_IRREGULAR,
                    filled($r['certidao_codigo'] ?? null) ? 'Certidão nº '.$r['certidao_codigo'].', veja os processos no PDF' : 'Veja os processos no PDF', null,
                ],
                default => [
                    'Sem certidão', CertidaoBadge::HEX_INDETERMINADO,
                    $pendente
                        ? 'O CJF não gerou esta região. O OficialData pede de novo sozinho'
                            .($proxima !== null ? ' às '.$proxima->format('H:i').($proxima->isSameDay(now('America/Sao_Paulo')) ? '' : ' de '.$proxima->format('d/m')) : '')
                            .', sem custo.'
                        : 'O CJF não gerou esta região mesmo depois de novas tentativas. Ela pode ser pedida direto no site do tribunal.',
                    $pendente ? null : (CertidaoTrfDiretaFonteBase::SITE_DO_TRF[$sigla] ?? null),
                ],
            };

            $linhas[] = compact('sigla', 'ufs', 'rotulo', 'hex', 'detalhe', 'link');
        }

        return $linhas;
    }

    /** Linha-resumo do CRF FGTS (a Caixa não devolve frase pronta como as demais certidões). */
    private function resumoFgts(array $d, ?array $badge): ?string
    {
        if (($badge['label'] ?? null) === 'Regular') {
            $validade = $d['data_validade'] ?? null;

            return 'Empregador em situação regular perante o FGTS'
                .($validade ? ", Certificado de Regularidade (CRF) válido até {$validade}." : '.');
        }

        return 'Empregador sem Certificado de Regularidade do FGTS válido perante a Caixa.';
    }

    /**
     * Texto explicativo (retrátil) para a CND Federal quando o CNPJ consultado é uma filial:
     * a certidão federal (RFB/PGFN) é unificada por base e só emite para a matriz (regra da Receita).
     * Retorna null quando o alvo é matriz ou o documento não é um CNPJ completo.
     */
    private function notaMatrizFederal(ConsultaResultado $resultado): ?string
    {
        $cnpj = $resultado->participante?->documento ?: $resultado->cliente?->documento;
        if (! $cnpj) {
            return null;
        }

        // Indicador oficial (RFB) tem prioridade sobre a ORDEM do CNPJ — já vimos matriz real
        // fora de 0001 (ver lote #220), o que faria a ordem sozinha mostrar a nota errada.
        $matrizFilial = $resultado->getDado('matriz_filial');
        $ehFilial = $matrizFilial !== null ? $matrizFilial === 'filial' : Cnpj::ehFilial((string) $cnpj);
        if (! $ehFilial) {
            return null;
        }

        $matriz = Cnpj::formatar(Cnpj::matriz((string) $cnpj));

        return "A CND Federal foi emitida para o CNPJ da matriz ({$matriz}), não para a filial consultada. "
            .'É uma exigência da Receita Federal: a certidão de débitos federais (RFB/PGFN) é unificada por base de CNPJ '
            .'e só é emitida para a matriz, valendo para a empresa inteira (matriz e filiais). '
            .'Os demais dados desta consulta, cadastro, CND estadual/municipal, FGTS, SINTEGRA, referem-se ao CNPJ consultado.';
    }

    /**
     * Tradução didática do caso "Indeterminada — sem emissão": por que a fonte oficial recusou
     * a certidão online, onde o CONTRIBUINTE verifica o detalhe (que não é público) e o aviso de
     * que a recusa, sozinha, não comprova irregularidade. Complementa a mensagem oficial do órgão.
     * Pública porque o comprovante NOSSO do INDETERMINADO imprime o mesmo texto do card.
     */
    public function notaSemEmissao(string $chave, ?string $uf): string
    {
        $ufU = $uf ? strtoupper($uf) : null;

        return match ($chave) {
            // 🔴 A mensagem da SEFAZ é GENÉRICA: ela não diz a causa, e afirmar uma era inventar
            // fato sobre o consultado. Medido em 2026-08-25 (lote 382, SEFAZ-SP): um CNPJ de
            // agência de viagens (CNAE 7911-2 — serviço, sem ICMS, portanto sem inscrição estadual)
            // recebeu palavra por palavra o mesmo texto que um devedor recebe, e o card afirmava
            // "o sistema estadual acusa pendência". Do lado de fora as duas causas são
            // indistinguíveis, então a nota lista as duas e não escolhe nenhuma.
            'cnd_estadual' => 'O que isso significa: a própria SEFAZ'.($ufU ? "-{$ufU}" : '').' recusou a emissão '
                .'online e não publica o motivo, a mensagem é a mesma para causas diferentes. As duas comuns são: '
                .'pendência no estado (débito em aberto ou obrigação acessória, como declaração não entregue, em '
                .'qualquer estabelecimento, pois a regra considera matriz e filiais em conjunto); ou alvo sem '
                .'inscrição estadual ativa na UF, o caso de quem não é contribuinte de ICMS, como as empresas '
                .'de serviço, que não têm o que certificar ali. Qual das duas, só o contribuinte vê: '
                .$this->ondeVerificarEstadual($ufU)
                .' Sem certidão emitida, a recusa por si só não comprova irregularidade fiscal.',
            'cnd_municipal' => 'O que isso significa: a prefeitura não emitiu a certidão pela internet, pode haver pendência '
                .'ou situação cadastral municipal que exige verificação. O detalhe é restrito ao contribuinte, no portal da '
                .'prefeitura ou no atendimento presencial. Sem certidão emitida, a recusa por si só não comprova irregularidade fiscal.',
            'cnd_federal', 'cnd_federal_direta' => 'O que isso significa: a Receita Federal/PGFN não conseguiu emitir a certidão pela internet, '
                .'normalmente há pendência ou dados em análise que exigem verificação do próprio contribuinte, pelo e-CAC '
                .'(cav.receita.fazenda.gov.br) ou em uma unidade da RFB. Sem certidão emitida, a recusa por si só não comprova irregularidade fiscal.',
            'cnd_obra' => 'O que isso significa: a Receita Federal não emitiu a certidão DESTA OBRA pela internet, '
                .'costuma haver contribuição previdenciária da obra em aberto, aferição pendente ou dado do CNO em análise. '
                .'Quem resolve é o responsável pela obra, no e-CAC (cav.receita.fazenda.gov.br) ou numa unidade da RFB. '
                .'Sem certidão emitida, a recusa por si só não comprova débito da obra, e não diz nada sobre quem consultou.',
            'crf_fgts' => 'O que isso significa: a Caixa recusou a emissão do CRF FGTS pela internet, geralmente por constar '
                .'impedimento junto à Caixa e/ou à PGFN. O detalhe é restrito ao empregador, no Conectividade Social '
                .'(conectividadesocialv2.caixa.gov.br) ou no Regularize da PGFN (regularize.pgfn.gov.br). '
                .'Sem certidão emitida, a recusa por si só não comprova irregularidade fiscal.',
            default => $this->ehCertidaoDuasEtapas($chave)
                // Certidão JUDICIAL de 2 etapas: o texto fiscal genérico estava errado nos dois
                // sentidos (render conferido em 2026-07-31). Falava em "irregularidade FISCAL" numa
                // certidão de processos, e mandava o usuário ao "atendimento presencial" por um
                // problema que é do pedido, não dele — nada há para ele resolver no balcão. E,
                // desde o estorno, o valor VOLTA: omitir isso deixa o crédito aparecendo no extrato
                // sem explicação, que confunde mais que o silêncio anterior.
                ? 'O que isso significa: o tribunal não concluiu a emissão desta certidão. '
                    .'Não é uma resposta sobre o consultado, não afirma nem nega a existência de '
                    .'processos, e não há nada que você precise resolver. '
                    .'O valor foi devolvido ao seu saldo automaticamente. Você pode pedir de novo '
                    .'quando quiser.'
                : 'O que isso significa: a fonte oficial não emitiu a certidão pela internet. O detalhe do motivo é '
                    .'restrito ao próprio contribuinte, no portal do órgão ou no atendimento presencial. Sem certidão emitida, '
                    .'a recusa por si só não comprova irregularidade fiscal.',
        };
    }

    /**
     * Certidão pedida em 2 etapas (pedido → obter). Autoridade é o `FonteRegistry`, não uma lista
     * paralela: fonte nova de 2 etapas entra sozinha, sem ninguém lembrar de editar aqui.
     */
    private function ehCertidaoDuasEtapas(string $chave): bool
    {
        return app(FonteRegistry::class)->get($chave) instanceof \App\Services\Consultas\Contracts\FonteDuasEtapas;
    }

    /** Onde o contribuinte verifica o motivo da recusa estadual — orientação específica por UF quando conhecida. */
    private function ondeVerificarEstadual(?string $uf): string
    {
        return match ($uf) {
            'MS' => 'só o contribuinte logado no Portal e-Fazenda (efazenda.servicos.ms.gov.br) ou uma Agência Fazendária consegue vê-lo.',
            'SP' => 'só o contribuinte, no "Relatório de Pendências Fiscais" do portal da SEFAZ-SP (acesso com certificado digital), '
                .'consegue vê-lo, e a certidão pode ser pedida em papel pelo SIPET, com análise manual.',
            default => 'só o próprio contribuinte, no portal da SEFAZ (com login ou certificado digital) ou no atendimento presencial, consegue vê-lo.',
        };
    }

    private function tituloCertidao(string $chave, ?string $uf = null): string
    {
        // SEFAZ é estadual: mostrar a UF no título dá contexto imediato (ex.: "CND Estadual (SEFAZ-MS)").
        $sufixoUf = $uf ? '-'.strtoupper($uf) : '';

        return match ($chave) {
            'cnd_federal' => 'CND Federal (Receita/PGFN)',
            'cnd_estadual' => 'CND Estadual (SEFAZ'.$sufixoUf.')',
            'cnd_estadual_propria' => 'CND Estadual: própria (SEFAZ'.$sufixoUf.')',
            'cnd_municipal' => 'CND Municipal'.($uf ? ' ('.strtoupper($uf).')' : ''),
            'cnd_estadual_direta_mg' => 'CND Estadual (SEFAZ-MG)',
            // Mesmo título da paga: o cliente comprou "CND Federal" e recebeu exatamente isso.
            'cnd_federal_direta' => 'CND Federal (Receita/PGFN)',
            'cnd_obra' => 'Certidão de Obra (CNO/Receita)',
            'cnd_municipal_direta' => 'CND Municipal'.($uf ? ' ('.strtoupper($uf).')' : ''),
            'crf_fgts' => 'CRF FGTS (Caixa)',
            'cndt' => 'CNDT (débitos trabalhistas)',
            default => $this->nomeFonte($chave),
        };
    }

    // ──────────────────────────────────────────────────────────────────────────
    // LOCAL CONSULTADO × SEDE
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Fontes cujo resultado vale para um LUGAR, e qual recorte decide esse lugar. São as que o
     * "Onde consultar" da tela pode apontar para fora da sede.
     */
    private const RECORTE_LOCAL = [
        'sintegra' => 'uf',
        'cnd_estadual' => 'uf',
        'cnd_estadual_propria' => 'uf',
        'cnd_estadual_direta_mg' => 'uf',
        'cnd_municipal' => 'municipio',
        'cnd_municipal_direta' => 'municipio',
    ];

    /**
     * A UF onde a consulta FOI feita: o `_alvo_contexto`, regravado pelo job depois do cadastro —
     * é a escolha da tela quando houve, e a sede da Receita quando não. O endereço da Receita só
     * entra como reserva, para resultado antigo sem contexto.
     *
     * 🔴 Era o contrário até 2026-10-14: o card do SINTEGRA mostrava "UF SC", lida do endereço,
     * numa consulta feita em MS (lote 930).
     */
    private function ufConsultada(array $dados): ?string
    {
        foreach ([$dados['_alvo_contexto']['uf'] ?? null, $dados['endereco']['uf'] ?? null, $dados['uf'] ?? null] as $uf) {
            if (is_string($uf) && trim($uf) !== '') {
                return strtoupper(trim($uf));
            }
        }

        return null;
    }

    /**
     * Frase de leitura quando o lugar consultado não é a sede registrada na Receita. Sem ela, o
     * "Negativa" da SEFAZ-MS passa por certidão da empresa de SC, e o "não encontrado" do SINTEGRA
     * em MS passa por "sem inscrição estadual".
     */
    private function ressalvaLocalConsultado(string $chave, array $dados): ?string
    {
        $recorte = self::RECORTE_LOCAL[$chave] ?? null;
        $contexto = (array) ($dados['_alvo_contexto'] ?? []);
        $endereco = (array) ($dados['endereco'] ?? []);
        $ufConsultada = \App\Support\Uf::normalizar(is_string($contexto['uf'] ?? null) ? $contexto['uf'] : null);
        $ufSede = \App\Support\Uf::normalizar(is_string($endereco['uf'] ?? null) ? $endereco['uf'] : null);

        if ($recorte === null || $ufConsultada === '' || $ufSede === '') {
            return null;
        }

        $municipioConsultado = trim((string) ($contexto['municipio'] ?? ''));
        $municipioSede = trim((string) ($endereco['municipio'] ?? ''));
        $outroMunicipio = $recorte === 'municipio' && $municipioConsultado !== '' && $municipioSede !== ''
            && ! \App\Support\MunicipiosIbge::mesmoNome($municipioConsultado, $municipioSede);

        if ($ufConsultada === $ufSede && ! $outroMunicipio) {
            return null;
        }

        if ($recorte === 'municipio' && $municipioConsultado !== '' && $municipioSede !== '') {
            return "A consulta foi feita em {$municipioConsultado}/{$ufConsultada}, local escolhido para esta consulta. "
                ."A sede registrada na Receita Federal fica em {$municipioSede}/{$ufSede}, e a situação lá não está neste resultado.";
        }

        $sede = $municipioSede !== '' ? "{$ufSede} ({$municipioSede})" : $ufSede;

        return "A consulta foi feita em {$ufConsultada}, UF escolhida para esta consulta. "
            ."A sede registrada na Receita Federal fica em {$sede}, e a situação lá não está neste resultado.";
    }

    // ──────────────────────────────────────────────────────────────────────────
    // SINTEGRA
    // ──────────────────────────────────────────────────────────────────────────

    private function blocoSintegra(
        array $d,
        ?string $ufFallback = null,
        int|string|null $resultadoId = null,
    ): array {
        $badge = $this->badgeSintegra($d);
        $semIe = $this->sintegraSemIe($d);

        $itens = [
            $this->item('Situação', $semIe ? 'Sem inscrição estadual' : ($d['situacao'] ?? null)),
            $this->item('Inscrição estadual', $d['inscricao_estadual'] ?? null),
            $this->item('UF', trim((string) ($d['uf'] ?? '')) ?: $ufFallback),
            $this->item('Regime de apuração', $d['regime_apuracao'] ?? null),
            $this->item('Atividade econômica', $d['atividade_economica'] ?? null),
            $this->item('Data da situação', $d['data_situacao'] ?? null),
        ];

        $uf = trim((string) ($d['uf'] ?? '')) ?: $ufFallback;
        // SINTEGRA tb não traz frase pronta — compõe a partir de situação/UF/IE.
        $mensagem = $semIe
            ? 'Este CNPJ não tem inscrição estadual '.($uf ? 'em '.strtoupper($uf) : 'na UF consultada')
                .': não é contribuinte de ICMS nesse estado, o que é comum em prestador de serviço.'
            : ($d['mensagem'] ?? $this->resumoSintegra($d, $uf));

        return $this->bloco(
            'sintegra',
            'SINTEGRA',
            $badge,
            $itens,
            [],
            $mensagem,
            $this->comprovanteUrl($resultadoId, 'sintegra', $d),
        );
    }

    /**
     * IE pelo CCC. Card próprio (e não o genérico de lista) para EVIDENCIAR a resposta: a IE vai no
     * chip do cabeçalho — visível com o card fechado — e é o primeiro item. Com várias IEs, a lista
     * mostra todas em ordem de preferência, com o papel de cada uma. Foi o lote 765: o card genérico
     * listava duas IEs em texto corrido e o usuário não sabia qual usar.
     *
     * Chip AZUL, nunca verde/vermelho: `ccc_ie` é fonte de dado (`FonteSemVeredito`), e IE "não
     * habilitada" é situação cadastral, não irregularidade.
     */
    private function blocoCccIe(array $d): array
    {
        $status = strtoupper((string) ($d['status_consulta'] ?? ''));
        $ambigua = (bool) ($d['multiplas_ies'] ?? false);
        $ie = trim((string) ($d['inscricao_estadual'] ?? $d['ie_sugerida'] ?? ''));
        $registros = array_values((array) ($d['registros'] ?? []));

        $badge = match (true) {
            $status === 'SUCESSO' && $ie !== '' => ['label' => "IE {$ie}", 'hex' => '#1d4ed8'],
            $status === 'NAO_ENCONTRADO' => ['label' => 'Sem IE', 'hex' => CertidaoBadge::HEX_NAO_ENCONTRADA],
            default => null,
        };

        $itens = [
            $this->item($ambigua ? 'IE sugerida' : 'Inscrição estadual', $ie !== '' ? $ie : null),
            $this->item('Tipo', $d['tipo_ie'] ?? null),
            $this->item('Situação da IE', $d['situacao'] ?? null),
            $this->item('UF', $d['uf'] ?? null),
            $this->item('IEs neste CNPJ na UF', count($registros) > 1 ? count($registros) : null),
            $this->item(
                'Gravada no cadastro',
                $status !== 'SUCESSO' || $ie === '' ? null
                    : ($ambigua ? 'Não: mais de uma IE; confirme na ficha do consultado' : 'Sim, quando o campo estava vazio'),
            ),
            $this->item('Situação do CNPJ', $d['situacao_cnpj'] ?? null),
            $this->item('DF-e habilitados', $d['dfe_habilitados'] ?? null),
        ];

        $listas = count($registros) > 1 ? [$this->lista('Inscrições estaduais no CCC', array_map(
            fn (array $r) => implode(' · ', array_filter([
                $r['inscricao_estadual'] ?? null,
                $r['tipo_ie'] ?? null,
                $r['situacao'] ?? null,
                $r['observacao'] ?? null,
            ])),
            $registros,
        ))] : [];

        return $this->bloco('ccc_ie', 'Inscrição Estadual (CCC)', $badge, $itens, $listas, $d['mensagem'] ?? null);
    }

    /** Linha-resumo do SINTEGRA (o provedor não devolve frase; deriva de situação/UF/IE). */
    /**
     * `NAO_ENCONTRADA` no SINTEGRA é a SEFAZ dizendo que o CNPJ não tem IE naquela UF — resposta,
     * não falha. Como "Não encontrada", somado ao "Verifique o dado informado" da origem, mandava o
     * usuário caçar parâmetro errado (lote 947: prestador de serviço de Itajaí, sem IE em SC).
     */
    private function sintegraSemIe(array $d): bool
    {
        return strtoupper(trim((string) ($d['situacao'] ?? ''))) === 'NAO_ENCONTRADA';
    }

    /** @return array{label:string, hex:string} */
    private function badgeSintegra(array $d): array
    {
        return $this->sintegraSemIe($d)
            ? ['label' => 'Sem IE', 'hex' => CertidaoBadge::HEX_NAO_ENCONTRADA]
            : CertidaoBadge::classificar(['situacao' => $d['situacao'] ?? null]);
    }

    private function resumoSintegra(array $d, ?string $uf): ?string
    {
        $sit = trim((string) ($d['situacao'] ?? ''));
        if ($sit === '') {
            return null;
        }

        $ufTxt = $uf ? '-'.strtoupper($uf) : '';
        $ie = trim((string) ($d['inscricao_estadual'] ?? ''));
        $ieTxt = $ie !== '' ? " (IE {$ie})" : '';

        return "Contribuinte {$sit} no cadastro SINTEGRA{$ufTxt}{$ieTxt}.";
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Helpers
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Nome de serventia legível: o ONR devolve tudo em CAIXA ALTA e com a UF colada no fim
     * ("4º OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE SÃO PAULO - SP").
     *
     * Caixa alta de 50 caracteres no meio de uma linha é o que fazia a matrícula — o dado que
     * importa — desaparecer dentro dela. E o " - SP" final repete a UF que já vai logo adiante.
     */
    private function nomeCartorio(string $cartorio, string $uf): string
    {
        $nome = trim($cartorio);

        if ($nome === '') {
            return '';
        }

        if ($uf !== '') {
            $nome = (string) preg_replace('/\s*[-–]\s*'.preg_quote($uf, '/').'\s*$/iu', '', $nome);
        }

        // Só reescreve o que veio TODO em maiúsculas: serventia já grafada normalmente fica intacta.
        if (mb_strtoupper($nome, 'UTF-8') !== $nome) {
            return $nome;
        }

        $menores = ['de', 'da', 'do', 'das', 'dos', 'e', 'a', 'o', 'em'];
        $palavras = preg_split('/\s+/u', mb_strtolower($nome, 'UTF-8')) ?: [];

        $palavras = array_map(function (string $p, int $i) use ($menores) {
            // Ordinal ("4º", "1ª") não recebe maiúscula — e `mb_convert_case` o quebraria.
            if (preg_match('/^\d+[ºª°]?$/u', $p) === 1) {
                return $p;
            }

            return $i > 0 && in_array($p, $menores, true)
                ? $p
                : mb_convert_case($p, MB_CASE_TITLE, 'UTF-8');
        }, $palavras, array_keys($palavras));

        return implode(' ', $palavras);
    }

    /**
     * "JOAO PEDRO ... · CPF 442.273.048-73" — o que foi PEDIDO, para conferência humana.
     *
     * 🔴 O nome NÃO é confirmação de identidade. O ONR repete no resultado exatamente o nome que
     * mandamos no pedido (conferido no lote 351: enviamos "Joao Salomão", voltou idêntico, sem
     * sequer normalizar o acento) e não o confere contra o documento. A única chave da busca é o
     * CPF/CNPJ: um dígito trocado devolve as matrículas de OUTRA pessoa, com o nome certo ao lado.
     * O rótulo do item diz isso — antes dizia "Pesquisado", que se lê como identidade verificada.
     */
    private function pesquisadoPrevia(array $d): ?string
    {
        $nome = trim((string) ($d['pesquisado_nome'] ?? ''));
        $doc = trim((string) ($d['pesquisado_documento'] ?? ''));

        if ($doc !== '') {
            $doc = (strlen(Documento::normalizar($doc) ?? '') === 11 ? 'CPF ' : 'CNPJ ').$doc;
        }

        return implode(' · ', array_filter([$nome, $doc])) ?: null;
    }

    /**
     * "Sim — 1 matrícula" / "Não".
     *
     * 🔴 Só existe quando a chave `ocorrencia` está presente. Um `?? false` aqui faria TODA fonte
     * sem o campo exibir "Não" — afirmação sobre imóveis que ninguém procurou.
     */
    /**
     * Alcance da busca em uma linha: cartórios, cidades e as ressalvas que enfraquecem um negativo.
     *
     * 🔴 Prefere os números da ORIGEM (`origem_estatisticas`) sobre a nossa contagem. São os mesmos
     * que o relatório oficial do ONR imprime — divergir do documento que o cliente baixa seria
     * pior que não mostrar nada.
     *
     * 🔴 `acervo_incompleto` NÃO sai do `estatisticas`: a origem não agrega esse número, nós
     * contamos. E ele importa justamente no negativo — medido no lote 351, os 5 cartórios com
     * acervo incompleto estavam TODOS dentro dos 323 "sem ocorrência". Quer dizer: 5 dos negativos
     * vêm de acervo não digitalizado por completo, onde pode haver matrícula que a busca não
     * alcança. Sem essa ressalva o "nada consta" parece mais forte do que é.
     */
    private function alcancePrevia(array $d): ?string
    {
        $cobertura = (array) ($d['cobertura'] ?? []);
        $origem = (array) ($d['origem_estatisticas'] ?? []);

        $cartorios = $origem['qtd_cartorios_pesquisados'] ?? ($cobertura['cartorios_consultados'] ?? null);
        if ($cartorios === null) {
            return null;
        }

        // Cartórios e cidades formam UMA frase ("328 cartórios em 281 cidades"); o separador só
        // entra entre as ressalvas, que são itens independentes.
        $escopo = $cartorios.' cartórios';
        if (($origem['qtd_cidades_pesquisadas'] ?? null) !== null) {
            $escopo .= ' em '.$origem['qtd_cidades_pesquisadas'].' cidades';
        }

        $partes = [$escopo];

        $indisponiveis = $origem['qtd_cartorios_indisponiveis'] ?? ($cobertura['indisponiveis'] ?? 0);
        if ((int) $indisponiveis > 0) {
            $partes[] = $indisponiveis.' indisponíveis';
        }

        if ((int) ($cobertura['acervo_incompleto'] ?? 0) > 0) {
            $partes[] = $cobertura['acervo_incompleto'].' com acervo incompleto';
        }

        if ($cobertura['leitura_parcial'] ?? false) {
            $partes[] = 'LEITURA INCOMPLETA: reconfira';
        }

        return implode(' · ', $partes);
    }

    private function ocorrenciaPrevia(array $d): ?string
    {
        if (! array_key_exists('ocorrencia', $d)) {
            return null;
        }

        $total = (int) ($d['total_registros'] ?? 0);

        // "Sim — 18 matrículas" era lido como "tem 18 imóveis". O verbo resolve: o documento
        // APARECE nelas, o que não diz de quem é o imóvel nem em que época. A nota do card explica.
        return $d['ocorrencia']
            ? 'Sim: o documento aparece em '.$total.' '.($total === 1 ? 'matrícula' : 'matrículas')
            : 'Não';
    }

    private function lista(string $titulo, array $linhas): array
    {
        return ['titulo' => $titulo, 'linhas' => array_values(array_filter(array_map('trim', $linhas), fn ($l) => $l !== ''))];
    }

    /**
     * Uma linha de lista escrita como CAMPOS, não como frase.
     *
     * 🔴 É o contrato que faz o registro sair estruturado na tela. `_registro-estruturado.blade.php`
     * quebra a linha em ` · ` e só monta a grade (rótulo em cima, valor embaixo, 1 coluna no
     * celular) quando encontra ao menos DOIS trechos no formato `Rótulo: valor`. Linha sem rótulo
     * cai no ramo de texto corrido: no lote 464 a participação societária saiu como um parágrafo
     * único de catorze dados colados — ilegível no celular e no desktop.
     *
     * Por isso todo produtor de linha passa por aqui em vez de concatenar `implode(' · ', ...)`.
     *
     * @param  array<string,mixed>  $campos  rótulo => valor (nulo/vazio some)
     */
    private function camposEmLinha(array $campos): string
    {
        $partes = [];

        foreach ($campos as $rotulo => $valor) {
            $texto = is_string($valor) ? trim($valor) : $this->texto($valor);

            if ($texto === null || $texto === '') {
                continue;
            }

            // O separador e os dois-pontos são a gramática da linha: um valor que os contenha
            // inventaria um campo fantasma na leitura. Vale para endereço com " · " e para
            // descrição de CNAE com ponto-e-vírgula.
            $texto = str_replace([' · ', ' ; '], [' - ', ' - '], $texto);

            $partes[] = trim((string) $rotulo).': '.$texto;
        }

        return implode(' · ', $partes);
    }

    private function texto(mixed $v): ?string
    {
        if ($v === null || $v === '' || (is_array($v) && empty($v))) {
            return null;
        }
        if (is_bool($v)) {
            return $v ? 'Sim' : 'Não';
        }

        return is_scalar($v) ? trim((string) $v) : null;
    }

    /** Converte apenas o payload já normalizado/whitelisted em texto legível para os cards. */
    /** Valor da origem com a unidade ao lado — o número sozinho não diz se é ha, m² ou alqueire. */
    private function comUnidade(mixed $valor, string $unidade): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto.' '.$unidade;
    }

    /** Uma matrícula do CCIR em uma linha: número, cartório, data e área. */
    private function linhaRegistroCcir(mixed $registro): ?string
    {
        if (! is_array($registro)) {
            return $this->texto($registro);
        }

        $campo = fn (string $chave) => trim((string) ($registro[$chave] ?? ''));
        $data = $campo('data_registro');
        $area = $campo('area');

        $linha = $this->camposEmLinha([
            'Matrícula' => $campo('matricula'),
            'Cartório' => $campo('cartorio_uf_municipio'),
            'CNS' => $campo('cns_oficio'),
            'Registro' => $data !== '' && $data !== '-' ? $data : null,
            'Área' => $area !== '' ? $area.' ha' : null,
        ]);

        return $linha !== '' ? $linha : null;
    }

    /**
     * Chave de registro sem acento (é o contrato da API) com o rótulo que a tela escreve. Situação
     * fiscal do imóvel: `exercicio` saía "Exercicio" no card (08/12/2026).
     */
    private const ROTULOS_REGISTRO = ['exercicio' => 'Exercício', 'inscricao_imobiliaria' => 'Inscrição', 'endereco' => 'Endereço', 'municipio' => 'Município', 'uf' => 'UF', 'cep' => 'CEP'];

    /** Troca o endereço corrido do imóvel (IPTU ou União, "RUA,NÚMERO,BAIRRO") pelas partes, no mesmo lugar da linha. */
    private function comEnderecoSeparado(array $imovel): array
    {
        $endereco = is_string($imovel['endereco'] ?? null) ? $imovel['endereco'] : '';
        $uniao = array_map('trim', explode(',', $endereco));
        $partes = \App\Services\Consultas\Fontes\Advocacia\ImoveisIptuFonte::partes($endereco)
            ?: (count($uniao) === 3 && $uniao[0] !== '' ? ['logradouro' => implode(', ', array_filter([$uniao[0], $uniao[1]])), 'bairro' => $uniao[2]] : []);
        if ($partes === []) {
            return $imovel;
        }
        $linha = [];
        foreach ($imovel as $chave => $valor) {
            $linha += $chave === 'endereco'
                ? ['endereco' => $partes['logradouro'], 'complemento' => $partes['complemento'] ?? null, 'bairro' => $partes['bairro'] ?? null, 'cep' => $partes['cep'] ?? null]
                : [$chave => $valor];
        }

        return array_map(fn ($v) => is_string($v) ? TextoOficial::nomeProprio($v) : $v, $linha);
    }

    private function textoRegistro(mixed $valor, int $nivel = 0): ?string
    {
        $simples = $this->texto($valor);
        if ($simples !== null || ! is_array($valor)) {
            return $simples;
        }

        $partes = [];
        foreach ($valor as $chave => $item) {
            $texto = $nivel >= 2 && is_array($item)
                ? null
                : $this->textoRegistro($item, $nivel + 1);
            if ($texto === null) {
                continue;
            }

            $partes[] = array_is_list($valor)
                ? $texto
                : (self::ROTULOS_REGISTRO[(string) $chave] ?? ucfirst(str_replace('_', ' ', (string) $chave))).': '.$texto;
        }

        // 🔴 No primeiro nível o separador é ' · ' porque é ele que a tela lê como fim de CAMPO
        // (`_registro-estruturado`): com '; ' colado no valor o registro inteiro saía como uma
        // frase só dentro do card. Dentro de um valor aninhado o ponto-e-vírgula continua, para
        // não inventar campo onde há sub-registro.
        return $partes !== [] ? implode($nivel === 0 ? ' · ' : '; ', $partes) : null;
    }

    private function simNao(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }

        return $v ? 'Sim' : 'Não';
    }

    private function moeda(mixed $v): ?string
    {
        if ($v === null || $v === '' || ! is_numeric($v)) {
            return null;
        }

        return 'R$ '.number_format((float) $v, 2, ',', '.');
    }

    /** Regime estimado nunca se apresenta como dado oficial — o valor carrega a marca. */
    private function regimeDisplay(array $d): ?string
    {
        $regime = trim((string) ($d['regime_tributario'] ?? ''));
        if ($regime === '') {
            return null;
        }

        return ($d['regime_tributario_origem'] ?? null) === 'estimado'
            ? $regime.' (estimado)'
            : $regime;
    }

    /** Uma linha para a rua e uma para cada parte. O texto corrido que não dá para separar fica inteiro. */
    private function itensEndereco(mixed $e, ?string $tooltip = null): array
    {
        $partes = is_string($e) ? \App\Support\Mapas\EnderecoTexto::partes($e) : (is_array($e) ? $e : null);
        $texto = fn (string $chave) => is_scalar($partes[$chave] ?? null) ? trim((string) $partes[$chave]) : '';
        $rua = trim($texto('tipo_logradouro').' '.($texto('logradouro') ?: $texto('endereco')));
        if ($rua === '') {
            return [$this->item('Endereço', is_array($e) ? $this->endereco($e) ?? $this->textoRegistro($e) : $e, $tooltip)];
        }

        return [
            $this->item('Endereço', implode(', ', array_filter([$rua, $texto('numero')], fn ($p) => $p !== '')), $tooltip),
            $this->item('Complemento', $texto('complemento')),
            $this->item('Bairro', $texto('bairro')),
            $this->item('Cidade', implode('/', array_filter([$texto('municipio'), $texto('uf')]))),
            $this->item('CEP', preg_replace('/^(\d{5})(\d{3})$/', '$1-$2', $texto('cep'))),
        ];
    }

    private function endereco(mixed $e): ?string
    {
        if (! is_array($e)) {
            return null;
        }

        $logradouro = trim(implode(' ', array_filter([
            trim((string) ($e['tipo_logradouro'] ?? '')),
            // AVCB dos Bombeiros devolve a rua na chave `endereco`, já com o número embutido; a
            // minhareceita usa `logradouro`. Sem este fallback o array caía no textoRegistro() e o
            // card exibia "uf: SP; cep: ...; bairro: ..." em vez de um endereço.
            trim((string) ($e['logradouro'] ?? ($e['endereco'] ?? ''))),
        ])));
        $partes = array_filter([
            $logradouro,
            trim((string) ($e['numero'] ?? '')),
            trim((string) ($e['complemento'] ?? '')),
            trim((string) ($e['bairro'] ?? '')),
            trim(implode('/', array_filter([trim((string) ($e['municipio'] ?? '')), trim((string) ($e['uf'] ?? ''))]))),
            trim((string) ($e['cep'] ?? '')),
        ], fn ($p) => $p !== '');

        $texto = implode(', ', $partes);

        return $texto !== '' ? $texto : null;
    }

    private function limpar(?string $texto): ?string
    {
        if ($texto === null) {
            return null;
        }
        // Neutraliza qualquer referência ao provedor terceirizado antes de exibir.
        $texto = preg_replace('/\s+/u', ' ', trim((string) MensagemPublica::neutralizar($texto)));

        return $texto !== '' ? $texto : null;
    }

    private function urlValida(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }

    /** Área em hectares, formato brasileiro. Não-numérico volta como veio (nunca inventar unidade). */
    private function hectares(mixed $valor): ?string
    {
        if (! is_numeric($valor)) {
            $texto = trim((string) ($valor ?? ''));

            return $texto === '' ? null : $texto;
        }

        return number_format((float) $valor, 2, ',', '.').' ha';
    }

    /** Número simples em formato brasileiro (módulos fiscais, frações). */
    private function numeroBr(mixed $valor): ?string
    {
        if (! is_numeric($valor)) {
            $texto = trim((string) ($valor ?? ''));

            return $texto === '' ? null : $texto;
        }

        return rtrim(rtrim(number_format((float) $valor, 2, ',', '.'), '0'), ',');
    }

    /**
     * Passivo de reserva legal no vocabulário do usuário. O SICAR manda POSITIVO para excedente
     * (sobra de vegetação) e NEGATIVO para passivo (déficit) — "-135,91" não se lê sem conhecer a
     * convenção, e é justamente o número que trava financiamento rural.
     *
     * 🔴 Até 2026-10-20 isto estava INVERTIDO (premissa sem prova da era InfoSimples). Provado no
     * próprio site do SICAR (`getAreaFormatadaPassivoExcedente`: `> 0` "(excedente)", `< 0`
     * "(passivo)") e no demonstrativo real de Araçuaí/MG: Reserva Legal mínima 135,91 ha, declarada
     * 0, vegetação nativa 0 → `areaRLExcedentePassivo = -135,91`. Nenhum resultado em produção
     * tinha passado pelo card invertido.
     */
    private function passivoReservaLegal(mixed $valor): ?string
    {
        if (! is_numeric($valor)) {
            return null;
        }

        $n = (float) $valor;
        $abs = number_format(abs($n), 2, ',', '.');

        return match (true) {
            $n > 0 => "Excedente de {$abs} ha",
            $n < 0 => "Déficit de {$abs} ha",
            default => 'Sem passivo',
        };
    }

    /**
     * `consultado_em` em data/hora brasileira. As fontes divergem no formato: o CAR manda ISO 8601
     * (`2026-07-30T15:52:00.000-03:00`) e o CAFIR manda `d/m/Y H:i:s` — passar os dois pelo
     * `Carbon::parse` cru leria "30/07" como MÊS 30 (o bug de [[project-databr-parse-icone-painel]]).
     *
     * Regra: o que já está em formato brasileiro é devolvido como veio (só apara os segundos); o
     * resto passa pelo parse canônico. Valor irreconhecível volta intacto — nunca inventar data.
     */
    private function dataHoraBr(?string $valor): ?string
    {
        $valor = trim((string) $valor);
        if ($valor === '') {
            return null;
        }

        if (preg_match('#^(\d{2}/\d{2}/\d{4})(?:\s+(\d{2}:\d{2}))?#', $valor, $m)) {
            return trim($m[1].' '.($m[2] ?? ''));
        }

        return \App\Support\DataBr::parse($valor)?->format('d/m/Y H:i') ?? $valor;
    }

    /**
     * O código de validação com o endereço onde conferi-lo, numa linha só.
     *
     * Junto de propósito: o item do card é texto simples (o `item()` não renderiza link), e um
     * código de 23 caracteres sem dizer onde usar é ruído. Com o endereço, ele vira o que o produto
     * vende — prova de autenticidade conferível por qualquer um que receba o PDF.
     */
    private function codigoComValidador(array $identificadores): ?string
    {
        $codigo = trim((string) ($identificadores['codigo_validador'] ?? ''));

        if ($codigo === '') {
            return null;
        }

        $url = trim((string) ($identificadores['validador_url'] ?? ''));

        return $url === '' || preg_match('/(?:onr|ridigital|registradores)\.org\.br/i', $url) ? $codigo : $codigo.', confira em '.$url;
    }

    /** Valor de `comprovante` que NÃO é link — nesse caso é o código de controle da origem. */
    private function codigoNaoUrl(?string $valor): ?string
    {
        $valor = trim((string) $valor);

        return $valor !== '' && $this->urlValida($valor) === null ? $valor : null;
    }

    private function comprovanteUrl(int|string|null $resultadoId, string $fonte, array $dados): ?string
    {
        // Apagado pelo cliente: nem o local (que não existe mais) nem o da origem. Ver comLapide().
        if (! empty($dados['comprovante_excluido_em'])) {
            return null;
        }

        if ($resultadoId !== null && ! empty($dados['comprovante_arquivo'])) {
            return route('app.consulta.comprovante', [
                'resultado' => $resultadoId,
                'fonte' => $fonte,
            ]);
        }

        return $this->urlValida($dados['comprovante'] ?? null);
    }
}
