<?php

namespace App\Services;

use App\Models\Alerta;
use App\Models\Participante;
use App\Models\ParticipanteScore;
use App\Models\User;
use App\Notifications\AlertaDigestNotification;
use App\Notifications\AlertaImediatoNotification;
use App\Support\Alertas\CatalogoAlertas;
use App\Support\Documento;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AlertaCentralService
{
    public function __construct(
        private NotasFiscaisAlertService $notasFiscaisAlertService,
        private GuiaAlertaService $guiaAlertaService,
    ) {}

    /**
     * Buffer de alertas notificáveis coletados durante um `recalcular` (F3). `null` =
     * modo imediato (1 alerta = 1 e-mail, usado pelo monitoramento). Array = coletando
     * pro digest. Sempre volta a `null` no `flushColeta`.
     *
     * @var array<int, Alerta>|null
     */
    private ?array $coleta = null;

    /*
     * `CLASSES` e `CLASSE_OUTROS` saíram em 2026-08-12 para App\Support\Alertas\CatalogoAlertas.
     *
     * Elas eram uma das TRÊS cópias da taxonomia (junto do `tabTipos` no JS da Central e da
     * `categoria` que cada gerador grava), e as três já discordavam em produção. Pior: a lista de
     * tipos aqui citava cinco que nenhum gerador emite e omitia dezoito que emite — entre eles a
     * família `processo_*` inteira, que por isso não tinha aba e só aparecia em "Todos".
     *
     * "Outros" também morreu junto: com todo tipo tendo classe no catálogo, o balde perdeu a
     * razão de existir.
     */

    /**
     * Alertas ativos do usuário agrupados por classe (na ordem de `CLASSES`),
     * opcionalmente restritos a um conjunto de IDs e/ou a um cliente. Só inclui
     * classes com ≥1 alerta. Reusado pela geração do PDF (escopo por cliente).
     *
     * @param  int[]|null  $ids
     * @return array<int, array{key: string, label: string, cor: string, alertas: Collection<int, Alerta>}>
     */
    public function alertasAtivosAgrupados(int $userId, ?array $ids = null, ?int $clienteId = null): array
    {
        $query = Alerta::doUsuario($userId)->ativos()
            ->with(['participante:id,razao_social,documento', 'cliente:id,razao_social']);

        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }

        if ($clienteId !== null) {
            $query->where('cliente_id', $clienteId);
        }

        $alertas = $query
            ->orderByRaw("CASE severidade WHEN 'alta' THEN 3 WHEN 'media' THEN 2 WHEN 'baixa' THEN 1 ELSE 0 END DESC")
            ->orderByDesc('created_at')
            ->get();

        // A classe sai do CATÁLOGO, pelo tipo — não mais de um índice local com fallback para a
        // `categoria` gravada. As duas fontes discordavam (`fornecedor_irregular` era classe
        // `fornecedores` aqui e `categoria = compliance` no registro), e quem lia o agrupamento
        // via um número diferente do que via na aba.
        $porClasse = $alertas->groupBy(fn (Alerta $a) => CatalogoAlertas::classeDe($a->tipo));

        $grupos = [];
        foreach (CatalogoAlertas::CLASSES as $key => $meta) {
            if ($porClasse->has($key)) {
                $grupos[] = [
                    'key' => $key,
                    'label' => $meta['label'],
                    'cor' => $meta['cor'],
                    'alertas' => $porClasse->get($key)->values(),
                ];
            }
        }

        return $grupos;
    }

    /**
     * Recalcula todos os alertas para o usuário.
     */
    public function recalcular(int $userId, ?int $clienteId = null): array
    {
        $novos = 0;
        $atualizados = 0;
        $allHashes = [];

        // F3: durante o recalcular, os alertas notificáveis são COLETADOS e viram 1
        // digest no fim (senão importar um SPED com N fornecedores irregulares dispara
        // N e-mails). Fora do recalcular (monitoramento 1-a-1), o modo é imediato.
        // try/finally garante o flush + reset mesmo se um detector estourar (o loop de
        // usuários do command reusa a mesma instância — não pode vazar coleta).
        //
        // ⚠️ Se JÁ existe uma janela aberta (`agruparEnvios`, na varredura de processos), este
        // recalcular NÃO abre a sua: sobrescrever `$this->coleta` descartaria os alertas já
        // bufferados lá fora — que nunca seriam enviados — e o flush do fim usaria o userId
        // errado. A janela externa recolhe tudo e envia no fechamento dela. O serviço é singleton,
        // então os dois caminhos compartilham de fato o mesmo buffer.
        if ($this->coleta !== null) {
            return $this->executarRecalculo($userId, $novos, $atualizados, $allHashes);
        }

        $this->coleta = [];

        try {
            return $this->executarRecalculo($userId, $novos, $atualizados, $allHashes);
        } finally {
            $this->flushColeta($userId);
        }
    }

    /**
     * Roda `$fn` com os e-mails AGRUPADOS: o que for notificável dentro dela vira 1 digest no fim
     * em vez de N mensagens.
     *
     * Existe para a varredura de processos. `NotificadorMovimentacoes` emite **um alerta por
     * processo** — granularidade certa para o card da Central, e o motor de varredura cobre até 25
     * processos da mesma parte numa chamada só. Sem esta janela, um dia movimentado numa carteira
     * de 200 processos vira 200 e-mails, e caixa inutilizável não é incômodo: é canal silenciado,
     * que é o mesmo que prazo perdido.
     *
     * **Não aninha.** Se já estiver coletando (dentro de um `recalcular`), só executa — abrir uma
     * segunda janela descarregaria a coleta da primeira no meio do caminho.
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    public function agruparEnvios(int $userId, callable $fn): mixed
    {
        if ($this->coleta !== null) {
            return $fn();
        }

        $this->coleta = [];

        try {
            return $fn();
        } finally {
            $this->flushColeta($userId);
        }
    }

    /**
     * @param  array<int, string>  $allHashes
     * @return array{novos: int, atualizados: int, resolvidos: int}
     */
    /**
     * As categorias que `executarRecalculo()` de fato detecta — e, por isso, as únicas que ele
     * tem autoridade para auto-resolver.
     *
     * `monitoramento` (varredura processual) e `rede` (cruzamento com o cadastro) nascem em
     * serviços próprios; quem sabe se eles ainda valem é quem os emite.
     */
    private const CATEGORIAS_DO_RECALCULO = ['notas_fiscais', 'compliance', 'importacao'];

    private function executarRecalculo(int $userId, int $novos, int $atualizados, array $allHashes): array
    {
        // 1. Alertas de notas fiscais (7 detectores do NotasFiscaisAlertService)
        $resultado = $this->notasFiscaisAlertService->detectar($userId, []);

        // Os detectores agregam por usuário (não por cliente). Quando TODAS as notas EFD do
        // usuário são de um único cliente, o alerta é inequivocamente daquele cliente — atribui
        // pra aparecer no filtro/rótulo por cliente. Se cruzam vários, fica null (não mis-atribui).
        $clienteUnicoNotas = $this->clienteUnicoDasNotas($userId);

        foreach ($resultado['alertas'] as $alerta) {
            if (($alerta['tipo'] ?? '') === 'paid' || ($alerta['total_afetados'] ?? 0) <= 0) {
                continue;
            }

            $hash = hash('sha256', "$userId:{$alerta['id']}");
            $allHashes[] = $hash;

            $data = [
                'tipo' => $alerta['id'],
                'titulo' => $alerta['titulo'],
                'descricao' => $alerta['descricao'],
                'severidade' => $alerta['severidade'],
                'total_afetados' => $alerta['total_afetados'],
                'detalhes' => $alerta['detalhes'],
                'categoria' => 'notas_fiscais',
                'cliente_id' => $clienteUnicoNotas,
            ];

            $this->upsertAlerta($userId, $hash, $data)->wasRecentlyCreated ? $novos++ : $atualizados++;
        }

        // 2. Alertas de compliance por participante (acionáveis, 1 por CNPJ).
        // `nunca_consultado` NÃO entra aqui — é agregado num único alerta abaixo
        // (senão um import de empresa própria gera dezenas de alertas de ruído).
        $complianceDetectors = [
            'situacao_irregular' => 'detectarSituacaoIrregular',
            'consulta_vencida' => 'detectarConsultaVencida',
        ];

        foreach ($complianceDetectors as $tipo => $method) {
            $participantes = $this->$method($userId);

            foreach ($participantes as $p) {
                $hash = hash('sha256', "$userId:$tipo:{$p->id}");
                $allHashes[] = $hash;

                $data = $this->buildComplianceAlertData($tipo, $p);

                $this->upsertAlerta($userId, $hash, $data)->wasRecentlyCreated ? $novos++ : $atualizados++;
            }
        }

        // 2b. Nunca consultado — alerta AGREGADO (1 por usuário, não 1 por CNPJ).
        $nuncaConsultados = $this->detectarNuncaConsultado($userId);
        if ($nuncaConsultados->isNotEmpty()) {
            $hash = hash('sha256', "$userId:nunca_consultado");
            $allHashes[] = $hash;

            $total = $nuncaConsultados->count();
            $data = [
                'tipo' => 'nunca_consultado',
                'categoria' => 'compliance',
                'severidade' => 'baixa',
                'titulo' => "{$total} participante(s) nunca consultado(s)",
                'descricao' => "{$total} participante(s) com notas fiscais nunca tiveram os dados cadastrais verificados na Receita Federal. Consulte-os para checar regularidade.",
                'total_afetados' => $total,
                // Lista (renderizada como tabela no detalhe); capada por defesa de escala.
                'detalhes' => $nuncaConsultados->take(100)->map(fn ($p) => [
                    'razao_social' => $p->razao_social,
                    'documento' => $p->documento,
                ])->values()->all(),
            ];

            $this->upsertAlerta($userId, $hash, $data)->wasRecentlyCreated ? $novos++ : $atualizados++;
        }

        // 3. Alertas de risco BI (fornecedores irregulares com notas, gap de importações)
        $fornecedoresIrregulares = $this->detectarFornecedoresIrregularesComNotas($userId);
        foreach ($fornecedoresIrregulares as $f) {
            $hash = hash('sha256', "$userId:fornecedor_irregular:{$f->participante_id}");
            $allHashes[] = $hash;

            $valorFormatado = number_format((float) $f->valor_em_risco, 2, ',', '.');

            $data = [
                'tipo' => 'fornecedor_irregular',
                'categoria' => 'compliance',
                'severidade' => 'alta',
                'participante_id' => $f->participante_id,
                'cliente_id' => $f->cliente_id,
                'titulo' => "Fornecedor irregular com {$f->total_notas} nota(s) — R$ {$valorFormatado} em risco",
                'descricao' => "{$f->razao_social} ({$f->documento}) esta com situacao {$f->situacao_cadastral} e possui {$f->total_notas} nota(s) fiscal(is) vinculadas totalizando R$ {$valorFormatado}.",
                'total_afetados' => (int) $f->total_notas,
                'valor_risco' => (float) $f->valor_em_risco,
                'detalhes' => [
                    'participante_id' => $f->participante_id,
                    'razao_social' => $f->razao_social,
                    'documento' => $f->documento,
                    'situacao_cadastral' => $f->situacao_cadastral,
                    'total_notas' => (int) $f->total_notas,
                    'valor_em_risco' => (float) $f->valor_em_risco,
                ],
            ];

            $this->upsertAlerta($userId, $hash, $data)->wasRecentlyCreated ? $novos++ : $atualizados++;
        }

        // 3b. Certidões positivas (fornecedores E clientes) — 1 alerta por CNPJ, agrupando
        // as certidões irregulares. Fonte: participante_scores (cobre participante e cliente,
        // já mescla consultas parciais). Complementa `fornecedor_irregular` (que só olha
        // situação cadastral) — aqui o gatilho é a certidão positiva.
        $certidoesPositivas = $this->detectarCertidoesPositivas($userId);
        foreach ($certidoesPositivas as $alvo) {
            $hash = hash('sha256', "$userId:certidao_positiva:{$alvo['tipo_alvo']}:{$alvo['alvo_id']}");
            $allHashes[] = $hash;

            $data = $this->buildCertidaoPositivaAlertData($alvo);

            $this->upsertAlerta($userId, $hash, $data)->wasRecentlyCreated ? $novos++ : $atualizados++;
        }

        // 3c. Certidões REGULARES vencendo (≤30 dias) ou já vencidas — 1 alerta por CNPJ.
        // Avisa ANTES de virar problema (renovar a certidão a tempo). Popula vence_em.
        $certidoesVencendo = $this->detectarCertidoesVencendo($userId);
        foreach ($certidoesVencendo as $alvo) {
            // A FAIXA entra no hash pelo mesmo motivo do 3d: cruzar de 15 para 7 (ou vencer e
            // cruzar pos1/pos7) tem de nascer alerta novo, senão o upsert atualiza a linha no
            // lugar, `notificado_em` continua preenchido e o usuário recebe UM e-mail para
            // sempre. Era o comportamento até aqui.
            $hash = hash('sha256', "$userId:certidao_vencendo:{$alvo['tipo_alvo']}:{$alvo['alvo_id']}:{$alvo['faixa']}");
            $allHashes[] = $hash;

            $data = $this->buildCertidaoVencendoAlertData($alvo);

            $this->upsertAlerta($userId, $hash, $data)->wasRecentlyCreated ? $novos++ : $atualizados++;
        }

        // 3d. Certidões do REGISTRO canônico (tabela `certidoes` — inclui as judiciais do
        // vertical advocacia) dentro da janela de aviso do usuário. Hash inclui a FAIXA: ao
        // cruzar cada faixa nasce alerta novo (novo e-mail via pipeline padrão) e o da faixa
        // anterior auto-resolve no passo 4 — avisos antes E lembretes depois do vencimento, sem
        // spam diário. As 4 certidões fiscais do CERTIDOES_MAP ficam de fora (cobertas pelo 3c).
        foreach ($this->detectarCertidoesRegistroVencendo($userId) as $item) {
            $hash = hash('sha256', "$userId:certidao_registro:{$item['certidao']->id}:{$item['faixa']}");
            $allHashes[] = $hash;

            $data = $this->buildCertidaoRegistroAlertData($item);

            $this->upsertAlerta($userId, $hash, $data)->wasRecentlyCreated ? $novos++ : $atualizados++;
        }

        $gapImportacoes = $this->detectarGapImportacoes($userId);
        if ($gapImportacoes) {
            $hash = hash('sha256', "$userId:gap_importacao");
            $allHashes[] = $hash;

            $totalMeses = count($gapImportacoes);
            $data = [
                'tipo' => 'gap_importacao',
                'categoria' => 'importacao',
                'severidade' => 'media',
                'titulo' => "{$totalMeses} mês(es) sem importação EFD nos últimos 12 meses",
                'descricao' => "Foram detectados {$totalMeses} meses sem nenhuma importação EFD (Fiscal ou Contribuições). Meses faltantes podem indicar obrigações acessórias não entregues.",
                'total_afetados' => $totalMeses,
                'detalhes' => [
                    'meses_faltantes' => $gapImportacoes,
                    'total_meses' => $totalMeses,
                ],
            ];

            $this->upsertAlerta($userId, $hash, $data)->wasRecentlyCreated ? $novos++ : $atualizados++;
        }

        // 4. Auto-resolver alertas que não foram mais detectados. Save por-modelo (não bulk
        // update) pra o observer registrar a auditoria "auto_resolvido" (Sistema).
        //
        // 🔴 **Só as categorias que ESTE recálculo produz.** Alerta de outra origem
        // (`monitoramento`, `rede`) nunca vai estar em `$allHashes` — não porque deixou de ser
        // verdade, mas porque quem o produz nem foi consultado aqui. Sem este recorte, o
        // recálculo diário resolvia o alerta alheio às 06:00 e a origem dele o reativava horas
        // depois, todo dia: medido em produção em 2026-09-04 no alerta 1030, quatro voltas em
        // quatro dias, com uma transição de auditoria por volta e o card sumindo e voltando na
        // tela do usuário sem que nada tivesse mudado.
        $aResolver = Alerta::where('user_id', $userId)
            ->where('status', 'ativo')
            ->whereIn('categoria', self::CATEGORIAS_DO_RECALCULO)
            ->whereNotIn('hash', $allHashes)
            ->get();

        foreach ($aResolver as $alerta) {
            $alerta->status = 'resolvido';
            $alerta->resolvido_em = now();
            $alerta->save();
        }
        $resolvidos = $aResolver->count();

        return [
            'novos' => $novos,
            'atualizados' => $atualizados,
            'resolvidos' => $resolvidos,
        ];
    }

    /**
     * Ponto ÚNICO de criação/atualização de alerta — e, por isso, o único lugar que
     * decide se sai e-mail. `wasRecentlyCreated` distingue novo × atualizado.
     *
     * "Resolvido" REATIVA se o problema persiste nos dados (o usuário achou que resolveu,
     * mas o detector ainda o encontra) — impede esconder problema real. Só "Ignorado" é
     * silêncio permanente (dispensa deliberada).
     */
    private function upsertAlerta(int $userId, string $hash, array $data): Alerta
    {
        $existing = Alerta::where('user_id', $userId)->where('hash', $hash)->first();

        if ($existing) {
            $updateData = $data;
            if ($existing->status !== 'ignorado') {
                $updateData['status'] = 'ativo';
            }
            $existing->update($updateData);
            $this->notificarSeRelevante($existing);

            return $existing;
        }

        $alerta = Alerta::create(array_merge($data, [
            'user_id' => $userId,
            'hash' => $hash,
            'status' => 'ativo',
        ]));

        $this->notificarSeRelevante($alerta);

        return $alerta;
    }

    /**
     * Gate de e-mail imediato: só alerta ATIVO de severidade alta/média, com o toggle
     * do usuário ligado, da VERTICAL de quem recebe e ainda NÃO notificado.
     *
     * `notificado_em` é a guarda de idempotência — `alertas:recalcular` roda diário e faz
     * upsert por hash; sem essa guarda, um alerta ainda ativo reenviaria e-mail todo dia.
     * Severidade baixa nunca dispara imediato (só o centro de alertas + resumo semanal).
     */
    private function notificarSeRelevante(Alerta $alerta): void
    {
        // Fecha só a fila legada. O ledger novo controla cada canal separadamente.
        if (($alerta->detalhes['avisos_personalizados'] ?? false) === true) {
            if ($alerta->notificado_em === null) {
                $alerta->forceFill(['notificado_em' => now()])->saveQuietly();
            }

            return;
        }

        // 🔴 `rede` NUNCA manda e-mail imediato, em nenhuma severidade. O achado é útil e não é
        // urgente: nada vence, nada prescreve, e o cruzamento continua verdadeiro amanhã. A
        // severidade dele existe para ORDENAR o centro de alertas, não para tocar a campainha —
        // e sem esta trava bastaria alguém rotear a emissão pelo caminho padrão para 12 achados
        // virarem 12 e-mails de uma vez. Decisão do usuário em 2026-09-04: só notificação
        // realmente importante sai por e-mail.
        if ($alerta->categoria === 'rede') {
            return;
        }

        // Renovação de certidão só sai no resumo das 18h: cinco renovações no dia são UM e-mail.
        // Sai SEM marcar `notificado_em` — a marca tiraria o alerta da fila do digest.
        if (in_array($alerta->tipo, \App\Support\Monitoramento\RenovacaoCertidao::TIPOS_ALERTA, true)) {
            return;
        }

        if ($alerta->status !== 'ativo'
            || ! in_array($alerta->severidade, ['alta', 'media'], true)
            || $alerta->notificado_em !== null) {
            return;
        }

        $user = User::find($alerta->user_id);

        if (! $user) {
            return;
        }

        $toggle = $alerta->categoria === 'monitoramento' ? 'alertas_monitoramento' : 'alertas_operacionais';

        if (! $user->{$toggle}) {
            return;
        }

        // Frequência: se o usuário pediu "só alta", um alerta média não gera e-mail
        // imediato (continua no centro de alertas e no resumo). Default 'media' = alta+média.
        if (($user->alertas_severidade_minima ?? 'media') === 'alta' && $alerta->severidade !== 'alta') {
            return;
        }

        // Cadência do monitoramento processual: quem pediu diário/semanal não recebe e-mail na
        // hora. Sai SEM marcar `notificado_em` de propósito — a marca é o que tira o alerta da
        // fila do digest, e marcá-lo aqui faria a novidade sumir dos dois canais.
        // Só vale para `monitoramento`: alerta operacional (saldo, cobrança) tem urgência própria
        // e não é o que a preferência endereça.
        if ($alerta->categoria === 'monitoramento' && $user->cadenciaMonitoramento() !== 'imediato') {
            return;
        }

        // Vertical: alerta que não serve à área de quem recebe fica na Central e no resumo, mas
        // não vira e-mail. O catálogo é quem decide (`CatalogoAlertas::serveAVisao`) — e alerta de
        // monitoramento passa sempre, porque é serviço contratado e não inferência nossa.
        // Sai SEM marcar `notificado_em` pelo mesmo motivo da cadência acima: a marca fecha a fila
        // dos OUTROS canais, e o resumo periódico ainda precisa poder contar este alerta.
        if (! CatalogoAlertas::serveAVisao($alerta, $user->visaoNavegacao())) {
            return;
        }

        // Marca já aqui (guarda anti-reenvio): tanto o imediato quanto o digest usam a
        // mesma guarda; se o flush falhar depois, pior caso é 1 e-mail a menos, nunca 2.
        $alerta->notificado_em = now();
        $alerta->saveQuietly();

        // Dentro de um recalcular: coleta pro digest. Fora (monitoramento 1-a-1): imediato.
        if ($this->coleta !== null) {
            $this->coleta[] = $alerta;

            return;
        }

        // Falha de e-mail não pode abortar a detecção (o alerta já está persistido).
        $this->enviarSemFalhar($user, new AlertaImediatoNotification($alerta));
    }

    /**
     * Dispara a notificação isolando qualquer erro da fila/mailer: os alertas já foram
     * gravados; um problema no envio vira log, não uma exceção que sobe pelo recalcular
     * (que perderia os counts e marcaria o usuário como "erro ao recalcular").
     */
    private function enviarSemFalhar(User $user, $notificacao): void
    {
        try {
            $user->notify($notificacao);
        } catch (\Throwable $e) {
            Log::warning('Falha ao enfileirar e-mail de alerta', [
                'user_id' => $user->id,
                'notificacao' => $notificacao::class,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Descarrega os alertas coletados num recalcular: 0 → nada; 1 → e-mail imediato
     * rico (com hero/ficha); 2+ → 1 digest. Sempre reseta a coleta (volta ao modo
     * imediato pro próximo usuário do loop).
     */
    private function flushColeta(int $userId): void
    {
        $alertas = $this->coleta ?? [];
        $this->coleta = null;

        if ($alertas === []) {
            return;
        }

        $user = User::find($userId);

        if (! $user) {
            return;
        }

        $this->enviarSemFalhar($user, count($alertas) === 1
            ? new AlertaImediatoNotification($alertas[0])
            : new AlertaDigestNotification($alertas));
    }

    /**
     * Obtém alertas paginados com filtros.
     */
    public function obterAlertas(int $userId, array $filtros): LengthAwarePaginator
    {
        $query = Alerta::doUsuario($userId);

        // Filtro de status (default: ativo)
        $status = $filtros['status'] ?? 'ativo';
        $query->where('status', $status);

        if (! empty($filtros['severidade'])) {
            $query->where('severidade', $filtros['severidade']);
        }

        if (! empty($filtros['categoria'])) {
            $query->where('categoria', $filtros['categoria']);
        }

        // Recorte por VERTICAL (contador / advogado / imobiliária): filtra por `tipo`, via
        // catálogo, e nunca pela coluna `categoria` — ela é o que cada gerador gravou no passado e
        // já não bate com a classificação atual. Vertical desconhecida é ignorada em silêncio: a
        // Central abre em "todas", e um valor inválido na URL não pode esvaziar a tela.
        if (! empty($filtros['vertical']) && in_array($filtros['vertical'], User::VISOES, true)) {
            $query->whereIn('tipo', CatalogoAlertas::tiposDaVertical($filtros['vertical']));
        }

        if (! empty($filtros['cliente_id'])) {
            $query->where('cliente_id', $filtros['cliente_id']);
        }

        // Busca textual: título/descrição do alerta + razão social/documento do cliente e do
        // participante vinculados. Cobre "acha os alertas da BRENCO" numa carteira grande.
        if (! empty($filtros['busca'])) {
            $termo = trim((string) $filtros['busca']);
            $docLimpo = Documento::normalizar($termo);
            $query->where(function ($q) use ($termo, $docLimpo) {
                $q->where('titulo', 'ilike', "%{$termo}%")
                    ->orWhere('descricao', 'ilike', "%{$termo}%")
                    ->orWhereHas('cliente', fn ($c) => $c->where('razao_social', 'ilike', "%{$termo}%"))
                    ->orWhereHas('participante', function ($p) use ($termo, $docLimpo) {
                        $p->where('razao_social', 'ilike', "%{$termo}%");
                        if ($docLimpo !== '') {
                            $p->orWhere('documento', 'like', "%{$docLimpo}%");
                        }
                    });
            });
        }

        $query->with([
            'participante:id,razao_social,documento',
            'cliente:id,razao_social',
        ]);

        // Ordenação: por materialidade (R$) ou prazo quando pedido; senão prioridade/severidade.
        if (($filtros['ordem'] ?? null) === 'risco') {
            $query->orderByDesc('valor_risco');
        } elseif (($filtros['ordem'] ?? null) === 'prazo') {
            // Prazo mais próximo/vencido primeiro; alertas sem prazo ao fim.
            $query->orderByRaw('vence_em asc nulls last');
        }

        $query->orderByDesc('prioridade')
            ->orderByRaw("CASE severidade WHEN 'alta' THEN 3 WHEN 'media' THEN 2 WHEN 'baixa' THEN 1 ELSE 0 END DESC")
            ->orderByDesc('created_at');

        // Anexa o resumo do guia (cta) pra lista renderizar a ação inline.
        return $query->paginate(50)->through(function (Alerta $alerta) {
            $alerta->setAttribute('guia', $this->guiaAlertaService->resumo($alerta));

            return $alerta;
        });
    }

    /**
     * Retorna resumo dos alertas do usuário.
     */
    public function obterResumo(int $userId): array
    {
        $base = Alerta::doUsuario($userId)->ativos();

        $porSeveridade = (clone $base)
            ->selectRaw('severidade, COUNT(*) as total')
            ->groupBy('severidade')
            ->pluck('total', 'severidade')
            ->toArray();

        $porCategoria = (clone $base)
            ->selectRaw('categoria, COUNT(*) as total')
            ->groupBy('categoria')
            ->pluck('total', 'categoria')
            ->toArray();

        $totalAtivos = array_sum($porSeveridade);

        // Materialidade: soma do valor fiscal em risco dos alertas ativos (glosa + créditos).
        $valorRiscoTotal = (float) (clone $base)->sum('valor_risco');

        $novosHoje = Alerta::doUsuario($userId)
            ->ativos()
            ->whereDate('created_at', today())
            ->count();

        $ultimaAtualizacao = Alerta::doUsuario($userId)
            ->max('updated_at');

        return [
            'total_ativos' => $totalAtivos,
            'por_severidade' => [
                'alta' => $porSeveridade['alta'] ?? 0,
                'media' => $porSeveridade['media'] ?? 0,
                'baixa' => $porSeveridade['baixa'] ?? 0,
            ],
            'por_categoria' => [
                'notas_fiscais' => $porCategoria['notas_fiscais'] ?? 0,
                'compliance' => $porCategoria['compliance'] ?? 0,
                'importacao' => $porCategoria['importacao'] ?? 0,
            ],
            'novos_hoje' => $novosHoje,
            'valor_risco_total' => round($valorRiscoTotal, 2),
            'ultima_atualizacao' => $ultimaAtualizacao,
        ];
    }

    /**
     * Marca o status de um alerta.
     */
    public function marcarStatus(
        int $alertaId,
        int $userId,
        string $status,
        ?string $notas = null,
        ?int $actorUserId = null,
    ): Alerta {
        $alerta = Alerta::where('id', $alertaId)
            ->where('user_id', $userId)
            ->firstOrFail();

        $alerta->status = $status;

        if ($status === 'visto' && $alerta->visto_em === null) {
            $alerta->visto_em = now();
        }

        if ($status === 'resolvido') {
            $alerta->resolvido_em = now();
        }

        // Reabrir: limpa o carimbo de resolução (senão a UI mostra data antiga).
        if ($status === 'ativo') {
            $alerta->resolvido_em = null;
        }

        if ($notas !== null) {
            $alerta->notas = $notas;
        }

        $actorUserId ??= $userId;

        // O escopo do alerta pertence ao owner; a autoria preserva o login que fez a ação.
        AlertaAuditoriaService::comAtor($actorUserId, $this->nomeDoAtor($actorUserId), $notas, function () use ($alerta) {
            $alerta->save();
        });

        return $alerta;
    }

    /**
     * Marca o status de vários alertas de uma vez. Escopado ao user_id (nunca
     * confiar nos ids do frontend). Retorna a quantidade efetivamente alterada.
     *
     * @param  array<int, int|string>  $alertaIds
     */
    public function marcarStatusEmLote(
        array $alertaIds,
        int $userId,
        string $status,
        ?string $notas = null,
        ?int $actorUserId = null,
    ): int {
        $alertas = Alerta::whereIn('id', $alertaIds)
            ->where('user_id', $userId)
            ->get();

        $actorUserId ??= $userId;

        AlertaAuditoriaService::comAtor($actorUserId, $this->nomeDoAtor($actorUserId), $notas, function () use ($alertas, $status, $notas) {
            foreach ($alertas as $alerta) {
                $alerta->status = $status;

                if ($status === 'visto' && $alerta->visto_em === null) {
                    $alerta->visto_em = now();
                }

                if ($status === 'resolvido') {
                    $alerta->resolvido_em = now();
                }

                if ($status === 'ativo') {
                    $alerta->resolvido_em = null;
                }

                if ($notas !== null) {
                    $alerta->notas = $notas;
                }

                $alerta->save();
            }
        });

        return $alertas->count();
    }

    /**
     * Retorna dados de evolução semanal para gráfico ApexCharts.
     */
    public function obterEvolucao(int $userId): array
    {
        $inicioSemanas = now()->subWeeks(11)->startOfWeek();

        $dados = Alerta::doUsuario($userId)
            ->where('created_at', '>=', $inicioSemanas)
            ->selectRaw("DATE_TRUNC('week', created_at) as semana, severidade, COUNT(*) as total")
            ->groupBy('semana', 'severidade')
            ->orderBy('semana')
            ->get();

        // Gerar todas as 12 semanas
        $semanas = [];
        $cursor = $inicioSemanas->copy();
        for ($i = 0; $i < 12; $i++) {
            $semanas[] = $cursor->copy();
            $cursor->addWeek();
        }

        $categorias = [];
        $seriesData = [
            'alta' => [],
            'media' => [],
            'baixa' => [],
        ];

        foreach ($semanas as $index => $semana) {
            $categorias[] = 'Sem '.($index + 1);
            $semanaStr = $semana->format('Y-m-d');

            foreach (['alta', 'media', 'baixa'] as $severidade) {
                $count = $dados
                    ->where('severidade', $severidade)
                    ->first(function ($item) use ($semanaStr) {
                        return Carbon::parse($item->semana)->format('Y-m-d') === $semanaStr;
                    });

                $seriesData[$severidade][] = $count ? (int) $count->total : 0;
            }
        }

        return [
            'categorias' => $categorias,
            'series' => [
                ['name' => 'Alta', 'data' => $seriesData['alta'], 'color' => '#EF4444'],
                ['name' => 'Media', 'data' => $seriesData['media'], 'color' => '#F59E0B'],
                ['name' => 'Baixa', 'data' => $seriesData['baixa'], 'color' => '#6B7280'],
            ],
        ];
    }

    // -------------------------------------------------------
    // Compliance detectors (private)
    // -------------------------------------------------------

    /**
     * Participantes com situação cadastral diferente de ATIVA.
     */
    private function detectarSituacaoIrregular(int $userId): Collection
    {
        // Critério canônico de irregularidade: NOT IN ('02','ATIVA') — o código '02' da Receita
        // É "ATIVA". Usar `!= 'ATIVA'` flagrava '02' como irregular (falso) e divergia dos demais
        // detectores (detectarFornecedoresIrregularesComNotas / BiService).
        return Participante::where('user_id', $userId)
            ->whereNotNull('situacao_cadastral')
            ->whereRaw("UPPER(situacao_cadastral) NOT IN ('', '02', 'ATIVA')")
            ->whereHas('efdNotas')
            ->somenteCnpj() // CPF não é consultável na Receita/InfoSimples — alerta cobre só CNPJ.
            ->get(['id', 'razao_social', 'documento as documento', 'situacao_cadastral', 'cliente_id']);
    }

    /**
     * Participantes com última consulta há mais de 90 dias.
     */
    private function detectarConsultaVencida(int $userId): Collection
    {
        return Participante::where('user_id', $userId)
            ->whereNotNull('ultima_consulta_em')
            ->where('ultima_consulta_em', '<', now()->subDays(90))
            ->whereHas('efdNotas')
            ->somenteCnpj() // CPF não é consultável na Receita/InfoSimples — alerta cobre só CNPJ.
            ->get(['id', 'razao_social', 'documento as documento', 'ultima_consulta_em', 'cliente_id']);
    }

    /**
     * Participantes que nunca foram consultados.
     */
    private function detectarNuncaConsultado(int $userId): Collection
    {
        return Participante::where('user_id', $userId)
            ->whereNull('ultima_consulta_em')
            ->whereHas('efdNotas')
            ->excludingEmpresaPropria()
            ->somenteCnpj() // CPF não é consultável na Receita/InfoSimples — alerta cobre só CNPJ.
            ->get(['id', 'razao_social', 'documento as documento', 'cliente_id']);
    }

    /**
     * Monta os dados do alerta de compliance a partir do tipo e participante.
     */
    private function buildComplianceAlertData(string $tipo, Participante $p): array
    {
        $base = [
            'categoria' => 'compliance',
            'cliente_id' => $p->cliente_id,
            'participante_id' => $p->id,
        ];

        return match ($tipo) {
            'situacao_irregular' => array_merge($base, [
                'tipo' => 'situacao_irregular',
                'severidade' => 'alta',
                'titulo' => "Participante com situacao cadastral {$p->situacao_cadastral}",
                'descricao' => "{$p->razao_social} ({$p->documento_formatado}) esta com situacao cadastral {$p->situacao_cadastral} na Receita Federal.",
                'total_afetados' => 1,
                'detalhes' => [
                    'participante_id' => $p->id,
                    'razao_social' => $p->razao_social,
                    'documento' => $p->documento,
                    'situacao_cadastral' => $p->situacao_cadastral,
                ],
            ]),
            'consulta_vencida' => array_merge($base, [
                'tipo' => 'consulta_vencida',
                'severidade' => 'media',
                'titulo' => "Consulta vencida — {$p->razao_social}",
                'descricao' => "Ultima consulta realizada ha mais de 90 dias ({$p->ultima_consulta_em->format('d/m/Y')}). Recomendamos atualizar os dados cadastrais.",
                'total_afetados' => 1,
                'detalhes' => [
                    'participante_id' => $p->id,
                    'razao_social' => $p->razao_social,
                    'documento' => $p->documento,
                    'ultima_consulta_em' => $p->ultima_consulta_em->toIso8601String(),
                ],
            ]),
            'nunca_consultado' => array_merge($base, [
                'tipo' => 'nunca_consultado',
                'severidade' => 'baixa',
                'titulo' => "Participante nunca consultado — {$p->razao_social}",
                'descricao' => "{$p->razao_social} ({$p->documento}) possui notas fiscais mas nunca teve seus dados cadastrais verificados.",
                'total_afetados' => 1,
                'detalhes' => [
                    'participante_id' => $p->id,
                    'razao_social' => $p->razao_social,
                    'documento' => $p->documento,
                ],
            ]),
        };
    }

    // -------------------------------------------------------
    // BI risk detectors (private)
    // -------------------------------------------------------

    /**
     * Fornecedores com situação irregular que possuem notas EFD vinculadas.
     */
    private function detectarFornecedoresIrregularesComNotas(int $userId): Collection
    {
        return DB::table('efd_notas as n')
            ->join('participantes as p', 'p.id', '=', 'n.participante_id')
            ->where('n.user_id', $userId)
            ->where('n.cancelada', false) // P4: nota cancelada não é valor em risco
            // P1: a MESMA NF-e está nas 2 origens — sem dedup o "valor em risco" e a contagem dobram.
            ->whereRaw("(n.origem_arquivo = 'fiscal' OR NOT EXISTS (SELECT 1 FROM efd_notas f WHERE f.user_id = n.user_id AND f.origem_arquivo = 'fiscal' AND f.chave_acesso IS NOT NULL AND f.chave_acesso = n.chave_acesso))")
            ->whereNotNull('p.situacao_cadastral')
            ->whereRaw("UPPER(p.situacao_cadastral) NOT IN ('02', 'ATIVA')")
            // CPF não é consultável na Receita/InfoSimples — alerta cobre só CNPJ.
            ->whereRaw(Documento::sqlEhCnpj('p.documento'))
            ->select([
                'p.id as participante_id',
                'p.cliente_id',
                'p.documento',
                'p.razao_social',
                'p.situacao_cadastral',
                DB::raw('COUNT(n.id) as total_notas'),
                DB::raw('SUM(n.valor_total) as valor_em_risco'),
            ])
            ->groupBy('p.id', 'p.cliente_id', 'p.documento', 'p.razao_social', 'p.situacao_cadastral')
            ->get();
    }

    /** Coluna de subscore ↔ chave(s) no dados_consultados ↔ rótulo, por certidão de regularidade. */
    private const CERTIDOES_MAP = [
        'cnd_federal' => ['score' => 'score_cnd_federal', 'chaves' => ['cnd_federal'], 'label' => 'CND Federal'],
        'cnd_estadual' => ['score' => 'score_cnd_estadual', 'chaves' => ['cnd_estadual'], 'label' => 'CND Estadual'],
        'fgts' => ['score' => 'score_fgts', 'chaves' => ['crf_fgts', 'fgts'], 'label' => 'FGTS/CRF'],
        'trabalhista' => ['score' => 'score_trabalhista', 'chaves' => ['cndt'], 'label' => 'CNDT (Trabalhista)'],
    ];

    /**
     * Alvos (fornecedores e clientes) com ≥1 certidão de regularidade IRREGULAR (Positiva).
     * Lê de participante_scores (subscore de certidão > 0 = irregular; cobre participante e
     * cliente e já mescla consultas parciais). Anexa valor comprado quando o alvo é fornecedor.
     *
     * @return array<int, array<string, mixed>>
     */
    private function detectarCertidoesPositivas(int $userId): array
    {
        $scores = ParticipanteScore::where('user_id', $userId)
            ->where(function ($q) {
                foreach (self::CERTIDOES_MAP as $m) {
                    $q->orWhere($m['score'], '>', 0);
                }
            })
            ->with([
                'participante:id,razao_social,documento,cliente_id',
                'cliente:id,razao_social,documento',
            ])
            ->get();

        $participanteIds = $scores->pluck('participante_id')->filter()->unique()->values()->all();
        $compras = $participanteIds ? $this->comprasPorParticipanteIds($userId, $participanteIds) : [];

        $alvos = [];
        foreach ($scores as $s) {
            $certidoes = [];
            $severidade = null;

            foreach (self::CERTIDOES_MAP as $categoria => $m) {
                if ((int) ($s->{$m['score']} ?? 0) <= 0) {
                    continue;
                }
                $sev = RiskScoreService::GRAVIDADE_CERTIDAO[$categoria]['severidade'];
                $certidoes[] = [
                    'chave' => $categoria,
                    'label' => $m['label'],
                    'status' => $this->statusCertidaoDados($s->dados_consultados, $m['chaves']),
                    'severidade' => $sev,
                ];
                $severidade = $this->maiorSeveridade($severidade, $sev);
            }

            if ($certidoes === []) {
                continue;
            }

            // Precedência: score de participante (fornecedor) vence score de cliente.
            // `cliente_id` do alerta = cliente do participante (score de participante não guarda
            // cliente_id) — senão o filtro de alertas por cliente exclui este alerta.
            if ($s->participante_id && $s->participante) {
                $tipoAlvo = 'participante';
                $alvoId = $s->participante_id;
                $razao = $s->participante->razao_social;
                $documento = $s->participante->documento;
                $clienteIdAlerta = $s->participante->cliente_id;
            } elseif ($s->cliente_id && $s->cliente) {
                $tipoAlvo = 'cliente';
                $alvoId = $s->cliente_id;
                $razao = $s->cliente->razao_social;
                $documento = $s->cliente->documento;
                $clienteIdAlerta = $s->cliente_id;
            } else {
                continue; // score órfão (alvo removido)
            }

            $alvos[] = [
                'tipo_alvo' => $tipoAlvo,
                'alvo_id' => $alvoId,
                'participante_id' => $s->participante_id,
                'cliente_id' => $clienteIdAlerta,
                'razao_social' => $razao,
                'documento' => $documento,
                'certidoes' => $certidoes,
                'severidade' => $severidade ?? 'media',
                'valor_total' => $compras[$s->participante_id]['valor_total'] ?? null,
                'valor_12m' => $compras[$s->participante_id]['valor_12m'] ?? null,
                'valor_5anos' => $compras[$s->participante_id]['valor_5anos'] ?? null,
                'qtd_notas' => $compras[$s->participante_id]['qtd'] ?? null,
                'qtd_12m' => $compras[$s->participante_id]['qtd_12m'] ?? null,
            ];
        }

        return $alvos;
    }

    /**
     * Piso da janela de aviso, usado só quando a preferência do usuário não resolve (usuário
     * apagado no meio do recalcular). A janela real é a faixa mais larga que a pessoa escolheu.
     */
    private const CERTIDAO_VENCENDO_DIAS = 30;

    /**
     * Alvos (fornecedores e clientes) com ≥1 certidão de regularidade REGULAR dentro da janela de
     * aviso do usuário. Lê de participante_scores (só certidões avaliadas e não irregulares — a
     * positiva já vira `certidao_positiva`). O prazo do alerta = certidão que vence primeiro
     * (mais urgente), e é dela que sai a FAIXA do grupo.
     *
     * As faixas são as MESMAS do detector 3d (preferência única em `/app/perfil/configuracoes`):
     * sem isso a mesma escolha valeria para a certidão judicial e não para a CND federal, e o
     * usuário não teria como saber por quê. Antes desta mudança este detector não tinha faixa
     * nenhuma — era 1 alerta por CNPJ, atualizado no lugar, que rendia UM e-mail e nunca mais.
     *
     * @return array<int, array<string, mixed>>
     */
    private function detectarCertidoesVencendo(int $userId): array
    {
        ['antes' => $faixas, 'pos' => $faixasPos, 'vencida_ate' => $vencidaAteDias] = $this->faixasDoUsuario($userId);

        $hoje = now()->startOfDay();
        $limite = $hoje->copy()->addDays((int) ($faixas[0] ?? self::CERTIDAO_VENCENDO_DIAS));
        $piso = $hoje->copy()->subDays($vencidaAteDias);

        $scores = ParticipanteScore::where('user_id', $userId)
            ->whereNotNull('dados_consultados')
            ->with([
                'participante:id,razao_social,documento,cliente_id',
                'cliente:id,razao_social,documento',
            ])
            ->get();

        $renovando = $this->renovacoesAtivas($userId);
        $alvos = [];
        foreach ($scores as $s) {
            $ref = $s->participante_id ? 'participante:'.$s->participante_id : 'cliente:'.$s->cliente_id;
            $vencendo = [];
            foreach (self::CERTIDOES_MAP as $categoria => $m) {
                // Só certidões REGULARES (subscore 0). Irregular/positiva vai pra certidao_positiva.
                if ((int) ($s->{$m['score']} ?? 0) !== 0) {
                    continue;
                }
                // Renovação ativa de qualquer chave desta certidão (fgts tem duas) cala o aviso.
                if (array_intersect($m['chaves'], array_keys($renovando[$ref] ?? [])) !== []) {
                    continue;
                }
                $validade = $this->dataValidadeCertidao($s->dados_consultados, $m['chaves']);
                // Piso inferior novo: certidão vencida além do teto pós escolhido sai do detector
                // (e o alerta auto-resolve). Antes não havia piso — uma certidão de alvo abandonado
                // seguia gerando "venceu em [data antiga]" para sempre.
                if ($validade === null || $validade->gt($limite) || $validade->lt($piso)) {
                    continue;
                }
                $vencendo[] = [
                    'label' => $m['label'],
                    'validade' => $validade,
                    'vencida' => $validade->lt($hoje),
                    'dias' => $hoje->diffInDays($validade, false),
                ];
            }

            if ($vencendo === []) {
                continue;
            }

            // Ordena por validade (mais urgente primeiro) — define o prazo, a faixa e a severidade.
            usort($vencendo, fn ($a, $b) => $a['validade'] <=> $b['validade']);

            $faixa = $this->faixaDe((int) $vencendo[0]['dias'], $faixas, $faixasPos);

            // Nenhuma faixa cabe (venceu há menos que o 1º lembrete, ou o usuário desligou os
            // lembretes de depois): não há alerta a criar hoje para este alvo.
            if ($faixa === null) {
                continue;
            }

            if ($s->participante_id && $s->participante) {
                $tipoAlvo = 'participante';
                $alvoId = $s->participante_id;
                $razao = $s->participante->razao_social;
                $documento = $s->participante->documento;
                $clienteIdAlerta = $s->participante->cliente_id;
            } elseif ($s->cliente_id && $s->cliente) {
                $tipoAlvo = 'cliente';
                $alvoId = $s->cliente_id;
                $razao = $s->cliente->razao_social;
                $documento = $s->cliente->documento;
                $clienteIdAlerta = $s->cliente_id;
            } else {
                continue;
            }

            $alvos[] = [
                'tipo_alvo' => $tipoAlvo,
                'alvo_id' => $alvoId,
                'participante_id' => $s->participante_id,
                'cliente_id' => $clienteIdAlerta,
                'razao_social' => $razao,
                'documento' => $documento,
                'certidoes' => $vencendo,
                'faixa' => $faixa,
                'faixa_larga' => (int) ($faixas[0] ?? 15),
            ];
        }

        return $alvos;
    }

    /**
     * "participante:ID" => [tipo => true] das renovações ATIVAS: certidão que vai ser renovada
     * sozinha não recebe "vence em 15/7/1" — o cliente pediu para não ser avisado, e sim renovado.
     * Pausada ou cancelada sai daqui, e o alerta de vencimento volta a valer.
     *
     * @return array<string, array<string, true>>
     */
    private function renovacoesAtivas(int $userId): array
    {
        $ativas = [];
        \App\Models\MonitoramentoAssinatura::where('user_id', $userId)
            ->where('modo', \App\Models\MonitoramentoAssinatura::MODO_VENCIMENTO)
            ->where('status', 'ativo')
            ->get()
            ->each(function ($a) use (&$ativas) {
                $ref = $a->cliente_id ? 'cliente:'.$a->cliente_id : 'participante:'.$a->participante_id;
                // As duas chaves do produto: `certidoes.tipo` guarda a que RODOU (`_direta`).
                foreach ($a->fontesSelecionadas() as $tipo) {
                    foreach (\App\Support\Monitoramento\RenovacaoCertidao::chavesDoProduto($tipo) as $chave) {
                        $ativas[$ref][$chave] = true;
                    }
                }
            });

        return $ativas;
    }

    /**
     * Escada de aviso de vencimento de certidão DESTE usuário, resolvida uma vez para os dois
     * detectores (3c, sobre `participante_scores`, e 3d, sobre `certidoes`).
     *
     * Existe pelo mesmo motivo de `faixaDe()`: 3c e 3d têm de responder à MESMA preferência, e
     * enquanto o resolvedor estava copiado nos dois o par divergia no dia em que alguém mexesse
     * num deles. Usuário apagado no meio do recalcular cai no default do produto.
     *
     * ⚠️ `antes[0]` é a janela de aviso INTEIRA, não só a primeira faixa: a certidão que vence
     * além dela não gera alerta nenhum. Com o default `15/7/1` isso são 15 dias — o detector 3c
     * olhava 30 fixos antes de a escada existir, e passou a olhar 15 de propósito (a escada é o
     * único botão, e quem quer 30 escolhe `30,15,7,1` no perfil). Ver
     * docs/verticais/advocacia/certidoes.md.
     *
     * `vencida_ate` é o teto do lembrete PÓS-vencimento: a maior faixa pedida, limitada pelo teto
     * do produto (`certidoes.alerta_vencida_ate_dias`). Sem faixa pós (escada "não lembrar
     * depois") a janela fecha no dia do vencimento e a linha vencida some do detector — que é
     * exatamente o que essa escolha significa.
     *
     * @return array{antes: list<int>, pos: list<int>, vencida_ate: int}
     */
    private function faixasDoUsuario(int $userId): array
    {
        $user = User::find($userId);
        $antes = $user?->faixasCertidaoAntes() ?? array_map('intval', (array) config('certidoes.alerta_faixas', [15, 7, 1]));
        $pos = $user?->faixasCertidaoPosVencimento() ?? array_map('intval', (array) config('certidoes.alerta_faixas_pos', [1, 7, 15]));

        rsort($antes);  // maior → menor (15, 7, 1): a última atribuída no loop é a MENOR que ainda cabe
        sort($pos);     // menor → maior (1, 7, 15): a última atribuída é a MAIOR já cruzada

        return [
            'antes' => $antes,
            'pos' => $pos,
            'vencida_ate' => $pos === []
                ? 0
                : min(max($pos), (int) config('certidoes.alerta_vencida_ate_dias', 30)),
        ];
    }

    /**
     * Faixa de aviso para um prazo, em dias relativos ao vencimento (negativo = já venceu).
     *
     * Compartilhada pelos dois detectores de vencimento de certidão — a regra de "qual faixa é
     * esta" é uma só, e duplicá-la faria 3c e 3d divergirem no dia em que alguém mexesse num deles.
     * Devolve `null` quando nenhuma faixa cabe.
     *
     * @param  list<int>  $antes  decrescente — a última que couber é a MENOR ainda válida
     * @param  list<int>  $pos  crescente — a última já cruzada é a MAIOR
     */
    private function faixaDe(int $dias, array $antes, array $pos): ?string
    {
        $faixa = null;

        if ($dias >= 0) {
            foreach ($antes as $f) {
                if ($dias <= $f) {
                    $faixa = (string) $f;
                }
            }

            return $faixa;
        }

        foreach ($pos as $f) {
            if (-$dias >= $f) {
                $faixa = 'pos'.$f;
            }
        }

        return $faixa;
    }

    /**
     * Monta o alerta de certidão vencendo (1 por CNPJ × faixa). Severidade: a faixa mais larga
     * (menos urgente) é média, o resto — incluindo os lembretes de depois do vencimento — é alta.
     * `vence_em` = certidão que vence primeiro.
     *
     * @param  array<string, mixed>  $alvo
     * @return array<string, mixed>
     */
    private function buildCertidaoVencendoAlertData(array $alvo): array
    {
        $primeira = $alvo['certidoes'][0];
        $tipoTxt = $alvo['tipo_alvo'] === 'cliente' ? 'Cliente' : 'Fornecedor';
        $outrasLabels = implode(', ', array_map(fn ($c) => $c['label'], array_slice($alvo['certidoes'], 1)));

        $venceEm = $primeira['validade'];
        $vencida = $primeira['vencida'];
        $dias = (int) $primeira['dias'];

        // Deriva da faixa do usuário, não do literal 7: quem escolheu "só no dia" tem faixa larga
        // 1, e o antigo `$dias <= 7` marcaria alta o único aviso que essa pessoa recebe.
        $severidade = ((string) $alvo['faixa'] === (string) $alvo['faixa_larga']) ? 'media' : 'alta';

        if ($vencida) {
            $vencidaHa = max(1, -$dias);
            $prazoTxt = $vencidaHa === 1
                ? 'venceu ontem — '.$venceEm->format('d/m/Y')
                : "venceu há {$vencidaHa} dias — ".$venceEm->format('d/m/Y');
        } elseif ($dias === 0) {
            $prazoTxt = 'vence hoje ('.$venceEm->format('d/m/Y').')';
        } elseif ($dias === 1) {
            $prazoTxt = 'vence em 1 dia — '.$venceEm->format('d/m/Y');
        } else {
            $prazoTxt = "vence em {$dias} dias — ".$venceEm->format('d/m/Y');
        }

        $descricao = "{$alvo['razao_social']} ({$alvo['documento']}): a certidão {$primeira['label']} {$prazoTxt}."
            .($outrasLabels !== '' ? ' Outras certidões no período: '.$outrasLabels.'.' : '')
            .($vencida
                ? ' Re-emita para voltar à regularidade — certidão vencida costuma travar licitação, contrato e financiamento.'
                : ' Renove antes do vencimento para manter a regularidade em dia.');

        return [
            'tipo' => 'certidao_vencendo',
            'categoria' => 'compliance',
            'severidade' => $severidade,
            'participante_id' => $alvo['participante_id'],
            'cliente_id' => $alvo['cliente_id'],
            'titulo' => "{$tipoTxt} com certidão vencendo — {$alvo['razao_social']}",
            'descricao' => $descricao,
            'total_afetados' => count($alvo['certidoes']),
            'vence_em' => $venceEm->toDateString(),
            'detalhes' => [
                'tipo_alvo' => $alvo['tipo_alvo'],
                'razao_social' => $alvo['razao_social'],
                'documento' => $alvo['documento'],
                'certidoes' => array_map(fn ($c) => [
                    'label' => $c['label'],
                    'validade' => $c['validade']->format('d/m/Y'),
                    'vencida' => $c['vencida'],
                    'dias' => (int) $c['dias'],
                ], $alvo['certidoes']),
            ],
        ];
    }

    /**
     * Certidões do registro canônico (tabela `certidoes`) dentro da janela de aviso, com a FAIXA
     * atual resolvida. As faixas são as do USUÁRIO (`/app/perfil/configuracoes`), não uma escada
     * fixa: antes do vencimento default `15/7/1`, depois dele default `pos1/pos7/pos15`.
     *
     * Exclui os tipos fiscais já cobertos pelo detector de scores (3c) — nunca 2 alertas pro
     * mesmo vencimento — e as POSITIVAS (irregulares), cujo problema não é o prazo. Certidão
     * renovada (ou vencida além do teto pós) sai da janela e o alerta auto-resolve no passo 4.
     *
     * @return array<int, array{certidao: \App\Models\Certidao, faixa: string, dias: int, faixa_larga: int}>
     */
    private function detectarCertidoesRegistroVencendo(int $userId): array
    {
        ['antes' => $faixas, 'pos' => $faixasPos, 'vencida_ate' => $vencidaAteDias] = $this->faixasDoUsuario($userId);
        $faixaLarga = (int) ($faixas[0] ?? 15);

        $hoje = now()->startOfDay();

        // Tipos cujo vencimento o 3c já alerta lendo participante_scores (fonte única por feature).
        $tiposCobertos = ['cnd_federal', 'cnd_estadual', 'crf_fgts', 'fgts', 'cndt'];

        $certidoes = \App\Models\Certidao::where('user_id', $userId)
            ->whereNotNull('valida_ate')
            ->whereNotIn('tipo', $tiposCobertos)
            // Só REGULARES: 'Positiva' pura é irregular — vira problema próprio, não alerta de prazo
            // ("Positiva com efeito de negativa" é regular e passa, pois != 'Positiva').
            ->where('status', '!=', 'Positiva')
            // Janela: [hoje - vencidaAteDias, hoje + faixaLarga]. O piso inferior impede que uma
            // certidão de alvo abandonado gere alerta 'vencida' eternamente no recalcular diário.
            ->where('valida_ate', '<=', $hoje->copy()->addDays($faixaLarga))
            ->where('valida_ate', '>=', $hoje->copy()->subDays($vencidaAteDias))
            ->with(['participante:id,razao_social,documento,cliente_id', 'cliente:id,razao_social,nome,documento'])
            ->get();

        $renovando = $this->renovacoesAtivas($userId);
        $itens = [];
        foreach ($certidoes as $certidao) {
            $ref = $certidao->alvo_tipo === 'cliente' ? 'cliente:'.$certidao->cliente_id : 'participante:'.$certidao->participante_id;
            if (isset($renovando[$ref][$certidao->tipo])) {
                continue;
            }

            $dias = (int) $hoje->diffInDays($certidao->valida_ate->startOfDay(), false);
            $faixa = $this->faixaDe($dias, $faixas, $faixasPos);

            // Fora de qualquer faixa: venceu há menos dias que o primeiro lembrete pós, ou o usuário
            // desligou os lembretes de depois. Nos dois casos não há alerta a criar hoje.
            if ($faixa === null) {
                continue;
            }

            $itens[] = ['certidao' => $certidao, 'faixa' => $faixa, 'dias' => $dias, 'faixa_larga' => $faixaLarga];
        }

        return $itens;
    }

    /**
     * Alerta de vencimento de certidão do registro (1 por certidão × faixa). `detalhes` carrega
     * a URL de re-emissão em 1 clique (tela Consulta por Fontes com fonte + alvo pré-marcados).
     *
     * @param  array{certidao: \App\Models\Certidao, faixa: string, dias: int, faixa_larga: int}  $item
     * @return array<string, mixed>
     */
    private function buildCertidaoRegistroAlertData(array $item): array
    {
        $certidao = $item['certidao'];
        $dias = $item['dias'];

        // Rótulo curto quando existir: o nome de catálogo é descritivo demais para virar título
        // ("Certidão de inteiro teor da matrícula vence em...").
        $nomeFonte = (string) config(
            "certidoes.rotulo_alerta.{$certidao->tipo}",
            \App\Support\NomeFonte::de($certidao->tipo),
        );

        // 🔴 Certidão cujo alvo NÃO é o CPF/CNPJ não se re-emite em 1 clique: a de inteiro teor é
        // pedida por matrícula + cartório + município + UF, que não estão no registro canônico.
        // Prometer o clique levaria a um formulário vazio — e, nesta fonte, cada tentativa custa
        // emolumento não estornável.
        $reemiteEmUmClique = ! in_array($certidao->tipo, (array) config('certidoes.alvo_proprio', []), true);
        $razao = $certidao->participante?->razao_social
            ?? $certidao->cliente?->razao_social
            ?? $certidao->cliente?->nome
            ?? \App\Support\Cnpj::formatar($certidao->alvo_documento);
        $venceEm = $certidao->valida_ate;

        if (str_starts_with($item['faixa'], 'pos')) {
            $vencidaHa = -$dias;
            $prazoTxt = $vencidaHa === 1
                ? 'venceu ontem — '.$venceEm->format('d/m/Y')
                : "venceu há {$vencidaHa} dias — ".$venceEm->format('d/m/Y');
        } elseif ($dias === 0) {
            $prazoTxt = 'vence hoje ('.$venceEm->format('d/m/Y').')';
        } elseif ($dias === 1) {
            $prazoTxt = 'vence amanhã — '.$venceEm->format('d/m/Y');
        } else {
            $prazoTxt = "vence em {$dias} dias — ".$venceEm->format('d/m/Y');
        }

        $reemitirUrl = $reemiteEmUmClique
            ? route('app.consulta.nova', [
                'fonte' => $certidao->tipo,
                'documento' => $certidao->alvo_documento,
            ])
            : route('app.consulta.nova', ['fonte' => $certidao->tipo]);

        return [
            'tipo' => 'certidao_vencendo',
            // A faixa mais larga (menos urgente) é média; as demais — e todas as de depois do
            // vencimento — são alta. Deriva de faixa_larga (preferência do usuário), não da string
            // literal '15', que quebraria assim que alguém trocasse a escada no perfil.
            'categoria' => 'compliance',
            'severidade' => $item['faixa'] === (string) $item['faixa_larga'] ? 'media' : 'alta',
            'participante_id' => $certidao->participante_id,
            'cliente_id' => $certidao->cliente_id,
            'titulo' => "Certidão {$nomeFonte} {$prazoTxt} — {$razao}",
            'descricao' => "{$razao} ({$certidao->alvo_documento}): a certidão {$nomeFonte}"
                .($certidao->orgao ? " ({$certidao->orgao})" : '')
                ." {$prazoTxt}. "
                .($reemiteEmUmClique
                    ? 'Re-emita em 1 clique pela Consulta por Fontes para manter o dossiê válido.'
                    : 'Para renovar, peça uma nova pela Consulta por Fontes informando a matrícula e o cartório.'),
            'total_afetados' => 1,
            'vence_em' => $venceEm->toDateString(),
            'detalhes' => [
                'tipo_alvo' => $certidao->alvo_tipo,
                'razao_social' => $razao,
                'documento' => $certidao->alvo_documento,
                'certidao_tipo' => $certidao->tipo,
                'certidao_status' => $certidao->status,
                'emitida_em' => $certidao->emitida_em?->format('d/m/Y'),
                'valida_ate' => $venceEm->format('d/m/Y'),
                'arquivo_path' => $certidao->arquivo_path,
                'reemitir_url' => $reemitirUrl,
                // Mesmo shape do 3c: a central reusa renderCertidaoVencendo sem código novo.
                'certidoes' => [[
                    'label' => $nomeFonte,
                    'validade' => $venceEm->format('d/m/Y'),
                    'vencida' => str_starts_with($item['faixa'], 'pos'),
                    'dias' => $dias,
                ]],
            ],
        ];
    }

    /** Extrai e parseia a `data_validade` (formato d/m/Y) de um bloco de certidão. Null se ausente/inválida. */
    private function dataValidadeCertidao(?array $dados, array $chaves): ?\Carbon\Carbon
    {
        if (! is_array($dados)) {
            return null;
        }

        foreach ($chaves as $chave) {
            $bloco = $dados[$chave] ?? null;
            $raw = is_array($bloco) ? ($bloco['data_validade'] ?? null) : null;
            if (! is_string($raw) || trim($raw) === '') {
                continue;
            }
            $data = \App\Support\DataBr::parse($raw);
            if ($data !== null) {
                return $data->startOfDay();
            }
        }

        return null;
    }

    /**
     * Valor COMPRADO por participante (fornecedor), em três janelas por `data_emissao`:
     *  - 12 meses → risco "vivo" (relação corrente): principal para triagem;
     *  - 5 anos (decadência tributária, CTN) → exposição sujeita a glosa de crédito. Créditos de
     *    compras fora dessa janela em regra escapam à revisão do Fisco;
     *  - total → contexto histórico e reconciliação com o Cruzamentos (que é all-time).
     * Semântica idêntica ao Cruzamentos: `origem_arquivo='fiscal'` + `tipo_operacao='entrada'`,
     * sem recorte de cliente. (5 anos a partir da emissão é aproximação — o marco exato de
     * decadência varia entre CTN art. 150 §4º e 173; suficiente para triagem.)
     */
    private function comprasPorParticipanteIds(int $userId, array $ids): array
    {
        $desde12m = now()->subMonths(12)->toDateString();
        $desde5anos = now()->subYears(5)->toDateString();

        return DB::table('efd_notas as n')
            ->where('n.user_id', $userId)
            ->where('n.origem_arquivo', 'fiscal')
            ->where('n.tipo_operacao', 'entrada')
            ->whereIn('n.participante_id', $ids)
            ->groupBy('n.participante_id')
            ->selectRaw('n.participante_id')
            ->selectRaw('COUNT(n.id) as qtd')
            ->selectRaw('SUM(n.valor_total) as valor_total')
            ->selectRaw('SUM(CASE WHEN n.data_emissao >= ? THEN n.valor_total ELSE 0 END) as valor_12m', [$desde12m])
            ->selectRaw('SUM(CASE WHEN n.data_emissao >= ? THEN 1 ELSE 0 END) as qtd_12m', [$desde12m])
            ->selectRaw('SUM(CASE WHEN n.data_emissao >= ? THEN n.valor_total ELSE 0 END) as valor_5anos', [$desde5anos])
            ->get()
            ->keyBy('participante_id')
            ->map(fn ($r) => [
                'valor_total' => (float) $r->valor_total,
                'valor_12m' => (float) $r->valor_12m,
                'valor_5anos' => (float) $r->valor_5anos,
                'qtd' => (int) $r->qtd,
                'qtd_12m' => (int) $r->qtd_12m,
            ])
            ->all();
    }

    /** Extrai o texto de status da certidão do dados_consultados (bloco aninhado ou string). */
    private function statusCertidaoDados(?array $dados, array $chaves): ?string
    {
        if (! is_array($dados)) {
            return null;
        }

        foreach ($chaves as $chave) {
            $bloco = $dados[$chave] ?? null;
            if (is_array($bloco) && ! empty($bloco['status'])) {
                return (string) $bloco['status'];
            }
            if (is_string($bloco) && $bloco !== '') {
                return $bloco;
            }
        }

        return null;
    }

    /**
     * cliente_id se TODAS as notas EFD do usuário forem de um único cliente; senão null.
     * Usado pra atribuir os alertas de notas (agregados por usuário) ao cliente quando
     * inequívoco. Contador com vários clientes com notas → null (sem mis-atribuição).
     */
    private function clienteUnicoDasNotas(int $userId): ?int
    {
        $clientes = DB::table('efd_notas')
            ->where('user_id', $userId)
            ->whereNotNull('cliente_id')
            ->distinct()
            ->limit(2)
            ->pluck('cliente_id');

        return $clientes->count() === 1 ? (int) $clientes->first() : null;
    }

    /** Nome do ator (usuário) para o snapshot da auditoria. */
    private function nomeDoAtor(int $userId): ?string
    {
        return User::whereKey($userId)->value('name');
    }

    /** Maior severidade entre duas (baixa < media < alta). */
    private function maiorSeveridade(?string $atual, string $nova): string
    {
        $rank = ['baixa' => 1, 'media' => 2, 'alta' => 3];

        if ($atual === null) {
            return $nova;
        }

        return ($rank[$nova] ?? 0) > ($rank[$atual] ?? 0) ? $nova : $atual;
    }

    /**
     * Monta o alerta agregado de certidão positiva (1 por CNPJ).
     *
     * @param  array<string, mixed>  $alvo
     * @return array<string, mixed>
     */
    private function buildCertidaoPositivaAlertData(array $alvo): array
    {
        $labels = array_map(fn ($c) => $c['label'], $alvo['certidoes']);
        $qtdCertidoes = count($alvo['certidoes']);
        $tipoTxt = $alvo['tipo_alvo'] === 'cliente' ? 'Cliente' : 'Fornecedor';
        $listaCert = implode(', ', $labels);

        $descricao = "{$alvo['razao_social']} ({$alvo['documento']}) possui "
            .($qtdCertidoes === 1 ? 'certidão positiva' : "{$qtdCertidoes} certidões positivas")
            .": {$listaCert}. Certidão positiva indica débito(s) exigível(is) na fonte oficial.";

        // Compras (fornecedor): 12m = risco vivo; 5 anos = exposição sujeita a glosa (decadência);
        // total = contexto/reconciliação com o Cruzamentos.
        if (($alvo['valor_total'] ?? null) !== null && $alvo['valor_total'] > 0) {
            $recenteFmt = number_format((float) ($alvo['valor_12m'] ?? 0), 2, ',', '.');
            $glosavelFmt = number_format((float) ($alvo['valor_5anos'] ?? 0), 2, ',', '.');
            $totalFmt = number_format((float) $alvo['valor_total'], 2, ',', '.');
            $qtdNotas = $alvo['qtd_notas'];

            if (($alvo['valor_12m'] ?? 0) > 0) {
                $descricao .= " Você comprou R$ {$recenteFmt} desse fornecedor nos últimos 12 meses"
                    ." — R$ {$glosavelFmt} na janela de 5 anos (exposição sujeita a glosa de crédito),"
                    ." R$ {$totalFmt} no total ({$qtdNotas} nota(s)).";
            } elseif (($alvo['valor_5anos'] ?? 0) > 0) {
                $descricao .= " Sem compras nos últimos 12 meses, mas R$ {$glosavelFmt} na janela de 5 anos"
                    ." (exposição sujeita a glosa de crédito). Total histórico: R$ {$totalFmt}.";
            } else {
                $descricao .= " Você comprou R$ {$totalFmt} desse fornecedor no total ({$qtdNotas} nota(s)),"
                    .' mas nada nos últimos 5 anos — fora da janela de decadência, sem exposição a glosa.';
            }
        }

        return [
            'tipo' => 'certidao_positiva',
            'categoria' => 'compliance',
            'severidade' => $alvo['severidade'],
            'participante_id' => $alvo['participante_id'],
            'cliente_id' => $alvo['cliente_id'],
            'titulo' => "{$tipoTxt} com certidão positiva — {$alvo['razao_social']}",
            'descricao' => $descricao,
            // "afetados" = nº de certidões positivas (não de notas); a exposição em notas vai no detalhe.
            'total_afetados' => $qtdCertidoes,
            // Materialidade = exposição sujeita a glosa (janela de 5 anos / decadência).
            'valor_risco' => (float) ($alvo['valor_5anos'] ?? 0),
            'detalhes' => [
                'tipo_alvo' => $alvo['tipo_alvo'],
                'razao_social' => $alvo['razao_social'],
                'documento' => $alvo['documento'],
                'certidoes' => $alvo['certidoes'],
                'valor_total' => $alvo['valor_total'],
                'valor_12m' => $alvo['valor_12m'],
                'valor_5anos' => $alvo['valor_5anos'],
                'qtd_notas' => $alvo['qtd_notas'],
                'qtd_12m' => $alvo['qtd_12m'],
            ],
        ];
    }

    /**
     * Meses sem importação EFD nos últimos 12 meses.
     * Retorna array de labels (ex: ["jan/26", "fev/26"]) ou null se não houver gaps.
     */
    private function detectarGapImportacoes(int $userId): ?array
    {
        $inicio = Carbon::now()->subMonths(11)->startOfMonth();
        $fim = Carbon::now()->startOfMonth();
        $mesesFaltantes = [];

        // Cobertura por COMPETÊNCIA (período da EFD), não por created_at — a data
        // do upload não é a competência (ver BiService::getGapImportacoes). Janela:
        // últimos 12 meses a partir de hoje (nudge de obrigação acessória recorrente).
        $competenciasEntregues = [];
        $importacoes = DB::table('efd_importacoes')
            ->where('user_id', $userId)
            ->where('status', 'concluido')
            ->whereNotNull('periodo_inicio')
            ->get(['periodo_inicio', 'periodo_fim']);

        foreach ($importacoes as $imp) {
            $ini = Carbon::parse($imp->periodo_inicio)->startOfMonth();
            $end = $imp->periodo_fim ? Carbon::parse($imp->periodo_fim)->startOfMonth() : $ini;
            foreach (CarbonPeriod::create($ini, '1 month', $end) as $mes) {
                $competenciasEntregues[$mes->format('Y-m')] = true;
            }
        }

        foreach (CarbonPeriod::create($inicio, '1 month', $fim) as $mes) {
            if (! isset($competenciasEntregues[$mes->format('Y-m')])) {
                $mesesFaltantes[] = $mes->locale('pt_BR')->isoFormat('MMM/YY');
            }
        }

        return count($mesesFaltantes) > 0 ? $mesesFaltantes : null;
    }

    /**
     * Registra (ou atualiza) um alerta in-app do monitoramento contínuo.
     * Dedup por (user_id, hash). `monitoramento_consulta_id` e `processo_id` vão no `detalhes`
     * (a tabela `alertas` não tem coluna própria pra nenhum dos dois).
     *
     * `processo_id` é o que permite o e-mail aterrissar na TELA DO PROCESSO em vez do acervo: o
     * alerta do monitoramento é sempre por processo, e mandar o advogado procurar numa listagem de
     * 81 linhas o processo que o próprio e-mail nomeou custa a busca que o aviso existia para
     * poupar.
     *
     * @param  array<string, mixed>  $payload
     */
    public function registrarAlertaMonitoramento(array $payload): Alerta
    {
        $userId = $payload['user_id'];
        $consultaId = $payload['monitoramento_consulta_id'] ?? null;

        // `dedup_extra` distingue alertas do MESMO tipo e do MESMO alvo que são, ainda assim,
        // ocorrências independentes. Sem ele, dois processos do mesmo participante colidiam num
        // hash só: o segundo sobrescrevia o primeiro, `notificarSeRelevante` via `notificado_em`
        // já preenchido e engolia o e-mail — perda SILENCIOSA de prazo, que é o modo de falha que
        // o monitoramento existe para evitar. Opcional: quem não passa mantém o hash de antes.
        $hash = hash('sha256', implode(':', [
            $userId,
            $payload['tipo'],
            $payload['participante_id'] ?? '',
            $payload['cliente_id'] ?? '',
            $consultaId ?? '',
            $payload['dedup_extra'] ?? '',
        ]));

        $data = [
            'tipo' => $payload['tipo'],
            'categoria' => 'monitoramento',
            'severidade' => $payload['severidade'],
            'titulo' => $payload['titulo'],
            'descricao' => $payload['descricao'],
            'participante_id' => $payload['participante_id'] ?? null,
            'cliente_id' => $payload['cliente_id'] ?? null,
            'detalhes' => array_filter(array_merge(
                (array) ($payload['detalhes_extra'] ?? []),
                [
                    'monitoramento_consulta_id' => $consultaId,
                    'processo_id' => $payload['processo_id'] ?? null,
                ],
            ), fn ($v) => $v !== null) ?: null,
        ];

        return $this->upsertAlerta($userId, $hash, $data);
    }
}
