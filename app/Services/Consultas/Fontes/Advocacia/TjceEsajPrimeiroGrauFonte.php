<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJCE — 1º grau, lido direto do e-SAJ público (`esaj.tjce.jus.br/cpopg`), R$ 0,00.
 *
 * 🔴 **Tribunal que NÃO EXISTE no catálogo da InfoSimples.** Como o TJAL, esta fonte não troca a
 * origem de algo que já se vendia: ABRE cobertura que não havia a preço nenhum.
 *
 * Maior acervo dos três abertos em 2026-09-02: 665 processos na relação do CNPJ medido.
 *
 * ## Medido em 2026-09-02 — e por que ele estava vetado antes
 *
 * 🔴 O veto anterior deste host foi medido **só do host alemão, sem proxy**. Pelo proxy BR (a VM
 * Oracle de São Paulo, a mesma do RPA) ele responde `200` com o formulário completo. "Sem rota do
 * nosso host" nunca foi a mesma coisa que "tribunal não atende" — é o mesmo erro que já tinha
 * mantido o TJAL fora.
 *
 * Relação por `DOCPARTE` com o CNPJ `02558157000162`, pelo proxy: `200`, **665 processos** no
 * `id="contadorDeProcessos"` — extraído com o regex EXATO do `ProcessoParser`, com a mesma classe
 * CSS (`resultadoPaginacao unj-font unj-lh-32 unj-caption`) do TJSP. Markup idêntico: o parser
 * roda sem uma linha de ajuste.
 *
 * ⚠️ **Só o 1º grau.** O `cposg` deste tribunal NÃO passou no smoke de 2026-09-02 — declarar grau 2
 * sem medição faria o `TribunalRouter` prometer o que ninguém verificou.
 *
 * ⚠️ `via_proxy` está LIGADO na config deste tribunal: direto DO HOST ALEMÃO a conexão não completava.
 *
 * ✅ **Remedido em 2026-09-10, do host de São Paulo: responde DIRETO, sem proxy.** A produção saiu
 * da Alemanha em 2026-09-06, e a relação por `DOCPARTE` sai idêntica pelas duas rotas (TJCE 431 e
 * TJAC 10, exatos, batendo com a medição de 2026-09-02). `via_proxy` segue declarado, mas aponta
 * para a Oracle (`RPA_PROXY_*`), desligada desde 2026-09-06: na prática sai DIRETO (conferido em
 * 2026-09-28 — `App\Support\Egresso`, `docs/plataforma/egresso-e-proxies.md` §1.1).
 */
class TjceEsajPrimeiroGrauFonte extends EsajProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjce_esaj_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'tjce';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Ceará';
    }

    /** Segmento `J.TR` do CNJ para a Justiça Estadual. */
    public function tribunaisAtendidos(): array
    {
        return ['8.06'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}
