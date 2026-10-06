<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteFichaCompletavel;
use App\Support\Egresso\Egresso;

/**
 * Base das consultas PROCESSUAIS sobre o **eproc** padrão, lidas por HTTP da consulta pública.
 *
 * ## Por que herda da base do e-SAJ
 *
 * Porque o CONTRATO é o mesmo, e é isso que importa acima do provider: o `EprocProvider` monta o
 * `raw` no shape `data[0].processos[]` que o `EsajProvider` e a InfoSimples usam, então
 * `ProcessosDeRelacaoSimples`, `PersistenciaProcessos`, o `TribunalRouter` e o teto por
 * `FonteTetoDeRelacao` funcionam sem uma linha de mudança. O que muda é só o que está aqui.
 *
 * ## O que muda em relação ao e-SAJ
 *
 * | | e-SAJ | eproc |
 * |---|---|---|
 * | config | `providers.esaj.portais.{tribunal}` (um host, caderno no caminho) | `providers.eproc.portais.{tribunal}.{caderno}` (um HOST por grau) |
 * | custo | R$ 0,00 | um token de 2Captcha por consulta |
 * | teto medido | `teto_relacao.{caderno}` no tribunal | `teto_relacao` no próprio grau |
 *
 * Nasceu em 2026-09-14, com o TJMG: até ali só o TRF6 falava eproc e carregava estas regras
 * sozinho. Com a segunda instalação elas deixaram de ser do tribunal e passaram a ser da família.
 */
abstract class EprocProcessosFonteBase extends EsajProcessosFonteBase implements FonteFichaCompletavel
{
    /**
     * Os params do e-SAJ mais o NOME do alvo.
     *
     * O e-SAJ não precisa dele: a relação dele estampa o documento consultado em cada linha. O
     * eproc não estampa, então quem descobre qual polo é o alvo é o `ParteConsultada`, e para isso
     * precisa do nome — o documento das partes vem mascarado da origem e não serve de chave.
     *
     * @param  array<string, mixed>  $alvo
     * @return array<string, mixed>
     */
    public function params(array $alvo): array
    {
        $nome = trim((string) ($alvo['nome'] ?? $alvo['razao_social'] ?? ''));

        return parent::params($alvo) + ($nome !== '' ? ['alvo_nome' => $nome] : []);
    }

    public function provider(): string
    {
        return 'eproc';
    }

    public function slug(): string
    {
        return sprintf('eproc/%s/%s', $this->tribunal(), $this->caderno());
    }

    /**
     * Esta família custa do nosso caixa, ao contrário das e-SAJ.
     *
     * Um token de 2Captcha por consulta. Declarar zero aqui faria a vigilância de parte precificar
     * como se fosse grátis — e `VigilanciaPartes::fonteComEscadaPropria()` já trata robô próprio
     * como custo zero por padrão.
     *
     * O portal que declara `custo_captcha` próprio vence o da família — o Turnstile do TJRJ não
     * custa o mesmo que o captcha de imagem. É a mesma regra do `EprocProvider::custoCaptcha()`,
     * e as duas precisam concordar: a vigilância precifica por aqui, o ledger registra por lá.
     */
    public function custoCreditos(): float
    {
        return (float) ($this->portal()['custo_captcha'] ?? config('consultas.providers.eproc.custo_captcha', 0.015));
    }

    /**
     * Pronta quando o portal DESTE grau está configurado e a chave foi liberada.
     *
     * Sobrescreve a base porque o eproc separa os graus em hosts distintos
     * (`eproc1g`/`eproc2g`, `eproc-consulta-publica-1g`/`-2g`), não em caminhos do mesmo host.
     */
    public function pronta(): bool
    {
        $portal = $this->portal();

        if (($portal['habilitado'] ?? true) !== true) {
            return false;
        }

        if (($portal['navegador_honesto'] ?? false) && ! app(\App\Services\Consultas\Eproc\NavegadorTransporte::class)->disponivel()) {
            return false;
        }

        // Portal que só responde pela saída residencial (o `-cp` do TJRJ recusa o nosso datacenter
        // no balanceador) não nasce sem ela: a fonte só saberia dar `retry`, e tribunal "coberto"
        // que nunca responde é pior que tribunal descoberto. Mesma trava das 44 do `pjekz`.
        if (! Egresso::pronto($this->chave())) {
            return false;
        }

        return (string) ($portal['url'] ?? '') !== ''
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    /**
     * O teto MEDIDO deste grau, ou `null` quando ninguém mediu.
     *
     * 🔴 Não se herda por parentesco: o TRF6 roda o mesmo software do TJMG e não tem teto
     * declarado, porque nenhuma busca dele chegou perto (61 processos no CNPJ medido). Presumir
     * o 1.000 de Minas lá chamaria de "limitada" uma relação que ninguém viu cortar.
     */
    public function tetoDaRelacao(): ?int
    {
        $teto = (int) ($this->portal()['teto_relacao'] ?? 0);

        return $teto > 0 ? $teto : null;
    }

    /**
     * O endereço da ficha, colhido da linha da relação e guardado no acervo.
     *
     * Ver `FonteFichaCompletavel`: é ele que permite completar depois, sem captcha e sem refazer a
     * busca, os processos que ficaram só com a linha por causa do teto de fichas.
     */
    public function enderecoDaFicha(array $extras): ?string
    {
        // Portal que declara `completar_fichas: false` não completa depois da busca (TJMS e TJSE,
        // 2026-10-01): a ficha sai pela banda residencial paga, ~80 KB cada, e uma relação de 1.000
        // custaria ~R$ 3 — mais que a consulta. Ficam as fichas abertas na própria busca; a trilha
        // das demais chega quando o processo é monitorado (busca por número).
        if (($this->portal()['completar_fichas'] ?? true) === false) {
            return null;
        }

        $endereco = trim((string) ($extras['ficha_url'] ?? ''));

        return $endereco !== '' ? $endereco : null;
    }

    /**
     * `ficha_url` entra em `extras` — é dado da LINHA, colhido na mesma resposta que trouxe autor
     * e réu, e é o endereço que a completação vai usar. `colegiado` é o nome legível da câmara no
     * 2º grau, que não tem coluna própria e é o que o advogado reconhece.
     */
    protected function chavesExtras(): array
    {
        return array_merge(parent::chavesExtras(), ['ficha_url', 'colegiado']);
    }

    public function sistema(): string
    {
        return 'eproc';
    }

    /**
     * Base de `FonteReconheceNumero` para a instalação que divide o tribunal com o e-SAJ.
     *
     * Só vale para quem DECLARA o contrato — a base não o implementa, porque nos tribunais em que o
     * eproc é o único sistema (TJMG, TJRJ, TJSC, TJSE) não há disputa a decidir.
     *
     * Reconhece o processo migrado (`$sistema === 'eproc'`) e o sequencial que nasce aqui. O dígito
     * vem de `prefixosDoSequencial()`, medido no DJEN por tribunal — nunca presumido.
     */
    public function reconheceNumero(string $numeroCnj, ?string $sistema = null): bool
    {
        if ($sistema !== null) {
            return $sistema === $this->sistema();
        }

        $digitos = preg_replace('/\D/', '', $numeroCnj) ?? '';

        return strlen($digitos) === 20 && in_array($digitos[0], $this->prefixosDoSequencial(), true);
    }

    /**
     * Primeiros dígitos do sequencial CNJ que NASCEM neste sistema. Vazio = não disputa número.
     *
     * @return list<string>
     */
    protected function prefixosDoSequencial(): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    private function portal(): array
    {
        $portal = config('consultas.providers.eproc.portais.'.$this->tribunal().'.'.$this->caderno());

        return is_array($portal) ? $portal : [];
    }
}
