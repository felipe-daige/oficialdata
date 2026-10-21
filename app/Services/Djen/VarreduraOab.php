<?php

namespace App\Services\Djen;

use App\Models\DjenComunicacao;
use App\Models\OabMonitorada;
use App\Services\Monitoramento\RegistroExecucaoMonitoramento;
use Carbon\CarbonImmutable;

/**
 * Histórico e varredura do DJEN por OAB — docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §F3.
 *
 * O histórico anda em PASSOS com cursor: numa OAB grande ele leva ~1 h (medido: ~1 página/min sob
 * carga), e o worker mata job com mais de 600 s. Cada passo grava o que leu (idempotente) e devolve
 * de onde o próximo continua. Falha do DJEN é `DjenIndisponivel` — nunca "fim da lista", que marcava
 * o histórico como carregado pela metade.
 */
class VarreduraOab
{
    /** Justiça estadual: segmento CNJ `8.xx` → UF (numeração oficial do CNJ). */
    public const UFS_TJ = ['8.01' => 'AC', '8.02' => 'AL', '8.03' => 'AP', '8.04' => 'AM', '8.05' => 'BA', '8.06' => 'CE',
        '8.07' => 'DF', '8.08' => 'ES', '8.09' => 'GO', '8.10' => 'MA', '8.11' => 'MT', '8.12' => 'MS', '8.13' => 'MG',
        '8.14' => 'PA', '8.15' => 'PB', '8.16' => 'PR', '8.17' => 'PE', '8.18' => 'PI', '8.19' => 'RJ', '8.20' => 'RN',
        '8.21' => 'RS', '8.22' => 'RO', '8.23' => 'RR', '8.24' => 'SC', '8.25' => 'SE', '8.26' => 'SP', '8.27' => 'TO'];

    /** `count` satura em 10000: janela que bate nisso é fatiada (ano → mês → dia). */
    private const SATURADO = 10000;

    /** O DJEN tem dado desde 2021 (medido 2026-09-29). */
    private const PRIMEIRO_ANO = 2021;

    public function __construct(
        private DjenClient $djen,
        private RegistrarComunicacoesDjen $registrar,
        private ProgressoOab $progresso,
        // O que a trilha admin lê — varredura de OAB não nasce como lote.
        private RegistroExecucaoMonitoramento $execucoes = new RegistroExecucaoMonitoramento,
    ) {}

    /** O histórico inteiro, de uma vez (comando manual e testes). O job usa `passo()`. */
    public function backfill(OabMonitorada $oab): void
    {
        $cursor = null;
        do {
            $cursor = $this->passo($oab, $cursor);
        } while ($cursor !== null);
    }

    /**
     * Anda o histórico até `$maxPaginas` ou `$orcamentoSegundos`, o que vier antes.
     *
     * @param  array{janelas: list<array{0: ?string, 1: ?string}>, pagina: int}|null  $cursor
     * @return array{janelas: list<array{0: ?string, 1: ?string}>, pagina: int}|null `null` = histórico concluído
     *
     * @throws DjenIndisponivel
     */
    public function passo(OabMonitorada $oab, ?array $cursor, int $maxPaginas = PHP_INT_MAX, int $orcamentoSegundos = 240): ?array
    {
        $primeiroPasso = $cursor === null;
        $cursor ??= ['janelas' => [[null, null]], 'pagina' => 1];
        $inicio = microtime(true);
        $lidas = 0;

        while ($cursor['janelas'] !== []) {
            if ($lidas >= $maxPaginas || microtime(true) - $inicio > $orcamentoSegundos) {
                $oab->touch(); // `updated_at` é o sinal de vida que a varredura usa para achar histórico travado

                return $cursor;
            }

            [$de, $ate] = $cursor['janelas'][0];
            $r = $this->djen->pagina($oab->oab(), $cursor['pagina'], $de, $ate);
            if ($r === null) {
                throw new DjenIndisponivel("DJEN não respondeu (OAB {$oab->uf}{$oab->numero}, página {$cursor['pagina']}).");
            }
            $lidas++;

            // O total do cartão de espera: o `count` da 1ª página, sem filtro de data (ver ProgressoOab).
            if ($primeiroPasso && $lidas === 1) {
                $this->progresso->historicoTotal($oab, (int) $r['count']);
            }

            if ($cursor['pagina'] === 1 && $r['count'] >= self::SATURADO && ($fatias = $this->fatiar($de, $ate)) !== []) {
                array_splice($cursor['janelas'], 0, 1, $fatias);

                continue;
            }

            $this->gravar($oab, $r['items'], true);

            $acabou = count($r['items']) < DjenClient::POR_PAGINA
                || min($r['count'], self::SATURADO) <= $cursor['pagina'] * DjenClient::POR_PAGINA;
            if ($acabou) {
                array_shift($cursor['janelas']);
                $cursor['pagina'] = 1;
            } else {
                $cursor['pagina']++;
            }
        }

        $ufs = $oab->processos()->pluck('tribunal')->map(fn ($s) => self::UFS_TJ[$s] ?? null)->filter()->unique()->sort()->values()->all();
        $oab->update(['estados_sugeridos' => $ufs, 'backfill_concluido_em' => now(), 'ultima_varredura_em' => now()]);

        return null;
    }

    /**
     * As comunicações NOVAS da janela. `$aoGravar` recebe as novas de cada página assim que são
     * gravadas: se o DJEN cair na página 3, o que veio nas páginas 1 e 2 já foi avisado — na próxima
     * tentativa elas não seriam mais "novas", e o aviso se perderia.
     *
     * @param  (callable(list<DjenComunicacao>): void)|null  $aoGravar
     * @return list<DjenComunicacao>
     *
     * @throws DjenIndisponivel
     */
    public function janela(OabMonitorada $oab, string $inicio, string $fim, ?callable $aoGravar = null): array
    {
        $novas = [];
        // Tempo e custo da janela para a trilha admin (o DJEN é público: custo zero, medido).
        $custos = app(\App\Services\Provedores\RegistroCustoProvedor::class);
        $medicao = $custos->abrirMedicao();
        $relogio = hrtime(true);
        $medida = fn () => ['duracao_ms' => RegistroExecucaoMonitoramento::decorridoMs($relogio), 'custo' => $custos->fecharMedicao($medicao)];
        for ($p = 1; ; $p++) {
            $r = $this->djen->pagina($oab->oab(), $p, $inicio, $fim);
            if ($r === null) {
                // `novidades` = o que as páginas anteriores trouxeram, já gravado e avisado.
                $this->execucoes->oab($oab, RegistroExecucaoMonitoramento::SEM_RESPOSTA, count($novas), $inicio, $fim, $medida());

                throw new DjenIndisponivel("DJEN não respondeu (OAB {$oab->uf}{$oab->numero}, janela {$inicio}..{$fim}).");
            }

            $daPagina = $this->gravar($oab, $r['items'], false);
            if ($daPagina !== [] && $aoGravar !== null) {
                $aoGravar($daPagina);
            }
            $novas = array_merge($novas, $daPagina);

            if (count($r['items']) < DjenClient::POR_PAGINA || $p * DjenClient::POR_PAGINA >= min($r['count'], self::SATURADO)) {
                break;
            }
        }

        $oab->update(['ultima_varredura_em' => now()]);
        $this->execucoes->oab($oab, $novas !== [] ? RegistroExecucaoMonitoramento::NOVIDADE : RegistroExecucaoMonitoramento::SEM_NOVIDADE, count($novas), $inicio, $fim, $medida());

        return $novas;
    }

    /** @return list<array{0: string, 1: string}> sub-janelas, ou `[]` se já é um dia só */
    private function fatiar(?string $de, ?string $ate): array
    {
        $hoje = CarbonImmutable::now('America/Sao_Paulo')->startOfDay();

        if ($de === null) {
            return array_map(fn ($ano) => ["{$ano}-01-01", "{$ano}-12-31"], range(self::PRIMEIRO_ANO, (int) $hoje->year));
        }

        $ini = CarbonImmutable::parse($de);
        $fim = CarbonImmutable::parse((string) $ate);
        $fatias = [];

        if ($ini->diffInDays($fim) > 31) {
            for ($m = $ini->startOfMonth(); $m->lte($fim); $m = $m->addMonth()) {
                $fatias[] = [$m->max($ini)->toDateString(), $m->endOfMonth()->min($fim)->toDateString()];
            }
        } elseif ($ini->lt($fim)) {
            for ($d = $ini; $d->lte($fim); $d = $d->addDay()) {
                $fatias[] = [$d->toDateString(), $d->toDateString()];
            }
        }

        return $fatias;
    }

    /** @return list<DjenComunicacao> */
    private function gravar(OabMonitorada $oab, array $items, bool $historica): array
    {
        $r = $this->registrar->registrar($oab, $items, $historica);
        if ($r['titular'] !== null && $oab->titular_nome === null) {
            $oab->update(['titular_nome' => $r['titular']]);
        }

        return $r['novas'];
    }
}
