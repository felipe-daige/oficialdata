<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\Processo;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Monitoramento\ResultadoBuscaProcessos;
use App\Services\SaldoService;
use App\Support\PdfReport;
use App\Support\Reports\AnexosPdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MontarDossieJudicial
{
    public function __construct(private LeitorResultados $leitor, private ResultadoBuscaProcessos $buscas) {}

    public function dados(RelatorioPedido $pedido): array
    {
        $linhas = [];
        $anexos = [];
        $numeros = [];
        $ocorrencias = [];
        $respostasProcessuais = [];
        foreach (ConsultaLote::whereIn('id', $pedido->todosLotes())->get() as $lote) {
            $snapshot = $this->buscas->snapshot($lote);
            foreach ($snapshot['fontes'] as $resposta) {
                $respostasProcessuais[$resposta['chave']] = $resposta;
            }
            $numeros = array_merge($numeros, $snapshot['numeros']);
            foreach ($snapshot['ocorrencias'] as $cnj => $origens) {
                $ocorrencias[$cnj] = array_merge($ocorrencias[$cnj] ?? [], $origens);
            }
        }
        foreach (data_get($pedido->composicao, 'judicial.fontes', []) as $fonte) {
            $etapa = $fonte['tipo'] === 'certidoes' ? RelatorioPedido::ETAPA_PRINCIPAL : RelatorioPedido::ETAPA_PROCESSOS;
            // Não misturar uma resposta de outra UF ou de outro pedido.
            $ids = ConsultaLote::whereIn('id', $pedido->lotesDa($etapa))->whereJsonContains('fontes_selecionadas', $fonte['chave'])->pluck('id')->all();
            $dados = GerarRelatorioJob::dadosDosLotes($ids, $pedido);
            $situacao = $this->leitor->situacao($dados, $fonte['chave']);
            $bloco = $this->leitor->bloco($dados, $fonte['chave']);
            $meta = $this->leitor->metaDe($dados, $fonte['chave']);
            $retorno = new \App\Services\Consultas\Dto\ResultadoFonte($fonte['chave'], $bloco ? [$fonte['chave'] => $bloco] : [], $meta['status'] ?? 'sucesso');
            if ($retorno->ehFalhaEstornavel() || $retorno->apenasNaoConsulta()) {
                $situacao = LeitorResultados::NAO_RESPONDEU;
            }
            $respostaProcessual = $fonte['tipo'] === 'processos' ? ($respostasProcessuais[$fonte['chave']] ?? []) : [];
            $linhas[] = $fonte + ['situacao' => $situacao, 'estado_processual' => $respostaProcessual['estado'] ?? null,
                'ressalvas' => $respostaProcessual['ressalvas'] ?? [],
                'resposta' => $situacao === LeitorResultados::NAO_RESPONDEU ? 'Fonte sem entrega de resposta' : ($respostaProcessual['rotulo'] ?? $this->leitor->statusTexto($dados, $fonte['chave'])),
                'consultado_em' => $bloco['consultado_em'] ?? null,
                'em' => $this->leitor->metaDe($dados, $fonte['chave'])['em'] ?? null];
            if (($relativo = $this->leitor->comprovante($dados, $fonte['chave'])) && ($path = AnexosPdf::caminho($relativo, $pedido->user_id))) {
                $anexos[] = $path;
            }
        }
        $numeros = array_values(array_unique($numeros));
        sort($numeros);
        $processos = Processo::where('user_id', $pedido->user_id)->whereIn('numero_cnj', $numeros)->get()->keyBy('numero_cnj');

        return ['pedido' => $pedido, 'linhas' => $linhas, 'numeros' => $numeros, 'ocorrencias' => $ocorrencias,
            'processos' => $processos, 'anexos' => array_values(array_unique($anexos)), 'anexosDisponiveis' => AnexosPdf::disponivel(),
            'mapaCobertura' => $this->mapa($pedido),
            'hash' => PdfReport::hashDocumento('dossie-judicial', $pedido->id, $pedido->documento)];
    }

    /** Mesmo SVG da seleção, com cores fixas compatíveis com o PDF claro. */
    private function mapa(RelatorioPedido $pedido): string
    {
        $xml = new \DOMDocument;
        $xml->loadXML(view('autenticado.relatorios._mapa-ufs')->render());
        $xpath = new \DOMXPath($xml);
        $fontes = data_get($pedido->composicao, 'judicial.fontes', []);
        foreach ($xpath->query('//*[@data-mapa-uf or @data-mapa-rotulo]') as $grupo) {
            $uf = $grupo->getAttribute('data-mapa-uf') ?: $grupo->getAttribute('data-mapa-rotulo');
            $selecionado = in_array($uf, $pedido->ufs, true);
            $temFonte = collect($fontes)->contains(fn ($f) => in_array($uf, $f['ufs'], true));
            foreach ($grupo->getElementsByTagName('path') as $path) {
                $path->setAttribute('fill', $temFonte ? '#dbeafe' : '#f1f5f9');
                $path->setAttribute('stroke', $selecionado ? '#1e4679' : '#94a3b8');
                $path->setAttribute('stroke-width', $selecionado ? '2.5' : '0.7');
            }
            foreach ($grupo->getElementsByTagName('text') as $text) {
                $text->setAttribute('fill', '#0f172a');
                $text->setAttribute('font-size', '24');
                $text->setAttribute('font-family', 'DejaVu Sans');
            }
            foreach ($grupo->getElementsByTagName('rect') as $rect) {
                $rect->setAttribute('fill', '#ffffff');
                $rect->setAttribute('stroke', '#94a3b8');
            }
        }
        foreach ($xpath->query('//*[@class="rel-mapa__linha"]') as $linha) {
            $linha->setAttribute('fill', 'none');
            $linha->setAttribute('stroke', '#94a3b8');
        }

        return 'data:image/svg+xml;base64,'.base64_encode($xml->saveXML());
    }

    public function gerar(RelatorioPedido $pedido): void
    {
        $pedido->refresh();
        if (! $pedido->aberto() || $pedido->estornado_em !== null) {
            return;
        }
        $dados = $this->dados($pedido);
        $pdf = PdfReport::render('reports.judicial.dossie', $dados)->output();
        $pdf = AnexosPdf::juntar($pdf, $dados['anexos']);
        $path = 'arquivos/'.$pedido->user_id.'/dossie-judicial-'.$pedido->id.'.pdf';
        DB::transaction(function () use ($pedido, $dados, $path, $pdf) {
            $pedido = RelatorioPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            if (! $pedido->aberto() || $pedido->estornado_em) {
                return;
            }
            // O lock protege também os bytes: uma montagem tardia não pode substituir a entrega.
            // O disco local pode retornar false sem lançar exceção; pronto exige arquivo gravado.
            if (! Storage::disk('local')->put($path, $pdf)) {
                throw new \RuntimeException('Não foi possível arquivar o dossiê judicial.');
            }
            $comp = (array) $pedido->composicao;
            $parcial = false;
            $semEntrega = [];
            foreach ($dados['linhas'] as $linha) {
                if (in_array($linha['situacao'], [LeitorResultados::NAO_RESPONDEU, LeitorResultados::NAO_CONSULTADA], true)) {
                    $parcial = true;
                    $semEntrega[] = (string) $linha['chave'];
                    $chave = 'judicial_'.$linha['chave'];
                    if (! isset($comp['estornos_parciais'][$chave])) {
                        if ($linha['preco'] > 0) {
                            app(SaldoService::class)->add(User::findOrFail($pedido->user_id), $linha['preco'], type: RelatorioPedidoService::TIPO_ESTORNO,
                                description: 'Fonte sem entrega no dossiê judicial #'.$pedido->id.' · '.$linha['nome'], source: $pedido);
                        }
                        $comp['estornos_parciais'][$chave] = $linha['preco'];
                    }
                } elseif ($linha['situacao'] === LeitorResultados::INDETERMINADA || ($linha['estado_processual'] ?? null) === 'parcial') {
                    $parcial = true;
                }
            }
            // Cota (preço único, 10/11/2026): a fonte sem entrega devolve a unidade; na busca
            // processual, só quando nenhum tribunal do grupo entregou.
            if (($ids = (array) data_get($comp, 'judicial.franquia_ids', [])) !== [] && $semEntrega !== []) {
                app(\App\Services\Consultas\FranquiaCota::class)->estornarFontes(\App\Models\FranquiaConsumoRegistro::whereIn('id', $ids), $semEntrega);
            }
            $comp['cobertura_entregue'] = ['parcial' => $parcial];
            $pedido->update(['composicao' => $comp, 'arquivo_path' => $path, 'hash_doc' => $dados['hash'], 'paginas' => AnexosPdf::contar($pdf),
                'status' => RelatorioPedido::STATUS_PRONTO, 'concluido_em' => now(), 'erro' => null,
                'achados' => [count($dados['numeros']).' processos únicos nos registros recebidos.'], 'semaforo' => null]);
        });
        app(RetencaoRelatorio::class)->registrar($pedido->fresh());
    }
}
