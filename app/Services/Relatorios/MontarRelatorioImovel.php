<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\MatriculaLeitura;
use App\Models\RelatorioPedido;
use App\Services\Api\AndamentoApi;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Consultas\FonteRegistry;
use App\Support\Consultas\MapaPropriedade;
use App\Support\NomeFonte;
use App\Support\PdfReport;
use App\Support\Reports\AnexosPdf;
use App\Support\Reports\ParecerPdf;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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
    public const PROCESSOS_POR_FONTE = 30;

    public const CHECKLIST = [
        // CC art. 1.345 e Lei 4.591/64, art. 4º: a dívida segue a unidade. Só existe em condomínio.
        ['Declaração de quitação do condomínio, assinada pelo síndico', 'Se o imóvel fica em condomínio. A dívida passa para quem compra; peça junto a ata que elegeu o síndico.'],
        // CTN art. 130: o IPTU passa a quem compra, salvo prova de quitação na escritura.
        ['Certidão negativa de débitos de IPTU', 'A dívida de IPTU do imóvel passa para quem compra.'],
        // Decreto 93.240/86, art. 1º, IV: validade de 30 dias para a escritura.
        ['Certidão de inteiro teor da matrícula, com até 30 dias na data da escritura', 'É ela que tem fé pública; a visualização deste relatório não tem.'],
        // Provimento CNJ 188/2024: o cartório é obrigado a consultar antes do ato.
        ['Consulta à CNIB (Central Nacional de Indisponibilidade de Bens) em nome de quem vende', 'O cartório de notas faz antes da escritura. Peça o resultado antes de pagar o sinal: aqui só vemos o bloqueio já registrado na matrícula.'],
        ['Habite-se e averbação da construção', 'Se a área construída for diferente da que está na matrícula. A prefeitura dá o habite-se, e o cartório de imóveis averba.'],
        ['Vendedor empresa: contrato social e, se ele exigir, a ata que autoriza a venda', 'Mostram quem pode assinar pela empresa. Sem esse poder, a venda pode ser anulada.'],
        // CC art. 1.647, I: só a separação absoluta dispensa; na separação obrigatória os tribunais divergem (Súmula 377 do STF).
        ['Vendedor casado: assinatura do cônjuge', 'Só a separação total escolhida em pacto antenupcial dispensa com segurança. Em união estável, peça também.'],
    ];

    /** "Pronto para anunciar": o que o dono deve ter em mãos antes de anunciar. */
    public const CHECKLIST_ANUNCIAR = [
        ['Certidão negativa de débitos de IPTU', 'O comprador vai pedir: a dívida de IPTU passa para quem compra.'],
        ['Habite-se e averbação da construção', 'Se a área construída for diferente da que está na matrícula. A prefeitura dá o habite-se, e o cartório de imóveis averba.'],
        ['Documentos do dono: RG, CPF e certidão de casamento ou nascimento', 'O comprador e o cartório vão pedir na escritura.'],
    ];

    /** Meu imóvel está regular? (22/12/2026): o que deixar em mãos para o imóvel ficar em ordem. */
    public const CHECKLIST_REGULAR = [
        ['Certidão negativa de débitos de IPTU', 'Mostra que o imóvel não deve IPTU. A dívida acompanha o imóvel em toda venda.'],
        ['Habite-se e averbação da construção', 'Se a área construída for diferente da que está na matrícula. A prefeitura dá o habite-se, e o cartório de imóveis averba.'],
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
     * Com os documentos de todos os que vendem, sai também o que não se aplica: ata de empresa quando todos são
     * pessoa física, cônjuge quando todos são empresa. Faltou um documento, ficam os dois.
     *
     * @param  list<string>  $documentos
     * @return list<array{0: string, 1: string}>
     */
    public static function checklist(string $modo, bool $iptuNegativa, array $documentos = []): array
    {
        $tamanhos = array_map(fn ($d) => strlen((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $d)), $documentos);
        $todos = fn (int $tamanho) => $tamanhos !== [] && array_unique($tamanhos) === [$tamanho];

        $lista = match ($modo) {
            'anunciar' => self::CHECKLIST_ANUNCIAR,
            'regular' => self::CHECKLIST_REGULAR,
            default => self::CHECKLIST,
        };

        return array_values(array_filter($lista, fn ($item) => ! (
            ($iptuNegativa && str_contains($item[0], 'IPTU'))
            || ($todos(11) && str_starts_with($item[0], 'Vendedor empresa'))
            || ($todos(14) && str_starts_with($item[0], 'Vendedor casado')))));
    }

    /** Só quando a matrícula confirma quem vende: sem isso, o dono pode ser outro, e não dá para saber se é empresa. @return list<string> */
    private static function documentosDeQuemVende(array $conferencia): array
    {
        $vendedores = (array) ($conferencia['vendedores'] ?? []);
        if (array_filter($vendedores, fn ($v) => ($v['resultado'] ?? null) !== ConferenciaVendedor::CONFERE) !== []) {
            return [];
        }

        return array_map(fn ($p) => (string) ($p['documento'] ?? ''), [...$vendedores, ...(array) ($conferencia['nao_informados'] ?? [])]);
    }

    public function gerar(RelatorioPedido $pedido): void
    {
        $inicioMedicao = MedicaoRelatorio::iniciar();
        app(CreditoRelatorio::class)->estornar($pedido);
        [$bytes, $dados] = $this->pdf($pedido);

        $path = "arquivos/{$pedido->user_id}/relatorio-imovel-{$pedido->id}.pdf";
        if (! Storage::disk('local')->put($path, $bytes)) {
            throw new \RuntimeException('Não foi possível arquivar o relatório de compra de imóvel.');
        }

        $pedido->update([
            'status' => RelatorioPedido::STATUS_PRONTO,
            'semaforo' => $dados['semaforo']['cor'],
            'achados' => ['semaforo' => $dados['semaforo'], 'conferencia' => $dados['conferencia'], 'leitura_id' => $dados['leituraModel']?->id,
                'iptu_negativa' => $dados['iptuNegativa'], 'pessoas' => $dados['pessoasAchados'],
                // CIB × matrícula (22/12/2026), para a tela do parceiro.
                'cib' => $dados['cib'], 'conferencia_cib' => $dados['conferenciaCib'],
                // A primeira página do PDF em campos, para a tela do parceiro (16/12/2026).
                'laudo' => \App\Support\Reports\LaudoImovel::tela($dados, in_array(data_get($pedido->composicao, 'opcoes.modo'), ['anunciar', 'regular'], true)),
                'processos_onus' => array_map(fn ($p) => array_diff_key($p, ['motivo_texto' => true, 'tribunal_sigla' => true, 'numero_formatado' => true]), $dados['processosOnus'])]
                + (isset($dados['terra']) ? ['terra' => $dados['terra']] : []),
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

    /**
     * Os bytes do PDF e os dados que o montaram, sem gravar nada no pedido: o `gerar` grava, e o "Gerar com a minha marca"
     * da Ficha (`RelatorioComMarca`, 16/12/2026) monta de novo com a marca da imobiliária.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pdf(RelatorioPedido $pedido): array
    {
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
        // Por fim, tudo o que os órgãos emitiram de cada pessoa consultada (Felipe, 16/12/2026).
        $oficiais = app(ComprovantesOficiais::class)->dosLotes($pedido->todosLotes(), (int) $pedido->user_id);
        $dados['comprovantesOficiais'] = count($oficiais);
        $paginasAnexas = array_sum(array_map(fn ($c) => (int) (AnexosPdf::paginas($c) ?? 0), $anexos)) + array_sum(array_column($oficiais, 'paginas'));
        array_push($anexos, ...array_column($oficiais, 'caminho'));
        try {
            $bytes = AnexosPdf::juntar(ParecerPdf::render('reports.relatorio.imovel', $dados, $paginasAnexas), $anexos);
        } finally {
            if ($copiaMatricula !== null && $caminhoMatricula !== null) {
                \App\Services\Consultas\Cartorio\DocumentoSemRequerente::descartar($copiaMatricula, $caminhoMatricula);
            }
        }

        return [$bytes, $dados];
    }

    /** O payload do PDF. Público para teste. */
    public function dados(RelatorioPedido $pedido): array
    {
        $comp = (array) ($pedido->composicao ?? []);
        $opcoes = (array) ($comp['opcoes'] ?? []);
        $leitura = ! empty($comp['leitura_id']) ? MatriculaLeitura::find($comp['leitura_id']) : null;
        $lida = $leitura?->concluida() ? (array) $leitura->leitura : null;
        $modo = (string) ($opcoes['modo'] ?? 'compra');
        $novosRurais = in_array($modo, ComposicaoImovel::MODOS_COM_PROPRIETARIOS, true);

        $vendedores = [];
        // Co-dono e cônjuge que a leitura achou (Posso comprar?, 14/12/2026): avaliados como vendedor.
        $achadosMatricula = [];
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
            $pessoa = $p + ['linhas' => $linhas, 'processos' => $processos, 'protestos' => $this->protestos($linhas, $resultados)];
            if (($p['papel'] ?? null) === 'vendedor' && isset($comp['preco']['credito_por_alvo'][$p['indice'] ?? -1])) {
                $pessoa['credito_reunido'] = app(CreditoRelatorio::class)->reunir($resultados, $p['tipo_pessoa'], CreditoRelatorio::fontes($p['tipo_pessoa']));
            }
            if ($modo === 'garantia') {
                $pessoa['cpr'] = $this->leitor->bloco($resultados, ComposicaoImovel::CPR);
                $pessoa['ambiental'] = $this->leitor->bloco($resultados, 'ambiental_documento');
            }
            if (in_array($p['papel'] ?? '', ['vendedor', 'co_dono', 'conjuge'], true)) {
                // No arrendamento, a pergunta de processos já registra a consulta sem resposta.
                $linhasDeRisco = $modo === 'arrendar'
                    ? array_filter($linhas, fn ($l) => $l['situacao'] !== LeitorResultados::NAO_RESPONDEU)
                    : $linhas;
                $pessoa['semaforo'] = $this->semaforoR1->avaliar(array_values($linhasDeRisco));
                if (($p['papel'] ?? '') === 'vendedor') {
                    $vendedores[] = $pessoa;
                } else {
                    $achadosMatricula[] = $pessoa;
                }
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

        // CIB do imóvel (22/12/2026): o cadastro da prefeitura comparado com a matrícula lida.
        [$cib, $conferenciaCib] = [null, null];
        $cl = (array) ($comp['cib_lotes'] ?? []);
        if (! empty($cl['lotes'])) {
            $bloco = GerarRelatorioJob::dadosDosLotes((array) $cl['lotes'])[ComposicaoImovel::CIB] ?? null;
            $estado = match (true) {
                ! is_array($bloco) => ConferenciaCib::SEM_RESPOSTA,
                ($bloco['status_consulta'] ?? null) === 'SUCESSO' && filled($bloco['cib'] ?? null) => ConferenciaCib::ACHADO,
                ($bloco['status_consulta'] ?? null) === 'NAO_ENCONTRADO' => ConferenciaCib::NAO_ACHADO,
                default => ConferenciaCib::SEM_RESPOSTA,
            };
            $cib = $estado === ConferenciaCib::ACHADO ? $bloco : null;
            $conferenciaCib = app(ConferenciaCib::class)->conferir($cib, $estado, (array) ($lida['imovel'] ?? []),
                (string) (data_get($opcoes, 'cib.municipio') ?: data_get($opcoes, 'imovel.municipio', '')));
            if ($estado === ConferenciaCib::SEM_RESPOSTA) {
                $semResposta[] = NomeFonte::de(ComposicaoImovel::CIB);
            }
        }

        $imovel = (array) ($opcoes['imovel'] ?? []);
        $terra = in_array($modo, ComposicaoImovel::MODOS_RURAIS, true)
            ? $this->dadosRurais($opcoes, (array) ($comp['terra_lotes'] ?? []), (array) data_get($pedido->achados, 'terra', []))
            : [];

        $semaforo = $this->semaforo->avaliar([
            'modo' => $modo,
            'leitura_status' => $leitura?->status ?? LeituraMatricula::STATUS_FALHOU,
            'recusados' => (int) ($leitura?->recusados ?? 0),
            'onus_vigentes' => (array) ($lida['onus_vigentes'] ?? []),
            'alertas_leitura' => $lida !== null ? (array) ($leitura->alertas ?? []) : [],
            'conferencia' => (array) ($comp['conferencia'] ?? []),
            'vendedores_cor' => $modo === 'garantia' ? [] : array_map(fn ($v) => ['nome' => $v['nome'] ?: $v['documento'], 'cor' => $v['semaforo']['cor'], 'papel' => $v['papel']],
                [...$vendedores, ...$achadosMatricula]),
            'consultados_matricula' => array_column($achadosMatricula, 'documento'),
            'processos_onus' => (array) ($comp['processos_onus'] ?? []),
            'donos_acao_anterior' => array_values(array_map(fn ($d) => ['nome' => $d['nome'] ?: $d['documento']], array_filter($donos, fn ($d) => $d['acao_anterior'] !== []))),
            'prefeitura' => $prefeitura,
            'cib' => (array) ($conferenciaCib['gatilhos'] ?? []),
            'sem_resposta' => $novosRurais ? [] : array_values(array_unique($semResposta)),
        ] + $terra + [
            'vendedores' => [...$vendedores, ...array_filter($achadosMatricula, fn ($p) => $p['papel'] === 'co_dono')],
            'imovel' => $imovel, 'car' => $opcoes['car'] ?? null,
        ]);
        $semaforo['hex'] = Semaforo::hex($semaforo['cor']);
        $semaforo['rotulo'] = SemaforoImovel::rotulo($semaforo['cor'], $modo);
        // O bloco de São Paulo (GeoSampa e valor de referência) NÃO emite IPTU: até 28/11/2026 ele
        // tirava o item do checklist.
        $iptuNegativa = collect($prefeitura)->contains(fn ($p) => $p['chave'] === 'cnd_imovel_municipal' && $p['situacao'] === LeitorResultados::NEGATIVA);
        if ($terra !== []) {
            $terra = array_intersect_key($terra, ['mapa' => true, 'papeis' => true]);
            foreach (['perguntas', 'antes_de_assinar'] as $campo) {
                $terra[$campo] = $semaforo[$campo];
                unset($semaforo[$campo]);
            }
        }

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
            'achadosMatricula' => $achadosMatricula,
            'pessoasFora' => array_map(fn ($f) => $f + ['motivo_texto' => PessoasDaMatricula::motivoTexto($f['motivo'] ?? null)], (array) ($comp['pessoas_fora'] ?? [])),
            'processosOnus' => self::processosOnus((array) ($comp['processos_onus'] ?? [])),
            'pessoasAchados' => self::pessoasAchados($vendedores, $achadosMatricula, $donos, (array) ($comp['pessoas_fora'] ?? []), (array) ($comp['donos_sem_documento'] ?? [])),
            'donos' => $donos,
            'donosSemDocumento' => (array) ($comp['donos_sem_documento'] ?? []),
            'prefeitura' => $prefeitura,
            'iptu_documento' => $iptuDocumento,
            'cib' => $cib,
            'conferenciaCib' => $conferenciaCib,
            'prefeituraSolicitada' => ! empty($opcoes['prefeitura']) || ! empty($opcoes['iptu']),
            'municipioImovel' => $imovel['municipio'] ?? '',
            'checklist' => $terra !== []
                ? array_map(fn ($acao) => [$acao, ''], $terra['antes_de_assinar'])
                : self::checklist($modo, $iptuNegativa, self::documentosDeQuemVende((array) ($comp['conferencia'] ?? []))),
            'iptuNegativa' => $iptuNegativa,
            'semaforo' => $semaforo,
            'semResposta' => array_values(array_unique($semResposta)),
            'preco' => (array) ($comp['preco'] ?? []),
            'estornoLeitura' => (float) data_get($comp, 'estornos_ufs.'.ExecutarRelatorioImovel::MOTIVO_ESTORNO_LEITURA, 0),
            'hashDoc' => PdfReport::hashDocumento('relatorio', $pedido->id, $pedido->documento),
            'emitidoEm' => \App\Support\HoraBr::agora(),
            'marcaDagua' => false,
            'marcaPdf' => \App\Support\Reports\MarcaPdf::de($pedido),
        ] + ($terra === [] ? [] : ['terra' => $terra]);

        $dados['leituraTexto'] = $this->leitura->escrever([
            'tipo' => 'imovel',
            'alvo' => ['nome' => 'o imóvel da matrícula '.($imovel['matricula'] ?? '')],
            'semaforo' => ['cor' => $semaforo['cor'], 'gatilhos' => array_map(fn ($g) => ['texto' => $g['texto']], $semaforo['gatilhos'])],
        ], data_get($pedido->composicao, 'leitura_guardada'));

        return $dados;
    }

    private function dadosRurais(array $opcoes, array $lotes, array $guardado): array
    {
        $resultados = GerarRelatorioJob::dadosDosLotes(array_values($lotes));
        $mapa = (array) ($resultados[ComposicaoImovel::MAPA_TERRA] ?? []);
        $terra = $opcoes['modo'] === 'terra';
        $blocoCcir = $terra ? ($resultados[ComposicaoImovel::CCIR] ?? []) : ($this->leitor->bloco($resultados, ComposicaoImovel::CCIR) ?? []);
        $ccir = (array) ($blocoCcir['dados'] ?? []);
        $cafir = (array) ($resultados[ComposicaoImovel::CAFIR] ?? []);
        $textoCcir = implode('. ', array_unique(array_filter([
            $ccir['situacao_ccir'] ?? null, $ccir['situacao_pagamento'] ?? null,
        ])));
        $textoCafir = match ($cafir['status'] ?? null) {
            'Negativa', 'Positiva', 'Positiva com efeito de negativa' => $cafir['status'],
            default => '',
        };

        $extras = [];
        if (! $terra) {
            $ccirLido = AndamentoApi::ccir($blocoCcir);
            // Os dados do certificado podem vir mascarados. O nome completo já é
            // devolvido pela API de documentos, mas aqui o CPF/CNPJ tem precedência quando válido.
            $ccirLido['titulares'] = $ccirLido['encontrado'] ? array_values(array_filter((array) ($ccir['titulares'] ?? []), 'is_array')) : [];
            $mensagem = $this->leitor->erroDe($resultados, ComposicaoImovel::CCIR)['mensagem'] ?? ($blocoCcir['mensagem'] ?? '');
            $ccirLido['divergente'] = ! $ccirLido['encontrado'] && preg_match('/dados-(?:[a-z]+-)*divergent/', Str::slug((string) $mensagem)) === 1;

            $vinculos = $this->leitor->bloco($resultados, ComposicaoImovel::VINCULOS_RURAIS);
            $registry = app(FonteRegistry::class);
            $extras = [
                'ccir_resultado' => $ccirLido,
                'vinculos' => ($vinculos['status_consulta'] ?? null) === 'SUCESSO'
                    ? array_values(array_filter((array) ($vinculos['vinculos'] ?? []), 'is_array')) : [],
                'vinculos_registrados' => $registry->get(ComposicaoImovel::VINCULOS_RURAIS) !== null,
                'cpr_registrada' => $registry->get(ComposicaoImovel::CPR) !== null,
            ];
        }

        return [
            'mapa_bruto' => $mapa,
            'mapa' => array_key_exists('mapa', $guardado) ? $guardado['mapa']
                : (isset($mapa['imovel']) ? MapaPropriedade::de($mapa) : null),
            'papeis' => [
                'ccir' => ($extras['ccir_resultado']['divergente'] ?? false)
                    ? ['situacao' => 'recusado', 'texto' => 'O Incra recusou o titular por dados divergentes.', 'informado' => true]
                    : self::papelTerra(isset($opcoes['ccir']), $textoCcir),
                ...($terra ? ['cafir' => self::papelTerra(isset($opcoes['nirf']), $textoCafir)] : []),
            ],
        ] + $extras;
    }

    private static function papelTerra(bool $informado, string $texto): array
    {
        if (! $informado) {
            return ['situacao' => 'nao_informado', 'texto' => 'Não informado.', 'informado' => false];
        }

        return trim($texto) !== ''
            ? ['situacao' => 'localizado', 'texto' => $texto, 'informado' => true]
            : ['situacao' => 'sem_resposta', 'texto' => 'A fonte não confirmou a situação.', 'informado' => true];
    }

    /**
     * @param  array<string, list<string>>  $fontes  UF => chaves
     * @return array<string, array<string,mixed>>
     */
    /** Também usado pelo fiador do R4 para quem a matrícula mostrou. */
    public function linhas(array $fontes, array $resultados): array
    {
        $linhas = [];
        foreach ($fontes as $uf => $chaves) {
            foreach ((array) $chaves as $chave) {
                $linhas[$chave] ??= [
                    'chave' => $chave, 'rotulo' => NomeFonte::de($chave), 'uf' => (string) $uf ?: null,
                    'grupo' => $this->leitor->grupoDe($chave), 'situacao' => $this->leitor->situacao($resultados, $chave),
                    'status_texto' => $this->leitor->statusTexto($resultados, $chave),
                    'detalhe' => $this->leitor->detalhe($resultados, $chave),
                ];
            }
        }

        return $linhas;
    }

    /**
     * Títulos protestados da pessoa, para a ficha da pessoa na Ficha: cartório, cidade, UF, data e valor (até 30).
     *
     * @return list<array{cartorio: ?string, cidade: ?string, uf: ?string, data: ?string, valor: ?float}>
     */
    public function protestos(array $linhas, array $resultados): array
    {
        $saida = [];
        foreach ($linhas as $l) {
            if (($l['grupo'] ?? null) !== 'protesto') {
                continue;
            }
            foreach ($this->leitor->registros($resultados, (string) $l['chave']) as $r) {
                $r = (array) $r;
                $saida[] = ['cartorio' => $r['cartorio'] ?? null, 'cidade' => $r['cidade'] ?? null, 'uf' => $r['uf'] ?? null,
                    'data' => $r['data_protesto'] ?? null, 'valor' => isset($r['valor_protestado']) ? (float) $r['valor_protestado'] : null];
            }
        }

        return array_slice($saida, 0, 30);
    }

    /** Processos achados, marcando os distribuídos ANTES da transmissão (dono anterior, §4.5). */
    public function processos(array $linhas, array $resultados, ?string $dataTransmissao): array
    {
        $transmissao = LeituraMatricula::data($dataTransmissao);
        $saida = [];
        foreach ($linhas as $l) {
            if ($l['grupo'] !== 'processos') {
                continue;
            }
            foreach (array_slice($this->leitor->registros($resultados, $l['chave']), 0, self::PROCESSOS_POR_FONTE) as $r) {
                $r = (array) $r;
                $distribuicao = preg_replace('/\s+às.*$/u', '', (string) ($r['distribuicao'] ?? $r['data_distribuicao'] ?? $r['data_autuacao'] ?? ''));
                $data = LeituraMatricula::data(mb_substr(trim((string) $distribuicao), 0, 10));
                $saida[] = [
                    'tribunal' => $l['rotulo'],
                    'numero' => (string) ($r['processo'] ?? $r['numero'] ?? $r['numero_processo'] ?? ''),
                    'classe' => (string) ($r['classe'] ?? ''),
                    'distribuicao' => (string) $distribuicao,
                    // Como a origem escreveu; quem mostra formata (LaudoImovel::processo).
                    'valor' => $r['valor_acao'] ?? $r['valor_causa'] ?? $r['valor'] ?? null,
                    'uf' => $l['uf'] ?? null,
                    // Foro e vara, e o lado da pessoa; mesma regra de MontarRelatorio::processo.
                    'local' => (($local = trim(implode(' · ', array_filter([(string) ($r['foro'] ?? ''), (string) ($r['vara'] ?? $r['orgao_julgador'] ?? '')])))) !== '') ? $local : null,
                    'polo' => (($polo = trim((string) ($r['parte_consultada'] ?? $r['polo'] ?? ''))) !== '') ? $polo : null,
                    'anterior_transmissao' => $transmissao !== null && $data !== null ? $data->lessThan($transmissao) : null,
                ];
            }
        }

        return $saida;
    }

    /**
     * Processos dos ônus para o PDF: sem a marca interna `pendente`, com sigla do tribunal, número com
     * máscara e o motivo em palavras.
     *
     * @param  list<array<string,mixed>>  $processos
     * @return list<array<string,mixed>>
     */
    public static function processosOnus(array $processos): array
    {
        return array_values(array_map(function (array $p) {
            unset($p['pendente']);
            $tribunal = (string) ($p['tribunal'] ?? '');

            return $p + [
                'tribunal_sigla' => $tribunal !== '' ? \App\Support\Monitoramento\TribunalCnj::sigla($tribunal) : null,
                'numero_formatado' => \App\Models\Processo::formatarNumero((string) ($p['numero'] ?? '')) ?? (string) ($p['numero'] ?? ''),
                'motivo_texto' => ($p['motivo'] ?? null) === null ? null
                    : PessoasDaMatricula::motivoTexto($p['motivo'] === 'acima_do_limite' ? 'processo_acima_do_limite' : $p['motivo']),
            ];
        }, $processos));
    }

    /**
     * Uma pessoa consultada no contrato de `achados.pessoas`: `$p` traz documento, nome, tipo_pessoa, papel e o que a
     * montagem leu (`linhas`, `processos` de {@see processos()}, `protestos` de {@see protestos()}). Também o R4.
     *
     * @return array<string, mixed>
     */
    public static function cartao(array $p, string $origem, ?string $vinculo): array
    {
        return [
            'documento' => $p['documento'] ?? null,
            'nome' => (string) ($p['nome'] ?? ''),
            'tipo_pessoa' => $p['tipo_pessoa'] ?? null,
            'papel' => (string) $p['papel'],
            'origem' => $origem,
            'vinculo' => $vinculo,
            'consultada' => true,
            'motivo' => null,
            'fontes' => array_values(array_map(fn ($l) => ['chave' => $l['chave'], 'rotulo' => $l['rotulo'], 'grupo' => $l['grupo'],
                'situacao' => $l['situacao'], 'status_texto' => $l['status_texto'], 'detalhe' => $l['detalhe'] ?? null], (array) ($p['linhas'] ?? []))),
            'processos' => array_values(array_map(fn ($x) => ['tribunal' => $x['tribunal'], 'numero' => $x['numero'], 'classe' => $x['classe'],
                'distribuicao' => $x['distribuicao'], 'valor' => \App\Support\Reports\LaudoImovel::valor($x['valor'] ?? null), 'uf' => $x['uf'] ?? null,
                'local' => $x['local'] ?? null, 'polo' => $x['polo'] ?? null], (array) ($p['processos'] ?? []))),
            'protestos' => array_values((array) ($p['protestos'] ?? [])),
        ] + (isset($p['credito_reunido']) ? ['credito' => $p['credito_reunido']] : []);
    }

    /**
     * Quem o relatório olhou e quem ficou de fora, no contrato de `achados.pessoas` (tela da Ficha e API).
     * Só o que o cliente lê: nada de lote, caminho de arquivo ou dado bruto da origem.
     *
     * @return list<array{documento: ?string, nome: string, tipo_pessoa: ?string, papel: string, origem: string, vinculo: ?string, consultada: bool, motivo: ?string, fontes: list<array<string,mixed>>, processos: list<array<string,mixed>>}>
     */
    public static function pessoasAchados(array $vendedores, array $achados, array $donos, array $fora, array $donosSemDocumento): array
    {
        $consultada = fn (array $p, string $origem, ?string $vinculo) => self::cartao($p, $origem, $vinculo);
        $deFora = fn (array $p, string $papel, ?string $vinculo, ?string $motivo) => [
            'documento' => $p['documento'] ?? null,
            'nome' => (string) ($p['nome'] ?? ''),
            'tipo_pessoa' => isset($p['documento']) ? (strlen((string) $p['documento']) === 11 ? 'PF' : 'PJ') : null,
            'papel' => $papel,
            'origem' => 'matricula',
            'vinculo' => $vinculo,
            'consultada' => false,
            'motivo' => $motivo,
            'fontes' => [],
            'processos' => [],
            'protestos' => [],
        ];

        return [
            ...array_map(fn ($p) => $consultada($p, 'informado', null), $vendedores),
            ...array_map(fn ($p) => $consultada($p, 'matricula', $p['vinculo'] ?? null), $achados),
            ...array_map(fn ($p) => $consultada($p, 'matricula', filled($p['data_transmissao'] ?? null) ? 'transmitiu em '.$p['data_transmissao'] : null), $donos),
            ...array_map(fn ($p) => $deFora($p, (string) ($p['papel'] ?? 'co_dono'), $p['vinculo'] ?? null, $p['motivo'] ?? null), $fora),
            ...array_map(fn ($p) => $deFora($p + ['documento' => null], 'dono_anterior', filled($p['data'] ?? null) ? 'transmitiu em '.$p['data'] : null, 'sem_documento'), $donosSemDocumento),
        ];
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
