<?php

namespace App\Services\Investigacao;

use App\Models\Certidao;
use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Relatorios\PessoasDaMatricula;
use App\Support\AccountContext;
use App\Support\Documento;
use App\Support\Reports\LaudoImovel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MatriculaExplicada
{
    private const GARANTIAS = ['alienacao_fiduciaria', 'hipoteca'];

    public function __construct(
        private MatriculaLoteEstudio $lote,
        private CadastroPessoaEstudio $cadastro,
        private ImovelEstudio $imoveis,
        private LeituraMatricula $leitor,
        private CatalogoFontesAvulsas $catalogo,
    ) {}

    public static function resultado(int $conta, int $id): ConsultaResultado
    {
        return ConsultaResultado::whereHas('lote', fn ($q) => $q->where('user_id', $conta))->findOrFail($id);
    }

    public function ler(ConsultaResultado $resultado, AccountContext $conta): array
    {
        $leitura = null;
        $base = $this->lote->ler($resultado, $conta, $leitura, inteiroTeor: true);
        abort_if($base === null, 404);
        $dados = $leitura?->concluida() ? (array) $leitura->leitura : [];
        $dono = $conta->owner()->id;
        $imovel = $this->imoveis->daLeitura($resultado, $dados);
        $pessoas = $this->pessoas($dados);
        $fichas = $this->fichas($dono, $pessoas, $leitura);
        $donos = $outras = [];
        foreach ($pessoas as $chave => $pessoa) {
            $doc = self::documento($pessoa);
            $ficha = $fichas[$chave] ?? null;
            $nome = LaudoImovel::nome($pessoa['nome']);
            $item = [
                'chave' => $chave, 'nome' => $nome, 'iniciais' => self::iniciais($nome),
                'empresa' => strlen((string) $doc) === 14,
                'pessoa_id' => $ficha?->id,
            ];
            if ($pessoa['papel'] !== 'dono') {
                $outras[] = $item + ['papel' => $pessoa['papel'], 'tem_documento' => $doc !== null];

                continue;
            }
            $forma = $pessoa['forma_aquisicao'] ?? null;
            $donos[] = $item + [
                'apoio' => implode(' com ', array_filter([$pessoa['estado_civil'] ?? null, data_get($pessoa, 'conjuge.nome')])),
                'documento' => $doc === null ? null : Documento::formatar($doc),
                'parte' => self::parte($pessoa['fracao'] ?? null),
                'aquisicao' => LeituraMatricula::FORMAS[$forma] ?? $forma,
                'falecido' => (bool) ($pessoa['falecido'] ?? false),
                'nova' => $ficha !== null && $leitura !== null && $this->imoveis->fichaNova($dono, $ficha->id, $leitura->id),
                'consultas' => $ficha?->consultas ?? 0,
                'ato' => $pessoa['ato'] ?? null,
            ];
        }

        $onus = (array) ($dados['onus_vigentes'] ?? []);
        [$frase, $vendida, $assinam] = $this->resumo($dados, $donos, $onus);
        $divida = self::divida($onus);
        $garantias = array_values(array_filter($onus, fn ($o) => in_array($o['tipo'] ?? null, self::GARANTIAS, true)));
        $imovel['bem_id'] = $leitura ? $this->imoveis->bemDaLeitura($dono, $leitura->id, array_column($donos, 'pessoa_id')) : null;
        $origem = array_intersect_key($base, array_flip(['resultado_id', 'leitura_id', 'status', 'pdf', 'preco', 'pessoa_id']));

        $datas = collect($dados['proprietarios_atuais'] ?? [])->map(fn ($p) => LeituraMatricula::data($p['data_aquisicao'] ?? null));
        $desde = $datas->isNotEmpty() && ! $datas->containsStrict(null) ? $datas->max()?->format('d/m/Y') : null;
        $data = LeituraMatricula::data(data_get($dados, 'documento.emitido_em'));
        $origem['pessoa_id'] ??= array_values(array_filter(array_column($donos, 'pessoa_id')))[0] ?? null;

        return $origem + [
            'imovel' => array_intersect_key($imovel, array_flip(['bem_id', 'tipo', 'titulo', 'matricula', 'cartorio', 'area', 'endereco', 'cidade'])), 'frase' => $frase, 'vendida' => $vendida, 'assinam' => $assinam,
            'divida' => $divida, 'data' => $data?->format('d/m/Y'), 'desde' => $desde, 'donos' => $donos,
            'garantias' => array_map(fn ($o) => [
                'titulo' => self::tituloOnus($o), 'texto' => LaudoImovel::orientacaoOnus($o['tipo'] ?? '')[0],
                'ato' => $o['ato'] ?? null, 'trecho' => $o['trecho'] ?? null, 'valor' => $o['valor'] ?? null,
            ], $garantias),
            'passos' => $this->passos($dono, $dados, $donos, $onus, $data),
            'outras' => $outras, 'historia' => $this->historia($dados, $donos),
            'alertas' => array_map(fn ($texto) => str_replace('—', ',', $texto), array_column($this->alertas($dados), 'texto')),
        ];
    }

    private function alertas(array $dados): array
    {
        foreach (['cadeia', 'onus_vigentes', 'onus_cancelados', 'proprietarios_atuais'] as $campo) {
            $dados[$campo] = array_map(fn ($item) => $item + ['ato' => '', 'nome' => ''], $dados[$campo] ?? []);
        }

        return $this->leitor->alertas($dados);
    }

    private function resumo(array $dados, array $donos, array $onus): array
    {
        $nomes = self::juntar(array_column($donos, 'nome'));
        $frase = match (count($donos)) {
            0 => 'O dono atual não ficou claro na matrícula.',
            1 => "$nomes consta como titular.",
            default => "$nomes constam como titulares.",
        };

        $tipos = array_column($onus, 'tipo');
        $garantia = array_intersect(self::GARANTIAS, $tipos) !== [];
        [$restricao, $texto] = match (true) {
            $dados === [] => ['A leitura da matrícula ainda não está disponível.', 'A Conferir'],
            in_array('indisponibilidade', $tipos, true) => ['Há uma indisponibilidade registrada.', 'Não por enquanto'],
            in_array('penhora', $tipos, true) => ['Há uma penhora registrada.', 'Só com risco'],
            $garantia => ['O imóvel está em garantia.', 'Só se o banco liberar'],
            in_array('usufruto', $tipos, true) => ['Há usufruto registrado.', 'Só com o usufrutuário'],
            $onus !== [] => ['Há ônus registrados.', 'A Conferir'],
            array_key_exists('onus_vigentes', $dados) => [LeituraMatricula::SEM_ONUS, 'Nada impede no papel'],
            default => ['Os ônus precisam ser conferidos no documento.', 'A Conferir'],
        };

        $assinantes = array_column($donos, 'nome');
        $anuencias = [];
        $conferir = $assinantes === [] || in_array(true, array_column($donos, 'falecido'), true);
        foreach ($dados['proprietarios_atuais'] ?? [] as $pessoa) {
            if (PessoasDaMatricula::outorgaConjugal($pessoa) === 'exigida') {
                $conjuge = data_get($pessoa, 'conjuge.nome');
                if (filled($conjuge)) {
                    $assinantes[] = LaudoImovel::nome($conjuge);
                } else {
                    $conferir = true;
                }
            }
        }
        foreach ($onus as $o) {
            if (in_array($o['tipo'] ?? null, self::GARANTIAS, true)) {
                $credor = $o['credor'] ?? null;
                $anuencias[] = filled($credor) ? 'com liberação de '.LaudoImovel::nome($credor) : 'com liberação do credor';
            } elseif (($o['tipo'] ?? null) === 'usufruto' && filled($o['credor'] ?? null)) {
                $assinantes[] = LaudoImovel::nome($o['credor']);
            } else {
                $conferir = true;
            }
        }
        $assinam = $conferir ? 'A Conferir' : implode(', ', [self::juntar(array_unique($assinantes)), ...array_unique($anuencias)]);

        return [trim(($dados === [] ? '' : $frase.' ').$restricao), ['texto' => $texto, 'tom' => $texto === 'Nada impede no papel' ? 'ok' : 'at'], $assinam];
    }

    private function passos(int $conta, array $dados, array $donos, array $onus, $data): array
    {
        $passos = [];
        foreach ($onus as $o) {
            if (in_array($o['tipo'] ?? null, self::GARANTIAS, true)) {
                $credor = filled($o['credor'] ?? null) ? ' a '.$o['credor'] : '';
                $motivo = 'A matrícula registra a garantia no ato '.($o['ato'] ?? 'indicado').' e não informa o saldo atual.';
                $passos[] = $this->passo('saldo', 'dividas', 'Pedir o Saldo da Dívida'.$credor, $motivo);
                break;
            }
        }
        $semDoc = array_column(array_filter($donos, fn ($p) => $p['documento'] === null), 'nome');
        if ($semDoc !== []) {
            $passos[] = $this->passo('documento', 'doc', 'Pedir o Documento do Titular', 'A matrícula não traz CPF ou CNPJ válido para '.self::juntar($semDoc).'.', pessoas: array_values(array_filter(array_column($donos, 'pessoa_id'))));
        }
        $falecidos = array_column(array_filter($donos, fn ($p) => $p['falecido']), 'nome');
        if ($falecidos !== []) {
            $passos[] = $this->passo('inventario', 'doc', 'Pedir o Inventário', 'A matrícula indica falecimento de '.self::juntar($falecidos).'.');
        }
        foreach ($onus as $o) {
            if (filled($o['processo'] ?? null)) {
                $passos[] = $this->passo('processo', 'processos', 'Conferir o Processo', self::tituloOnus($o).'. Processo '.$o['processo'].'.');
                break;
            }
        }
        if ($data && $data->diffInDays(today(), false) >= 25) {
            $passos[] = $this->passo('matricula', 'matricula', 'Pedir Matrícula Nova Antes de Assinar', 'O documento foi emitido em '.$data->format('d/m/Y').'.');
        }
        if (count($passos) < 3 && $dados !== []) {
            $ids = array_values(array_filter(array_column($donos, 'pessoa_id')));
            if ($ids !== []) {
                $pessoas = DB::table('pessoas')->where('user_id', $conta)->whereIn('id', $ids)->pluck('documento', 'id');
                $vigentes = Certidao::where('user_id', $conta)->whereIn('alvo_documento', $pessoas->values())
                    ->whereDate('valida_ate', '>=', today())->pluck('alvo_documento')->all();
                $semCertidao = $pessoas->reject(fn ($doc) => in_array($doc, $vigentes, true));
                $fontes = $this->certidoesDisponiveis($conta, $semCertidao->all());
                if ($semCertidao->isNotEmpty() && $fontes !== []) {
                    $passos[] = $this->passo('certidoes', 'certidoes', 'Consultar as Certidões dos Titulares',
                        'Há titulares da matrícula sem certidões vigentes no acervo.', 'consultas', $fontes, $semCertidao->keys()->all());
                }
            }
        }

        return array_slice($passos, 0, 3);
    }

    private function certidoesDisponiveis(int $conta, array $documentos): array
    {
        if ($documentos === []) {
            return [];
        }
        $chaves = ['cndt', 'cnd_federal'];
        $ofertas = collect($this->catalogo->gruposPorChave($conta, $chaves))->flatMap(fn ($grupo) => $grupo['fontes'])->keyBy('chave');

        return array_values(array_filter($chaves, fn ($chave) => ($ofertas->get($chave)['selecionavel'] ?? false)
            && $this->catalogo->fonteDe($chave)?->pronta()
            && collect($documentos)->every(fn ($doc) => $this->catalogo->aceitaTipo($chave, Documento::ehCpf($doc) ? 'PF' : 'PJ')
                && (! Documento::ehCpf($doc) || $this->catalogo->requisitosPfDe($chave) === []))));
    }

    private function passo(string $chave, string $icone, string $titulo, string $motivo, string $acao = 'tarefa', array $chaves = [], array $pessoas = []): array
    {
        return compact('chave', 'icone', 'titulo', 'motivo', 'acao', 'chaves', 'pessoas') + [
            'tarefa' => $acao === 'tarefa' ? ['titulo' => $titulo, 'descricao' => $motivo, 'prazo' => today()->addWeek()->toDateString()] : null,
        ];
    }

    private function historia(array $dados, array $donos): array
    {
        $cadeia = collect($dados['cadeia'] ?? [])->sortBy(fn ($ato) => LeituraMatricula::data($ato['data'] ?? null)?->timestamp ?? PHP_INT_MIN)->values();
        $atosOnus = [];
        foreach (['onus_vigentes' => true, 'onus_cancelados' => false] as $campo => $aberto) {
            foreach ($dados[$campo] ?? [] as $o) {
                $atosOnus[] = $this->ato($o, $aberto ? 'cadeado' : 'doc', self::tituloOnus($o), $aberto);
            }
        }
        $atual = self::juntar(array_column($donos, 'nome'));
        $chavesAtuais = array_filter(array_map(fn ($a) => LeituraMatricula::chaveAto((string) $a), array_column($donos, 'ato')));
        $historia = [];
        $atosAtuais = [];
        foreach ($cadeia as $i => $ato) {
            $de = LeituraMatricula::data($ato['data'] ?? null)?->year;
            $ate = LeituraMatricula::data(data_get($cadeia->get($i + 1), 'data'))?->year;
            $nomes = self::juntar(array_column($ato['adquirentes'] ?? [], 'nome'));
            $titulo = LeituraMatricula::FORMAS[$ato['forma'] ?? ''] ?? 'Transmissão';
            $linha = $this->ato($ato, 'chave', $titulo.(filled($ato['valor'] ?? null) ? ' por '.$ato['valor'] : ''));
            if (in_array(LeituraMatricula::chaveAto((string) ($ato['ato'] ?? '')), $chavesAtuais, true)) {
                $atosAtuais[] = $linha;

                continue;
            }
            $historia[] = compact('de', 'ate', 'nomes') + ['atual' => false, 'atos' => [$linha]];
        }
        if ($atual !== '' || $atosOnus !== []) {
            $de = LeituraMatricula::data($atosAtuais[0]['data'] ?? null)?->year;
            if ($de === null) {
                $de = collect($dados['proprietarios_atuais'] ?? [])->map(fn ($p) => LeituraMatricula::data($p['data_aquisicao'] ?? null)?->year)
                    ->filter()->min();
            }
            $historia[] = ['de' => $de, 'ate' => null, 'nomes' => $atual ?: 'Titularidade a Conferir',
                'atual' => $atual !== '', 'atos' => [...$atosAtuais, ...$atosOnus]];
        }

        return $historia;
    }

    private function ato(array $ato, string $icone, string $titulo, bool $aberto = false): array
    {
        return compact('icone', 'titulo', 'aberto') + [
            'data' => LeituraMatricula::data($ato['data'] ?? null)?->format('d/m/Y'), 'trecho' => $ato['trecho'] ?? null,
        ];
    }

    private static function tituloOnus(array $o): string
    {
        return (LeituraMatricula::TIPOS_ONUS[$o['tipo'] ?? ''] ?? 'Ônus')
            .(filled($o['ato'] ?? null) ? ' ('.$o['ato'].')' : '');
    }

    public static function divida(array $onus): ?string
    {
        foreach ($onus as $o) {
            if (in_array($o['tipo'] ?? null, self::GARANTIAS, true) && filled($o['valor'] ?? null)) {
                return str_starts_with($o['valor'], 'R$') ? $o['valor'] : 'R$ '.$o['valor'];
            }
        }

        return null;
    }

    public function pessoas(array $dados): array
    {
        $pessoas = [];
        foreach ($dados['proprietarios_atuais'] ?? [] as $i => $p) {
            if (filled($p['nome'] ?? null)) {
                $pessoas["dono:$i"] = ['papel' => 'dono'] + $p;
            }
        }
        $vistos = array_fill_keys(array_filter(array_map(self::documento(...), $pessoas)), true);
        $incluir = function (string $chave, array $p, string $papel) use (&$pessoas, &$vistos) {
            $doc = self::documento($p);
            if (filled($p['nome'] ?? null) && ($doc === null || ! isset($vistos[$doc]))) {
                $pessoas[$chave] = ['papel' => $papel] + $p;
                if ($doc !== null) {
                    $vistos[$doc] = true;
                }
            }
        };
        foreach ($dados['proprietarios_atuais'] ?? [] as $i => $p) {
            $incluir("conjuge:$i", (array) ($p['conjuge'] ?? []), 'Cônjuge');
        }
        foreach (array_reverse($dados['cadeia'] ?? [], true) as $i => $t) {
            foreach ($t['transmitentes'] ?? [] as $j => $p) {
                $papel = ($t['forma'] ?? null) === 'compra_e_venda' ? 'Vendeu o Imóvel' : 'Transmitiu o Imóvel';
                $incluir("anterior:$i:$j", $p, $papel);
            }
        }
        foreach ($dados['onus_vigentes'] ?? [] as $i => $o) {
            $incluir("credor:$i", ['nome' => $o['credor'] ?? null, 'documento' => $o['credor_documento'] ?? null], 'Citado no Ônus');
        }

        return $pessoas;
    }

    private function fichas(int $conta, array $pessoas, ?MatriculaLeitura $leitura): array
    {
        $docs = array_filter(array_map(self::documento(...), $pessoas));
        $porDoc = DB::table('pessoas')->where('user_id', $conta)->whereIn('documento', $docs)->get(['id', 'documento'])->keyBy('documento');
        $declaradas = $leitura === null ? collect() : DB::table('pessoa_origens as o')
            ->join('pessoas as p', fn ($j) => $j->on('p.id', '=', 'o.pessoa_id')->on('p.user_id', '=', 'o.user_id'))
            ->where(['o.user_id' => $conta, 'o.tipo' => 'matricula_declarada'])
            ->where('o.referencia', 'like', $leitura->id.':%')->orderByDesc('o.id')
            ->get(['p.id', 'p.documento', 'o.referencia'])->groupBy('referencia');
        $fichas = [];
        foreach ($pessoas as $chave => $p) {
            $ficha = isset($docs[$chave]) ? $porDoc->get($docs[$chave]) : $declaradas->get($leitura?->id.':'.$chave)?->first();
            if ($ficha) {
                $fichas[$chave] = $ficha;
            }
        }
        $contagens = $this->contagens($conta, array_column($fichas, 'id'));
        foreach ($fichas as $ficha) {
            $ficha->consultas = (int) ($contagens[$ficha->id] ?? 0);
        }

        return $fichas;
    }

    private function contagens(int $conta, array $ids): array
    {
        return DB::table('pessoa_origens')->where(['user_id' => $conta, 'tipo' => 'resultado'])
            ->whereIn('pessoa_id', $ids)->whereNull('investigacao_id')->groupBy('pessoa_id')
            ->selectRaw('pessoa_id, count(distinct referencia) as total')->pluck('total', 'pessoa_id')->all();
    }

    public function registrar(int $conta, ?ConsultaResultado $resultado, MatriculaLeitura $leitura, ?string $chave = null, ?string $documento = null): array
    {
        $dados = (array) $leitura->leitura;
        $pessoas = $this->pessoas($dados);
        abort_if($chave !== null && ! isset($pessoas[$chave]), 404);

        return DB::transaction(function () use ($conta, $resultado, $leitura, $dados, $pessoas, $chave, $documento) {
            $docs = [];
            foreach ($pessoas as $k => $p) {
                if (($k === $chave || $p['papel'] === 'dono' || $p['papel'] === 'Cônjuge') && ($doc = self::documento($p))) {
                    $docs[$k] = $doc;
                }
            }
            if ($chave !== null) {
                $docs[$chave] ??= CadastroPessoaEstudio::documento((string) $documento);
            }
            $fichas = $this->cadastro->lote($conta, array_values($docs), null);
            foreach ($docs as $k => $doc) {
                $ficha = $fichas[$doc];
                $nome = LaudoImovel::nome($pessoas[$k]['nome']);
                if ($ficha['criada']) {
                    DB::table('pessoas')->where(['user_id' => $conta, 'id' => $ficha['id']])->whereNull('nome')->update(['nome' => $nome]);
                    $this->registrarOrigem($conta, $ficha['id'], 'matricula_ficha', (string) $leitura->id);
                }
                if ($k === $chave && self::documento($pessoas[$k]) === null) {
                    $this->registrarOrigem($conta, $ficha['id'], 'matricula_declarada', $leitura->id.':'.$chave);
                }
            }
            $imovel = $this->imoveis->daLeitura($resultado, $dados);
            $existentes = $this->cadastro->existentes($conta, array_filter(array_map(self::documento(...), $pessoas)));
            uksort($pessoas, fn ($a, $b) => ($docs[$a] ?? self::documento($pessoas[$a])) <=> ($docs[$b] ?? self::documento($pessoas[$b])));
            foreach ($pessoas as $k => $p) {
                $doc = self::documento($p);
                if ($p['papel'] === 'dono' && isset($docs[$k])) {
                    $situacao = $doc === null ? 'falta' : 'confirmado';
                    $this->imoveis->gravar($conta, $docs[$k], $imovel, $leitura, $resultado, $situacao, self::parte($p['fracao'] ?? null));
                } elseif ($p['papel'] === 'Vendeu o Imóvel' && $doc !== null && isset($existentes[$doc])) {
                    $this->imoveis->gravar($conta, $doc, $imovel, $leitura, $resultado, 'foi', null);
                }
            }
            if ($chave === null) {
                return [];
            }
            $pessoaId = $fichas[$docs[$chave]]['id'];

            return ['pessoa_id' => $pessoaId, 'nome' => LaudoImovel::nome($pessoas[$chave]['nome']),
                'consultas' => (int) ($this->contagens($conta, [$pessoaId])[$pessoaId] ?? 0)];
        });
    }

    private function registrarOrigem(int $conta, int $pessoa, string $tipo, string $referencia): void
    {
        $origem = app(AcervoInvestigativo::class)->origem($conta, $pessoa, $tipo, $referencia, 'matricula_explicada', 'Matrícula Explicada', null, null);
        DB::table('pessoa_origens')->insertOrIgnore($origem);
    }

    public static function documento(array $pessoa): ?string
    {
        $doc = strtoupper(preg_replace('/[.\/\s-]/', '', (string) ($pessoa['documento'] ?? '')));

        return LeituraMatricula::documentoValido($doc) ? $doc : null;
    }

    public static function parte(?string $texto): ?array
    {
        $texto = trim((string) $texto);
        $valor = match (true) {
            preg_match('/^(\d+(?:[,.]\d+)?)\s*%$/D', $texto, $m) === 1 => (float) str_replace(',', '.', $m[1]),
            preg_match('~^(\d+)\s*/\s*([1-9]\d*)$~D', $texto, $m) === 1 => 100 * ((float) $m[1] / (float) $m[2]),
            Str::lower($texto) === 'metade' => 50.0,
            default => null,
        };

        return $valor !== null && $valor > 0 && $valor <= 100 ? compact('texto', 'valor') : null;
    }

    public static function iniciais(string $nome): string
    {
        $partes = preg_split('/\s+/u', trim($nome));

        return mb_strtoupper(mb_substr($partes[0] ?? '', 0, 1).(count($partes) > 1 ? mb_substr(end($partes), 0, 1) : ''));
    }

    private static function juntar(array $nomes): string
    {
        $ultimo = array_pop($nomes);

        return $nomes === [] ? (string) $ultimo : implode(', ', $nomes).' e '.$ultimo;
    }
}
