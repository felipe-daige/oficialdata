<?php

namespace App\Services\Consultas\Pdpj;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
use App\Support\Documento;

/**
 * PDPJ de reserva NA EXECUÇÃO (18/11/2026, item 2 da frente de cobertura).
 *
 * A composição já troca a fonte própria pela reserva quando a própria está fora do ar NA HORA DO
 * PLANO. Esta classe fecha o resto: a própria cai (breaker ou pausa por env) entre a compra e a
 * execução, e o job, em vez de carimbar INDISPONÍVEL e estornar, roda a reserva do MESMO tribunal e
 * do MESMO grau sob a chave vendida. Sem reserva pronta (sessão gov.br caída), devolve `null` e o
 * caminho antigo segue igual.
 *
 * Grau: própria de 1º e 2º grau → reserva inteira; de um grau só → a variante `_gN`, que existe só
 * para os tribunais de reserva (nos de card, como TJPR, a variante por grau é card vendido, não reserva, e a troca não ocorre).
 */
class ReservaPdpj
{
    /**
     * @param  array<string, mixed>  $alvo
     * @param  list<Fonte>  $jaNoPlano  fontes que o job vai rodar, inclusive reservas já escolhidas
     */
    public function para(Fonte $fonte, array $alvo, array $jaNoPlano = []): ?PdpjProcessosFonte
    {
        if ($fonte instanceof PdpjProcessosFonte || ! $fonte instanceof FonteProcessual || ! $fonte->aceitaBuscaPorDocumento()) {
            return null;
        }
        $segmentos = $fonte->tribunaisAtendidos();
        if (count($segmentos) !== 1) {
            return null;
        }
        $sigla = array_search($segmentos[0], array_map(fn (array $t) => $t[0], PdpjProcessosFonte::TRIBUNAIS), true);
        if ($sigla === false) {
            return null;
        }
        $graus = array_values(array_unique(array_map('intval', $fonte->grausAtendidos())));
        sort($graus);
        // A reserva do outro grau pode estar no plano desde a compra. A combinada cobre ambos.
        foreach ($jaNoPlano as $outra) {
            if ($outra instanceof PdpjProcessosFonte && $outra->segmento() === $segmentos[0]
                && array_intersect($graus, $outra->grausAtendidos()) !== []) {
                return null;
            }
        }

        $reserva = match (true) {
            $graus === [1, 2] => new PdpjProcessosFonte($sigla),
            count($graus) === 1 && in_array($graus[0], [1, 2], true)
                && in_array(PdpjProcessosFonte::PREFIXO.$sigla.'_g'.$graus[0], PdpjProcessosFonte::reservasPorGrau(), true) => new PdpjProcessosFonte($sigla, $graus[0]),
            default => null,
        };

        if ($reserva === null || ! $reserva->aplicavelPara($alvo)) {
            return null;
        }

        // A fonte vendida pode ter cobertura menor que o PDPJ. Por exemplo, o catálogo do
        // TJPB de 1º grau só admite PJ, embora a classe compartilhada aceite CPF e CNPJ.
        $tipo = Documento::ehCpf($reserva->params($alvo)['documento']) ? 'PF' : 'PJ';
        $tiposVendidos = config("advocacia.catalogo_fontes.{$fonte->chave()}.tipos_pessoa", $fonte->aceitaPessoa());
        if (strtoupper((string) ($alvo['tipo_pessoa'] ?? $tipo)) !== $tipo
            || ! in_array($tipo, $fonte->aceitaPessoa(), true)
            || ! in_array($tipo, (array) $tiposVendidos, true)
            || ! $reserva->pronta()) {
            return null;
        }

        return $reserva->substituindo($fonte->chave());
    }
}
