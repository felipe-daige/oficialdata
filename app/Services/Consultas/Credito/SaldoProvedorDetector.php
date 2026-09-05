<?php

namespace App\Services\Consultas\Credito;

use App\Services\Consultas\Dto\RespostaProvider;

/**
 * Reconhece, na resposta do provedor, o caso "a NOSSA conta ficou sem crédito" e o separa de
 * qualquer outra falha.
 *
 * Por que isso precisa de uma classe e não de um `if`: o código sozinho **não** identifica o caso.
 * A InfoSimples devolve `620` — que o catálogo descreve como "erro da origem provavelmente
 * persistente" — exatamente o mesmo código de cartório fora do ar ou de matrícula recusada. O que
 * distingue é a MENSAGEM. Casar por mensagem é frágil por natureza, então a regra fica isolada
 * aqui, com o texto medido em produção, e não espalhada pelas fontes.
 *
 * Medição de 2026-08-10 em `registradores/matric/pedido`, com o portal em R$ 0,00 (R$ 0,28,
 * `billable: true`):
 *
 *   code: 620
 *   errors: ["Não há saldo suficiente para completar essa operação.",
 *            "Não ocorreu nenhum desconto de créditos da sua conta do Registradores/ONR nesta operação."]
 *
 * A segunda frase é o que torna o caso seguro de represar: a origem declara que **não descontou
 * nada**. Sem essa garantia não daria para reenfileirar sem risco de pagar o emolumento duas vezes.
 */
class SaldoProvedorDetector
{
    /**
     * Trechos que, presentes na mensagem, significam "sem crédito na nossa conta do provedor".
     *
     * Comparação sem acento e em minúsculas: a mesma origem já variou grafia entre respostas em
     * outras fontes, e um acento perdido no meio do caminho não pode transformar "represar" em
     * "falhar" — o pedido do cliente sumiria e o admin não saberia que precisa depositar.
     */
    private const MARCADORES = [
        'nao ha saldo suficiente',
        'saldo insuficiente',
        'creditos insuficientes',
        'sem saldo para',
    ];

    public function ficouSemCredito(RespostaProvider $resposta): bool
    {
        return $this->mensagemAcusaFaltaDeCredito($this->textoDe($resposta));
    }

    /**
     * A falha veio MUDA e o saldo real não cobre o pedido? Então foi falta de caixa nosso.
     *
     * 🔴 Medido em 2026-08-13 com o portal em R$ 14,88 contra um emolumento de R$ 76,98: o
     * `certid/pedido` responde **`600` genérico, `errors: []`, `billable: false`** — nenhuma palavra
     * sobre saldo. A falta de crédito derruba a tentativa ANTES de qualquer validação: nem a
     * matrícula inexistente nem a duplicidade (que teriam mensagem própria) chegam a ser avaliadas.
     * O mesmo `600` já tinha aparecido no lote 302, quando faltavam R$ 0,12 — e ali o pedido foi
     * encerrado como falha genérica, com o cliente estornado e o admin sem saber que precisava
     * depositar.
     *
     * Casar por mensagem não resolve este caso: não HÁ mensagem. Por isso aqui a pergunta é feita à
     * fonte da verdade — o saldo do portal (`info-conta`, R$ 0,20, sem emolumento). Só roda no
     * caminho de FALHA de fonte que gasta caixa nosso, então o custo é raro e some diante dos
     * R$ 76,98 de um pedido protocolado por engano.
     *
     * Saldo `null` (conta corporativa não expõe crédito) devolve `false` de propósito: "não sei"
     * não pode virar "sem saldo", que represaria pedido bom e o deixaria esperando um depósito que
     * ninguém precisa fazer.
     */
    public function confirmaSemCreditoPeloSaldo(string $provedor, float $custoEstimado): bool
    {
        if ($custoEstimado <= 0) {
            return false;
        }

        $saldo = app(FilaCreditoService::class)->consultarSaldo($provedor)['valor'];

        return $saldo !== null && $saldo < $custoEstimado;
    }

    /** Junta `code_message` e `errors[]`: a frase decisiva veio em `errors`, não em `code_message`. */
    private function textoDe(RespostaProvider $resposta): string
    {
        $partes = [(string) ($resposta->raw['code_message'] ?? '')];

        foreach ((array) ($resposta->raw['errors'] ?? []) as $erro) {
            $partes[] = (string) $erro;
        }

        $partes[] = (string) ($resposta->mensagem ?? '');

        return implode(' ', $partes);
    }

    private function mensagemAcusaFaltaDeCredito(string $texto): bool
    {
        $normalizado = $this->semAcento(mb_strtolower($texto));

        foreach (self::MARCADORES as $marcador) {
            if (str_contains($normalizado, $marcador)) {
                return true;
            }
        }

        return false;
    }

    private function semAcento(string $texto): string
    {
        return strtr($texto, [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a',
            'é' => 'e', 'ê' => 'e', 'è' => 'e',
            'í' => 'i', 'î' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c',
        ]);
    }
}
