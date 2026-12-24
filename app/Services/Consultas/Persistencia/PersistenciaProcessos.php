<?php

namespace App\Services\Consultas\Persistencia;

use App\Jobs\CompletarFichasProcessuaisJob;
use App\Models\Processo;
use App\Models\ProcessoAlteracao;
use App\Models\ProcessoMovimentacao;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteFichaCompletavel;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\FonteRegistry;
use App\Services\Investigacao\AcervoInvestigativo;
use App\Services\Monitoramento\ClassificadorMovimentacao;
use App\Services\Monitoramento\NotificadorAlteracoes;
use App\Services\Monitoramento\NotificadorMovimentacoes;
use App\Services\Monitoramento\ParteDoProcesso;
use App\Services\Monitoramento\PolosProcesso;
use App\Services\Monitoramento\VinculosProcesso;
use App\Support\Monitoramento\MigracaoDeSistema;
use App\Support\Monitoramento\SistemaProcessual;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Persiste o acervo processual e a trilha de movimentações a partir do corpo CRU de uma consulta
 * processual.
 *
 * Lê o cru, e não o resumo normalizado, de propósito: o resumo filtra as coleções aninhadas para
 * não inchar o jsonb de `consulta_resultados` (seriam ~1.300 objetos de petição por página de 25
 * processos). O dado vive aqui, em tabela própria, onde serve ao diff e à timeline.
 *
 * Totalmente agnóstico de tribunal — conversa só pelo contrato `FonteProcessual`. Tribunal novo
 * entra sem uma linha de mudança aqui. Ver docs/produtos/monitoramento-processos/expansao-tribunais.md.
 */
class PersistenciaProcessos
{
    public function __construct(
        private ClassificadorMovimentacao $classificador,
        private NotificadorMovimentacoes $notificador,
        private NotificadorAlteracoes $notificadorAlteracoes,
        private VinculosProcesso $vinculos,
        private PolosProcesso $polos,
        private ParteDoProcesso $partes,
    ) {}

    /**
     * @param  array<string,mixed>  $raw  corpo completo da resposta do provedor
     * @param  ?string  $numeroConsultado  o número que foi PERGUNTADO nesta chamada, quando foi
     *                                     uma consulta por número (nunca por documento). É o
     *                                     fallback para o bug medido no TJSP 1º/2º grau: consulta
     *                                     por número devolve o registro completo (movimentações,
     *                                     vara, juiz, valor da causa) mas com o campo `processo`
     *                                     do próprio registro VAZIO — a origem só o preenche
     *                                     quando a busca é por documento. Sem o fallback, o guard
     *                                     de número vazio abaixo descartava dado real e pago.
     * @return array{processos: int, novos: int, movimentacoes_novas: int, notificadas: int, alteracoes_notificadas: int, lacunas: list<string>, aguardando_ficha: int}
     */
    public function gravar(
        FonteProcessual $fonte,
        array $raw,
        int $userId,
        ?int $participanteId = null,
        ?int $clienteId = null,
        ?string $numeroConsultado = null,
        // Ato com data ANTERIOR a esta (Y-m-d) entra como histórico — primeira leitura do outro
        // grau de um processo que já tinha trilha (ver `VarreduraProcessos::acompanharOutroGrau`).
        ?string $historicoAntesDe = null,
    ): array {
        $registros = $fonte->registrosDe($raw);

        $resumo = [
            'processos' => 0, 'novos' => 0, 'movimentacoes_novas' => 0,
            // Atos ANTIGOS que a janela mais funda trouxe e que não viram alerta. Contados à
            // parte de `movimentacoes_novas` de propósito: somá-los diria "50 novidades" num
            // processo parado há anos. Ver `$maisAntigaConhecida` em `gravarUm()`.
            'movimentacoes_historicas' => 0,
            'notificadas' => 0, 'alteracoes_notificadas' => 0, 'lacunas' => [],
        ];

        /** @var list<int> $aguardandoFicha */
        $aguardandoFicha = [];

        // Histórico permanece no resultado/comprovante da consulta. Não sobrescrever a capa
        // atual nem gerar alertas: o acervo operacional tem uma linha por usuário+CNJ.
        if ($fonte instanceof \App\Services\Consultas\Contracts\FonteAcervoHistorico) {
            return $resumo;
        }

        // Números cuja PRIMEIRA instância nesta gravação foi linha de base. O mesmo número chega em
        // várias instâncias na mesma resposta (TJMT: PJe 2º, PJe 1º e Apolo); sem herdar a linha de
        // base, as instâncias seguintes encontravam as movimentações da primeira e viravam
        // novidade — 378 alertas de atos antigos na 1ª varredura de um processo (2026-10-16).
        $linhaDeBaseNestaGravacao = [];

        foreach ($registros as $registro) {
            if (! is_array($registro)) {
                continue;
            }

            $numero = Processo::normalizarNumero($registro[$fonte->chaveNumeroNoRegistro()] ?? null);

            if ($numero === '') {
                $numero = $numeroConsultado !== null ? Processo::normalizarNumero($numeroConsultado) : '';
            }

            if ($numero === '') {
                continue;
            }

            $r = DB::transaction(fn () => $this->gravarUm($fonte, $registro, $numero, $userId, $participanteId, $clienteId, $numeroConsultado !== null,
                isset($linhaDeBaseNestaGravacao[$numero]), $historicoAntesDe));
            if ($r['linha_de_base']) {
                $linhaDeBaseNestaGravacao[$numero] = true;
            }
            if ($r['ganhou_vinculo']) {
                $this->registrarFicha($r['processo']);
            }

            // Linha sem ficha e sem nenhuma movimentação conhecida: o processo está no acervo, mas
            // ainda não foi LIDO. Fica na fila de completação (ver `CompletarFichasProcessuaisJob`).
            if ($r['aguarda_ficha']) {
                $aguardandoFicha[] = $r['processo']->id;
            }

            $resumo['processos']++;
            $resumo['novos'] += $r['novo'] ? 1 : 0;
            $resumo['movimentacoes_novas'] += $r['movimentacoes_novas'];
            $resumo['movimentacoes_historicas'] += $r['movimentacoes_historicas'];

            if ($r['lacuna']) {
                $resumo['lacunas'][] = $numero;
            }

            // LINHA DE BASE é não haver movimentação conhecida — não "o processo ser novo".
            // A distinção importa: no monitoramento por número o usuário cadastra o processo
            // primeiro e a varredura traz as movimentações depois, então o processo já existe na
            // primeira captura. Amarrar em `$novo` faria cada processo cadastrado à mão despejar
            // 5 alertas — e a primeira varredura da Vivo, 1.000.
            if ($r['linha_de_base']) {
                $this->silenciar($r['processo']);

                continue;
            }

            // ═══ GATE DE COBERTURA ═══
            //
            // **Só processo COM ASSINATURA gera aviso.** Uma resposta desta chamada traz até 25
            // processos da parte, e só os assinados foram comprados — os outros vieram de carona.
            // Sem este gate, avisar era automático para todos eles, em três caminhos distintos:
            //
            //  - varredura do monitoramento agrupada por documento (`VarreduraProcessos`): 1
            //    processo pago arrastava os irmãos da mesma parte no mesmo tribunal;
            //  - vigilância da PARTE (`VigilanciaPartes`), que é assinatura de DESCOBERTA — ela
            //    promete "apareceu processo novo contra você", nunca acompanhamento de andamento;
            //  - consulta avulsa à la carte (`ProcessarConsultaJob`), em que o usuário só pediu
            //    para ver o acervo e passava a receber e-mail dele para sempre.
            //
            // Caso real que abriu isto: o processo 1044270-58.2025.8.26.0506 (`monitorado = false`,
            // sem `cobrado_ate`) mandou "Dados do processo mudaram" na varredura das 6h porque um
            // IRMÃO do mesmo cliente estava monitorado.
            //
            // O dado continua sendo gravado e continua aparecendo na tela: já foi pago nesta
            // resposta, e jogá-lo fora seria pior. O que o gate corta é o AVISO ATIVO — a única
            // coisa que a assinatura vende.
            if (! $r['processo']->monitorado) {
                $this->silenciar($r['processo']);

                continue;
            }

            // Notificação SEMPRE depois do commit da transação e em try/catch próprio: sob
            // RefreshDatabase o `afterCommit` não dispara, e falha de alerta não pode desfazer
            // uma captura já paga (memory project-emails-transacionais).
            if ($r['movimentacoes_novas'] > 0) {
                try {
                    $resumo['notificadas'] += $this->notificador->notificarProcesso($r['processo']);
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            // Alteração cadastral é aviso PRÓPRIO, não anexo do de movimentação: o e-SAJ costuma
            // redistribuir sem publicar movimento correspondente, então amarrar um ao outro faria
            // a mudança de vara passar em silêncio justamente no caso em que ela é a única
            // notícia do dia.
            if ($r['alteracoes'] > 0) {
                try {
                    $resumo['alteracoes_notificadas'] += $this->notificadorAlteracoes
                        ->notificarProcesso($r['processo']);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        $resumo['aguardando_ficha'] = count($aguardandoFicha);

        $this->completarFichas($fonte, $userId, $aguardandoFicha);

        return $resumo;
    }

    /**
     * Agenda a leitura das fichas que a busca não abriu.
     *
     * 🔴 Aqui e não em cada chamador. Quem grava relação processual são TRÊS caminhos (consulta
     * avulsa, varredura do monitoramento e vigilância da parte), e um processo lido pela metade é
     * o mesmo defeito nos três: "0 movimentações" sem ninguém ter olhado. Repetir o agendamento em
     * cada um deles seria a terceira cópia da mesma regra a divergir.
     *
     * O gate é o CONTRATO (`FonteFichaCompletavel`), não o nome da fonte: quem não guarda endereço
     * de ficha não tem o que completar e não passa daqui. `completar_max` é o freio do caso
     * patológico — ele corta a fila, nunca o acervo já gravado.
     *
     * @param  list<int>  $ids
     */
    private function completarFichas(FonteProcessual $fonte, int $userId, array $ids): void
    {
        if ($ids === [] || ! $fonte instanceof FonteFichaCompletavel
            || ! (bool) config('consultas.providers.eproc.completar_fichas', true)) {
            return;
        }

        $teto = max(0, (int) config('consultas.providers.eproc.completar_max', 2000));

        try {
            CompletarFichasProcessuaisJob::dispatch(
                $fonte instanceof Fonte ? $fonte->chave() : '',
                $userId,
                array_slice($ids, 0, $teto),
            );
        } catch (\Throwable $e) {
            // Agendamento é acabamento: falhar nele não pode desfazer uma captura já gravada.
            report($e);
        }
    }

    /**
     * Tira da fila de aviso tudo que este processo tem pendente, sem emitir nada.
     *
     * Dois motivos para drenar em vez de simplesmente não notificar:
     *
     *  - **a fila não pode crescer para sempre.** Pendência é reavaliada em toda captura; um
     *    processo lido de carona há meses acumularia centenas de linhas `notificada_em IS NULL`
     *    para nada.
     *  - **assinar depois não pode despejar o passado.** Sem o dreno, o dia em que o usuário liga
     *    o monitoramento a primeira varredura encontraria todo o histórico pendente e mandaria
     *    dezenas de alertas de fatos velhos — é o mesmo despejo que a `linha_de_base` evita.
     *
     * A tela NÃO depende disto para destacar novidade: o realce e o contador da listagem comparam
     * `detectada_em` com `processos.visto_em` (leitura do usuário), não com `notificada_em`
     * (aviso do robô). Drenar apaga o e-mail, nunca o destaque.
     */
    private function silenciar(Processo $processo): void
    {
        $processo->movimentacoes()->whereNull('notificada_em')
            ->update(['notificada_em' => now()]);

        // Alteração cadastral entra no mesmo dreno. Fora daqui ela ficava pendente para sempre no
        // processo cuja captura caiu na linha de base — e reapareceria como aviso na primeira
        // captura que TIVESSE movimentação conhecida, meses depois do ato.
        $processo->alteracoes()->whereNull('notificada_em')
            ->update(['notificada_em' => now()]);
    }

    /**
     * O processo que acabou de ganhar cliente ou participante leva a pessoa para o acervo do
     * Estúdio, com ficha (`AcervoInvestigativo::registrarParteDoProcesso`). Roda depois da
     * transação do processo: uma falha aqui fica no log e nunca desfaz a gravação.
     */
    private function registrarFicha(Processo $processo): void
    {
        if ($processo->excluido_em !== null || ($processo->participante_id === null && $processo->cliente_id === null)) {
            return;
        }
        try {
            // A transação própria vira savepoint se houver outra por fora, que segue intacta.
            DB::transaction(fn () => app(AcervoInvestigativo::class)->registrarParteDoProcesso($processo));
        } catch (\Throwable $e) {
            Log::warning('processos.ficha.nao_registrada', ['processo_id' => $processo->id, 'erro' => $e->getMessage()]);
        }
    }

    /**
     * @param  array<string,mixed>  $registro
     * @return array{novo: bool, ganhou_vinculo: bool, aguarda_ficha: bool, movimentacoes_novas: int, alteracoes: int, lacuna: bool, linha_de_base: bool, processo: Processo}
     */
    private function gravarUm(
        FonteProcessual $fonte,
        array $registro,
        string $numero,
        int $userId,
        ?int $participanteId,
        ?int $clienteId,
        bool $porNumero,
        bool $linhaDeBaseHerdada = false,
        ?string $historicoAntesDe = null,
    ): array {
        // 🔴 `comArquivados()` é OBRIGATÓRIO aqui. O scope global esconde o processo dormente, e
        // sem ele o `firstOrNew` não acharia a linha existente: tentaria INSERT e bateria na
        // unique `(user_id, numero_cnj)`. O sintoma seria a varredura estourando em processo que
        // o usuário nem vê.
        $processo = Processo::comArquivados()->firstOrNew(['user_id' => $userId, 'numero_cnj' => $numero]);
        $novo = ! $processo->exists;
        $sequenciador = match ($fonte->provider()) {
            'seeu_publico' => 'seeu',
            'tjrj_dcp' => 'dcp',
            default => 'projudi',
        };
        $campoSequencia = $sequenciador.'_eventos_sequenciados';
        $eventosProjudiSequenciados = (bool) (((array) $processo->extras)[$campoSequencia] ?? false);

        // Reencontrado por uma busca viva = deixou de ser dormente. Arquivar é dormência, não
        // lápide: se a origem devolve o processo para um alvo que o usuário consultou agora, ele
        // volta ao acervo com a linha do tempo que já tinha — que é o motivo inteiro de não
        // apagá-lo quando o cadastro dono foi excluído.
        //
        // 🔴 Exceto o que o USUÁRIO excluiu (`excluido_em`): a busca por documento, OAB ou
        // vigilância devolveria o homônimo que ele acabou de tirar. A gravação segue — o dado foi
        // pago —, mas o processo continua fora do acervo até monitorarem pelo número.
        if ($processo->excluido_em === null) {
            $processo->arquivado_em = null;
        }

        // Movimentações conhecidas ANTES de gravar as novas — é a âncora do diff e da lacuna.
        //
        // 🔴 Sem as publicações do DJEN (`rotulo = 'djen'`, monitoramento por OAB): o hash delas nunca
        // casa com o do tribunal e a data vem de anos atrás. Contadas aqui, o processo que nasceu
        // pela OAB perderia a LINHA DE BASE na primeira captura do tribunal e anos de atos velhos
        // sairiam como novidade.
        $doTribunal = fn () => ProcessoMovimentacao::where('processo_id', $processo->id)
            ->where(fn ($q) => $q->whereNull('rotulo')->orWhere('rotulo', '!=', 'djen'));
        $conhecidos = $novo ? [] : $doTribunal()->pluck('hash')->all();
        // Mesmo ato com outra grafia na mesma data (ver `ProcessoMovimentacao::textoComparavel()`).
        $comparaveis = [];
        if (! $novo) {
            foreach ($doTribunal()->get(['data', 'texto']) as $existente) {
                $comparaveis[$existente->data->format('Y-m-d').'|'.ProcessoMovimentacao::textoComparavel((string) $existente->texto)] = true;
            }
        }
        // Linha de base: nenhuma movimentação conhecida, OU outra instância deste mesmo número já
        // abriu a linha de base nesta gravação (ver `gravar()`).
        $linhaDeBase = $linhaDeBaseHerdada || $conhecidos === [];
        $ultimaConhecida = $novo ? null : $doTribunal()->max('data');

        // 🔴 A data MAIS ANTIGA já conhecida — a fronteira do backfill histórico.
        //
        // Existe por causa da troca de origem de 2026-09-01: o endpoint PAGO tem teto de 5
        // movimentações, o portal público entrega o processo INTEIRO (105 no primeiro medido). Num
        // processo que já era monitorado, a primeira varredura pela origem nova traz dezenas de
        // atos de ANOS atrás — todos inéditos para o nosso banco, todos "novos" pelo hash.
        //
        // Sem esta âncora, o `NotificadorMovimentacoes` dispararia um alerta para cada ato antigo
        // não-ruído (≈53% do corpus): o cliente receberia dezenas de avisos sobre despachos de
        // 2015 como se tivessem acabado de acontecer. Num produto de PRAZO, é o pior tipo de ruído
        // — ensina o usuário a ignorar o alerta que um dia vai importar.
        $maisAntigaConhecida = $novo ? null : $doTribunal()->min('data');

        $dados = $this->naMedidaDaColuna($fonte->dadosProcessoDe($registro));
        // Proveniência da descoberta OAB não é campo da ficha do tribunal e sobrevive à leitura.
        if (isset($processo->extras['tjba_militancia'])) {
            $dados['extras'] = (array) ($dados['extras'] ?? []);
            $dados['extras']['tjba_militancia'] = $processo->extras['tjba_militancia'];
        }
        // Graus já lidos pela varredura (ver `VarreduraProcessos::acompanharOutroGrau`): é estado do
        // monitoramento, não campo da ficha — sem isto a leitura seguinte o apagava.
        if (isset($processo->extras['graus_lidos'])) {
            $dados['extras'] = (array) ($dados['extras'] ?? []);
            $dados['extras']['graus_lidos'] = $processo->extras['graus_lidos'];
        }
        // Migração de sistema (ver `marcarMigracao`): é o que manda a varredura ao sistema de destino.
        // Sem isto a primeira leitura no destino regravava `extras` sem a marca, e a seguinte voltava
        // à trilha congelada da origem — o 11391 do TJMG em 26/10/2026.
        if (isset($dados['extras'])) {
            $dados['extras'] = (array) $dados['extras']
                + array_intersect_key((array) $processo->extras, array_flip(['migrado_para', 'migrado_em']));
        }
        // Abrir pelo CNJ confirma o processo, não a identidade do alvo de uma busca nominal.
        if ($porNumero && ! $novo && (((array) $processo->extras)['busca_nominal'] ?? false)
            && (((array) $processo->extras)['identidade_confirmada'] ?? null) === false) {
            $dados['extras'] = array_replace((array) ($dados['extras'] ?? []), [
                'busca_nominal' => true, 'identidade_confirmada' => false,
            ]);
        }

        // 🔴 LEITURA RASA só preenche o que falta. É a linha de uma relação que não abriu a ficha
        // (a fonte a marca com `leitura_rasa`): número e dois nomes, sem advogado e com o polo
        // rotulado `autor`/`reu` qualquer que seja a classe. Por cima de uma ficha ela não é
        // notícia, é perda — e o diff abaixo a anunciava como "Partes mudou". E2E de 2026-09-16:
        // a busca da CEMIG no TJMG abre 25 fichas e lê 1.802 linhas; toda busca seguinte regravaria
        // as linhas por cima das fichas. Grau e fonte também ficam: a linha não prova instância.
        $rasaAgora = ($registro['leitura_rasa'] ?? false) === true;
        $rasa = ! $novo && $rasaAgora;

        if ($rasa) {
            // ⚠️ `extras` é a exceção, e por chave: é ali que mora o ENDEREÇO da ficha
            // (`ficha_url`), o dado que permite completar depois sem captcha. Tratando a coluna
            // inteira como "já preenchida", o endereço nunca chegava ao processo que já tinha
            // qualquer outro extra — medido: 58 de 1.827 na busca da CEMIG.
            $extras = (array) ($dados['extras'] ?? []);

            $dados = array_filter(
                $dados,
                fn ($valor, string $campo) => blank($processo->getAttribute($campo)),
                ARRAY_FILTER_USE_BOTH,
            );

            if ($extras !== []) {
                // O que já estava vence; o que a linha trouxe de novo entra.
                $dados['extras'] = ((array) $processo->extras) + $extras;
            }
        }

        // Outra INSTÂNCIA não é outro estado do processo. O recurso mantém o número, e no 2º grau
        // quem recorre aparece como "autor": a CEMIG, ré na ação, vira autora. Comparar a leitura
        // do 2º grau com a do 1º acusava "Partes mudou" em 78 processos na primeira busca.
        $outraInstancia = ! $novo
            && isset($dados['grau'], $processo->grau)
            && (int) $dados['grau'] !== (int) $processo->grau;

        // Outro SISTEMA também não. Cada um escreve a mesma ficha do seu jeito: o PJe e o eproc do
        // TJMG dizem "Juízo da 1ª Vara…" e "1ª Vara…", "[CÍVEL] EXECUÇÃO FISCAL (1116)" e "EXECUÇÃO
        // FISCAL", e o eproc reescreve cada ato do PJe como "Juntado(a) - … - ID no PJe". Na troca, o
        // diff anunciava "Mudança de vara" e os atos já conhecidos voltavam como novidade — 11403 e
        // 11404 em 27/10/2026, lidos pelo eproc e pelo PJe no mesmo dia.
        $sistemaAnterior = $novo ? null
            : SistemaProcessual::daFonte(app(FonteRegistry::class)->get((string) $processo->fonte_chave));
        $sistemaAgora = $fonte instanceof Fonte ? SistemaProcessual::daFonte($fonte) : null;
        $outroSistema = $sistemaAnterior !== null && $sistemaAgora !== null && $sistemaAnterior !== $sistemaAgora;

        $processo->fill($dados);

        // 🔴 A MARCA de "esta ficha já foi lida" — e a razão de ela existir.
        //
        // Sem ela, "o processo está completo?" era adivinhado por "tem movimentação?", e isso
        // errava nos dois sentidos: processo lido por ficha que não tem evento nenhum parecia
        // incompleto para sempre, e processo cuja ficha nunca abriu parecia pronto assim que uma
        // varredura por número trouxe trilha. Com a marca, a fila de completação (`aguarda_ficha`)
        // e o job perguntam a mesma coisa, ao acervo: esta ficha já foi aberta alguma vez?
        //
        // É gravada só na leitura COMPLETA, e só por fonte que tem ficha a completar.
        if (! $rasaAgora && $fonte instanceof FonteFichaCompletavel) {
            $processo->extras = ((array) $processo->extras) + ['ficha_lida_em' => now()->toDateString()];
        }

        $processo->numero_formatado = Processo::formatarNumero($numero);
        $processo->tribunal = Processo::tribunalDoNumero($numero);

        if (! $rasa || blank($processo->fonte_chave)) {
            $processo->fonte_chave = method_exists($fonte, 'chave') ? $fonte->chave() : null;
        }
        $processo->ultima_vez_visto_em = now();
        $processo->ultima_verificacao_em = now();

        if ($novo) {
            $processo->primeira_vez_em = now();
        }

        // Processo NOVO nunca nasce sem pasta: sem parte ele vira `avulso{id}` na chave de
        // varredura, ou seja uma chamada paga só para ele, e some das pastas do acervo.
        //
        // 🔴 O gate `$novo` é deliberado. Órfão que JÁ existe não é adotado aqui: a varredura dele
        // passa por este mesmo caminho com os dois ids nulos, e sem o gate ela arquivaria sozinha,
        // na empresa própria, processo que o usuário ainda vai classificar à mão. Quem conserta
        // legado é `ProcessosController::vincularParte()`, com humano decidindo.
        if ($novo && $participanteId === null && $clienteId === null) {
            [$participanteId, $clienteId] = $this->partes->paraPersistencia($userId, $numero);
        }

        // Vínculo com a parte: só PREENCHE, nunca sobrescreve. O mesmo processo pode ser
        // alcançado por consultas de alvos diferentes (o participante de um lado, o cliente do
        // outro), e a primeira associação conhecida é a que vale — trocar em silêncio moveria o
        // processo de dono na tela do usuário.
        $processo->participante_id ??= $participanteId;
        $processo->cliente_id ??= $clienteId;
        $ganhouVinculo = $processo->isDirty(['participante_id', 'cliente_id']);

        // Diff cadastral ANTES do save — depois do UPDATE o valor antigo não existe mais em lugar
        // nenhum. É o que permite a linha do tempo mostrar "mudou de vara" / "valor retificado",
        // fato processual que o e-SAJ costuma NÃO publicar como movimentação.
        // Sem nenhuma movimentação conhecida, esta é a PRIMEIRA leitura de verdade do processo — o
        // que mudou em relação ao índice é a leitura terminando, não fato do tribunal. É a mesma
        // régua da `linha_de_base` que já silencia o alerta de movimentação; aqui ela evita que o
        // registro nasça na trilha, em vez de nascer e ser silenciado.
        $primeiraLeitura = $conhecidos === [];

        $alteracoes = ($novo || $rasa || $outraInstancia || $outroSistema || $primeiraLeitura)
            ? []
            : $this->diffCadastral($processo);

        // `area` e as numerações alternativas são promovidas de `extras` para coluna: a primeira
        // porque é filtro do acervo, as segundas porque são BUSCA — e buscar dentro de jsonb com
        // LIKE por linha é caro e não indexa. O dado já vinha na resposta paga; só não era usado.
        $processo->area = $this->texto($processo->extras['area'] ?? null);

        $numeros = $this->vinculos->numerosAlternativos($processo);
        $processo->numeros_alternativos = $numeros['lista'] ?: null;
        $processo->numeros_busca = $numeros['busca'];

        $processo->save();

        foreach ($alteracoes as $alteracao) {
            ProcessoAlteracao::create($alteracao + [
                'processo_id' => $processo->id,
                'detectada_em' => now(),
            ]);
        }

        // Apensos: monitorar o principal e não o apenso é cobertura falsa, e a fonte já contou o
        // vínculo de graça nesta mesma resposta.
        $this->vinculos->sincronizar($processo);

        $movimentacoes = $fonte->movimentacoesDe($registro);
        // Projudi/SEEU publicam sequência estável, e o DCP do TJRJ a `ordem` do ato (2026-10-23).
        // Dois eventos podem ter data/texto iguais. O menor evento conserva o hash legado; os demais
        // ganham identidade pela sequência.
        $primeiroEvento = [];
        if (in_array($fonte->provider(), ['tjba_projudi', 'seeu_publico', 'tjrj_dcp'], true)) {
            foreach ($movimentacoes as $mov) {
                if (! is_int($mov['evento'] ?? null) || $mov['evento'] < 1) {
                    continue;
                }
                $base = ProcessoMovimentacao::hashDe($mov['data'], $mov['texto']);
                $primeiroEvento[$base] = min($primeiroEvento[$base] ?? PHP_INT_MAX, $mov['evento']);
            }
        }
        $novas = 0;
        // Atos antigos absorvidos em silêncio nesta captura (ver `$maisAntigaConhecida`).
        $historicas = 0;

        foreach ($movimentacoes as $mov) {
            $hash = ProcessoMovimentacao::hashDe($mov['data'], $mov['texto']);
            $hashLegado = $hash;
            if (isset($primeiroEvento[$hash]) && is_int($mov['evento'] ?? null)
                && $mov['evento'] !== $primeiroEvento[$hash]) {
                $hash = sha1($hash.'|'.$sequenciador.'|'.$mov['evento']);
            }

            if (in_array($hash, $conhecidos, true)) {
                // O teor pode chegar depois da primeira captura, sem mudar a identidade do ato.
                if (($mov['teor'] ?? null) !== null) {
                    $existente = ProcessoMovimentacao::where('processo_id', $processo->id)
                        ->where('data', $mov['data'])->where('hash', $hash)->first();
                    if ($existente && ($existente->teor === null || ($fonte->provider() === 'tjba_projudi'
                        && strlen($mov['teor']) > strlen($existente->teor)
                        && str_starts_with($mov['teor'], $existente->teor)))) {
                        $existente->forceFill(['teor' => $mov['teor']])->save();
                    }
                }

                continue;
            }

            // Origem reescreveu o texto de um ato já conhecido ("1ª V." → "1 V."): hash novo, ato
            // velho. Sem isto ele vira novidade e sai no aviso. Ato sequenciado tem identidade própria.
            if ($hash === $hashLegado
                && isset($comparaveis[$mov['data'].'|'.ProcessoMovimentacao::textoComparavel($mov['texto'])])) {
                continue;
            }

            $sinais = $this->classificador->classificar($mov['texto'], $mov['data']);

            // firstOrCreate e não create: a paginação instável do e-SAJ devolve o mesmo processo
            // duas vezes na MESMA varredura (medido: 5 dos 25 da página 2 também vieram na
            // página 1), então a colisão acontece dentro de uma execução só.
            // Ato ANTERIOR ao mais antigo que já conhecíamos não pode ser novidade: ele já
            // existia quando começamos a olhar, e só aparece agora porque a janela da origem
            // ficou mais funda. Nasce com `notificada_em` preenchida — entra na timeline (que é
            // o ganho da origem nova) sem virar alerta.
            // A primeira captura de movimentações pode chegar muito depois do cadastro.
            $backfill = $linhaDeBase
                || ($maisAntigaConhecida !== null && $mov['data'] < $maisAntigaConhecida)
                || ($historicoAntesDe !== null && $mov['data'] < $historicoAntesDe)
                // Na troca de sistema, o ato até a última data conhecida é o mesmo com outro texto.
                || ($outroSistema && $ultimaConhecida !== null && $mov['data'] <= $ultimaConhecida)
                // Recuperar duplicatas colapsadas no legado não deve alertar como ato novo.
                || (! $eventosProjudiSequenciados && $hash !== $hashLegado && in_array($hashLegado, $conhecidos, true));

            $criada = ProcessoMovimentacao::firstOrCreate(
                ['processo_id' => $processo->id, 'data' => $mov['data'], 'hash' => $hash],
                [
                    'texto' => $mov['texto'],
                    'teor' => $mov['teor'] ?? null,
                    'historica' => $backfill,
                    'tier' => $sinais['tier'],
                    'rotulo' => $sinais['rotulo'],
                    'prazo_inicio_em' => $sinais['prazo_inicio_em'],
                    'detectada_em' => now(),
                    'notificada_em' => $backfill ? now() : null,
                ],
            );

            // Teor que chega DEPOIS enriquece a linha existente, em vez de criar outra.
            //
            // 🔴 É o ponto inteiro de o teor morar fora do hash: a busca do documento no eproc é
            // uma requisição separada e pode falhar (ou estar sob o teto de documentos por
            // consulta). Sem este ramo, o ato ficaria para sempre com o teor da primeira captura
            // — inclusive quando essa captura foi a que falhou.
            if (! $criada->wasRecentlyCreated && ($mov['teor'] ?? null) !== null && $criada->teor === null) {
                $criada->forceFill(['teor' => $mov['teor']])->save();
            }

            if ($criada->wasRecentlyCreated) {
                // Backfill não conta como movimentação NOVA: o número alimenta o alerta, o resumo
                // e a decisão de lacuna, e contá-lo diria "50 novidades" num processo parado.
                $backfill ? $historicas++ : $novas++;
            }
        }

        if ($primeiroEvento !== []) {
            $processo->extras = array_replace((array) $processo->extras, [$campoSequencia => true]);
            $processo->save();
        }
        $this->marcarMigracao($fonte, $processo, $movimentacoes);

        // Lacuna: TODAS as movimentações da janela são inéditas e havia histórico antes. Sem
        // nenhuma âncora em comum, não dá para provar continuidade — pode ter caído uma 6ª pela
        // janela de 5. Diff PARCIAL (1 a 4 novas) prova continuidade e não é lacuna.
        // ⚠️ A conta compara com o que a janela DESTA captura trouxe de novo, descontando o
        // backfill: com a origem que devolve o processo inteiro, `count($movimentacoes)` são 105 e
        // `$novas` nunca as igualaria, então a lacuna deixaria de ser detectada em silêncio — o
        // oposto do bug, e igualmente ruim.
        $daJanela = count($movimentacoes) - $historicas;

        // Na troca de sistema nenhum texto casa com o anterior, então "nada em comum" não prova buraco.
        $lacuna = ! $novo
            && ! $outroSistema
            && $daJanela > 0
            && $novas === $daJanela
            && $conhecidos !== [];

        if ($lacuna) {
            // Só as da janela: a mais antiga do BACKFILL é de anos atrás e faria a lacuna
            // declarar um buraco que nunca existiu.
            $daJanelaDatas = array_filter(
                array_column($movimentacoes, 'data'),
                fn (string $data) => $maisAntigaConhecida === null || $data >= $maisAntigaConhecida,
            );
            $maisAntigaNova = $daJanelaDatas === [] ? $ultimaConhecida : min($daJanelaDatas);

            $processo->forceFill([
                'possivel_lacuna' => true,
                // Buraco datável: entre o que já se conhecia e o mais antigo que chegou agora.
                'lacuna_de' => $ultimaConhecida,
                'lacuna_ate' => $maisAntigaNova,
            ])->save();
        } elseif ($processo->possivel_lacuna && $novas > 0 && $novas < count($movimentacoes)) {
            // Diff PARCIAL numa varredura seguinte prova continuidade — há movimentação em comum
            // com o que já se conhecia, logo nada caiu pela janela desta vez. Sem este ramo a flag
            // era write-once: o processo ficava presa a varredura diária para sempre (ignorando o
            // período que o cliente escolheu e pagou) e todo alerta futuro repetia as MESMAS datas
            // de um buraco havia muito fechado.
            $processo->forceFill([
                'possivel_lacuna' => false,
                'lacuna_de' => null,
                'lacuna_ate' => null,
            ])->save();
        }

        return [
            'novo' => $novo,
            'ganhou_vinculo' => $ganhouVinculo,
            // Linha de relação de um processo cuja ficha NUNCA foi aberta: está no acervo sem ter
            // sido lido. É o insumo de `completarFichas()`.
            'aguarda_ficha' => $rasaAgora
                && $fonte instanceof FonteFichaCompletavel
                && ! isset(((array) $processo->extras)['ficha_lida_em'])
                && $fonte->enderecoDaFicha((array) $processo->extras) !== null,
            'movimentacoes_novas' => $novas,
            // Atos antigos que a janela mais funda trouxe e que NÃO viram alerta. Sai no retorno
            // para a varredura poder registrar o enriquecimento sem confundi-lo com novidade.
            'movimentacoes_historicas' => $historicas,
            'alteracoes' => count($alteracoes),
            'lacuna' => $lacuna,
            // Nada conhecido antes desta captura ⇒ o que chegou é histórico, não novidade.
            'linha_de_base' => $linhaDeBase,
            'processo' => $processo,
        ];
    }

    /**
     * O e-SAJ declarou que o processo foi para outro sistema? (2026-10-01)
     *
     * O tribunal migra com o MESMO número e o e-SAJ segue achando o processo, com a trilha
     * congelada. Marca `extras.migrado_para`/`migrado_em` uma vez; se o destino não é lido por nós,
     * o monitoramento pausa como `migrado` — o comando de varredura não repesca esse motivo, então
     * para de cobrar. TJSP → eproc segue monitorado pela porta eproc (`VarreduraProcessos`).
     *
     * Só a família e-SAJ e o PJe do TJMG: é neles que as frases foram medidas, e o Projudi herda a
     * base sem herdar o sistema. O TJMG migra o `5…` do PJe para o eproc com o mesmo número
     * (2026-10-23) e o PJe segue mostrando a trilha congelada.
     *
     * @param  list<array{data: string, texto: string}>  $movimentacoes
     */
    private function marcarMigracao(FonteProcessual $fonte, Processo $processo, array $movimentacoes): void
    {
        if (! $fonte instanceof Fonte || ! in_array($fonte->provider(), ['esaj', 'tjmg_pje'], true)) {
            return;
        }

        // Já marcado também passa pela regra da pausa: quem reativar um processo migrado à mão
        // (`MonitorarProcessoService::ativar` limpa o motivo) volta a pausar na leitura seguinte.
        $sistema = ((array) $processo->extras)['migrado_para'] ?? null;

        if ($sistema === null) {
            $migracao = MigracaoDeSistema::detectar($movimentacoes);

            if ($migracao === null) {
                return;
            }

            $sistema = $migracao['sistema'];
            $processo->extras = ((array) $processo->extras) + array_filter([
                'migrado_para' => $sistema,
                'migrado_em' => $migracao['data'],
            ]);
        }

        if ($processo->monitorado && ! MigracaoDeSistema::temPortaDeDestino($processo->tribunal, $sistema)) {
            $processo->monitoramento_pausado_motivo = 'migrado';
        }

        $processo->save();
    }

    /**
     * Campos cadastrais que mudaram nesta captura, prontos para virar linha da trilha.
     *
     * Três coisas NÃO são alteração e ficam de fora de propósito:
     *  - **dirty espúrio** — `decimal:2` devolve string e a ordem das chaves do jsonb varia, então
     *    o `getDirty()` acusa mudança onde o valor é o mesmo; a comparação é feita normalizada.
     *  - **null → valor** — é a ficha sendo completada (campo que a fonte não trazia antes), não
     *    um ato do tribunal. Anunciar "Juiz mudou de — para Fulano" seria mentira.
     *  - **valor → null** — a fonte omitiu o campo nesta varredura. Omissão não prova remoção, e
     *    a paginação instável do e-SAJ já provou que ausência ≠ inexistência.
     *
     * @return list<array{campo: string, de: string, para: string}>
     */
    private function diffCadastral(Processo $processo): array
    {
        $mudancas = [];
        $sujos = $processo->getDirty();

        foreach (array_keys(ProcessoAlteracao::ROTULOS) as $campo) {
            if (! array_key_exists($campo, $sujos)) {
                continue;
            }

            $de = $this->valorComparavel($campo, $processo->getOriginal($campo));
            $para = $this->valorComparavel($campo, $processo->getAttribute($campo));

            if ($de === null || $para === null || $de === $para) {
                continue;
            }

            if ($campo === 'polos' && ! $this->alguemSaiuDoPolo($processo)) {
                continue;
            }

            $mudancas[] = ['campo' => $campo, 'de' => $de, 'para' => $para];
        }

        return $mudancas;
    }

    /**
     * Alguém que estava no polo SUMIU nesta captura?
     *
     * 🔴 É a pergunta que o alerta de partes promete responder — "quem processa quem mudou" — e
     * não era a que o diff fazia. Ele comparava o texto ROTULADO, então a ficha rerrotulando os
     * mesmos nomes (`autor` → `exequente`) ou listando um perito que a linha não tinha virava
     * "Partes mudou": 1.145 numa noite, na reconsulta da CEMIG em 2026-09-16.
     *
     * Por isso a decisão é por CONJUNTO DE NOMES: parte que entra é leitura completando (ou
     * litisconsorte novo, que o card mostra na hora); parte que SAI é fato, e continua alertando.
     *
     * ⚠️ O preço é conhecido e aceito: um litisconsorte genuinamente novo não gera mais alerta
     * próprio. Entre perder esse aviso e mandar mil alarmes falsos sobre processo que não mudou,
     * o alarme falso é o defeito pior — ele ensina o cliente a ignorar o alerta que um dia importa.
     */
    private function alguemSaiuDoPolo(Processo $processo): bool
    {
        $antes = $this->polos->nomesComparaveis($this->polosComoArray($processo->getOriginal('polos')));
        $agora = $this->polos->nomesComparaveis($this->polosComoArray($processo->getAttribute('polos')));

        return array_diff($antes, $agora) !== [];
    }

    /** O jsonb chega ora como array (atributo convertido), ora como string (original do banco). */
    private function polosComoArray(mixed $valor): array
    {
        if (is_array($valor)) {
            return $valor;
        }

        $decodificado = json_decode((string) $valor, true);

        return is_array($decodificado) ? $decodificado : [];
    }

    /**
     * Corta o texto da origem no tamanho da COLUNA — e é gravação inteira que isso salva.
     *
     * 🔴 Medido em 2026-09-17, no 5253996-89.2024.8.13.0024: o eproc empilha a taxonomia inteira do
     * assunto (*"Apuração de Irregularidade no Serviço Público, Processo Administrativo Disciplinar
     * ou Sindicância, Servidor Público Civil, DIREITO ADMINISTRATIVO…"*, 190 caracteres) e
     * `assunto` é `varchar(180)`. O `QueryException` derruba a TRANSAÇÃO: não se perde o assunto, se
     * perde o processo — classe, partes, valor e as 80 movimentações que vieram na mesma leitura.
     *
     * E some em silêncio: quem chama trata falha de ficha como incidente isolado, então o processo
     * simplesmente ficava eternamente "sem conteúdo", indistinguível dos que a origem não publica.
     *
     * ⚠️ Cortar é escolha consciente contra alargar a coluna: o campo é rótulo de tela e de filtro,
     * não texto de peça; 180 caracteres cobrem o assunto de todas as origens medidas, e o eproc é a
     * única que concatena a hierarquia inteira. Se um dia isso virar perda real, o lugar de guardar
     * a cauda é `extras`, não a coluna.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function naMedidaDaColuna(array $dados): array
    {
        foreach (['classe' => 180, 'assunto' => 180, 'foro' => 180, 'vara' => 180, 'juiz' => 180, 'area' => 60] as $campo => $limite) {
            if (is_string($dados[$campo] ?? null) && mb_strlen($dados[$campo]) > $limite) {
                $dados[$campo] = rtrim(mb_substr($dados[$campo], 0, $limite - 1)).'…';
            }
        }

        return $dados;
    }

    /** Texto limpo ou null. `-` é o "vazio" do e-SAJ e não é conteúdo. */
    private function texto(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return ($texto === '' || $texto === '-') ? null : $texto;
    }

    /**
     * Um polo em texto comparável, seja ele string ou estrutura.
     *
     * O e-SAJ manda o polo como TEXTO (`autor: "Fulano"`); o PJe da Justiça do Trabalho manda uma
     * LISTA de objetos (`polo_ativo: [{nome, tipo, representantes[]}]`). Antes daqui o diff fazia
     * `(string) $v` no valor cru e estourava `Array to string conversion` na primeira varredura de
     * um processo trabalhista — erro que aborta a gravação inteira, não só o diff.
     *
     * Só o `nome` entra na comparação: `tipo` e `representantes` mudam com o andamento (troca de
     * advogado é rotina) e virariam alerta de "mudança de parte", que é o alerta mais alarmante
     * que o produto emite.
     */
    private function poloEmTexto(mixed $polo): string
    {
        if (is_array($polo)) {
            $nomes = [];

            foreach ($polo as $parte) {
                $nome = is_array($parte) ? ($parte['nome'] ?? null) : $parte;
                $nome = preg_replace('/\s+/u', ' ', trim((string) ($nome ?? '')));

                if ($nome !== '') {
                    $nomes[] = $nome;
                }
            }

            sort($nomes);

            return implode(', ', array_unique($nomes));
        }

        // Mesma regra do ramo acima, que só valia para o PJe: **advogado fora da comparação**.
        //
        // O e-SAJ manda nome da parte e advogados grudados numa string só, e ela caía aqui inteira
        // — então substabelecimento e renúncia (rotina) viravam "Dados do processo mudaram", o
        // alerta que o produto reserva para mudança de PARTE. Caso real: o processo
        // 1044270-58.2025.8.26.0506 gerou digest porque um dos três advogados do polo ativo saiu.
        return (string) $this->polos->semAdvogados((string) $polo);
    }

    /** Forma canônica do valor de um campo para comparar e exibir. Vazio vira null. */
    private function valorComparavel(string $campo, mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        if ($campo === 'polos') {
            // O jsonb chega ora como array (atributo já convertido), ora como string (original do
            // banco). Ordenar as chaves impede que reordenação do provedor vire "mudança".
            $polos = is_array($valor) ? $valor : json_decode((string) $valor, true);
            // `json_decode` de um escalar devolve escalar (`"Fulano"` → string), e `ksort` sobre
            // não-array é TypeError no PHP 8 — que subiria pelo `diffCadastral`, dentro da
            // transação, e faria a captura inteira ser revertida. Chamada paga descartada por um
            // dado malformado que nem é a regra.
            $polos = is_array($polos) ? $polos : [];
            ksort($polos);

            $partes = [];
            foreach ($polos as $chave => $polo) {
                $texto = $this->poloEmTexto($polo);

                // 🔴 "e outros" é a origem DECLARANDO que o polo está incompleto — e polo
                // incompleto não se compara, do mesmo jeito que `null` não se compara.
                //
                // A linha da relação do eproc escreve `LUCIMARA DE OLIVEIRA FARINA e outros`; a
                // ficha do mesmo processo lista os três autores. Comparar os dois textos acusava
                // "Partes mudou" quando o que houve foi a leitura sendo COMPLETADA — medido em
                // 2026-09-17 no processo 5163912-81.2020.8.13.0024. No processo monitorado isso
                // vira e-mail de mudança de parte, o alerta mais alarmante que o produto emite,
                // sobre um fato que não aconteceu.
                //
                // O preço é conhecido: enquanto o polo só for conhecido pela linha, troca de parte
                // ali não vira alerta. Provar mudança com dado declarado incompleto é impossível —
                // e errar para o lado do alarme falso é o pior dos dois.
                if (preg_match('/\be\s+outros\b/ui', $texto) === 1) {
                    return null;
                }

                if ($texto !== '') {
                    $partes[] = $chave.': '.$texto;
                }
            }

            return $partes === [] ? null : implode(' · ', $partes);
        }

        if ($campo === 'valor_acao') {
            return is_numeric($valor) ? number_format((float) $valor, 2, '.', '') : null;
        }

        $texto = preg_replace('/\s+/u', ' ', trim((string) $valor));

        return $texto === '' ? null : $texto;
    }
}
