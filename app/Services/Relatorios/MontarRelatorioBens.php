<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Services\Patrimonio\PatrimonioService;
use App\Support\Documento;
use App\Support\NomeFonte;
use App\Support\PdfReport;
use App\Support\Reports\AnexosPdf;
use App\Support\Reports\ParecerPdf;
use Illuminate\Support\Facades\Storage;

class MontarRelatorioBens
{
    public function __construct(private PatrimonioService $patrimonio, private LeitorResultados $leitor, private TermometroBens $termometro, private LeituraRelatorio $leitura) {}

    public function gerar(RelatorioPedido $pedido): void
    {
        $inicioMedicao = MedicaoRelatorio::iniciar();
        foreach ((array) $pedido->ufs as $uf) {
            app(RelatorioPedidoService::class)->estornarUf($pedido, $uf);
        }
        [$bytes, $dados] = $this->pdf($pedido);
        $path = "arquivos/{$pedido->user_id}/relatorio-bens-{$pedido->id}.pdf";
        if (! Storage::disk('local')->put($path, $bytes)) {
            throw new \RuntimeException('Não foi possível arquivar o relatório de bens.');
        }
        $pedido->update(['status' => 'pronto', 'semaforo' => null, 'achados' => ['termometro' => $dados['termometro'], 'bens' => self::bensDaTela($dados),
            // Cada base consultada e a resposta dela: "nada" também é resposta.
            'fontes' => array_map(fn ($f) => ['nome' => (string) $f['fonte'], 'uf' => $f['uf'] ?? null, 'situacao' => $f['situacao'] ?? null], array_slice((array) $dados['fontes'], 0, 80))],
            'leitura_ia' => $dados['leitura']['texto'], 'arquivo_path' => $path, 'hash_doc' => $dados['hashDoc'],
            'paginas' => AnexosPdf::contar($bytes) ?: null, 'concluido_em' => now(), 'erro' => null]);
        MedicaoRelatorio::registrar($pedido, $inicioMedicao, $dados['leitura']);
        app(RetencaoRelatorio::class)->registrar($pedido);
        app(CoberturaRelatorio::class)->compensar($pedido);
        app(ExecutarRelatorioBens::class)->reconciliarUfs($pedido);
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
        $dados = app(LocalizacaoBensPdf::class)->preparar($dados);

        return [$this->renderComAnexos($dados), $dados];
    }

    /**
     * O que foi achado, em campos, para a tela do parceiro. Registro é indício: o vínculo só aparece quando a fonte diz.
     *
     * @return list<array<string, mixed>>
     */
    private static function bensDaTela(array $dados): array
    {
        $saida = array_map(fn ($b) => self::bemDaTela((array) $b, 'pessoa'), (array) ($dados['bens'] ?? []));
        foreach ((array) ($dados['basePropria'] ?? []) as $b) {
            $saida[] = self::bemDaTela((array) $b, 'antes');
        }
        foreach ((array) ($dados['empresas'] ?? []) as $e) {
            foreach ((array) ($e['bens'] ?? []) as $b) {
                $saida[] = self::bemDaTela((array) $b, 'empresa') + ['empresa' => (string) ($e['razao_social'] ?? $e['nome'] ?? '')];
            }
        }

        return array_slice($saida, 0, 200);
    }

    /** @return array<string, mixed> */
    public static function bemDaTela(array $b, string $de): array
    {
        return [
            'tipo' => $b['tipo'] ?? null, 'rotulo' => \App\Support\Bem::rotuloTipo($b['tipo'] ?? null),
            'matricula' => filled($m = $b['matricula'] ?? data_get($b, 'detalhes.matricula')) ? (string) $m : null,
            'identificador' => filled($b['identificador'] ?? null) ? (string) $b['identificador'] : null,
            'cartorio' => $b['cartorio'] ?? data_get($b, 'detalhes.cartorio'), 'municipio' => $b['municipio'] ?? null, 'uf' => $b['uf'] ?? null,
            'vinculo' => in_array($b['vinculo'] ?? null, [null, '', \App\Support\Bem::VINCULO_INDETERMINADO], true) ? null : (string) $b['vinculo'],
            'area_ha' => data_get($b, 'detalhes.area_ha'), 'endereco' => is_string($b['endereco'] ?? null) ? $b['endereco'] : null,
            'fonte' => \App\Support\NomeFonte::de((string) ($b['fonte'] ?? '')), 'consultado_em' => $b['consultado_em'] ?? null, 'de' => $de,
        ];
    }

    public function dados(RelatorioPedido $pedido): array
    {
        $comp = (array) $pedido->composicao;
        $empresas = (array) ($comp['empresas'] ?? []);
        $idsEmpresas = array_column($empresas, 'lote');
        $idsAlvo = array_values(array_diff($pedido->todosLotes(), $idsEmpresas, $pedido->lotesDa('expansao')));
        $dadosAlvo = GerarRelatorioJob::dadosDosLotes(array_merge($pedido->lotesDa('identificacao'), $pedido->lotesDa('principal')));
        $enderecosPrivados = [];
        $situacaoPrivada = LeitorResultados::NAO_CONSULTADA;
        if ($pedido->tipo_pessoa === 'PF' && ! data_get($comp, 'socio_anexo')) {
            $privada = $this->leitor->bloco($dadosAlvo, 'investigativa_cpf') ?? [];
            $situacaoPrivada = $this->leitor->situacao($dadosAlvo, 'investigativa_cpf');
            if (in_array($situacaoPrivada, [LeitorResultados::POSITIVA, LeitorResultados::NEGATIVA], true)) {
                foreach ((array) ($privada['enderecos'] ?? []) as $endereco) {
                    if (! is_string($endereco) || trim($endereco) === '') {
                        continue;
                    }
                    $chave = \App\Support\Mapas\EnderecoTexto::canonico($endereco) ?? mb_strtolower(trim($endereco));
                    $enderecosPrivados[$chave] = ['tipo' => 'endereco', 'endereco' => trim($endereco),
                        'origem' => 'Base própria · endereços', 'fonte' => 'investigativa_cpf',
                        'consultado_em' => $this->leitor->metaDe($dadosAlvo, 'investigativa_cpf')['em'] ?? null];
                }
            }
        }
        $oficiais = $this->bensDosLotes($idsAlvo, $pedido->documento);
        $base = (array) ($comp['base_propria'] ?? []);
        $vistos = [];
        foreach ($oficiais as &$bem) {
            $chave = BaseProprioBens::chave($bem);
            foreach ($base as $antigo) {
                if (BaseProprioBens::chave($antigo) === $chave) {
                    $bem['tambem_visto_em'] = $antigo['consultado_em'];
                    $vistos[$chave] = true;
                }
            }
        }
        unset($bem);
        $base = array_values(array_filter($base, fn ($b) => ! isset($vistos[BaseProprioBens::chave($b)])));
        $todosOficiais = $oficiais;
        foreach ($empresas as &$empresa) {
            $empresa['bens'] = $this->bensDosLotes([(int) $empresa['lote']], Documento::normalizar($empresa['cnpj'] ?? $empresa['documento']));
            $todosOficiais = array_merge($todosOficiais, $empresa['bens']);
            $respostaEmpresa = GerarRelatorioJob::dadosDosLotes([(int) $empresa['lote']]);
            $empresa['fontes'] = [];
            foreach ((array) config('relatorios.bens.fontes_empresas', []) as $chave) {
                $empresa['fontes'][] = ['fonte' => NomeFonte::de($chave), 'situacao' => $this->leitor->situacao($respostaEmpresa, $chave)];
            }
        }
        unset($empresa);
        $fontes = [];
        $completo = true;
        foreach (ConsultaLote::whereIn('id', array_merge($pedido->lotesDa('principal'), $pedido->lotesDa('identificacao')))->get() as $lote) {
            $dados = GerarRelatorioJob::dadosDosLotes([$lote->id]);
            foreach ((array) $lote->fontes_selecionadas as $chave) {
                $situacao = $this->leitor->situacao($dados, $chave);
                $uf = array_search($lote->id, (array) ($comp['lotes_ufs'] ?? []), true);
                $fontes[] = ['fonte' => NomeFonte::de($chave), 'chave' => $chave, 'uf' => $uf ?: null,
                    'situacao' => $situacao, 'texto' => $this->textoLegivel($this->leitor->statusTexto($dados, $chave)),
                    'em' => $this->leitor->metaDe($dados, $chave)['em'] ?? null];
                if (in_array($chave, ['pesquisa_previa_bens', 'spu_dados_imoveis', 'spu_certidao_imoveis', 'sigef_parcelas', 'inpi_marcas_titular', 'bcb_valores_receber'], true)
                    && ! in_array($situacao, [LeitorResultados::NEGATIVA, LeitorResultados::POSITIVA], true)) {
                    $completo = false;
                }
            }
            foreach ((array) ($dados['_fontes_excluidas'] ?? []) as $chave => $motivo) {
                $fontes[] = ['fonte' => NomeFonte::de($chave), 'chave' => $chave, 'uf' => null, 'situacao' => 'nao_consultada', 'texto' => is_array($motivo) ? ($motivo['motivo'] ?? 'Não consultada') : (string) $motivo];
                $completo = false;
            }
        }
        $naoConsultadas = (array) ($comp['nao_consultadas'] ?? []);
        foreach ((array) ($comp['indisponiveis'] ?? []) as $chave) {
            $naoConsultadas[$chave] = 'Fonte indisponível no momento do pedido.';
        }
        foreach ($naoConsultadas as $chave => $motivo) {
            $fontes[] = ['fonte' => NomeFonte::de($chave), 'chave' => $chave, 'uf' => null, 'situacao' => 'nao_consultada', 'texto' => $motivo];
        }
        foreach (['paginacao_alvo', 'paginacao_empresas'] as $grupo) {
            foreach ((array) ($comp[$grupo] ?? []) as $paginacao) {
                if (($paginacao['restantes'] ?? 0) > 0) {
                    $completo = false;
                }
            }
        }
        foreach (\App\Models\ConsultaResultado::whereIn('consulta_lote_id', $pedido->lotesDa('principal'))->get() as $resultado) {
            foreach (['sigef_parcelas', 'inpi_marcas_titular'] as $chave) {
                $bloco = (array) data_get($resultado->resultado_dados, $chave, []);
                if (! empty($bloco['truncado']) || ! empty($bloco['tem_mais'])) {
                    $completo = false;
                }
            }
        }
        if ($naoConsultadas !== []) {
            $completo = false;
        }
        $jucesp = (array) data_get($dadosAlvo, 'jucesp_nire_socio.empresas', []);
        $indiciosEmpresas = array_merge($empresas, array_values(array_filter((array) data_get($dadosAlvo, 'participacao_societaria.participacoes', []), fn ($e) => in_array(mb_strtoupper((string) ($e['situacao_cadastral'] ?? '')), ['ATIVA', '2', '02'], true))));
        foreach ($jucesp as $empresa) {
            if (mb_strtoupper((string) ($empresa['situacao_cadastral'] ?? $empresa['situacao'] ?? '')) === 'ATIVA') {
                $indiciosEmpresas[] = ['jucesp_ativa' => true];
            }
        }
        $termometro = $this->termometro->avaliar($todosOficiais, $base, $indiciosEmpresas, $completo);
        $nome = $pedido->dados_identificacao['nome'] ?? $pedido->nome_informado ?? 'Alvo';
        $fatos = ['tipo' => 'bens', 'alvo' => ['nome' => $nome], 'termometro' => $termometro,
            'fontes' => $fontes, 'ufs' => $pedido->ufs, 'base_propria' => count($base)];

        return ['comCapa' => false, 'pedido' => $pedido, 'nome' => $nome, 'documento' => Documento::formatar($pedido->documento),
            'termometro' => $termometro, 'bens' => $oficiais, 'basePropria' => $base, 'empresas' => $empresas,
            'enderecosPrivados' => array_values($enderecosPrivados),
            'situacaoBasePrivada' => $situacaoPrivada,
            'fontes' => $fontes, 'identificacao' => (array) $pedido->dados_identificacao,
            'jucesp' => $jucesp,
            'sociosAlvo' => $dadosAlvo['qsa'] ?? null,
            'vinculos' => (array) data_get($dadosAlvo, 'participacao_societaria.participacoes', []),
            'pgfn' => $this->leitor->bloco($dadosAlvo, 'pgfn_devedores') ?? [],
            'anexos' => $this->anexos($pedido),
            'anexosIncorporados' => AnexosPdf::disponivel(),
            'leitura' => $this->leitura->escrever($fatos, data_get($pedido->composicao, 'leitura_guardada')),
            'hashDoc' => PdfReport::hashDocumento('relatorio', $pedido->id, $pedido->documento),
            'emitidoEm' => \App\Support\HoraBr::agora(), 'marcaDagua' => false, 'marcaPdf' => \App\Support\Reports\MarcaPdf::de($pedido),
            'avisoBasePropria' => BaseProprioBens::AVISO];
    }

    /** Documentos da origem de todos os lotes, inclusive empresas e aprofundamentos. */
    private function anexos(RelatorioPedido $pedido): array
    {
        $anexos = [];
        $vistos = [];
        $percorrer = function (array $bloco, string $fonte = '') use (&$percorrer, &$anexos, &$vistos, $pedido): void {
            if (data_get($pedido->composicao, 'socio_anexo') !== null && in_array($fonte, ['investigativa_cpf', 'busca_cpf_por_nome'], true)) {
                return;
            }
            if (! AnexosPdf::daOrigem($bloco)) {
                return;
            }
            $relativo = $bloco['comprovante_arquivo'] ?? null;
            if (is_string($relativo) && $relativo !== '' && ! isset($vistos[$relativo])) {
                $vistos[$relativo] = true;
                $caminho = AnexosPdf::caminho($relativo, (int) $pedido->user_id);
                $anexos[] = [
                    'rotulo' => NomeFonte::de($fonte),
                    'caminho' => $caminho,
                    'paginas' => $caminho !== null ? AnexosPdf::paginas($caminho) : null,
                    'de' => null,
                    'ate' => null,
                ];
            }
            foreach ($bloco as $chave => $valor) {
                if (is_array($valor)) {
                    $percorrer($valor, $fonte === '' ? (string) $chave : $fonte);
                }
            }
        };
        $ids = array_unique(array_merge(
            $pedido->todosLotes(),
            $pedido->lotesDa('expansao'),
            array_column((array) data_get($pedido->composicao, 'empresas', []), 'lote'),
        ));
        foreach (ConsultaResultado::whereHas('lote', fn ($query) => $query->where('user_id', $pedido->user_id))->whereIn('consulta_lote_id', $ids)->orderBy('id')->get() as $resultado) {
            $percorrer((array) $resultado->resultado_dados);
        }

        return $anexos;
    }

    /** Duas passadas para o índice e o total incluírem os documentos originais. */
    public function renderComAnexos(array $dados): string
    {
        $anexaveis = array_filter($dados['anexos'], fn ($a) => $a['caminho'] !== null && $a['paginas'] !== null);
        if (! $dados['anexosIncorporados'] || $anexaveis === []) {
            return ParecerPdf::render('reports.relatorio.bens', $dados);
        }
        $extras = array_sum(array_column($anexaveis, 'paginas'));
        $numerar = function (int $principal) use (&$dados): void {
            $proxima = $principal + 1;
            foreach ($dados['anexos'] as &$anexo) {
                if ($anexo['caminho'] !== null && $anexo['paginas'] !== null) {
                    $anexo['de'] = $proxima;
                    $anexo['ate'] = $proxima + $anexo['paginas'] - 1;
                    $proxima = $anexo['ate'] + 1;
                }
            }
        };
        $numerar(999);
        $principal = ParecerPdf::render('reports.relatorio.bens', $dados, $extras);
        $numerar(AnexosPdf::contar($principal));
        $principal = ParecerPdf::render('reports.relatorio.bens', $dados, $extras);

        return AnexosPdf::juntar($principal, array_values(array_column($anexaveis, 'caminho')));
    }

    /**
     * O status cru da fonte é código de máquina (NAO_ENCONTRADO, INDETERMINADO) ou repete o
     * veredito (Negativa/Positiva) que a coluna Resultado já traduz — no PDF só entra frase.
     */
    private function textoLegivel(?string $texto): ?string
    {
        $texto = trim((string) $texto);
        if ($texto === '' || preg_match('/^[A-Z0-9_]+$/', $texto) || in_array(mb_strtolower($texto), ['positiva', 'negativa'], true)) {
            return null;
        }

        return $texto;
    }

    private function bensDosLotes(array $ids, string $documento): array
    {
        $bens = [];
        foreach (ConsultaResultado::whereIn('consulta_lote_id', $ids)->orderBy('id')->get() as $r) {
            foreach ($this->patrimonio->extrair((array) $r->resultado_dados, $documento) as $bem) {
                if (! in_array($bem['tipo'], ['imovel_matriculado', 'imovel_uniao', 'imovel_rural', 'marca', 'credito'], true)) {
                    continue;
                }
                $bem['origem'] = $bem['fonte'] === 'pesquisa_previa_bens' ? 'Registro de imóveis (pesquisa)' : 'Fonte oficial';
                $bem['consultado_em'] = $r->consultado_em?->toIso8601String();
                $bem['cartorio'] = data_get($bem, 'detalhes.cartorio');
                $bem['matricula'] = data_get($bem, 'detalhes.matricula');
                $bem['documento'] = $documento;
                $chave = BaseProprioBens::chave($bem);
                $bens[$chave] = isset($bens[$chave]) ? array_replace_recursive($bens[$chave], $bem) : $bem;
            }
        }

        return array_values($bens);
    }
}
