<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Support\Documento;
use App\Support\Egresso\Egresso;

/**
 * Base das consultas PROCESSUAIS sobre o **Projudi** (TJPR), lidas por HTTP da consulta pública.
 *
 * Herda do e-SAJ porque o CONTRATO acima do provider é o mesmo — `data[0].processos[]`,
 * `ProcessosDeRelacaoSimples`, persistência, teto e cobrança/estorno. O que muda é só o transporte
 * (o `ProjudiPublicoProvider`, outro sistema que o e-SAJ e o eproc) e duas coisas desta família:
 *
 * - **Custa do nosso caixa:** um token de reCAPTCHA Enterprise por consulta, resolvido pela saída
 *   residencial (sem ela o score reprova). Declarar zero faria a vigilância precificar como grátis.
 * - **Só fica pronta com a saída residencial ligada.** É o mesmo princípio do `-cp` do TJRJ: fonte
 *   "coberta" que responde `"Captcha inválida"` a 100% é pior que fonte descoberta.
 */
abstract class ProjudiProcessosFonteBase extends EsajProcessosFonteBase
{
    /** `primeiro-grau` → `opcaoConsultaPublica=1`; `segundo-grau` → `2`. */
    abstract protected function caderno(): string;

    public function provider(): string
    {
        return 'projudi';
    }

    public function slug(): string
    {
        return sprintf('projudi/%s/%s', $this->tribunal(), $this->caderno());
    }

    /**
     * Os params do e-SAJ mais o NOME do alvo — o Projudi mascara o documento das partes na
     * relação, então quem descobre qual polo é o alvo é o `ParteConsultada`, e para isso precisa do
     * nome. `nome_parte` é a busca opcional por nome (o portal também aceita).
     *
     * @param  array<string, mixed>  $alvo
     * @return array<string, mixed>
     */
    public function params(array $alvo): array
    {
        $nome = trim((string) ($alvo['nome'] ?? $alvo['razao_social'] ?? ''));

        return parent::params($alvo)
            + ($nome !== '' ? ['alvo_nome' => $nome] : [])
            + (($busca = trim((string) ($alvo['nome_parte'] ?? ''))) !== '' ? ['nome_parte' => $busca] : []);
    }

    /** O Projudi entrega 20 por página (`processoPageSize` do POST), não os 25 do e-SAJ. */
    public function paginasPorChamada(): int
    {
        return 20;
    }

    public function custoCreditos(): float
    {
        return (float) ($this->portal()['custo_captcha'] ?? config('consultas.providers.projudi.custo_captcha', 0.03));
    }

    /**
     * Pronta quando o grau está configurado, foi liberado E a saída residencial está ligada.
     *
     * 🔴 A terceira trava não é opcional: medido em 2026-09-21, o reCAPTCHA Enterprise recusa todo
     * token vindo do datacenter (score). Sem residencial a fonte só saberia cobrar o captcha e
     * levar `"Captcha inválida"` — o pior desfecho, cobrar sem entregar.
     */
    public function pronta(): bool
    {
        $portal = $this->portal();

        if ($portal === [] || ($portal['habilitado'] ?? false) !== true) {
            return false;
        }

        if (! Egresso::pronto($this->chave())) {
            return false;
        }

        return (string) ($portal['url'] ?? '') !== ''
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    /** @return array<string, mixed> */
    private function portal(): array
    {
        $portal = config('consultas.providers.projudi.portais.'.$this->tribunal().'.'.$this->caderno());

        return is_array($portal) ? $portal : [];
    }
}
