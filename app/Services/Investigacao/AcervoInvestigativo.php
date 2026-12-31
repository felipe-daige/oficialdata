<?php

namespace App\Services\Investigacao;

use App\Models\Cliente;
use App\Models\Investigacao;
use App\Models\Participante;
use App\Models\Processo;
use App\Services\Monitoramento\Estudio\CarteiraEstudio;
use App\Services\Monitoramento\PolosProcesso;
use App\Support\Documento;
use App\Support\NomeFonte;
use App\Support\Pdf\OrigemComprovante;
use App\Support\TrilhaConta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AcervoInvestigativo
{
    public function __construct(private GrafoService $grafo) {}

    public function registrar(int $conta, string $doc, ?string $nome, string $tipo, string $ref, string $fonte, string $papel, ?int $caso = null, ?int $partida = null): int
    {
        $doc = Documento::normalizar($doc);
        if (! Documento::valido($doc)) {
            throw new \InvalidArgumentException('Documento inválido');
        }
        $chave = ['user_id' => $conta, 'documento' => $doc];
        DB::table('pessoas')->insertOrIgnore($chave);
        $pessoa = DB::table('pessoas')->where($chave);
        $id = (int) $pessoa->value('id');
        $nome = $this->nomeInformado($doc, $nome);
        if ($nome !== null) {
            $pessoa->whereNull('nome')->update(['nome' => $nome]);
        }
        DB::table('pessoa_origens')->insertOrIgnore($this->origem($conta, $id, $tipo, $ref, $fonte, $papel, $caso, $partida));

        return $id;
    }

    public function nomeInformado(string $doc, ?string $nome): ?string
    {
        return trim((string) $nome) !== '' && $nome !== Documento::formatar($doc) && $nome !== $doc ? trim($nome) : null;
    }

    public function origem(int $conta, int $id, string $tipo, string $ref, string $fonte, string $papel, ?int $caso, ?int $partida): array
    {
        return [
            'user_id' => $conta, 'pessoa_id' => $id, 'investigacao_id' => $caso,
            'partida' => $partida, 'tipo' => $tipo, 'referencia' => $ref, 'fonte' => $fonte, 'papel' => $papel,
            'evento' => hash('sha256', json_encode([$id, $tipo, $ref, $fonte, $papel, $caso, $partida], JSON_THROW_ON_ERROR)),
        ];
    }

    /**
     * Cada partida é outro documento do mesmo lote. Resolver os IDs juntos preserva os vínculos
     * mesmo quando uma pessoa é alvo de uma consulta e parente em outra.
     *
     * @param  list<array{documento:string,nome:?string,tipo:string,ref:string,fonte:string,papel:string,partida:?string,alvo?:?string}>  $registros
     */
    public function registrarResultados(int $conta, array $registros): bool
    {
        return $this->registrarLote($conta, $registros)[1];
    }

    /**
     * A ficha de quem a carteira de processos liga ao processo: o participante ou, sem ele, o
     * cliente, como no grupo por pessoa da carteira (`ListasEstudio`). Grava só o que a conta já
     * tem, sem consulta. Documento inválido ou ausente não cria ficha: a pessoa fica no grupo.
     */
    public function registrarParteDoProcesso(Processo $processo): int
    {
        return $this->registrarProcessos((int) $processo->user_id, [$processo]);
    }

    /**
     * As fichas dos processos que a carteira já tinha antes de a ficha nascer com o vínculo.
     * Idempotente: ficha e origem são únicas, e o nome só preenche ficha sem nome.
     */
    public function preencherFichasDaCarteira(int $conta): int
    {
        $registrados = 0;
        app(CarteiraEstudio::class)->visiveis($conta)
            ->where(fn ($q) => $q->whereNotNull('participante_id')->orWhereNotNull('cliente_id'))
            ->select(['id', 'user_id', 'participante_id', 'cliente_id', 'fonte_chave', 'polos'])
            ->chunkById(500, function ($processos) use ($conta, &$registrados) {
                $registrados += $this->registrarProcessos($conta, $processos->all());
            });

        return $registrados;
    }

    /** @param  list<Processo>  $processos */
    private function registrarProcessos(int $conta, array $processos): int
    {
        $ids = fn (string $campo) => array_values(array_unique(array_filter(array_map(fn ($p) => $p->{$campo}, $processos))));
        // Cadastro de outra conta não conta, como no agrupamento da carteira.
        $participantes = Participante::where('user_id', $conta)->whereKey($ids('participante_id'))
            ->get(['id', 'documento', 'razao_social'])->keyBy('id');
        $clientes = Cliente::where('user_id', $conta)->whereKey($ids('cliente_id'))
            ->get(['id', 'documento', 'tipo_pessoa', 'nome', 'razao_social', 'nome_fantasia'])->keyBy('id');
        $polos = app(PolosProcesso::class);
        $registros = [];
        foreach ($processos as $processo) {
            $parte = $participantes->get($processo->participante_id) ?? $clientes->get($processo->cliente_id);
            $doc = Documento::normalizar((string) $parte?->documento);
            if (! $parte || ! Documento::valido($doc)) {
                continue;
            }
            $nome = trim((string) ($parte instanceof Cliente ? $parte->nomeExibicao() : $parte->razao_social));
            $registros[] = [
                'documento' => $doc, 'nome' => $nome, 'tipo' => 'processo', 'ref' => (string) $processo->id,
                'fonte' => (string) ($processo->fonte_chave ?: 'processo'),
                // O polo em que o nome aparece. Sem casamento seguro, "parte", sem chutar o lado.
                'papel' => ($nome !== '' ? $polos->ladoDoCliente($processo, $nome)['papel'] ?? null : null) ?? 'parte',
            ];
        }
        $this->registrarLote($conta, $registros);

        return count($registros);
    }

    /** Documentos do bloco ou da rede. Na ficha, a partida já pertence ao acervo. */
    private function registrarLote(int $conta, array $registros, ?int $caso = null, ?int $partida = null): array
    {
        if (! $registros) {
            return [[], false];
        }

        $fichas = [];
        foreach ($registros as $registro) {
            $doc = $registro['documento'];
            $fichas[$doc]['documento'] = $doc;
            $fichas[$doc]['nome'] ??= $this->nomeInformado($doc, $registro['nome']);
        }

        return DB::transaction(function () use ($conta, $fichas, $registros, $caso, $partida) {
            // O primeiro nome informado só preenche uma ficha sem nome, inclusive sob concorrência.
            $mudancas = DB::affectingStatement('
                insert into pessoas (user_id, documento, nome)
                select ?, documento, nome from jsonb_to_recordset(?::jsonb) as f(documento text, nome text)
                order by documento
                on conflict (user_id, documento) do update set nome = excluded.nome
                where pessoas.nome is null and excluded.nome is not null
            ', [$conta, json_encode(array_values($fichas), JSON_THROW_ON_ERROR)]);
            $ids = DB::table('pessoas')->where('user_id', $conta)
                ->whereIn('documento', array_keys($fichas))->pluck('id', 'documento');

            foreach (array_chunk($registros, 500) as $bloco) {
                $origens = [];
                foreach ($bloco as $r) {
                    $origens[] = $this->origem($conta, $ids[$r['documento']], $r['tipo'], $r['ref'], $r['fonte'],
                        $r['papel'], $caso, isset($r['partida']) ? $ids[$r['partida']] : $partida);
                }
                $mudancas += DB::table('pessoa_origens')->insertOrIgnore($origens);
            }

            return [$ids->all(), $mudancas > 0];
        });
    }

    private function redeLocal(int $conta, string $doc): array
    {
        // O motor legado remove letras dos documentos. Uma raiz alfanumérica nunca vira CPF.
        $rede = ctype_digit($doc) ? $this->grafo->derivarLocal($conta, $doc, 2) : [
            'raiz' => 'pj_'.$doc, 'nos' => [['id' => 'pj_'.$doc, 'documento' => $doc, 'rotulo' => Documento::formatar($doc), 'estado' => 'raiz', 'tipo_pessoa' => 'PJ', 'sub' => Documento::formatar($doc)]],
            'arestas' => [], 'truncado' => false,
        ];
        $rede['raiz'] = (strlen($doc) === 11 ? 'pf_' : 'pj_').$doc;

        return $rede;
    }

    /** A ficha lê apenas o acervo local e registra a procedência dos documentos ligados. */
    public function perfil(int $conta, object $pessoa, bool $somenteLocais = false, ?int $casoSelecionado = null): array
    {
        $rede = $this->redeLocal($conta, $pessoa->documento);
        foreach ($rede['nos'] as &$no) {
            if (($no['tipo_informacao'] ?? '') === 'localizacao') {
                $partes = \App\Support\Mapas\EnderecoTexto::partes((string) ($no['sub'] ?? ''));
                foreach (['logradouro', 'numero', 'complemento', 'bairro', 'cep'] as $campo) {
                    $no[$campo] = $partes[$campo] ?? null;
                }
                $no['cidade'] = $partes['municipio'] ?? $partes['cidade'] ?? null;
                $no['uf'] = $partes['uf'] ?? null;
            }
        }
        unset($no);
        if ($somenteLocais) {
            // Escolher não abre a ficha e não registra os vínculos encontrados no grafo.
            // A cidade só nomeia o endereço na linha do cartório do Completar Ficha.
            $locais = collect($rede['nos'])->where('tipo_informacao', 'localizacao')->keyBy('id');
            $arestas = collect($rede['arestas'])->filter(fn ($a) => ($a['de'] === $rede['raiz'] && $locais->has($a['para']))
                || ($a['para'] === $rede['raiz'] && $locais->has($a['de'])));
            $ligados = $arestas->pluck('de')->merge($arestas->pluck('para'));

            return ['rede' => [
                'raiz' => $rede['raiz'],
                'nos' => $locais->only($ligados)->values()->map(fn ($n) => \Illuminate\Support\Arr::only($n, ['id', 'tipo_informacao', 'uf', 'cidade'])),
                'arestas' => $arestas->values()->map(fn ($a) => \Illuminate\Support\Arr::only($a, ['de', 'para', 'visto_em'])),
            ]];
        }
        if (app(\App\Support\AccountContext::class)->permits('processos')) {
            $this->processos($conta, $rede);
        }
        $raiz = $rede['raiz'];
        $nos = collect($rede['nos'])->keyBy('id');
        $pessoas = [$raiz => $pessoa->id];
        $registros = $documentos = [];
        foreach ($rede['arestas'] as $a) {
            if ($a['de'] !== $raiz && $a['para'] !== $raiz) {
                continue;
            }
            $id = $a['de'] === $raiz ? $a['para'] : $a['de'];
            $no = $nos->get($id);
            if (! in_array($no['tipo_pessoa'] ?? '', ['PF', 'PJ'], true) || ! Documento::valido($no['documento'] ?? '')) {
                continue;
            }
            foreach (array_unique($a['fontes'] ?? [$a['fonte'] ?? $a['origem'] ?? 'acervo']) as $fonte) {
                $documentos[$id] = Documento::normalizar($no['documento']);
                $registros[] = [
                    'documento' => $documentos[$id], 'nome' => $no['rotulo'] ?? null, 'tipo' => 'vinculo',
                    'ref' => $a['id'], 'fonte' => $fonte ?: 'acervo', 'papel' => $a['rotulo'] ?? 'Vínculo',
                ];
            }
        }
        [$ids] = $this->registrarLote($conta, $registros, partida: $pessoa->id);
        foreach ($documentos as $id => $doc) {
            $pessoas[$id] = $ids[$doc];
        }

        // O documento pode estar em vários casos com finalidades diferentes. Resolva o par
        // no servidor, inclusive quando a ficha veio de uma pessoa ligada ao quadro.
        $alvo = ['alvo_tipo' => 'documento', 'alvo_documento' => $pessoa->documento];
        $casos = Investigacao::where('user_id', $conta);
        if ($casoSelecionado === null) {
            $casos->where($alvo)->latest('updated_at')->latest('id');
        } else {
            $origens = DB::table('pessoa_origens')->where([
                'user_id' => $conta, 'pessoa_id' => $pessoa->id, 'investigacao_id' => $casoSelecionado,
            ])->select('investigacao_id');
            $casos->whereKey($casoSelecionado)->where(fn ($q) => $q->where($alvo)->orWhereIn('id', $origens));
        }
        $caso = $casos->first(['id', 'finalidade_lgpd']);

        return compact('rede', 'pessoas') + ['caso' => $caso?->id, 'finalidade_lgpd' => $caso?->finalidade_lgpd];
    }

    /**
     * A ficha do alvo entra no caso na criação, por qualquer tela. Antes só a abertura no Estúdio
     * gravava o vínculo, e o caso criado em Investigação ficava sem a pessoa até ser aberto lá.
     */
    public function ligarAlvo(Investigacao $caso, ?string $nome = null, bool $automatico = false): void
    {
        $doc = Documento::normalizar((string) $caso->alvo_documento);
        if (! $caso->alvoTemDocumento() || ! Documento::valido($doc)) {
            return;
        }
        DB::transaction(function () use ($caso, $doc, $nome, $automatico) {
            [$ids] = $this->registrarLote($caso->user_id, [$this->noCaso($caso->id, $doc, $nome, true)], $caso->id);
            $this->ligar($caso->user_id, $caso->id, [['pessoa_id' => $ids[$doc], 'raiz' => true]], automatico: $automatico);
        });
    }

    /** O mesmo evento na criação e no quadro: reabrir não duplica a origem do alvo. */
    private function noCaso(int $id, string $doc, ?string $nome, bool $raiz): array
    {
        return [
            'documento' => $doc, 'nome' => $nome, 'tipo' => 'caso', 'ref' => (string) $id,
            'fonte' => $raiz ? 'Busca direta' : 'Quadro', 'papel' => $raiz ? 'Alvo' : 'Descoberta',
        ];
    }

    /** @param  array<array{pessoa_id:int,raiz:bool}>  $membros */
    private function ligar(int $conta, int $id, array $membros, bool $automatico = true): void
    {
        if (! $membros) {
            return;
        }
        $membros = json_encode(array_values($membros), JSON_THROW_ON_ERROR);
        $entraram = DB::select('
            insert into investigacao_pessoa (user_id, investigacao_id, pessoa_id, raiz)
            select ?, ?, pessoa_id, raiz from jsonb_to_recordset(?::jsonb) as f(pessoa_id bigint, raiz boolean)
            on conflict do nothing returning pessoa_id, raiz
        ', [$conta, $id, $membros]);
        DB::update('
            update investigacao_pessoa ip set raiz = f.raiz
            from jsonb_to_recordset(?::jsonb) as f(pessoa_id bigint, raiz boolean)
            where ip.user_id = ? and ip.investigacao_id = ? and ip.pessoa_id = f.pessoa_id and ip.raiz <> f.raiz
        ', [$membros, $conta, $id]);
        TrilhaConta::registrarCasoEmLote($conta, $id, TrilhaConta::CASO_PESSOA_ENTROU, array_map(
            fn ($pessoa) => ['pessoa_id' => $pessoa->pessoa_id, 'papel' => $pessoa->raiz ? 'Alvo' : 'Descoberta'],
            $entraram,
        ), automatico: $automatico);
    }

    public function abrir(int $conta, int $id): array
    {
        return $this->atualizar($conta, $id, false);
    }

    /** A mesma sincronização do quadro com apenas os vínculos e pistas exibidos no resumo. */
    public function ligacoes(int $conta, int $id): array
    {
        return $this->atualizar($conta, $id, true);
    }

    private function atualizar(int $conta, int $id, bool $resumo): array
    {
        return DB::transaction(function () use ($conta, $id, $resumo) {
            $caso = Investigacao::where('user_id', $conta)->lockForUpdate()->findOrFail($id);
            $doc = Documento::normalizar($caso->alvo_documento);
            $rede = match (true) {
                $caso->alvoTemDocumento() && Documento::valido($doc) => $this->redeLocal($conta, $doc),
                $caso->alvoEhCpfMascarado() => $this->grafo->derivarLocalMascarado($conta, (string) $caso->alvo_documento, $caso->nomeDoAlvo()),
                // Nome e semente produzem apenas a raiz provisória, sem consultas externas.
                $caso->alvoEhNome(), $caso->alvoEhSemente() => $this->grafo->derivarInvestigacao($conta, $caso),
                default => abort(422, 'Identificação inválida para este caso.'),
            };
            abort_if(empty($rede['raiz']), 422, 'Identificação incompleta para este caso.');
            $chave = ['user_id' => $conta, 'investigacao_id' => $id];
            $documentos = $registros = $origens = $membros = $pessoas = [];
            foreach ($rede['nos'] as $no) {
                $d = $no['documento'] ?? '';
                if (! Documento::valido($d) || ! in_array($no['tipo_pessoa'] ?? null, ['PF', 'PJ'], true)) {
                    continue;
                }
                $documentos[$no['id']] = Documento::normalizar($d);
                $registros[] = $this->noCaso($id, $documentos[$no['id']], $no['rotulo'] ?? null, $no['id'] === $rede['raiz']);
            }
            [$ids] = $this->registrarLote($conta, $registros, $id);
            foreach ($documentos as $noId => $documento) {
                $pessoaId = $pessoas[$noId] = $ids[$documento];
                $membros[$pessoaId] = ['pessoa_id' => $pessoaId, 'raiz' => $noId === $rede['raiz']];
            }
            $this->ligar($conta, $id, $membros);
            if (app(\App\Support\AccountContext::class)->permits('processos')) {
                $this->processos($conta, $rede);
            }
            $nos = collect($rede['nos'])->keyBy('id');
            $arestas = [];
            $contatos = [];
            foreach ($rede['arestas'] as $a) {
                $de = $a['de'];
                $para = $a['para'];
                if (! isset($nos[$de],$nos[$para])) {
                    continue;
                }
                $fontes = $a['fontes'] ?? [$a['fonte'] ?? $a['origem'] ?? 'acervo'];
                foreach (array_unique(array_filter($fontes)) as $fonte) {
                    if (isset($pessoas[$para])) {
                        $origens[] = $this->origem($conta, $pessoas[$para], 'vinculo', $a['id'], $fonte, $a['rotulo'] ?? $a['vinculo'], $id, $pessoas[$de] ?? null);
                    }
                }
                $evidencia = ['fontes' => $fontes, 'data' => $a['visto_em'] ?? null, 'desde' => $a['desde'] ?? null, 'ate' => $a['ate'] ?? null, 'confianca' => $a['confianca'] ?? null, 'rotulo' => $a['rotulo'] ?? $a['vinculo'], 'de' => $nos[$de]['rotulo'], 'para' => ! empty($nos[$para]['tipo_informacao']) ? ($nos[$para]['sub'] ?? $nos[$para]['rotulo']) : $nos[$para]['rotulo']];
                $evento = $this->relacao($arestas, $chave, $de, $para, $a['vinculo'], 'origem', $evidencia);
                if (isset($pessoas[$de]) && in_array($nos[$para]['tipo_informacao'] ?? '', ['telefone', 'email', 'localizacao', 'endereco'], true)) {
                    $contatos[$para][$de][] = $evento;
                }
            }
            foreach (array_chunk($origens, 500) as $bloco) {
                DB::table('pessoa_origens')->insertOrIgnore($bloco);
            }
            // Um único ponto em comum pode conectar N pessoas. Preservar os caminhos sem criar N² pares.
            $pistas = [];
            // Só comparar as observações ainda presentes no último quadro de cada caso da conta.
            $externas = DB::table('investigacao_relacoes as r')
                ->join('investigacoes as i', 'r.investigacao_id', '=', 'i.id')
                ->where('r.user_id', $conta)->where('r.investigacao_id', '<>', $id)
                ->whereNull('r.encerrada_em')->where('r.natureza', 'origem')
                ->whereIn('r.para', array_keys($contatos))->orderBy('r.id')
                ->get(['r.de', 'r.para', 'r.evento', 'i.id', 'i.nome', 'r.created_at'])
                ->groupBy('para');
            foreach ($contatos as $meio => $apoios) {
                $outras = collect($externas->get($meio, []))->filter(fn ($r) => ! isset($apoios[$r->de]) && preg_match('/^(pf|pj)_/', $r->de))->values();
                if (count($apoios) < 2 && $outras->isEmpty()) {
                    continue;
                }
                ksort($apoios);
                $tipo = $nos[$meio]['tipo_informacao'];
                $locais = array_merge(...array_values($apoios));
                $fontes = collect($locais)->flatMap(fn ($evento) => json_decode($arestas[$evento]['evidencia'], true)['fontes'] ?? [])
                    ->unique()->all();
                $pistas[] = ['meio' => $meio, 'pessoas' => array_keys($apoios), 'tipo' => $tipo,
                    'indicio' => self::indicio($fontes),
                    'outros_casos' => $outras->unique('id')->values()->map(fn ($r) => ['id' => $r->id, 'nome' => $r->nome, 'observado' => $r->created_at])];
                foreach ($apoios as $de => $evento) {
                    $this->relacao($arestas, $chave, $de, $meio, $tipo.'_compartilhado', 'cruzamento', [
                        'regra' => 'contato_comum_v1', 'apoios' => $locais,
                        'externos' => $outras->map(fn ($r) => ['caso' => $r->id, 'evento' => $r->evento])->all(),
                        'de' => $nos[$de]['rotulo'], 'para' => $nos[$meio]['rotulo'], 'rotulo' => 'Contato em comum',
                    ]);
                }
            }
            foreach ($caso->arestasManuais() as $a) {
                $this->relacao($arestas, $chave, $a['de'], $a['para'], 'manual', 'manual', $a);
            }
            $manuais = DB::table('investigacao_relacoes')->where($chave)->where('natureza', 'manual')->whereNull('encerrada_em')->get();
            foreach ($manuais as $manual) {
                $dados = json_decode($manual->evidencia, true);
                if (! isset($dados['autor'])) {
                    continue;
                }
                $this->relacao($arestas, $chave, $manual->de, $manual->para, $manual->tipo, 'manual', $dados);
                if (isset($nos[$manual->de],$nos[$manual->para])) {
                    $rede['arestas'][] = ['id' => 'manual_'.$manual->id, 'de' => $manual->de, 'para' => $manual->para, 'vinculo' => 'manual', 'rotulo' => $dados['rotulo'], 'manual' => true, 'origem' => 'Anotação do caso'];
                }
            }
            $ativas = DB::table('investigacao_relacoes')->where($chave)->whereNull('encerrada_em');
            $anteriores = $ativas->pluck('evento')->all();
            if (! $rede['truncado']) {
                foreach (array_chunk(array_diff($anteriores, array_keys($arestas)), 500) as $lote) {
                    (clone $ativas)->whereIn('evento', $lote)->update(['encerrada_em' => now()]);
                }
            }
            foreach (array_chunk(array_diff_key($arestas, array_flip($anteriores)), 300) as $lote) {
                DB::table('investigacao_relacoes')->insert($lote);
            }
            DB::table('investigacao_painel')->insertOrIgnore($chave);
            // Depois das relações: o rótulo novo não muda a evidência já gravada nem o evento dela.
            $this->nomesDasFichas($conta, $rede, $pessoas);
            $rede = $this->grafo->mesclar($rede, $caso);
            if ($resumo) {
                return $this->paraResumo($rede, $pessoas, $pistas);
            }
            $painel = DB::table('investigacao_painel')->where($chave)->first();
            $historico = DB::table('investigacao_relacoes')->where($chave)->whereNotNull('encerrada_em')->latest('id')->limit(100)->get()->map(fn ($r) => ['data' => $r->encerrada_em, 'tipo' => $r->tipo, 'registro' => json_decode($r->evidencia, true)]);

            return ['id' => $id, 'nome' => $caso->nome, 'rede' => $rede, 'pessoas' => $pessoas, 'pistas' => $pistas, 'historico' => $historico, 'layout' => json_decode($painel->layout), 'revisao' => $painel->revisao];
        });
    }

    /**
     * O grafo só acha o nome no cadastro da conta (cliente ou participante) e na Receita. O nome
     * informado na gaveta ou no cadastro avulso mora só na ficha (`pessoas.nome`), e sem esta
     * leitura o quadro mostrava o CPF no lugar do nome. O nome do grafo continua valendo; o
     * documento segue em `sub`.
     *
     * @param  array<string, int>  $pessoas  nó do quadro => ficha da conta
     */
    private function nomesDasFichas(int $conta, array &$rede, array $pessoas): void
    {
        $semNome = array_filter($rede['nos'], fn ($no) => isset($pessoas[$no['id']])
            && $this->nomeInformado((string) $no['documento'], $no['rotulo'] ?? null) === null);
        if (! $semNome) {
            return;
        }
        $nomes = DB::table('pessoas')->where('user_id', $conta)->whereNotNull('nome')
            ->whereIn('id', array_map(fn ($no) => $pessoas[$no['id']], $semNome))->pluck('nome', 'id');
        foreach (array_keys($semNome) as $i) {
            $nome = trim((string) ($nomes[$pessoas[$rede['nos'][$i]['id']]] ?? ''));
            if ($nome !== '') {
                $rede['nos'][$i]['rotulo'] = $nome;
            }
        }
    }

    private function paraResumo(array $rede, array $pessoas, array $pistas): array
    {
        $ids = $apoios = $arestas = $nos = [];
        foreach ($pistas as $pista) {
            $meio = $pista['meio'];
            $ids[$meio] = true;
            $apoios[$meio] = array_fill_keys($pista['pessoas'], true);
            $ids += $apoios[$meio];
        }
        $diretas = 0;
        foreach ($rede['arestas'] as $a) {
            $de = $a['de'];
            $para = $a['para'];
            if (isset($pessoas[$de], $pessoas[$para]) && $diretas < 5) {
                $diretas++;
            } elseif (! isset($apoios[$para][$de])) {
                continue;
            }
            $ids[$de] = $ids[$para] = true;
            $item = array_intersect_key($a, array_flip(['de', 'para', 'rotulo', 'vinculo', 'fonte', 'fontes', 'visto_em']));
            if (isset($apoios[$para][$de])) {
                $item['apoios'] = [];
                foreach (array_unique(array_filter($a['fontes'] ?? [$a['fonte'] ?? $a['origem'] ?? null])) as $fonte) {
                    $dado = $a['apoios_contato'][$fonte] ?? [];
                    $item['apoios'][] = ['fonte' => $fonte, 'nome' => NomeFonte::de($fonte),
                        'data' => $dado['data'] ?? $a['visto_em'] ?? null, 'lote' => $dado['lote'] ?? null];
                }
            }
            $arestas[] = $item;
        }
        foreach ($rede['nos'] as $no) {
            if (isset($ids[$no['id']])) {
                $nos[] = array_intersect_key($no, array_flip(['id', 'rotulo', 'sub']));
            }
        }

        return ['rede' => compact('nos', 'arestas'), 'pessoas' => array_intersect_key($pessoas, $ids), 'pistas' => $pistas];
    }

    /** Classifica a origem de cada apoio pela mesma regra das perguntas do Dossiê. */
    public static function indicio(array $fontes): bool
    {
        return $fontes !== [] && collect($fontes)->every(fn ($fonte) => OrigemComprovante::comercial($fonte));
    }

    public function vincular(int $conta, int $id, array $dados): void
    {
        DB::transaction(function () use ($conta, $id, $dados) {
            Investigacao::where('user_id', $conta)->lockForUpdate()->findOrFail($id);
            $chave = ['user_id' => $conta, 'investigacao_id' => $id];
            $docs = DB::table('investigacao_pessoa as ip')->join('pessoas as p', 'p.id', '=', 'ip.pessoa_id')
                ->where('ip.user_id', $conta)->where('ip.investigacao_id', $id)
                ->whereIn('ip.pessoa_id', [$dados['de'], $dados['para']])->pluck('p.documento', 'p.id');
            abort_unless($docs->count() === 2, 404);
            $no = fn ($d) => (strlen($d) === 11 ? 'pf_' : 'pj_').$d;
            $lista = [];
            $this->relacao($lista, $chave, $no($docs[$dados['de']]), $no($docs[$dados['para']]), 'manual', 'manual',
                ['autor' => $conta, 'rotulo' => trim($dados['rotulo'])]);
            DB::table('investigacao_relacoes')->insertOrIgnore(array_values($lista));
        });
    }

    private function relacao(array &$lista, array $chave, string $de, string $para, string $tipo, string $natureza, array $dados): string
    {
        ksort($dados);
        $evidencia = json_encode($dados, JSON_THROW_ON_ERROR);
        $evento = hash('sha256', json_encode([$de, $para, $tipo, $natureza, $evidencia], JSON_THROW_ON_ERROR));
        $lista[$evento] = $chave + compact('evento', 'de', 'para', 'tipo', 'natureza', 'evidencia');

        return $evento;
    }

    private function processos(int $conta, array &$rede): void
    {
        if (! Schema::hasTable('processo_documentos')) {
            return;
        }
        $ids = collect($rede['nos'])->whereNotNull('documento')->pluck('id', 'documento');
        $itens = DB::table('processo_documentos as d')->join('processos as p', 'p.id', '=', 'd.processo_id')
            ->where('p.user_id', $conta)->where('d.user_id', $conta)->whereNull('p.excluido_em')
            ->whereIn('d.documento', $ids->keys())->orderByDesc('d.id')->limit(101)
            ->get(['d.documento', 'd.papel', 'd.identidade', 'p.id', 'p.numero_cnj', 'p.classe', 'p.assunto', 'p.valor_acao', 'p.tribunal']);
        if ($itens->count() > 100) {
            $rede['truncado'] = true;
        }
        $vistos = [];
        foreach ($itens->take(100) as $p) {
            $para = 'processo_'.$p->id;
            $de = $ids[$p->documento];
            if (! isset($vistos[$para])) {
                $rede['nos'][] = ['id' => $para, 'rotulo' => $p->classe ?: 'Processo', 'sub' => $p->numero_cnj, 'estado' => 'processo', 'meta' => ['Assunto' => $p->assunto, 'Tribunal' => $p->tribunal, 'Valor da causa' => $p->valor_acao === null ? null : 'R$ '.number_format((float) $p->valor_acao, 2, ',', '.')]];
                $vistos[$para] = true;
            }
            $rede['arestas'][] = ['id' => $de.'_'.$para, 'de' => $de, 'para' => $para, 'vinculo' => 'parte', 'rotulo' => $p->papel ?: 'Parte', 'origem' => 'Processos', 'confianca' => $p->identidade, 'hipotese' => true];
        }
    }
}
