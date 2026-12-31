<?php

namespace App\Support\Pdf;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Services\Api\BuscaNacional\PainelBuscaNacional;
use App\Services\Api\BuscaNacional\ResultadoBuscaNacional;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Cartorio\DocumentoSemRequerente;
use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\FonteRegistry;
use App\Services\Investigacao\CreditoReunido;
use App\Services\Investigacao\FichaPessoa;
use App\Support\Documento as Identificador;
use App\Support\Documento\Conferencia;
use App\Support\FonteSensivel;
use App\Support\HoraBr;
use App\Support\PdfReport;
use App\Support\Reports\AnexosPdf;
use App\Support\TextoOficial;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * O Resultado de uma consulta. Na página 1, o que cada fonte respondeu, agrupado pelo desfecho; depois, o
 * comprovante de cada fonte, recomposto do resultado guardado e seguido do original do órgão. O arquivo
 * arquivado de cada fonte não muda. O lote abre com a situação de cada documento e a lista completa: até
 * 10 documentos, os Resultados seguem no mesmo PDF; acima disso, cada um sai num PDF próprio, num ZIP.
 */
final class Resultado
{
    public const DOCUMENTOS_NO_PDF = 10;

    /** Partes do dompdf numa requisição. Cada uma custa cerca de 1,4 s, medição e impressão somadas. */
    public const PARTES_NA_REQUISICAO = 16;

    /**
     * Partes por tarefa da fila, com folga para os 600 s do worker: 80 partes mediram 110 s de CPU e 296 s
     * de relógio com a CPU do host limitada (23/12/2026).
     */
    public const PARTES_POR_TAREFA = 60;

    /** Linhas de cada lista no Resultado. A lista inteira fica no comprovante, na plataforma. */
    public const LINHAS_POR_FONTE = 84;

    /** Fato e complemento que cabem numa linha da coluna do índice, a 13 px. */
    private const CARACTERES_DO_FATO = 52;

    /** Documentos da lista completa por parte do dompdf. */
    public const LINHAS_DA_GRADE = 120;

    /** Colunas de fonte por tabela da lista completa. */
    public const COLUNAS_DA_GRADE = 12;

    private const GRUPOS = [
        'Consta' => ['fonte encontrou pendência', 'fontes encontraram pendência'],
        'Encontrado' => ['fonte encontrou registros, leia o comprovante', 'fontes encontraram registros, leia o comprovante'],
        'Sem Emissão' => ['fonte respondeu sem emitir a certidão', 'fontes responderam sem emitir a certidão'],
        'Em Andamento' => ['fonte ainda em emissão', 'fontes ainda em emissão'],
        'Nada Consta' => ['fonte sem nenhum registro', 'fontes sem nenhum registro'],
        'Fora do Ar' => ['fonte sem resposta, valor devolvido', 'fontes sem resposta, valor devolvido'],
    ];

    private const PENDENTES = ['Fora do Ar', 'Sem Emissão', 'Em Andamento'];

    public function __construct(private Comprovante $comprovante, private ComprovanteArquivador $arquivador) {}

    /**
     * O que o lote pede: os documentos, quantas partes do dompdf, se vira ZIP, se cabe na requisição e a senha
     * de abertura de cada PDF, quando o download pediu.
     *
     * @return array{documentos: list<array>, partes: int, zip: bool, fila: bool, senha: ?string}
     */
    public static function plano(ConsultaLote $lote, ?string $senha = null): array
    {
        $documentos = self::documentos($lote);
        $partes = array_sum(array_column($documentos, 'partes'));
        if (count($documentos) > 1) {
            $partes += 1 + self::grades($documentos);
        }
        $zip = count($documentos) > self::DOCUMENTOS_NO_PDF || (count($documentos) > 1 && $partes > self::PARTES_POR_TAREFA);

        return compact('documentos', 'partes', 'zip', 'senha') + ['fila' => $zip || $partes > self::PARTES_NA_REQUISICAO];
    }

    /**
     * Os documentos do lote, com o desfecho de cada fonte. Os dados completos ficam no banco: cada Resultado
     * relê as próprias linhas, e um lote de 200 documentos não sobe inteiro para a memória.
     *
     * @return list<array{ids: list<int>, documento: string, nome: string, partes: int, fontes: array<string, array{nome: string, estado: string}>}>
     */
    public static function documentos(ConsultaLote $lote, ?array $ids = null): array
    {
        $busca = PainelBuscaNacional::ehBuscaNacional($lote);
        $documentos = [];
        $linhas = ConsultaResultado::query()->where('consulta_lote_id', $lote->id)
            ->when($ids !== null, fn ($query) => $query->whereKey($ids))
            ->with(['participante:id,documento,razao_social', 'cliente:id,documento,razao_social,nome']);
        foreach ($linhas->lazyById(50) as $linha) {
            $dados = (array) $linha->resultado_dados;
            $contexto = $linha->alvoContexto();
            $documento = Identificador::normalizar((string) ($busca ? ($lote->resultado_resumo['busca_nacional']['documento'] ?? '') : '')
                ?: ($linha->alvo_documento ?: $linha->participante?->documento ?: $linha->cliente?->documento ?: ($contexto['documento'] ?? '')));
            $chave = $busca ? 'busca' : ($documento ?: 'r'.$linha->id);
            $atual = $documentos[$chave] ?? ['ids' => [], 'documento' => $documento, 'nome' => '', 'partes' => 1, 'fontes' => []];
            $atual['ids'][] = $linha->id;
            $atual['nome'] = $atual['nome'] ?: TextoOficial::nomeEntidade((string) ($linha->participante?->razao_social ?: $linha->cliente?->razao_social
                ?: $linha->cliente?->nome ?: $contexto['nome'] ?: ($dados['razao_social'] ?? '')), $documento);
            foreach (self::fontes($dados) as $fonte => $bloco) {
                $resultado = ResultadoFonte::de($fonte, $bloco);
                $anterior = $atual['fontes'][$fonte] ?? null;
                // Na busca nacional uma fatia que caiu não apaga a resposta de outra.
                if ($anterior && $resultado->estado === 'Fora do Ar') {
                    continue;
                }
                $registros = count((array) ($bloco['registros'] ?? $bloco['processos'] ?? $bloco['imoveis'] ?? $bloco['veiculos'] ?? []));
                $atual['partes'] += ($anterior ? 0 : 1) + ($registros > 8 ? 1 : 0);
                $atual['fontes'][$fonte] = [
                    'nome' => OrigemComprovante::identificar($fonte, OrigemComprovante::comercial($fonte, $bloco))['nome'],
                    'estado' => $resultado->estado === 'Não Encontrado' ? 'Nada Consta' : $resultado->estado,
                ];
            }
            $documentos[$chave] = $atual;
        }

        return array_values($documentos);
    }

    /** O PDF do lote: até 10 documentos, com os Resultados; acima disso, só a abertura e a lista completa. */
    public function pdf(ConsultaLote $lote, ?array $plano = null): string
    {
        $plano ??= self::plano($lote);
        $documentos = $plano['documentos'];
        if ($documentos === []) {
            throw new RuntimeException('O lote não tem resultado para o PDF.');
        }
        $copias = [];
        try {
            if (count($documentos) === 1) {
                $paginas = $this->folhas($lote, $documentos[0], '', $copias);
            } else {
                $paginas = $this->folhasDoLote($lote, $documentos, ! $plano['zip']);
                if (! $plano['zip']) {
                    foreach ($documentos as $i => $documento) {
                        array_push($paginas, ...$this->folhas($lote, $documento, "d{$i}:", $copias));
                    }
                }
            }

            return Documento::render('pdf.resultado.index', ['paginas' => $paginas, 'emitidoEm' => $paginas[0]['emitidoEm']], senha: $plano['senha'] ?? null);
        } finally {
            foreach ($copias as $original => $copia) {
                DocumentoSemRequerente::descartar($copia, $original);
            }
        }
    }

    /** O Resultado de um documento do lote, sozinho. */
    public function pdfDoDocumento(ConsultaLote $lote, array $documento, ?string $senha = null): string
    {
        return $this->pdf($lote, ['documentos' => [$documento], 'zip' => false, 'senha' => $senha]);
    }

    /** Lote acima de 10 documentos: o PDF do lote e o Resultado de cada documento num ZIP. */
    public function zip(ConsultaLote $lote, string $destino, ?array $plano = null): void
    {
        $plano ??= self::plano($lote);
        $pasta = dirname($destino).'/'.pathinfo($destino, PATHINFO_FILENAME);
        if (! is_dir($pasta)) {
            mkdir($pasta, 0700, true);
        }
        try {
            foreach ($plano['documentos'] as $i => $documento) {
                $this->gravarDocumento($lote, $documento, $i, $pasta, $plano['senha'] ?? null);
            }
            $this->fecharZip($lote, $plano, $pasta, $destino);
        } finally {
            array_map('unlink', glob($pasta.'/*.pdf') ?: []);
            @rmdir($pasta);
        }
    }

    /** Grava o Resultado de um documento na pasta do ZIP, com o número dele no lote. */
    public function gravarDocumento(ConsultaLote $lote, array $documento, int $posicao, string $pasta, ?string $senha = null): void
    {
        $nome = sprintf('%03d-%s.pdf', $posicao + 1, Str::slug($documento['nome'] ?: 'documento').($documento['documento'] ? '-'.$documento['documento'] : ''));
        if (file_put_contents($pasta.'/'.$nome, $this->pdfDoDocumento($lote, $documento, $senha)) === false) {
            throw new RuntimeException('Não foi possível gravar o Resultado de um documento.');
        }
        gc_collect_cycles();
    }

    public function fecharZip(ConsultaLote $lote, array $plano, string $pasta, string $destino): void
    {
        $zip = new ZipArchive;
        if ($zip->open($destino, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível criar o ZIP do lote.');
        }
        $zip->addFromString('000-lote-'.$lote->id.'.pdf', $this->pdf($lote, ['zip' => true] + $plano));
        foreach (glob($pasta.'/*.pdf') ?: [] as $arquivo) {
            $zip->addFile($arquivo, basename($arquivo));
        }
        if (! $zip->close()) {
            throw new RuntimeException('Não foi possível fechar o ZIP do lote.');
        }
    }

    /**
     * Fatias de documentos para a fila, cada uma com até PARTES_POR_TAREFA partes do dompdf.
     *
     * @return list<array<int, array>> posição no lote => documento
     */
    public static function fatias(array $documentos): array
    {
        $fatias = [[]];
        $soma = 0;
        foreach ($documentos as $i => $documento) {
            if ($fatias[array_key_last($fatias)] && $soma + $documento['partes'] > self::PARTES_POR_TAREFA) {
                $fatias[] = [];
                $soma = 0;
            }
            $fatias[array_key_last($fatias)][$i] = $documento;
            $soma += $documento['partes'];
        }

        return $fatias;
    }

    /**
     * PDF que passa do tempo da requisição é montado na fila e vai para Meus Arquivos. O ZIP de 200
     * documentos vira uma corrente de tarefas, uma após a outra, para não ocupar todos os workers.
     */
    public static function agendar(ConsultaLote $lote, array $plano): void
    {
        $id = $lote->id;
        $versao = self::versao($lote, $plano['senha'] ?? null);
        $senha = $plano['senha'] ?? null;
        $pasta = Storage::disk('local')->path('tmp/resultado-lote/'.$id.'-'.Str::lower(Str::random(8)));
        self::marcar($id, ['status' => 'gerando', 'versao' => $versao, 'pedido_em' => now()->toIso8601String(),
            'feitos' => 0, 'total' => $plano['zip'] ? count($plano['documentos']) : 0]);
        $tarefas = [];
        if ($plano['zip']) {
            foreach (self::fatias($plano['documentos']) as $fatia) {
                $tarefas[] = static function () use ($id, $fatia, $pasta, $senha, $versao) {
                    is_dir($pasta) || mkdir($pasta, 0700, true);
                    $lote = ConsultaLote::findOrFail($id);
                    foreach ($fatia as $i => $documento) {
                        app(self::class)->gravarDocumento($lote, $documento, $i, $pasta, $senha);
                        self::avancar($id, $versao, count(glob($pasta.'/*.pdf') ?: []));
                    }
                };
            }
        }
        $tarefas[] = static function () use ($id, $plano, $pasta, $versao) {
            $lote = ConsultaLote::findOrFail($id);
            $caminho = 'arquivos/'.$lote->user_id.'/resultado-lote-'.$id.'-'.now(HoraBr::FUSO)->format('Ymd-His').($plano['zip'] ? '.zip' : '.pdf');
            Storage::disk('local')->makeDirectory(dirname($caminho));
            if ($plano['zip']) {
                is_dir($pasta) || mkdir($pasta, 0700, true);
                app(self::class)->fecharZip($lote, $plano, $pasta, Storage::disk('local')->path($caminho));
                array_map('unlink', glob($pasta.'/*.pdf') ?: []);
                @rmdir($pasta);
            } else {
                Storage::disk('local')->put($caminho, app(self::class)->pdf($lote, $plano));
            }
            self::marcar($id, ['status' => 'pronto', 'versao' => $versao, 'caminho' => $caminho, 'pronto_em' => now()->toIso8601String()]);
        };
        Bus::chain($tarefas)->catch(static function (\Throwable $e) use ($id, $pasta, $versao) {
            Log::error('Falha ao montar o PDF do lote', ['lote' => $id, 'erro' => $e->getMessage()]);
            array_map('unlink', glob($pasta.'/*.pdf') ?: []);
            @rmdir($pasta);
            self::marcar($id, ['status' => 'erro', 'versao' => $versao]);
        })->dispatch();
    }

    /** Muda o resultado do lote ou a senha, muda o arquivo: o pronto só vale para a versão que o gerou. */
    public static function versao(ConsultaLote $lote, ?string $senha = null): string
    {
        return ConsultaResultado::where('consulta_lote_id', $lote->id)->max('updated_at').($senha !== null ? ':senha' : '');
    }

    /** Quantos PDFs do ZIP já estão prontos, para o botão da tela contar. Só vale para o pedido em curso. */
    private static function avancar(int $id, string $versao, int $feitos): void
    {
        DB::update("update consulta_lotes set resultado_resumo = jsonb_set(resultado_resumo, '{relatorio,feitos}', to_jsonb(?::int))
            where id = ? and resultado_resumo->'relatorio'->>'versao' = ?", [$feitos, $id, $versao]);
    }

    /** Só a chave `relatorio`: o resto do resumo tem outros escritores. */
    private static function marcar(int $id, array $relatorio): void
    {
        DB::update("update consulta_lotes set resultado_resumo = jsonb_set(coalesce(resultado_resumo, '{}'::jsonb), '{relatorio}', ?::jsonb) where id = ?",
            [json_encode($relatorio), $id]);
    }

    /**
     * As fontes de um resultado, cada uma com o bloco guardado. A falha sem bloco vira Fora do Ar. Quando a
     * consulta saiu pelo caminho direto e pela vendida, fica a vendida, como na tela.
     *
     * @return array<string, array>
     */
    private static function fontes(array $dados): array
    {
        $registro = app(FonteRegistry::class);
        $fontes = [];
        $cadastro = [];
        foreach ($dados as $chave => $valor) {
            if (! is_string($chave) || str_starts_with($chave, '_') || isset($dados['_fontes_excluidas'][$chave])) {
                continue;
            }
            if (is_array($valor) && $registro->get($chave) !== null && ($chave !== 'cadastro' || $valor !== [])) {
                $fontes[$chave] = $valor;
            } else {
                $cadastro[$chave] = $valor;
            }
        }
        if (! isset($fontes['cadastro']) && array_filter(array_intersect_key($cadastro, array_flip(['razao_social', 'situacao_cadastral', 'qsa'])))) {
            $fontes = ['cadastro' => $cadastro] + $fontes;
        }
        foreach ((array) ($dados['_fontes_meta'] ?? []) + (array) ($dados['_fontes_erro'] ?? []) as $chave => $meta) {
            $status = strtoupper((string) (is_array($meta) ? ($meta['status'] ?? '') : ''));
            $falhou = in_array($status, ['RETRY', 'FATAL', 'ERRO', 'FALHA'], true)
                || (isset($dados['_fontes_erro'][$chave]) && $status !== 'SUCESSO' && ! isset($fontes[$chave]));
            if ($falhou && is_string($chave) && $registro->get($chave) !== null && ! isset($dados['_fontes_excluidas'][$chave])) {
                $fontes[$chave] = ['status_consulta' => 'FATAL'] + ($fontes[$chave] ?? []);
            }
        }
        foreach (CaminhoDiretoResolver::CAMINHOS_DIRETOS as $vendida => $direta) {
            if (isset($fontes[$vendida], $fontes[$direta])) {
                unset($fontes[$direta]);
            }
        }

        return $fontes;
    }

    /** O original do órgão, sem o requerente quando é de cartório. A cópia é apagada depois do PDF. */
    private static function original(int $userId, string $chave, array $bloco, array &$copias): ?string
    {
        if (! AnexosPdf::daOrigem($bloco) || ($bloco['status_consulta'] ?? '') === 'EM_EMISSAO') {
            return null;
        }
        $caminho = AnexosPdf::caminho($bloco['comprovante_arquivo'] ?? null, $userId);
        if ($caminho === null || file_get_contents($caminho, false, null, 0, 5) !== '%PDF-') {
            return null;
        }
        if (! DocumentoSemRequerente::aceitaFonte($chave)) {
            return $caminho;
        }
        $copia = app(DocumentoSemRequerente::class)->paraEntrega($caminho, $chave);
        if ($copia !== null) {
            $copias[$caminho] = $copia;
        }

        return $copia;
    }

    /** As folhas do Resultado de um documento: a página 1 e, na ordem dela, o comprovante de cada fonte. */
    private function folhas(ConsultaLote $lote, array $documento, string $prefixo, array &$copias): array
    {
        $dados = [];
        $linhas = ConsultaResultado::whereKey($documento['ids'])->orderBy('id')->get(['id', 'resultado_dados', 'consultado_em']);
        foreach ($linhas as $linha) {
            $dados += (array) $linha->resultado_dados;
        }
        $fontes = self::fontes($dados);
        unset($dados);
        $consultadoEm = $linhas->first()?->consultado_em;
        $alvo = ['documento' => $documento['documento'], 'nome' => $documento['nome'], 'consultado_em' => $consultadoEm?->toIso8601String()];
        $credito = [];
        $fonteCredito = array_key_first(array_intersect_key($fontes, array_flip(['serasa', 'quod_restritivo_acoes'])));
        if ($fonteCredito !== null && FonteSensivel::liberadaPara($lote->user, 'serasa')) {
            $credito = app(FichaPessoa::class)->creditoReunido($linhas);
        }
        $sha = hash('sha256', json_encode($fontes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR));
        $hash = PdfReport::hashDocumento($lote->user_id, 'resultado', $lote->id, $documento['documento'], $sha);
        $numero = 'OD-'.implode('-', str_split($hash, 4));
        $emitidoEm = CarbonImmutable::now(HoraBr::FUSO);

        $grupos = array_fill_keys(array_keys(self::GRUPOS), []);
        foreach ($fontes as $chave => $bloco) {
            if ($credito && $chave !== $fonteCredito && in_array($chave, CreditoReunido::FONTES, true) && $chave !== 'protestos') {
                continue;
            }
            $anexo = self::original($lote->user_id, $chave, $bloco, $copias);
            $contexto = $this->arquivador->contexto($lote->user_id, $chave, $bloco, $alvo);
            $folhas = $this->comprovante->paginas($lote->user_id, $chave, $contexto + ($chave === $fonteCredito ? $credito : []),
                $anexo, self::LINHAS_POR_FONTE);
            $estado = $folhas[0]['resultado']->estado;
            $grupos[$estado === 'Não Encontrado' ? 'Nada Consta' : $estado][$chave] = $folhas;
        }
        unset($fontes);
        $grupos = array_filter($grupos);

        $comprovantes = [];
        $indice = [];
        $atencao = [];
        $faixa = [];
        $total = array_sum(array_map('count', $grupos));
        $n = 0;
        foreach ($grupos as $estado => $das) {
            foreach ($das as $chave => $folhas) {
                $n++;
                $ancora = $prefixo.'f'.$n;
                $folhas[0]['parte'] = $ancora;
                $rodape = "Anexo {$n} de {$total} do Resultado Nº {$numero}";
                array_push($comprovantes, ...array_map(static fn (array $folha) => ['rodape' => $rodape] + $folha, $folhas));
                $resultado = $folhas[0]['resultado'];
                $fonte = $folhas[0]['fonte'];
                // Uma linha por fonte: o complemento só entra se couber na coluna do fato.
                $fato = $resultado->fato === FrasesResultado::rotulo($resultado->estado) ? '' : $resultado->fato;
                $complemento = $fato === '' ? rtrim($resultado->frase, '.')
                    : implode(', ', array_map(static fn (array $l) => $l['rotulo'].' '.$l['valor'], array_slice($resultado->linhas, 0, 1)));
                $indice[$estado][] = [
                    'nome' => $fonte['nome'],
                    'logo' => $fonte['logo'],
                    'fato' => $fato,
                    'complemento' => mb_strlen($fato.', '.$complemento) <= self::CARACTERES_DO_FATO ? $complemento : '',
                    'ancora' => $ancora,
                ];
                if ($estado === 'Consta') {
                    $atencao[] = ['icone' => 'triangulo', 'titulo' => $fato ?: $fonte['nome'], 'detalhe' => $fato ? $fonte['nome'] : rtrim($resultado->frase, '.'),
                        'selo' => 'Consta', 'tom' => 'restricao', 'ancora' => $ancora, 'peso' => PHP_INT_MAX];
                }
                foreach ($folhas[0]['alertas'] as $alerta) {
                    $valor = isset($alerta['valor']) ? TextoComprovante::reais($alerta['valor'] / 100) : null;
                    $atencao[] = [
                        'icone' => match ($folhas[0]['tipo']) {
                            'processo' => 'balanca', 'imovel' => 'casa', default => 'alerta'
                        },
                        'titulo' => implode(', ', array_filter([$alerta['descricao'], $valor])),
                        'detalhe' => implode(', ', array_filter([$fonte['nome'], $alerta['id']])),
                        'selo' => $alerta['motivo'], 'tom' => $folhas[0]['tipo'] === 'processo' ? 'info' : 'restricao',
                        'ancora' => $ancora, 'peso' => $alerta['valor'] ?? 0,
                    ];
                }
            }
        }
        usort($atencao, static fn (array $a, array $b) => $b['peso'] <=> $a['peso']);

        $nomes = static fn (string $estado) => array_column($indice[$estado] ?? [], 'nome');
        $faixa[] = isset($indice['Consta'])
            ? ['tom' => 'restricao', 'icone' => 'triangulo', 'texto' => count($indice['Consta']) === 1 ? 'Pendência em '.$nomes('Consta')[0] : count($indice['Consta']).' fontes com pendência']
            : ['tom' => 'ok', 'icone' => 'certo', 'texto' => 'Nenhuma pendência nas fontes consultadas'];
        if (isset($indice['Encontrado'])) {
            // Até dois fatos cabem na faixa ("3 Processos e 2 Imóveis"); acima, a contagem.
            $fatos = array_values(array_filter(array_column($indice['Encontrado'], 'fato')));
            $quantos = count($indice['Encontrado']);
            $faixa[] = ['tom' => 'info', 'icone' => 'lupa', 'texto' => match (true) {
                count($fatos) === $quantos && $quantos <= 2 => implode(' e ', $fatos),
                $quantos === 1 => $indice['Encontrado'][0]['nome'].' com registros',
                default => $quantos.' fontes com registros',
            }];
        }
        $pendentes = array_merge(...array_map($nomes, self::PENDENTES));
        if ($pendentes) {
            $faixa[] = ['tom' => 'neutro', 'icone' => 'info', 'texto' => count($pendentes) === 1
                ? $pendentes[0].' '.mb_strtolower((string) array_key_first(array_intersect_key($indice, array_flip(self::PENDENTES))))
                : count($pendentes).' fontes sem resposta confirmada'];
        }

        $mapa = [];
        if (PainelBuscaNacional::ehBuscaNacional($lote)) {
            $mapa = array_map(static fn (array $uf) => (int) $uf['n'], app(ResultadoBuscaNacional::class)->montar($lote)['ufs']);
            arsort($mapa);
        }
        $cliente = $lote->cliente && ! $lote->cliente->is_empresa_propria ? ($lote->cliente->razao_social ?: $lote->cliente->nome) : null;
        $identificador = $documento['documento'] ? trim((Identificador::ehCnpj($documento['documento']) ? 'CNPJ ' : 'CPF ').Identificador::formatar($documento['documento'])) : '';

        return [[
            'fluxo' => true,
            'vista' => 'pdf.resultado.index',
            'estilos' => 'pdf.resultado._estilos',
            'secao' => 'documento',
            'abertura' => true,
            'parte' => $prefixo,
            'prefixo' => $prefixo,
            'titulo' => 'Resultado da Consulta',
            'numero' => $numero,
            'lembrete' => implode(', ', array_filter([$documento['nome'], $identificador])),
            'emitidoEm' => $emitidoEm,
            'alvo' => ['nome' => $documento['nome'] ?: 'Alvo da Consulta', 'identificador' => $identificador,
                'consultadoEm' => HoraBr::de($consultadoEm, 'd/m/Y'), 'fontes' => $total],
            'faixa' => $faixa,
            'indice' => $indice,
            'frases' => self::GRUPOS,
            'atencao' => array_slice($atencao, 0, 3),
            'maisAtencao' => max(0, count($atencao) - 3),
            'mapa' => $mapa,
            'procedencia' => [
                'pedido' => implode(', ', array_filter(['Pedida por '.($lote->user?->name ?: 'OficialData'), $cliente ? "cliente {$cliente}" : null])).'.',
                'sha' => $sha,
                'url' => Conferencia::url('res', $hash, $emitidoEm),
            ],
        ], ...$comprovantes];
    }

    /** A abertura do lote e a lista completa. */
    private function folhasDoLote(ConsultaLote $lote, array $documentos, bool $comResultados): array
    {
        $situacoes = ['restricao' => [], 'pendente' => [], 'limpo' => []];
        $fontes = [];
        $porFonte = [];
        foreach ($documentos as $i => $documento) {
            $estados = array_column($documento['fontes'], 'estado');
            $situacao = in_array('Consta', $estados, true) ? 'restricao' : (array_intersect(self::PENDENTES, $estados) ? 'pendente' : 'limpo');
            $situacoes[$situacao][] = $i;
            foreach ($documento['fontes'] as $chave => $fonte) {
                $fontes[$chave] ??= $fonte['nome'];
                $porFonte[$chave][$fonte['estado']] = ($porFonte[$chave][$fonte['estado']] ?? 0) + 1;
            }
        }
        $tipos = array_unique(array_map(static fn (array $d) => Identificador::ehCnpj($d['documento']) ? 'Empresa' : (Identificador::ehCpf($d['documento']) ? 'Pessoa' : 'Documento'), $documentos));
        $tipo = count($tipos) === 1 ? $tipos[0] : 'Documento';
        $plural = static fn (int $n) => number_format($n, 0, ',', '.').' '.($n === 1 ? $tipo : $tipo.'s');
        $sha = hash('sha256', json_encode(array_map(static fn (array $d) => [$d['documento'], $d['fontes']], $documentos), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
        $hash = PdfReport::hashDocumento($lote->user_id, 'lote', $lote->id, $sha);
        $numero = 'OD-'.implode('-', str_split($hash, 4));
        $emitidoEm = CarbonImmutable::now(HoraBr::FUSO);
        $alfabetica = static fn (int $i) => Str::ascii(mb_strtolower($documentos[$i]['nome']));
        foreach ($situacoes as &$indices) {
            usort($indices, static fn (int $a, int $b) => $alfabetica($a) <=> $alfabetica($b));
        }
        unset($indices);
        $atencao = array_map(static fn (int $i) => ['i' => $i, 'restricoes' => array_keys(array_filter($documentos[$i]['fontes'],
            static fn (array $f) => $f['estado'] === 'Consta'))], $situacoes['restricao']);
        usort($atencao, static fn (array $a, array $b) => count($b['restricoes']) <=> count($a['restricoes']));
        $comum = [
            'fluxo' => true, 'vista' => 'pdf.resultado.index', 'estilos' => 'pdf.resultado._estilos',
            'titulo' => 'Resultado da Consulta em Lote', 'numero' => $numero, 'emitidoEm' => $emitidoEm,
            'lembrete' => 'Lote: '.$plural(count($documentos)), 'fontesDoLote' => $fontes,
        ];
        $cliente = $lote->cliente && ! $lote->cliente->is_empresa_propria ? ($lote->cliente->razao_social ?: $lote->cliente->nome) : null;
        $folhas = [$comum + [
            'secao' => 'lote', 'abertura' => true, 'parte' => 'lote',
            'quantidade' => $plural(count($documentos)),
            'cliente' => $cliente,
            'ficha' => [
                'Consultada em' => HoraBr::de($lote->processado_em ?? $lote->created_at, 'd/m/Y'),
                'Fontes' => count($fontes).' por '.$tipo,
                'Consultas' => number_format(array_sum(array_map(static fn (array $d) => count($d['fontes']), $documentos)), 0, ',', '.'),
                'Pedida por' => $lote->user?->name ?: 'OficialData',
            ],
            'situacoes' => array_map('count', $situacoes),
            'plural' => array_map($plural, array_map('count', $situacoes)),
            'atencaoLote' => array_map(static fn (array $a) => [
                'nome' => $documentos[$a['i']]['nome'] ?: 'Sem Nome', 'documento' => Identificador::formatar($documentos[$a['i']]['documento']),
                'restricoes' => array_map(static fn (string $c) => $fontes[$c], $a['restricoes']), 'ancora' => $comResultados ? "d{$a['i']}:" : null,
            ], array_slice($atencao, 0, 10)),
            'maisRestricoes' => max(0, count($atencao) - 10),
            'porFonte' => $porFonte,
            'procedencia' => ['sha' => $sha, 'url' => Conferencia::url('lote', $hash, $emitidoEm),
                'pedido' => implode(', ', array_filter(['Pedida por '.($lote->user?->name ?: 'OficialData'), $cliente ? "cliente {$cliente}" : null])).'.'],
        ]];

        $linhas = [];
        $n = 0;
        foreach (['restricao' => 'Com Restrição', 'pendente' => 'Não Confirmadas', 'limpo' => 'Sem Restrição'] as $situacao => $rotulo) {
            foreach ($situacoes[$situacao] as $j => $i) {
                $linhas[] = ['n' => ++$n, 'grupo' => $j === 0 ? ['rotulo' => $rotulo, 'situacao' => $situacao, 'quantidade' => $plural(count($situacoes[$situacao]))] : null,
                    'nome' => $documentos[$i]['nome'] ?: 'Sem Nome', 'documento' => Identificador::formatar($documentos[$i]['documento']),
                    'estados' => array_map(static fn (array $f) => $f['estado'], $documentos[$i]['fontes'])];
            }
        }
        $colunas = array_chunk($fontes, self::COLUNAS_DA_GRADE, true);
        $numeradas = array_flip(array_keys($fontes));
        foreach ($colunas as $g => $grupo) {
            foreach (array_chunk($linhas, self::LINHAS_DA_GRADE) as $p => $parte) {
                $folhas[] = $comum + ['secao' => 'grade', 'abertura' => false, 'linhas' => $parte,
                    'colunas' => array_map(static fn (string $c) => $numeradas[$c] + 1, array_combine(array_keys($grupo), array_keys($grupo))),
                    'inicioGrade' => $p === 0, 'parte' => $g === 0 && $p === 0 ? 'grade' : null];
            }
        }

        return $folhas;
    }

    /** Partes do dompdf da lista completa. */
    private static function grades(array $documentos): int
    {
        $fontes = count(array_unique(array_merge(...array_map(static fn (array $d) => array_keys($d['fontes']), $documentos))));

        return (int) ceil(count($documentos) / self::LINHAS_DA_GRADE) * max(1, (int) ceil($fontes / self::COLUNAS_DA_GRADE));
    }
}
