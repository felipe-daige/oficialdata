<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\ProvedorCusto;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use App\Services\Provedores\RegistroCustoProvedor;
use App\Support\Documento;
use Illuminate\Support\Collection;

/**
 * Executa a varredura dos processos monitorados que venceram.
 *
 * A economia inteira mora no AGRUPAMENTO: uma consulta por documento devolve até 25 processos da
 * mesma parte pelo mesmo preço de uma consulta por número, que devolve 1. Então processos que
 * compartilham parte viram UMA chamada.
 *
 *   50 processos de 30 clientes  ⇒ 30 chamadas (não 50)
 *   25 processos do mesmo CNPJ   ⇒  1 chamada  (não 25)
 *
 * O usuário pensa em processos; o motor escolhe a chamada mais barata que os cobre.
 *
 * ⚠️ A varredura por documento carrega a omissão da paginação instável (~6% por passada, medido):
 * o processo monitorado pode não vir naquela página. Por isso o fallback por NÚMERO existe e é
 * usado quando o alvo esperado não apareceu — aí a cobertura é exata, sem paginação.
 *
 * ⚠️ **Quem chega aqui JÁ PAGOU a varredura** (R$ 0,60, cobrados por `CobrancaMonitoramento` logo
 * antes). Desde a mudança de unidade em 2026-08-18 isso cria um desfecho que a mensalidade
 * absorvia sozinha: passada que não traz resposta nenhuma é serviço cobrado e não prestado. Todo
 * caminho que sai daqui sem UMA resposta do tribunal tem de chamar `estornar()` — são dois, o
 * tribunal fora do ar e o `$respostas === 0`, e ambos coincidem com o desfecho que já avisa a tela.
 * Resposta parcial não estorna: o alvo que não veio na paginação teve o fallback por número, e
 * grupo que recebeu dados foi atendido.
 *
 * Quem paga nem sempre é o job do scheduler: a confirmação do lote colado cobra no pedido e grava
 * o pré-pago (2026-10-21), que a `cobrarProcesso` do job consome sem debitar antes de chegar aqui —
 * a regra acima vale igual, o estorno devolve o que o pedido debitou. O pré-pago que nunca chega
 * aqui é devolvido pelo próprio `VarrerLoteMonitoradoJob`, pelo valor guardado.
 */
class VarreduraProcessos
{
    public function __construct(
        private TribunalRouter $router,
        private ConsultaProvider $provider,
        private PersistenciaProcessos $persistencia,
        private MonitorarProcessoService $monitorar,
        private \App\Services\AlertaCentralService $alertas,
        private \App\Services\Consultas\ThrottleProvider $throttle,
        // Progresso da espera. Emitir daqui (e não do job) é o que permite dizer QUAL tribunal
        // está sendo consultado: quem resolve a fonte é este serviço, o job só entrega os ids.
        private ProgressoVarredura $progresso,
        // Estorno da varredura paga que não entregou — ver `estornar()`.
        private \App\Services\SaldoService $saldo = new \App\Services\SaldoService,
        private PrecoMonitoramento $precos = new PrecoMonitoramento,
        // Resolve o provider POR FONTE. Ver `providerDe()`: sem isto a varredura chama o
        // InfoSimples para toda fonte, inclusive as gratuitas que o roteador escolheu.
        private \App\Services\Consultas\ProviderResolver $providers = new \App\Services\Consultas\ProviderResolver,
        // O que a trilha admin lê — varredura não nasce como lote. Ver `RegistroExecucaoMonitoramento`.
        private RegistroExecucaoMonitoramento $execucoes = new RegistroExecucaoMonitoramento,
    ) {}

    /**
     * Varre um lote de processos vencidos.
     *
     * Os envios de e-mail são agrupados POR USUÁRIO: uma passada da varredura manda no máximo uma
     * mensagem para cada um, mesmo que 40 processos da carteira tenham movimentado. O alerta na
     * Central continua sendo um por processo (é o que faz o card ser acionável) — o agrupamento
     * acontece na ENTREGA, não na origem.
     *
     * @param  Collection<int, Processo>  $processos
     * @return array{chamadas: int, processos: int, movimentacoes_novas: int, notificadas: int}
     */
    public function executar(Collection $processos): array
    {
        $total = ['chamadas' => 0, 'processos' => 0, 'movimentacoes_novas' => 0, 'notificadas' => 0];

        foreach ($processos->groupBy('user_id') as $userId => $doUsuario) {
            // Roda no worker, sem conta no contexto: o titular de cada chamada ao tribunal é o caixa
            // do dono do processo, senão o ledger a grava sem dono.
            $r = app(RegistroCustoProvedor::class)->comTitular(
                ProvedorCusto::ORIGEM_MONITORAMENTO,
                RegistroCustoProvedor::contaDoUsuario((int) $userId),
                fn () => $this->alertas->agruparEnvios((int) $userId, fn () => $this->varrerDoUsuario($doUsuario)),
            );

            foreach (array_keys($total) as $k) {
                $total[$k] += $r[$k];
            }
        }

        return $total;
    }

    /**
     * @param  Collection<int, Processo>  $processos
     * @return array{chamadas: int, processos: int, movimentacoes_novas: int, notificadas: int}
     */
    private function varrerDoUsuario(Collection $processos): array
    {
        $total = ['chamadas' => 0, 'processos' => 0, 'movimentacoes_novas' => 0, 'notificadas' => 0];

        foreach ($this->agrupar($processos) as $grupo) {
            $r = $this->varrerGrupo($grupo);

            foreach (array_keys($total) as $k) {
                $total[$k] += $r[$k];
            }
        }

        return $total;
    }

    /**
     * Agrupa por (usuário, parte, tribunal) — a chave da chamada mais barata.
     *
     * Processo sem parte associada fica sozinho: será consultado pelo número, que é o único
     * caminho quando não se tem o documento (e é justamente o caso do monitoramento avulso, em
     * que o usuário cola só o número CNJ).
     *
     * A chave mora no `Processo` porque a TELA também precisa dela: é por ela que o detalhe
     * descobre que um processo sem assinatura está sendo lido de carona neste grupo
     * (`Processo::lidoDeCarona()`). Duas cópias divergiriam, e a divergência apareceria como
     * cobertura falsa.
     *
     * @param  Collection<int, Processo>  $processos
     * @return Collection<string, Collection<int, Processo>>
     */
    private function agrupar(Collection $processos): Collection
    {
        // A consulta TJMT é gratuita por número. Isolar cada CNJ também impede que a resposta
        // de um irmão esconda o "não localizado" de outro processo do mesmo cliente.
        return $processos->groupBy(fn (Processo $p) => $p->tribunal === '8.11'
            ? $p->user_id.'|tjmt|'.$p->numero_cnj : $p->chaveDeVarredura());
    }

    /**
     * @param  Collection<int, Processo>  $grupo
     * @return array{chamadas: int, processos: int, movimentacoes_novas: int, notificadas: int}
     */
    private function varrerGrupo(Collection $grupo): array
    {
        $resultado = ['chamadas' => 0, 'processos' => 0, 'movimentacoes_novas' => 0, 'notificadas' => 0];
        $inicio = now();
        $primeiro = $grupo->first();
        $fonte = $this->router->resolver(
            $primeiro->numero_cnj,
            $primeiro->grau,
            // Migrado (`MigracaoDeSistema`): o roteador entrega a fonte do sistema de destino, quando
            // o tribunal tiver uma. O grupo do migrado é dele só (`chaveDeVarredura`).
            ((array) $primeiro->extras)['migrado_para'] ?? ((((array) $primeiro->extras)['sistema_origem'] ?? null) === 'projudi' ? 'projudi' : null),
        );

        if (! $fonte instanceof FonteProcessual || ($fonte instanceof Fonte && ! $fonte->pronta())) {
            // Tribunal saiu do ar depois da assinatura: adia sem cobrar e sem alarmar. A fonte
            // volta por env, sem deploy — é o padrão de saúde de origem do projeto.
            // Não há o que devolver: com o preço por varredura (2026-08-18), tentativa que não
            // consultou não gerou débito. O modelo mensal precisava esticar `cobrado_ate` um dia
            // aqui, senão o cliente pagava 30 dias e recebia 20 de vigilância.
            $grupo->each(fn (Processo $p) => $p->update([
                'monitoramento_pausado_motivo' => 'cobertura',
                'proxima_varredura_em' => now()->addDay(),
            ]));

            $this->estornar($grupo, 'o tribunal estava fora do ar');
            $this->execucoes->processos($grupo, $fonte instanceof Fonte ? $fonte->chave() : null, RegistroExecucaoMonitoramento::INDISPONIVEL, $inicio);

            // Terminal para a ESPERA, não para a assinatura: sem isto o banner do detalhe ficaria
            // girando à toa até o teto do poll, porque a próxima tentativa é só amanhã.
            // A mensagem NÃO repete o título que a tela põe acima dela ("O tribunal está fora do
            // ar no momento") — texto duplicado em duas linhas seguidas parece defeito de render.
            $this->progresso->indisponivel(
                $grupo,
                'O monitoramento segue ativo e tentamos de novo automaticamente — nada foi '
                    .'cobrado por esta tentativa.',
            );

            return $resultado;
        }

        // Tempo e custo desta verificação, para a trilha admin: do primeiro pedido à origem até o
        // registro. Abre aqui (e não num `medir()`) para não reindentar o bloco da varredura.
        $custos = app(RegistroCustoProvedor::class);
        $medicao = $custos->abrirMedicao();
        $relogio = hrtime(true);
        $this->progresso->consultando($grupo, $this->rotuloTribunal($primeiro));

        // PJe do TJCE (13/11/2026) e de AP/MA/RO (`pje_legado`, 14/11): a relação por documento traz ficha só dos 3 primeiros e o portal
        // corta o TLS em rajada; o monitorado segue lido pelo número, que abre a ficha inteira.
        $porDocumento = $fonte instanceof Fonte && (in_array($fonte->chave(), ['tjmt_processos', 'tjce_pje_primeiro_grau'], true) || $fonte->provider() === 'pje_legado')
            ? null : $this->documentoDoGrupo($grupo, $fonte);

        // Uma chamada por documento cobre até 25 processos; sem documento, é uma por número.
        $alvos = $porDocumento !== null
            ? [['documento' => $porDocumento, 'processo' => null, 'grau' => $primeiro->grau]]
            : $grupo->map(fn (Processo $p) => [
                'documento' => null,
                'processo' => $p->numero_cnj,
                'grau' => $p->grau,
                // Autorização do cliente para ler o feito inteiro no eproc, quando ele a deu.
                'eproc_chave' => $p->eproc_chave,
                // Migrou de sistema: o provider lê o destino, não a trilha congelada do e-SAJ.
                'sistema' => ((array) $p->extras)['migrado_para'] ?? ((((array) $p->extras)['sistema_origem'] ?? null) === 'projudi' ? 'projudi' : null),
            ])->all();

        $vistos = [];
        $respostas = 0;
        // Todo alvo sem resposta útil terminou em `nao_encontrado`? Então a origem FALOU — só não tem
        // o número — e a tela não pode dizer que o tribunal não respondeu.
        $naoLocalizado = true;
        // Alguma chamada ouviu "não tenho" da origem (pelo CNPJ ou num dos sistemas)? Com a leitura
        // do número falhando depois, o tribunal falou: o processo é que não abriu (u583, 20–23/10).
        $respondeu = false;
        // Quem já tinha trilha ANTES desta varredura. Processo recém-monitorado faz linha de base nos
        // dois graus — o outro grau não é "mudança", é a primeira foto (ver `acompanharOutroGrau`).
        $comTrilha = ProcessoMovimentacao::whereIn('processo_id', $grupo->pluck('id'))->distinct()->pluck('processo_id')->flip()->all();

        foreach ($alvos as $alvo) {
            [$lida, $raw, $chamadas, $status, $ouviu] = $this->consultarNosDoisSistemas($fonte, $alvo);
            $resultado['chamadas'] += $chamadas;
            $respondeu = $respondeu || $ouviu;

            if ($raw === null) {
                $naoLocalizado = $naoLocalizado && $status === 'nao_encontrado';

                continue;
            }

            if ($respostas++ === 0) {
                $this->progresso->registrando($grupo);
            }

            $r = $this->persistencia->gravar(
                $lida,
                $raw,
                $primeiro->user_id,
                $primeiro->participante_id,
                $primeiro->cliente_id,
                // Consulta por número (sem documento) devolve o registro sem o campo `processo`
                // preenchido — ver docblock de `PersistenciaProcessos::gravar()`.
                $alvo['documento'] === null ? $alvo['processo'] : null,
            );

            $resultado['processos'] += $r['processos'];
            $resultado['movimentacoes_novas'] += $r['movimentacoes_novas'];
            $resultado['notificadas'] += $r['notificadas'];

            foreach ($lida->registrosDe($raw) as $registro) {
                // Relação descoberta sem abrir a ficha não cobre os eventos do monitorado.
                if (! ($registro['movimentacoes_nao_servidas'] ?? false)) {
                    $vistos[] = Processo::normalizarNumero($registro[$lida->chaveNumeroNoRegistro()] ?? null);
                }
            }
        }

        // Alvo monitorado que NÃO apareceu na varredura por documento: pode ser omissão da
        // paginação instável (medido: ~6% por passada). Consulta pelo número, que não pagina —
        // cobertura exata onde o cliente está pagando por ela.
        if ($porDocumento !== null) {
            $faltantes = $grupo->reject(fn (Processo $p) => in_array($p->numero_cnj, $vistos, true));

            foreach ($faltantes as $p) {
                if (! $fonte->aceitaNumeroProcesso()) {
                    continue;
                }

                [$lida, $raw, $chamadas, $status, $ouviu] = $this->consultarNosDoisSistemas($fonte, [
                    'documento' => null,
                    'processo' => $p->numero_cnj,
                    'grau' => $p->grau,
                    'eproc_chave' => $p->eproc_chave,
                ]);
                $resultado['chamadas'] += $chamadas;
                $respondeu = $respondeu || $ouviu;

                if ($raw === null) {
                    $naoLocalizado = $naoLocalizado && $status === 'nao_encontrado';

                    continue;
                }

                $respostas++;
                // Fallback por número tem o mesmo defeito do bloco acima: o campo `processo` do
                // registro vem vazio nesta origem.
                $r = $this->persistencia->gravar($lida, $raw, $p->user_id, $p->participante_id, $p->cliente_id, $p->numero_cnj);
                $resultado['processos'] += $r['processos'];
                $resultado['movimentacoes_novas'] += $r['movimentacoes_novas'];
                $resultado['notificadas'] += $r['notificadas'];
            }
        }

        foreach ($grupo as $p) {
            $outro = $this->acompanharOutroGrau($fonte, $p->fresh(), $porDocumento !== null, isset($comTrilha[$p->id]));
            foreach (array_keys($resultado) as $k) {
                $resultado[$k] += $outro[$k];
            }
        }

        $houve = $resultado['movimentacoes_novas'] > 0;
        $grupo->each(fn (Processo $p) => $this->monitorar->agendarProxima($p->fresh(), $houve));

        // Desfecho EXPLÍCITO, sempre — inclusive quando a passada não trouxe movimentação nova.
        // A tela deduzia o fim da contagem de movimentações, e por isso a varredura silenciosa
        // deixava o spinner girando até o usuário dar F5.
        $detalhes = [];
        if ($respostas === 0 && $naoLocalizado) {
            $this->estornar($grupo, 'o tribunal não localizou o processo');
            $this->progresso->naoLocalizado($grupo);
            $desfecho = RegistroExecucaoMonitoramento::NAO_LOCALIZADO;
        } elseif ($respostas === 0 && $respondeu) {
            // Mesmo desfecho de "sem resposta" (a trilha conta junto), com a marca que muda o texto.
            $this->estornar($grupo, 'o tribunal não abriu o processo');
            $this->progresso->semLeitura($grupo);
            $desfecho = RegistroExecucaoMonitoramento::SEM_RESPOSTA;
            $detalhes['tribunal_respondeu'] = true;
        } elseif ($respostas === 0) {
            $this->estornar($grupo, 'o tribunal não respondeu');
            $this->progresso->falhar($grupo);
            $desfecho = RegistroExecucaoMonitoramento::SEM_RESPOSTA;
        } else {
            $this->progresso->concluir($grupo, $resultado['movimentacoes_novas']);
            $desfecho = RegistroExecucaoMonitoramento::SEM_NOVIDADE;
        }

        $this->execucoes->processos($grupo, $fonte instanceof Fonte ? $fonte->chave() : null, $desfecho, $inicio, $detalhes + [
            'chamadas' => $resultado['chamadas'],
            'por_documento' => $porDocumento !== null,
        ], ['duracao_ms' => RegistroExecucaoMonitoramento::decorridoMs($relogio), 'custo' => $custos->fecharMedicao($medicao)]);

        return $resultado;
    }

    /** Remessa/devolução dos autos entre vara e tribunal, ou recurso interposto. */
    private const SINAL_OUTRO_GRAU = '/(remet|remessa|enviad|devolvid|baixad|recebid)\w*(?!\s+(ao|para o|no)\s+(dje|di[aá]rio))\s.{0,80}?(tribunal|inst[aâ]ncia|recurs|turma|\btr[tf]\b|\bstj\b|\btst\b|origem)|interpos\w*.{0,30}recurso|recurso (ordin[aá]rio|de revista|inominado|especial)|apela[cç][aã]o|agravo de peti[cç][aã]o/iu';

    /**
     * Acompanha o processo no OUTRO grau do mesmo tribunal: o recurso mantém o número, o 1º grau para
     * em "remetidos os autos" e o andamento passa ao 2º (e volta, no cumprimento de sentença). Medido
     * no TRT23 em 2026-10-16: lendo só o grau gravado, o monitoramento ficava cego para o recurso.
     *
     * - Origem sem custo por chamada, em varredura por número: lê o outro grau toda vez. Com custo, ou
     *   em grupo varrido por documento: só com sinal concreto num dos 5 últimos atos (remessa ou
     *   devolução dos autos, recurso interposto).
     * - Grava só se o outro grau tem ato MAIS RECENTE que o último conhecido — aí ele vira a capa.
     *   Mais antigo não grava: não troca a capa para trás.
     * - Primeira leitura do grau: ato com mais de 15 dias entra no histórico (sem aviso por ato, sem
     *   prazo morto) e a troca de grau gera um aviso próprio.
     * - Falha do outro grau não estorna nem pausa: o grau principal já respondeu.
     *
     * @return array{chamadas: int, processos: int, movimentacoes_novas: int, notificadas: int}
     */
    private function acompanharOutroGrau(FonteProcessual $fonte, ?Processo $p, bool $porDocumento, bool $tinhaTrilha = true): array
    {
        $zero = ['chamadas' => 0, 'processos' => 0, 'movimentacoes_novas' => 0, 'notificadas' => 0];
        $grauAtual = $p?->grau ?? ($fonte->grausAtendidos()[0] ?? null);

        if ($p === null || ! in_array($grauAtual, [1, 2], true)) {
            return $zero;
        }

        $irma = $this->router->outroGrau($fonte, $p->numero_cnj, $grauAtual);

        if ($irma === null) {
            return $zero;
        }

        $recentes = ProcessoMovimentacao::where('processo_id', $p->id)->orderByDesc('data')->limit(5)->get();
        $ultimo = $recentes->first();
        $gratuita = ! $irma instanceof Fonte || $irma->custoCreditos() <= 0.0;
        // Sinal CONCRETO de troca de grau num dos 5 últimos atos: remessa/devolução dos autos entre
        // vara e tribunal, ou recurso interposto. Não conta "parado há X dias" (processo fica meses
        // parado — seria chamada paga extra em toda varredura), nem processo sem trilha, nem
        // "Remetido ao DJE" (publicação).
        $sinal = $recentes->contains(fn (ProcessoMovimentacao $m) => preg_match(self::SINAL_OUTRO_GRAU, (string) $m->texto) === 1);

        if (! (($gratuita && ! $porDocumento) || $sinal)) {
            return $zero;
        }

        $outroGrau = $irma->grausAtendidos()[0];
        try {
            $raw = $this->consultar($irma, ['documento' => null, 'processo' => $p->numero_cnj, 'grau' => $outroGrau]);
        } catch (\Throwable $e) {
            report($e);
            $raw = null;
        }
        $zero['chamadas'] = 1;

        if ($raw === null) {
            return $zero;
        }

        // Ato mais recente que o outro grau publica para ESTE número.
        $maisRecente = null;
        foreach ($irma->registrosDe($raw) as $registro) {
            $numero = Processo::normalizarNumero($registro[$irma->chaveNumeroNoRegistro()] ?? null);
            if ($numero !== '' && $numero !== $p->numero_cnj) {
                continue;
            }
            foreach ($irma->movimentacoesDe($registro) as $mov) {
                $maisRecente = max($maisRecente ?? $mov['data'], $mov['data']);
            }
        }

        if ($maisRecente === null || ($ultimo !== null && $maisRecente <= $ultimo->data->toDateString())) {
            return $zero;
        }

        $lidos = array_values(array_unique(array_map('intval', (array) (((array) $p->extras)['graus_lidos'] ?? [$grauAtual]))));
        $primeiraLeitura = ! in_array($outroGrau, $lidos, true);
        // Recém-monitorado: tudo histórico (linha de base). Já monitorado: só o que tem mais de 15 dias.
        $corte = match (true) {
            ! $tinhaTrilha => '9999-12-31',
            $primeiraLeitura => now('America/Sao_Paulo')->subDays(15)->toDateString(),
            default => null,
        };
        $r = $this->persistencia->gravar(
            $irma, $raw, $p->user_id, $p->participante_id, $p->cliente_id, $p->numero_cnj,
            historicoAntesDe: $corte,
        );

        $depois = $p->fresh();
        $lidos = array_values(array_unique(array_merge($lidos, [$outroGrau])));
        sort($lidos);
        $depois->extras = array_replace((array) $depois->extras, ['graus_lidos' => $lidos]);
        $depois->save();

        if ($tinhaTrilha && (int) $depois->grau !== (int) $grauAtual && $depois->monitorado) {
            try {
                $this->alertas->registrarAlertaMonitoramento([
                    'user_id' => $depois->user_id,
                    'tipo' => 'processo_movimentado_informativo',
                    'severidade' => 'media',
                    'titulo' => "Processo {$depois->numero_formatado} agora tramita no {$depois->grau}º grau",
                    'descricao' => $depois->grau === 2
                        ? 'O processo subiu em recurso e o andamento passou ao 2º grau. O monitoramento passou a acompanhar o tribunal; '
                            .'os atos anteriores foram adicionados ao histórico.'
                        : 'O processo voltou ao 1º grau e o monitoramento passou a acompanhá-lo lá; os atos anteriores foram '
                            .'adicionados ao histórico.',
                    'participante_id' => $depois->participante_id,
                    'cliente_id' => $depois->cliente_id,
                    'detalhes_extra' => ['processo_id' => $depois->id],
                    'dedup_extra' => 'processo:'.$depois->id.':grau:'.$depois->grau,
                ]);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return ['chamadas' => 1, 'processos' => $r['processos'], 'movimentacoes_novas' => $r['movimentacoes_novas'], 'notificadas' => $r['notificadas']];
    }

    /**
     * Devolve ao saldo a varredura que foi cobrada e não entregou dado nenhum.
     *
     * Chamado só nos desfechos SEM nenhuma resposta do tribunal. O valor é recalculado com o
     * mesmo `PrecoMonitoramento` que cobrou — reler o preço é seguro porque a passada inteira dura
     * segundos, e guardar o valor cobrado exigiria carregá-lo por toda a cadeia só para este caso.
     *
     * Best-effort de propósito: falhar o estorno não pode derrubar a varredura dos outros grupos,
     * e o log deixa o rastro para conferência manual. Um estorno perdido custa R$ 0,60; uma
     * exceção aqui pararia a passada inteira.
     *
     * @param  Collection<int, Processo>  $grupo
     */
    private function estornar(Collection $grupo, string $motivo): void
    {
        foreach ($grupo as $processo) {
            $user = $processo->user;

            if ($user === null) {
                continue;
            }

            // Plano de MENSALIDADE (Gratuito, 2026-10-08): só devolve se foi ESTA passada que abriu o
            // mês (`cobrado_ate` recém-gravado), e reabre o período — senão a próxima varredura
            // sairia de graça com o dinheiro já devolvido. Varredura dentro de mês pago não cobrou
            // nada, então não há o que devolver.
            // Só no MONITORAMENTO: a consulta única do mesmo processo (não monitorado) cobra avulso
            // e devolve avulso, pelo ramo de baixo.
            if ($processo->monitorado && ($mensal = $this->precos->mensalidadeProcessoDe($user)) !== null) {
                $atual = Processo::withoutGlobalScopes()->find($processo->id);
                $abriuAgora = $atual?->cobrado_ate !== null
                    && $atual->cobrado_ate->gt(now()->addDays(PrecoMonitoramento::DIAS_DO_MES)->subHour());
                if (! $abriuAgora) {
                    continue;
                }
                try {
                    $this->saldo->add($user, $mensal, 'monitoramento_processo_refund',
                        "Estorno do monitoramento de {$processo->numero_formatado} — {$motivo}", $processo);
                    $atual->update(['cobrado_ate' => null]);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Falha ao estornar mensalidade de processo', [
                        'processo_id' => $processo->id,
                        'erro' => $e->getMessage(),
                    ]);
                }

                continue;
            }

            try {
                $this->saldo->add(
                    $user,
                    // 🔴 A MESMA fonte que a cobrança usou para precificar. Estorno que ignora a
                    // fonte devolve o preço fixo do plano onde se cobrou o da escada — devolveria
                    // R$ 0,40 a quem pagou R$ 0,00 num tribunal de robô próprio, virando crédito
                    // do nada a cada falha de varredura.
                    $this->precos->porVarreduraDe(
                        $user,
                        $this->precos->chaveFonteDe($processo->numero_cnj, $processo->grau),
                        $processo,
                    ),
                    'monitoramento_processo_refund',
                    "Estorno da verificação de {$processo->numero_formatado} — {$motivo}",
                    $processo,
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Falha ao estornar varredura de processo', [
                    'processo_id' => $processo->id,
                    'erro' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Rótulo do tribunal para a espera — `TJSP · 1º grau`.
     *
     * Sigla, não slug de fonte: quem está esperando é advogado, e `tjsp_processos_1grau` não é
     * nome de tribunal. O grau entra porque ele muda o ACERVO consultado (e a cobrança).
     */
    private function rotuloTribunal(Processo $processo): string
    {
        $sigla = \App\Support\Monitoramento\TribunalCnj::sigla((string) $processo->tribunal);

        return $processo->grau ? $sigla.' · '.$processo->grau.'º grau' : $sigla;
    }

    /**
     * Documento da parte comum ao grupo, quando a consulta por documento é viável.
     *
     * Exige que a fonte aceite o documento E que a parte exista — processo avulso (só número) não
     * tem documento nenhum, e é o caso do monitoramento que o usuário cria colando o CNJ.
     *
     * ⚠️ A checagem de `aceitaBuscaPorDocumento()` não é otimização: a consulta unificada da
     * Justiça do Trabalho só aceita `grau` + `numero_processo`, e mandar o documento para lá
     * devolve `607` **cobrado**, sem processo nenhum. Uma varredura inteira agrupada por parte
     * viraria uma chamada paga por grupo, toda vez.
     */
    private function documentoDoGrupo(Collection $grupo, FonteProcessual $fonte): ?string
    {
        // A chave pertence a UM processo. Busca agrupada por parte não a utiliza e deixaria
        // o histórico ampliado sem atualização, mesmo com a credencial guardada.
        // Migrado também: a relação do e-SAJ devolveria a trilha congelada (`MigracaoDeSistema`).
        if (! $fonte->aceitaBuscaPorDocumento() || $grupo->contains(fn (Processo $p) => filled($p->eproc_chave)
            || isset(((array) $p->extras)['migrado_para']))) {
            return null;
        }

        $primeiro = $grupo->first();
        $parte = $primeiro->participante ?? $primeiro->cliente;

        if ($parte === null) {
            return null;
        }

        $documento = Documento::normalizar((string) $parte->documento);

        return $documento !== '' ? $documento : null;
    }

    /**
     * `grau` viaja no alvo porque o número CNJ não o carrega e nem toda fonte o infere: no TJSP
     * ele escolhe o ENDPOINT (1º e 2º grau são acervos separados), enquanto na unificada
     * trabalhista é um param obrigatório da mesma chamada. Quem sabe o grau é o `Processo`.
     *
     * @param  array{documento: ?string, processo: ?string, grau?: ?int}  $alvo
     * @return array<string,mixed>|null
     */
    /**
     * Consulta e, se um processo pedido POR NÚMERO voltar "não localizado", pergunta ao outro
     * sistema do mesmo tribunal antes de desistir (TJAC/TJMS: e-SAJ e eproc). Devolve quem
     * respondeu, o `raw` (ou `null`) e quantas chamadas foram feitas.
     *
     * O quarto item é o status do ÚLTIMO desfecho — `nao_encontrado` separa "o tribunal não tem" de
     * "o tribunal não respondeu" na espera do detalhe. O quinto diz se ALGUMA chamada ouviu
     * `nao_encontrado` — o tribunal falou, mesmo que o sistema seguinte tenha falhado.
     *
     * @return array{0: FonteProcessual, 1: ?array, 2: int, 3: ?string, 4: bool}
     */
    private function consultarNosDoisSistemas(FonteProcessual $fonte, array $alvo): array
    {
        $raw = $this->consultar($fonte, $alvo, $status);

        if ($raw !== null || $status !== 'nao_encontrado' || empty($alvo['processo'])) {
            return [$fonte, $raw, 1, $status, $status === 'nao_encontrado'];
        }

        // A chave de acesso e o sistema são do processo naquele sistema — não viajam para o outro.
        $chamadas = 1;
        foreach ($this->router->outrosSistemas($fonte, $alvo['processo'], $alvo['grau'] ?? null) as $outra) {
            $raw = $this->consultar($outra, ['eproc_chave' => null, 'sistema' => null] + $alvo, $status);
            $chamadas++;
            if ($raw !== null) {
                return [$outra, $raw, $chamadas, $status, true];
            }
            if ($status !== 'nao_encontrado') {
                break;
            }
        }

        // O primeiro sistema já disse "não tenho": a origem respondeu, mesmo que o seguinte falhe.
        return [$fonte, null, $chamadas, $status, true];
    }

    private function consultar(FonteProcessual $fonte, array $alvo, ?string &$status = null): ?array
    {
        // Uma exceção não pode herdar o "não encontrado" da tentativa anterior.
        $status = null;
        $entrada = array_filter([
            'tipo_pessoa' => strlen((string) $alvo['documento']) === 11 ? 'PF' : 'PJ',
            'documento' => $alvo['documento'],
            'cpf' => strlen((string) $alvo['documento']) === 11 ? $alvo['documento'] : null,
            'cnpj' => strlen((string) $alvo['documento']) === 14 ? $alvo['documento'] : null,
            'processo' => $alvo['processo'],
            'grau' => $alvo['grau'] ?? null,
            'eproc_chave' => $alvo['eproc_chave'] ?? null,
            'sistema' => $alvo['sistema'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        try {
            // Throttle do provedor (~1 req/s no InfoSimples). Uma varredura horária dispara uma
            // chamada por GRUPO em sequência; sem esperar, uma carteira com dezenas de partes bate
            // rajada na origem e leva 606/607 — que são BILLABLE (docs/provedores/infosimples/README.md).
            // Todo outro consumidor do provider já faz isso; este era o único que não fazia.
            $this->throttle->aguardar($fonte instanceof Fonte ? $fonte->provider() : 'infosimples');

            $resp = $this->providerDe($fonte)->consultar($fonte->slugPara($entrada), $fonte->params($entrada));

            // Só `sucesso` alimenta o acervo. Erro/indisponível não pode virar "processo sumiu" —
            // a ausência precisa ser silenciosa, nunca alerta.
            $status = $resp->status;

            return $resp->status === 'sucesso' ? $resp->raw : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * O provider que ESTA fonte declara — não o que foi injetado.
     *
     * 🔴 Bug medido em produção em 2026-09-01, na primeira varredura real depois de o e-SAJ
     * gratuito ser ligado. O `ConsultaProvider` injetado vem do binding do `AppServiceProvider`,
     * que é fixo em `'infosimples'`. O `TribunalRouter` escolhia corretamente a fonte gratuita, e
     * o slug dela (`esaj/tjsp/primeiro-grau`) saía pelo provedor PAGO, que respondia
     * `code 602 — O serviço informado na URL não é válido`.
     *
     * O desfecho era `fatal`, `consultar()` devolvia `null`, e a varredura terminava com
     * "0 movimentações novas | 0 alertas". **Falha silenciosa completa**: o processo do cliente
     * ficava parado no acervo enquanto o tribunal andava, e nada na tela nem no comando dizia que
     * a origem nunca tinha sido perguntada.
     *
     * O provider injetado continua servindo à InfoSimples — é por ele que os testes injetam o
     * fake. Fonte de qualquer outro provider é resolvida na hora, pelo `ProviderResolver`, que já
     * devolve tudo envolvido em `ProviderObservado` (breaker, custo e saúde seguem valendo).
     */
    private function providerDe(FonteProcessual $fonte): ConsultaProvider
    {
        $nome = $fonte instanceof Fonte ? $fonte->provider() : 'infosimples';

        // ⚠️ Provider injetado que NÃO se chama `infosimples` é injeção DELIBERADA — o fake dos
        // testes, ou um consumidor que já escolheu. Respeitá-lo é o que impede este desvio de
        // arrastar a suíte para a rede: os testes registram o fake em `ConsultaProvider::class`,
        // e resolver por cima dele faria uma varredura de teste consultar o tribunal DE VERDADE.
        if ($this->provider->nome() !== 'infosimples') {
            return $this->provider;
        }

        return $nome === 'infosimples' ? $this->provider : $this->providers->resolver($nome);
    }
}
