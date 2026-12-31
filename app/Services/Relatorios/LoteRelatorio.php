<?php

namespace App\Services\Relatorios;

use App\Jobs\ExpandirPaginasJob;
use App\Jobs\ProcessarConsultaJob;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Models\ConsultaResultado;
use App\Models\PesquisaPreviaPedido;
use App\Models\RelatorioPedido;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\BuscaNacional\FatiasBuscaNacional;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\FecharLoteService;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;

/**
 * Abre os lotes de consulta de um pedido de relatório — a R$ 0.
 *
 * 🔴 É o `ExecutarLoteAvulsoService` sem a parte do dinheiro, e de propósito: o relatório já foi
 * pago no pedido. Débito aqui seria cobrança dupla; e o `precosVenda` zerado faz o estorno por
 * fonte do motor devolver zero (sem ele, o job estornaria o CUSTO INTERNO da fonte que falhasse).
 * Todo o resto — breaker, comprovante arquivado, persistência, fechamento — é o motor de sempre.
 *
 * A aplicabilidade é decidida pela matriz canônica em modo OFERTA (sem sair para a rede): fonte que
 * não se aplica ao alvo (falta dado, fora de cobertura) fica gravada em `_fontes_excluidas` e o
 * PDF a mostra como "não consultada".
 */
class LoteRelatorio
{
    public function __construct(
        private CatalogoFontesAvulsas $catalogo,
        private AplicabilidadeMatriz $matriz,
        private PersistenciaCnpj $persistencia,
    ) {}

    /**
     * @param  list<string>  $fontes
     * @param  array<string, mixed>  $resumo
     */
    public function abrir(RelatorioPedido $pedido, array $alvo, array $fontes, string $etapa, bool $fatiado = false, ?string $fila = null, array $resumo = []): ConsultaLote
    {
        return $this->abrirLote((int) $pedido->user_id, (string) ($alvo['tipo_pessoa'] ?? $pedido->tipo_pessoa), $pedido->finalidade, $alvo, $fontes,
            'relatorio-'.$pedido->id.'-'.$etapa, ConsultaLote::ORIGEM_RELATORIO,
            $resumo + ($pedido->filaParceiro() ? ['relatorio_parceiro' => true] : []), $pedido->tipo === 'bens',
            antesDoJob: fn (ConsultaLote $lote) => $this->registrar($pedido, $etapa, $lote->id),
            nomeBatch: "relatorio-{$pedido->id}-{$etapa}", log: ['pedido' => $pedido->id, 'etapa' => $etapa],
            fatiado: $fatiado, fila: $fila ?? $pedido->filaParceiro(),
            conferidas: isset($pedido->composicao['preco']['credito_por_alvo'])
                ? array_values(array_filter(array_intersect($fontes, CreditoRelatorio::fontes((string) ($alvo['tipo_pessoa'] ?? $pedido->tipo_pessoa))),
                    fn (string $chave) => CreditoRelatorio::fonteDisponivel($chave, (string) ($alvo['tipo_pessoa'] ?? $pedido->tipo_pessoa))))
                : []);
    }

    /**
     * O lote a R$ 0 sem pedido de relatório: o mesmo motor, para quem já cobrou do lado de lá (documento de
     * parceiro isento, `DocumentosApi`). `$referenciaNoAlvo` liga o lote à pesquisa prévia que ele abrir.
     *
     * @param  list<string>  $fontes
     * @param  array<string, mixed>  $resumo
     * @param  (callable(ConsultaLote): void)|null  $antesDoJob
     * @param  array<string, mixed>  $log
     * @param  list<string>  $conferidas  ver `AplicabilidadeMatriz::montar`
     */
    public function abrirLote(int $userId, string $tipoPessoa, ?string $finalidade, array $alvo, array $fontes, string $tabId, string $origem,
        array $resumo = [], bool $referenciaNoAlvo = false, ?callable $antesDoJob = null, ?string $nomeBatch = null, array $log = [],
        bool $fatiado = false, ?string $fila = null, array $conferidas = []): ConsultaLote
    {
        $matriz = $this->matriz->montar($fontes, [$alvo], Modo::OFERTA, $conferidas);
        $aplicaveis = $matriz->fontesDe($alvo);
        $sensivel = $this->catalogo->selecaoTemSensivel($aplicaveis);

        $lote = ConsultaLote::create(array_filter([
            'user_id' => $userId,
            'cliente_id' => null,
            'plano_id' => null,
            'fontes_selecionadas' => $aplicaveis,
            'status' => ConsultaLote::STATUS_PROCESSANDO,
            'total_participantes' => 1,
            'creditos_cobrados' => 0,
            'tab_id' => $tabId,
            'origem' => $origem,
            // A finalidade declarada no pedido vale para as fontes sensíveis que ele roda.
            'sensivel_finalidade' => $sensivel ? $finalidade : null,
            'sensivel_base_legal' => $sensivel ? config('advocacia.sensivel.base_legal') : null,
            'sensivel_declarado_em' => $sensivel ? now() : null,
            'resultado_resumo' => $resumo ?: null,
        ], fn ($v) => $v !== null) + ['cliente_id' => null, 'plano_id' => null]);

        if (($alvo['tipo'] ?? null) === 'participante') {
            $lote->participantes()->syncWithoutDetaching([(int) $alvo['id']]);
        }

        $exclusoes = $matriz->exclusoesDe($alvo);
        if ($exclusoes !== []) {
            $this->persistencia->gravarFontesExcluidas($lote->id, (string) $alvo['tipo'], (int) $alvo['id'], $exclusoes);
        }

        if ($antesDoJob !== null) {
            $antesDoJob($lote);
        }

        if ($aplicaveis === []) {
            $lote->update(['status' => ConsultaLote::STATUS_CONCLUIDO, 'processado_em' => now()]);

            return $lote;
        }

        if ($referenciaNoAlvo) {
            $alvo['referencia_tipo'] = 'consulta_lote';
            $alvo['referencia_id'] = $lote->id;
        }

        if (isset($resumo['espera_teto'])) {
            $resumo['espera_teto']['dados'] = encrypt([$alvo, $tipoPessoa]);
            $lote->update(['resultado_resumo' => $resumo, 'status' => ConsultaLote::STATUS_PENDENTE]);

            return $lote;
        }

        return $this->despacharLote($lote, $alvo, $tipoPessoa, $nomeBatch, $log, $fatiado, $fila);
    }

    public function despacharLote(ConsultaLote $lote, array $alvo, string $tipoPessoa, ?string $nomeBatch = null, array $log = [], bool $fatiado = false, ?string $fila = null): ConsultaLote
    {
        $userId = $lote->user_id;
        $tabId = $lote->tab_id;
        $origem = $lote->origem;
        $aplicaveis = $lote->fontes_selecionadas;
        $job = new ProcessarConsultaJob(
            loteId: $lote->id,
            alvoTipo: (string) $alvo['tipo'],
            alvoId: (int) $alvo['id'],
            userId: $userId,
            tabId: (string) $lote->tab_id,
            consultasIncluidas: $this->catalogo->atributosDe($aplicaveis, $tipoPessoa),
            alvo: $alvo,
            etapas: $this->catalogo->etapasDe($aplicaveis, $tipoPessoa),
            somenteFontes: $this->catalogo->fontesExecutaveisPara($aplicaveis, $tipoPessoa),
            precosVenda: array_fill_keys($aplicaveis, 0.0),
            serasaDoPedido: in_array('serasa', $aplicaveis, true),
        );

        $loteId = $lote->id;
        $jobs = [$job];
        if ($fatiado) {
            // Busca nacional (consulta de processos da Ficha): uma cadeia de jobs, um por sistema, como em
            // `ExecutarLoteAvulsoService` (`FatiasBuscaNacional`): num job só, o teto de 900 s estoura. A janela do
            // lote (`cadeia_fatias`) cresce com as fatias, para o vigia não fechá-lo no meio.
            $cadeia = [];
            foreach (FatiasBuscaNacional::de((array) $job->somenteFontes) as $i => $fatia) {
                $parte = clone $job;
                $parte->somenteFontes = $fatia;
                $parte->precosVenda = array_intersect_key((array) $job->precosVenda, array_flip($fatia));
                $parte->fatia = $i;
                $parte->maxExceptions = 3;
                $cadeia[] = $parte;
            }
            $jobs = [$cadeia];
            $lote->update(['resultado_resumo' => array_merge((array) $lote->resultado_resumo, ['cadeia_fatias' => count($cadeia)])]);
        }
        $pendente = Bus::batch($jobs)
            ->name(($nomeBatch ?? $tabId).'-'.$loteId)
            ->then(fn () => app(FecharLoteService::class)->fechar($loteId, resumo: ['engine' => 'laravel', 'modo' => $origem]));
        if ($fatiado) {
            // Um elo que falha de vez cancela a cadeia e o `then()` nunca roda: fecha na hora com o que já respondeu.
            $pendente->catch(fn () => app(FecharLoteService::class)->fechar($loteId, resumo: ['engine' => 'laravel', 'modo' => $origem, 'origem' => 'cadeia_falhou']));
        }
        if ($fila !== null) {
            $pendente->onQueue($fila);
        }
        $pendente->dispatch();

        Log::info('relatorio: lote aberto', $log + ['lote' => $loteId, 'origem' => $origem, 'fontes' => $aplicaveis]);

        return $lote;
    }

    /**
     * Busca as páginas 2..`$ate` de uma fonte paginada, a R$ 0, pelo mesmo job da compra de páginas.
     *
     * @param  list<int>  $paginas
     */
    public function expandir(RelatorioPedido $pedido, ConsultaResultado $resultado, string $chaveFonte, array $paginas): ConsultaLote
    {
        $lote = ConsultaLote::create([
            'user_id' => $pedido->user_id,
            'plano_id' => null,
            'status' => ConsultaLote::STATUS_PROCESSANDO,
            'total_participantes' => 1,
            'creditos_cobrados' => 0,
            'fontes_selecionadas' => [$chaveFonte],
            'origem' => ConsultaLote::ORIGEM_RELATORIO,
            'resultado_resumo' => [
                'modo' => 'expansao_paginas',
                'engine' => 'laravel',
                'resultado_origem_id' => $resultado->getKey(),
                'fonte' => $chaveFonte,
                'paginas' => $paginas,
                'paginas_concluidas' => 0,
                'preco_pagina' => 0,
                'relatorio_pedido_id' => $pedido->id,
                'relatorio_parceiro' => $pedido->filaParceiro() !== null,
            ],
        ]);

        $this->registrar($pedido, 'expansao', $lote->id);

        ExpandirPaginasJob::dispatch(
            loteId: (int) $lote->id,
            resultadoId: (int) $resultado->getKey(),
            chaveFonte: $chaveFonte,
            paginas: $paginas,
            userId: (int) $pedido->user_id,
            precoPagina: 0.0,
        )->onQueue($pedido->filaParceiro() ?? 'expansao');

        return $lote;
    }

    /**
     * A execução e as entregas diferidas terminaram? Fechar o batch não significa emitir a certidão.
     * Falhas terminais permitem seguir com a lacuna; pedidos em emissão/reteste continuam esperando.
     */
    public function fechados(array $ids): bool
    {
        if ($ids === []) {
            return true;
        }

        $abertos = ConsultaLote::whereIn('id', $ids)
            ->whereNotIn('status', [ConsultaLote::STATUS_CONCLUIDO, ConsultaLote::STATUS_ERRO, ConsultaLote::STATUS_FINALIZADO])
            ->count();

        if ($abertos > 0
            || CertidaoPedido::whereIn('consulta_lote_id', $ids)->whereIn('estado', CertidaoPedido::ABERTOS)->exists()
            || ConsultaPendencia::whereIn('referencia_id', $ids)->where('tipo', ConsultaPendencia::TIPO_CONSULTA_CNPJ)->aguardando()->exists()
            || PesquisaPreviaPedido::where('referencia_tipo', 'consulta_lote')->whereIn('referencia_id', $ids)->emAberto()->exists()) {
            return false;
        }

        // Também cobre o intervalo entre gravar a resposta de protocolo e registrar o acompanhamento.
        foreach (ConsultaResultado::whereIn('consulta_lote_id', $ids)->get(['resultado_dados']) as $resultado) {
            if (self::aguardaComprovante((array) $resultado->resultado_dados)) {
                return false;
            }
        }

        return true;
    }

    public static function aguardaComprovante(array $dados): bool
    {
        foreach ($dados as $chave => $bloco) {
            if (! str_starts_with((string) $chave, '_') && is_array($bloco)
                && (($bloco['status_consulta'] ?? null) === 'EM_EMISSAO' || ! empty($bloco['comprovante_pendente']))) {
                return true;
            }
        }

        return false;
    }

    private function registrar(RelatorioPedido $pedido, string $etapa, int $loteId): void
    {
        $lotes = (array) ($pedido->lotes ?? []);
        $lotes[$etapa] = array_values(array_unique(array_merge((array) ($lotes[$etapa] ?? []), [$loteId])));
        $pedido->lotes = $lotes;
        $pedido->save();
    }
}
