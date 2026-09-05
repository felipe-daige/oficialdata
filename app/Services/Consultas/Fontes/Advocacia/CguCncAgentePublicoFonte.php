<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Support\Documento;

/**
 * CGU — Certidão Negativa Correcional de AGENTES PÚBLICOS (`cgu/cnc-tipo2`).
 *
 * Consolida ePAD, CGU-PAD e Banco de Sanções. Mesmo shape de resposta da tipo1 (entes privados),
 * mesma semântica de 611/612 — só muda o slug e o escopo das bases.
 *
 * **PF-only POR CONTRATO, não por decisão nossa:** a doc do endpoint marca `cpf` como OBRIGATÓRIO
 * e não publica `cnpj` (diferente da tipo1, onde os dois são um-de). Por isso `aceitaPessoa()` é
 * fixo em `['PF']` — não passa por `tiposPessoaComPfValidado()`, que serve para fonte PJ cujo ramo
 * CPF aguarda smoke. Alvo PJ nem chega ao provider: `aplicavelPara()` barra antes, sem cobrar.
 */
class CguCncAgentePublicoFonte extends CguCncFonteBase
{
    public function chave(): string
    {
        return 'cgu_cnc_agente_publico';
    }

    public function slug(): string
    {
        // Idem tipo1: o exemplo antigo ecoa `cgu/cnc-tipo-2`; o slug do POST é sem o hífen.
        return 'cgu/cnc-tipo2';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.cgu_cnc_agente_publico', 1.00);
    }

    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    /** Sem CPF não há consulta possível: INDISPONÍVEL antes do provider, sem queimar um 606 billable. */
    public function aplicavelPara(array $alvo): bool
    {
        return $this->cpfDe($alvo) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A certidão correcional de agentes públicos é emitida somente para CPF.';
    }

    public function params(array $alvo): array
    {
        return ['cpf' => $this->cpfDe($alvo)];
    }

    /** CPF do alvo, só quando ele é de fato PF — CNPJ nunca vira `cpf` por descuido de chamada. */
    private function cpfDe(array $alvo): string
    {
        if (strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) !== 'PF') {
            return '';
        }

        $cpf = Documento::normalizar((string) ($alvo['cpf'] ?? $alvo['documento'] ?? ''));

        return strlen((string) $cpf) === 11 ? (string) $cpf : '';
    }
}
