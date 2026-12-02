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
 * - **Uma fonte por grau** (Felipe, 01/12/2026: "separar sempre em primeiro e segundo grau"), cada uma
 *   cobrada como uma consulta. Cada grau é um host com o próprio captcha: medido no mesmo dia, o token
 *   que valeu no 1º grau foi recusado no 2º ("Captcha Inválido").
 * - **Custa um Turnstile por grau** (`custo_captcha`), mais a banda residencial.
 * - **Teto de 1.000 por ÓRGÃO**, que só o provider enxerga: `tetoDaRelacao()` fica nulo, senão a base
 *   compararia o teto com a SOMA dos órgãos.
 * - **Aberta em 01/12/2026.** O gate `TJSP_EPROC_PUBLICO_HABILITADO` desliga sem deploy.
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
        return round((float) config('consultas.providers.tjsp_eproc.custo_captcha', 0.01)
            * count($this->grausAtendidos()), 4);
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.providers.tjsp_eproc.habilitado', false)
            && array_filter((array) config('consultas.providers.tjsp_eproc.hosts', [])) !== []
            && ! Egresso::para('tjsp_esaj_porta_eproc')->recusa()
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function tetoDaRelacao(): ?int
    {
        return null;
    }

    /** O grau é o da linha (a combinada cobre os dois; a de cada grau, o seu). */
    public function dadosProcessoDe(array $registro): array
    {
        $dados = parent::dadosProcessoDe($registro);

        if (in_array((int) ($registro['grau'] ?? 0), [1, 2], true)) {
            $dados['grau'] = (int) $registro['grau'];
        }

        return $dados;
    }

    /**
     * Três coisas que a base não sabe desta origem: a instância de cada linha, que o último evento não é
     * a trilha (`total_movimentacoes` afirmaria `1`), e o alcance (órgão no teto ou grau não lido).
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $saida = parent::normalizar($raw, $status);
        $bloco = $saida[$this->chave()] ?? null;
        $data = $raw['data'][0] ?? [];

        if (! is_array($bloco) || empty($bloco['registros'])) {
            return $saida;
        }

        $linhas = $this->registrosDe($raw);
        foreach ($bloco['registros'] as $i => $registro) {
            unset($registro['total_movimentacoes']);
            $grau = (int) ($linhas[$i]['grau'] ?? 0);
            $bloco['registros'][$i] = ['processo' => $registro['processo'] ?? ''] + ($grau > 0 ? ['instancia' => $grau.'º grau'] : []) + $registro;
        }

        $ressalvas = [];
        if (($bloco['relacao_limitada'] = ($data['relacao_limitada'] ?? false) === true)) {
            $ressalvas[] = 'O eproc do TJSP devolve no máximo 1.000 processos por órgão consultado, e esta relação '
                .'chegou perto desse limite: pode haver mais processos do que os listados.';
        }
        foreach ((array) ($data['graus_nao_lidos'] ?? []) as $grau) {
            $ressalvas[] = "O {$grau}º grau não respondeu nesta consulta: a relação é parcial e não afirma ausência de processos nele.";
        }
        $bloco['mensagem'] = trim(implode(' ', [$bloco['mensagem'] ?? '', ...$ressalvas]));
        $saida[$this->chave()] = $bloco;

        return $saida;
    }

    protected function chavesExtras(): array
    {
        return array_merge(parent::chavesExtras(), ['ficha_url', 'competencia', 'acervo']);
    }
}
