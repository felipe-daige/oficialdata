<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJAL — 1º grau, lido direto do e-SAJ público de Alagoas (`www2.tjal.jus.br/cpopg`), R$ 0,00.
 *
 * 🔴 **Tribunal que NÃO EXISTE no catálogo da InfoSimples.** Diferente do TJSP, onde esta família
 * troca a origem de algo que já se vendia, aqui ela abre cobertura NOVA: Alagoas é um dos 20
 * estados que o provedor não atende (`docs/produtos/monitoramento-processos/expansao-tribunais.md`),
 * e por isso não havia como monitorar processo daqui a preço nenhum.
 *
 * ## Medido em 2026-09-01
 *
 * - Direto do host ALEMÃO (medição de 2026-09-01): DNS resolve, conexão **estoura o tempo**.
 *
 * ✅ **Remedido em 2026-09-10, do host de São Paulo: responde DIRETO, sem proxy.** A produção saiu
 * da Alemanha em 2026-09-06, e a relação por `DOCPARTE` sai idêntica pelas duas rotas (TJCE 431 e
 * TJAC 10, exatos, batendo com a medição de 2026-09-02). `via_proxy` segue declarado, mas aponta
 * para a Oracle (`RPA_PROXY_*`), desligada desde 2026-09-06: na prática sai DIRETO (conferido em
 * 2026-09-28 — `App\Support\Egresso`, `docs/plataforma/egresso-e-proxies.md` §1.1).
 * - Pelo proxy BR (VM Oracle de São Paulo, a mesma do RPA): `200`, **2.000 processos** na relação
 *   por CNPJ, 25 itens na página — o MESMO parser do TJSP, sem uma linha de ajuste.
 *
 * Por isso `via_proxy` foi declarado neste tribunal e não no do TJSP — dependência medida do host
 * alemão, que a migração para São Paulo desfez (ver acima).
 *
 * ⚠️ **Só o 1º grau foi medido.** O `cposg` de Alagoas não foi tocado — declarar grau 2 sem smoke
 * faria o `TribunalRouter` prometer o que ninguém verificou.
 */
class TjalEsajPrimeiroGrauFonte extends EsajProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjal_esaj_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'tjal';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Alagoas';
    }

    /** Segmento `J.TR` do CNJ para a Justiça Estadual de Alagoas. */
    public function tribunaisAtendidos(): array
    {
        return ['8.02'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}
