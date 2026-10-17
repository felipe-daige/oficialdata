<?php

namespace App\Services\Consultas\Cartorio;

use App\Models\CertidaoPedido;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Str;

/**
 * Reconciliação gratuita pela intenção durável do MESMO ato no nó, por chave idempotente.
 * CNS + dia não identificam imóvel: candidato único na listagem pode ser de outro solicitante.
 * Intenção ausente/ambígua nunca prova que nada foi protocolado e nunca autoriza repetir o ato.
 */
class ReconciliacaoCertidaoOnr
{
    public function __construct(private RpaClient $rpa) {}

    /** @return array<string, mixed>|null */
    public function estadoConfirmado(CertidaoPedido $pedido): ?array
    {
        $correlacao = (array) $pedido->correlacao;
        $chave = (string) ($correlacao['chave_idempotencia'] ?? '');
        if (! Str::isUuid($chave)) {
            return null;
        }
        $r = $this->rpa->riCertidaoEstado($chave);
        $contexto = (array) $pedido->alvo_contexto;
        $alvo = (array) ($r['alvo'] ?? []);
        if (! in_array($r['estado'] ?? '', ['PROTOCOLADO', 'JA_EXISTE'], true)
            || ($r['chave_idempotencia'] ?? '') !== $chave
            || ! preg_match('/^P\d{11}D$/D', (string) ($r['protocolo'] ?? ''))
            || $this->normal($alvo['uf'] ?? '') !== $this->normal($contexto['uf'] ?? '')
            || $this->normal($alvo['municipio'] ?? '') !== $this->normal($contexto['municipio'] ?? '')
            || (int) ($alvo['cartorio'] ?? 0) !== (int) ($contexto['cartorio'] ?? 0)
            || $this->matricula($alvo['matricula'] ?? '') !== $this->matricula($contexto['matricula'] ?? '')
            || (string) ($r['finalidade'] ?? '') !== (string) ($contexto['finalidade'] ?? '')
            || ! is_numeric($r['emolumento_cotado'] ?? null)
            || round((float) $r['emolumento_cotado'], 2) !== round((float) ($contexto['preco']['emolumento'] ?? 0), 2)
            || (isset($correlacao['certidao_cns']) && ($r['cns'] ?? '') !== $correlacao['certidao_cns'])) {
            return null;
        }
        if (CertidaoPedido::whereKeyNot($pedido->id)->where('tipo', CertidaoOnrPedidoService::TIPO)
            ->where('correlacao->numero_pedido', $r['protocolo'])->exists()) {
            return null;
        }
        $r['emolumento_debitado'] = is_numeric($r['emolumento_debitado'] ?? null)
            && (float) $r['emolumento_debitado'] > 0 ? (float) $r['emolumento_debitado'] : null;

        return $r;
    }

    /** @return list<string>|null */
    public function candidatos(CertidaoPedido $pedido): ?array
    {
        $estado = $this->estadoConfirmado($pedido);

        return $estado === null ? null : [$estado['protocolo']];
    }

    private function normal(mixed $valor): string
    {
        return Str::upper(Str::ascii(Str::squish((string) $valor)));
    }

    private function matricula(mixed $valor): string
    {
        $digitos = (string) preg_replace('/\D/', '', (string) $valor);

        return strlen($digitos) === 16 ? $digitos : ltrim($digitos, '0');
    }
}
