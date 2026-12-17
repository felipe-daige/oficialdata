<?php

namespace App\Services\Consultas;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Providers\CetesbProvider;
use App\Services\Consultas\Providers\CnjImprobidadeProvider;
use App\Services\Consultas\Providers\DataGeoProvider;
use App\Services\Consultas\Providers\DataJudProvider;
use App\Services\Consultas\Providers\DirectDataProvider;
use App\Services\Consultas\Providers\EprocCertidoesProvider;
use App\Services\Consultas\Providers\EprocProvider;
use App\Services\Consultas\Providers\EsajProvider;
use App\Services\Consultas\Providers\GeoSampaProvider;
use App\Services\Consultas\Providers\InfoSimplesProvider;
use App\Services\Consultas\Providers\JucespProvider;
use App\Services\Consultas\Providers\MinhaReceitaProvider;
use App\Services\Consultas\Providers\PjeConsultaApiProvider;
use App\Services\Consultas\Providers\PjeConsultaPublicaProvider;
use App\Services\Consultas\Providers\PortalTransparenciaProvider;
use App\Services\Consultas\Providers\PrefeituraImovelProvider;
use App\Services\Consultas\Providers\PrefeituraSituacaoProvider;
use App\Services\Consultas\Providers\ProviderObservado;
use App\Services\Consultas\Providers\RfbCertidoesProvider;
use App\Services\Consultas\Providers\RfbDumpProvider;
use App\Services\Consultas\Providers\RpaCjfProvider;
use App\Services\Consultas\Providers\RpaCndtProvider;
use App\Services\Consultas\Providers\RpaMpspProvider;
use App\Services\Consultas\Providers\RpaOnrProvider;
use App\Services\Consultas\Providers\RpaTjmgProvider;
use App\Services\Consultas\Providers\SajCertidoesProvider;
use App\Services\Consultas\Providers\SefazBaDscreProvider;
use App\Services\Consultas\Providers\SefazGoCertidaoProvider;
use App\Services\Consultas\Providers\SefazMaCndProvider;
use App\Services\Consultas\Providers\SefazMgCdtProvider;
use App\Services\Consultas\Providers\SefazMsPndfisProvider;
use App\Services\Consultas\Providers\SefazMtCndProvider;
use App\Services\Consultas\Providers\SefazPrCndProvider;
use App\Services\Consultas\Providers\SefazRsCsfProvider;
use App\Services\Consultas\Providers\SiamProvider;
use App\Services\Consultas\Providers\SkynetProvider;
use App\Services\Consultas\Providers\TcuCertidoesProvider;
use App\Services\Consultas\Providers\TjbaCertidoesProvider;
use App\Services\Consultas\Providers\TjdftCertidoesProvider;
use App\Services\Consultas\Providers\TjrjCertidoesProvider;
use App\Services\Consultas\Providers\TjrsCertidoesProvider;
use App\Services\Consultas\Providers\TributosWebProvider;
use App\Services\Consultas\Providers\WebCidadaoProvider;
use App\Services\Consultas\Saude\FonteSaudeService;

/**
 * Resolve o nome de provider declarado pela Fonte (`provider()`) na instância concreta. Fonte única
 * do mapa nome→classe — antes duplicado em ProcessarConsultaJob e CertidaoPedidoService, o que fazia
 * um provider novo precisar ser adicionado em dois match e podia divergir (um estoura, o outro degrada).
 *
 * Toda instância sai ENVOLVIDA em `ProviderObservado`, o que faz a detecção de saúde da origem
 * (docs/plataforma/camada-consultas/saude-fontes.md) valer para todas as entradas do provedor, e não só para a Consulta
 * CNPJ. Este é o ponto de convergência: feature nova que consulte origem externa herda detecção,
 * bloqueio de venda e trilha sem escrever nada.
 */
class ProviderResolver
{
    public function resolver(string $nome, ?\App\Services\Provedores\RegistroCustoProvedor $contextoTecnico = null): ConsultaProvider
    {
        $provider = match ($nome) {
            'minhareceita' => app(MinhaReceitaProvider::class),
            'infosimples' => app(InfoSimplesProvider::class),
            'onr_mapa' => app(\App\Services\Consultas\Providers\OnrMapaProvider::class),
            'seeu_publico' => app(\App\Services\Consultas\Providers\SeeuPublicoProvider::class),
            'directdata' => app(DirectDataProvider::class),
            // Sollos Consultas (2026-10-07): protestos nacionais hoje; crédito e cadastral depois.
            'sollos' => app(\App\Services\Consultas\Providers\SollosProvider::class),
            'appconsultaai' => app(\App\Services\Consultas\Providers\AppConsultaAiProvider::class),
            // Origem PÚBLICA e gratuita, raspada por HTTP direto — sem token, sem fatura e sem o
            // container de RPA (o formulário responde a curl puro, medido). Entra aqui pelo mesmo
            // motivo do `rfb_dump`: herdar job, progresso, estorno, trilha e detecção de saúde.
            'cetesb' => app(CetesbProvider::class),
            // CCC da SVRS: IE de qualquer UF, atendida pelo `ccc-atendente.mjs` no Chrome logado do
            // rpa-1 — o cookie gov.br nunca sai de lá. docs/provedores/sefaz-rs/sintegra.md.
            'ccc' => app(\App\Services\Consultas\Providers\CccProvider::class),
            // JUCESP Online pelo NOSSO robô. Quarto da família que substitui fonte paga (depois de
            // `esaj`), e o único que autentica por CERTIFICADO no domínio do estado — escapa do
            // gov.br, que serve hCaptcha invisível e trancou a JUCER.
            'jucesp' => app(JucespProvider::class),
            // Mesma natureza da CETESB: portal ambiental estadual legado, público e gratuito, que
            // responde a HTTP direto. Aqui é Minas (SEMAD/FEAM/IEF/IGAM).
            'siam' => app(SiamProvider::class),
            // Cadastro de imóveis da União no ASP legado do SPUnet — mesma família (público,
            // gratuito, HTTP direto). Caminho próprio da `spu_dados_imoveis`, trocado por
            // `consultas.spu_dados_imoveis_provider`; sem fallback pago.
            'spu_cadastro' => app(\App\Services\Consultas\Providers\SpuCadastroProvider::class),
            // CAR pelo WFS público do GeoServer do SICAR — mesma família (público, gratuito, HTTP
            // direto, sem captcha). Caminho próprio da `car_imovel`, trocado por
            // `consultas.car_imovel_provider`; sem fallback pago.
            'sicar_wfs' => app(\App\Services\Consultas\Providers\SicarWfsProvider::class),
            // Demonstrativo do CAR pela consulta pública do car.gov.br — HTTP + reCAPTCHA v2 comprado
            // (custo nosso). Caminho próprio da `car_demonstrativo`, trocado por
            // `consultas.car_demonstrativo_provider`; sem fallback pago.
            'sicar_demonstrativo' => app(\App\Services\Consultas\Providers\SicarDemonstrativoProvider::class),
            // Protesto de PTA da SEF/MG na consulta pública do SIARE — mesma família (público, gratuito,
            // HTTP direto, sem captcha). Caminho próprio da `sefaz_mg_protesto`, trocado por
            // `consultas.sefaz_mg_protesto_provider`; sem fallback pago.
            'siare_mg' => app(\App\Services\Consultas\Providers\SiareMgProtestoProvider::class),
            // CADIN Municipal de SP pela consulta pública da Prefeitura — HTTP + captcha de imagem lido
            // pelo 2Captcha (custo nosso). Caminho próprio da `pref_sp_cadin`, trocado por
            // `consultas.pref_sp_cadin_provider`; sem fallback pago.
            'cadin_sp' => app(\App\Services\Consultas\Providers\CadinSpProvider::class),
            // AVCB/CLCB por endereço no Via Fácil Bombeiros (PM-SP) — HTTP + captcha de imagem lido
            // pelo 2Captcha. Caminho próprio da `pm_sp_licenca_bombeiros`, trocado por
            // `consultas.pm_sp_licenca_bombeiros_provider`; sem fallback pago.
            'bombeiros_sp' => app(\App\Services\Consultas\Providers\BombeirosSpProvider::class),
            // Dívida Ativa de SP no Site do Contribuinte da PGE — JSF/RichFaces + reCAPTCHA v2 comprado.
            // Caminho próprio da `pge_sp_divida_ativa`, trocado por `consultas.pge_sp_divida_ativa_provider`;
            // sem fallback pago.
            'pge_sp' => app(\App\Services\Consultas\Providers\PgeSpDividaAtivaProvider::class),
            // Busca pública de marcas por titular do pePI (INPI) — a mesma página que a revenda
            // raspa, com login anônimo e sem captcha. Caminho próprio da `inpi_marcas_titular`,
            // trocado por `consultas.inpi_marcas_titular_provider`; sem fallback pago.
            'inpi_pepi' => app(\App\Services\Consultas\Providers\InpiPepiProvider::class),
            // Consulta PÚBLICA do Valores a Receber (BCB) — REST + captcha de imagem pelo 2Captcha
            // (custo nosso). Caminho próprio da `bcb_valores_receber`, trocado por
            // `consultas.bcb_valores_receber_provider`; sem fallback pago.
            'bcb_svr' => app(\App\Services\Consultas\Providers\BcbSvrProvider::class),
            // Consulta processual pública dos tribunais que rodam SAJ. Terceiro da mesma família
            // (público, gratuito, HTTP direto, sem RPA) — e o primeiro que SUBSTITUI uma fonte
            // paga: entrega os mesmos campos do endpoint da InfoSimples, mais o histórico inteiro
            // de movimentações e o teor dos atos, por R$ 0,00.
            'esaj' => app(EsajProvider::class),
            // Consulta pública do PJe **2.x** — a SPA Angular com API REST (`/v1/processos`), que
            // não é o RichFaces 1.x do RPA nem o `pje-consulta-api` dos TRTs (só por número). Entra
            // na mesma família do `esaj`: origem pública, HTTP direto, R$ 0,00.
            'pje_consulta_publica' => app(PjeConsultaPublicaProvider::class),
            // Certidões de distribuição do MESMO SAJ, as duas etapas por HTTP (2026-09-11). A
            // conferência é leitura sem captcha; o protocolo passa por reCAPTCHA v3 e pelo aviso
            // de duplicidade do tribunal antes de cada envio.
            'saj_certidoes' => app(SajCertidoesProvider::class),
            // Certidões do EPROC do TJSP (`certidoes.tjsp.jus.br`) — o OUTRO sistema do tribunal.
            // Só a CONFERÊNCIA sai por aqui, e ela é HTTP público: quem tem o número do pedido e o
            // documento do titular recebe o PDF, R$ 0,00. O protocolo continua na revenda porque
            // pedir ali exige conta GOV.BR prata/ouro por pedido.
            'eproc_certidoes' => app(EprocCertidoesProvider::class),
            // Certidões judiciais do TJRS pelo portal público: três requisições, R$ 0,00, sem
            // captcha. A pesquisa é por NOME — ver o docblock do provider antes de mexer.
            'tjrs_certidoes' => app(TjrsCertidoesProvider::class),
            // Certidões judiciais do TJDFT pela API pública do NUCER: duas requisições para
            // emitir e uma para baixar, R$ 0,00, sem captcha e sem login. 🔴 O link do PDF expira
            // em 900s — ver o docblock do provider antes de mexer no fluxo.
            'tjdft_certidoes' => app(TjdftCertidoesProvider::class),
            // STJ, certidão de distribuição pelo formulário público: um GET e um POST devolvem o
            // PDF em ~0,4 s, R$ 0,00, sem captcha e sem login. Caminho direto da `certidao_stj`.
            'stj_certidoes' => app(\App\Services\Consultas\Providers\StjCertidoesProvider::class),
            // MPF, certidão negativa pelo robô próprio: Chrome honesto só para o token do Turnstile,
            // ~8,5 s, R$ 0,00. Caminho direto da `certidao_mpf`.
            'rpa_mpf' => app(\App\Services\Consultas\Providers\RpaMpfProvider::class),
            // TRF3 (SP/MS), certidão pelo robô próprio: Chrome honesto pelo Akamai + Turnstile,
            // 13–18 s, R$ 0,00. Caminho direto da `certidao_trf3`.
            'rpa_trf3' => app(\App\Services\Consultas\Providers\RpaTrf3Provider::class),
            // TRF6 (MG), os dois portais: eproc por HTTP daqui + PJe pelo robô (reCAPTCHA v3 no
            // navegador), ~20 s, R$ 0,00. Caminho direto da `certidao_trf6_civel`/`_criminal`.
            'rpa_trf6' => app(\App\Services\Consultas\Providers\RpaTrf6Provider::class),
            // MTE, certidão de débitos trabalhistas pelo eProcesso da SIT, emitida na aba logada do
            // login humano (atendente em arquivo, como o CCC). R$ 0,00. Caminho direto da `mte_certidao_debitos`.
            'mte_sit' => app(\App\Services\Consultas\Providers\MteCertidoesProvider::class),
            // MPT, certidão negativa de feitos no site da PRT: HTTP + reCAPTCHA v2 comprado
            // (~R$ 0,01–0,02). Caminho direto da `certidao_mpt`.
            'mpt_certidoes' => app(\App\Services\Consultas\Providers\MptCertidoesProvider::class),
            // CEAT do acervo eletrônico no app de certidões do PJe de cada TRT: HTTP + captcha de
            // imagem comprado (~R$ 0,015). Caminho direto da `ceat_trt_digital`.
            'pje_certidoes' => app(\App\Services\Consultas\Providers\PjeCertidoesProvider::class),
            // CEAT "física": roteador por TRT (legado feitosTrabalhistas ou app do PJe) e o legado.
            'ceat_direta' => app(\App\Services\Consultas\Providers\CeatDiretaProvider::class),
            'ceat_legado' => app(\App\Services\Consultas\Providers\CeatLegadoProvider::class),
            // TJBA pelo Portal de Certidões: API REST aberta, R$ 0,00, sem captcha no contrato e
            // SEM CUSTAS. 🔴 O reCAPTCHA da SPA não entra no corpo do POST — ver o docblock do
            // provider antes de reintroduzir navegador aqui.
            'tjba_certidoes' => app(TjbaCertidoesProvider::class),
            'tjto_sproc' => app(\App\Services\Consultas\Providers\TjtoSprocProvider::class),
            'tjgo_certidoes' => app(\App\Services\Consultas\Providers\TjgoCertidoesProvider::class),
            'tjto_certidoes' => app(\App\Services\Consultas\Providers\TjtoCertidoesProvider::class),
            'tjba_saj' => app(\App\Services\Consultas\Providers\TjbaSajProvider::class),
            'tjba_pje' => app(\App\Services\Consultas\Providers\TjbaPjeProvider::class),
            'tjba_projudi' => app(\App\Services\Consultas\Providers\TjbaProjudiProvider::class),
            'tjrr_projudi' => app(\App\Services\Consultas\Providers\TjrrProjudiProvider::class),
            'tjpa_processos' => app(\App\Services\Consultas\Providers\TjpaProcessosProvider::class),
            // PDPJ/CNJ (18/11/2026): processos por documento filtrados por tribunal, pela sessão gov.br do :90.
            'pdpj' => app(\App\Services\Consultas\Providers\PdpjProvider::class),
            'tjrj_certidoes' => app(TjrjCertidoesProvider::class),
            // eproc PADRÃO — o que NÃO é o do TJSP. A `consulta_unificada` do TJSP continua
            // dentro do `esaj` porque é instalação atípica (Turnstile, 10 eventos e ponto);
            // aqui está o contrato comum, com captcha de imagem e a trilha inteira.
            'eproc' => app(EprocProvider::class),
            'tjpr_scmpp' => app(\App\Services\Consultas\Providers\TjprScmppProvider::class),
            // Consulta pública do Projudi (TJPR) por CPF/CNPJ — reCAPTCHA Enterprise via residencial.
            'projudi' => app(\App\Services\Consultas\Providers\ProjudiPublicoProvider::class),
            // Consulta pública do Projudi (TJGO), "Pública processual" — Turnstile via residencial.
            // Provider próprio: o TJGO roda Projudi de fábrica, não o fork SCMPP do TJPR.
            'projudi_tjgo' => app(\App\Services\Consultas\Providers\ProjudiTjgoProvider::class),
            'trf4_consulta' => app(\App\Services\Consultas\Providers\Trf4ConsultaProvider::class),
            // TJMT pela Consulta Processual unificada (2026-10-15) — JSON público, sem captcha.
            'tjmt_consulta' => app(\App\Services\Consultas\Providers\TjmtConsultaProcessualProvider::class),
            // TJMT — certidões online do SEC (2026-10-15), HTTP direto + reCAPTCHA v3.
            'tjmt_sec' => app(\App\Services\Consultas\Providers\TjmtSecProvider::class),
            // TRF1 pela consulta pública do PJe 1.x (2026-10-16) — HTTP direto, sem captcha, partição por data.
            'trf1_pje' => app(\App\Services\Consultas\Providers\Trf1PjeProvider::class),
            // TJMG pelo PJe 1.x (2026-10-23) — só por número, 1º grau, o `5…` que não migrou para o eproc.
            'tjmg_pje' => app(\App\Services\Consultas\Providers\TjmgPjeProvider::class),
            // TJCE pelo PJe 1.x (2026-10-23) — só por número, 1º e 2º grau.
            'tjce_pje' => app(\App\Services\Consultas\Providers\TjcePjeProvider::class),
            // PJe 1.x dos tribunais em que a consulta pública é só o PJe (AP, MA, RO — 14/11/2026), por config.
            'pje_legado' => app(\App\Services\Consultas\Providers\PjeLegadoPortaisProvider::class),
            // TJRJ pelo sistema antigo (DCP), API da Consulta Processual (2026-10-23) — só por número, o `0…`.
            'tjrj_dcp' => app(\App\Services\Consultas\Providers\TjrjDcpProvider::class),
            'eproc_distribuicao' => app(\App\Services\Consultas\Providers\IndiceDistribuicaoProvider::class),
            // TJSP eproc por CPF/CNPJ, consulta avançada pública (01/12/2026). Um Turnstile por grau.
            'tjsp_eproc' => app(\App\Services\Consultas\Providers\TjspEprocPublicoProvider::class),
            // A API pública do `pjekz` da Justiça do Trabalho. Não confundir com o PJe LEGADO dos
            // TJs e TRFs, retirado do projeto em 2026-09-14: aquele só entregava a tabela a um
            // navegador e parava em 30 processos; este é REST, e os hosts do legado devolvem `404`
            // em `/pje-consulta-api/`. São dois softwares, e um não substitui o outro.
            'pje_consulta_api' => app(PjeConsultaApiProvider::class),
            // DataJud do CNJ — a trilha COMPLETA por número, onde a consulta pública do PJe
            // entrega só os 15 movimentos mais recentes. Grátis, sem captcha e sem proxy; em troca,
            // 2 a 4 semanas de atraso, então é fonte de HISTÓRICO e nunca de alerta.
            'datajud' => app(DataJudProvider::class),
            // CNJ improbidade direto do portal (consultar_requerido.php) — HTTP + reCAPTCHA v2, no lugar
            // da revenda InfoSimples. Emite a Certidão oficial. Flip staged por `consultas.improbidade_provider`;
            // `ImprobidadeFonte::provider()` só devolve este nome quando a env vira. Fallback InfoSimples é
            // interno ao provider.
            'cnj_improbidade' => app(CnjImprobidadeProvider::class),
            // Portal da Transparência (CGU) — API oficial de dados abertos das 4 fontes de sanção
            // (CEIS, CNEP, CEPIM, leniência), no lugar da revenda InfoSimples. HTTP direto, grátis,
            // sem captcha. Troca STAGED per-fonte: `{Ceis,Cnep,Cepim,Leniencia}Fonte::provider()` lê
            // `config('consultas.{chave}_provider')`, default `infosimples` — este ramo só é
            // alcançado quando a flip vira. A API não valida entrada; o provider confere o match do
            // alvo registro a registro (spec §3/§8).
            'portal_transparencia' => app(PortalTransparenciaProvider::class),
            // Sistema tributário de prefeitura (WebCidadão/Memory). Como CETESB e SIAM: público,
            // gratuito e sem login — a diferença é que ele EMITE documento, e o formulário tem
            // captcha, resolvido pelo CapSolver a custo nosso.
            'prefeitura_municipal' => app(Providers\PrefeituraMunicipalProvider::class),
            'webcidadao' => app(WebCidadaoProvider::class),
            // Tributos Web (Smarapd/SIL): certidão de débitos do IMÓVEL na prefeitura, pela
            // inscrição. Mesmo perfil do WebCidadão, com captcha de imagem no lugar do reCAPTCHA.
            'tributos_web' => app(TributosWebProvider::class),
            // Certidão do imóvel (IPTU) por sistema municipal (27/11/2026): roteia para Tributos Web,
            // CNDOnline de BH e certidão anônima de SP. `tributos_web` fica para o histórico.
            'prefeitura_imovel' => app(PrefeituraImovelProvider::class),
            // Situação fiscal do imóvel (07/12/2026): IPTU em aberto e dívida ativa, roteado por sistema.
            'prefeitura_situacao' => app(PrefeituraSituacaoProvider::class),
            // GeoServer público da SEMIL/SIMA (IDE-SP). É por onde sai o cadastro de áreas
            // contaminadas da CETESB — o portal dela está atrás de WAF e responde `202` a tudo.
            'datageo' => app(DataGeoProvider::class),
            // GeoServer público do MUNICÍPIO de São Paulo (GeoSampa/SMUL). Irmão do `datageo` no
            // protocolo e diferente dele na pergunta: aqui se pergunta o que incide sobre um
            // IMÓVEL, e a resposta é espacial. Os portais interativos da Prodam estão atrás de F5
            // TSPD; os subdomínios de dado (`wfs.`), não.
            'geosampa' => app(GeoSampaProvider::class),
            // Não é origem externa: lê o dump da RFB do banco local. Entra aqui mesmo assim para
            // herdar job, progresso, estorno e trilha — e porque a saúde dele também importa
            // (banco fora do ar é indisponibilidade real, só que nossa).
            'rfb_dump' => app(RfbDumpProvider::class),
            // Mesma natureza do `rfb_dump`: dados abertos da PGFN (dívida ativa) carregados no banco
            // `rfb`. Só é alcançado quando `consultas.pgfn_devedores_provider` vira.
            'pgfn_dados_abertos' => app(\App\Services\Consultas\Providers\PgfnDadosAbertosProvider::class),
            // OFAC, ONU, ICIJ e lista suja do MTE carregadas no `rfb` por `listas:sync`. Só é
            // alcançado quando `consultas.<chave>_provider` da fonte vira `listas_publicas`.
            'listas_publicas' => app(\App\Services\Consultas\Providers\ListasPublicasProvider::class),
            // Bot de Telegram de terceiro, alcançado pela ponte MTProto — sem API, sem envelope
            // e sem contrato. Entra aqui pelo mesmo motivo da CETESB: herdar job, progresso,
            // estorno, trilha e detecção de saúde em vez de reimplementar tudo num caminho à parte.
            'skynet' => app(SkynetProvider::class),
            // 🔴 O único provider que gasta dinheiro NOSSO no ato (emolumento do saldo no ONR).
            // Não fala com o portal na hora: enfileira e devolve — ver RpaOnrProvider.
            'rpa_ridigital_vm' => app(\App\Services\Consultas\Providers\RpaRiDigitalVmProvider::class),
            // Certidão de inteiro teor: confere o pedido na conta PJ e escolhe o anexo pela PROVA, não
            // pela ordem da tela. Só LÊ — não protocola nem gasta (docs/provedores/onr/robos-matricula-certidao.md).
            'rpa_ridigital_certidao' => app(\App\Services\Consultas\Providers\RpaRiDigitalCertidaoProvider::class),
            'rpa_onr' => app(RpaOnrProvider::class),
            // TJMG/RUPE: fala com o contêiner de RPA na hora — a emissão costuma ser IMEDIATA
            // (medido 2026-08-27), então a consulta fecha em tela em vez de virar pedido assíncrono.
            'rpa_tjmg' => app(RpaTjmgProvider::class),
            // MPSP (certidões cível/criminal) direto no portal do Ministério Público, sem login.
            // Origem GRATUITA: o único custo é o captcha (~R$ 0,02) e o nó de RPA.
            'rpa_mpsp' => app(RpaMpspProvider::class),
            // TJES (certidão negativa de nada consta) no nó `rpa-tjes`. Origem GRATUITA e sem
            // captcha; o custo é banda do proxy residencial, exigido pelo `403` do balanceador.
            'rpa_tjes' => app(\App\Services\Consultas\Providers\RpaTjesProvider::class),
            // Certidão Unificada da Justiça Federal (CJF), caminho direto das `certidao_trf*`. Origem
            // GRATUITA e sem captcha a pagar (o reCAPTCHA v3 do portal está desligado no front).
            'rpa_cjf' => app(RpaCjfProvider::class),
            // CRF FGTS direto na CAIXA, caminho próprio da `crf_fgts`. Troca STAGED como a da CNDT:
            // `CrfFgtsFonte::provider()` lê `consultas.crf_fgts_provider` (default `infosimples`).
            // Devolve o envelope no formato da InfoSimples, então a fonte não ganha ramo novo.
            'rpa_crf_fgts' => app(\App\Services\Consultas\Providers\RpaCrfFgtsProvider::class),
            'rpa_sigef_parcelas' => app(\App\Services\Consultas\Providers\RpaSigefParcelasProvider::class),
            'rpa_sigef_detalhes' => app(\App\Services\Consultas\Providers\RpaSigefDetalhesProvider::class),
            // Situação cadastral de CPF direto na Receita, caminho próprio da `cadastro_pf`. Troca
            // STAGED por `consultas.cadastro_pf_provider` (default `infosimples`). Envelope no formato
            // InfoSimples; sem fallback pago (robô falhou = INDETERMINADO/retry sem cobrar).
            'rpa_cadastro_pf' => app(\App\Services\Consultas\Providers\RpaCadastroPfProvider::class),
            // CNDT/TST: emissão direta no portal do tribunal, captcha PRÓPRIO de imagem resolvido
            // por OCR no Laravel. Origem GRATUITA — o preço cobre automação + OCR + arquivamento.
            // Troca STAGED: `CndtFonte::provider()` lê `config('consultas.cndt_provider')`, default
            // `infosimples`, então este ramo só é alcançado quando a flip da F3 acontecer.
            'rpa_cndt' => app(RpaCndtProvider::class),
            // CND Federal (RFB/PGFN) direto no portal da Receita, pelo contêiner de RPA. Origem
            // GRATUITA e sem provedor no meio: é o ÚNICO provider que devolve `price: 0.0` até no
            // sucesso. A porta é probabilística (hCaptcha invisível), então "não passou" é caminho
            // normal e vira `retry` — nunca veredito, nunca cobrança.
            // ⚠️ Exige Google Chrome em amd64: em arm64 o placar é 0/120. Satisfeito no próprio
            // contêiner desde a migração de 2026-09-06 — não exige mais nó separado.
            'rfb_certidoes' => app(RfbCertidoesProvider::class),
            // CDT da SEFAZ-MG: origem pública e gratuita como CETESB/SIAM, com uma diferença —
            // ela EXIGE LOGIN, e o login é o certificado A1 no handshake TLS. Não passa pelo
            // contêiner de RPA: o portal responde a HTTP direto depois de autenticado.
            'sefaz_mg_cdt' => app(SefazMgCdtProvider::class),
            // CSF da SEFAZ-RS: portal público, sem login; o ALTCHA é prova de trabalho resolvida
            // no próprio provider, sem solver pago. Servido para `cnd_estadual` com alvo RS.
            'sefaz_rs_csf' => app(SefazRsCsfProvider::class),
            // Certidão de débitos da SEFAZ-GO: ASP clássico, público, sem captcha e sem login. São
            // DOIS passos e o primeiro (confirmação do nome) NÃO emite — foi o que permitiu medir o
            // contrato inteiro de graça. Servido para `cnd_estadual` com alvo GO.
            'sefaz_go_certidao' => app(SefazGoCertidaoProvider::class),
            // Certidão de débitos tributários da SEFAZ-BA (DSCRE): ASP.NET WebForms público, sem
            // captcha; o documento é PDF do Crystal Reports. Servido para `cnd_estadual` com alvo BA.
            'sefaz_ba_dscre' => app(SefazBaDscreProvider::class),
            // Certidão Tributária da SEFAZ-MS (PNDFIS): portal público com captcha de IMAGEM próprio,
            // resolvido por OCR comprado. Quatro passos, e o `Validar` é de graça — é ele que diz se o
            // contribuinte já tem certidão válida. Servido para `cnd_estadual` com alvo MS.
            'sefaz_ms_pndfis' => app(SefazMsPndfisProvider::class),
            'sefaz_mt_cnd' => app(SefazMtCndProvider::class),
            'sefaz_ma_cnd' => app(SefazMaCndProvider::class),
            'sefaz_pr_cnd' => app(SefazPrCndProvider::class),
            'sefaz_ap_certidao' => app(\App\Services\Consultas\Providers\SefazApCertidaoProvider::class),
            'sefaz_pb_certidao' => app(\App\Services\Consultas\Providers\SefazPbCertidaoProvider::class),
            'sefaz_df_certidao' => app(\App\Services\Consultas\Providers\SefazDfCertidaoProvider::class),
            'sefaz_am_certidao' => app(\App\Services\Consultas\Providers\SefazAmCertidaoProvider::class),
            'sefaz_ce_certidao' => app(\App\Services\Consultas\Providers\SefazCeCertidaoProvider::class),
            'sefaz_pi_certidao' => app(\App\Services\Consultas\Providers\SefazPiCertidaoProvider::class),
            'sefaz_ro_certidao' => app(\App\Services\Consultas\Providers\SefazRoCertidaoProvider::class),
            'sefaz_to_certidao' => app(\App\Services\Consultas\Providers\SefazToCertidaoProvider::class),
            'sefaz_al_certidao' => app(\App\Services\Consultas\Providers\SefazAlCertidaoProvider::class),
            'sefaz_sc_certidao' => app(\App\Services\Consultas\Providers\SefazScCertidaoProvider::class),
            'sefaz_rr_certidao' => app(\App\Services\Consultas\Providers\SefazRrCertidaoProvider::class),
            'sefaz_se_certidao' => app(\App\Services\Consultas\Providers\SefazSeCertidaoProvider::class),
            'sefaz_pe_regularidade' => app(\App\Services\Consultas\Providers\SefazPeCertidaoProvider::class),
            'sefaz_sp_certidao' => app(\App\Services\Consultas\Providers\SefazSpCertidaoProvider::class),
            // TCU — webservices públicos SEM AUTENTICAÇÃO de certidão consolidada e CNI
            // (inidôneo/inabilitado), no lugar da revenda InfoSimples. Troca STAGED por fonte:
            // `{CertidaoTcu,TcuCniInidoneo,TcuCniInabilitado}Fonte::provider()` lê
            // `config('consultas.{chave}_provider')`, default `infosimples`. Sem fallback: falha
            // do caminho nativo vira retry sem cobrar (mesmo padrão do Portal da Transparência).
            'tcu_certidoes' => app(TcuCertidoesProvider::class),
            // Fonte cuja etapa 1 é HUMANA (a origem não tem porta automática): aceita o pedido sem
            // sair para a rede e deixa o motor assíncrono entregar. Ver o docblock do provider.
            'assistido' => app(\App\Services\Consultas\Assistido\AtendimentoAssistidoProvider::class),
            // Origem sem porta automática cujo protocolo é MANDAR UM E-MAIL com o requerimento
            // anexo (TJSP/DEPRO, criminal de 2º grau). Protocola sozinho, ao contrário do
            // `assistido`; a entrega continua chegando pelo `CertidaoEmailIngestor`.
            'requerimento_email' => app(\App\Services\Consultas\Requerimento\RequerimentoEmailProvider::class),
            default => throw new \RuntimeException("Provider não suportado: {$nome}"),
        };

        // Já observado (ex.: fake de teste registrado no container) não é envolvido de novo —
        // dupla observação contaria o mesmo voto duas vezes.
        if ($provider instanceof ProviderObservado) {
            return $provider;
        }

        return new ProviderObservado(
            $provider,
            app(FonteSaudeService::class),
            app(FonteRegistry::class),
            $contextoTecnico ?? app(\App\Services\Provedores\RegistroCustoProvedor::class),
            $contextoTecnico !== null
                ? new \App\Services\Provedores\RegistroTempoChamada($contextoTecnico)
                : app(\App\Services\Provedores\RegistroTempoChamada::class),
        );
    }
}
