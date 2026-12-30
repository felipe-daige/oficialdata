<?php

namespace App\Services\Investigacao;

use App\Models\CertidaoPedido;
use App\Models\ConsultaResultado;
use App\Models\Investigacao;
use App\Models\PesquisaPreviaPedido;
use App\Services\Investigacao\Cruzamento\EnderecoMaisProvavel;
use App\Support\Bem;
use App\Support\Documento;
use App\Support\HoraBr;
use App\Support\NomeFonte;
use App\Support\Pdf\ResultadoFonte;
use App\Support\Pdf\TextoComprovante;
use App\Support\TextoOficial;
use App\Support\Veiculo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * A leitura do Dossiê do Caso no formato da tela do Resumo do Caso. Só formata o que
 * {@see DossieCaso::leitura()} já leu, com textos breves na tela e inteiros na gaveta: não consulta origem, não cobra e não cria arquivo.
 */
final class LeituraDoCaso
{
    /** Tipo da conclusão => título. */
    private const CONCLUSOES = [
        'cobrar' => 'O Que Dá Para Cobrar', 'citar' => 'Onde Citar', 'risco' => 'Risco do Negócio',
        'achamos' => 'O Que Achamos', 'comece' => 'Comece Por Aqui',
    ];

    /** Estados em que a fonte de fato respondeu. */
    private const RESPONDIDOS = ['Consta', 'Nada Consta', 'Encontrado', 'Não Encontrado'];

    /** Papéis que a origem publica e que não são o de réu; fora desta lista e da de réu, o papel é desconhecido. */
    private const PAPEIS_QUE_NAO_SAO_REU = ['autor', 'autora', 'ativo', 'exequente', 'requerente', 'reclamante', 'promovente',
        'impetrante', 'credor', 'terceiro', 'interessado', 'interessada', 'testemunha', 'advogado'];

    public function __construct(
        private DossieCaso $dossie,
        private EnderecoMaisProvavel $enderecos,
        private RastroDoCaso $rastro,
    ) {}

    /**
     * A leitura no formato da tela do Resumo do Caso (chave `leitura` do JSON).
     *
     * `leitura.rastro` lista `{tipo, titulo, meta, quem, quando, prova, selo}` em ordem decrescente.
     * `tipo`: consulta, pessoa_entrou, pessoa_saiu, anotacao, dossie, matricula_lida ou caso_criado.
     * A resposta de ligações informa `pistas[].indicio` e os apoios por pessoa.
     * `provas` informa o lote que abre cada resultado citado e o documento a que pertence.
     * Cada item de `bens` traz `livre` (provado sem ônus ou restrição) e `matricula_lida`.
     *
     * @param  ?string  $vistoEm  ISO da visita anterior de quem lê; null = nada é novo.
     * @param  ?array{centavos:int, por:int, em:string}  $valorDivida
     * @return array<string,mixed>
     */
    public function resumo(Investigacao $caso, ?string $vistoEm = null, ?array $valorDivida = null): array
    {
        $pecas = $this->dossie->leitura($caso, inteira: true);
        ['motivo' => $motivo, 'motivoTexto' => $motivoTexto, 'raiz' => $raiz, 'blocos' => $blocos, 'bens' => $bens] = $pecas;
        $doDevedor = $blocos[$raiz['documento']] ?? [];
        $falharam = $pecas['semBloco'][$raiz['documento']] ?? [];
        $tipo = $doDevedor === [] && $falharam === [] ? 'comece' : match ($motivo) {
            'Cobrança de Dívida' => 'cobrar',
            'Localizar Parte de Processo' => 'citar',
            'Análise de Risco' => 'risco',
            default => 'achamos',
        };

        $doMotivo = $motivo !== null ? DossieCaso::MOTIVOS[$motivo][1] : $pecas['familias'];
        $pergunta = fn (string $familia) => $this->pergunta($familia, $pecas, $vistoEm);

        return self::semTravessao(self::comProvas([
            'motivo' => $motivo ?? ($motivoTexto !== '' ? 'Outro Motivo' : 'Sem Motivo'),
            'motivo_livre' => $motivo === null && $motivoTexto !== '' ? $motivoTexto : null,
            'papel' => $pecas['papelRaiz'],
            'raiz' => ['nome' => $raiz['nome'], 'documento' => $raiz['documento'],
                'documento_formatado' => (string) Documento::formatar($raiz['documento']), 'tipo' => $raiz['tipo']],
            'pessoas' => count($pecas['pessoas']),
            'ultima_consulta' => $this->dossie->ultimaConsulta($blocos, 'd/m/Y H:i'),
            'consultas' => array_sum(array_map('count', $blocos)),
            'valor_divida' => $valorDivida,
            'conclusao' => [
                'tipo' => $tipo,
                'titulo' => self::CONCLUSOES[$tipo],
                'numeros' => match ($tipo) {
                    'cobrar' => $this->numerosDaCobranca($pecas, $valorDivida),
                    'citar' => $this->numerosDaCitacao($raiz, $doDevedor, $falharam),
                    'risco' => $this->numerosDoRisco($doDevedor, $falharam),
                    default => [],
                },
                'itens' => $tipo === 'comece' ? [] : array_map(self::itemConclusao(...), $pecas['atencao']),
            ],
            'perguntas' => array_map($pergunta, $doMotivo),
            'mais_perguntas' => array_map($pergunta, array_values(array_diff(array_keys(DossieCaso::FAMILIAS), $doMotivo))),
            'linha' => ['eventos' => array_map(fn ($e) => self::evento($e, compacto: true), $pecas['linha']), 'total' => count($pecas['fatosDaLinha'])],
            'esperando' => $this->esperando((int) $caso->user_id, $pecas['pessoas']),
            'rastro' => array_map(self::registro(...), $this->rastro->ler($caso, $pecas, $vistoEm)),
            'bens' => $this->bensDaTela($bens['lista'], $pecas['pessoas'], $blocos),
            'sisbajud' => $motivo === 'Cobrança de Dívida',
        ], $blocos));
    }

    /** @return array{eventos: list<array<string,mixed>>, total: int, provas: array<int,array>} Todos os fatos, sem o corte do PDF. */
    public function linhaInteira(Investigacao $caso): array
    {
        $pecas = $this->dossie->leitura($caso, inteira: true);
        $eventos = array_map(self::evento(...), $pecas['fatosDaLinha']);

        return self::semTravessao(self::comProvas(['eventos' => $eventos, 'total' => count($eventos)], $pecas['blocos']));
    }

    /** Por resultado citado numa prova, o lote que o abre no Estúdio e de quem ele é. */
    private static function comProvas(array $dados, array $blocos): array
    {
        $citados = [];
        array_walk_recursive($dados, function ($valor, $chave) use (&$citados) {
            if ($chave === 'prova' && $valor !== null) {
                $citados[(int) $valor] = true;
            }
        });
        $donos = [];
        foreach ($blocos as $documento => $daPessoa) {
            foreach ($daPessoa as $item) {
                $donos[$item['resultado']] = (string) $documento;
            }
        }
        $resultados = ConsultaResultado::query()->whereIn('id', array_keys($citados))
            ->get(['id', 'consulta_lote_id', 'consultado_em', 'created_at'])->keyBy('id');
        $dados['provas'] = $resultados->map(fn ($r) => ['lote' => $r->consulta_lote_id, 'documento' => $donos[$r->id] ?? null])->all();

        // Com prova, a fonte do bem é a do resultado que se abre: matrícula e bem de outra pessoa não estão nas perguntas.
        foreach ($dados['bens'] ?? [] as $grupo => $bens) {
            foreach ($bens as $i => $bem) {
                [$id, $fonte] = explode(':', (string) $bem['prova'], 2) + [1 => ''];
                if ($r = $resultados->get((int) $id)) {
                    $dados['bens'][$grupo][$i]['fonte'] = NomeFonte::de($fonte);
                    $dados['bens'][$grupo][$i]['fonte_curta'] = self::fonteCurta($fonte);
                    $dados['bens'][$grupo][$i]['data'] = HoraBr::de($r->consultado_em ?? $r->created_at, 'd/m/Y');
                }
            }
        }

        return $dados;
    }

    /** No catálogo, o nome de venda também descreve a cobertura. A meta identifica apenas a origem. */
    private static function fonteCurta(string $chave): string
    {
        $nome = NomeFonte::de($chave);
        if (preg_match('/^(TJ[A-Z]{2,3}|TR[FT]\s*\d+)\b/', $nome, $m)) {
            return $m[1];
        }

        return match ($chave) {
            'cadastro_quod' => 'Bureau de Crédito',
            'pesquisa_previa_bens' => 'Pesquisa de Imóveis',
            'registradores_matricula' => 'Matrícula',
            'participacao_societaria', 'cadastro' => 'Receita Federal',
            'protestos', 'protesto_nacional' => 'Protestos Nacionais',
            'busca_processual_nacional' => 'Busca Nacional',
            'historico_veicular' => 'Histórico Veicular',
            'confirmacao_veicular' => 'Propriedade Veicular',
            'sigef_parcelas' => 'Parcelas do SIGEF',
            'pgfn_devedores' => 'Dívida Ativa da União',
            'renda_presumida' => 'Renda Presumida',
            'pge_sp_divida_ativa' => 'PGE-SP',
            'credito_score_pf', 'credito_score_pj' => 'Score de Crédito',
            'serasa' => 'Serasa',
            'cnd_federal' => 'CND Federal',
            'cndt' => 'CNDT',
            default => mb_strlen($nome) <= 22 ? TextoOficial::nomeProprio(mb_strtoupper($nome)) ?? $nome
                : (DossieCaso::FAMILIAS[DossieCaso::familia($chave)][0] ?? 'Consulta'),
        };
    }

    private static function registro(array $q): array
    {
        if ($q['tipo'] === 'consulta') {
            $q['titulo_curto'] = self::fonteCurta(explode(':', $q['prova'], 2)[1]);
        }
        if ($q['quem']) {
            $nomes = explode(' ', $q['quem']);
            $autor = $nomes[0].' '.end($nomes);
            $q['autor'] = match (true) {
                count($nomes) > 1 && mb_strlen($autor) <= 16 => $autor,
                mb_strlen($nomes[0]) <= 16 => $nomes[0],
                default => mb_substr($nomes[0], 0, 1).'.',
            };
        }
        if (isset($q['detalhe'])) {
            $q['detalhe_curto'] = self::detalheCurto($q['detalhe']);
            if ($q['detalhe_curto'] === '') {
                $q['detalhe_curto'] = match (true) {
                    isset($q['selo']['estado']) => $q['selo']['estado'],
                    $q['meta'] && mb_strlen($q['meta']) <= 38 => $q['meta'],
                    default => 'Ver Registro',
                };
            }
        }

        return $q;
    }

    /** Cada parcela é uma informação completa. Data, valor e número de processo são indivisíveis. */
    private static function detalheCurto(string $texto): string
    {
        $texto = preg_replace('/^(\d+ protestos?), o Mais Recente em (\d{2}\/\d{2}\/\d{4}).*/iu', '$1, em $2', $texto);
        if (preg_match('/^(TJ[A-Z]{2,3}|TR[FT]\s*\d+)\b/', $texto, $tribunal)) {
            return $tribunal[1];
        }
        $partes = preg_split('/,\s+|\.\s+/u', $texto);
        $linha = '';
        foreach ($partes as $parte) {
            $candidato = $linha === '' ? $parte : $linha.', '.$parte;
            if (mb_strlen($candidato) > 38) {
                break;
            }
            $linha = $candidato;
        }

        return TextoOficial::nomeProprio(mb_strtoupper($linha)) ?? '';
    }

    private static function itemConclusao(array $a): array
    {
        $detalhe = $a['detalhe_resumo'] ?? $a['detalhe'];
        $titulo = $a['titulo_resumo'];
        $selo = $a['selo'];
        if ($selo && (mb_stripos(' '.$titulo.' ', ' '.$selo.' ') !== false || $titulo === 'Protesto Registrado')) {
            $selo = null;
        }

        return [
            'icone' => $a['icone'], 'titulo' => $titulo, 'titulo_completo' => $a['titulo'],
            'detalhe' => self::detalheCurto($detalhe), 'detalhe_completo' => $a['detalhe'],
            'selo' => $selo, 'tom' => $a['tom'], 'prova' => $a['anexo'],
        ];
    }

    private static function evento(array $e, bool $compacto = false): array
    {
        $evento = ['data' => $e['data'], 'titulo' => $e['titulo'], 'fonte' => $e['detalhe'],
            'tom' => $e['cor'], 'marca' => $e['marca'], 'prova' => $e['anexo']];

        if (! $compacto) {
            return $evento;
        }

        $fonte = explode(', ', $e['detalhe'])[0];
        if (preg_match('/^(\\d+º) (Registro de Imóveis|Tabelião|Tabelionato)/iu', $fonte, $m)) {
            $fonte = $m[1].' '.$m[2];
        }
        if (mb_strlen($fonte) > 22 || $fonte === '') {
            $chave = explode(':', (string) $e['anexo'], 2)[1] ?? null;
            $fonte = $chave ? self::fonteCurta($chave) : 'Cartório';
        }

        return array_replace($evento, ['titulo' => $e['titulo_resumo'], 'titulo_completo' => $e['titulo'],
            'fonte' => $fonte, 'fonte_completa' => $e['detalhe']]);
    }

    /** Uma pergunta da tela: a resposta, de onde veio e o que a busca não cobriu. */
    private function pergunta(string $familia, array $pecas, ?string $vistoEm): array
    {
        $raiz = $pecas['raiz'];
        $blocos = $pecas['blocos'][$raiz['documento']] ?? [];
        $semBloco = $pecas['semBloco'][$raiz['documento']] ?? [];
        $r = $this->dossie->resposta($familia, $raiz, $blocos, $pecas['bens'], $pecas['transferencias'], $semBloco);
        $daFamilia = array_filter($blocos, fn ($chave) => DossieCaso::familia($chave) === $familia, ARRAY_FILTER_USE_KEY);
        $consultas = collect($daFamilia)->map(fn ($item, $chave) => [
            'fonte' => $chave, 'nome' => NomeFonte::de($chave), 'nome_curto' => self::fonteCurta($chave),
            'estado' => CreditoEstudio::ehFonte($chave) && $r['anexo'] === $item['resultado'].':'.$chave
                ? $r['selo'] : ResultadoFonte::de($chave, $item['bloco'])->estado,
            'data' => HoraBr::de($item['consultado_em'], 'd/m/Y'), 'prova' => $item['resultado'].':'.$chave,
        ])->sortBy(fn ($c) => DossieCaso::GRAVIDADE[$c['estado']] ?? PHP_INT_MAX)->values();
        foreach (array_filter($semBloco, fn ($fonte) => DossieCaso::familia($fonte) === $familia) as $fonte) {
            $consultas->push(['fonte' => $fonte, 'nome' => NomeFonte::de($fonte), 'nome_curto' => self::fonteCurta($fonte), 'estado' => 'Fora do Ar',
                'data' => null, 'prova' => null]);
        }
        $principal = $r['anexo'] === null ? null : $consultas->firstWhere('prova', $r['anexo']);

        $visto = $vistoEm === null ? null : CarbonImmutable::parse($vistoEm);
        // O banco guarda UTC sem fuso.
        $novo = $visto !== null && collect($daFamilia)->contains(fn ($i) => CarbonImmutable::parse($i['consultado_em'], 'UTC')->greaterThan($visto));

        $lacunas = collect($pecas['lacunas'])->where('familia', $familia);
        $alcance = $lacunas->firstWhere(fn ($l) => isset($l['alcance']))['alcance'] ?? null;
        if ($alcance === null && $l = $lacunas->first()) {
            $alcance = (isset($l['nome']) ? $l['nome'] : $l['titulo']).'. '.$l['detalhe'];
        }

        $texto = $this->textoDaPergunta($familia, $r, $daFamilia, $pecas['bens'], $raiz['documento']);

        return [
            'familia' => $familia, 'pergunta' => $r['pergunta'], 'icone' => $r['icone'], 'respondida' => $daFamilia !== [],
            'sem_resposta' => $r['sem_resposta'], 'selo' => $r['selo'], 'tom' => $r['tom'],
            'fonte' => $principal['nome_curto'] ?? null, 'consultado_em' => $principal['data'] ?? null,
            'indicio' => (bool) $r['comercial'], 'novo' => $novo,
            'alcance' => $alcance === null ? null : ['texto' => $alcance, 'familia' => $familia],
            'prova' => $r['anexo'], 'consultas' => $consultas->all(),
        ] + $texto;
    }

    /** Os agregados ocupam a linha. Os nomes e o texto de origem ficam disponíveis na pergunta. */
    private function textoDaPergunta(string $familia, array $resposta, array $blocos, array $bens, string $documento): array
    {
        $inteiro = array_intersect_key($resposta, ['fato' => true, 'detalhe' => true]);
        $texto = $inteiro;
        if ($n = $resposta['sem_resposta']) {
            $aviso = DossieCaso::quantos($n, 'Fonte Sem Resposta', 'Fontes Sem Resposta').'. ';
            if (str_starts_with($texto['detalhe'], $aviso)) {
                $texto['detalhe'] = substr($texto['detalhe'], strlen($aviso));
            }
            if ($resposta['selo'] === 'Sem Resposta') {
                $texto['fato'] = DossieCaso::quantos($n, 'Fonte', 'Fontes');
            }
        }
        $nomes = [];
        if ($familia === 'vinculos') {
            $participacoes = (array) ($blocos['participacao_societaria']['bloco']['participacoes'] ?? []);
            foreach ($participacoes as $empresa) {
                $empresa = (array) $empresa;
                $nome = $empresa['razao_social'] ?? $empresa['nome'] ?? $empresa['empresa'] ?? null;
                if (is_string($nome) && ($formatado = TextoOficial::nomeEntidade($nome, 'PJ'))) {
                    $nomes[] = $formatado;
                }
            }
            if ($nomes !== []) {
                $texto['detalhe'] = '';
            }
        } elseif ($familia === 'processos' && $resposta['selo'] !== 'Sem Resposta') {
            $respondidos = array_filter($blocos, fn ($item, $fonte) => in_array(ResultadoFonte::de($fonte, $item['bloco'])->estado, self::RESPONDIDOS, true), ARRAY_FILTER_USE_BOTH);
            $reus = $this->numeroComoReu($respondidos, 0);
            if ($reus['tom'] === 'restricao') {
                $n = $reus['valor'];
                $processos = $n.($n === '1' ? ' Processo' : ' Processos');
                $texto = ['fato' => $processos.' Como Réu',
                    'detalhe' => $processos === $inteiro['fato'] ? '' : $inteiro['fato'].' no Total'];
            }
        } elseif ($familia === 'bens' && $resposta['selo'] !== 'Sem Resposta' && $bens['imoveis'] && $bens['veiculos']) {
            $texto['fato'] = DossieCaso::quantos($bens['imoveis'], 'Imóvel', 'Imóveis').', '.DossieCaso::quantos($bens['veiculos'], 'Veículo', 'Veículos');
        }

        $fato = $texto['fato'];
        if ($familia === 'localizar' && $resposta['selo'] === 'Localizado') {
            $principal = $this->enderecoDoCaso($blocos, $documento)['principal'] ?? null;
            $texto['fato'] = self::localDoEndereco($principal['campos'] ?? []);
            $inteiro['fato'] = $principal['endereco'] ?? $fato;
        } elseif ($familia !== 'credito' && mb_strlen($fato) > 30) {
            $texto['fato'] = match ($familia) {
                'dividas' => str_contains($fato, 'Dívida Ativa') ? 'Dívida Ativa' : 'Protesto Registrado',
                'rural' => $resposta['selo'] === 'Encontrado' ? 'Imóveis Rurais' : $resposta['selo'],
                default => $resposta['selo'],
            };
            $texto['detalhe'] = mb_strlen($fato) <= 38 ? $fato : $texto['detalhe'];
        }
        if ($familia !== 'credito') {
            if ($familia !== 'localizar') {
                $texto['fato'] = TextoOficial::nomeProprio(mb_strtoupper($texto['fato'])) ?? $texto['fato'];
            }
            $texto['detalhe'] = self::detalheCurto($texto['detalhe']);
        }
        foreach ($inteiro as $campo => $valor) {
            if ($valor !== $texto[$campo]) {
                $texto[$campo.'_completo'] = $valor;
            }
        }

        return $nomes === [] ? $texto : $texto + ['nomes' => array_values(array_unique($nomes))];
    }

    private static function numero(string $rotulo, string $valor, string $tom = 'neutro', ?string $acao = null,
        ?string $curto = null, ?string $apoio = null): array
    {
        $numero = compact('rotulo', 'valor', 'tom', 'acao');
        if ($curto !== null && $curto !== $valor) {
            $numero['valor_completo'] = $valor;
            $numero['valor'] = $curto;
        }
        if ($apoio !== null) {
            $numero['apoio'] = $apoio;
        }

        return $numero;
    }

    private static function numeroEmReais(string $rotulo, int $centavos, string $tom = 'neutro', ?string $acao = null): array
    {
        return self::numero($rotulo, 'R$ '.number_format($centavos / 100, 2, ',', '.'), $tom, $acao);
    }

    private function numerosDaCobranca(array $pecas, ?array $valorDivida): array
    {
        $lista = collect($pecas['bens']['lista']);
        $imoveis = $lista->where('livre', true)->where('tipo', 'imovel')->count();
        $veiculos = $lista->where('livre', true)->where('tipo', 'veiculo')->count();
        $livres = implode(', ', array_filter([$imoveis ? DossieCaso::quantos($imoveis, 'Imóvel', 'Imóveis') : null,
            $veiculos ? DossieCaso::quantos($veiculos, 'Veículo', 'Veículos') : null]));
        $numeros = [
            $valorDivida ? self::numeroEmReais('Dívida a Recuperar', $valorDivida['centavos'], acao: 'valor_divida')
                : self::numero('Dívida a Recuperar', 'Informar', acao: 'valor_divida'),
            self::numero('Bem Livre Achado', $livres ?: 'Nenhum Até Agora', $livres ? 'ok' : 'restricao',
                curto: match (true) {
                    $livres === '' => 'Nenhum',
                    $imoveis && $veiculos => DossieCaso::quantos($imoveis + $veiculos, 'Bem Livre', 'Bens Livres'),
                    default => null,
                }),
        ];

        $gravados = $pecas['matriculas']->unique('imovel')->filter(fn ($m) => $m['dono'] && ! empty($m['leitura']['onus_vigentes']));
        $tipos = $gravados->flatMap(fn ($m) => array_column((array) $m['leitura']['onus_vigentes'], 'tipo'))->unique()->values();
        $restritos = $lista->filter(fn ($b) => $b['tipo'] === 'veiculo' && $b['grupo'] === 'em_nome' && ($b['restricao'] ?? '') !== '')->count();
        $saidos = $pecas['bens']['saiu'];
        $imoveisComOnus = $gravados->count();
        $onus = $tipos->count() === 1 ? DossieCaso::nomeDoOnus((string) $tipos[0]) : 'Ônus';
        $disputa = [];
        if ($imoveisComOnus) {
            $disputa[] = DossieCaso::quantos($imoveisComOnus, 'imóvel', 'imóveis').' com '.mb_strtolower($onus);
        }
        if ($restritos) {
            $disputa[] = DossieCaso::quantos($restritos, 'veículo', 'veículos').' com restrição';
        }
        if ($saidos) {
            $disputa[] = ($disputa ? number_format($saidos, 0, ',', '.').' ' : DossieCaso::quantos($saidos, 'bem', 'bens').' ').($saidos === 1 ? 'que saiu' : 'que saíram').' do nome dele';
        }
        if ($disputa) {
            $curto = match (true) {
                count($disputa) > 1 => DossieCaso::quantos($imoveisComOnus + $restritos + $saidos, 'Ocorrência', 'Ocorrências'),
                $imoveisComOnus > 0 => $imoveisComOnus.' com '.(mb_strlen($onus) <= 10 ? $onus : 'Ônus'),
                $restritos > 0 => $restritos.' com Restrição',
                default => DossieCaso::quantos($saidos, 'Transferido', 'Transferidos'),
            };
            $ultimo = array_pop($disputa);
            $numeros[] = self::numero('Em Disputa', $disputa ? implode(', ', $disputa).' e '.$ultimo : $ultimo, 'alerta', curto: $curto);
        }

        return $numeros;
    }

    private static function localDoEndereco(array $campos): string
    {
        $cidade = TextoOficial::nomeProprio(mb_strtoupper($campos['cidade'] ?? ''));
        $bairro = TextoOficial::nomeProprio(mb_strtoupper($campos['bairro'] ?? ''));
        $local = $cidade.(! empty($campos['uf']) ? '/'.$campos['uf'] : '');

        return match (true) {
            ! $cidade || mb_strlen($local) > 30 => 'Endereço Localizado',
            $bairro && mb_strlen($bairro.', '.$local) <= 30 => $bairro.', '.$local,
            default => $local,
        };
    }

    private function enderecoDoCaso(array $blocos, string $documento): ?array
    {
        $porFonte = array_map(fn ($i) => $i['bloco'], array_intersect_key($blocos, EnderecoMaisProvavel::FONTES));

        return $porFonte ? $this->enderecos->montar($porFonte, $documento) : null;
    }

    private function numerosDaCitacao(array $raiz, array $blocos, array $falharam): array
    {
        $daFamilia = fn (string $chave) => DossieCaso::familia($chave) === 'localizar';
        if (! array_filter(array_keys($blocos), $daFamilia)) {
            return [self::numero('Endereço Mais Provável', array_filter($falharam, $daFamilia) ? 'Sem Resposta' : 'Não Consultado')];
        }
        $end = $this->enderecoDoCaso($blocos, $raiz['documento']);
        $principal = $end['principal'] ?? null;
        if ($principal === null) {
            $localizar = array_filter($blocos, fn ($chave) => DossieCaso::familia($chave) === 'localizar', ARRAY_FILTER_USE_KEY);
            if (! array_filter($localizar, fn ($item, $chave) => in_array(ResultadoFonte::de($chave, $item['bloco'])->estado, self::RESPONDIDOS, true), ARRAY_FILTER_USE_BOTH)) {
                return [self::numero('Endereço Mais Provável', 'Sem Resposta')];
            }

            return [self::numero('Endereço Mais Provável', ($end['total'] ?? 0) ? 'Sem Data' : 'Nenhum Até Agora', 'alerta')];
        }

        return [
            self::numero('Endereço Mais Provável', $principal['endereco'],
                curto: mb_strlen($principal['endereco']) > 18 ? 'Endereço Visto' : null),
            self::numero('Visto Lá Em', $principal['visto_em']),
            self::numero('Bases Que Confirmam', (string) $principal['bases'], $principal['bases'] > 1 ? 'ok' : 'neutro'),
        ];
    }

    /** Zero em verde só quando todas as fontes da família responderam: sem consulta ou sem resposta é dito assim. */
    private function numerosDoRisco(array $blocos, array $falharam): array
    {
        $respondidas = function (string $familia) use ($blocos, $falharam) {
            $daFamilia = array_filter($blocos, fn ($chave) => DossieCaso::familia($chave) === $familia, ARRAY_FILTER_USE_KEY);
            $lidas = array_filter($daFamilia, fn ($item, $chave) => in_array(ResultadoFonte::de($chave, $item['bloco'])->estado, self::RESPONDIDOS, true), ARRAY_FILTER_USE_BOTH);

            $semBloco = count(array_filter($falharam, fn ($chave) => DossieCaso::familia($chave) === $familia));

            return [$lidas, $daFamilia === [] && ! $semBloco ? 'Não Consultado' : 'Sem Resposta', count($daFamilia) - count($lidas) + $semBloco];
        };

        [$certidoes, $falta, $mudas] = $respondidas('certidoes');
        $n = count(array_filter($certidoes, fn ($item, $chave) => ResultadoFonte::de($chave, $item['bloco'])->estado === 'Consta', ARRAY_FILTER_USE_BOTH));
        $positivas = match (true) {
            $certidoes === [] => self::numero('Certidões Positivas', $falta),
            $n > 0 => self::numero('Certidões Positivas', number_format($n, 0, ',', '.'), 'restricao'),
            default => self::zero('Certidões Positivas', '0', $mudas),
        };

        [$processos, $falta, $mudas] = $respondidas('processos');
        $comoReu = $processos === [] ? self::numero('Processos Como Réu', $falta) : $this->numeroComoReu($processos, $mudas);

        return [$positivas, $comoReu, $this->numeroDasDividas(...$respondidas('dividas'))];
    }

    /** O "nada" da família: com fonte sem resposta, não é afirmado em verde. */
    private static function zero(string $rotulo, string $valor, int $semResposta): array
    {
        return $semResposta
            ? self::numero($rotulo, $valor.', '.number_format($semResposta, 0, ',', '.').' Sem Resposta',
                curto: $valor, apoio: DossieCaso::quantos($semResposta, 'Sem Resposta', 'Sem Resposta'))
            : self::numero($rotulo, $valor, 'ok');
    }

    /** Zero só quando todo processo achado veio listado e com o papel conhecido. */
    private function numeroComoReu(array $processos, int $semResposta): array
    {
        $reus = [];
        $semPapel = $naoReus = [];
        $incompleto = false;
        foreach ($processos as $chave => $item) {
            $bloco = $item['bloco'];
            $lista = array_values(array_filter((array) ($bloco['registros'] ?? $bloco['processos'] ?? []), 'is_array'));
            $achou = ! in_array(ResultadoFonte::de($chave, $bloco)->estado, ['Nada Consta', 'Não Encontrado'], true);
            if ((int) ($bloco['total_registros'] ?? 0) > count($lista) || ! empty($bloco['tem_mais_paginas']) || ($achou && $lista === [])) {
                $incompleto = true;
            }
            foreach ($lista as $i => $p) {
                // O mesmo processo achado por duas fontes conta uma vez.
                $numero = preg_replace('/\D/', '', (string) ($p['processo'] ?? $p['numero_cnj'] ?? $p['cnj'] ?? '')) ?: $chave.':'.$i;
                if (ResultadoFonte::reu($p)) {
                    $reus[$numero] = true;
                } elseif (! in_array(Str::slug(ResultadoFonte::papel($p)), self::PAPEIS_QUE_NAO_SAO_REU, true)) {
                    $semPapel[$numero] = true;
                } else {
                    $naoReus[$numero] = true;
                }
            }
        }
        $incompleto = $incompleto || array_diff_key($semPapel, $reus, $naoReus) !== [];
        $n = count($reus);

        if ($n) {
            return self::numero('Processos Como Réu', number_format($n, 0, ',', '.').($incompleto ? ' ou Mais' : ''), 'restricao');
        }

        return $incompleto ? self::numero('Processos Como Réu', 'Papel Não Informado', curto: 'Papel Desconhecido') : self::zero('Processos Como Réu', '0', $semResposta);
    }

    /** Soma quando todas as fontes detalharam os valores; senão conta os registros. */
    private function numeroDasDividas(array $lidas, string $falta, int $semResposta): array
    {
        if ($lidas === []) {
            return self::numero('Dívidas', $falta);
        }
        $dividas = [];
        foreach ($lidas as $chave => $item) {
            if (ResultadoFonte::de($chave, $item['bloco'])->estado !== 'Consta') {
                continue;
            }
            $bloco = $item['bloco'];
            $registros = array_values(array_filter((array) ($bloco['registros'] ?? []), 'is_array'));
            $total = max(count($registros), (int) ($bloco['total_registros'] ?? 0), 1);
            $valores = array_map(fn ($r) => TextoComprovante::centavos($r['valor_protestado'] ?? $r['valor'] ?? $r['total'] ?? null), $registros);
            $soma = TextoComprovante::centavos($bloco['valor_total'] ?? $bloco['total_divida'] ?? null)
                ?? (count($registros) === $total && ! in_array(null, $valores, true) ? array_sum($valores) : null);
            // As fontes de protesto olham os mesmos cartórios: vale a que achou mais.
            $grupo = str_contains($chave, 'protesto') ? 'protesto' : $chave;
            if (! isset($dividas[$grupo]) || $total > $dividas[$grupo][0]) {
                $dividas[$grupo] = [$total, $soma];
            }
        }
        if ($dividas === []) {
            return self::zero('Dívidas', 'Nenhuma', $semResposta);
        }
        $somas = array_column($dividas, 1);

        return in_array(null, $somas, true)
            ? self::numero('Dívidas', DossieCaso::quantos(array_sum(array_column($dividas, 0)), 'Registro', 'Registros'), 'restricao')
            : self::numeroEmReais('Dívidas', array_sum($somas), 'restricao');
    }

    /** Pedidos ainda na origem para as pessoas do caso: os dois que {@see NovidadesDosCasos} acompanha. */
    private function esperando(int $u, array $pessoas): array
    {
        $nomes = array_column($pessoas, 'nome', 'documento');
        $docs = array_column($pessoas, 'documento');
        $item = function (string $titulo, string $doc, $desde) use ($nomes) {
            $pessoa = $nomes[$doc] ?? Documento::formatar($doc);

            return [
                'titulo' => mb_strlen($titulo) <= 32 ? $titulo : 'Certidão Solicitada',
                'titulo_completo' => $titulo,
                'detalhe' => mb_strlen($pessoa) <= 25 ? 'Pedido para '.$pessoa : 'Pedido em Andamento',
                'detalhe_completo' => 'Pedido para '.$pessoa.'. Avisamos quando chegar.',
                'desde' => HoraBr::de($desde, 'd/m/Y H:i'), 'ordem' => $desde?->getTimestamp() ?? 0,
            ];
        };

        $certidoes = CertidaoPedido::query()->where('user_id', $u)->whereIn('estado', CertidaoPedido::ABERTOS)->whereIn('alvo_documento', $docs)
            ->get(['tipo', 'alvo_documento', 'solicitado_em', 'created_at'])
            ->map(fn ($p) => $item(NomeFonte::de((string) $p->tipo), (string) $p->alvo_documento, $p->solicitado_em ?? $p->created_at));
        $pesquisas = PesquisaPreviaPedido::query()->where('user_id', $u)->whereIn('estado', PesquisaPreviaPedido::ABERTOS)->whereIn('documento', $docs)
            ->get(['documento', 'uf', 'created_at'])
            ->map(fn ($p) => $item('Pesquisa Prévia de Imóveis'.($p->uf ? ' em '.$p->uf : ''), (string) $p->documento, $p->created_at));

        return collect($certidoes->all())->concat($pesquisas->all())->sortBy('ordem')
            ->map(fn ($i) => Arr::except($i, 'ordem'))->values()->all();
    }

    /** @return array{em_nome: list<array>, saiu: list<array>, outros: list<array>} */
    private function bensDaTela(array $lista, array $pessoas, array $blocos): array
    {
        $nomes = array_column($pessoas, 'nome', 'documento');
        $grupos = ['em_nome' => [], 'saiu' => [], 'outros' => []];
        foreach ($lista as $b) {
            $selo = fn (string $texto, string $tom) => compact('texto', 'tom');
            $confianca = $b['confianca'] ?? null;
            $selos = [match ($confianca) {
                Bem::CONFIANCA_REGISTRO_OFICIAL => $selo('Registro Oficial', 'info'),
                Bem::CONFIANCA_CONFIRMADO => $selo('Confirmado', 'info'),
                Bem::CONFIANCA_INDICIO => $selo('Indício', 'neutro'),
                Bem::CONFIANCA_DECLARADO => $selo('Autodeclarado', 'neutro'),
                default => null,
            }];
            // Linha de saída lida na matrícula (sem confiança) ou ex-proprietário.
            if ($b['grupo'] === 'saiu') {
                $selos[] = $selo($b['situacao'], 'alerta');
            } elseif (($b['restricao'] ?? '') !== '') {
                // `situacao` é cortada para caber no PDF; a tela mostra a restrição inteira.
                $selos[] = $selo($b['restricao'], 'alerta');
            }
            if (! DossieCaso::situacaoNormal($b['situacao_veiculo'] ?? '')) {
                $selos[] = $selo((string) Veiculo::termo($b['situacao_veiculo']), 'alerta');
            }
            foreach ($b['onus'] ?? [] as $onus) {
                $selos[] = $selo($onus.' Vigente', 'alerta');
            }
            if ($b['fipe'] ?? null) {
                $selos[] = $selo('FIPE '.$b['fipe'], 'neutro');
            }
            $veiculo = $b['tipo'] === 'veiculo';
            $titulo = match (true) {
                $veiculo => $b['descricao'] ?: 'Veículo '.$b['bem'],
                in_array($b['tipo_bem'] ?? null, Bem::TIPOS_IMOVEL_COM_MATRICULA, true) => 'Matrícula '.$b['bem'],
                ($b['tipo_bem'] ?? null) === Bem::TIPO_IMOVEL_UNIAO => 'Imóvel da União '.$b['bem'],
                default => $b['bem'],
            };
            $detalhe = match (true) {
                // Só a linha lida na matrícula traz a forma e a data da saída.
                ! isset($b['tipo_bem']) => $b['onde_detalhe'],
                $veiculo => $b['descricao'] ? 'Placa '.$b['bem'] : '',
                default => $b['descricao'],
            };
            if ($b['grupo'] === 'outros') {
                $detalhe = implode(', ', array_filter(['De '.($nomes[$b['documento']] ?? Documento::formatar($b['documento'])), $detalhe]));
            }
            $fonte = $blocos[$b['documento']][$b['fonte']] ?? null;
            $grupos[$b['grupo']][] = [
                'tipo' => $b['tipo'], 'titulo' => $titulo, 'onde' => $b['onde'], 'detalhe' => $detalhe,
                'selos' => array_values(array_filter($selos)), 'indicio' => $confianca === Bem::CONFIANCA_INDICIO,
                'livre' => (bool) ($b['livre'] ?? false), 'matricula_lida' => (bool) ($b['matricula_lida'] ?? false),
                'fonte' => $b['fonte'] === '' ? null : NomeFonte::de($b['fonte']),
                'fonte_curta' => $b['fonte'] === '' ? null : self::fonteCurta($b['fonte']),
                'data' => isset($b['consultado_em']) ? HoraBr::de($b['consultado_em'], 'd/m/Y') : null,
                'prova' => $b['anexo'] ?? ($fonte ? $fonte['resultado'].':'.$b['fonte'] : null),
            ];
        }

        return $grupos;
    }

    /** Texto de origem pode trazer travessão ou ponto médio; a tela não usa nenhum dos dois. */
    private static function semTravessao(array $dados): array
    {
        array_walk_recursive($dados, function (&$v) {
            if (is_string($v)) {
                $v = str_replace([' — ', ' · ', '—'], [', ', ', ', '-'], $v);
            }
        });

        return $dados;
    }
}
