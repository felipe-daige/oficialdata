<?php

namespace App\Services\Consultas;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteCertidaoDireta;
use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\Fontes\Advocacia\CeatDigitalTrtDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CeatDigitalTrtFonte;
use App\Services\Consultas\Fontes\Advocacia\CeatTrtDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CeatTrtFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoMpfDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoMpfFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoMptDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoMptFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoStjDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoStjFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf3DiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf3Fonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf6DiretaFonteBase;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf6FonteBase;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrfDiretaFonteBase;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrfFonteBase;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaApFonte;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaBaFonte;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaGoFonte;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMaFonte;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMgFonte;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMsFonte;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMtFonte;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaPbFonte;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaPeFonte;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaPrFonte;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaRsFonte;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaSpFonte;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualPiFonte;
use App\Services\Consultas\Fontes\Advocacia\CndMunicipalDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\JucespNireSocioDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\JucespNireSocioFonte;
use App\Services\Consultas\Fontes\Advocacia\MteCertidaoDebitosDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\MteCertidaoDebitosFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajSegundoGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspSegundoGrauFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Fontes\CndFederalDiretaFonte;
use App\Services\Consultas\Fontes\CndFederalFonte;
use App\Services\Consultas\Fontes\CndMunicipalFonte;

/**
 * Qual INSTÂNCIA de fonte roda de verdade para este alvo: a do provedor ou o caminho DIRETO
 * (robô/certificado próprio) que a substitui em parte da cobertura.
 *
 * 🔴 Existe porque a decisão morava só dentro do `ProcessarConsultaJob`, e qualquer outro caminho
 * que re-execute uma fonte — hoje o `consultas:backfill-fonte` — pegava a instância do provedor e
 * ia parar num endpoint que já se sabe que não entrega. Medido em 2026-09-03: backfillar
 * `cnd_estadual` de um alvo de MG pelo registry mandaria a chamada para
 * `sefaz/mg/certidao-debitos`, que em MG exige credencial GOV.BR e devolve erro BILLABLE — R$ 0,28
 * por linha, sem certidão, exatamente o que o caminho direto existe para evitar.
 *
 * Regra comum aos três: a troca acontece ANTES da dedup por chave persistida, porque a chave
 * gravada é a do caminho que ROdou. Conferir a dedup com a chave do outro caminho faria o retry
 * re-executar — e em cartório/órgão re-executar é EMITIR de novo, cobrado.
 */
class CaminhoDiretoResolver
{
    /**
     * Chave VENDIDA → chave do caminho DIRETO. É o mesmo pareamento que `efetiva()` faz em
     * INSTÂNCIAS, dito em chaves — porque quem persiste, precifica e renderiza trabalha com a chave,
     * não com o objeto.
     *
     * 🔴 Um produto, dois caminhos: o lote vende `cnd_federal` e o job executa `cnd_federal_direta`.
     * Tudo que casa "o que foi vendido" com "o que rodou" precisa deste mapa, e quem não tem cai em
     * silêncio: no lote 571 (2026-09-04) a reconsulta da CND Federal saiu a **R$ 0,00**, porque
     * `RetryConsultaService` precificava sobre `fontes_selecionadas` (a chave vendida) e lia o preço
     * pela chave do erro (a que rodou).
     */
    public const CAMINHOS_DIRETOS = [
        'registradores_certidao' => 'registradores_certidao_direta',
        'registradores_matricula' => 'registradores_matricula_direta',
        'cnd_municipal' => 'cnd_municipal_direta',
        'cnd_estadual' => 'cnd_estadual_direta_mg',
        'cnd_federal' => 'cnd_federal_direta',
        // Certidão de imóvel rural (ITR), 24/12/2026: o quarto tipo da tela de certidões da Receita.
        'nirf_imovel' => 'nirf_imovel_direta',
        // CCIR do Incra, 25/12/2026: tela pública do SNCR pelo atendente nosso no rpa-1.
        'sncr_ccir' => 'sncr_ccir_direta',
        // TJSP, os dois graus (2026-09-08). Estas duas SAÍRAM da prateleira em 2026-09-06, quando
        // a leitura própria do e-SAJ passou a entregar mais por menos (2º grau: 493 processos
        // contra 125, R$ 0,00 contra R$ 0,20, 0,1 s contra 3,5 s — ver `$fontesPesquisaProcessual`
        // em `config/advocacia.php`). Trocar a vitrine, porém, não alcança o LOTE JÁ VENDIDO: ele
        // guarda a chave antiga, e retry, backfill e pendência continuavam mirando o endpoint que
        // já se sabia morto. Foi o lote 570 — 18 tentativas em três dias contra um `600`, estorno
        // de R$ 0,20 e o cliente sem o Agravo de Instrumento que a leitura própria acha em 1 s.
        'tjsp_primeiro_grau' => 'tjsp_esaj_primeiro_grau',
        'tjsp_segundo_grau' => 'tjsp_esaj_segundo_grau',
        // JUCESP, busca inversa do sócio (2026-09-09). A paga raspa o MESMO portal por baixo, só
        // que cobrando R$ 0,28 — e o robô entregou as MESMAS 7 empresas do mesmo alvo, no mesmo
        // dia, a R$ 0,00. A paridade exigiu destravar as inativas: no padrão o portal devolve 4
        // das 7, e trocar o caminho sem isso perderia 3 em silêncio.
        'jucesp_nire_socio' => 'jucesp_nire_socio_direta',
        // TJSP, as 5 certidões de distribuição do SAJ (2026-09-11, pendência #21). A revenda
        // cobrava R$ 0,24 para protocolar e R$ 0,20 por conferência nas telas públicas de
        // `esaj.tjsp.jus.br/sco` — as mesmas que imprimem "Esta certidão é sem custas". Protocolo
        // e conferência têm gates SEPARADOS: ver `TjspDistribuicaoDiretaFonteBase`.
        'certidao_tjsp_falencias' => 'certidao_tjsp_falencias_direta',
        'certidao_tjsp_inventarios' => 'certidao_tjsp_inventarios_direta',
        'certidao_tjsp_civel' => 'certidao_tjsp_civel_direta',
        'certidao_tjsp_criminal' => 'certidao_tjsp_criminal_direta',
        'certidao_tjsp_execucao_penal' => 'certidao_tjsp_execucao_penal_direta',
        // TJMS (2026-09-11): o MESMO produto SAJ, com chave de captcha própria e modelos 91–95.
        // A vendida cobre só o cível, e é o que o caminho direto cobre.
        'certidao_tjms' => 'certidao_tjms_direta',
        // TJSP, as 3 certidões do EPROC (2026-09-18, pendência #38). Baixar em
        // `certidoes.tjsp.jus.br` é HTTP público (provado nos pedidos 2502822, 2515707 e 2488753,
        // que a revenda protocolou), então `conferenteDaEtapa2()` age só com `pronta()`. Pedir exige
        // a conta GOV.BR prata/ouro do dono: `protocoloPronto()` exige a trava
        // `eproc_certidoes.protocolo_direto` E a sessão gov.br viva — sessão caída, `efetiva()`
        // mantém a revenda no protocolo (contrato medido em 2026-09-29, pedido 2678909).
        'certidao_tjsp' => 'certidao_tjsp_direta',
        'certidao_tjsp_civel_2grau' => 'certidao_tjsp_civel_2grau_direta',
        'certidao_tjsp_criminal_eproc' => 'certidao_tjsp_criminal_eproc_direta',
        // Justiça Federal, Certidão Unificada do CJF (2026-09-27). A revenda cobrava R$ 0,23 médio
        // (33 chamadas no ledger) por uma certidão GRATUITA na origem, cujo reCAPTCHA v3 está
        // desligado no próprio front. Ao contrário das do SAJ/eproc acima, estas são de UMA etapa
        // (PDF pelo SSE em 10–24 s; o que atrasa vem por e-mail), então não são
        // `FonteCertidaoDireta`: a troca é o ramo explícito em `efetiva()`, só para CNPJ.
        'certidao_trf' => 'certidao_trf_direta',
        'certidao_trf_criminal' => 'certidao_trf_criminal_direta',
        // STJ (2026-09-28). A revenda cobrava R$ 0,187 médio (30 chamadas) pelo MESMO PDF que o
        // formulário público do tribunal devolve em ~0,4 s, sem captcha e sem login. Uma etapa,
        // PF e PJ — troca pelo ramo explícito em `efetiva()`, como a do CJF.
        'certidao_stj' => 'certidao_stj_direta',
        // MPF (2026-09-28). A revenda cobrava R$ 0,25 médio (26 chamadas) pelo MESMO PDF que o
        // portal do MPF emite de graça — o robô só ganha o token do Turnstile. PF e PJ, uma etapa.
        'certidao_mpf' => 'certidao_mpf_direta',
        // TRF3 (2026-09-28). A revenda (`tribunal/trf3/certidao-distr`) está PAUSADA na InfoSimples e
        // a certidão nunca chegou a vender; o robô passa o Akamai e o Turnstile do formulário público.
        'certidao_trf3' => 'certidao_trf3_direta',
        // TRF6 (2026-09-28). A revenda cobrava R$ 0,24 e consultava só o portal do PJe; a direta
        // consulta os DOIS portais do tribunal (PJe + eproc), e por isso entrega mais que ela.
        'certidao_trf6_civel' => 'certidao_trf6_civel_direta',
        'certidao_trf6_criminal' => 'certidao_trf6_criminal_direta',
        // MPT (2026-09-28). A revenda cobrava R$ 0,22 médio pelo MESMO HTML que o site da PRT
        // devolve; aqui o custo é só o reCAPTCHA comprado (~R$ 0,01–0,02). PF e PJ, uma etapa.
        'certidao_mpt' => 'certidao_mpt_direta',
        // CEAT Digital (2026-09-28). A revenda cobrava R$ 0,24 e publicava o acervo eletrônico só em
        // 3 TRTs; o app de certidões do PJe de cada tribunal emite a MESMA certidão por HTTP + captcha
        // de imagem comprado (~R$ 0,015). Uma etapa, PF e PJ. 🔴 Só a DIGITAL: a certidão imprime
        // "não contempla processos físicos", então a `ceat_trt` física não tem par aqui.
        'ceat_trt_digital' => 'ceat_trt_digital_direta',
        // CEAT "física" (2026-09-28) — SÓ nos TRTs cuja CEAT oficial é o próprio app do PJe, onde a
        // revenda já entregava esse documento. Os de sistema próprio seguem na vendida.
        'ceat_trt' => 'ceat_trt_direta',
        // MTE, certidão de débitos trabalhistas (2026-09-28). A revenda cobrava R$ 0,275 médio (20
        // chamadas) pela MESMA certidão gratuita que o eProcesso da SIT emite para qualquer CPF/CNPJ
        // na tela logada. Emite pela aba do login humano (gov.br + Turnstile invisível). Uma etapa,
        // PF e PJ. 🔴 SEM fallback: `pronta()` olha só a liberação.
        'mte_certidao_debitos' => 'mte_certidao_debitos_direta',
    ];

    public function __construct(
        private CndMunicipalDiretaFonte $municipal = new CndMunicipalDiretaFonte,
        private CndEstadualDiretaMgFonte $estadualMg = new CndEstadualDiretaMgFonte,
        private CndFederalDiretaFonte $federal = new CndFederalDiretaFonte,
        private TjspEsajPrimeiroGrauFonte $tjspEsaj1 = new TjspEsajPrimeiroGrauFonte,
        private TjspEsajSegundoGrauFonte $tjspEsaj2 = new TjspEsajSegundoGrauFonte,
        private ?JucespNireSocioDiretaFonte $jucespSocio = null,
        private CndEstadualDiretaRsFonte $estadualRs = new CndEstadualDiretaRsFonte,
        private CndEstadualPiFonte $estadualPi = new CndEstadualPiFonte,
        private CndEstadualDiretaGoFonte $estadualGo = new CndEstadualDiretaGoFonte,
        private CndEstadualDiretaBaFonte $estadualBa = new CndEstadualDiretaBaFonte,
        private CndEstadualDiretaMsFonte $estadualMs = new CndEstadualDiretaMsFonte,
        private CndEstadualDiretaMtFonte $estadualMt = new CndEstadualDiretaMtFonte,
        private CndEstadualDiretaMaFonte $estadualMa = new CndEstadualDiretaMaFonte,
        private CndEstadualDiretaPrFonte $estadualPr = new CndEstadualDiretaPrFonte,
        private CndEstadualDiretaApFonte $estadualAp = new CndEstadualDiretaApFonte,
        private CndEstadualDiretaPeFonte $estadualPe = new CndEstadualDiretaPeFonte,
        private CndEstadualDiretaSpFonte $estadualSp = new CndEstadualDiretaSpFonte,
        private CndEstadualDiretaPbFonte $estadualPb = new CndEstadualDiretaPbFonte,
        private \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaDfFonte $estadualDf = new \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaDfFonte,
        private \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaAmFonte $estadualAm = new \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaAmFonte,
        private \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaCeFonte $estadualCe = new \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaCeFonte,
        private \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaAlFonte $estadualAl = new \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaAlFonte,
        private \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaScFonte $estadualSc = new \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaScFonte,
        private \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaPiFonte $estadualDiretaPi = new \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaPiFonte,
        private \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaRoFonte $estadualRo = new \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaRoFonte,
        private \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaToFonte $estadualTo = new \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaToFonte,
        private \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaRrFonte $estadualRr = new \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaRrFonte,
        private \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaSeFonte $estadualSe = new \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaSeFonte,
    ) {
        $this->jucespSocio ??= app(JucespNireSocioDiretaFonte::class);
    }

    /**
     * A fonte que deve rodar para este alvo — a própria, ou o caminho direto que a cobre.
     *
     * Cada gate é diferente de propósito, e a diferença é econômica:
     *
     *  - MUNICIPAL: sem `pronta()`. O provedor não cobre o município de um jeito nem de outro,
     *    então não há o que preservar.
     *  - ESTADUAL MG: exige `pronta()`. A `cnd_estadual` do provedor EXISTE para MG (ela só não
     *    entrega), e trocar por um caminho não liberado — ou sem certificado configurado — seria
     *    trocar uma falha que explica por uma que não explica.
     *  - FEDERAL: exige `pronta()`, e aqui o gate carrega o peso todo. A `cnd_federal` do provedor
     *    ENTREGA, em segundos, por R$ 0,30. A direta entrega de graça, em dezenas de minutos, e às
     *    vezes não entrega (a porta da Receita é probabilística). Trocar por padrão pioraria a
     *    experiência de todo mundo para economizar centavos, então `pronta()` exige liberação
     *    explícita em `advocacia.fontes_publicas_liberadas`.
     *
     * Quando a troca acontece e o robô não passa, a fonte devolve INDETERMINADO — nunca
     * "Positiva". Falha de captcha não é veredito sobre o contribuinte.
     */
    public function efetiva(Fonte $fonte, array $alvo): Fonte
    {
        if ($fonte instanceof \App\Services\Consultas\Fontes\CndEstadualPropriaFonte) {
            $origem = match (strtoupper(trim((string) ($alvo['uf'] ?? '')))) {
                'MG' => $this->estadualMg,
                'RS' => $this->estadualRs,
                'GO' => $this->estadualGo,
                'BA' => $this->estadualBa,
                'MS' => $this->estadualMs,
                'MT' => $this->estadualMt,
                'MA' => $this->estadualMa,
                'AP' => $this->estadualAp,
                'PB' => $this->estadualPb,
                'DF' => $this->estadualDf,
                'AM' => $this->estadualAm,
                'CE' => $this->estadualCe,
                'RR' => $this->estadualRr,
                // SP e SC abriram em 08-09/12/2026 e faltavam aqui (a lista da tela também não tinha SC).
                'SP' => $this->estadualSp,
                'SC' => $this->estadualSc,
                'PI' => $this->estadualDiretaPi,
                'RO' => $this->estadualRo,
                'TO' => $this->estadualTo,
                // SE abriu em 09/12/2026 (robô com login A1 da casa, CNPJ e CPF).
                'SE' => $this->estadualSe,
                'AL' => $this->estadualAl,
                default => null,
            };

            return $origem === null ? $fonte
                : new \App\Services\Consultas\Fontes\CndEstadualApiFonte($origem, $fonte->chave());
        }

        if ($fonte->chave() === 'registradores_matricula'
            && config('consultas.registradores.direta.protocolo.matricula', false)) {
            // Cutover explícito: configuração/saúde/alvo não devolvem a emissão à revenda paga.
            return $this->direta($fonte) ?? throw new \LogicException('Caminho próprio de matrícula ausente no registry.');
        }
        if ($fonte->chave() === 'registradores_certidao'
            && config('consultas.registradores.direta.protocolo.certidao', false)) {
            return $this->direta($fonte) ?? throw new \LogicException('Caminho próprio de inteiro teor ausente no registry.');
        }

        if ($fonte instanceof CndMunicipalFonte && $this->municipal->aplicavelPara($alvo)) {
            return $this->municipal;
        }

        // A API estadual vende execução própria. Uma UF com caminho nosso NUNCA volta à revenda,
        // inclusive se o gate mudar entre orçamento, aceite e execução do job.
        //
        // 🔴 **EXCEÇÃO EXPLÍCITA desde 10/11/2026, por decisão do Felipe** (*"permito ... as 10 UF
        // sem caminho"*): as UFs em `api.cnd_estadual_revenda_ufs` saem pela REVENDA neste canal,
        // em vez de recusar. É a primeira vez que a regra *"API própria nunca executa o provider de
        // revenda herdado"* é aberta, e ela continua valendo para todo o resto — inclusive para as
        // UFs cujo caminho nosso existe e está com o gate fechado, que seguem recusando de graça.
        //
        // ⚠️ A lista é EXPLÍCITA de propósito, não derivada de "não tem caminho próprio". Derivar
        // faria as 14 UFs de gate fechado caírem na revenda no dia em que alguém mexesse no gate —
        // e vender revenda onde estamos construindo caminho nosso é decisão comercial, não efeito
        // colateral. Quem está nela paga a FAIXA DE REVENDA (R$ 0,66 / R$ 0,39), e é
        // `FaixaPrecoApi` quem garante isso, perguntando ao resolver qual fonte de fato roda.
        if ($fonte instanceof CndEstadualFonte && ($alvo['canal'] ?? '') === 'api') {
            $uf = strtoupper(trim((string) ($alvo['uf'] ?? '')));
            if ($uf === CndEstadualDiretaPeFonte::UF && ($alvo['_cnd_pe_propria'] ?? $this->estadualPe->liberada()) === true) {
                return new \App\Services\Consultas\Fontes\CndEstadualApiFonte($this->estadualPe);
            }

            $propria = match ($uf) {
                'MG' => $this->estadualMg,
                'RS' => $this->estadualRs,
                'GO' => $this->estadualGo,
                'BA' => $this->estadualBa,
                'MS' => $this->estadualMs,
                'MT' => $this->estadualMt,
                'MA' => $this->estadualMa,
                'AP' => $this->estadualAp,
                'SP' => $this->estadualSp,
                'PB' => $this->estadualPb,
                'DF' => $this->estadualDf,
                'AM' => $this->estadualAm,
                'CE' => $this->estadualCe,
                'AL' => $this->estadualAl,
                'SC' => $this->estadualSc,
                'PI' => $this->estadualDiretaPi,
                'RO' => $this->estadualRo,
                'TO' => $this->estadualTo,
                'RR' => $this->estadualRr,
                'SE' => $this->estadualSe,
                default => new \App\Services\Consultas\Fontes\CndEstadualApiIndisponivelFonte,
            };

            if (! $propria instanceof \App\Services\Consultas\Fontes\CndEstadualApiIndisponivelFonte) {
                return new \App\Services\Consultas\Fontes\CndEstadualApiFonte($propria);
            }

            // Sem caminho nosso: só a UF autorizada à revenda segue; as demais recusam de graça.
            // `aplicavelPara()` fica no `&&` porque a revenda também recusa por cobertura, janela do
            // portal e credencial gov.br — autorizar a UF não a torna consultável a qualquer hora.
            if (! in_array(strtoupper((string) ($alvo['uf'] ?? '')), array_map('strtoupper', (array) config('api.cnd_estadual_revenda_ufs', [])), true)
                || ! $fonte->aplicavelPara($alvo)) {
                return $propria;
            }

            return $fonte;
        }

        if ($fonte instanceof CndEstadualFonte
            && $this->ligada($this->estadualMg)
            && $this->estadualMg->aplicavelPara($alvo)) {
            return $this->estadualMg;
        }

        //  - ESTADUAL RS: exige `pronta()` (liberação). Mesma chave `cnd_estadual`, só o provider
        //    muda — por isso NÃO está em `CAMINHOS_DIRETOS`, ver `CndEstadualDiretaRsFonte`.
        if ($fonte instanceof CndEstadualFonte
            && $this->ligada($this->estadualRs)
            && $this->estadualRs->aplicavelPara($alvo)) {
            return $this->estadualRs;
        }

        //  - ESTADUAL GO, BA e MS: mesma regra do RS — mesma chave `cnd_estadual`, só o provider muda,
        //    cada uma com gate próprio que NASCE FECHADO. Enquanto o gate não abre, a UF segue na
        //    InfoSimples, e fechá-lo de novo é a saída de emergência sem deploy. Uma UF por ramo de
        //    propósito: o par 1:1 de `CAMINHOS_DIRETOS` já é da de MG, e abrir exceção ali
        //    quebraria preço, card único, estorno e renovação (ver `CndEstadualDiretaPortalFonteBase`).
        foreach ([$this->estadualGo, $this->estadualBa, $this->estadualMs, $this->estadualMt, $this->estadualMa, $this->estadualPr, $this->estadualAp, $this->estadualPe, $this->estadualSp, $this->estadualPb, $this->estadualDf, $this->estadualAm, $this->estadualCe, $this->estadualAl, $this->estadualSc, $this->estadualRr, $this->estadualSe, $this->estadualRo, $this->estadualTo, $this->estadualDiretaPi] as $portal) {
            if ($fonte instanceof CndEstadualFonte && $this->ligada($portal) && $portal->aplicavelPara($alvo)) {
                return $portal;
            }
        }

        // A revenda do PI usa duas etapas enquanto o caminho próprio da web estiver fechado.
        if ($fonte instanceof CndEstadualFonte && ($revendaPi = $this->cndEstadualPiEmDuasEtapas($alvo))) {
            return $revendaPi;
        }

        if ($fonte instanceof CndFederalFonte
            && $this->ligada($this->federal)
            && $this->federal->aplicavelPara($alvo)) {
            return $this->federal;
        }

        //  - TJSP (os dois graus): exige `pronta()`, e o gate é o que devolve a saída de emergência.
        //    A paga continua REGISTRADA de propósito — "segue registrada como queda", diz a decisão
        //    de 2026-09-06 —, então se o portal do TJSP cair a resposta é tirar a leitura própria de
        //    `advocacia.fontes_publicas_liberadas`: `pronta()` vira `false`, a troca deixa de
        //    acontecer e a paga volta a rodar, sem deploy. Sem este gate a troca seria irreversível
        //    e o fallback existiria só no papel.
        if ($fonte instanceof TjspPrimeiroGrauFonte
            && $this->ligada($this->tjspEsaj1)
            && $this->tjspEsaj1->aplicavelPara($alvo)) {
            return $this->tjspEsaj1;
        }

        if ($fonte instanceof TjspSegundoGrauFonte
            && $this->ligada($this->tjspEsaj2)
            && $this->tjspEsaj2->aplicavelPara($alvo)) {
            return $this->tjspEsaj2;
        }

        //  - JUCESP (busca inversa do sócio): exige `pronta()`, que aqui cobre robô E solucionador.
        //    Mesmo desenho de saída de emergência do TJSP: a paga segue registrada, e desligar a
        //    direta em `advocacia.fontes_publicas_liberadas` faz a troca parar de acontecer sem
        //    deploy. ⚠️ A direta ESTENDE a paga para reusar `mapearSucesso()`, então o
        //    `instanceof` da paga casaria com ela também — o guard explícito evita que uma
        //    execução já trocada volte a passar por aqui.
        if ($fonte instanceof JucespNireSocioFonte
            && ! $fonte instanceof JucespNireSocioDiretaFonte
            && $this->ligada($this->jucespSocio)) {
            return $this->jucespSocio;
        }

        //  - Justiça Federal (CJF): exige `pronta()` — liberação em `advocacia.fontes_publicas_liberadas`
        //    mais RPA configurado —, e o alvo PJ. Mesma saída de emergência do TJSP: a revenda segue
        //    registrada, e tirar a direta da lista devolve a certidão a ela sem deploy. A direta é
        //    achada pela CHAVE no registry, pelo mapa acima — sem instância nova por família.
        if ($fonte instanceof CertidaoTrfFonteBase) {
            $direta = app(FonteRegistry::class)->get(self::CAMINHOS_DIRETOS[$fonte->chave()] ?? '');

            if ($direta instanceof CertidaoTrfDiretaFonteBase
                && $this->ligada($direta)
                && $direta->aplicavelPara($alvo)) {
                return $direta;
            }
        }

        //  - STJ: exige `pronta()` (liberação em `advocacia.fontes_publicas_liberadas`). Mesma saída de
        //    emergência: a revenda segue registrada e volta sozinha se a direta sair da lista.
        if ($fonte instanceof CertidaoStjFonte) {
            $direta = app(FonteRegistry::class)->get(self::CAMINHOS_DIRETOS[$fonte->chave()]);

            if ($direta instanceof CertidaoStjDiretaFonte && $this->ligada($direta) && $direta->aplicavelPara($alvo)) {
                return $direta;
            }
        }

        //  - MPF: mesma regra do STJ — `pronta()` exige a liberação e o nó de RPA.
        //  - TRF3 e TRF6: mesma regra do STJ/MPF — `pronta()` exige a liberação e o nó de RPA. As
        //    vendidas seguem registradas; tirar a direta da lista devolve a certidão a elas.
        if ($fonte instanceof CertidaoTrf3Fonte) {
            $direta = app(FonteRegistry::class)->get(self::CAMINHOS_DIRETOS[$fonte->chave()]);

            if ($direta instanceof CertidaoTrf3DiretaFonte && $this->ligada($direta) && $direta->aplicavelPara($alvo)) {
                return $direta;
            }
        }

        if ($fonte instanceof CertidaoTrf6FonteBase) {
            $direta = app(FonteRegistry::class)->get(self::CAMINHOS_DIRETOS[$fonte->chave()] ?? '');

            if ($direta instanceof CertidaoTrf6DiretaFonteBase && $this->ligada($direta) && $direta->aplicavelPara($alvo)) {
                return $direta;
            }
        }

        if ($fonte instanceof CertidaoMpfFonte) {
            $direta = app(FonteRegistry::class)->get(self::CAMINHOS_DIRETOS[$fonte->chave()]);

            if ($direta instanceof CertidaoMpfDiretaFonte && $this->ligada($direta) && $direta->aplicavelPara($alvo)) {
                return $direta;
            }
        }

        //  - MPT: mesma regra — `pronta()` exige a liberação e um solver de captcha com chave.
        if ($fonte instanceof CertidaoMptFonte) {
            $direta = app(FonteRegistry::class)->get(self::CAMINHOS_DIRETOS[$fonte->chave()]);

            if ($direta instanceof CertidaoMptDiretaFonte && $this->ligada($direta) && $direta->aplicavelPara($alvo)) {
                return $direta;
            }
        }

        //  - CEAT Digital: mesma regra — `pronta()` exige a liberação e o 2Captcha. A direta cobre MAIS
        //    TRTs que a vendida; onde ela não se aplica, a vendida segue (revenda ou indisponível).
        if ($fonte instanceof CeatDigitalTrtFonte) {
            $direta = app(FonteRegistry::class)->get(self::CAMINHOS_DIRETOS[$fonte->chave()]);

            if ($direta instanceof CeatDigitalTrtDiretaFonte && $this->ligada($direta) && $direta->aplicavelPara($alvo)) {
                return $direta;
            }
        }

        //  - CEAT (a vendida "física"): só a `CeatTrtFonte` exata — a digital estende ela e tem par próprio acima.
        if ($fonte instanceof CeatTrtFonte && ! $fonte instanceof CeatDigitalTrtFonte) {
            $direta = app(FonteRegistry::class)->get(self::CAMINHOS_DIRETOS[$fonte->chave()]);

            if ($direta instanceof CeatTrtDiretaFonte && $this->ligada($direta) && $direta->aplicavelPara($alvo)) {
                return $direta;
            }
        }

        //  - Imóvel rural (ITR): mesma regra da CND Federal. Só troca liberada, com atendente vivo e com o
        //    NIRF/CIB no formato da origem; fora disso a `nirf_imovel` segue na revenda.
        if ($fonte->chave() === 'nirf_imovel') {
            $direta = app(FonteRegistry::class)->get(self::CAMINHOS_DIRETOS['nirf_imovel']);

            if ($direta instanceof \App\Services\Consultas\Fontes\NirfImovelDiretaFonte
                && $this->ligada($direta) && $direta->aplicavelPara($alvo)) {
                return $direta;
            }
        }

        //  - CCIR: mesma regra. Só troca liberada, com atendente vivo e com o trio do imóvel + titular.
        if ($fonte->chave() === 'sncr_ccir') {
            $direta = app(FonteRegistry::class)->get(self::CAMINHOS_DIRETOS['sncr_ccir']);

            if ($direta instanceof \App\Services\Consultas\Fontes\Advocacia\SncrCcirDiretaFonte
                && $this->ligada($direta) && $direta->aplicavelPara($alvo)) {
                return $direta;
            }
        }

        //  - MTE: `pronta()` é SÓ a liberação (sem fallback, decisão do dono em 2026-09-28): com a
        //    sessão do login humano caída, a direta responde `fatal` sem cobrar, e a revenda paga
        //    não volta sozinha. Tirar da liberação é a saída de emergência sem deploy.
        if ($fonte instanceof MteCertidaoDebitosFonte) {
            $direta = app(FonteRegistry::class)->get(self::CAMINHOS_DIRETOS[$fonte->chave()]);

            if ($direta instanceof MteCertidaoDebitosDiretaFonte && $this->ligada($direta) && $direta->aplicavelPara($alvo)) {
                return $direta;
            }
        }

        //  - TJSP, certidões de distribuição (SAJ): exige `protocoloPronto()`, e não só `pronta()`.
        //    Liberar a direta liga a CONFERÊNCIA, que é leitura de pedido existente; protocolar é
        //    ato jurídico em nome do consultado, e tem chave própria desligada até o smoke com o
        //    PDF aberto. PF continua na vendida (`aplicavelPara`).
        $direta = $this->direta($fonte);
        if ($direta !== null && $direta->protocoloPronto() && $direta->aplicavelPara($alvo)) {
            return $direta;
        }

        return $fonte;
    }

    /** Resolve o contrato de revenda também para pedidos já solicitados antes do caminho próprio. */
    public function cndEstadualPiEmDuasEtapas(array $alvo): ?CndEstadualPiFonte
    {
        return $this->estadualPi->aplicavelPara($alvo) && $this->estadualPi->pronta()
            ? $this->estadualPi : null;
    }

    /**
     * A fonte que CONFERE a etapa 2 de um pedido já protocolado — a do pedido, ou o caminho direto.
     *
     * Separado de `efetiva()` porque conferir não é protocolar: ler um pedido que já existe é
     * idempotente e não depende do alvo (número, data e documento bastam), então o gate é só
     * `pronta()`. Vale para o pedido que a REVENDA protocolou — no tribunal é o mesmo pedido, e o
     * PDF baixado pelo SAJ nosso saiu com md5 idêntico ao que ela entregava (2026-09-11).
     */
    public function conferenteDaEtapa2(FonteDuasEtapas $fonte): FonteDuasEtapas
    {
        $direta = $this->direta($fonte);

        if ($fonte->chave() === 'registradores_matricula'
            && config('consultas.registradores.direta.protocolo.matricula', false)) {
            return $direta ?? throw new \LogicException('Conferente próprio de matrícula ausente no registry.');
        }
        if ($fonte->chave() === 'registradores_certidao'
            && config('consultas.registradores.direta.protocolo.certidao', false)) {
            return $direta ?? throw new \LogicException('Conferente próprio de inteiro teor ausente no registry.');
        }

        return $direta !== null && $this->ligada($direta) ? $direta : $fonte;
    }

    /** O caminho direto de certidão desta fonte vendida, quando registrado. */
    private function direta(Fonte $fonte): ?FonteCertidaoDireta
    {
        return self::certidaoDiretaDe($fonte->chave());
    }

    /**
     * O caminho direto de certidão de uma chave VENDIDA, quando registrado — pela CHAVE, sem instanciar o resolver.
     *
     * Estática porque `FonteCertidaoInfoSimples::pronta()` precisa da mesma resposta e roda no
     * caminho quente (a vitrine monta 153 cards): construir o resolver ali criaria meia dúzia de
     * fontes por card, e copiar o mapa é o erro que este arquivo existe para não cometer
     * ([[project-par-caminho-direto-duas-direcoes]]: "nunca copiar o mapa — cada cópia envelheceu
     * torta"). O `FonteRegistry` é singleton e não chama `pronta()` ao construir, então não há
     * recursão por aqui.
     */
    public static function certidaoDiretaDe(string $chaveVendida): ?FonteCertidaoDireta
    {
        // Quem decide é o PAR declarado mais o tipo da direta: assim um tribunal novo entra pelo
        // mapa, sem um `instanceof` por família de fonte vendida.
        $direta = app(FonteRegistry::class)->get(self::CAMINHOS_DIRETOS[$chaveVendida] ?? '');

        return $direta instanceof FonteCertidaoDireta ? $direta : null;
    }

    /**
     * O caminho direto desta vendida entrega SOZINHO — protocolo E conferência?
     *
     * 🔴 É `protocoloPronto()`, nunca `pronta()`, e a diferença é o produto inteiro: `pronta()`
     * libera só a CONFERÊNCIA, que lê pedido que já existe. Uma vendida de pé sobre uma direta que
     * só confere seria um card à venda incapaz de PROTOCOLAR — o cliente compraria uma certidão que
     * nunca seria pedida ao tribunal. É a mesma exigência que `efetiva()` faz para trocar a
     * instância, e por isso mora no mesmo lugar.
     */
    public static function diretaBastaSozinha(string $chaveVendida): bool
    {
        $registro = app(FonteRegistry::class);

        // CND Federal (22/12/2026): o robô do portal novo emite PF e PJ com as mesmas exigências da
        // revenda (CPF pede nascimento nas duas), então cobre a vendida INTEIRA. Antes era robô contra
        // uma porta probabilística e ficava fora deste par.
        if ($chaveVendida === 'cnd_federal') {
            $direta = $registro->get(self::CAMINHOS_DIRETOS['cnd_federal']);

            return $direta !== null && $direta->pronta() && ! $registro->bloqueioHumano($direta->chave());
        }

        $direta = self::certidaoDiretaDe($chaveVendida);

        return $direta?->protocoloPronto() === true && ! $registro->bloqueioHumano($direta->chave());
    }

    /**
     * Caminho direto que pode receber a troca agora: pronto e sem ninguém mandando desligar.
     *
     * 🔴 É o botão de desligar de TODO caminho próprio condicional, sem deploy: a chave da direta em
     * `CONSULTAS_FONTES_PAUSADAS`, o provider dela em `CONSULTAS_PROVEDOR_<NOME>_ATIVO=false` ou a
     * linha fechada à mão no console devolvem o alvo à fonte vendida. Antes só o gate de lançamento
     * fazia isso; pausar o provider deixava a troca acontecer e o job recusava ("indisponível"), sem
     * voltar à vendida. O breaker automático NÃO entra aqui: desligar é decisão humana.
     */
    private function ligada(Fonte $direta): bool
    {
        return $direta->pronta() && ! app(FonteRegistry::class)->bloqueioHumano($direta->chave());
    }
}
