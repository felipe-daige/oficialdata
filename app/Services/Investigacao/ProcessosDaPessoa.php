<?php

namespace App\Services\Investigacao;

use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Services\Monitoramento\Estudio\CarteiraEstudio;
use App\Services\Relatorios\Conhecer\AchadosConhecer;
use App\Services\Relatorios\Conhecer\ComposicaoConhecer;
use App\Services\Relatorios\LeitorResultados;
use App\Support\Dinheiro;
use App\Support\Estudio\FamiliaEstudio;
use App\Support\FonteSensivel;
use App\Support\MesmoCredor;
use App\Support\Pdf\ResultadoFonte;
use App\Support\Pdf\TextoComprovante;
use App\Support\Reports\LaudoPessoa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final class ProcessosDaPessoa
{
    public function __construct(private LeitorResultados $leitor) {}

    /** Histórico do mais recente ao mais antigo. O recorte vem depois do confronto entre fontes. */
    public function ler(array $historico, string $nome, ?int $conta = null): array
    {
        $fontes = $itens = $valores = $lados = $tribunais = [];
        foreach ($historico as $linha) {
            $chave = $linha['chave'];
            if (FonteSensivel::visivelNoEstudio($chave) && FamiliaEstudio::categoria($chave) === 'processos') {
                $fontes[$chave] ??= $linha;
            }
        }
        $falhas = 0;
        foreach ($fontes as $chave => $linha) {
            $sigla = ComposicaoConhecer::tribunal($chave);
            $nomeTribunal = $sigla ? strtoupper($sigla) : ($linha['origem'] ?? $chave);
            $dados = [$chave => $linha['bloco'] ?? []];
            $registros = array_values(array_filter($this->leitor->registros($dados, $chave), 'is_array'));
            $publicado = $linha['bloco']['total_registros'] ?? $linha['bloco']['total_processos'] ?? null;
            $total = max(count($registros), is_numeric($publicado) ? (int) $publicado : 0);
            $situacao = $this->leitor->situacao($dados, $chave);
            $respondeu = LeituraDaFicha::respondeu($linha) && ($total > 0 || $situacao === LeitorResultados::NEGATIVA
                || is_numeric($publicado) && (int) $publicado === 0
                || is_array($linha['bloco']['processos'] ?? $linha['bloco']['registros'] ?? $linha['bloco']['resultados'] ?? null));
            $falhas += (int) ! $respondeu;
            $ids = [];
            if ($respondeu) {
                $recurso = preg_match('/segundo_grau|_g2$|^(stj|tst|tse|stf)$|_(stj|tst|tse|stf)$/', $chave) === 1;
                foreach ($registros as $i => $r) {
                    $papel = LaudoPessoa::papel($r, $nome, $recurso)
                        ?? LaudoPessoa::papel(['classe' => $r['classe'] ?? '', 'parte_consultada' => ResultadoFonte::papel($r).':'], $nome, $recurso);
                    $item = $this->item($r, $nome, $this->lado($papel), $chave, "{$chave}:{$i}", $nomeTribunal, $linha['detalhes_url'] ?? null);
                    $id = $item['id'];
                    $ids[$id] = true;
                    if ($item['ativo']) {
                        $valores[$id] ??= $item['valor'];
                    }
                    // Um zero publicado entra no cálculo histórico da ficha, mas a gaveta só exibe valores reais.
                    $item['valor'] = $item['valor'] ?: null;
                    if ($item['lado'] !== 'sem_lado') {
                        $lados[$id][$item['lado']] = true;
                    }
                    $itens[$id] = isset($itens[$id]) ? $this->juntar($itens[$id], $item) : $item;
                }
            }
            $grupo = $sigla ?? $chave;
            $tribunais[$grupo] ??= ['sigla' => $sigla, 'nome' => $nomeTribunal, 'chave' => $chave, 'url' => $linha['detalhes_url'] ?? null,
                'em' => TextoComprovante::data($linha['consultado_em'] ?? null), 'falhou' => false, 'ids' => [], 'total_fonte' => 0,
                'positivo' => false];
            $t = &$tribunais[$grupo];
            $t['falhou'] = $t['falhou'] || ! $respondeu;
            $t['ids'] += $ids;
            $t['fontes'][$chave] = true;
            if ($respondeu) {
                $t['total_fonte'] = max($t['total_fonte'], $total);
                $t['positivo'] = $t['positivo'] || $situacao === LeitorResultados::POSITIVA;
            }
            unset($t);
        }

        // Total informado sem linha correspondente fica apenas na contagem da ficha e em publicado.
        foreach ($tribunais as &$tribunal) {
            $tribunal['extra'] = max(0, $tribunal['total_fonte'] - count($tribunal['ids']));
        }
        unset($tribunal);

        foreach ($itens as $id => &$item) {
            if (count($lados[$id] ?? []) > 1) {
                $item['lado'] = 'sem_lado';
            }
            if ($item['lado'] === 'sem_lado') {
                $item['contra'] = null;
                $item['contrapartes'] = [];
            }
        }
        unset($item);

        if ($conta !== null) {
            $this->completarPelaCarteira($itens, $valores, $conta);
        }

        return compact('itens', 'tribunais', 'falhas', 'valores');
    }

    public function doRelatorio(array $processo, string $nome, string $tribunal, int $conta): array
    {
        $item = $this->item($processo['r'], $nome, $this->lado($processo['lado']), $processo['fonte'], $processo['chave'], $tribunal, null);
        $item['valor'] = $item['valor'] ?: null;
        $itens = [$item['id'] => $item];
        $valores = [];
        $this->completarPelaCarteira($itens, $valores, $conta);

        return $itens[$item['id']];
    }

    private function completarPelaCarteira(array &$itens, array &$valores, int $conta): void
    {
        $numeros = array_filter(array_column($itens, 'cnj'));
        if ($numeros === []) {
            return;
        }

        $carteira = $this->comUltimoAto(Processo::comArquivados()->where('user_id', $conta)
            ->whereNull('excluido_em')->whereIn('numero_cnj', $numeros)
            ->select(['id', 'numero_cnj', 'monitorado', 'ativo', 'classe', 'assunto', 'vara', 'juiz', 'valor_acao',
                'distribuicao_em', 'extras', 'fonte_chave', 'ultima_vez_visto_em', 'ultima_verificacao_em']))->get();

        foreach ($carteira as $processo) {
            $item = &$itens[$processo->numero_cnj];
            $this->completarItem($item, $processo);
            if ($item['carteira']['lido'] && $item['ativo']) {
                $valores[$item['id']] ??= $item['valor'];
            }
            unset($item);
        }
    }

    public function daCarteira(int $conta, int $id, CarteiraEstudio $carteira): array
    {
        $processo = $this->comUltimoAto($carteira->comPartes($conta)->select([
            'processos.id', 'numero_cnj', 'numero_formatado', 'tribunal', 'grau', 'polos', 'cliente_id', 'participante_id', 'pessoa_id',
            'monitorado', 'ativo', 'classe', 'assunto', 'vara', 'juiz', 'valor_acao', 'distribuicao_em', 'extras',
            'fonte_chave', 'ultima_vez_visto_em', 'ultima_verificacao_em',
        ]))->findOrFail($id);
        $partes = $carteira->identificar($processo);
        $lado = $this->lado($carteira->lado($processo));
        $opostas = match ($lado) {
            're' => $partes['parties']['ativo'],
            'autora' => $partes['parties']['passivo'],
            default => [],
        };
        $cnj = $processo->numero_cnj;
        $item = [
            'id' => $cnj, 'numero' => $partes['cnj'], 'cnj' => $cnj,
            'fonte' => $processo->fonte_chave, 'tribunal' => $partes['court'], 'lado' => $lado,
            'detalhado' => false, 'classe' => null, 'assunto' => null, 'vara' => null, 'juiz' => null,
            'contra' => $opostas ? implode(' | ', $opostas) : null,
            'contrapartes' => $this->nomesSeguros($opostas),
            'partes' => implode(' × ', array_filter([$partes['a'], $partes['b']])) ?: null,
            'valor' => null, 'distribuido_em' => null, 'ato_em' => null, 'ato' => null, 'ativo' => null,
            'url' => null, 'carteira' => null,
        ];
        $this->completarItem($item, $processo, direto: true);

        return $item;
    }

    private function comUltimoAto(Builder $query): Builder
    {
        $atos = ProcessoMovimentacao::whereColumn('processo_id', 'processos.id')
            ->where(fn ($q) => $q->whereNull('rotulo')->orWhere('rotulo', '!=', 'djen'));
        $ultimo = (clone $atos)->visiveisNoEstudio()->orderByDesc('data')->orderByDesc('id')->limit(1);

        return $query->addSelect([
            'ato_em' => (clone $ultimo)->select('data'), 'ato' => (clone $ultimo)->select('texto'),
        ])->withExists(['movimentacoes as tem_leitura_tribunal' => fn ($q) => $q
            ->where(fn ($q) => $q->whereNull('rotulo')->orWhere('rotulo', '!=', 'djen'))]);
    }

    private function completarItem(array &$item, Processo $processo, bool $direto = false): void
    {
        $extras = (array) $processo->extras;
        // Uma tentativa de verificação ou uma publicação do DJEN, sozinha, não comprova leitura.
        $lido = $processo->tem_leitura_tribunal || isset($extras['ficha_lida_em'])
            || ($processo->fonte_chave !== null && $processo->fonte_chave !== 'djen'
                && $processo->ultima_vez_visto_em !== null && $processo->ultima_verificacao_em !== null);
        $item['carteira'] = ['id' => $processo->id, 'monitorado' => $processo->monitorado, 'lido' => $lido];
        if (! $lido && ! $direto) {
            return;
        }

        $situacao = AchadosConhecer::texto($extras['situacao_tribunal'] ?? $extras['situacao'] ?? null);
        $campos = [
            'classe' => AchadosConhecer::texto($processo->classe), 'assunto' => AchadosConhecer::texto($processo->assunto),
            'vara' => AchadosConhecer::texto($processo->vara), 'juiz' => AchadosConhecer::texto($processo->juiz),
            'valor' => ((float) $processo->valor_acao) ?: null,
            'distribuido_em' => $processo->distribuicao_em?->toDateString(),
            'ativo' => $situacao === null && $lido && $processo->ativo === false
                ? false : $this->ativo(['situacao' => $situacao], $situacao),
        ];
        foreach ($campos as $campo => $valor) {
            $item[$campo] ??= $valor;
        }
        $this->juntarAto($item, $processo->ato_em, $processo->ato);
        $item['detalhado'] = $item['detalhado'] || $item['ato_em'] !== null || $item['ato'] !== null
            || $item['ativo'] !== null || $situacao !== null || array_filter($campos) !== [];
    }

    private function lado(?string $papel): string
    {
        return match ($papel) {
            'cobrada' => 're',
            'autora' => 'autora',
            default => 'sem_lado',
        };
    }

    private function item(array $r, string $nome, string $lado, string $fonte, string $chave, string $tribunal, ?string $url): array
    {
        $numero = AchadosConhecer::texto($r['processo'] ?? $r['numero'] ?? $r['numero_processo'] ?? $r['numero_cnj'] ?? $r['cnj'] ?? null);
        $digitos = Processo::normalizarNumero($numero);
        $cnj = strlen($digitos) === 20 ? $digitos : null;
        $valor = Dinheiro::lerReais($r['normalizado_valor_acao'] ?? $r['normalizado_valor_causa']
            ?? $r['valor_acao'] ?? $r['valor_causa'] ?? $r['valor'] ?? $r['valor_da_causa'] ?? null);
        $classe = AchadosConhecer::texto($r['classe'] ?? $r['classe_judicial'] ?? null);
        $situacao = AchadosConhecer::texto($r['situacao'] ?? $r['status'] ?? null);
        $partes = $this->partes($r);
        $movimento = $r['ultima_movimentacao'] ?? $r['ultima_movimentacao_texto'] ?? $r['ultimo_andamento'] ?? $r['ultimo_movimento'] ?? null;
        [$atoEm, $ato] = $this->andamento($movimento, $r['data_ultima_movimentacao'] ?? $r['data_ultimo_andamento'] ?? null);
        $inicio = AchadosConhecer::inicio($r);
        $distribuidoEm = $inicio ? implode('-', array_reverse(explode('/', $inicio))) : null;
        $outroPolo = $r[$lado === 're' ? 'polo_ativo' : 'polo_passivo'] ?? null;
        [$contra, $contrapartes] = $this->contraparte($partes, $lado, $nome, $r['parte_consultada'] ?? null, $outroPolo);

        return [
            'id' => $cnj ?? $chave, 'numero' => Processo::formatarNumero($cnj) ?? $numero, 'cnj' => $cnj,
            'fonte' => $fonte, 'tribunal' => $tribunal, 'lado' => $lado,
            'detalhado' => $classe !== null || $valor || $atoEm || $ato || $situacao !== null,
            'classe' => $classe, 'assunto' => AchadosConhecer::texto($r['assunto'] ?? $r['assunto_principal'] ?? $r['assuntos'] ?? null),
            'vara' => AchadosConhecer::texto($r['vara'] ?? $r['orgao_julgador'] ?? $r['orgao_julgador_nome'] ?? $r['foro'] ?? $r['orgao'] ?? null),
            'juiz' => AchadosConhecer::texto($r['juiz'] ?? $r['relator'] ?? null),
            'contra' => $contra, 'contrapartes' => $contrapartes,
            'partes' => $partes, 'valor' => $valor, 'distribuido_em' => $distribuidoEm,
            'ato_em' => $atoEm, 'ato' => $ato, 'ativo' => $this->ativo($r, $situacao),
            'url' => $url, 'carteira' => null,
        ];
    }

    /** Suspenso, em grau de recurso e afins não são andamento nem encerramento: a origem não respondeu isso. */
    private function ativo(array $r, ?string $situacao): ?bool
    {
        return match (true) {
            $situacao === null => null,
            ResultadoFonte::ativo($r) => true,
            preg_match('/baixad|arquivad|encerrad|extint|finalizad|transitad/', self::normalizar($situacao)) === 1 => false,
            default => null,
        };
    }

    private function partes(array $r): ?string
    {
        if ($partes = AchadosConhecer::texto($r['partes'] ?? null)) {
            return $partes;
        }

        $polos = [];
        foreach (['polo_ativo' => 'Autor', 'polo_passivo' => 'Réu'] as $campo => $rotulo) {
            foreach ((array) ($r[$campo] ?? []) as $parte) {
                $parte = is_array($parte) ? ($parte['nome'] ?? null) : $parte;
                if (is_string($parte) && trim($parte) !== '') {
                    $polos[] = $rotulo.': '.trim($parte);
                }
            }
        }

        return $polos ? implode('; ', $polos) : AchadosConhecer::texto($r['parte_consultada'] ?? null);
    }

    private function juntar(array $a, array $b): array
    {
        $peso = static fn ($p) => [
            $p['detalhado'],
            count(array_filter([$p['classe'], $p['valor'], $p['ato'], $p['ato_em'], $p['vara'], $p['juiz']])),
            $p['ato_em'],
        ];
        if ($peso($b) > $peso($a)) {
            [$a, $b] = [$b, $a];
        }
        $this->juntarAto($a, $b['ato_em'], $b['ato']);
        if ($a['contra'] === null) {
            $a['contra'] = $b['contra'];
            $a['contrapartes'] = $b['contrapartes'];
        }
        unset($b['ato_em'], $b['ato'], $b['contra'], $b['contrapartes']);
        foreach ($b as $campo => $valor) {
            $a[$campo] ??= $valor;
        }
        if ($a['lado'] === 'sem_lado') {
            $a['lado'] = $b['lado'];
        }
        if ($b['ativo']) {
            $a['ativo'] = true;
        }

        return $a;
    }

    private function juntarAto(array &$item, ?string $data, ?string $texto): void
    {
        // Data e texto pertencem ao mesmo ato, mesmo quando a outra consulta tem mais detalhes.
        if ($data > $item['ato_em']) {
            $item['ato_em'] = $data;
            $item['ato'] = $texto;
        } elseif ($data === $item['ato_em']) {
            $item['ato'] ??= $texto;
        }
    }

    private function contraparte(?string $partes, string $lado, string $nome, mixed $consultada, mixed $outroPolo): array
    {
        if (! $partes || $lado === 'sem_lado') {
            return [null, []];
        }
        $alvos = [self::normalizar($nome)];
        if (is_string($consultada)) {
            $alvos[] = self::normalizar(Str::after($consultada, ':'));
        }
        $alvos = array_filter(array_map(fn ($alvo) => preg_replace('/ e outr[oa]s?$/', '', $alvo), $alvos));
        $oposto = $lado === 're' ? 'autora' : 'cobrada';
        $textos = [];
        $estruturado = is_array($outroPolo) && array_is_list($outroPolo) && $outroPolo !== [];
        if ($estruturado) {
            $textos = array_map(fn ($parte) => is_array($parte) ? ($parte['nome'] ?? null) : $parte, $outroPolo);
        } else {
            foreach (preg_split('/;\s*(?=[\p{L}_(). \/-]+:)/u', $partes) ?: [] as $parte) {
                if (str_contains($parte, ':') && LaudoPessoa::papel(['parte_consultada' => trim($parte)], '') === $oposto) {
                    array_push($textos, ...(preg_split('/[|×]/u', Str::after($parte, ':')) ?: []));
                }
            }
        }
        $opostas = [];
        foreach ($textos as $texto) {
            if (! is_string($texto)) {
                continue;
            }
            $outro = trim((string) preg_replace('/[\s,]*\badvogad[oa]s?\s*:.*$/iu', '', $texto));
            $limpo = self::normalizar($outro);
            if ($limpo === '' || str_contains($limpo, '(advogad')) {
                continue;
            }
            foreach ($alvos as $alvo) {
                if ($alvo !== '' && (str_contains($limpo, $alvo) || str_contains($alvo, $limpo))) {
                    continue 2;
                }
            }

            $opostas[] = $outro;
        }

        $nomes = $this->nomesSeguros($opostas, $estruturado);

        return [$opostas ? implode(' | ', $opostas) : null, $nomes];
    }

    private function nomesSeguros(array $textos, bool $estruturado = false): array
    {
        $nomes = [];
        foreach ($textos as $texto) {
            $nome = trim($texto);
            // A vírgula e o "e" também fazem parte de nomes. Sem separação inequívoca, fica só o texto.
            if (preg_match('/[;:|×]|\be\s+outr[oa]s?\b|\b(?:CPF|CNPJ)\b|\p{N}{7,}|\(advogad/iu', $nome)
                || (! $estruturado && preg_match('/,|\s+e\s+|\s\/\s/iu', $nome))) {
                return [];
            }
            $nomes[self::normalizar($nome)] ??= $nome;
        }

        return array_values($nomes);
    }

    private function andamento(mixed $movimento, mixed $data): array
    {
        if (is_array($movimento)) {
            $data = $movimento['data'] ?? $data;
            $movimento = $movimento['texto'] ?? $movimento['descricao'] ?? $movimento['movimento'] ?? null;
        }
        $ato = AchadosConhecer::texto($movimento);
        if (preg_match('~^(\d{4}-\d{2}-\d{2}|\d{2}[/.-]\d{2}[/.-]\d{4})(?:[ T](?:às )?\d{2}:\d{2}(?::\d{2})?)?\s*[:—–-]?\s*~u', $ato ?? '', $m)) {
            $data = $m[1];
            $ato = trim(substr($ato, strlen($m[0]))) ?: null;
        }
        $dia = TextoComprovante::data(AchadosConhecer::texto($data));

        return [$dia ? implode('-', array_reverse(explode('/', $dia))) : null, $ato];
    }

    private static function normalizar(string $texto): string
    {
        return Str::squish(mb_strtolower(Str::ascii($texto)));
    }

    public function pagina(array $leitura, array $pedido): array
    {
        $itens = $leitura['itens'];
        $extra = 0;
        $ids = [];
        foreach ($leitura['tribunais'] as $t) {
            if (isset($pedido['fontes']) && ! array_intersect($pedido['fontes'], array_keys($t['fontes']))) {
                continue;
            }
            $ids += $t['ids'];
            $extra += $t['extra'];
        }
        $recorte = array_intersect_key($itens, $ids);
        if (isset($pedido['lado'])) {
            $recorte = array_filter($recorte, fn ($p) => $p['lado'] === $pedido['lado']);
            if ($pedido['lado'] !== 'sem_lado') {
                $extra = 0;
            }
        }
        if (isset($pedido['contra'])) {
            $contra = MesmoCredor::chave($pedido['contra']);
            $recorte = $contra === null ? [] : array_filter($recorte, fn ($p) => MesmoCredor::chave($p['contra']) === $contra);
            $extra = 0;
        }
        $total = count($recorte);
        $publicado = $extra ? $total + $extra : null;
        $contagens = ['ativos' => 0, 're' => 0, 'autora' => 0, 'sem_lado' => 0];
        $resumo = ['recentes' => 0, 'parados' => 0, 'mesmo_nome' => null, 'detalhados' => 0];
        $dia = today('America/Sao_Paulo');
        $hoje = $dia->toDateString();
        $limite = $dia->copy()->subDays(30)->toDateString();
        $antigo = $dia->subDays(365)->toDateString();
        $tribunais = $nomes = [];
        $grupos = ['ativos' => [], 'recentes' => [], 'parados' => [], 'mesmo_nome' => []];
        foreach ($recorte as $id => $p) {
            $contagens[$p['lado']]++;
            $tribunais[$p['tribunal']] = ($tribunais[$p['tribunal']] ?? 0) + 1;
            $resumo['detalhados'] += (int) $p['detalhado'];
            if ($p['ativo'] === true) {
                $grupos['ativos'][$id] = true;
            }
            if ($p['detalhado'] && $p['ato_em'] >= $limite && $p['ato_em'] <= $hoje) {
                $grupos['recentes'][$id] = true;
            }
            if ($p['detalhado'] && $p['ativo'] && $p['ato_em'] !== null && $p['ato_em'] <= $antigo) {
                $grupos['parados'][$id] = true;
            }
            if ($p['contra'] !== null) {
                $chave = self::normalizar($p['contra']);
                $nomes[$chave]['nome'] ??= $p['contra'];
                $nomes[$chave]['ids'][$id] = true;
            }
        }
        $contagens['ativos'] = count($grupos['ativos']);
        $contagens['tribunais'] = [];
        arsort($tribunais);
        foreach ($tribunais as $nome => $n) {
            $contagens['tribunais'][] = compact('nome', 'n');
        }
        $resumo['recentes'] = count($grupos['recentes']);
        $resumo['parados'] = count($grupos['parados']);
        foreach ($nomes as $grupo) {
            $n = count($grupo['ids']);
            if ($n >= 2 && $n > count($grupos['mesmo_nome'])) {
                $grupos['mesmo_nome'] = $grupo['ids'];
                $resumo['mesmo_nome'] = ['nome' => $grupo['nome'], 'n' => $n];
            }
        }

        $busca = self::normalizar($pedido['busca'] ?? '');
        $digitos = Processo::normalizarNumero($busca);
        $detalhados = 0;
        $lista = [];
        foreach ($recorte as $id => $p) {
            if (isset($pedido['filtro']) && ! isset($grupos[$pedido['filtro']][$id])
                || isset($pedido['filtro_lado']) && $pedido['filtro_lado'] !== $p['lado']
                || isset($pedido['tribunal']) && $pedido['tribunal'] !== $p['tribunal']) {
                continue;
            }
            if ($busca !== '' && ! (strlen($digitos) > 4 && str_contains(Processo::normalizarNumero($p['numero']), $digitos))
                && ! str_contains(self::normalizar(implode(' ', [$p['numero'], $p['classe'], $p['assunto'], $p['vara'], $p['contra'], $p['partes']])), $busca)) {
                continue;
            }
            $lista[] = $p;
            $detalhados += (int) $p['detalhado'];
        }
        $achados = count($lista);
        $campo = match ($pedido['ordem'] ?? 'valor') {
            'novo' => 'distribuido_em',
            'ato' => 'ato_em',
            default => 'valor',
        };
        usort($lista, static fn ($a, $b) => ($b['detalhado'] <=> $a['detalhado'])
            ?: (($a[$campo] === null) <=> ($b[$campo] === null))
            ?: ($b[$campo] <=> $a[$campo]) ?: strcmp($a['id'], $b['id']));
        $inicio = (int) ($pedido['inicio'] ?? 0);
        $fim = $inicio + 12;
        // Quem chega por um processo já recebe as páginas até ele, sem uma chamada por página.
        foreach (isset($pedido['ate']) ? $lista : [] as $i => $p) {
            if (($p['cnj'] ?? $p['numero']) === $pedido['ate']) {
                $fim = max($fim, 12 * (intdiv($i, 12) + 1));
                break;
            }
        }
        $itens = array_slice($lista, $inicio, $fim - $inicio);

        return compact('total', 'publicado', 'achados', 'detalhados', 'contagens', 'resumo', 'inicio', 'itens');
    }
}
