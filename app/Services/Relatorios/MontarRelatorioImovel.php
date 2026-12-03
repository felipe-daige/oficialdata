<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\MatriculaLeitura;
use App\Models\RelatorioPedido;
use App\Services\Cartorio\LeituraMatricula;
use App\Support\NomeFonte;
use App\Support\PdfReport;
use App\Support\Reports\AnexosPdf;
use App\Support\Reports\ParecerPdf;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Última etapa do R2: lê os lotes por pessoa, aplica `SemaforoImovel`, escreve a leitura e gera o
 * PDF com a matrícula anexa (docs/produtos/relatorios/r2-compra-imovel.md §6 e §7). Nenhuma
 * chamada a origem.
 *
 * ⚠️ Os lotes são lidos POR PESSOA (`composicao.pessoas[].lotes`): `dadosDosLotes()` soma por chave
 * de fonte, e o processo do vendedor sobrescreveria o do dono anterior se fossem somados juntos.
 */
class MontarRelatorioImovel
{
    public const CHECKLIST = [
        ['Declaração de quitação do condomínio assinada pelo síndico, com a ata que o elegeu', 'Dívida de condomínio acompanha o imóvel e passa para o comprador.'],
        ['Certidão negativa de débitos de IPTU', 'IPTU atrasado também acompanha o imóvel.'],
        ['Certidão de inteiro teor da matrícula com até 30 dias na data da escritura', 'É ela que tem fé pública; a visualização deste relatório não tem.'],
        ['Consulta à CNIB (Central Nacional de Indisponibilidade de Bens) em nome dos vendedores', 'Não fazemos automaticamente; a leitura só pega indisponibilidade já averbada nesta matrícula.'],
        ['Habite-se e averbação da construção', 'Necessários quando a área construída da matrícula diverge da anunciada.'],
        ['Vendedor pessoa jurídica: contrato social e ata que autorizam a venda', 'Sem eles a venda pode ser anulada.'],
        ['Vendedor casado: assinatura do cônjuge (outorga)', 'Exigida salvo regime de separação total de bens.'],
    ];

    /** "Pronto para anunciar": o que o dono deve ter em mãos antes de anunciar. */
    public const CHECKLIST_ANUNCIAR = [
        ['Certidão negativa de débitos de IPTU', 'O comprador vai pedir: IPTU atrasado acompanha o imóvel.'],
        ['Habite-se e averbação da construção', 'Necessários quando a área construída da matrícula diverge da anunciada.'],
        ['Documentos do dono: RG, CPF e certidão de casamento ou nascimento', 'O comprador e o cartório vão pedir na escritura.'],
    ];

    public function __construct(
        private LeitorResultados $leitor,
        private Semaforo $semaforoR1,
        private SemaforoImovel $semaforo,
        private LeituraRelatorio $leitura,
    ) {}

    /**
     * A lista do PDF e da tela da Ficha. O item do IPTU só sai com a certidão de IPTU negativa em mãos.
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function checklist(string $modo, bool $iptuNegativa): array
    {
        return array_values(array_filter($modo === 'anunciar' ? self::CHECKLIST_ANUNCIAR : self::CHECKLIST, fn ($item) => ! ($iptuNegativa && str_contains($item[0], 'IPTU'))));
    }

    public function gerar(RelatorioPedido $pedido): void
    {
        $inicioMedicao = MedicaoRelatorio::iniciar();
        $dados = $this->dados($pedido);
        $dados['coberturaEntrega'] = app(CoberturaRelatorio::class)->avaliar($pedido);

        $anexos = [];
        $copiaMatricula = null;
        $caminhoMatricula = AnexosPdf::caminho($dados['documento']['path'] ?? null, (int) $pedido->user_id);
        if (($caminho = $caminhoMatricula) !== null) {
            // A matrícula entra sem os dados do requerente; se a cópia falhar, o relatório sai sem o anexo.
            $copiaMatricula = app(\App\Services\Consultas\Cartorio\DocumentoSemRequerente::class)
                ->paraEntrega($caminho, (string) ($dados['documento']['fonte'] ?? 'registradores_matricula'));
            if ($copiaMatricula !== null) {
                $anexos[] = $copiaMatricula;
            }
        }
        // Certidão de IPTU da prefeitura, depois da matrícula.
        if (($caminho = AnexosPdf::caminho($dados['iptu_documento']['path'] ?? null, (int) $pedido->user_id)) !== null) {
            $anexos[] = $caminho;
        }
        $paginasAnexas = array_sum(array_map(fn ($c) => (int) (AnexosPdf::paginas($c) ?? 0), $anexos));
        try {
            $bytes = AnexosPdf::juntar(ParecerPdf::render('reports.relatorio.imovel', $dados, $paginasAnexas), $anexos);
        } finally {
            if ($copiaMatricula !== null && $caminhoMatricula !== null) {
                \App\Services\Consultas\Cartorio\DocumentoSemRequerente::descartar($copiaMatricula, $caminhoMatricula);
            }
        }

        $path = "arquivos/{$pedido->user_id}/relatorio-imovel-{$pedido->id}.pdf";
        if (! Storage::disk('local')->put($path, $bytes)) {
            throw new \RuntimeException('Não foi possível arquivar o relatório de compra de imóvel.');
        }

        $pedido->update([
            'status' => RelatorioPedido::STATUS_PRONTO,
            'semaforo' => $dados['semaforo']['cor'],
            'achados' => ['semaforo' => $dados['semaforo'], 'conferencia' => $dados['conferencia'], 'leitura_id' => $dados['leituraModel']?->id,
                'iptu_negativa' => $dados['iptuNegativa']],
            'leitura_ia' => $dados['leituraTexto']['texto'],
            'arquivo_path' => $path,
            'hash_doc' => $dados['hashDoc'],
            'paginas' => AnexosPdf::contar($bytes) ?: null,
            'concluido_em' => now(),
            'erro' => null,
        ]);
        MedicaoRelatorio::registrar($pedido, $inicioMedicao, $dados['leituraTexto']);
        app(RetencaoRelatorio::class)->registrar($pedido);
        app(CoberturaRelatorio::class)->compensar($pedido);

        Log::info('relatorio: imovel pronto', ['pedido' => $pedido->id, 'semaforo' => $dados['semaforo']['cor']]);
    }

    /** O payload do PDF. Público para teste. */
    public function dados(RelatorioPedido $pedido): array
    {
        $comp = (array) ($pedido->composicao ?? []);
        $opcoes = (array) ($comp['opcoes'] ?? []);
        $leitura = ! empty($comp['leitura_id']) ? MatriculaLeitura::find($comp['leitura_id']) : null;
        $lida = $leitura?->concluida() ? (array) $leitura->leitura : null;

        $vendedores = [];
        $donos = [];
        $semResposta = [];
        foreach ((array) ($comp['pessoas'] ?? []) as $p) {
            $resultados = GerarRelatorioJob::dadosDosLotes((array) ($p['lotes'] ?? []));
            $linhas = $this->linhas((array) ($p['fontes'] ?? []), $resultados);
            $processos = $this->processos($linhas, $resultados, $p['data_transmissao'] ?? null);
            foreach ($linhas as $l) {
                if ($l['situacao'] === LeitorResultados::NAO_RESPONDEU) {
                    $semResposta[] = $l['rotulo'].' ('.($p['nome'] ?: $p['documento']).')';
                }
            }
            $pessoa = $p + ['linhas' => $linhas, 'processos' => $processos];
            if (($p['papel'] ?? '') === 'vendedor') {
                $pessoa['semaforo'] = $this->semaforoR1->avaliar(array_values($linhas));
                $vendedores[] = $pessoa;
            } else {
                $pessoa['acao_anterior'] = array_values(array_filter($processos, fn ($x) => $x['anterior_transmissao'] === true));
                $donos[] = $pessoa;
            }
        }

        $prefeitura = [];
        $iptuDocumento = null;
        $pl = (array) ($comp['prefeitura_lotes'] ?? []);
        if (! empty($pl['lotes'])) {
            $resultados = GerarRelatorioJob::dadosDosLotes((array) $pl['lotes']);
            foreach ((array) $pl['fontes'] as $chave) {
                $situacao = $chave === 'cnd_imovel_municipal'
                    ? $this->situacaoIptu($resultados)
                    : $this->leitor->situacao($resultados, $chave);
                $prefeitura[] = ['chave' => $chave, 'rotulo' => NomeFonte::de($chave), 'situacao' => $situacao,
                    'status_texto' => $chave === 'cnd_imovel_municipal'
                        ? (string) ($resultados['cnd_imovel_municipal']['mensagem'] ?? $this->leitor->statusTexto($resultados, $chave))
                        : $this->leitor->statusTexto($resultados, $chave)];
                if ($situacao === LeitorResultados::NAO_RESPONDEU) {
                    $semResposta[] = NomeFonte::de($chave);
                }
            }
            $iptuPath = (string) ($resultados['cnd_imovel_municipal']['comprovante_arquivo'] ?? '');
            $iptuDocumento = $iptuPath !== '' ? ['path' => $iptuPath] : null;
        }

        $semaforo = $this->semaforo->avaliar([
            'leitura_status' => $leitura?->status ?? LeituraMatricula::STATUS_FALHOU,
            'recusados' => (int) ($leitura?->recusados ?? 0),
            'onus_vigentes' => (array) ($lida['onus_vigentes'] ?? []),
            'alertas_leitura' => $lida !== null ? (array) ($leitura->alertas ?? []) : [],
            'conferencia' => (array) ($comp['conferencia'] ?? []),
            'vendedores_cor' => array_map(fn ($v) => ['nome' => $v['nome'] ?: $v['documento'], 'cor' => $v['semaforo']['cor']], $vendedores),
            'donos_acao_anterior' => array_values(array_map(fn ($d) => ['nome' => $d['nome'] ?: $d['documento']], array_filter($donos, fn ($d) => $d['acao_anterior'] !== []))),
            'prefeitura' => $prefeitura,
            'sem_resposta' => array_values(array_unique($semResposta)),
        ]);
        $semaforo['hex'] = Semaforo::hex($semaforo['cor']);
        $semaforo['rotulo'] = SemaforoImovel::rotulo($semaforo['cor']);

        $imovel = (array) ($opcoes['imovel'] ?? []);
        // O bloco de São Paulo (GeoSampa e valor de referência) NÃO emite IPTU: até 28/11/2026 ele
        // tirava o item do checklist.
        $iptuNegativa = collect($prefeitura)->contains(fn ($p) => $p['chave'] === 'cnd_imovel_municipal' && $p['situacao'] === LeitorResultados::NEGATIVA);
        $modo = (string) ($opcoes['modo'] ?? 'compra');

        $dados = [
            'comCapa' => false,
            'modo' => $modo,
            'pedido' => $pedido,
            'nome' => (string) ($pedido->nome_informado ?? ''),
            'imovel' => $imovel,
            'documento' => (array) ($comp['documento'] ?? []),
            'leituraModel' => $leitura,
            'leituraDados' => $lida,
            'leituraAlertas' => (array) ($leitura?->alertas ?? []),
            'visualizacao' => $leitura ? \App\Http\Controllers\Dashboard\MatriculaLeituraController::ehVisualizacao($leitura) : true,
            'conferencia' => (array) ($comp['conferencia'] ?? []),
            'vendedores' => $vendedores,
            'donos' => $donos,
            'donosSemDocumento' => (array) ($comp['donos_sem_documento'] ?? []),
            'prefeitura' => $prefeitura,
            'iptu_documento' => $iptuDocumento,
            'prefeituraSolicitada' => ! empty($opcoes['prefeitura']) || ! empty($opcoes['iptu']),
            'municipioImovel' => $imovel['municipio'] ?? '',
            'checklist' => self::checklist($modo, $iptuNegativa),
            'iptuNegativa' => $iptuNegativa,
            'semaforo' => $semaforo,
            'semResposta' => array_values(array_unique($semResposta)),
            'preco' => (array) ($comp['preco'] ?? []),
            'estornoLeitura' => (float) data_get($comp, 'estornos_ufs.'.ExecutarRelatorioImovel::MOTIVO_ESTORNO_LEITURA, 0),
            'hashDoc' => PdfReport::hashDocumento('relatorio', $pedido->id, $pedido->documento),
            'emitidoEm' => \App\Support\HoraBr::agora(),
            'marcaDagua' => false,
            'marcaPdf' => \App\Support\Reports\MarcaPdf::de($pedido),
        ];

        $dados['leituraTexto'] = $this->leitura->escrever([
            'tipo' => 'imovel',
            'alvo' => ['nome' => 'o imóvel da matrícula '.($imovel['matricula'] ?? '')],
            'semaforo' => ['cor' => $semaforo['cor'], 'gatilhos' => array_map(fn ($g) => ['texto' => $g['texto']], $semaforo['gatilhos'])],
        ]);

        return $dados;
    }

    /**
     * @param  array<string, list<string>>  $fontes  UF => chaves
     * @return array<string, array<string,mixed>>
     */
    private function linhas(array $fontes, array $resultados): array
    {
        $linhas = [];
        foreach ($fontes as $uf => $chaves) {
            foreach ((array) $chaves as $chave) {
                $linhas[$chave] ??= [
                    'chave' => $chave, 'rotulo' => NomeFonte::de($chave), 'uf' => (string) $uf ?: null,
                    'grupo' => $this->leitor->grupoDe($chave), 'situacao' => $this->leitor->situacao($resultados, $chave),
                    'status_texto' => $this->leitor->statusTexto($resultados, $chave),
                ];
            }
        }

        return $linhas;
    }

    /** Processos achados, marcando os distribuídos ANTES da transmissão (dono anterior, §4.5). */
    private function processos(array $linhas, array $resultados, ?string $dataTransmissao): array
    {
        $transmissao = LeituraMatricula::data($dataTransmissao);
        $saida = [];
        foreach ($linhas as $l) {
            if ($l['grupo'] !== 'processos') {
                continue;
            }
            foreach (array_slice($this->leitor->registros($resultados, $l['chave']), 0, 30) as $r) {
                $r = (array) $r;
                $distribuicao = preg_replace('/\s+às.*$/u', '', (string) ($r['distribuicao'] ?? $r['data_distribuicao'] ?? $r['data_autuacao'] ?? ''));
                $data = LeituraMatricula::data(mb_substr(trim((string) $distribuicao), 0, 10));
                $saida[] = [
                    'tribunal' => $l['rotulo'],
                    'numero' => (string) ($r['processo'] ?? $r['numero'] ?? $r['numero_processo'] ?? ''),
                    'classe' => (string) ($r['classe'] ?? ''),
                    'distribuicao' => (string) $distribuicao,
                    'anterior_transmissao' => $transmissao !== null && $data !== null ? $data->lessThan($transmissao) : null,
                ];
            }
        }

        return $saida;
    }

    /**
     * Situação da certidão de IPTU lida do PRÓPRIO bloco: o leitor genérico dá "não encontrado" como
     * negativa, e aqui isso tiraria o item do checklist sem certidão nenhuma. "Positiva com efeito
     * de negativa" vale como negativa para a escritura.
     */
    private function situacaoIptu(array $resultados): string
    {
        $bloco = $resultados['cnd_imovel_municipal'] ?? null;
        if (! is_array($bloco)) {
            return $this->leitor->situacao($resultados, 'cnd_imovel_municipal');
        }

        return match ((string) ($bloco['status'] ?? '')) {
            'Negativa', 'Positiva com efeito de negativa' => LeitorResultados::NEGATIVA,
            'Positiva' => LeitorResultados::POSITIVA,
            'NAO_ENCONTRADA' => SemaforoImovel::IPTU_NAO_ENCONTRADA,
            default => LeitorResultados::INDETERMINADA,
        };
    }
}
