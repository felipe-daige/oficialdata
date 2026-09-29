<?php

namespace App\Support\Consultas;

use App\Services\Consultas\Fontes\Advocacia\CeatDigitalTrtDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CeatTrtDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CeatTrtFonte;
use App\Services\Consultas\Providers\CeatDiretaProvider;
use App\Services\Consultas\Providers\PjeCertidoesProvider;
use App\Support\Egresso\Egresso;

/**
 * Por onde a CEAT de cada TRT sai AGORA — caminho próprio (R$ 0 de provedor) ou revenda paga —,
 * para o operador acompanhar em `/app/admin/provedores`. O cliente não vê isso: a vitrine mostra só
 * se o TRT atende (`CeatTrtFonte::coberturaPorTrt`).
 *
 * 🔴 Lê as MESMAS peças que o `CaminhoDiretoResolver` usa para decidir (liberação da fonte direta,
 * estratégia e egresso do TRT), nunca uma lista à mão — senão o painel mente quando a env muda.
 * O que depende do ALVO (nome no TRT2, requerente no TRT18) vai como observação.
 */
final class CaminhosCeat
{
    /** Por que um TRT com caminho próprio construído não está nele — decisão, não defeito. */
    private const MOTIVO_FORA = [
        5 => 'robô pronto; fora de CEAT_RPA_TRTS (voucher da AWS instável, ~8 min por certidão)',
        8 => 'origem devolve 500 na emissão',
        11 => 'robô pronto; positiva não sai (504 da borda) — fora de CEAT_RPA_TRTS',
        22 => 'o tribunal não publica CEAT física',
    ];

    private const OBSERVACAO_DIRETO = [
        2 => 'exige o nome do alvo',
        18 => 'exige nome e CPF do dono da conta',
    ];

    /**
     * @return list<array{trt: int, ufs: list<string>, vitrine: string, fisica: array{caminho: string, via: ?string, nota: string}, digital: array{caminho: string, nota: string}}>
     */
    public static function tabela(): array
    {
        $fisicaLiberada = (new CeatTrtDiretaFonte)->pronta();
        $digitalLiberada = (new CeatDigitalTrtDiretaFonte)->pronta();
        $pjeTrts = PjeCertidoesProvider::trtsAtendidos();
        $linhas = [];

        foreach (CeatTrtFonte::coberturaPorTrt() as $trt => $dados) {
            $trt = (int) $trt;
            $estrategia = CeatDiretaProvider::estrategia($trt);
            $revenda = ($dados['estado'] ?? '') === 'sem_ceat' ? 'nenhum' : 'revenda';

            $fisica = match (true) {
                $fisicaLiberada && CeatDiretaProvider::pronta($trt) => [
                    'caminho' => 'direto', 'via' => $estrategia, 'nota' => self::OBSERVACAO_DIRETO[$trt] ?? '',
                ],
                $estrategia !== null => [
                    'caminho' => $revenda, 'via' => $estrategia,
                    'nota' => $fisicaLiberada ? 'caminho próprio sem saída de rede agora (egresso)' : 'ceat_trt_direta não liberada',
                ],
                default => ['caminho' => $revenda, 'via' => null, 'nota' => self::MOTIVO_FORA[$trt] ?? 'sem caminho próprio'],
            };

            $digital = match (true) {
                ! in_array($trt, $pjeTrts, true) => ['caminho' => 'revenda', 'nota' => 'fora de PJE_CERTIDOES_TRTS'],
                ! $digitalLiberada => ['caminho' => 'revenda', 'nota' => 'ceat_trt_digital_direta não liberada'],
                ! Egresso::pronto(PjeCertidoesProvider::ponto($trt)) => ['caminho' => 'revenda', 'nota' => 'sem saída de rede agora (egresso)'],
                default => ['caminho' => 'direto', 'nota' => ''],
            };

            $linhas[] = [
                'trt' => $trt,
                'ufs' => array_values(array_column((array) ($dados['ufs'] ?? []), 'sigla')),
                'vitrine' => (string) ($dados['estado'] ?? ''),
                'fisica' => $fisica,
                'digital' => $digital,
            ];
        }

        usort($linhas, fn ($a, $b) => $a['trt'] <=> $b['trt']);

        return $linhas;
    }

    /** @return array{fisica_direto: int, digital_direto: int, total: int} */
    public static function resumo(array $tabela): array
    {
        return [
            'fisica_direto' => count(array_filter($tabela, fn ($l) => $l['fisica']['caminho'] === 'direto')),
            'digital_direto' => count(array_filter($tabela, fn ($l) => $l['digital']['caminho'] === 'direto')),
            'total' => count($tabela),
        ];
    }
}
