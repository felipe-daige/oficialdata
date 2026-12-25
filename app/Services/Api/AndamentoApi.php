<?php

namespace App\Services\Api;

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Models\RelatorioPedido;
use App\Services\Api\BuscaNacional\PainelBuscaNacional;
use App\Services\Patrimonio\PatrimonioService;
use App\Services\Relatorios\LeitorResultados;
use App\Services\Relatorios\MontarRelatorioBens;
use App\Services\Relatorios\TrilhaRelatorio;
use Illuminate\Support\Facades\Cache;

/**
 * O que já aconteceu num pedido ainda aberto, para o parceiro mostrar ao vivo (telas de processamento da Ficha do
 * Imóvel, 16/12/2026). Só o que de fato rodou: cada consulta com o estado dela, sem número de lote, sem caminho de
 * arquivo e sem dado da origem. Contrato em docs/plataforma/api/relatorios.md.
 */
class AndamentoApi
{
    private const MAX_CONSULTAS = 240;

    public function __construct(
        private TrilhaRelatorio $trilha,
        private LeitorResultados $leitor,
        private PainelBuscaNacional $painel,
        private PatrimonioService $patrimonio,
    ) {}

    /** @return array<string, mixed>|null */
    public function relatorio(RelatorioPedido $pedido): ?array
    {
        if (! $pedido->aberto()) {
            return null;
        }
        $t = $this->trilha->montar($pedido);
        $pessoas = $this->pessoasPorLote($pedido);
        $consultas = [];
        foreach ($t['etapas'] as $e) {
            foreach ($e['origens'] as $o) {
                $consultas[] = $this->consulta($o, $pessoas[(int) $o['lote']] ?? ['pessoa' => null, 'papel' => null]);
            }
        }
        if ($pedido->tipo === 'inquilino') {
            foreach ($this->trilha->doFiador($pedido) as $o) {
                $consultas[] = $this->consulta($o, $pessoas[(int) $o['lote']] ?? ['pessoa' => data_get($pedido->composicao, 'fiador.nome'), 'papel' => 'fiador']);
            }
        }
        $consultas = array_values(array_filter($consultas));

        return [
            'iniciado_em' => $t['iniciado_em'],
            'totais' => $t['totais'],
            'etapas' => array_map(fn ($e) => ['chave' => $e['chave'], 'rotulo' => $e['rotulo'], 'estado' => $e['estado'],
                'consultas' => count($e['origens']), 'respondidas' => count(array_filter($e['origens'], fn ($o) => $o['estado'] === 'recebida'))], $t['etapas']),
            'ufs' => $t['ufs'] === [] ? null : $t['ufs'],
            'consultas' => array_slice($consultas, 0, self::MAX_CONSULTAS),
        ];
    }

    /** @return array<string, mixed>|null uma consulta para o parceiro; nulo quando ela não se aplica ao documento */
    private function consulta(array $o, array $pessoa): ?array
    {
        if ($o['estado'] === 'nao_aplicada') {
            return null;
        }
        $grupo = $this->leitor->grupoDe((string) $o['chave']);

        return ['nome' => $o['nome'], 'sigla' => $o['sigla'] ?: null, 'uf' => $o['uf'], 'etapa' => $o['etapa'], 'grupo' => $grupo, 'tema' => LeitorResultados::temaDe($grupo),
            'estado' => self::estado((string) $o['estado']), 'achou' => (bool) $o['apontamento'], 'em' => $o['em']] + $pessoa;
    }

    /** @return array<string, mixed>|null */
    public function documento(ConsultaLote $lote): ?array
    {
        $base = ['iniciado_em' => $lote->created_at?->toIso8601String()];
        if (data_get($lote->resultado_resumo, 'documento_parceiro.pessoa') === true) {
            return $base + ['tribunais' => $this->tribunais($lote)];
        }
        if (($n = data_get($lote->resultado_resumo, 'documento_parceiro.nacional')) !== null) {
            return $base + ['ufs' => $this->ufsDaPesquisa((array) $n)];
        }

        return $base + ['cartorio' => $this->cartorio($lote)];
    }

    /** @return array<string, mixed> */
    public function leitura(MatriculaLeitura $leitura): array
    {
        return ['iniciado_em' => $leitura->created_at?->toIso8601String()];
    }

    /**
     * Cada tribunal ou órgão da consulta de pessoa. Serve ao pedido aberto e ao pronto.
     *
     * @return list<array{sigla: ?string, grau: ?string, esfera: string, ufs: list<string>, estado: string, n: int}>
     */
    public function tribunais(ConsultaLote $lote): array
    {
        $ler = fn () => array_map(fn (array $p) => [
            'sigla' => $p['sigla'] ?: (DocumentosPessoaApi::ROTULOS[$p['fonte']] ?? \App\Support\NomeFonte::de((string) $p['fonte'])), 'grau' => $p['grau'], 'esfera' => $p['esfera'], 'ufs' => $p['ufs'],
            'estado' => match ($p['estado']) {
                'processo' => 'achou', 'nada' => 'nada', 'inconclusivo' => 'conferir', 'pesquisando' => 'agora', 'fila' => 'fila', default => 'falhou',
            },
            'n' => $p['n'],
        ], $this->painel->pesquisas($this->comPlano($lote)));

        // Aberto, várias abas leem a cada poucos segundos; fechado, o lote não muda mais.
        return Cache::remember('api-andamento:tribunais:'.$lote->id, $lote->isFinalizado() || $lote->isErro() ? 600 : 3, $ler);
    }

    /**
     * O resultado em campos dos documentos que não são de pessoa nem de cartório com leitura: os imóveis da pesquisa
     * prévia (um estado ou o Brasil inteiro) e o veredito da certidão de IPTU. Nulo nos outros: o PDF é o resultado.
     *
     * @return array<string, mixed>|null
     */
    public function resultado(ConsultaLote $lote): ?array
    {
        $nacional = data_get($lote->resultado_resumo, 'documento_parceiro.nacional');
        $ids = $nacional !== null ? array_values(array_map('intval', (array) ($nacional['lotes'] ?? []))) : [(int) $lote->id];
        $bens = [];
        $ufs = [];
        $iptu = null;
        $cib = null;
        $mapa = null;
        foreach (ConsultaResultado::with(['cliente', 'participante'])->whereIn('consulta_lote_id', $ids)->get() as $r) {
            $dados = (array) $r->resultado_dados;
            if (is_array($dados['cib_imovel'] ?? null)) {
                $cib = self::cib($dados['cib_imovel']);
            }
            if (is_array($dados[DocumentosApi::MAPA] ?? null)) {
                $mapa = self::mapa($dados[DocumentosApi::MAPA]);
            }
            if (is_array($dados['cnd_imovel_municipal'] ?? null)) {
                $iptu = $this->leitor->situacao($dados, 'cnd_imovel_municipal');
            }
            if (! is_array($bloco = $dados['pesquisa_previa_bens'] ?? null)) {
                continue;
            }
            if (filled($uf = strtoupper((string) ($bloco['uf'] ?? data_get($dados, '_alvo_contexto.uf', ''))))) {
                $ufs[$uf] = ['cartorios' => (int) data_get($bloco, 'cobertura.cartorios_consultados', 0), 'situacao' => $this->leitor->situacao($dados, 'pesquisa_previa_bens')];
            }
            foreach ($this->patrimonio->extrair($dados, (string) (($r->cliente ?? $r->participante)?->documento ?? '')) as $bem) {
                if ($bem['tipo'] === 'imovel_matriculado') {
                    $bens[] = MontarRelatorioBens::bemDaTela($bem + ['consultado_em' => $r->consultado_em?->toIso8601String()], 'pessoa');
                }
            }
        }

        if ($cib !== null) {
            return $cib;
        }
        if ($mapa !== null) {
            return $mapa;
        }

        return $ufs !== [] ? ['bens' => array_slice($bens, 0, 200), 'ufs' => $ufs] : ($iptu !== null ? ['situacao' => $iptu] : null);
    }

    /**
     * O cadastro do CIB como o parceiro mostra: os campos do bloco da fonte, ou `encontrado: false` com a frase.
     * Área ausente é "não informada" (a prefeitura manda 0 para apartamento) e sai `null`, nunca 0.
     *
     * @return array<string, mixed>
     */
    public static function cib(array $bloco): array
    {
        $aviso = \App\Services\Consultas\Fontes\Advocacia\CibImovelFonte::AVISO_DONO;
        if (($bloco['status_consulta'] ?? null) !== 'SUCESSO') {
            return ['encontrado' => false, 'mensagem' => (string) ($bloco['mensagem'] ?? 'Nenhum CIB foi localizado para este imóvel.'), 'aviso_dono' => $aviso];
        }
        $campos = ['cib', 'situacao', 'inscricao_imobiliaria', 'municipio', 'uf', 'ibge', 'endereco', 'cep', 'tipo_imovel', 'tipologia',
            'ano_construcao', 'area_terreno', 'area_construida', 'area_privativa', 'area_comum', 'fracao_ideal', 'origem_dados'];

        return ['encontrado' => true] + array_combine($campos, array_map(fn ($c) => $bloco[$c] ?? null, $campos))
            + ['aviso_dono' => $aviso, 'consultado_em' => $bloco['consultado_em'] ?? null];
    }

    /**
     * O mapa da propriedade como o parceiro mostra: uma frase por tema (`resumo` da fonte, na ordem dela) e a área.
     * O detalhe (feições, operações de crédito, pessoas) fica no PDF: o CPF de terceiros não sai em campo.
     *
     * @return array<string, mixed>
     */
    public static function mapa(array $bloco): array
    {
        $imovel = (array) ($bloco['imovel'] ?? []);
        $car = $bloco['identificadores']['car'] ?? $imovel['car'] ?? null;
        $prodes = (array) data_get($bloco, 'temas.prodes.feicoes', []);
        $pessoas = (array) ($bloco['pessoas'] ?? []);

        return [
            'car' => $car,
            'uf' => is_string($car) ? substr($car, 0, 2) : null,
            'municipio' => $imovel['municipio'] ?? null,
            'area_ha' => $imovel['area_sicar_ha'] ?? $imovel['area_calculada_ha'] ?? null,
            'parcial' => (bool) ($bloco['parcial'] ?? false),
            'resumo' => array_map(fn ($tema, $texto) => ['tema' => (string) $tema, 'texto' => (string) $texto],
                array_keys((array) ($bloco['resumo'] ?? [])), array_values((array) ($bloco['resumo'] ?? []))),
            // Desenho e números da tela do parceiro (25/12/2026): o contorno do CAR, as manchas de desmatamento depois
            // do marco de 22/07/2008 (PRODES 2009 em diante) e cada tema com os registros, sem a geometria deles.
            'contorno' => self::anel($imovel['geometria'] ?? null),
            'manchas' => array_values(array_filter(array_map(
                fn ($f) => (int) ($f['ano'] ?? 0) >= 2009 ? self::anel($f['geometria'] ?? null) : null, array_slice($prodes, 0, 40)))),
            'resolucao_ha' => $imovel['resolucao_estimativa_ha'] ?? null,
            'temas' => self::comCartorio(array_map(fn ($t) => array_diff_key((array) $t, ['feicoes' => 1, 'camadas_selecionadas' => 1, 'reserva' => 1])
                + ['itens' => array_map(fn ($f) => array_diff_key((array) $f, ['geometria' => 1]), array_slice((array) ($t['feicoes'] ?? []), 0, 50))],
                array_intersect_key((array) ($bloco['temas'] ?? []), \App\Services\Consultas\Geo\ConsultaMapaRural::TEMAS))),
            'pessoas' => $pessoas === [] ? null : ['total' => (int) ($pessoas['total'] ?? 0), 'faltantes' => (array) ($pessoas['faltantes'] ?? []),
                'lista' => array_slice((array) ($pessoas['lista'] ?? []), 0, 20)],
            'consultado_em' => $bloco['consultado_em'] ?? null,
        ];
    }

    /**
     * Cada parcela do SIGEF ganha `cartorio` (nome, cidade, UF e número para o pedido de matrícula) pelo CNS, uma consulta
     * por CNS (25/12/2026). Sem resposta da CNJ, a parcela segue só com o CNS.
     */
    private static function comCartorio(array $temas): array
    {
        $resolvidos = [];
        foreach ($temas['sigef']['itens'] ?? [] as $i => $parcela) {
            $cns = (string) ($parcela['cns'] ?? '');
            if ($cns !== '') {
                if (! array_key_exists($cns, $resolvidos)) {
                    $resolvidos[$cns] = app(\App\Services\Consultas\Cartorio\ServentiaPorCns::class)->resolver($cns);
                }
                $temas['sigef']['itens'][$i]['cartorio'] = $resolvidos[$cns];
            }
        }

        return $temas;
    }

    /**
     * O anel externo da maior parte de um Polygon/MultiPolygon, em [lon, lat] com 5 casas (~1 m).
     *
     * @return list<array{0: float, 1: float}>|null
     */
    private static function anel(mixed $geo): ?array
    {
        $partes = match ($geo['type'] ?? null) {
            'Polygon' => [$geo['coordinates'] ?? []],
            'MultiPolygon' => $geo['coordinates'] ?? [],
            default => [],
        };
        $anel = collect($partes)->map(fn ($p) => (array) ($p[0] ?? []))->sortByDesc(fn ($a) => count($a))->first() ?? [];
        $pontos = [];
        foreach ($anel as $p) {
            if (is_numeric($p[0] ?? null) && is_numeric($p[1] ?? null)) {
                $pontos[] = [round((float) $p[0], 5), round((float) $p[1], 5)];
            }
        }

        return count($pontos) >= 4 ? $pontos : null;
    }

    /** A consulta avulsa não grava o plano da busca nacional: monta em memória, sem salvar. */
    private function comPlano(ConsultaLote $lote): ConsultaLote
    {
        if (isset($lote->resultado_resumo['busca_nacional'])) {
            return $lote;
        }
        $copia = clone $lote;
        $copia->resultado_resumo = (array) $lote->resultado_resumo
            + ['busca_nacional' => ['fontes' => (array) (data_get($lote->resultado_resumo, 'documento_parceiro.chaves') ?? $lote->fontes_selecionadas)]];

        return $copia;
    }

    /** @return array<string, array{estado: string}> */
    private function ufsDaPesquisa(array $n): array
    {
        $saida = [];
        $lotes = ConsultaLote::whereIn('id', array_map('intval', array_values((array) ($n['lotes'] ?? []))))->get()->keyBy('id');
        foreach (array_keys((array) ($n['ufs'] ?? [])) as $uf) {
            $lote = $lotes->get((int) ($n['lotes'][$uf] ?? 0));
            $saida[$uf] = ['estado' => match (true) {
                isset($n['falhas'][$uf]) || $lote?->isErro() => 'falhou',
                $lote === null => 'fila',
                $lote->isFinalizado() => 'feita',
                default => 'agora',
            }];
        }

        return $saida;
    }

    /**
     * O caminho de um documento do cartório: pedido, aceito pela central (com o número dela) e em preparo.
     *
     * @return array{pedido_em: ?string, aceito_em: ?string, numero: ?string}
     */
    private function cartorio(ConsultaLote $lote): array
    {
        $p = CertidaoPedido::where('consulta_lote_id', $lote->id)->latest('id')->first();
        $numero = data_get($p?->correlacao, 'numero_pedido');

        return [
            'pedido_em' => $lote->created_at?->toIso8601String(),
            'aceito_em' => $numero === null ? null
                : (($em = data_get($p->correlacao, 'certidao_protocolo_confirmado_em')) ? (string) $em : ($p->solicitado_em ?? $p->updated_at)?->toIso8601String()),
            'numero' => is_scalar($numero) ? (string) $numero : null,
        ];
    }

    /** @return array<int, array{pessoa: ?string, papel: ?string}> */
    private function pessoasPorLote(RelatorioPedido $pedido): array
    {
        $saida = [];
        foreach ((array) data_get($pedido->composicao, 'pessoas', []) as $p) {
            foreach ((array) ($p['lotes'] ?? []) as $lote) {
                $saida[(int) $lote] = ['pessoa' => filled($p['nome'] ?? null) ? (string) $p['nome'] : null, 'papel' => $p['papel'] ?? null];
            }
        }
        foreach ((array) data_get($pedido->composicao, 'prefeitura_lotes.lotes', []) as $lote) {
            $saida[(int) $lote] = ['pessoa' => null, 'papel' => 'prefeitura'];
        }
        foreach ((array) data_get($pedido->composicao, 'fiador.pessoas', []) as $p) {
            foreach ((array) ($p['lotes'] ?? []) as $lote) {
                $saida[(int) $lote] ??= ['pessoa' => filled($p['nome'] ?? null) ? (string) $p['nome'] : null, 'papel' => $p['papel'] ?? 'fiador'];
            }
        }

        return $saida;
    }

    private static function estado(string $estado): string
    {
        return match ($estado) {
            'recebida' => 'feita',
            'falha' => 'falhou',
            'processando', 'aguardando_retorno', 'em_emissao' => 'agora',
            default => 'fila',
        };
    }
}
