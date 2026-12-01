<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteReconheceNumero;
use App\Support\Egresso\Egresso;

/**
 * TJSP: processos do eproc achados por CPF/CNPJ na consulta avançada PÚBLICA, sem login.
 *
 * Provider: `TjspEprocPublicoProvider` (fluxo, limites e prova). O shape da resposta é o
 * `data[0].processos[]` da família, então normalização, persistência e roteador funcionam como no
 * e-SAJ. O que muda está aqui:
 *
 * - **Só documento.** `FonteReconheceNumero` com NENHUM número reconhecido: o processo por número
 *   continua lido pela porta do eproc no `EsajProvider`, que traz a ficha completa.
 * - **Custa um Turnstile** por consulta (`custo_captcha`), mais a banda residencial.
 * - **Teto de 1.000 por órgão** (`teto_relacao`); o provider marca a relação limitada quando um órgão
 *   chega perto dele, mesmo que a soma dos órgãos não chegue.
 * - **Nasce fechada:** gate `TJSP_EPROC_PUBLICO_HABILITADO` e liberação da chave.
 */
abstract class TjspEprocDocumentoFonteBase extends EsajProcessosFonteBase implements FonteReconheceNumero
{
    protected function tribunal(): string
    {
        return 'tjsp';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de São Paulo';
    }

    public function provider(): string
    {
        return 'tjsp_eproc';
    }

    public function slug(): string
    {
        return 'tjsp-eproc/'.$this->caderno();
    }

    public function siglaCurta(): string
    {
        return 'TJSP';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.26'];
    }

    public function sistema(): string
    {
        return 'eproc';
    }

    public function reconheceNumero(string $numeroCnj, ?string $sistema = null): bool
    {
        return false;
    }

    public function aceitaNumeroProcesso(): bool
    {
        return false;
    }

    public function aceitaBuscaPorOab(): bool
    {
        return false;
    }

    /**
     * Os params da família mais o NOME do alvo: a relação não estampa o documento de quem foi
     * consultado, então o polo dele sai pelo nome (`Eproc\ParteConsultada`, empate não chuta).
     *
     * @param  array<string, mixed>  $alvo
     * @return array<string, mixed>
     */
    public function params(array $alvo): array
    {
        $nome = trim((string) ($alvo['nome'] ?? $alvo['razao_social'] ?? ''));

        return parent::params($alvo) + ($nome !== '' ? ['alvo_nome' => $nome] : []);
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.providers.tjsp_eproc.custo_captcha', 0.01);
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.providers.tjsp_eproc.habilitado', false)
            && (string) config('consultas.providers.tjsp_eproc.hosts.'.$this->caderno(), '') !== ''
            && ! Egresso::para('tjsp_esaj_porta_eproc')->recusa()
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function tetoDaRelacao(): ?int
    {
        $teto = (int) config('consultas.providers.tjsp_eproc.teto_relacao', 1000);

        return $teto > 0 ? $teto : null;
    }

    /**
     * O provider sabe se ALGUM órgão bateu no teto; a base só compara a soma com ele. Sem isto, 995
     * no SP e zero nos outros sairia como relação completa.
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $saida = parent::normalizar($raw, $status);
        $bloco = $saida[$this->chave()] ?? null;

        if (is_array($bloco) && ($raw['data'][0]['relacao_limitada'] ?? false) === true && ! ($bloco['relacao_limitada'] ?? false)) {
            $bloco['relacao_limitada'] = true;
            $bloco['mensagem'] = trim(($bloco['mensagem'] ?? '').' O eproc do TJSP devolve no máximo 1.000 processos '
                .'por órgão, e esta relação chegou ao limite: há mais processos do que os listados.');
            $saida[$this->chave()] = $bloco;
        }

        return $saida;
    }

    protected function chavesExtras(): array
    {
        return array_merge(parent::chavesExtras(), ['ficha_url', 'competencia', 'acervo']);
    }
}
