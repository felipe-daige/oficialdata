<?php

namespace App\Services\Investigacao;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Pessoa;
use App\Models\User;
use App\Services\Consultas\Cartorio\DocumentoSemRequerente;
use App\Support\AccountContext;
use App\Support\Documento;
use App\Support\Pdf\Ficha;
use App\Support\Pdf\ListaComprovante;
use App\Support\Pdf\ResultadoFonte;
use App\Support\Pdf\TextoComprovante;
use App\Support\TelefoneBr;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Resultado do lote pessoa por pessoa, para a gaveta do Estúdio. Cada fonte é lida como no PDF da
 * ficha (`Ficha::resultadoDaFonte`). Não consulta a origem nem pede leitura de matrícula.
 */
final class ResultadoPorPessoa
{
    /** Da mais grave para a mais leve: ordena pessoas e achados. */
    private const NIVEIS = ['restricao', 'alerta', 'andamento', 'limpo'];

    /** A fonte não respondeu: nunca é achado. `Não Encontrado` também não, mas é resposta. */
    private const SEM_RESPOSTA = ['Sem Emissão', 'Em Andamento', 'Fora do Ar'];

    private const PROCESSOS_MAX = 10;

    private const ITENS_MAX = 20;

    /** Alvo que não é pessoa, no contexto gravado pelo motor. */
    private const ALVOS_SEM_DOCUMENTO = ['placa', 'telefone', 'email', 'imovel_matricula', 'matricula', 'car'];

    public function __construct(
        private readonly FichaPessoa $fichas,
        private readonly MatriculaLoteEstudio $matricula,
    ) {}

    public function ler(ConsultaLote $lote): array
    {
        $grupos = $this->agrupar($lote);
        $ids = array_map(fn ($chave) => (int) substr($chave, 2), array_filter(array_keys($grupos), fn ($chave) => str_starts_with($chave, 'p:')));
        $cadastros = Pessoa::where('user_id', $lote->user_id)->whereIn('id', $ids)->get(['id', 'documento', 'nome'])->keyBy('id');
        $pessoas = [];
        foreach ($grupos as $chave => $resultados) {
            $pessoas[] = $this->pessoa($lote, $chave, $resultados, str_starts_with($chave, 'p:') ? $cadastros->get((int) substr($chave, 2)) : null);
        }
        // Estável: no empate, a ordem do lote.
        usort($pessoas, fn ($a, $b) => array_search($a['nivel'], self::NIVEIS, true) <=> array_search($b['nivel'], self::NIVEIS, true));

        $fontes = array_sum(array_map(fn ($p) => $p['contagem']['fontes'], $pessoas));
        $achados = array_sum(array_map(fn ($p) => $p['contagem']['achados'], $pessoas));
        $numero = number_format($lote->id, 0, ',', '.');

        return [
            'lote' => [
                'id' => $lote->id, 'numero' => $numero, 'criado_em' => $lote->created_at?->toIso8601String(),
                'final' => $lote->isFinalizado() || $lote->isErro(),
                'pessoas' => count($pessoas), 'fontes' => $fontes, 'achados' => $achados,
                'manchete' => $achados ? self::contar($achados, 'ponto de atenção', 'pontos de atenção') : 'Nada de atenção',
                'apoio' => 'Consulta nº '.$numero.', '.self::contar(count($pessoas), 'pessoa', 'pessoas').', '.self::contar($fontes, 'fonte', 'fontes'),
                'falhas' => collect($pessoas)->pluck('assuntos')->collapse()->pluck('fontes')->collapse()->where('estado', 'Fora do Ar')->count(),
            ],
            'pessoas' => $pessoas,
        ];
    }

    /**
     * As linhas do lote por pessoa, na ordem do lote: `p:{pessoa_id}`, senão `d:{documento}`, senão
     * `r:{resultado_id}`. No documento da empresa própria, placa, telefone, e-mail, matrícula ou CAR
     * (e o cartório) são o alvo, e a empresa é só a referência de execução do atalho: fica em `r:`.
     *
     * @return array<string, Collection<int, ConsultaResultado>>
     */
    public function agrupar(ConsultaLote $lote): array
    {
        $propria = User::find($lote->user_id)?->empresaPropria()?->documento;
        $propria = $propria ? Documento::normalizar($propria) : null;
        $resultados = $lote->resultados()->orderBy('id')->get();
        $resultados->each->setRelation('lote', $lote);

        return $resultados->groupBy(fn (ConsultaResultado $r) => $this->chave($r, $propria))->all();
    }

    private function chave(ConsultaResultado $r, ?string $propria): string
    {
        $documento = $this->documento($r);

        return match (true) {
            $documento !== null && $documento === $propria && ($this->alvoSemDocumento($r) || $this->cartorio($r)) => 'r:'.$r->id,
            $r->pessoa_id !== null => 'p:'.$r->pessoa_id,
            $documento !== null => 'd:'.$documento,
            default => 'r:'.$r->id,
        };
    }

    private function documento(ConsultaResultado $r): ?string
    {
        $documento = Documento::normalizar((string) ($r->alvo_documento ?: ($r->alvoContexto()['documento'] ?? '')));

        return in_array(strlen($documento), [11, 14], true) ? $documento : null;
    }

    private function alvoSemDocumento(ConsultaResultado $r): bool
    {
        $contexto = (array) $r->getDado('_alvo_contexto', []);

        return (bool) array_filter(self::ALVOS_SEM_DOCUMENTO, fn ($campo) => is_scalar($contexto[$campo] ?? null) && trim((string) $contexto[$campo]) !== '');
    }

    private function cartorio(ConsultaResultado $r): bool
    {
        $chaves = array_merge(array_keys((array) $r->resultado_dados), (array) ($r->lote?->fontes_selecionadas ?? []));

        return (bool) array_filter($chaves, fn ($chave) => is_string($chave) && DocumentoSemRequerente::aceitaFonte($chave));
    }

    private function pessoa(ConsultaLote $lote, string $chave, Collection $resultados, ?Pessoa $cadastro): array
    {
        $documento = match ($chave[0]) {
            'p' => $cadastro?->documento ?: $this->documento($resultados->first()),
            'd' => substr($chave, 2),
            default => null,
        };
        $pj = $documento !== null && Documento::ehCnpj($documento);

        // A mais recente primeiro, como no histórico da ficha: é a ordem que `escolherRespostas` espera.
        $historico = [];
        foreach ($resultados->sortByDesc(fn ($r) => [$r->consultado_em?->getTimestamp() ?? 0, $r->id]) as $r) {
            array_push($historico, ...$this->fichas->respostas($lote->user_id, $r, $documento ?? ''));
        }
        $lidas = [];
        foreach (Ficha::escolherRespostas($historico) as $fonte => $h) {
            if ($r = Ficha::resultadoDaFonte($fonte, $h)) {
                $lidas[] = ['chave' => $fonte, 'h' => $h, 'r' => $r, 'assunto' => Ficha::assuntoDa($fonte, $pj) ?? 'outras'];
            }
        }

        [$achados, $reu] = $this->achados($lidas, $resultados);
        $estados = array_map(fn ($l) => $l['r']['estado'], $lidas);
        $semResposta = count(array_intersect($estados, self::SEM_RESPOSTA));
        $nivel = match (true) {
            in_array('restricao', array_column($achados, 'tom'), true) => 'restricao',
            $achados !== [] => 'alerta',
            in_array('Em Andamento', $estados, true) => 'andamento',
            default => 'limpo',
        };
        $nome = $chave[0] === 'r' ? null : $this->nome($cadastro, $resultados, $pj);

        return [
            'chave' => $chave, 'pessoa_id' => $chave[0] === 'p' ? (int) substr($chave, 2) : null, 'documento' => $documento, 'pj' => $pj,
            'nome' => $nome, 'rotulo' => $chave[0] === 'r' ? $this->rotulo($resultados->first()) : null,
            'nivel' => $nivel, 'veredito' => $this->veredito($achados, $reu, count($lidas), $semResposta),
            'achados' => array_map(fn ($a) => Arr::except($a, '_parte'), $achados), 'assuntos' => $this->assuntos($lidas, $pj),
            'contagem' => ['fontes' => count($lidas), 'achados' => array_sum(array_map(fn ($a) => $a['mais'] ?? 1, $achados)),
                'sem_resposta' => $semResposta],
        ];
    }

    /**
     * Os achados na ordem de leitura e quantos processos têm a pessoa como ré. `_parte` diz de que
     * parte do veredito o achado é; sai antes da resposta.
     *
     * @return array{0: list<array>, 1: int}
     */
    private function achados(array $lidas, Collection $resultados): array
    {
        $achados = $processos = $lidos = [];
        foreach ($lidas as ['chave' => $chave, 'h' => $h, 'r' => $r, 'assunto' => $assunto]) {
            if (in_array($r['estado'], [...self::SEM_RESPOSTA, 'Não Encontrado'], true)) {
                continue;
            }
            $base = ['chave' => $chave, 'assunto' => $assunto, 'nome' => $r['nome'], 'orgao' => $r['orgao'], 'logo' => $r['logo'],
                'data' => substr((string) ($h['consultado_em'] ?? ''), 0, 10) ?: null, 'resultado_id' => $h['resultado_id']];
            if ($r['estado'] === 'Consta') {
                $achados[] = $base + ['titulo' => $r['fato'], 'frase' => $r['frase'], 'selo' => $r['estado'], 'tom' => 'restricao', 'ref' => null,
                    '_parte' => 'consta:'.$assunto];

                continue;
            }
            $itens = ResultadoFonte::itens($chave, $r['bloco']);
            if (ResultadoFonte::processual($chave, $itens[0] ?? [])) {
                foreach (array_filter($itens, ResultadoFonte::reu(...)) as $item) {
                    $campo = fn (string ...$campos) => array_values(array_filter(array_map(fn ($c) => TextoComprovante::valor($c, $item[$c] ?? ''), $campos)))[0] ?? '';
                    $processos[] = ['assunto' => 'processos', 'titulo' => $campo('classe', 'assunto') ?: 'Processo',
                        'frase' => implode(', ', array_filter([$campo('tribunal') ?: strtoupper(Str::before($chave, '_')), $campo('orgao_julgador', 'orgao', 'vara')])),
                        'selo' => 'Parte ré', 'tom' => 'alerta',
                        'data' => TextoComprovante::data($campo('data_distribuicao', 'distribuicao', 'data_ajuizamento')),
                        'ref' => $campo('numero_cnj', 'cnj', 'numero') ?: null, '_parte' => 'reu'] + $base;
                }
            } elseif (in_array($assunto, ['imoveis', 'veiculos'], true)) {
                foreach ($itens as $item) {
                    // Na pesquisa prévia, `indisponivel` é a serventia fora do ar na busca, não o bem.
                    $restricao = ResultadoFonte::restricoes($chave === 'pesquisa_previa_bens' ? Arr::except($item, 'indisponivel') : $item);
                    if ($restricao === '') {
                        continue;
                    }
                    $placa = TextoComprovante::valor('placa', $item['placa'] ?? '');
                    $matricula = TextoComprovante::valor('matricula', $item['matricula'] ?? '');
                    $achados[] = $base + [
                        'titulo' => AchadoEstudio::daBusca($placa !== ''
                            ? ['campo' => 'placa', 'valor' => $placa, 'extra' => ['modelo' => $item['modelo'] ?? $item['marca_modelo'] ?? null]]
                            : ['campo' => 'matricula', 'valor' => $matricula, 'extra' => ['cartorio' => $item['cartorio'] ?? null, 'uf' => $item['uf'] ?? null]])
                            ?? $r['fato'],
                        'frase' => $r['frase'], 'selo' => $restricao, 'tom' => 'alerta', 'ref' => ($placa ?: $matricula) ?: null, '_parte' => 'bem',
                    ];
                }
            }
            if (preg_match('/^registradores_(matricula|certidao)/', $chave) && ! isset($lidos[$h['resultado_id']])) {
                $lidos[$h['resultado_id']] = true;
                $resultado = $resultados->firstWhere('id', $h['resultado_id']);
                $leitura = $resultado ? $this->matricula->ler($resultado, app(AccountContext::class)) : null;
                if ($onus = $leitura['onus'] ?? []) {
                    $achados[] = $base + ['titulo' => implode(', ', array_unique(array_column($onus, 'tipo'))),
                        'frase' => (string) ($leitura['cartorio'] ?? ''), 'selo' => 'Ônus', 'tom' => 'alerta', 'ref' => $leitura['matricula'] ?? null,
                        '_parte' => 'onus'];
                }
            }
        }
        $reu = count($processos);
        if ($reu > self::PROCESSOS_MAX) {
            $resto = $reu - self::PROCESSOS_MAX;
            $primeiro = $processos[self::PROCESSOS_MAX];
            $processos = array_slice($processos, 0, self::PROCESSOS_MAX);
            $processos[] = Arr::only($primeiro, ['chave', 'assunto', 'nome', 'orgao', 'logo', 'resultado_id', '_parte']) + [
                'titulo' => 'E mais '.self::contar($resto, 'processo', 'processos'), 'frase' => '', 'selo' => null, 'tom' => 'alerta',
                'data' => null, 'ref' => null, 'mais' => $resto,
            ];
        }
        $ordem = array_flip([...array_keys(Ficha::ASSUNTOS), 'outras']);
        $achados = array_merge($achados, $processos);
        usort($achados, fn ($a, $b) => [array_search($a['tom'], self::NIVEIS, true), $ordem[$a['assunto']]]
            <=> [array_search($b['tom'], self::NIVEIS, true), $ordem[$b['assunto']]]);

        return [$achados, $reu];
    }

    private function veredito(array $achados, int $reu, int $fontes, int $semResposta): string
    {
        $bens = count(array_filter($achados, fn ($a) => $a['_parte'] === 'bem'));
        $partes = [];
        foreach ($achados as $a) {
            $partes[$a['_parte']] ??= match ($a['_parte']) {
                'reu' => 'Parte ré em '.self::contar($reu, 'processo', 'processos'),
                'bem' => self::contar($bens, 'bem com restrição', 'bens com restrição'),
                'onus' => 'Matrícula com ônus',
                default => $a['titulo'],
            };
        }
        if ($partes) {
            $partes = array_slice(array_values($partes), 0, 2);

            return implode(' e ', [$partes[0], ...array_map(Str::lcfirst(...), array_slice($partes, 1))]);
        }

        return match (true) {
            $semResposta > 0 => 'Nada de atenção, '.self::contar($semResposta, 'fonte sem resposta', 'fontes sem resposta'),
            $fontes === 1 => 'Nada de atenção na 1 fonte',
            $fontes > 1 => 'Nada de atenção nas '.self::contar($fontes, 'fonte', 'fontes'),
            default => 'Nada de atenção nas fontes consultadas',
        };
    }

    /** As fontes por assunto, na ordem da ficha, com `outras` por último. */
    private function assuntos(array $lidas, bool $pj): array
    {
        $assuntos = [];
        foreach ([...array_keys(Ficha::ASSUNTOS), 'outras'] as $assunto) {
            $deste = array_values(array_filter($lidas, fn ($l) => $l['assunto'] === $assunto));
            if (! $deste) {
                continue;
            }
            $assuntos[] = [
                'chave' => $assunto,
                'titulo' => $assunto === 'outras' ? 'Outras Fontes' : Ficha::ASSUNTOS[$assunto][$pj ? 2 : 1],
                'fontes' => array_map(fn ($l) => Arr::only($l['r'], ['nome', 'orgao', 'logo', 'estado', 'tom', 'fato', 'frase', 'linhas']) + [
                    'chave' => $l['chave'], 'data' => substr((string) ($l['h']['consultado_em'] ?? ''), 0, 10) ?: null,
                    'comprovante_url' => $l['h']['comprovante_url'] ?? null, 'resultado_id' => $l['h']['resultado_id'],
                    'itens' => $this->itens($l['chave'], $l['r']['bloco']),
                ], $deste),
            ];
        }

        return $assuntos;
    }

    /** O texto de cada item é o da linha do comprovante em PDF (`ListaComprovante`), com o grupo (tribunal, cartório) na frente. */
    private function itens(string $chave, array $bloco): array
    {
        $lista = ListaComprovante::de($chave, ResultadoFonte::itens($chave, $bloco), (array) ($bloco['colunas'] ?? []), self::ITENS_MAX);
        $colunas = $lista['colunas'] ?? [];

        return array_map(function (array $linha) use ($colunas) {
            $grupo = $linha['grupo'] === '' ? [] : explode(', ', $linha['grupo']);
            // Valor longo demais para a coluna desce para o detalhe da linha, sob o rótulo da coluna.
            $valores = array_map(fn ($campo) => $linha['celulas'][$campo] ?: ($linha['extra'][$colunas[$campo]['rotulo']] ?? ''), array_keys($colunas));

            return implode(', ', array_merge($grupo, array_diff(array_filter($valores), $grupo)));
        }, $lista['linhas'] ?? []);
    }

    private function nome(?Pessoa $cadastro, Collection $resultados, bool $pj): ?string
    {
        $nomes = [$cadastro?->nome];
        foreach ($resultados as $r) {
            $dados = (array) $r->resultado_dados;
            $nomes[] = $pj ? ($dados['razao_social'] ?? null) : ($dados['cadastro_pf']['nome'] ?? null);
        }
        foreach ($nomes as $nome) {
            if (is_string($nome) && trim($nome) !== '') {
                return TextoComprovante::nome($nome);
            }
        }

        return null;
    }

    /** Cabeçalho do alvo que não é pessoa: matrícula e cartório, placa, telefone, e-mail ou CAR do contexto do alvo. */
    private function rotulo(ConsultaResultado $r): string
    {
        $contexto = (array) $r->getDado('_alvo_contexto', []);
        $cartorio = trim((string) ($contexto['imovel_cartorio'] ?? ''));
        $texto = fn (string $campo) => is_scalar($contexto[$campo] ?? null) ? trim((string) $contexto[$campo]) : '';

        return AchadoEstudio::daBusca(['campo' => 'matricula', 'valor' => $contexto['imovel_matricula'] ?? $contexto['matricula'] ?? null,
            'extra' => ['cartorio' => ctype_digit($cartorio) ? $cartorio.'º RI' : $cartorio, 'uf' => $contexto['imovel_uf'] ?? null]])
            ?? AchadoEstudio::daBusca(['campo' => 'placa', 'valor' => $contexto['placa'] ?? null])
            ?? ($texto('telefone') !== '' ? 'Telefone '.TelefoneBr::formatar($texto('telefone')) : null)
            ?? ($texto('email') !== '' ? 'E-mail '.mb_strtolower($texto('email')) : null)
            ?? ($texto('car') !== '' ? 'CAR '.$texto('car') : null)
            // Na empresa própria, o nome do contexto é a razão social da conta, não o alvo.
            ?? ($this->documento($r) === null && is_string($contexto['nome'] ?? null) && trim($contexto['nome']) !== '' ? trim($contexto['nome']) : null)
            ?? 'Alvo sem documento';
    }

    private static function contar(int $n, string $um, string $varios): string
    {
        return number_format($n, 0, ',', '.').' '.($n === 1 ? $um : $varios);
    }
}
