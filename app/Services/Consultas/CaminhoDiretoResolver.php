<?php

namespace App\Services\Consultas;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMgFonte;
use App\Services\Consultas\Fontes\Advocacia\CndMunicipalDiretaFonte;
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
        'cnd_municipal' => 'cnd_municipal_direta',
        'cnd_estadual' => 'cnd_estadual_direta_mg',
        'cnd_federal' => 'cnd_federal_direta',
        // TJSP, os dois graus (2026-09-08). Estas duas SAÍRAM da prateleira em 2026-09-06, quando
        // a leitura própria do e-SAJ passou a entregar mais por menos (2º grau: 493 processos
        // contra 125, R$ 0,00 contra R$ 0,20, 0,1 s contra 3,5 s — ver `$fontesPesquisaProcessual`
        // em `config/advocacia.php`). Trocar a vitrine, porém, não alcança o LOTE JÁ VENDIDO: ele
        // guarda a chave antiga, e retry, backfill e pendência continuavam mirando o endpoint que
        // já se sabia morto. Foi o lote 570 — 18 tentativas em três dias contra um `600`, estorno
        // de R$ 0,20 e o cliente sem o Agravo de Instrumento que a leitura própria acha em 1 s.
        'tjsp_primeiro_grau' => 'tjsp_esaj_primeiro_grau',
        'tjsp_segundo_grau' => 'tjsp_esaj_segundo_grau',
    ];

    public function __construct(
        private CndMunicipalDiretaFonte $municipal = new CndMunicipalDiretaFonte,
        private CndEstadualDiretaMgFonte $estadualMg = new CndEstadualDiretaMgFonte,
        private CndFederalDiretaFonte $federal = new CndFederalDiretaFonte,
        private TjspEsajPrimeiroGrauFonte $tjspEsaj1 = new TjspEsajPrimeiroGrauFonte,
        private TjspEsajSegundoGrauFonte $tjspEsaj2 = new TjspEsajSegundoGrauFonte,
    ) {}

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
        if ($fonte instanceof CndMunicipalFonte && $this->municipal->aplicavelPara($alvo)) {
            return $this->municipal;
        }

        if ($fonte instanceof CndEstadualFonte
            && $this->estadualMg->pronta()
            && $this->estadualMg->aplicavelPara($alvo)) {
            return $this->estadualMg;
        }

        if ($fonte instanceof CndFederalFonte
            && $this->federal->pronta()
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
            && $this->tjspEsaj1->pronta()
            && $this->tjspEsaj1->aplicavelPara($alvo)) {
            return $this->tjspEsaj1;
        }

        if ($fonte instanceof TjspSegundoGrauFonte
            && $this->tjspEsaj2->pronta()
            && $this->tjspEsaj2->aplicavelPara($alvo)) {
            return $this->tjspEsaj2;
        }

        return $fonte;
    }
}
