<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Providers\CeatDiretaProvider;
use App\Support\Documento;

/**
 * Caminho DIRETO da `ceat_trt` (a CEAT "física"). Cada TRT tem o seu sistema, e o
 * {@see CeatDiretaProvider} escolhe por tribunal: o LEGADO "feitosTrabalhistas" onde ele alcança o
 * físico (TRT1, TRT3), ou o app de certidões do PJe onde a CEAT oficial do tribunal É ele.
 *
 * 🔴 Não é a física trocada pela eletrônica. Nesses TRTs a revenda JÁ entregava o app do PJe na
 * `ceat_trt`: medido nas respostas reais da InfoSimples (fixtures de `tests/Fixtures/Consultas/ceat/`
 * e smokes de 2026-09-10/11) nos TRTs 4, 6, 10, 12, 17 e 23 — "Certifica-se, conforme pesquisa no
 * Sistema de Processo Eletrônico da Justiça do Trabalho (PJe)…", `codigo_verificacao`,
 * `grupos_processos`. Nos TRTs 9, 13, 14, 16 e 19 a página oficial de CEAT do tribunal manda para o
 * mesmo app (`pje.trt{n}.jus.br/certidoes`). O cliente recebe o MESMO documento, por R$ 0,015.
 *
 * TRT sem estratégia no roteador segue na vendida. Ver docs/plataforma/camada-consultas/ceat-trt-direta.md.
 */
class CeatTrtDiretaFonte extends CeatDigitalTrtDiretaFonte
{
    public function chave(): string
    {
        return 'ceat_trt_direta';
    }

    /** 🔴 O preço é do PRODUTO — lido da chave VENDIDA (`ceat_trt`). */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.ceat_trt', 1.00);
    }

    public function provider(): string
    {
        return 'ceat_direta';
    }

    public function slug(): string
    {
        return 'ceat-direta/emitir';
    }

    public function aplicavelPara(array $alvo): bool
    {
        $trt = CeatTrtFonte::trtDaJurisdicao($alvo);
        $documento = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? ''));

        return $trt !== null
            && in_array(strlen($documento), [11, 14], true)
            && CeatDiretaProvider::pronta($trt)
            // O sistema do TRT2 pesquisa pelo documento E pelo nome — sem nome, não há pedido.
            && (CeatDiretaProvider::estrategia($trt) !== 'trt2' || $this->nomeDoAlvo($alvo) !== '')
            // O TRT18 exige o REQUERENTE (dono da conta, `SolicitanteConta`) — nunca inventado.
            && ($trt !== 18 || $this->temRequerente($alvo));
    }

    public function params(array $alvo): array
    {
        return parent::params($alvo) + [
            'nome' => $this->nomeDoAlvo($alvo),
            'nome_solicitante' => trim((string) ($alvo['nome_solicitante'] ?? '')),
            'cpf_solicitante' => preg_replace('/\D/', '', (string) ($alvo['cpf_solicitante'] ?? '')),
        ];
    }

    private function temRequerente(array $alvo): bool
    {
        return trim((string) ($alvo['nome_solicitante'] ?? '')) !== ''
            && strlen((string) preg_replace('/\D/', '', (string) ($alvo['cpf_solicitante'] ?? ''))) === 11;
    }

    private function nomeDoAlvo(array $alvo): string
    {
        return trim((string) ($alvo['razao_social'] ?? $alvo['nome'] ?? ''));
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A CEAT deste alvo não tem caminho direto no TRT competente.';
    }
}
