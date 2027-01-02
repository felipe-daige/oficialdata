<?php

namespace App\Services\Investigacao;

use App\Http\Controllers\Dashboard\EstudioController;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Pessoa;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Consultas\Cartorio\DocumentoSemRequerente;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\FonteRegistry;
use App\Support\AccountContext;
use App\Support\Documento;
use App\Support\Estudio\FamiliaEstudio;
use App\Support\Pdf\Ficha;
use App\Support\Pdf\ListaComprovante;
use App\Support\Pdf\ResultadoFonte;
use App\Support\Pdf\TextoComprovante;
use App\Support\Reports\LaudoPessoa;
use App\Support\TelefoneBr;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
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

    /** Fonte que não declara colunas: sem isto a linha dela saía vazia (CEAT, dívida ativa de SP, CADIN paulistano). */
    private const COLUNAS_PADRAO = ['nome' => 'Nome', 'descricao' => 'Descrição', 'numero' => 'Número', 'documento' => 'Documento',
        'processo' => 'Processo', 'vara' => 'Vara', 'cda' => 'CDA', 'origem' => 'Origem', 'pendencias' => 'Pendências',
        'orgao_responsavel' => 'Órgão Responsável', 'situacao' => 'Situação', 'data' => 'Data', 'valor' => 'Valor',
        'valor_atualizado' => 'Valor Atualizado', 'endereco' => 'Endereço', 'email' => 'E-mail', 'ip' => 'IP'];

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
        $atencao = count(array_filter($pessoas, fn ($p) => $p['achados'] !== []));
        // Sem resposta nenhuma, dizer "Nada de Atenção" seria concluir o que ninguém respondeu.
        $muda = $fontes > 0 && array_sum(array_map(fn ($p) => $p['contagem']['sem_resposta'], $pessoas)) === $fontes;
        $numero = number_format($lote->id, 0, ',', '.');

        return [
            'lote' => [
                'id' => $lote->id, 'numero' => $numero, 'criado_em' => $lote->created_at?->toIso8601String(),
                'final' => $lote->isFinalizado() || $lote->isErro(),
                'pessoas' => count($pessoas), 'fontes' => $fontes, 'achados' => $achados,
                'manchete' => count($pessoas) > 1 && $atencao > 0
                    ? number_format($atencao, 0, ',', '.').' de '.count($pessoas).' Pessoas Pedem Cuidado'
                    : ($achados ? self::contar($achados, 'Ponto de Atenção', 'Pontos de Atenção') : ($muda ? 'Sem Resposta Até Agora' : 'Nada de Atenção')),
                'apoio' => 'Consulta nº '.$numero.', '.self::contar($fontes, 'fonte', 'fontes').', '.self::contar($achados, 'ponto de atenção', 'pontos de atenção'),
                'pessoas_atencao' => $atencao, 'devolvido_centavos' => (int) round($lote->totalEstornado() * 100),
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

    public function respostasDaPessoa(ConsultaLote $lote, string $chave, Collection $resultados, ?Pessoa $cadastro): array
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
        $nome = $chave[0] === 'r' ? null : $this->nome($cadastro, $resultados, $pj);

        return ['respostas' => Ficha::escolherRespostas($historico)] + compact('nome', 'documento', 'pj');
    }

    private function pessoa(ConsultaLote $lote, string $chave, Collection $resultados, ?Pessoa $cadastro): array
    {
        ['respostas' => $respostas, 'nome' => $nome, 'documento' => $documento, 'pj' => $pj] = $this->respostasDaPessoa($lote, $chave, $resultados, $cadastro);
        $lidas = [];
        foreach ($respostas as $fonte => $h) {
            if ($r = Ficha::resultadoDaFonte($fonte, $h)) {
                $r['logo'] = $this->logo($fonte);
                $lidas[] = ['chave' => $fonte, 'h' => $h, 'r' => $r, 'assunto' => Ficha::assuntoDa($fonte, $pj) ?? 'outras'];
            }
        }

        [$achados, $reu, $bens, $todosBens, $processos] = $this->achados($lidas, $resultados, $nome ?? '');
        $estados = array_map(fn ($l) => $l['r']['estado'], $lidas);
        $estadosContados = array_count_values($estados);
        $andamento = $estadosContados['Em Andamento'] ?? 0;
        $fora = $estadosContados['Fora do Ar'] ?? 0;
        $semEmissao = $estadosContados['Sem Emissão'] ?? 0;
        $semResposta = $andamento + $fora + $semEmissao;
        $respondidas = count($lidas) - $semResposta;
        $dividas = $this->dividas($lidas);
        $locais = array_values(array_unique(array_filter(array_column($todosBens, 'frase'))));
        $coberturaBens = array_filter($lidas, fn ($l) => in_array($l['assunto'], ['imoveis', 'veiculos'], true));
        $buscaBensRespondida = (bool) array_filter($coberturaBens, fn ($l) => ! in_array($l['r']['estado'], self::SEM_RESPOSTA, true));
        $nivel = match (true) {
            in_array('restricao', array_column($achados, 'tom'), true) => 'restricao',
            $achados !== [] => 'alerta',
            in_array('Em Andamento', $estados, true) => 'andamento',
            default => 'limpo',
        };
        $sexo = collect($lidas)->firstWhere('chave', 'investigativa_cpf');
        $sexo = ($sexo['h']['estado'] ?? null) === 'Consultado' ? ($sexo['r']['bloco']['sexo'] ?? null) : null;

        return [
            'chave' => $chave, 'pessoa_id' => $chave[0] === 'p' ? (int) substr($chave, 2) : null, 'documento' => $documento, 'pj' => $pj,
            'nome' => $nome, 'rotulo' => $chave[0] === 'r' ? $this->rotulo($resultados->first()) : null,
            'sexo' => $pj ? null : match (Str::slug(is_scalar($sexo) ? (string) $sexo : '')) {
                'f', 'feminino' => 'f', 'm', 'masculino' => 'm', default => null,
            },
            'processos' => (object) $processos,
            'nivel' => $nivel, 'veredito' => $this->veredito($achados, $reu, count($lidas), $respondidas, $bens),
            'cobertura' => ['respondidas' => $respondidas, 'andamento' => $andamento, 'fora' => $fora, 'sem_emissao' => $semEmissao],
            'dividas' => $dividas,
            'inventario' => ['quantidade' => count($todosBens), 'locais' => $locais,
                'buscou' => $coberturaBens !== [], 'respondeu' => $buscaBensRespondida,
                'imoveis' => count(array_filter($todosBens, fn ($bem) => $bem['assunto'] === 'imoveis')),
                'veiculos' => count(array_filter($todosBens, fn ($bem) => $bem['assunto'] === 'veiculos'))],
            'bens' => array_values($bens),
            'achados' => array_map(fn ($a) => Arr::except($a, '_parte'), $achados), 'assuntos' => $this->assuntos($lidas, $pj, $lote->user_id),
            'contagem' => ['fontes' => count($lidas), 'achados' => array_sum(array_map(fn ($a) => $a['mais'] ?? 1, $achados)),
                'sem_resposta' => $semResposta],
        ];
    }

    /**
     * Os achados na ordem de leitura e quantos processos têm a pessoa como ré. `_parte` diz de que
     * parte do veredito o achado é; sai antes da resposta.
     *
     * @return array{0: list<array>, 1: int, 2: array<string, array>, 3: array<string, array>, 4: array<string, array>}
     */
    private function achados(array $lidas, Collection $resultados, string $nome): array
    {
        $achados = $processos = $papeis = $ativos = $lidos = $bens = $todosBens = [];
        foreach ($lidas as ['chave' => $chave, 'h' => $h, 'r' => $r, 'assunto' => $assunto]) {
            if (in_array($r['estado'], [...self::SEM_RESPOSTA, 'Não Encontrado'], true)) {
                continue;
            }
            $base = ['chave' => $chave, 'assunto' => $assunto, 'nome' => $r['nome'], 'orgao' => $r['orgao'], 'logo' => $r['logo'],
                'data' => substr((string) ($h['consultado_em'] ?? ''), 0, 10) ?: null, 'resultado_id' => $h['resultado_id']];
            if ($r['estado'] === 'Consta' && ! in_array($assunto, ['imoveis', 'veiculos'], true)) {
                $itens = ResultadoFonte::itens($chave, $r['bloco']);
                $item = count($itens) === 1 ? $itens[0] : [];
                $achados[] = $base + [
                    'onde' => TextoComprovante::valor('cartorio', $item['cartorio'] ?? '') ?: $r['orgao'],
                    'quando' => TextoComprovante::data($item['data_protesto'] ?? $item['data_inscricao'] ?? null),
                    'titulo' => $r['fato'], 'frase' => $r['frase'], 'selo' => $r['estado'], 'tom' => 'restricao', 'ref' => null,
                    '_parte' => 'consta:'.$assunto];

                continue;
            }
            $itens = ResultadoFonte::itens($chave, $r['bloco']);
            if (ResultadoFonte::processual($chave, $itens[0] ?? [])) {
                $fonte = app(FonteRegistry::class)->get($chave);
                $recurso = ($fonte instanceof FonteProcessual && $fonte->grausAtendidos() === [2])
                    || preg_match('/segundo_grau|_g2$|_(stj|tst|tse|stf)$|^(stj|tst|tse|stf)_/', $chave) === 1;
                foreach ($itens as $item) {
                    $campo = fn (string ...$campos) => array_values(array_filter(array_map(fn ($c) => TextoComprovante::valor($c, $item[$c] ?? ''), $campos)))[0] ?? '';
                    $numero = $campo('processo', 'numero', 'numero_processo', 'numero_cnj', 'cnj');
                    $digitos = preg_replace('/\D/', '', $numero);
                    // Só o CNJ identifica o mesmo processo entre fontes.
                    $id = strlen($digitos) === 20 ? $digitos : $chave.':'.$numero;
                    $consultada = $item['parte_consultada'] ?? '';
                    if (is_string($consultada) && ! str_contains($consultada, ':')) {
                        $rotulo = ($item['parte_consultada_polo'] ?? null) ?: $consultada ?: ResultadoFonte::papel($item);
                        if (is_string($rotulo) && $rotulo !== '') {
                            $item['parte_consultada'] = $rotulo.':';
                        }
                    }
                    $papel = LaudoPessoa::papel($item, $nome, $recurso || (int) ($item['grau'] ?? 0) > 1);
                    if ($numero !== '' && $papel !== null) {
                        $papeis[$id][$papel] = true;
                    }
                    if ($numero !== '' && ResultadoFonte::ativo($item)) {
                        $ativos[$id] = true;
                    }
                    if ($papel !== 'cobrada') {
                        continue;
                    }
                    $processos[$numero === '' ? $id.':'.count($processos) : $id] ??= ['assunto' => 'processos', 'titulo' => $campo('classe', 'assunto') ?: 'Processo',
                        'frase' => implode(', ', array_filter([$campo('tribunal') ?: strtoupper(Str::before($chave, '_')), $campo('orgao_julgador', 'orgao', 'vara')])),
                        'selo' => 'Parte ré', 'tom' => 'alerta',
                        'onde' => $campo('orgao_julgador', 'orgao', 'vara', 'tribunal'),
                        'quando' => TextoComprovante::data($campo('distribuicao', 'data_distribuicao', 'data_ajuizamento')),
                        'data' => TextoComprovante::data($campo('data_distribuicao', 'distribuicao', 'data_ajuizamento')),
                        'ref' => $numero ?: null, '_parte' => 'reu'] + $base;
                }
            } elseif (in_array($assunto, ['imoveis', 'veiculos'], true)) {
                foreach ($this->itensDeBem($r['bloco'], $itens) as $item) {
                    $bem = $this->bem($base, $item);
                    if ($bem === null) {
                        continue;
                    }
                    [$id, $cartao] = $bem;
                    $todosBens[$id] = $cartao;
                    if ($cartao['tom'] === 'alerta') {
                        unset($bens[$id]);
                        $achados[] = $cartao + ['_parte' => 'bem'];
                    } elseif (! in_array($id, array_column($achados, 'bem_id'), true)) {
                        $bens[$id] ??= $cartao;
                    }
                }
            }
            if (preg_match('/^registradores_(matricula|certidao)/', $chave) && ! isset($lidos[$h['resultado_id']])) {
                $lidos[$h['resultado_id']] = true;
                $resultado = $resultados->firstWhere('id', $h['resultado_id']);
                $leitura = $resultado ? $this->matricula->ler($resultado, app(AccountContext::class)) : null;
                $id = null;
                if (filled($leitura['matricula'] ?? null)) {
                    $bem = $this->bem($base, [
                        'matricula' => $leitura['matricula'], 'cartorio' => $leitura['cartorio'],
                        'cidade' => $leitura['cidade'], 'restricoes' => array_column($leitura['onus'] ?? [], 'tipo'),
                    ]);
                    if ($bem !== null) {
                        [$id, $cartao] = $bem;
                        $todosBens[$id] = $cartao;
                        if ($leitura['status'] === LeituraMatricula::STATUS_CONCLUIDA
                            && empty($leitura['onus']) && ! in_array($id, array_column($achados, 'bem_id'), true)) {
                            $bens[$id] ??= $cartao;
                        } elseif (! empty($leitura['onus'])) {
                            unset($bens[$id]);
                        }
                    }
                }
                if ($onus = $leitura['onus'] ?? []) {
                    $achados[] = $base + ['titulo' => implode(', ', array_unique(array_column($onus, 'tipo'))),
                        'frase' => (string) ($leitura['cartorio'] ?? ''), 'selo' => 'Ônus', 'tom' => 'alerta', 'ref' => $leitura['matricula'] ?? null,
                        '_parte' => 'onus', 'bem_id' => $id];
                }
            }
        }
        // Só projeta o que a origem disse. A própria lista consolidada inclui também autos sem detalhe.
        $leitura = [];
        foreach ($papeis + $ativos as $id => $_) {
            $lados = $papeis[$id] ?? [];
            $leitura[$id] = ['papel' => count($lados) === 1 ? array_key_first($lados) : null, 'ativo' => isset($ativos[$id])];
            if (count($lados) > 1) {
                unset($processos[$id]);
            }
        }
        $processos = array_values($processos);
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

        return [$achados, $reu, $bens, $todosBens, $leitura];
    }

    /** @return array{string, array}|null */
    /**
     * Bens que não chegam em lista: o veículo único da confirmação veicular (bloco plano, com as
     * restrições nele) e as parcelas do SIGEF. Sem isto, um carro bloqueado lia como limpo.
     */
    private function itensDeBem(array $bloco, array $itens): array
    {
        if ($itens !== []) {
            return $itens;
        }
        $parcelas = array_values(array_filter((array) ($bloco['parcelas'] ?? []), 'is_array'));
        if ($parcelas !== []) {
            return $parcelas;
        }

        return filled($bloco['placa'] ?? null) ? [$bloco] : [];
    }

    private function bem(array $base, array $item): ?array
    {
        // Na prévia, indisponibilidade da serventia descreve a busca, e não um ônus do bem.
        if ($base['chave'] === 'pesquisa_previa_bens') {
            unset($item['indisponivel']);
        }
        $placa = TextoComprovante::valor('placa', $item['placa'] ?? '');
        $matricula = TextoComprovante::valor('matricula', $item['matricula'] ?? $item['numero_matricula'] ?? '');
        $cartorio = TextoComprovante::valor('cartorio', $item['cartorio'] ?? '');
        $uf = TextoComprovante::valor('uf', $item['uf'] ?? '');
        $cidade = TextoComprovante::valor('cidade', $item['cidade'] ?? $item['municipio'] ?? '');
        $local = implode('/', array_filter([$cidade, $uf]));
        $parcela = trim((string) ($item['codigo_parcela'] ?? ''));
        if ($placa === '' && $matricula === '' && $parcela !== '') {
            $nome = TextoComprovante::valor('denominacao', $item['denominacao'] ?? '');
            $id = 'parcela:'.Str::slug($parcela);

            return [$id, $base + ['titulo' => $nome !== '' ? 'Imóvel rural '.$nome : 'Parcela rural certificada',
                'frase' => $local, 'onde' => $local, 'ref' => $parcela, 'bem_id' => $id, 'tom' => 'info', 'selo' => 'Encontrado']];
        }
        $titulo = AchadoEstudio::daBusca($placa !== ''
            ? ['campo' => 'placa', 'valor' => $placa, 'extra' => ['modelo' => $item['modelo'] ?? $item['marca_modelo'] ?? null]]
            : ['campo' => 'matricula', 'valor' => $matricula, 'extra' => ['cartorio' => $cartorio, 'uf' => $uf]]);
        if ($titulo === null) {
            return null;
        }
        $id = $placa !== '' ? 'placa:'.Str::slug($placa) : 'matricula:'.Str::slug($matricula.' '.$cartorio.' '.$local);
        $restricao = ResultadoFonte::restricoes($item);

        return [$id, $base + ['titulo' => $titulo, 'frase' => $local, 'onde' => $local ?: $cartorio, 'ref' => $placa ?: $matricula,
            'bem_id' => $id, 'tom' => $restricao !== '' ? 'alerta' : 'info',
            'selo' => $restricao ?: 'Encontrado']];
    }

    /** Cada total explícito substitui as suas linhas. Só somamos valores de dívida devolvidos pelas fontes. */
    private function dividas(array $lidas): array
    {
        $quantidade = 0;
        $centavos = null;
        $incompleto = false;
        $origens = [];
        $buscou = $respondeu = false;
        $semResposta = 0;
        $temDividaAtiva = (bool) array_filter($lidas, fn ($l) => in_array($l['chave'], ['pgfn_devedores', 'pge_sp_divida_ativa'], true)
            && in_array($l['r']['estado'], ['Consta', 'Encontrado'], true));
        foreach ($lidas as ['chave' => $chave, 'r' => $r]) {
            if ($chave === 'falencias' || FamiliaEstudio::daFonte($chave) !== 'dividas') {
                continue;
            }
            $buscou = true;
            if (in_array($r['estado'], self::SEM_RESPOSTA, true)) {
                // A faixa não pode dizer "Nenhuma" nem um total fechado com uma fonte de dívida sem resposta.
                $semResposta++;

                continue;
            }
            $respondeu = true;
            if (! in_array($r['estado'], ['Consta', 'Encontrado'], true)) {
                continue;
            }
            $bloco = $r['bloco'];
            $linhas = $bloco['protestos'] ?? ResultadoFonte::itens($chave, $bloco);
            $itens = array_merge(...array_map(fn ($linha) => (array) ($linha['debitos'] ?? [$linha]), array_filter((array) $linhas, 'is_array')));
            $total = max(1, (int) ($bloco['total_registros'] ?? 0), count($itens));
            $quantidade += $total;
            $origens[] = $r['orgao'] ?: $r['nome'];
            // O CADIN pode repetir a inscrição da dívida ativa: conta como registro, mas não soma de novo.
            if ($temDividaAtiva && in_array($chave, DividaEstudio::CADIN, true)) {
                continue;
            }
            $valor = TextoComprovante::centavos($bloco['valor_total'] ?? $bloco['total_divida'] ?? $bloco['total_protestado'] ?? null);
            // Total zerado com registro é a origem sem o valor (o CADIN omite o total), não dívida de R$ 0.
            if ($valor === 0) {
                $valor = null;
            }
            if ($valor === null) {
                $valores = array_filter(array_map(fn ($item) => is_array($item) ? TextoComprovante::centavos(
                    $item['valor_protestado'] ?? $item['valor_divida'] ?? $item['normalizado_valor_atualizado']
                        ?? $item['normalizad_valor_atualizado'] ?? $item['valor_atualizado'] ?? $item['valor'] ?? ($chave === 'pgfn_devedores' ? ($item['total'] ?? null) : null)
                ) : null, $itens), fn ($v) => $v !== null);
                $valor = count($valores) === $total ? array_sum($valores) : null;
            }
            if ($valor === null) {
                $incompleto = true;
            } else {
                $centavos = ($centavos ?? 0) + $valor;
            }
        }

        if ($incompleto) {
            $centavos = null;
        }

        return compact('buscou', 'respondeu', 'quantidade', 'centavos') + ['sem_resposta' => $semResposta, 'origens' => array_values(array_unique($origens))];
    }

    private function veredito(array $achados, int $reu, int $fontes, int $respondidas, array $bens): string
    {
        $restritos = count(array_filter($achados, fn ($a) => $a['_parte'] === 'bem'));
        $partes = [];
        foreach ($achados as $a) {
            $partes[$a['_parte']] ??= match ($a['_parte']) {
                'reu' => 'Parte ré em '.self::contar($reu, 'processo', 'processos'),
                'bem' => self::contar($restritos, 'bem com restrição', 'bens com restrição'),
                'onus' => 'Matrícula com ônus',
                default => $a['titulo'],
            };
        }
        $partes = array_slice(array_values($partes), 0, 2);
        $texto = implode(' e ', [$partes[0] ?? '', ...array_map(Str::lcfirst(...), array_slice($partes, 1))]);
        if ($bens !== []) {
            $encontrados = self::contar(count($bens), 'bem encontrado', 'bens encontrados');

            return $texto === '' ? Str::ucfirst($encontrados) : $texto.', com '.$encontrados;
        }
        if ($texto !== '') {
            return $texto;
        }

        return $respondidas < $fontes
            ? "Nada de atenção em {$respondidas} de {$fontes} fontes"
            : 'Nada de atenção nas '.self::contar($fontes, 'fonte', 'fontes');
    }

    /** As fontes por assunto, na ordem da ficha, com `outras` por último. */
    private function assuntos(array $lidas, bool $pj, int $conta): array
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
                'fontes' => array_map(function ($l) use ($conta) {
                    $bloco = $l['r']['bloco'];
                    $familia = FamiliaEstudio::daFonte(Str::before($l['chave'], ':'));
                    $url = $l['h']['comprovante_url'] ?? null;
                    $arquivo = $bloco['comprovante_arquivo'] ?? null;
                    $certidao = $familia === 'certidoes';
                    $pdf = $certidao && $url && is_string($arquivo) && str_starts_with($arquivo, 'comprovantes/'.$conta.'/')
                        && ! str_contains($arquivo, '..') && str_ends_with(strtolower($arquivo), '.pdf') && Storage::disk('local')->exists($arquivo);

                    return Arr::only($l['r'], ['nome', 'orgao', 'logo', 'estado', 'tom', 'fato', 'frase', 'linhas']) + [
                        'chave' => $l['chave'], 'data' => substr((string) ($l['h']['consultado_em'] ?? ''), 0, 10) ?: null,
                        'comprovante_url' => $url, 'resultado_id' => $l['h']['resultado_id'],
                        'familia' => $familia, 'pdf' => $pdf ? $url : null,
                        'emissao' => $certidao ? TextoComprovante::data($bloco['data_emissao'] ?? $bloco['emissao_data'] ?? $bloco['emissao'] ?? null) : null,
                        'validade' => $certidao
                            ? TextoComprovante::data($bloco['validade'] ?? $bloco['validade_ate'] ?? $bloco['data_validade'] ?? null)
                            : (collect($l['r']['linhas'])->firstWhere('rotulo', 'Válida até')['valor'] ?? null),
                        'itens' => $this->itens($l['chave'], $bloco),
                        'sancao' => SancaoEstudio::ler($l['chave'], $bloco),
                    ];
                }, $deste),
            ];
        }

        return $assuntos;
    }

    /** O texto de cada item é o da linha do comprovante em PDF (`ListaComprovante`), com o grupo (tribunal, cartório) na frente. */
    private function itens(string $chave, array $bloco): array
    {
        // O bloco salvo não traz as colunas: quem sabe o nome dos campos é a fonte.
        $fonte = app(FonteRegistry::class)->todas()[Str::before($chave, ':')] ?? null;
        $colunas = $fonte instanceof FonteSemComprovanteDaOrigem ? $fonte->colunasComprovante() : self::COLUNAS_PADRAO;
        $lista = ListaComprovante::de($chave, ResultadoFonte::itens($chave, $bloco), (array) ($bloco['colunas'] ?? $colunas), self::ITENS_MAX);
        $colunas = $lista['colunas'] ?? [];

        return array_values(array_filter(array_map(function (array $linha) use ($colunas) {
            $grupo = $linha['grupo'] === '' ? [] : explode(', ', $linha['grupo']);
            // Valor longo demais para a coluna desce para o detalhe da linha, sob o rótulo da coluna.
            $valores = array_map(fn ($campo) => $linha['celulas'][$campo] ?: ($linha['extra'][$colunas[$campo]['rotulo']] ?? ''), array_keys($colunas));

            return implode(', ', array_merge($grupo, array_diff(array_filter($valores), $grupo)));
        }, $lista['linhas'] ?? []), 'filled'));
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

    /** @var array<string, ?string> */
    private array $logos = [];

    /**
     * A logo do órgão como o resto do Estúdio a mostra: caminho servido em /images/orgaos.
     * A ficha do PDF devolve a mesma logo embutida (data URI), que a tela não carrega.
     */
    public function logo(string $fonte): ?string
    {
        $chave = Str::before($fonte, ':');

        return $this->logos[$chave] ??= app(EstudioController::class)
            ->marcaFonte(app(CatalogoFontesAvulsas::class), $chave)['logo'];
    }
}
