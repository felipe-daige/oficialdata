<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Support\Documento;
use App\Support\NomeFonte;
use App\Support\PdfReport;
use App\Support\Reports\ParecerPdf;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Última etapa do R4: lê os lotes, aplica o `ParecerLocacao`, escreve a leitura e gera o PDF (§6 de
 * docs/produtos/relatorios/r4-inquilino.md). Nenhuma chamada a origem.
 *
 * 🔴 Minimização: do bureau sai só o que o parecer usa — score, negativações (credor, data, valor),
 * renda e classe. Telefone, e-mail, endereço e profissão do pretendente nunca entram no PDF, mesmo
 * o Quod tendo gravado endereços e telefones no resultado da consulta.
 */
class MontarRelatorioInquilino
{
    /** Fontes que respondem pelo bloco de crédito — saem da lista genérica e têm seção própria. */
    private const CREDITO = ['credito_score_pf', 'credito_score_pj', 'cheque_sem_fundo', 'renda_presumida', 'restricoes_socios_pj'];

    public function __construct(
        private LeitorResultados $leitor,
        private ParecerLocacao $parecer,
        private DetectorLocacao $detector,
        private LeituraRelatorio $leitura,
    ) {}

    public function gerar(RelatorioPedido $pedido): void
    {
        $inicioMedicao = MedicaoRelatorio::iniciar();
        $dados = $this->dados($pedido);
        $dados['coberturaEntrega'] = app(CoberturaRelatorio::class)->avaliar($pedido);
        $bytes = ParecerPdf::render('reports.relatorio.inquilino', $dados);
        $path = "arquivos/{$pedido->user_id}/relatorio-inquilino-{$pedido->id}.pdf";
        if (! Storage::disk('local')->put($path, $bytes)) {
            throw new \RuntimeException('Não foi possível arquivar o relatório do inquilino.');
        }

        $pedido->update([
            'status' => RelatorioPedido::STATUS_PRONTO,
            'semaforo' => $dados['parecer']['cor'],
            'achados' => ['parecer' => $dados['parecer'], 'aluguel' => $dados['aluguel']],
            'leitura_ia' => $dados['leitura']['texto'],
            'arquivo_path' => $path,
            'hash_doc' => $dados['hashDoc'],
            'paginas' => preg_match_all('#/Type\s*/Page[^s]#', $bytes) ?: null,
            'concluido_em' => now(),
            'erro' => null,
        ]);
        MedicaoRelatorio::registrar($pedido, $inicioMedicao, $dados['leitura']);
        app(RetencaoRelatorio::class)->registrar($pedido);
        app(CoberturaRelatorio::class)->compensar($pedido);

        Log::info('relatorio: inquilino pronto', ['pedido' => $pedido->id, 'parecer' => $dados['parecer']['cor']]);
    }

    public function dados(RelatorioPedido $pedido): array
    {
        $comp = (array) ($pedido->composicao ?? []);
        $ident = (array) ($pedido->dados_identificacao ?? []);
        $pf = $pedido->tipo_pessoa === 'PF';
        $aluguel = round((float) data_get($comp, 'opcoes.aluguel', 0), 2);
        $resultados = GerarRelatorioJob::dadosDosLotes(array_merge($pedido->todosLotes()), $pedido);
        $nome = (string) ($ident['nome'] ?? $resultados['razao_social'] ?? $pedido->nome_informado ?? '');

        $linhas = [];
        foreach (['principal', 'processos'] as $etapa) {
            foreach ((array) ($comp[$etapa] ?? []) as $uf => $fontes) {
                foreach ((array) $fontes as $chave) {
                    $linhas[$chave] ??= [
                        'chave' => $chave, 'rotulo' => NomeFonte::de($chave), 'uf' => (string) $uf ?: null,
                        'grupo' => $this->leitor->grupoDe($chave), 'situacao' => $this->leitor->situacao($resultados, $chave),
                        'status_texto' => $this->leitor->statusTexto($resultados, $chave),
                        'bloco' => $this->leitor->bloco($resultados, $chave) ?? [],
                    ];
                }
            }
        }
        // Protesto com datas respondeu: substitui o resumo (mesmos títulos).
        if (isset($linhas['protestos'], $linhas['protestos_resumo']) && $linhas['protestos']['situacao'] !== LeitorResultados::NAO_RESPONDEU) {
            unset($linhas['protestos_resumo']);
        }

        $chaveScore = $pf ? 'credito_score_pf' : 'credito_score_pj';
        $score = $linhas[$chaveScore] ?? null;
        $blocoScore = (array) ($score['bloco'] ?? []);
        $credito = [
            'situacao' => $score['situacao'] ?? LeitorResultados::NAO_CONSULTADA,
            'em' => $this->leitor->metaDe($resultados, $chaveScore)['em'] ?? null,
            'score' => isset($blocoScore['score']) ? (int) $blocoScore['score'] : null,
            'faixa' => $blocoScore['score_faixa'] ?? null,
            'negativacoes' => (int) ($blocoScore['total_registros'] ?? 0),
            'valor_negativado' => self::reais($blocoScore['valor_total'] ?? null),
            'registros' => array_map(fn ($r) => array_intersect_key((array) $r, array_flip(['informante', 'data_debito', 'data_disponibilizacao', 'praca', 'uf', 'valor'])),
                (array) ($blocoScore['registros'] ?? [])),
            'mensagem' => $blocoScore['mensagem'] ?? null,
        ];

        $renda = null;
        if ($pf) {
            $b = (array) ($linhas['renda_presumida']['bloco'] ?? []);
            $renda = [
                'situacao' => $linhas['renda_presumida']['situacao'] ?? LeitorResultados::NAO_CONSULTADA,
                'valor' => self::reais($b['renda_presumida'] ?? null),
                'valor_texto' => $b['renda_presumida'] ?? null,
                'familiar_texto' => $b['renda_familiar'] ?? null,
                'classe' => $b['classe_economica'] ?? null,
            ];
        }

        $processos = [];
        $locacao = ['reu' => [], 'sem_polo' => []];
        $outrosReu = 0;
        foreach ($linhas as $linha) {
            if ($linha['grupo'] !== 'processos') {
                continue;
            }
            $registros = $this->leitor->registros($resultados, $linha['chave']);
            $resumo = $this->detector->resumir($registros, $nome);
            foreach ($resumo['locacao_reu'] as $r) {
                $locacao['reu'][] = $this->processo($r, $linha);
            }
            foreach ($resumo['locacao_sem_polo'] as $r) {
                $locacao['sem_polo'][] = $this->processo($r, $linha);
            }
            $outrosReu += $resumo['outros_reu'];
            $processos[] = ['rotulo' => $linha['rotulo'], 'uf' => $linha['uf'], 'situacao' => $linha['situacao'], 'total' => count($registros),
                'mostrados' => array_map(fn ($r) => $this->processo((array) $r, $linha), array_slice($registros, 0, 30))];
        }

        $situacaoCad = (string) ($ident['situacao'] ?? $resultados['situacao_cadastral'] ?? '');
        $quod = (array) ($this->leitor->bloco($resultados, 'cadastro_quod') ?? []);
        if ($situacaoCad === '' && empty($ident['nascimento_confirmado'])) {
            $situacaoCad = (string) ($quod['situacao_origem'] ?? '');
        }
        $irregular = ! empty($ident['falecido']) ? 'óbito registrado na Receita'
            : ($this->leitor->situacaoCadastralIrregular($situacaoCad) ? mb_strtolower($situacaoCad) : null);

        $parecer = $this->parecer->avaliar([
            'tipo_pessoa' => $pedido->tipo_pessoa,
            'aluguel' => $aluguel,
            'cadastral_irregular' => $irregular,
            'credito' => $credito,
            'ccf' => isset($linhas['cheque_sem_fundo']) ? ['situacao' => $linhas['cheque_sem_fundo']['situacao']] : null,
            'restricoes_socios' => isset($linhas['restricoes_socios_pj']) ? ['situacao' => $linhas['restricoes_socios_pj']['situacao']] : null,
            'renda' => $renda,
            'locacao' => ['reu' => count($locacao['reu']), 'sem_polo' => count($locacao['sem_polo'])],
            'outros_reu' => $outrosReu,
            'itens' => array_values(array_filter($linhas, fn ($l) => ! in_array($l['chave'], self::CREDITO, true))),
        ]);

        $naoConsultadas = [];
        foreach ((array) ($comp['indisponiveis'] ?? []) as $chave) {
            $naoConsultadas[] = ['rotulo' => NomeFonte::de($chave), 'motivo' => 'Fonte fora do ar na origem no momento do pedido.'];
        }
        foreach ($linhas as $l) {
            if ($l['situacao'] === LeitorResultados::NAO_CONSULTADA) {
                $naoConsultadas[] = ['rotulo' => $l['rotulo'], 'motivo' => 'Não se aplica a este documento.'];
            }
        }
        $porGrupo = fn (array $grupos) => array_values(array_filter($linhas, fn ($l) => in_array($l['grupo'], $grupos, true)));

        $dados = [
            'comCapa' => false,
            'pedido' => $pedido,
            'nome' => $nome,
            'documento' => Documento::formatar($pedido->documento) ?? $pedido->documento,
            'aluguel' => $aluguel,
            'ufs' => (array) $pedido->ufs,
            'parecer' => $parecer + ['hex' => Semaforo::hex($parecer['cor'])],
            'credito' => $credito,
            'renda' => $renda,
            'ccf' => $linhas['cheque_sem_fundo'] ?? null,
            'restricoesSocios' => $linhas['restricoes_socios_pj'] ?? null,
            'dividas' => $porGrupo(['protesto', 'divida']),
            'certidoes' => $porGrupo(['tj_civel', 'tj_falencia', 'trabalhista']),
            'locacao' => $locacao,
            'processos' => $processos,
            'identificacao' => $pf ? $this->identificacaoPf($resultados, $ident, $quod) : $this->identificacaoPj($resultados, $quod),
            'socios' => $pf ? [] : ($resultados['qsa'] ?? null),
            'naoResponderam' => array_values(array_filter($linhas, fn ($l) => $l['situacao'] === LeitorResultados::NAO_RESPONDEU)),
            'naoConsultadas' => $naoConsultadas,
            'ufsSemCobertura' => (array) ($comp['ufs_sem_cobertura'] ?? []),
            // MS, CE, SC...: sem certidão cível de uma etapa; a pesquisa processual É a evidência.
            'ufsSemCertidaoCivel' => array_values(array_diff((array) $pedido->ufs, array_column($porGrupo(['tj_civel']), 'uf'))),
            'hashDoc' => PdfReport::hashDocumento('relatorio', $pedido->id, $pedido->documento),
            'emitidoEm' => \App\Support\HoraBr::agora(),
            'marcaDagua' => false,
        ];

        $dados['leitura'] = $this->leitura->escrever([
            'tipo' => 'inquilino',
            'alvo' => ['nome' => $nome, 'tipo' => $pf ? 'pessoa física' : 'empresa'],
            'aluguel' => $aluguel,
            'parecer' => ['cor' => $parecer['cor'], 'rotulo' => $parecer['rotulo'], 'gatilhos' => array_map(fn ($g) => ['texto' => $g['texto']], $parecer['gatilhos'])],
            'renda_multiplo' => $parecer['renda_multiplo'],
            'score' => $credito['score'],
        ]);

        return $dados;
    }

    /** "R$ 55.722,47" / "55722,47" → 55722.47; vazio → null. */
    public static function reais(mixed $valor): ?float
    {
        if (is_int($valor) || is_float($valor)) {
            return (float) $valor;
        }
        $texto = preg_replace('/[^\d,]/', '', (string) ($valor ?? ''));
        if ($texto === '' || $texto === null) {
            return null;
        }

        return (float) str_replace(',', '.', $texto);
    }

    private function processo(array $r, array $linha): array
    {
        return [
            'tribunal' => $linha['rotulo'],
            'numero' => (string) ($r['processo'] ?? $r['numero'] ?? $r['numero_processo'] ?? ''),
            'classe' => (string) ($r['classe'] ?? ''),
            'assunto' => (string) ($r['assunto'] ?? ''),
            'distribuicao' => preg_replace('/\s+às.*$/u', '', (string) ($r['distribuicao'] ?? $r['data_distribuicao'] ?? $r['data_autuacao'] ?? '')),
            'valor' => (string) ($r['valor_acao'] ?? $r['valor_causa'] ?? $r['valor'] ?? ''),
            'polo' => $this->detector->classificar($r, '')['polo'],
        ];
    }

    private function identificacaoPf(array $d, array $ident, array $quod): array
    {
        $cadastro = (array) ($this->leitor->bloco($d, 'cadastro_pf') ?? []);

        return array_filter([
            'Nome (Receita Federal)' => $cadastro['nome'] ?? null,
            'Situação do CPF' => $cadastro['situacao_cadastral'] ?? $cadastro['status'] ?? null,
            'Nascimento' => $cadastro['data_nascimento'] ?? $quod['data_nascimento'] ?? null,
            'Óbito' => ! empty($cadastro['falecido']) ? 'Registrado' : null,
            'Nome (bureau de crédito)' => $cadastro === [] ? ($quod['nome'] ?? $ident['nome'] ?? null) : null,
            'Situação no bureau' => $cadastro === [] ? ($quod['situacao_origem'] ?? null) : null,
            'Confirmação' => ($ident['nascimento_confirmado'] ?? false)
                ? 'Data de nascimento conferida pela Receita Federal'
                : 'A Receita Federal não confirmou a identificação; nome e data vêm do bureau de crédito',
        ], fn ($v) => filled($v));
    }

    private function identificacaoPj(array $d, array $quod): array
    {
        $capital = $d['capital_social'] ?? null;

        return array_filter([
            'Razão social' => $d['razao_social'] ?? $quod['nome'] ?? null,
            'Nome fantasia' => $d['nome_fantasia'] ?? $quod['nome_fantasia'] ?? null,
            'Situação cadastral' => $d['situacao_cadastral'] ?? $quod['situacao_origem'] ?? null,
            'Abertura' => $d['data_inicio_atividade'] ?? $quod['data_abertura'] ?? null,
            'Capital social' => is_numeric($capital) ? 'R$ '.number_format((float) $capital, 2, ',', '.') : $capital,
        ], fn ($v) => filled($v));
    }
}
