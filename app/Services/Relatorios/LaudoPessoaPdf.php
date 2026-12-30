<?php

namespace App\Services\Relatorios;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Services\Api\BuscaNacional\ResultadoBuscaNacional;
use App\Services\Api\DocumentosPessoaApi;
use App\Support\Documento;
use App\Support\HoraBr;
use App\Support\PdfReport;
use App\Support\Reports\AnexosPdf;
use App\Support\Reports\LaudoPessoa;
use App\Support\Reports\MarcaPdf;
use App\Support\Reports\ParecerPdf;

/**
 * O PDF da consulta avulsa de pessoa vendida pela Ficha do Imóvel: o laudo na frente ({@see LaudoPessoa}) e, atrás, o
 * documento original do órgão, inteiro e sem marca. Substituiu o PDF genérico do lote em 15/12/2026.
 */
class LaudoPessoaPdf
{
    /** Registra o que foi consultado, sem usar a hora da reemissão como data da pesquisa. */
    private function comprovantesSancoes(array $linhas, array $dados, array $anexos): array
    {
        $sites = [
            'ceis' => ['CEIS', 'https://portaldatransparencia.gov.br/sancoes/consulta'],
            'cnep' => ['CNEP', 'https://portaldatransparencia.gov.br/sancoes/consulta'],
            'improbidade' => ['CNJ · Improbidade', 'https://www.cnj.jus.br/improbidade_adm/consultar_requerido.php'],
            'sit_trabalho_escravo' => ['MTE · Trabalho escravo', config('listas_publicas.sites.mte_escravo')],
            'ofac_sancoes' => ['OFAC · Lista SDN', config('listas_publicas.sites.ofac')],
            'onu_sancoes' => ['ONU · Lista consolidada', config('listas_publicas.sites.onu')],
        ];
        $registros = [];
        foreach ($linhas as $linha) {
            $chave = $linha['chave'];
            [$nome, $url] = $sites[$chave] ?? [$linha['rotulo'], null];
            $meta = $this->leitor->metaDe($dados, $chave);
            $registros[] = [
                'nome' => $nome, 'url' => $url,
                'hora' => HoraBr::de($meta['fim'] ?? $meta['em'] ?? null, 'd/m/Y H:i:s'),
                'resultado' => match ($linha['situacao']) {
                    LeitorResultados::POSITIVA => 'A conferir',
                    LeitorResultados::NEGATIVA => 'Nada consta',
                    LeitorResultados::NAO_CONSULTADA => 'Não consultada',
                    default => 'Sem conclusão',
                },
                'anexo' => in_array($chave, array_column($anexos, 'chave'), true),
            ];
        }

        return $registros;
    }

    public function __construct(
        private LeitorResultados $leitor,
        private MontarRelatorioImovel $montar,
        private ResultadoBuscaNacional $nacional,
        private ComprovantesOficiais $comprovantes,
    ) {}

    /**
     * Os bytes do PDF, ou null quando era para ir um original e ele não pôde ser juntado: aí quem chama entrega o original
     * sozinho, porque a certidão é o que o cliente comprou.
     *
     * @param  array<string, mixed>  $dados  `resultado_dados` do alvo
     * @param  list<string>  $chaves
     * @param  array{endereco?: array<string, mixed>, candidatos?: array<string, mixed>, empresas?: array<string, mixed>, credito?: array<string, mixed>}  $localizacao  o resultado em campos das consultas de localizar pessoa
     */
    public function gerar(ConsultaLote $lote, string $doc, array $dados, array $chaves, MarcaPdf $marca, array $localizacao = []): ?string
    {
        $r = ConsultaResultado::with(['cliente', 'participante'])->where('consulta_lote_id', $lote->id)->first();
        $alvo = $r?->cliente ?? $r?->participante;
        $documento = (string) ($alvo->documento ?? '');
        $nome = trim((string) ($alvo->nome ?? '')) ?: trim((string) ($alvo->razao_social ?? ''));
        $empresa = strlen($documento) === 14;
        if (isset($localizacao['candidatos'])) {
            // CPF pelo nome: o alvo do lote é a própria casa; o laudo é do nome procurado.
            [$nome, $documento, $empresa] = [(string) data_get($lote->resultado_resumo, 'documento_parceiro.nome_busca', ''), '', false];
        }
        // Tudo o que os órgãos emitiram, sempre (Felipe, 16/12/2026). Na busca nacional entram também as certidões sem processo.
        // 🔴 Menos nas de localizar pessoa: o comprovante daquela base traz parentes, filiação e PIS, que a Ficha não entrega.
        // O bloco bruto de participação traz também os demais sócios. Só o recorte da API pode sair.
        $localiza = DocumentosPessoaApi::emCampos($doc);
        if ($localiza && $localizacao === []) {
            throw new \LogicException('Consulta de localizar pessoa sem o resultado em campos.');
        }
        $anexos = $localiza ? [] : $this->comprovantes->dosDados($dados, $chaves, (int) $lote->user_id);
        if ($anexos !== [] && ! AnexosPdf::disponivel()) {
            return null;
        }
        $linhas = $localiza ? [] : array_values($this->montar->linhas(['' => $chaves], $dados));

        $blocos = fn () => array_combine($chaves, array_map(fn ($c) => (array) $this->leitor->bloco($dados, $c), $chaves));
        $laudo = match (true) {
            isset($localizacao['empresas']) => LaudoPessoa::empresas($localizacao['empresas']),
            $doc === DocumentosPessoaApi::CREDITO_COMPLETO => [
                'creditoReunido' => $localizacao['credito'], 'onde' => 'Bases privadas de crédito e protestos',
            ],
            isset($localizacao['credito']) => LaudoPessoa::credito($localizacao['credito'], $empresa),
            isset($localizacao['candidatos']) => LaudoPessoa::candidatos($localizacao['candidatos']),
            isset($localizacao['endereco']) => LaudoPessoa::endereco($localizacao['endereco'], $empresa),
            default => null,
        } ?? match ($doc) {
            'dividas', 'sancoes' => LaudoPessoa::registros($doc, $linhas, $blocos()),
            'processos' => LaudoPessoa::processos($this->processos($lote, $dados, $chaves, $documento, $nome), $empresa, count($anexos)),
            'protestos' => LaudoPessoa::protestos($linhas[0], (array) $this->leitor->bloco($dados, $chaves[0]),
                $this->montar->protestos($linhas, $dados), $empresa),
            default => LaudoPessoa::certidoes($doc, $linhas, $blocos(), $empresa, count($anexos)),
        };

        if ($doc === 'sancoes') {
            $laudo['comprovantesSancoes'] = $this->comprovantesSancoes($linhas, $dados, $anexos);
        }

        $paginas = array_sum(array_column($anexos, 'paginas'));
        $principal = ParecerPdf::render('reports.relatorio.pessoa', $laudo + [
            'comCapa' => false, 'laudo' => true, 'corResumo' => '#10422E', 'marcaDagua' => false, 'direitaSoMarca' => true,
            'consulta' => $doc === DocumentosPessoaApi::CREDITO_COMPLETO ? 'Crédito Completo' : (LaudoPessoa::CONSULTAS[$doc] ?? 'Consulta da pessoa'),
            // Sem nome no cadastro, o título é o documento.
            'nomePessoa' => $nome, 'rotuloDocumento' => $empresa ? 'CNPJ' : 'CPF', 'documento' => Documento::formatar($documento) ?? $documento,
            'emitidoEm' => HoraBr::agora(), 'hashDoc' => PdfReport::hashDocumento('lote', $lote->id, optional($lote->updated_at)->timestamp),
            'marcaPdf' => $marca,
        ], (int) $paginas);
        if ($anexos === []) {
            return $principal;
        }
        $pdf = AnexosPdf::juntar($principal, array_column($anexos, 'caminho'));

        // Laudo que promete o original e não o traz inteiro não sai. Na busca nacional o laudo vale por si.
        return $doc !== 'processos' && AnexosPdf::contar($pdf) < AnexosPdf::contar($principal) + $paginas ? null : $pdf;
    }

    /**
     * A busca consolidada (sem processo repetido entre tribunais) com o lado da pessoa e o valor da ação em cada processo.
     *
     * @param  list<string>  $chaves
     * @return array<string, mixed>
     */
    private function processos(ConsultaLote $lote, array $dados, array $chaves, string $documento, string $nome): array
    {
        // A consolidação lê o plano da busca no próprio lote; o da Ficha guarda as fontes em `documento_parceiro`.
        $busca = clone $lote;
        $busca->resultado_resumo = array_replace((array) $lote->resultado_resumo, ['busca_nacional' => ['fontes' => $chaves, 'precos' => [], 'documento' => $documento]]);
        $r = $this->nacional->montar($busca);

        $brutos = [];
        foreach ($chaves as $chave) {
            $bloco = $dados[$chave] ?? [];
            if (isset($bloco['origem_por_grau'])) {
                $r['origens_por_grau'][$bloco['origem_por_grau']] = (bool) ($bloco['relacao_parcial'] ?? false);
            }
            $recurso = preg_match('/segundo_grau|_g2$|_(stj|tst|tse|stf)$/', $chave) === 1;
            foreach ($this->leitor->registros($dados, $chave) as $reg) {
                $reg = (array) $reg;
                $numero = preg_replace('/\D/', '', (string) ($reg['processo'] ?? $reg['numero'] ?? $reg['numero_processo'] ?? ''));
                if ($numero !== '') {
                    $brutos[$numero][] = [$reg, $recurso];
                }
            }
        }
        $r['processos'] = array_map(function (array $p) use ($brutos, $nome) {
            $papeis = [];
            $valor = null;
            foreach ($brutos[preg_replace('/\D/', '', (string) $p['numero'])] ?? [] as [$reg, $recurso]) {
                $papeis[] = LaudoPessoa::papel($reg, $nome, $recurso);
                $valor ??= $reg['valor_acao'] ?? $reg['valor_causa'] ?? null;
            }
            // Dois tribunais que dizem lados diferentes não dizem nenhum.
            $papeis = array_values(array_unique(array_filter($papeis)));

            return $p + ['papel' => count($papeis) === 1 ? $papeis[0] : null, 'valor' => is_scalar($valor) ? $valor : null];
        }, (array) $r['processos']);

        return $r;
    }
}
