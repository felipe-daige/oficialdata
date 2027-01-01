<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Services\Consultas\Cartorio\DocumentoSemRequerente;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTjpaCivelFonte;
use App\Support\Documento;
use App\Support\NomeFonte;
use App\Support\PdfReport;
use App\Support\Reports\AnexosPdf;
use App\Support\Reports\ParecerPdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * A pasta do Kit da escritura: capa com o checklist dos documentos e os PDFs juntados na ordem
 * dela. Reúne documentos, não analisa risco (isso é o "Posso comprar?"). O inteiro teor e o ônus
 * entram sem os dados do requerente. Protestos é CONSULTA à base nacional, não certidão do
 * tabelionato, e a capa diz isso.
 */
class MontarRelatorioEscritura
{
    public const AVISO = 'Este kit reúne documentos. Não é análise de risco.';

    /** Documentos de cartório que passam pelo `DocumentoSemRequerente` antes de entrar na pasta. */
    private const DO_CARTORIO = ['registradores_certidao', 'registradores_certidao_onus'];

    /** Dono do pedido: o PDF só conta se estiver no espaço dele (`AnexosPdf::caminho`). */
    private int $dono = 0;

    public function __construct(private LeitorResultados $leitor, private ?MontarRelatorioImovel $imovel = null)
    {
        $this->imovel ??= app(MontarRelatorioImovel::class);
    }

    public function gerar(RelatorioPedido $pedido): void
    {
        $inicio = MedicaoRelatorio::iniciar();
        [$bytes, $dados] = $this->pdf($pedido);

        $path = "arquivos/{$pedido->user_id}/kit-escritura-{$pedido->id}.pdf";
        if (! Storage::disk('local')->put($path, $bytes)) {
            throw new \RuntimeException('Não foi possível arquivar o kit da escritura.');
        }

        $pedido->update([
            'status' => RelatorioPedido::STATUS_PRONTO,
            'semaforo' => null,
            'achados' => ['documentos' => array_map(fn ($d) => array_diff_key($d, ['path' => 1, 'alvo' => 1]), $dados['documentos']), 'conferencia' => $dados['conferencia']]
                // Pessoas e processos dos ônus (14/12/2026), no formato do R2: só quando o kit planejou.
                + ($dados['planejou'] ? ['pessoas' => $this->pessoasAchados($pedido),
                    'processos_onus' => array_map(fn ($p) => array_diff_key($p, ['motivo_texto' => true, 'tribunal_sigla' => true, 'numero_formatado' => true]),
                        $dados['processosOnus'])] : []),
            'arquivo_path' => $path,
            'hash_doc' => $dados['hashDoc'],
            'paginas' => AnexosPdf::contar($bytes) ?: null,
            'concluido_em' => now(),
            'erro' => null,
        ]);
        MedicaoRelatorio::registrar($pedido, $inicio, ['medicao' => ['solicitada' => false]]);
        app(RetencaoRelatorio::class)->registrar($pedido);
        // Certidão do vendedor fora da pasta (não saiu, ou o arquivo sumiu) conta como bloco ausente.
        $comp = (array) $pedido->fresh()->composicao;
        $comp['sem_pdf'] = array_values(array_unique(array_map(fn ($d) => Documento::normalizar((string) $d['alvo']).'|'.$d['chave'],
            array_filter($dados['documentos'], fn ($d) => ! $d['emitida'] && filled($d['alvo'] ?? null)))));
        // Os dados a mais serviram só para pedir as certidões: pasta pronta, saem do pedido.
        foreach ((array) data_get($comp, 'opcoes.vendedores', []) as $i => $v) {
            $comp['opcoes']['vendedores'][$i] = array_diff_key((array) $v, ComposicaoImovel::DADOS_EXTRAS_KIT, ['outros_dados_endereco' => true]);
        }
        $pedido->update(['composicao' => $comp]);
        $this->apagarDadosDoVendedor($pedido);
        app(CoberturaRelatorio::class)->compensar($pedido);

        Log::info('relatorio: kit da escritura pronto', ['pedido' => $pedido->id]);
    }

    /** O contexto que o motor guarda para refazer a consulta: com a pasta pronta, RG e filiação saem dele também. */
    private function apagarDadosDoVendedor(RelatorioPedido $pedido): void
    {
        $campos = array_flip([...array_diff(array_keys(ComposicaoImovel::DADOS_EXTRAS_KIT), ['municipio']), 'endereco_domicilio', 'outros_dados_endereco', 'municipio_sede', 'uf_endereco']);
        DB::transaction(function () use ($pedido, $campos) {
            foreach (ConsultaResultado::whereIn('consulta_lote_id', $pedido->todosLotes())->lockForUpdate()->get() as $resultado) {
                $dados = (array) $resultado->resultado_dados;
                $contexto = (array) ($dados['_alvo_contexto'] ?? []);
                if (array_intersect_key($contexto, $campos) !== []) {
                    $dados['_alvo_contexto'] = array_diff_key($contexto, $campos);
                    $resultado->update(['resultado_dados' => $dados]);
                }
            }
        });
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

        $anexos = [];
        $copias = [];
        try {
            foreach ($dados['documentos'] as $i => $d) {
                $nucleo = $d['chave'] === 'registradores_certidao';
                if (! $nucleo && (! $d['emitida'] || $d['path'] === null)) {
                    continue;
                }
                $caminho = AnexosPdf::caminho($d['path'], (int) $pedido->user_id);
                // Sem a cópia limpa, o documento do cartório fica fora: nunca vai com o requerente.
                $copia = $caminho !== null && in_array($d['chave'], self::DO_CARTORIO, true)
                    ? app(DocumentoSemRequerente::class)->paraEntrega($caminho, $d['chave']) : $caminho;
                if ($copia === null) {
                    // O inteiro teor é o kit: sem ele na pasta, não sai pasta (o job tenta de novo e, na
                    // falha definitiva, devolve tudo). Os outros viram "não emitida" e entram na compensação.
                    if ($nucleo) {
                        throw new \RuntimeException('A certidão de inteiro teor não pôde entrar na pasta do kit (arquivo ou cópia sem o requerente).');
                    }
                    $dados['documentos'][$i] = self::naoEmitida($d);

                    continue;
                }
                $anexos[] = $copia;
                if ($copia !== $caminho) {
                    $copias[] = [$copia, $caminho];
                }
            }
        } catch (\Throwable $e) {
            foreach ($copias as [$copia, $original]) {
                DocumentoSemRequerente::descartar($copia, $original);
            }
            throw $e;
        }
        $paginasAnexas = array_sum(array_map(fn ($c) => (int) (AnexosPdf::paginas($c) ?? 0), $anexos));
        try {
            $bytes = AnexosPdf::juntar(ParecerPdf::render('reports.relatorio.escritura', $dados, $paginasAnexas), $anexos);
        } finally {
            foreach ($copias as [$copia, $original]) {
                DocumentoSemRequerente::descartar($copia, $original);
            }
        }

        return [$bytes, $dados];
    }

    /** O payload da capa. Público para teste. */
    public function dados(RelatorioPedido $pedido): array
    {
        $comp = (array) ($pedido->composicao ?? []);

        return [
            'comCapa' => false,
            'pedido' => $pedido,
            'imovel' => (array) data_get($comp, 'opcoes.imovel', []),
            'vendedores' => (array) data_get($comp, 'opcoes.vendedores', []),
            'conferencia' => (array) ($comp['conferencia'] ?? []),
            'documentos' => $this->documentos($pedido),
            'planejou' => array_key_exists('processos_onus_status', $comp),
            'pessoasFora' => array_map(fn ($f) => $f + ['motivo_texto' => PessoasDaMatricula::motivoTexto($f['motivo'] ?? null)], (array) ($comp['pessoas_fora'] ?? [])),
            'processosOnus' => MontarRelatorioImovel::processosOnus((array) ($comp['processos_onus'] ?? [])),
            // Dono não informado que a matrícula mostrou e foi consultado: a nota diz que as certidões dele estão na pasta.
            'consultadosMatricula' => array_values(array_column(array_filter((array) ($comp['pessoas'] ?? []), fn ($p) => ($p['origem'] ?? null) === 'matricula'), 'documento')),
            'aviso' => self::AVISO,
            // O layout pinta a régua com a cor do resumo; o kit não tem semáforo, usa o azul da marca.
            'corResumo' => '#1e4679',
            'hashDoc' => PdfReport::hashDocumento('relatorio', $pedido->id, $pedido->documento),
            'emitidoEm' => \App\Support\HoraBr::agora(),
            'marcaDagua' => false,
            'marcaPdf' => \App\Support\Reports\MarcaPdf::de($pedido),
        ];
    }

    /**
     * O checklist, na ordem da pasta: inteiro teor, ônus, por vendedor (TJ, Justiça Federal, CNDT,
     * protestos, e a cível do domicílio quando o estado de lá ainda não está no kit), IPTU.
     *
     * @return list<array{chave: string, documento: string, orgao: string, pessoa: ?string, emissao: ?string, resultado: string, emitida: bool, orientacao: ?string, path: ?string}>
     */
    public function documentos(RelatorioPedido $pedido): array
    {
        $comp = (array) ($pedido->composicao ?? []);
        $opcoes = (array) ($comp['opcoes'] ?? []);
        $ufImovel = strtoupper((string) data_get($opcoes, 'imovel.uf'));
        $rotulos = ComposicaoImovel::ROTULOS_ESCRITURA;

        $linhas = [];
        $dadosDoc = GerarRelatorioJob::dadosDosLotes($pedido->lotesDa(RelatorioPedido::ETAPA_IDENTIFICACAO));
        $this->dono = (int) $pedido->user_id;
        $inteiro = $this->linha('registradores_certidao', $rotulos['inteiro_teor'], 'Registro de Imóveis', null, $dadosDoc);
        // O inteiro teor validado na espera (`composicao.documento`) é o que vai na pasta.
        $inteiro['path'] = (string) data_get($comp, 'documento.path') ?: $inteiro['path'];
        $inteiro['emitida'] = AnexosPdf::caminho($inteiro['path'], $this->dono) !== null;
        $inteiro['resultado'] = $inteiro['emitida'] ? 'Com fé pública' : 'Não emitida';
        $linhas[] = $inteiro;
        if (! empty($opcoes['onus'])) {
            $linhas[] = $this->linha('registradores_certidao_onus', $rotulos['onus'], 'Registro de Imóveis', null, $dadosDoc);
        }

        foreach ((array) ($comp['pessoas'] ?? []) as $p) {
            $achado = in_array($p['papel'] ?? '', ['co_dono', 'conjuge'], true);
            if (($p['papel'] ?? '') !== 'vendedor' && ! $achado) {
                continue;
            }
            $dados = GerarRelatorioJob::dadosDosLotes((array) ($p['lotes'] ?? []));
            $nome = trim((string) ($p['nome'] ?? '')) ?: (Documento::formatar((string) $p['documento']) ?? (string) $p['documento']);
            foreach ((array) ($p['fontes'] ?? []) as $uf => $chaves) {
                foreach ((array) $chaves as $chave) {
                    [$documento, $orgao] = $this->rotuloEOrgao((string) $chave, (string) $uf);
                    // Achado na matrícula (14/12/2026): sem `alvo`, então a certidão que não sai não entra no
                    // `sem_pdf` nem na compensação (a pessoa não foi cobrada); leva o vínculo para a pasta.
                    $linhas[] = $this->linha((string) $chave, $documento, $orgao, $nome, $dados)
                        + ($achado ? ['vinculo' => (string) ($p['vinculo'] ?? '')] : ['alvo' => (string) $p['documento']]);
                }
            }
            if ($achado) {
                // O TJ desta UF pede dados que a matrícula não traz (RG, nome da mãe): a pasta diz onde pedir.
                $exige = app(ComposicaoImovel::class)->dadosExigidosEscritura($ufImovel);
                if (($p['tipo_pessoa'] ?? '') === 'PF' && ($exige['obrigatorios'] !== [] || $exige['alternativos'] !== [])) {
                    $tribunal = self::tribunalDe($ufImovel);
                    $linhas[] = ['chave' => 'tj_sem_dados', 'documento' => "Certidão cível do {$tribunal}", 'orgao' => $tribunal,
                        'pessoa' => $nome, 'emissao' => null, 'resultado' => 'Não incluída', 'emitida' => false,
                        'orientacao' => "Peça no {$tribunal}. Ela exige dados pessoais que não estão na matrícula.", 'path' => null,
                        'vinculo' => (string) ($p['vinculo'] ?? '')];
                }

                continue;
            }
            $ufDom = strtoupper(trim((string) data_get($opcoes, 'vendedores.'.((int) ($p['indice'] ?? 0)).'.uf', '')));
            if ($ufDom !== '' && $ufDom !== $ufImovel && ! array_key_exists($ufDom, (array) ($p['fontes'] ?? []))) {
                $tribunal = self::tribunalDe($ufDom);
                $linhas[] = ['chave' => 'tj_domicilio', 'documento' => "Certidão cível do {$tribunal} (domicílio)",
                    'orgao' => $tribunal, 'pessoa' => $nome, 'emissao' => null, 'resultado' => 'Não incluída',
                    'emitida' => false, 'orientacao' => "Peça no {$tribunal}.", 'path' => null];
            }
        }

        $pl = (array) ($comp['prefeitura_lotes'] ?? []);
        if (in_array('cnd_imovel_municipal', (array) ($pl['fontes'] ?? []), true)) {
            $municipio = (string) data_get($opcoes, 'imovel.municipio');
            $linhas[] = $this->linha('cnd_imovel_municipal', 'Certidão de IPTU', 'Prefeitura'.($municipio !== '' ? " de {$municipio}" : ''), null,
                GerarRelatorioJob::dadosDosLotes((array) ($pl['lotes'] ?? [])));
        }

        return $linhas;
    }

    /** Vendedores e achados no contrato de `achados.pessoas` do R2 (o kit não consulta donos anteriores). */
    private function pessoasAchados(RelatorioPedido $pedido): array
    {
        $comp = (array) ($pedido->composicao ?? []);
        $vendedores = [];
        $achados = [];
        foreach ((array) ($comp['pessoas'] ?? []) as $p) {
            if (! in_array($p['papel'] ?? '', ['vendedor', 'co_dono', 'conjuge'], true)) {
                continue;
            }
            $res = GerarRelatorioJob::dadosDosLotes((array) ($p['lotes'] ?? []));
            $linhas = $this->imovel->linhas((array) ($p['fontes'] ?? []), $res);
            $pessoa = $p + ['linhas' => $linhas, 'processos' => $this->imovel->processos($linhas, $res, null),
                'protestos' => $this->imovel->protestos($linhas, $res)];
            if (($p['papel'] ?? '') === 'vendedor') {
                $vendedores[] = $pessoa;
            } else {
                $achados[] = $pessoa;
            }
        }

        return MontarRelatorioImovel::pessoasAchados($vendedores, $achados, [], (array) ($comp['pessoas_fora'] ?? []), []);
    }

    /** @return array{chave: string, documento: string, orgao: string, pessoa: ?string, emissao: ?string, resultado: string, emitida: bool, orientacao: ?string, path: ?string} */
    private function linha(string $chave, string $documento, string $orgao, ?string $pessoa, array $dados): array
    {
        $situacao = $this->leitor->situacao($dados, $chave);
        $bloco = $this->leitor->bloco($dados, $chave) ?? [];
        if ($chave === CertidaoTjpaCivelFonte::CHAVE && ($bloco['processo_encontrado'] ?? null) === true) {
            return ['chave' => $chave, 'documento' => $documento, 'orgao' => $orgao, 'pessoa' => $pessoa, 'emissao' => null,
                'resultado' => 'Processo encontrado', 'emitida' => false, 'orientacao' => $bloco['mensagem'] ?? null, 'path' => null];
        }

        $respondeu = in_array($situacao, [LeitorResultados::NEGATIVA, LeitorResultados::POSITIVA, LeitorResultados::INDETERMINADA], true);
        if ($chave === 'protestos') {
            $titulos = count($this->leitor->registros($dados, $chave));
            $resultado = match ($situacao) {
                LeitorResultados::NEGATIVA => 'Nada consta',
                LeitorResultados::POSITIVA => $titulos > 0 ? $titulos.($titulos === 1 ? ' título protestado' : ' títulos protestados') : 'Consta protesto',
                LeitorResultados::INDETERMINADA => 'Indeterminada',
                default => 'Não consultada',
            };

            return ['chave' => $chave, 'documento' => $documento, 'orgao' => $orgao, 'pessoa' => $pessoa, 'emissao' => self::emissao($bloco),
                'resultado' => $resultado, 'emitida' => $respondeu, 'orientacao' => $respondeu ? null : 'Peça no tabelionato de protestos da cidade.', 'path' => null];
        }
        $path = $this->leitor->comprovante($dados, $chave);
        // Emitida = respondeu E o PDF existe para entrar na pasta (arquivo excluído não conta).
        $emitida = $path !== null && $respondeu && AnexosPdf::caminho($path, $this->dono) !== null;

        return ['chave' => $chave, 'documento' => $documento, 'orgao' => $orgao, 'pessoa' => $pessoa, 'emissao' => self::emissao($bloco),
            'resultado' => ! $emitida ? 'Não emitida' : match ($situacao) {
                LeitorResultados::NEGATIVA => 'Negativa',
                LeitorResultados::POSITIVA => 'Positiva',
                default => 'Indeterminada',
            },
            'emitida' => $emitida, 'orientacao' => $emitida ? null : "Peça em {$orgao}.", 'path' => $emitida ? $path : null];
    }

    /** @return array{0: string, 1: string} documento e órgão da linha do vendedor */
    private function rotuloEOrgao(string $chave, string $uf): array
    {
        $rotulos = ComposicaoImovel::ROTULOS_ESCRITURA;

        return match ($chave) {
            'certidao_trf' => [$rotulos['trf'], 'Justiça Federal'],
            'cndt' => [$rotulos['cndt'], 'Tribunal Superior do Trabalho'],
            'protestos' => [$rotulos['protestos'], 'Base nacional de protestos'],
            'cnd_federal' => [NomeFonte::de($chave), 'Receita Federal e PGFN'],
            CertidaoTjpaCivelFonte::CHAVE => [NomeFonte::de($chave), 'Tribunal de Justiça do Estado do Pará'],
            default => [NomeFonte::de($chave), self::tribunalDe($uf)],
        };
    }

    /** O TJ da UF como a capa escreve. O do DF tem nome próprio (Distrito Federal e Territórios). */
    private static function tribunalDe(string $uf): string
    {
        return strtoupper($uf) === 'DF' ? 'Tribunal de Justiça do Distrito Federal e dos Territórios' : "Tribunal de Justiça de {$uf}";
    }

    /** A data como a capa mostra: dd/mm/aaaa no fuso de São Paulo; formato que não é data passa como veio. */
    private static function emissao(array $bloco): ?string
    {
        foreach (['data_emissao', 'emitida_em', 'data_consulta'] as $campo) {
            if (! filled($bloco[$campo] ?? null)) {
                continue;
            }
            $valor = trim((string) $bloco[$campo]);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
                return \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $valor)->format('d/m/Y');
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $valor)) {
                try {
                    return \Carbon\CarbonImmutable::parse($valor)->timezone('America/Sao_Paulo')->format('d/m/Y');
                } catch (\Throwable) {
                    return $valor;
                }
            }

            return $valor;
        }

        return null;
    }

    /** @param  array<string, mixed>  $d */
    private static function naoEmitida(array $d): array
    {
        return array_replace($d, ['emitida' => false, 'resultado' => 'Não emitida', 'path' => null, 'orientacao' => "Peça em {$d['orgao']}."]);
    }
}
