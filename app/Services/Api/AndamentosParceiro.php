<?php

namespace App\Services\Api;

use App\Jobs\PrepararPdfPessoaParceiroJob;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Models\ConsultaResultado;
use App\Models\PesquisaPreviaPedido;
use App\Models\RelatorioPedido;
use App\Services\Relatorios\LoteRelatorio;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;

/** Uma instância por leitura. Cada coleção é carregada de uma vez para todos os protocolos. */
class AndamentosParceiro
{
    private Collection $lotes;

    private Collection $certidoes;

    private array $dados = [];

    private array $abertos = [];

    private array $datas = [];

    private array $pdfs = [];

    public function __construct(private DocumentosApi $documentos) {}

    public static function statusRelatorio(RelatorioPedido $pedido): string
    {
        return $pedido->status;
    }

    public function consultar(Account $conta, array $relatorios, array $documentos): array
    {
        $dono = (int) $conta->owner_user_id;
        $pedidos = RelatorioPedido::where('user_id', $dono)->whereKey($relatorios)
            ->whereNotNull('composicao->referencia_parceiro')->get(['id', 'status', 'updated_at', 'created_at', 'lotes', 'composicao']);
        $internos = $pedidos->flatMap(fn ($p) => collect($p->lotes)->flatten())->filter()->unique()->values()->all();
        $daConta = ConsultaLote::where('user_id', $dono)->where('origem', ConsultaLote::ORIGEM_PARCEIRO)->whereKey($documentos);
        // As UFs pertencem ao protocolo nacional. O subselect só olha os protocolos autorizados.
        $filhos = $daConta->selectRaw("jsonb_path_query(resultado_resumo::jsonb, '$.documento_parceiro.nacional.lotes.*')::bigint");
        $this->lotes = ConsultaLote::where('user_id', $dono)->where(fn ($q) => $q->whereIn('id', $internos)
            ->orWhere(fn ($q) => $q->where('origem', ConsultaLote::ORIGEM_PARCEIRO)
                ->where(fn ($q) => $q->whereIn('id', $documentos)->orWhereIn('id', $filhos))))
            ->get(['id', 'user_id', 'status', 'origem', 'fontes_selecionadas', 'resultado_resumo', 'updated_at', 'created_at'])->keyBy('id');
        $this->carregarPecas();
        $res = $docs = [];
        foreach ($pedidos as $p) {
            $res[$p->id] = $this->linha($p, self::statusRelatorio($p), collect($p->lotes)->flatten()->all());
        }
        foreach ($this->lotes->only($documentos) as $lote) {
            if ($lote->origem !== ConsultaLote::ORIGEM_PARCEIRO
                || (data_get($lote->resultado_resumo, 'documento_parceiro.doc') === DocumentosPessoaApi::CREDITO_COMPLETO
                    && ! \App\Services\Relatorios\CreditoRelatorio::contaParceiraLiberada((int) $conta->id))) {
                continue;
            }
            $ufs = data_get($lote->resultado_resumo, 'documento_parceiro.nacional.lotes', []);
            $status = $this->documentos->situacao($lote, $this)['status'];
            $docs[$lote->id] = $this->linha($lote, $status, [$lote->id, ...array_values((array) $ufs)]);
        }

        if ($this->pdfs) {
            Queue::bulk(array_values($this->pdfs), '', config('api.relatorios.fila', 'default'));
        }

        return ['relatorios' => (object) $res, 'documentos' => (object) $docs];
    }

    public function prepararPdf(ConsultaLote $lote): void
    {
        $this->pdfs[$lote->id] = new PrepararPdfPessoaParceiroJob($lote->id);
    }

    private function carregarPecas(): void
    {
        $this->dados = $this->abertos = $this->datas = $this->pdfs = [];
        $ids = $this->lotes->keys()->all();
        foreach ($this->lotes as $lote) {
            $this->datas[$lote->id] = $lote->updated_at ?? $lote->created_at;
        }
        $this->certidoes = CertidaoPedido::whereIn('consulta_lote_id', $ids)
            ->get(['consulta_lote_id', 'tipo', 'estado', 'updated_at', 'correlacao', 'alvo_contexto', 'erro'])->groupBy('consulta_lote_id');
        foreach ($this->certidoes as $id => $grupo) {
            foreach ($grupo as $p) {
                $this->registrar($id, $p, in_array($p->estado, CertidaoPedido::ABERTOS, true));
            }
        }
        $pendencias = ConsultaPendencia::whereIn('referencia_id', $ids)->where('tipo', ConsultaPendencia::TIPO_CONSULTA_CNPJ);
        foreach ($pendencias->get(['referencia_id', 'status', 'updated_at']) as $p) {
            $this->registrar($p->referencia_id, $p, ! $p->encerrada());
        }
        $previas = PesquisaPreviaPedido::whereIn('referencia_id', $ids)->where('referencia_tipo', 'consulta_lote');
        foreach ($previas->get(['referencia_id', 'estado', 'updated_at']) as $p) {
            $this->registrar($p->referencia_id, $p, in_array($p->estado, PesquisaPreviaPedido::ABERTOS, true));
        }
        $docs = $this->lotes->where('origem', ConsultaLote::ORIGEM_PARCEIRO)->keys()->all();
        $resultados = ConsultaResultado::whereIn('consulta_lote_id', $ids)->select('consulta_lote_id', 'updated_at')
            ->selectRaw('case when consulta_lote_id in ('.implode(',', array_map('intval', $docs ?: [0])).') then resultado_dados end as resultado_dados');
        foreach ($resultados->cursor() as $r) {
            $dados = (array) $r->resultado_dados;
            $this->dados[$r->consulta_lote_id] ??= $dados;
            $this->registrar($r->consulta_lote_id, $r, LoteRelatorio::aguardaComprovante($dados));
        }
    }

    private function registrar(int $id, $peca, bool $aberta): void
    {
        if ($aberta) {
            $this->abertos[$id] = true;
        }
        if ($peca->updated_at > $this->datas[$id]) {
            $this->datas[$id] = $peca->updated_at;
        }
    }

    private function linha(ConsultaLote|RelatorioPedido $item, string $status, array $ids): array
    {
        $data = $item->updated_at ?? $item->created_at;
        foreach ($ids as $id) {
            $data = max($data, $this->datas[$id] ?? null);
        }
        $resumo = $item instanceof ConsultaLote ? $item->resultado_resumo : $item->composicao;

        return ['status' => $status, 'atualizado_em' => $data?->toIso8601String(), 'espera' => isset($resumo['espera_teto']) ? 'cartorio' : null];
    }

    public function dados(int $id): array
    {
        return $this->dados[$id] ?? [];
    }

    public function certidoes(int $id): Collection
    {
        return $this->certidoes->get($id, collect());
    }

    public function filho(int $id): ?ConsultaLote
    {
        $filho = $this->lotes->get($id);

        return $filho?->origem === ConsultaLote::ORIGEM_PARCEIRO ? $filho : null;
    }

    public function fechado(int $id): bool
    {
        return ! isset($this->abertos[$id]);
    }
}
