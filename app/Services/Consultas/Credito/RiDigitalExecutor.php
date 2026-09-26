<?php

namespace App\Services\Consultas\Credito;

use App\Models\ProvedorPedidoRepresado;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Credito\Contracts\ExecutorRepresado;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Fontes\Concerns\CredencialRegistradores;

/**
 * Executor do portal RI Digital do ONR (`docs/verticais/advocacia/expansao-endpoints-sp-brasil.md` §F6).
 *
 * A credencial NUNCA vem do payload guardado: é lida da config a cada execução. Um pedido pode ficar
 * represado por dias esperando depósito, e credencial gravada em linha de banco envelhece — troca de
 * senha no portal transformaria a fila inteira em `608` faturado.
 *
 * 🔴 **Usa o MESMO trait das fontes** (2026-08-31). Antes havia uma cópia da montagem da credencial
 * aqui, e ela sobreviveu até o dia em que as fontes ganharam certificado A1: a fila de represados
 * continuaria entrando por e-mail e senha enquanto as vendas entram pelo certificado — dois pedidos
 * do mesmo imóvel por contas diferentes, e o emolumento saindo do lugar errado. Credencial é fonte
 * única, como o preço.
 */
class RiDigitalExecutor implements ExecutorRepresado
{
    use CredencialRegistradores;

    /**
     * A INTERFACE, não a `InfoSimplesProvider`: o container a resolve já envolvida em
     * `ProviderObservado`, o único ponto que grava `provedor_custos`. Com a classe crua cada chamada
     * paga daqui (R$ 0,15) sumia do ledger — medido em 2026-09-25, nenhuma linha em setembro.
     */
    public function __construct(private ConsultaProvider $provider) {}

    public function provedor(): string
    {
        return ProvedorPedidoRepresado::PROVEDOR_RI_DIGITAL;
    }

    public function saldoDisponivel(): ?float
    {
        $cred = $this->credencial();

        if ($cred === []) {
            return null;
        }

        $r = $this->provider->consultar('registradores/info-conta', $cred);

        if ((int) ($r->raw['code'] ?? 0) !== 200) {
            return null;
        }

        $creditos = $r->raw['data'][0]['normalizado_creditos'] ?? null;

        // Conta corporativa não expõe saldo (doc da InfoSimples). `null` ≠ zero: o botão do admin
        // trata ausência como "não sei", e não como "sem saldo" — o contrário travaria a fila de vez.
        return $creditos === null ? null : (float) $creditos;
    }

    public function executar(ProvedorPedidoRepresado $pedido): RespostaProvider
    {
        $cred = $this->credencial();

        if ($cred === []) {
            return new RespostaProvider('fatal', 0, [], 'Sem credencial do RI Digital configurada.');
        }

        return $this->provider->consultar($pedido->operacao, $cred + (array) $pedido->payload);
    }

    public function numeroPedidoDe(RespostaProvider $resposta): ?string
    {
        $numero = trim((string) ($resposta->raw['data'][0]['numero_pedido'] ?? ''));

        return $numero === '' ? null : $numero;
    }

    /** @return array{email?:string,senha?:string,tipo_login?:string} */
    /** Alias do trait — o nome curto que os dois métodos acima já usavam. */
    private function credencial(): array
    {
        return $this->credencialRegistradores();
    }
}
