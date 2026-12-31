<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\MatriculaLeitura;
use App\Models\RelatorioPedido;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Consultas\Cartorio\DocumentoSemRequerente;
use App\Support\Documento;
use App\Support\NomeFonte;
use App\Support\PdfReport;
use App\Support\Reports\AnexosPdf;
use App\Support\Reports\ParecerPdf;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Última etapa do R4: lê os lotes, aplica o `ParecerLocacao`, escreve a leitura e gera o PDF (§6 de
 * docs/produtos/relatorios/r4-inquilino.md). Nenhuma chamada a origem.
 *
 * 🔴 Minimização: do bureau sai só o que o parecer usa — score, negativações (credor, data, valor),
 * renda e classe. Telefone, e-mail, endereço e profissão do pretendente nunca entram no PDF, mesmo
 * o Quod tendo gravado endereços e telefones no resultado da consulta. Vale igual para o fiador.
 *
 * Fiador (05/12/2026): seção própria com o imóvel conferido na matrícula e a pessoa dele lida pela
 * mesma régua; a matrícula entra anexa SEM o requerente. O `semaforo` do pedido segue o do inquilino.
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
        private ConferenciaVendedor $conferencia,
        private ParecerFiador $parecerFiador,
        private MontarRelatorioImovel $imovel,
        private Semaforo $semaforoR1,
    ) {}

    public function gerar(RelatorioPedido $pedido): void
    {
        $inicioMedicao = MedicaoRelatorio::iniciar();
        app(CreditoRelatorio::class)->estornar($pedido);
        [$bytes, $dados, $comAnexo] = $this->pdf($pedido);
        $path = "arquivos/{$pedido->user_id}/relatorio-inquilino-{$pedido->id}.pdf";
        if (! Storage::disk('local')->put($path, $bytes)) {
            throw new \RuntimeException('Não foi possível arquivar o relatório do inquilino.');
        }

        $pedido->update([
            'status' => RelatorioPedido::STATUS_PRONTO,
            'semaforo' => $dados['parecer']['cor'],
            // O inquilino e o fiador, no formato do Posso comprar? (página Pessoas da Ficha, 15/12/2026).
            'achados' => ['parecer' => $dados['parecer'], 'aluguel' => $dados['aluguel'], 'pessoas' => $dados['pessoasCartoes'], 'conta' => self::conta($dados)] + (isset($dados['creditoReunido']) ? ['credito' => $dados['creditoReunido']] : []) + ($dados['fiador'] !== null ? [
                'fiador' => array_intersect_key($dados['fiador']['parecer'], array_flip(['cor', 'rotulo', 'gatilhos']))
                    // Cônjuge, outros donos e processos dos ônus (14/12/2026): só quando o fiador os planejou.
                    + ($dados['fiador']['planejou'] ? [
                        'pessoas' => $dados['fiador']['pessoas_achados'],
                        'processos_onus' => array_map(fn ($p) => array_diff_key($p, ['motivo_texto' => true, 'tribunal_sigla' => true, 'numero_formatado' => true]),
                            $dados['fiador']['processos_onus']),
                    ] : []),
                'garantia' => $dados['garantia'],
            ] : []),
            'leitura_ia' => $dados['leitura']['texto'],
            'arquivo_path' => $path,
            'hash_doc' => $dados['hashDoc'],
            'paginas' => ($comAnexo ? AnexosPdf::contar($bytes) : preg_match_all('#/Type\s*/Page[^s]#', $bytes)) ?: null,
            'concluido_em' => now(),
            'erro' => null,
        ]);
        MedicaoRelatorio::registrar($pedido, $inicioMedicao, $dados['leitura']);
        app(RetencaoRelatorio::class)->registrar($pedido);
        app(CoberturaRelatorio::class)->compensar($pedido);

        Log::info('relatorio: inquilino pronto', ['pedido' => $pedido->id, 'parecer' => $dados['parecer']['cor']]);
    }

    /**
     * Os bytes do PDF, os dados que o montaram e se algum documento foi junto, sem gravar nada no pedido: o `gerar`
     * grava, e o "Gerar com a minha marca" da Ficha (`RelatorioComMarca`, 16/12/2026) monta de novo com a marca.
     *
     * @return array{0: string, 1: array<string, mixed>, 2: bool}
     */
    public function pdf(RelatorioPedido $pedido): array
    {
        $dados = $this->dados($pedido);
        $dados['coberturaEntrega'] = app(CoberturaRelatorio::class)->avaliar($pedido);

        // A matrícula do fiador entra sem os dados do requerente; se a cópia falhar, sai sem o anexo.
        $original = AnexosPdf::caminho($dados['fiador']['documento_path'] ?? null, (int) $pedido->user_id);
        $copia = $original !== null ? app(DocumentoSemRequerente::class)->paraEntrega($original, 'registradores_matricula') : null;
        // Depois dela, tudo o que os órgãos emitiram do inquilino e do fiador (Felipe, 16/12/2026).
        $oficiais = app(ComprovantesOficiais::class)->dosLotes($pedido->todosLotes(), (int) $pedido->user_id);
        $dados['comprovantesOficiais'] = count($oficiais);
        $anexos = [...($copia !== null ? [$copia] : []), ...array_column($oficiais, 'caminho')];
        $paginasAnexas = ($copia !== null ? (int) (AnexosPdf::paginas($copia) ?? 0) : 0) + array_sum(array_column($oficiais, 'paginas'));
        try {
            $bytes = $anexos !== []
                ? AnexosPdf::juntar(ParecerPdf::render('reports.relatorio.inquilino', $dados, $paginasAnexas), $anexos)
                : ParecerPdf::render('reports.relatorio.inquilino', $dados);
        } finally {
            if ($copia !== null && $original !== null) {
                DocumentoSemRequerente::descartar($copia, $original);
            }
        }

        return [$bytes, $dados, $anexos !== []];
    }

    /**
     * A conta do aluguel para a tela do parceiro: o aluguel, a renda estimada e quantas vezes ela cobre, o score e as
     * ações de despejo em que a pessoa é ré. É o que a primeira página do PDF mostra.
     *
     * @return array<string, mixed>
     */
    private static function conta(array $dados): array
    {
        $pessoa = fn (array $parecer, ?array $renda, ?array $credito, ?array $locacao) => [
            'renda' => $renda['valor'] ?? null, 'renda_texto' => $renda['valor_texto'] ?? null,
            'cobre' => $parecer['renda_multiplo'] ?? null,
            'score' => $credito['score'] ?? null, 'score_faixa' => $credito['faixa'] ?? null,
            'despejos' => count((array) ($locacao['reu'] ?? [])),
        ];
        $f = $dados['fiador'] ?? null;

        return ['aluguel' => $dados['aluguel'], 'sugestao' => $dados['parecer']['sugestao'] ?? null,
            'inquilino' => $pessoa($dados['parecer'], $dados['renda'] ?? null, $dados['credito'] ?? null, $dados['locacao'] ?? null),
            'fiador' => $f === null ? null : $pessoa(['renda_multiplo' => data_get($f, 'pessoa.renda_multiplo')], data_get($f, 'pessoa.renda'), data_get($f, 'pessoa.credito'), data_get($f, 'pessoa.locacao'))
                // Quem assina a fiança além do fiador, pelo que a matrícula dele mostra.
                + ['outorga' => $f['outorga'] ?? null, 'conjuge_nome' => $f['conjuge_nome'] ?? null, 'outros_donos' => array_values((array) ($f['outros_donos'] ?? []))]];
    }

    public function dados(RelatorioPedido $pedido): array
    {
        $comp = (array) ($pedido->composicao ?? []);
        $ident = (array) ($pedido->dados_identificacao ?? []);
        $pf = $pedido->tipo_pessoa === 'PF';
        $aluguel = round((float) data_get($comp, 'opcoes.aluguel', 0), 2);
        $resultados = GerarRelatorioJob::dadosDosLotes(array_merge($pedido->todosLotes()), $pedido);
        $nome = (string) ($ident['nome'] ?? $resultados['razao_social'] ?? $pedido->nome_informado ?? '');

        $creditoReunido = isset($comp['preco']['credito_por_alvo'])
            ? app(CreditoRelatorio::class)->reunir($resultados, $pedido->tipo_pessoa, CreditoRelatorio::fontes($pedido->tipo_pessoa)) : null;
        $fatos = $this->fatosPessoa($resultados, [(array) ($comp['principal'] ?? []), (array) ($comp['processos'] ?? [])], (string) $pedido->tipo_pessoa, $nome);
        ['linhas' => $linhas, 'credito' => $credito, 'renda' => $renda, 'locacao' => $locacao, 'processos' => $processos] = $fatos;

        $situacaoCad = (string) ($ident['situacao'] ?? $resultados['situacao_cadastral'] ?? '');
        $quod = (array) ($this->leitor->bloco($resultados, 'cadastro_quod') ?? []);
        if ($situacaoCad === '' && empty($ident['nascimento_confirmado'])) {
            $situacaoCad = (string) ($quod['situacao_origem'] ?? '');
        }
        $irregular = ! empty($ident['falecido']) ? 'óbito registrado na Receita'
            : ($this->leitor->situacaoCadastralIrregular($situacaoCad) ? mb_strtolower($situacaoCad) : null);

        if ($creditoReunido !== null) {
            $fatos['credito_reunido'] = $creditoReunido;
        }
        $parecer = $this->parecer->avaliar($this->fatosParecer($fatos, (string) $pedido->tipo_pessoa, $aluguel, $irregular));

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
            'fiador' => $fiador = $this->fiador($pedido, $comp, $aluguel),
            'garantia' => SugestaoGarantia::texto($parecer['cor'], $fiador['parecer']['cor'] ?? null),
            'credito' => $credito,
            'creditoReunido' => $creditoReunido,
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
            'marcaPdf' => \App\Support\Reports\MarcaPdf::de($pedido),
            'pessoasCartoes' => array_values(array_filter([
                MontarRelatorioImovel::cartao(['documento' => $pedido->documento, 'nome' => $nome, 'tipo_pessoa' => $pedido->tipo_pessoa, 'papel' => 'inquilino',
                    'linhas' => $linhas, 'processos' => $this->imovel->processos($linhas, $resultados, null), 'protestos' => $this->imovel->protestos($linhas, $resultados)], 'informado', null),
                $fiador['cartao'] ?? null,
            ])),
        ];

        $dados['leitura'] = $this->leitura->escrever([
            'tipo' => 'inquilino',
            'alvo' => ['nome' => $nome, 'tipo' => $pf ? 'pessoa física' : 'empresa'],
            'aluguel' => $aluguel,
            'parecer' => ['cor' => $parecer['cor'], 'rotulo' => $parecer['rotulo'], 'gatilhos' => array_map(fn ($g) => ['texto' => $g['texto']], $parecer['gatilhos'])],
            'renda_multiplo' => $parecer['renda_multiplo'],
            'score' => $credito['score'],
        ] + ($fiador !== null ? ['fiador' => ['rotulo' => $fiador['parecer']['rotulo'], 'gatilhos' => array_map(fn ($g) => ['texto' => $g['texto']], $fiador['parecer']['gatilhos'])]] : []), data_get($pedido->composicao, 'leitura_guardada'));

        return $dados;
    }

    /**
     * Fatos de UMA pessoa a partir dos resultados e dos mapas UF → fontes que ela rodou: o inquilino
     * (principal + processos) e o fiador (`composicao.fiador.fontes`) passam pela mesma leitura.
     *
     * @param  list<array<string, list<string>>>  $mapas
     * @return array{linhas: array<string, array<string, mixed>>, credito: array<string, mixed>, renda: ?array<string, mixed>, locacao: array{reu: list<array<string, string>>, sem_polo: list<array<string, string>>}, processos: list<array<string, mixed>>, outrosReu: int}
     */
    public function fatosPessoa(array $resultados, array $mapas, string $tipoPessoa, string $nome): array
    {
        $pf = $tipoPessoa === 'PF';
        $linhas = [];
        foreach ($mapas as $mapa) {
            foreach ($mapa as $uf => $fontes) {
                foreach ((array) $fontes as $chave) {
                    $linhas[$chave] ??= [
                        'chave' => $chave, 'rotulo' => NomeFonte::de($chave), 'uf' => (string) $uf ?: null,
                        'grupo' => $this->leitor->grupoDe($chave), 'situacao' => $this->leitor->situacao($resultados, $chave),
                        'status_texto' => $this->leitor->statusTexto($resultados, $chave),
                        'detalhe' => $this->leitor->detalhe($resultados, $chave),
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

        return ['linhas' => $linhas, 'credito' => $credito, 'renda' => $renda, 'locacao' => $locacao, 'processos' => $processos, 'outrosReu' => $outrosReu];
    }

    /** Entrada do {@see ParecerLocacao} a partir de {@see fatosPessoa()}. */
    private function fatosParecer(array $fatos, string $tipoPessoa, float $aluguel, ?string $irregular): array
    {
        $linhas = $fatos['linhas'];
        $fontesCredito = isset($fatos['credito_reunido']) ? [...self::CREDITO, 'serasa', 'quod_restritivo_acoes'] : self::CREDITO;

        return [
            'tipo_pessoa' => $tipoPessoa,
            'aluguel' => $aluguel,
            'cadastral_irregular' => $irregular,
            'credito' => $fatos['credito'],
            'ccf' => isset($linhas['cheque_sem_fundo']) ? ['situacao' => $linhas['cheque_sem_fundo']['situacao']] : null,
            'restricoes_socios' => isset($linhas['restricoes_socios_pj']) ? ['situacao' => $linhas['restricoes_socios_pj']['situacao']] : null,
            'renda' => $fatos['renda'],
            'locacao' => ['reu' => count($fatos['locacao']['reu']), 'sem_polo' => count($fatos['locacao']['sem_polo'])],
            'outros_reu' => $fatos['outrosReu'],
            'itens' => array_values(array_filter($linhas, fn ($l) => ! in_array($l['chave'], $fontesCredito, true))),
        ] + array_intersect_key($fatos, ['credito_reunido' => true]);
    }

    /**
     * A seção do fiador: imóvel conferido na matrícula e a pessoa dele. `null` sem fiador.
     * 🔴 Sem telefone, e-mail, endereço ou profissão: do resultado sai só o que o parecer usa.
     */
    private function fiador(RelatorioPedido $pedido, array $comp, float $aluguel): ?array
    {
        $entrada = (array) data_get($comp, 'opcoes.fiador', []);
        if ($entrada === []) {
            return null;
        }
        $estado = (string) data_get($comp, 'fiador.estado', ExecutarFiadorLocacao::ESTADO_CONFERENCIA);
        $tipoPessoa = (string) ($entrada['tipo_pessoa'] ?? 'PF');
        $nome = (string) ($entrada['nome'] ?? '');

        $resultados = GerarRelatorioJob::dadosDosLotes($pedido->lotesDa(ExecutarFiadorLocacao::LOTES_PESSOA), $pedido);
        // O nome digitado não prova quem é o dono: a matrícula é conferida pelo nome que a base dá
        // ao CPF/CNPJ do fiador, e a situação cadastral dela entra no parecer da pessoa.
        $quod = (array) ($this->leitor->bloco($resultados, 'cadastro_quod') ?? []);
        $nomeBase = trim((string) ($quod['nome'] ?? ''));
        $situacao = (string) ($quod['situacao_origem'] ?? '');
        $irregular = $this->leitor->situacaoCadastralIrregular($situacao) ? mb_strtolower($situacao) : null;
        $fatos = $this->fatosPessoa($resultados, [(array) data_get($comp, 'fiador.fontes', [])], $tipoPessoa, $nomeBase !== '' ? $nomeBase : $nome);
        $pessoa = $this->parecer->avaliar($this->fatosParecer($fatos, $tipoPessoa, $aluguel, $irregular) + ['papel' => 'fiador']);

        $leitura = ($id = data_get($comp, 'fiador.leitura_id')) ? MatriculaLeitura::find($id) : null;
        $lida = $leitura?->concluida() ? (array) $leitura->leitura : null;
        $conferencia = $lida !== null
            ? $this->conferencia->conferir([['documento' => (string) $entrada['documento'], 'nome' => $nomeBase !== '' ? $nomeBase : $nome]], (array) ($lida['proprietarios_atuais'] ?? []))
            : null;
        $onus = $lida !== null ? (array) ($lida['onus_vigentes'] ?? []) : [];

        // Quem a matrícula mostrou (cônjuge do fiador, outros donos), avaliado pelo semáforo do R1.
        $achados = [];
        foreach ((array) data_get($comp, 'fiador.pessoas', []) as $p) {
            $res = GerarRelatorioJob::dadosDosLotes((array) ($p['lotes'] ?? []));
            $linhasAchado = $this->imovel->linhas((array) ($p['fontes'] ?? []), $res);
            $achados[] = $p + ['linhas' => $linhasAchado, 'processos' => $this->imovel->processos($linhasAchado, $res, null),
                'protestos' => $this->imovel->protestos($linhasAchado, $res),
                'semaforo' => $this->semaforoR1->avaliar(array_values($linhasAchado))];
        }
        $fora = (array) data_get($comp, 'fiador.pessoas_fora', []);
        $processosOnus = MontarRelatorioImovel::processosOnus((array) data_get($comp, 'fiador.processos_onus', []));
        // Outorga só para fiador PF: CNPJ não casa. A qualificação vem do fiador achado entre os donos.
        $docFiador = preg_replace('/\D/', '', (string) $entrada['documento']);
        $donoFiador = collect((array) ($lida['proprietarios_atuais'] ?? []))->first(fn ($d) => is_array($d) && preg_replace('/\D/', '', (string) ($d['documento'] ?? '')) === $docFiador);
        $outorga = $tipoPessoa === 'PF' && is_array($donoFiador) ? [
            'situacao' => PessoasDaMatricula::outorgaConjugal($donoFiador),
            'conjuge_nome' => data_get($donoFiador, 'conjuge.nome'),
            'conjuge_documento' => data_get($donoFiador, 'conjuge.documento'),
        ] : null;

        $parecer = $this->parecerFiador->avaliar([
            'outorga' => $outorga,
            'proprietarios' => (array) ($lida['proprietarios_atuais'] ?? []),
            'achados' => array_map(fn ($a) => ['nome' => $a['nome'] ?: $a['documento'], 'papel' => $a['papel'], 'cor' => $a['semaforo']['cor']], $achados),
            'processos_onus' => (array) data_get($comp, 'fiador.processos_onus', []),
            'estado' => $estado,
            // Na Ficha não há saldo nem pedido para baixar a matrícula tardia: a equipe responde por e-mail.
            'ficha' => \App\Support\Reports\MarcaPdf::de($pedido)->ficha,
            'nome' => $nome,
            'leitura_status' => $leitura?->status ?? LeituraMatricula::STATUS_FALHOU,
            'conferencia' => $conferencia,
            'onus_vigentes' => $onus,
            'alertas_leitura' => $lida !== null ? (array) ($leitura->alertas ?? []) : [],
            'pessoa' => $pessoa,
        ]);
        $linhas = $fatos['linhas'];
        $porGrupo = fn (array $grupos) => array_values(array_filter($linhas, fn ($l) => in_array($l['grupo'], $grupos, true)));

        return [
            'nome' => $nome,
            'documento' => Documento::formatar((string) $entrada['documento']) ?? (string) $entrada['documento'],
            'tipo_pessoa' => $tipoPessoa,
            'imovel' => (array) ($entrada['imovel'] ?? []),
            'estado' => $estado,
            'documento_path' => $estado === ExecutarFiadorLocacao::ESTADO_PRONTO ? data_get($comp, 'fiador.documento.path') : null,
            'leitura_concluida' => $lida !== null,
            'conferencia' => $conferencia,
            'donos' => array_values(array_filter(array_map(fn ($d) => trim((string) ($d['nome'] ?? '')), (array) ($lida['proprietarios_atuais'] ?? [])))),
            // O cônjuge que também é dono assina a fiança: sai da linha "só a parte do fiador responde".
            'outros_donos' => array_values(array_filter(array_map(fn ($d) => trim((string) ($d['nome'] ?? '')), array_filter((array) ($conferencia['nao_informados'] ?? []),
                fn ($d) => ! (($outorga['situacao'] ?? null) === 'exigida' && (
                    (($outorga['conjuge_documento'] ?? null) !== null && ($d['documento'] ?? null) === $outorga['conjuge_documento'])
                    || (filled($outorga['conjuge_nome'] ?? null) && ConferenciaVendedor::normalizarNome((string) ($d['nome'] ?? '')) === ConferenciaVendedor::normalizarNome((string) $outorga['conjuge_nome']))
                )))))),
            'conjuge_nome' => $outorga['conjuge_nome'] ?? null,
            'onus' => array_map(fn ($o) => ['tipo' => LeituraMatricula::TIPOS_ONUS[$o['tipo'] ?? ''] ?? (string) ($o['tipo'] ?? ''), 'ato' => (string) ($o['ato'] ?? '-')], $onus),
            'parecer' => $parecer + ['hex' => Semaforo::hex($parecer['cor'])],
            'outorga' => $outorga['situacao'] ?? null,
            'planejou' => data_get($comp, 'fiador.pessoas_iniciado_em') !== null,
            'achados' => $achados,
            'pessoas_fora' => array_map(fn ($f) => $f + ['motivo_texto' => PessoasDaMatricula::motivoTexto($f['motivo'] ?? null)], $fora),
            'processos_onus' => $processosOnus,
            'pessoas_achados' => MontarRelatorioImovel::pessoasAchados([], $achados, [], $fora, []),
            'cartao' => MontarRelatorioImovel::cartao(['documento' => (string) $entrada['documento'], 'nome' => $nome, 'tipo_pessoa' => $tipoPessoa, 'papel' => 'fiador',
                'linhas' => $fatos['linhas'], 'processos' => $this->imovel->processos($fatos['linhas'], $resultados, null),
                'protestos' => $this->imovel->protestos($fatos['linhas'], $resultados)], 'informado', null),
            'pessoa' => [
                'credito' => $fatos['credito'],
                'renda' => $fatos['renda'],
                'renda_multiplo' => $pessoa['renda_multiplo'],
                'dividas' => $porGrupo(['protesto', 'divida']),
                'certidoes' => $porGrupo(['tj_civel', 'tj_falencia', 'trabalhista']),
                'locacao' => $fatos['locacao'],
                'processos' => $fatos['processos'],
            ],
        ];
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
