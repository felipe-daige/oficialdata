<?php

namespace App\Services\Asaas;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Paga a guia estadual de uma certidão (DUA-ES, DAE-MG…) pelo QR Pix, da conta PJ na Asaas.
 *
 * 🔴 O dinheiro sai da NOSSA conta e a junta não devolve pagamento feito errado. Três travas, nesta
 * ordem, e nenhuma é opcional:
 * 1. o QR é DECODIFICADO antes: valor igual ao esperado (centavo a centavo), recebedor na lista
 *    `services.asaas.recebedores_guia`, e sem "valor livre" (guia tem valor fixo — QR que aceita
 *    qualquer valor não é guia);
 * 2. a transação criada fica AUTORIZADA no cache por 1 h, e o webhook de validação de saque da
 *    Asaas (`AsaasValidacaoSaqueController`) só aprova o que está lá — chave vazada não paga nada;
 * 3. a resposta do pagamento não é confirmação: o status final vem de `transacaoPix()`.
 *
 * Quem cobra o cliente (emolumento + escada de margem) e quem estorna é a camada de consultas, não
 * este serviço.
 */
class PagadorGuiaPix
{
    public const TTL_AUTORIZACAO = 3600;

    public function __construct(private readonly AsaasClient $asaas) {}

    /** @return array<string, mixed> transação criada pela Asaas (ainda não confirmada) */
    public function pagar(string $payload, float $valorEsperado, string $referencia): array
    {
        if (! $this->asaas->configurado()) {
            throw new GuiaRecusada('Asaas sem chave de API configurada para o ambiente '.$this->asaas->ambiente().'.');
        }

        $qr = $this->asaas->decodificarQrPix($payload);
        $this->conferir($qr, $valorEsperado);

        $tx = $this->asaas->pagarQrPix($payload, $valorEsperado, $referencia);
        $id = (string) ($tx['id'] ?? '');
        if ($id === '') {
            throw new GuiaRecusada('A Asaas não devolveu o id da transação.');
        }

        // O webhook de validação chega ~5 s depois da criação: a autorização tem de estar gravada antes.
        Cache::put("asaas:guia:autorizada:{$id}", ['valor' => $valorEsperado, 'referencia' => $referencia], self::TTL_AUTORIZACAO);

        Log::info('Guia paga via Asaas (aguardando confirmação)', [
            'transacao' => $id, 'valor' => $valorEsperado, 'referencia' => $referencia,
            'recebedor' => $qr['receiver']['name'] ?? null, 'ambiente' => $this->asaas->ambiente(),
        ]);

        return $tx;
    }

    /** @param array<string, mixed> $qr */
    private function conferir(array $qr, float $valorEsperado): void
    {
        if (($qr['canBePaidWithDifferentValue'] ?? false) === true) {
            throw new GuiaRecusada('O QR aceita valor livre — não é uma guia de valor fixo.');
        }

        $valor = (float) ($qr['totalValue'] ?? $qr['value'] ?? 0);
        if ((int) round($valor * 100) !== (int) round($valorEsperado * 100)) {
            throw new GuiaRecusada(sprintf('O valor do QR (R$ %.2f) diverge do esperado (R$ %.2f).', $valor, $valorEsperado));
        }

        $cnpj = preg_replace('/\D/', '', (string) ($qr['receiver']['cpfCnpj'] ?? ''));
        if (! in_array($cnpj, (array) config('services.asaas.recebedores_guia', []), true)) {
            throw new GuiaRecusada('O recebedor do QR ('.($qr['receiver']['name'] ?? 'desconhecido').') não está na lista de órgãos aceitos.');
        }
    }
}
