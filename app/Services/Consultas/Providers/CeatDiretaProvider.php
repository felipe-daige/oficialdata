<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Support\Egresso\Egresso;

/**
 * Roteador da CEAT "física" direta (`ceat_trt_direta`): cada TRT tem o SEU sistema de certidão, e a
 * fonte vendida é uma só. Quem decide por onde sai é o TRT — nunca o cliente.
 *
 *   `legado` — sistema "feitosTrabalhistas" que alcança o físico ({@see CeatLegadoProvider})
 *   `pje`    — TRT cuja CEAT oficial É o app de certidões do PJe ({@see PjeCertidoesProvider})
 *   `trt2`   — sistema próprio do TRT2 com o acervo físico ({@see CeatTrt2FisicoProvider})
 *   `trt15`  — sistema próprio do TRT15, físico + eletrônico ({@see CeatTrt15Provider})
 *   `trt21`  — sistema próprio do TRT21 atrás do AWS WAF, físico + eletrônico ({@see CeatTrt21Provider})
 *   `rpa`    — TRTs 5, 7, 11 e 18 pelo navegador do nó `rpa-ceat` ({@see CeatRpaProvider})
 *
 * Todas as estratégias devolvem o MESMO `data[0]` (veredito, código, emissão, validade, trt, acervo,
 * documento certificado × consultado, processos por vara, comprovante), então a fonte normaliza uma
 * vez só. TRT sem estratégia = a fonte não se aplica e a revenda segue.
 */
class CeatDiretaProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'ceat_direta';
    }

    /** Estratégia do TRT, ou null. O legado vence: ele alcança o físico que o app do PJe não vê. */
    public static function estrategia(int $trt): ?string
    {
        return match (true) {
            isset(CeatLegadoProvider::portais()[$trt]) => 'legado',
            $trt === 2 && (bool) config('consultas.providers.ceat_trt2_fisico.ativo', false) => 'trt2',
            $trt === 15 && (bool) config('consultas.providers.ceat_trt15.ativo', false) => 'trt15',
            $trt === 21 && (bool) config('consultas.providers.ceat_trt21.ativo', false) => 'trt21',
            in_array($trt, CeatRpaProvider::trts(), true) => 'rpa',
            in_array($trt, array_map('intval', (array) config('consultas.providers.pje_certidoes.trts_ceat_oficial', [])), true)
                && in_array($trt, PjeCertidoesProvider::trtsAtendidos(), true) => 'pje',
            default => null,
        };
    }

    /** A estratégia do TRT existe E o egresso dela está de pé. */
    public static function pronta(int $trt): bool
    {
        return match (self::estrategia($trt)) {
            'legado' => Egresso::pronto(CeatLegadoProvider::ponto($trt)),
            'trt2' => Egresso::pronto(CeatTrt2FisicoProvider::PONTO),
            'trt15' => Egresso::pronto(CeatTrt15Provider::PONTO),
            'trt21' => Egresso::pronto(CeatTrt21Provider::PONTO) && trim((string) config('services.capsolver.key', '')) !== '',
            'pje' => Egresso::pronto(PjeCertidoesProvider::ponto($trt)),
            // O proxy residencial e o 2Captcha moram no NÓ; aqui só a liberação e o egresso.
            'rpa' => CeatRpaProvider::pronta($trt),
            default => false,
        };
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $trt = (int) ($params['trt'] ?? 0);

        return match (self::estrategia($trt)) {
            'legado' => app(CeatLegadoProvider::class)->consultar('ceat-legado/emitir', $params),
            'trt2' => app(CeatTrt2FisicoProvider::class)->consultar('ceat-trt2/emitir', $params),
            'trt15' => app(CeatTrt15Provider::class)->consultar('ceat-trt15/emitir', $params),
            'trt21' => app(CeatTrt21Provider::class)->consultar('ceat-trt21/emitir', $params),
            'pje' => app(PjeCertidoesProvider::class)->consultar('pje-certidoes/ceat', $params),
            'rpa' => app(CeatRpaProvider::class)->consultar('ceat-rpa/emitir', $params),
            default => new RespostaProvider('fatal', 0, ['errors' => ['TRT sem caminho direto para a CEAT.'], 'data' => []],
                'TRT sem caminho direto para a CEAT. Nada foi cobrado.', billable: false, price: 0.0),
        };
    }
}
