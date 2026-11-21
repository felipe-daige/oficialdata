<?php

namespace App\Services\Monitoramento;

use App\Jobs\VarrerVigilanciasParteJob;
use App\Models\Cliente;
use App\Models\Participante;
use App\Models\Processo;
use App\Models\ProvedorCusto;
use App\Models\User;
use App\Models\VigilanciaParte;
use App\Services\AlertaCentralService;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteCertidaoPorParte;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use App\Services\Provedores\RegistroCustoProvedor;
use App\Support\Documento;
use Illuminate\Support\Collection;

/**
 * Motor da vigilância da parte: procura processo NOVO contra um cliente/participante.
 *
 * O trabalho pesado já existia — busca por documento, persistência que distingue processo novo de
 * conhecido (`$novo`), freio de consumo. O que faltava era a assinatura recorrente por PARTE e o
 * evento "apareceu processo que você não conhecia".
 *
 * ⚠️ **Amostragem, não enumeração.** A relação não é ordenada por movimentação e a paginação é
 * instável; por isso a varredura faz rodízio de páginas e o produto declara o alcance. Prometer
 * completude aqui seria vender a ausência de aviso como se fosse ausência de processo.
 *
 * Spec: docs/verticais/advocacia/feats/vigilancia-da-parte.md
 */
class VigilanciaPartes
{
    /**
     * Teto de combinações (parte × tribunal × grau) por lote.
     *
     * Não é limite técnico: é freio de dinheiro. Cada combinação é uma assinatura mensal cheia, e
     * uma tela de lote sem teto transforma dois cliques em milhares de reais recorrentes. Quem
     * precisa de mais faz em duas levas — e vê o total das duas vezes.
     */
    public const LOTE_MAX = 200;

    private ?bool $estruturaCobranca = null;

    public function __construct(
        private TribunalRouter $router,
        private ConsultaProvider $provider,
        private PersistenciaProcessos $persistencia,
        private AlertaCentralService $alertas,
        private \App\Services\Consultas\ThrottleProvider $throttle,
        // Mesmo motivo de `VarreduraProcessos`: o provider injetado é fixo no InfoSimples, e a
        // vigilância varre as MESMAS fontes. Ver `providerDe()`.
        private \App\Services\Consultas\ProviderResolver $providers = new \App\Services\Consultas\ProviderResolver,
        // O que a trilha admin lê — vigilância não nasce como lote. Ver `RegistroExecucaoMonitoramento`.
        private RegistroExecucaoMonitoramento $execucoes = new RegistroExecucaoMonitoramento,
    ) {}

    /** A feature está vendável? Nasce desligada até o preço ser validado. */
    public function habilitada(): bool
    {
        return (bool) config('monitoramento_processos.vigilancia_parte.habilitada', false);
    }

    public function novaCobrancaPorVerificacao(): bool
    {
        return (bool) config('monitoramento_processos.vigilancia_parte.cobranca_por_verificacao', true)
            && ($this->estruturaCobranca ??= \Illuminate\Support\Facades\Schema::hasColumn('vigilancias_parte', 'cobranca_por_verificacao'));
    }

    /** Preço avulso do tribunal/grau; complementos internos não duplicam a verificação. */
    public function precoPorVerificacao(?User $user, string $tribunal, int $grau, ?string $documento = null): float
    {
        $fonte = $this->fonteDe($tribunal, $grau, $documento);
        if ($fonte === null) {
            throw new \RuntimeException('Este destino não permite consulta por documento.');
        }
        $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
        $alvo = $documento !== null ? ['documento' => $documento, 'tipo_pessoa' => strlen($documento) === 11 ? 'PF' : 'PJ'] : [];

        // Preço único (10/11/2026): a verificação é uma busca de um tribunal, então leva o piso
        // da busca, como no catálogo e em `/app/processos`. Desligado, o resultado é o de `precoDe`.
        if ($user !== null && \App\Support\Consultas\BuscaProcessual::abrange($fonte->chave())) {
            return (float) $catalogo->precificar([$fonte->chave()], (int) $user->id, $alvo)['total'];
        }

        return $catalogo->precoDe($fonte->chave(), $alvo, $user?->id);
    }

    /**
     * A tabela de preços por cadência: `dias => R$/mês`, do mais frequente ao menos.
     *
     * Com usuário, aplica o degrau do PLANO por cima (`precos_por_plano`): R$ 7 no
     * Gratuito/Essencial, R$ 6 no Pro, R$ 5 do Equipe (R$ 799) para cima, só na linha diária.
     * Degrau escrito à mão, e não `desconto_pct`, porque o percentual devolveria centavo quebrado
     * numa tela cujo valor inteiro é ser explicável.
     *
     * @return array<int,float>
     */
    public function precos(?User $user = null, ?string $tribunal = null, ?int $grau = null): array
    {
        if ($tribunal !== null && $this->novaCobrancaPorVerificacao() && ! $this->fonteDe($tribunal, $grau ?? 1) instanceof FonteCertidaoPorParte) {
            $unitario = $this->precoPorVerificacao($user, $tribunal, $grau ?? 1);
            $precos = [];
            foreach (array_keys($this->precosLegados()) as $dias) {
                $precos[$dias] = round($unitario * $this->verificacoesNoMes($dias), 2);
            }

            return $precos;
        }

        return $this->precosLegados($user, $tribunal, $grau);
    }

    /** Mensalidades dos contratos anteriores, sem alteração da unidade já aceita. */
    public function precosLegados(?User $user = null, ?string $tribunal = null, ?int $grau = null): array
    {
        if (\App\Support\Consultas\ConsumoPlano::gratuito($user)) {
            return array_fill_keys(array_keys($this->precosLegados()), 0.0);
        }

        // 🔴 O DESTINO decide a tabela (2026-09-02). A de cima foi calculada sobre R$ 0,20 por
        // varredura, que é o custo da InfoSimples; no tribunal que lemos com robô próprio o custo é
        // R$ 0,00 e existe tabela própria. Sem `$tribunal` (tela de preço, landing, fallback) fica
        // a paga — nunca o contrário: default barato precificaria de graça um destino caro.
        $roboProprio = $tribunal !== null && $this->fonteComEscadaPropria($tribunal, $grau ?? 1);
        $raiz = 'monitoramento_processos.vigilancia_parte.'.($roboProprio ? 'precos_robo_proprio' : 'precos');
        $raizPlano = 'monitoramento_processos.vigilancia_parte.'
            .($roboProprio ? 'precos_por_plano_robo_proprio' : 'precos_por_plano');

        // A tabela BASE nunca aceita zero: config vazia ou zerada é defeito, e defeito não pode
        // virar produto de graça. O que vale zero é o DEGRAU do plano, aplicado depois — ali o zero
        // é decisão comercial escrita à mão (o Corporativo não paga vigilância).
        $limpos = [];

        foreach ((array) config($raiz, []) as $dias => $valor) {
            if ((int) $dias > 0 && (float) $valor > 0) {
                $limpos[(int) $dias] = (float) $valor;
            }
        }

        if ($limpos === []) {
            // Sem tabela não há produto. No robô próprio a queda é para a tabela PAGA (a cara),
            // nunca para o par canônico direto — errar aqui a favor do cliente é dar o produto.
            return $roboProprio ? $this->precosLegados($user, null, null) : [1 => 7.00];
        }

        if ($user instanceof User && \App\Support\Planos\EscadaPlanos::ativa($user)) {
            // Inclusão semanal é reservada por combinação em assinarUma(). Fora da cota,
            // a tabela permanece cobrada, com piso para todos os portais deste destino.
            $custo = $tribunal !== null ? $this->custoCombinacao($tribunal, $grau ?? 1) : null;
            foreach ($limpos as $dias => $valor) {
                if ($custo !== null) {
                    $limpos[$dias] = max($valor, \App\Support\Planos\EscadaPlanos::comImpostos($custo * $this->verificacoesNoMes($dias)));
                }
            }
            ksort($limpos);

            return $limpos;
        }

        if ($user instanceof User) {
            // ═══ Plano AO CUSTO (2026-09-02) ═══
            //
            // No topo da escada a mensalidade não sai de tabela nenhuma: é o custo da consulta
            // naquele tribunal × quantas verificações o mês entrega. Robô próprio custa R$ 0,00 e
            // continua grátis; TJRJ custa R$ 0,24 e a diária sai por R$ 5,04/mês. É o que faz o
            // preço da vigilância CONVERGIR com o da varredura de processo — as duas telas passam a
            // ler o mesmo `porVarreduraDaFonte()`, e não duas tabelas que envelhecem separadas.
            //
            // Sem `$tribunal` não há custo a repassar (não se sabe a fonte), e aí vale a regra
            // geral desta função: fica a tabela PAGA. Um "grátis" de fallback venderia de graça o
            // tribunal caro.
            if ($tribunal !== null && app(PrecoMonitoramento::class)->planoAoCusto($user)) {
                $custo = app(PrecoMonitoramento::class)->porVarreduraDaFonte(
                    $user,
                    $this->fonteDe($tribunal, $grau ?? 1)?->chave(),
                );

                $aoCusto = [];

                foreach (array_keys($limpos) as $dias) {
                    $aoCusto[$dias] = round($custo * $this->verificacoesNoMes($dias), 2);
                }

                ksort($aoCusto);

                return $aoCusto;
            }

            $plano = app(\App\Services\Entitlements\EntitlementService::class)->planFor($user)->codigo;
            $degrau = (array) config($raizPlano.'.'.$plano, []);

            foreach ($degrau as $dias => $valor) {
                // Só sobrepõe cadência que EXISTE na tabela: degrau para uma linha que saiu de
                // venda criaria uma cadência fantasma, comprável por quem tem o plano certo.
                // 🔴 Zero é degrau VÁLIDO: no `enterprise` (plano Corporativo, R$ 3.000) a
                // vigilância é grátis em qualquer tribunal — decisão de 2026-09-02. Por isso o
                // degrau entra DEPOIS da limpeza da base e não é filtrado por ela.
                if (isset($limpos[(int) $dias]) && (float) $valor >= 0) {
                    $limpos[(int) $dias] = (float) $valor;
                }
            }
        }

        ksort($limpos);

        return $limpos;
    }

    /**
     * O destino é lido por fonte de ROBÔ PRÓPRIO (e-SAJ, PJe)?
     *
     * O teste é ter escada própria em `advocacia.precos_por_plano` — o mesmo critério que
     * `PrecoMonitoramento::porVarreduraDaFonte` usa para a varredura de processo. É deliberado que
     * seja um só: as duas cobranças precisam concordar sobre quem custa R$ 0,00, senão a mesma
     * fonte vira grátis num produto e cara no outro.
     */
    public function fonteComEscadaPropria(string $tribunal, int $grau = 1): bool
    {
        // ⚠️ `fonteDe()`, e NÃO `TribunalRouter::fonteDoDestino()`: a varredura da vigilância só
        // percorre `fontesPorDocumento()`, e as duas listas divergem (o roteador do monitoramento
        // considera também a fonte que só atende por número). Precificar por uma e consultar pela
        // outra venderia como grátis um destino que sai pela InfoSimples a R$ 0,20 a chamada.
        $chave = $this->fonteDe($tribunal, $grau)?->chave();

        return $this->fonteDe($tribunal, $grau) instanceof FonteCertidaoPorParte
            || $chave !== null && (array) config("advocacia.precos_por_plano.{$chave}", []) !== [];
    }

    /**
     * As cadências vendáveis, prontas para a tela: dias, preço e rótulo em português.
     *
     * @return list<array{dias:int,preco:float,rotulo:string,varreduras:int}>
     */
    public function cadencias(?User $user = null, ?string $tribunal = null, ?int $grau = null): array
    {
        $itens = [];

        foreach ($this->precos($user, $tribunal, $grau) as $dias => $preco) {
            $itens[] = [
                'dias' => $dias,
                'preco' => $preco,
                'rotulo' => $this->rotuloCadencia($dias),
                // Quantas verificações o mês entrega nessa cadência. É o que torna o preço
                // explicável — sem isso, "R$ 2" e "R$ 7" são só dois números.
                //
                // A diária conta DIAS ÚTEIS (~21), não 30: a varredura pula fim de semana e
                // feriado, e prometer 30 aqui venderia nove verificações que não acontecem. Nas
                // cadências longas o calendário só empurra a data, não muda a contagem.
                'varreduras' => $this->verificacoesNoMes($dias),
            ];
        }

        return $itens;
    }

    /**
     * Quantas verificações o mês entrega nesta cadência.
     *
     * A diária conta DIAS ÚTEIS (~21), não 30: a varredura pula fim de semana e feriado, e prometer
     * 30 aqui venderia nove verificações que não acontecem. Nas cadências longas o calendário só
     * empurra a data, não muda a contagem.
     *
     * 🔴 É o mesmo número em dois lugares de propósito: o que a tela PROMETE (`cadencias()`) e o
     * que o plano ao custo COBRA (`precos()`). Se os dois divergirem, a conta "R$ 0,24 × 21" que o
     * cliente lê deixa de bater com o débito.
     */
    public function verificacoesNoMes(int $dias): int
    {
        return $dias === 1
            ? \App\Support\Monitoramento\CalendarioForense::diasUteisNoMes()
            : max(1, (int) floor(30 / $dias));
    }

    /** Cadência oferecida por padrão na contratação — a mais frequente que o config declara. */
    public function cadenciaPadrao(): int
    {
        $config = (int) config('monitoramento_processos.vigilancia_parte.frequencia_dias', 1);
        $precos = $this->precos();

        return isset($precos[$config]) ? $config : (int) array_key_first($precos);
    }

    /**
     * Cadência aceita, ou recusa explicando as opções.
     *
     * Cadência sem preço na tabela não pode ser silenciosamente arredondada para a vizinha: 15 dias
     * cobrando a linha de 7 venderia metade do serviço pelo preço inteiro.
     *
     * @throws \RuntimeException
     */
    public function cadenciaValida(?int $dias): int
    {
        $dias ??= $this->cadenciaPadrao();
        $precos = $this->precos();

        if (! isset($precos[$dias])) {
            throw new \RuntimeException(
                'Frequência inválida. As disponíveis são: '
                .implode(', ', array_map(fn (int $d) => $this->rotuloCadencia($d), array_keys($precos))).'.'
            );
        }

        return $dias;
    }

    /** Projeção mensal no contrato por uso; mensalidade contratada no modo anterior. */
    public function precoMensal(?int $frequenciaDias = null, ?User $user = null, ?string $tribunal = null, ?int $grau = null, ?string $documento = null): float
    {
        if ($tribunal !== null && $this->novaCobrancaPorVerificacao() && ! $this->fonteDe($tribunal, $grau ?? 1) instanceof FonteCertidaoPorParte) {
            return round($this->precoPorVerificacao($user, $tribunal, $grau ?? 1, $documento)
                * $this->verificacoesNoMes($this->cadenciaValida($frequenciaDias)), 2);
        }
        $precos = $this->precos($user, $tribunal, $grau);
        $dias = $frequenciaDias !== null && isset($precos[$frequenciaDias])
            ? $frequenciaDias
            : $this->cadenciaPadrao();

        return (float) $precos[$dias];
    }

    /** Soma o acervo principal e todos os outros portais consultados nesta combinação. */
    public function custoCombinacao(string $tribunal, int $grau, ?string $documento = null): ?float
    {
        $fonte = $this->fonteDe($tribunal, $grau, $documento);
        if ($fonte === null) {
            return null;
        }
        $fontes = $fonte instanceof FonteCertidaoPorParte ? [$fonte]
            : [$fonte, ...$this->router->outrosAcervosPorDocumento($fonte, $tribunal, $grau)];
        $total = 0.0;
        foreach ($fontes as $atual) {
            $chave = $atual->chave();
            $custo = config("advocacia.custo_maximo.{$chave}") ?? \App\Support\Consultas\CustoFonte::de($chave);
            if ($custo === null) {
                return null;
            }
            $total += (float) $custo;
        }

        return round($total, 4);
    }

    /** Como a cadência se chama na tela. Dias crus ("7 dias") não é linguagem de produto. */
    public function rotuloCadencia(int $dias): string
    {
        return match ($dias) {
            // "todo dia útil", não "todo dia": a varredura pula sábado, domingo e feriado
            // (CalendarioForense), e prometer o dia corrido seria vender o que não roda.
            1 => 'todo dia útil',
            7 => 'toda semana',
            30 => '1x por mês',
            default => 'a cada '.$dias.' dias',
        };
    }

    /**
     * Assina a vigilância de uma parte num tribunal.
     *
     * @param  array{tipo:string,id:int}  $alvo  chave canônica de parte já resolvida
     *
     * @throws \RuntimeException quando a feature está desligada, o tribunal não é coberto ou a
     *                           parte não tem documento
     */
    public function assinar(User $user, array $alvo, string $tribunal, int $grau = 1, ?int $frequenciaDias = null): VigilanciaParte
    {
        $resultado = $this->assinarUma($user, $alvo, $tribunal, $grau, $frequenciaDias);

        if ($resultado['criada']) {
            VarrerVigilanciasParteJob::dispatch([$resultado['vigilancia']->id]);
        }

        return $resultado['vigilancia'];
    }

    /**
     * Assina N partes em M destinos (tribunal+grau) de uma vez.
     *
     * A contratação uma-a-uma não era só lenta: com 7 tribunais × 2 graus, vigiar uma carteira de
     * 20 clientes exigia 280 submits, e ninguém confere 280 vezes o que está comprando. O lote
     * inverte isso — a conta aparece inteira ANTES do clique, e o servidor recusa o excesso.
     *
     * Combinação já vigiada é **ignorada, não recontratada**: repetir o lote (o gesto natural de
     * quem adiciona um cliente novo à seleção) não pode duplicar cobrança nem remarcar o preço de
     * quem já comprou.
     *
     * @param  list<array{tipo:string,id:int}>  $alvos
     * @param  list<array{tribunal:string,grau:int}>  $destinos
     * @return array{criadas:int,ja_ativas:int,falhas:list<array{parte:string,tribunal:string,grau:int,motivo:string}>,mensal_novo:float}
     *
     * @throws \RuntimeException quando o lote passa do teto
     */
    public function assinarEmLote(User $user, array $alvos, array $destinos, ?int $frequenciaDias = null, ?string $tabId = null): array
    {
        if (! $this->habilitada()) {
            throw new \RuntimeException('A vigilância de partes ainda não está disponível.');
        }

        // Cadência conferida ANTES do laço: recusar no meio deixaria metade do lote contratado numa
        // frequência e a outra metade rejeitada por um erro que era do formulário, não da parte.
        $frequenciaDias = $this->cadenciaValida($frequenciaDias);

        $alvos = $this->unicos($alvos, fn (array $a) => $a['tipo'].':'.$a['id']);
        $destinos = $this->unicos($destinos, fn (array $d) => $d['tribunal'].'|'.$d['grau']);

        $combinacoes = count($alvos) * count($destinos);

        if ($combinacoes === 0) {
            throw new \RuntimeException('Escolha ao menos uma parte e um tribunal.');
        }

        if ($combinacoes > self::LOTE_MAX) {
            throw new \RuntimeException(
                'São '.$combinacoes.' assinaturas de uma vez — o limite por lote é '.self::LOTE_MAX.'. '
                .'Cada combinação de parte e tribunal é uma assinatura mensal; faça em levas menores.'
            );
        }

        $resultado = ['criadas' => 0, 'ja_ativas' => 0, 'falhas' => [], 'mensal_novo' => 0.0,
            'por_verificacao' => $this->novaCobrancaPorVerificacao()];
        $criadasIds = [];

        foreach ($alvos as $alvo) {
            foreach ($destinos as $destino) {
                try {
                    $r = $this->assinarUma($user, $alvo, $destino['tribunal'], $destino['grau'], $frequenciaDias);
                } catch (\RuntimeException $e) {
                    // Uma combinação recusada não derruba o lote: o usuário selecionou 40 e a 3ª
                    // está fora da cobertura — cancelar as 37 boas seria punir o acerto pelo erro.
                    $resultado['falhas'][] = [
                        'parte' => $alvo['tipo'].':'.$alvo['id'],
                        'tribunal' => $destino['tribunal'],
                        'grau' => $destino['grau'],
                        'motivo' => $e->getMessage(),
                    ];

                    continue;
                }

                if ($r['criada']) {
                    $resultado['criadas']++;
                    // O preço cravado na linha, sem desconto de plano: é exatamente o que a
                    // cobrança vai debitar (ver o cabeçalho do config).
                    $resultado['mensal_novo'] += (float) $r['vigilancia']->preco_mensal;
                    $criadasIds[] = $r['vigilancia']->id;
                } else {
                    $resultado['ja_ativas']++;
                }
            }
        }

        // Um job para a matriz inteira: contratar 200 combinações não pode criar 200 jobs
        // concorrendo com o scheduler e entre si.
        if ($criadasIds !== []) {
            VarrerVigilanciasParteJob::dispatch($criadasIds, $user->id, $tabId)->afterCommit();
        }

        // O `tab_id` só existe quando há varredura para acompanhar. Lote 100% recusado devolve
        // `null` e a tela não abre cartão de espera — espera sem nada rodando é pior que nenhuma.
        $resultado['tab_id'] = $criadasIds !== [] ? $tabId : null;

        return $resultado;
    }

    /**
     * @param  array{tipo:string,id:int}  $alvo
     * @return array{vigilancia:VigilanciaParte,criada:bool}
     *
     * @throws \RuntimeException
     */
    private function assinarUma(User $user, array $alvo, string $tribunal, int $grau = 1, ?int $frequenciaDias = null): array
    {
        if (! $this->habilitada()) {
            throw new \RuntimeException('A vigilância de partes ainda não está disponível.');
        }

        $frequenciaDias = $this->cadenciaValida($frequenciaDias);

        $parte = $this->validarParteDestino($user, $alvo, $tribunal, $grau);

        $chave = [
            'user_id' => $user->id,
            'participante_id' => $alvo['tipo'] === 'participante' ? $alvo['id'] : null,
            'cliente_id' => $alvo['tipo'] === 'cliente' ? $alvo['id'] : null,
            'tribunal' => $tribunal,
            'grau' => $grau,
        ];

        $existente = VigilanciaParte::where($chave)->first();

        // Assinatura viva é devolvida INTACTA. Reassinar o que já está ativo (o que o lote faz o
        // tempo todo) não pode reescrever `preco_mensal` com o config de hoje — o preço é cravado
        // na compra, e remarcar quem já paga pelo gesto de re-selecionar seria remarcação silenciosa.
        // Também não pode zerar a pausa por saldo: quem barra é a cobrança, não a tela.
        if ($existente !== null && $existente->status !== VigilanciaParte::STATUS_CANCELADA) {
            return ['vigilancia' => $existente, 'criada' => false];
        }

        $vigilancia = \Illuminate\Support\Facades\DB::transaction(function () use ($user, $parte, $chave, $frequenciaDias, $tribunal, $grau) {
            $account = $user->accountOwner()->ownedAccount;
            if ($account) {
                \App\Models\Account::whereKey($account->id)->lockForUpdate()->firstOrFail();
            }
            $existente = VigilanciaParte::where($chave)->first();
            if ($existente !== null && $existente->status !== VigilanciaParte::STATUS_CANCELADA) {
                return $existente;
            }
            $franquia = app(FranquiaPartes::class);
            $inclusa = $account && $franquia->destinoElegivel($user, $tribunal, $grau, $frequenciaDias, Documento::normalizar((string) $parte->documento))
                && $franquia->restante($user) > 0;
            $vigilancia = VigilanciaParte::updateOrCreate(
                $chave,
                [
                    'status' => VigilanciaParte::STATUS_ATIVA,
                    'frequencia_dias' => $frequenciaDias,
                    ...($tribunal === '8.11' ? ['tjmt_coleta' => null] : []),
                    'paginas_por_varredura' => $this->paginasPorVarredura(),
                    // Preço da CADÊNCIA escolhida NO PLANO deste usuário, cravado na linha: é o que a
                    // cobrança debita, e mudar a tabela depois não remarca quem já assinou. Trocar de
                    // plano também não remarca — o degrau vale para assinatura nova, como o resto.
                    // Preço do DESTINO: tribunal de robô próprio tem tabela própria (custo R$ 0,00),
                    // e é aqui que ela entra — a assinatura já sabe tribunal e grau.
                    'inclusa_plano' => $inclusa,
                    'preco_mensal' => $inclusa ? 0 : $this->precoMensal($frequenciaDias, $user, $tribunal, $grau, Documento::normalizar((string) $parte->documento)),
                    'cobranca_por_verificacao' => $this->novaCobrancaPorVerificacao() && ! $this->fonteDe($tribunal, $grau) instanceof FonteCertidaoPorParte,
                    // Primeira varredura AGORA: a assinatura só faz sentido depois de ter a linha de
                    // base do que já existe — sem ela, tudo pareceria processo novo.
                    'proxima_varredura_em' => now(),
                    'pausada_motivo' => null,
                    ...(config('monitoramento_processos.vigilancia_parte.tjsp.habilitado', false) && $tribunal === '8.26'
                        && \Illuminate\Support\Facades\Schema::hasColumn('vigilancias_parte', 'inicio_vigilancia_em')
                        ? ['inicio_vigilancia_em' => now(), 'tjsp_ultima_tentativa_em' => null,
                            'tjsp_ultima_valida_em' => null, 'tjsp_ultima_completa_em' => null] : []),
                ],
            );

            return $vigilancia;
        });

        return ['vigilancia' => $vigilancia, 'criada' => true];
    }

    /**
     * @template T
     *
     * @param  list<T>  $itens
     * @param  callable(T):string  $chave
     * @return list<T>
     */
    private function unicos(array $itens, callable $chave): array
    {
        $vistos = [];

        foreach ($itens as $item) {
            $vistos[$chave($item)] = $item;
        }

        return array_values($vistos);
    }

    /**
     * Troca a cadência de uma vigilância viva — e, com ela, a mensalidade.
     *
     * Existe para que baixar o ritmo não custe uma compra nova: cancelar e reassinar cobraria um
     * ciclo inteiro na hora (`cobrarVigilancia` vê `cobrado_ate` nulo) e jogaria fora a linha de
     * base do acervo, fazendo todo processo conhecido parecer novo. Quem quer pagar menos não pode
     * pagar mais para chegar lá.
     *
     * O ciclo JÁ PAGO não é refeito: `cobrado_ate` fica de pé e o preço novo vale da próxima
     * cobrança em diante. Sem estorno e sem cobrança extra — o mês corrente foi entregue no ritmo
     * antigo, e proratear centavos aqui custaria mais em confusão do que vale em dinheiro.
     *
     * @throws \RuntimeException quando a cadência não está na tabela de preços
     */
    public function alterarCadencia(VigilanciaParte $vigilancia, ?int $frequenciaDias): VigilanciaParte
    {
        $dias = $this->cadenciaValida($frequenciaDias);

        $vigilancia->frequencia_dias = $dias;
        $vigilancia->inclusa_plano = $vigilancia->inclusa_plano && app(FranquiaPartes::class)->destinoElegivel($vigilancia->user, $vigilancia->tribunal, $vigilancia->grau, $dias, $vigilancia->documento());
        $vigilancia->preco_mensal = $vigilancia->cobranca_por_verificacao
            ? round($this->precoPorVerificacao($vigilancia->user, $vigilancia->tribunal, $vigilancia->grau, $vigilancia->documento()) * $this->verificacoesNoMes($dias), 2)
            : $this->precosLegados($vigilancia->user, $vigilancia->tribunal, $vigilancia->grau)[$dias];

        if ($vigilancia->inclusa_plano) {
            $vigilancia->preco_mensal = 0;
        }

        // Reagenda a partir da última varredura REAL, não de agora: afrouxar a cadência não pode
        // devolver ao cliente uma verificação que ele já teve, e apertá-la não pode fazer a próxima
        // cair no passado (o scheduler pegaria a linha imediatamente e a mudança de plano viraria
        // uma varredura extra de graça).
        if ($vigilancia->status === VigilanciaParte::STATUS_ATIVA) {
            $base = $vigilancia->ultima_varredura_em?->copy()->addDays($dias);
            $vigilancia->proxima_varredura_em = \App\Support\Monitoramento\CalendarioForense::proximoDiaUtil(
                $base === null || $base->isPast() ? now() : $base
            );
        }

        $vigilancia->save();

        return $vigilancia;
    }

    public function cancelar(VigilanciaParte $vigilancia): void
    {
        $jaCancelada = $vigilancia->status === VigilanciaParte::STATUS_CANCELADA;
        $vigilancia->update([
            'status' => VigilanciaParte::STATUS_CANCELADA,
            'proxima_varredura_em' => null,
            ...($vigilancia->tribunal === '8.11' ? ['tjmt_coleta' => null] : []),
        ]);
        // A linha não guarda a hora do cancelamento; a trilha admin lê o fim daqui.
        if (! $jaCancelada) {
            $this->execucoes->encerramento(RegistroExecucaoMonitoramento::TIPO_PARTE, $vigilancia->id,
                $vigilancia->user_id, $vigilancia->nomeDaParte(), $vigilancia->created_at);
        }
    }

    /**
     * Varre as vigilâncias vencidas.
     *
     * @param  Collection<int, VigilanciaParte>  $vigilancias
     * @return array{chamadas:int,processos:int,novos:int,alertas:int}
     */
    /**
     * @param  (callable(int, VigilanciaParte, array{chamadas:int,processos:int,novos:int,alertas:int}): void)|null  $aoVarrer
     *                                                                                                                          Chamado DEPOIS de cada parte varrida, com quantas já fecharam. É por aqui que o
     *                                                                                                                          `VarrerVigilanciasParteJob` publica progresso — o scheduler horário passa `null` e nada
     *                                                                                                                          muda para ele. Spec: docs/plataforma/design-system/progresso-card.md
     */
    public function executar(Collection $vigilancias, ?callable $aoVarrer = null): array
    {
        $total = ['chamadas' => 0, 'processos' => 0, 'novos' => 0, 'alertas' => 0];
        $feitos = 0;

        // Agrupa por usuário pelo mesmo motivo da varredura de processos: N partes vigiadas do
        // mesmo usuário num dia não podem virar N e-mails.
        foreach ($vigilancias->groupBy('user_id') as $userId => $doUsuario) {
            $varrer = function () use ($doUsuario, $aoVarrer, &$feitos) {
                $parcial = ['chamadas' => 0, 'processos' => 0, 'novos' => 0, 'alertas' => 0];

                foreach ($doUsuario as $vigilancia) {
                    // Tempo e custo da verificação para a trilha admin; sem chamada à origem, nenhum dos dois.
                    $relogio = hrtime(true);
                    [$desta, $custo] = app(RegistroCustoProvedor::class)->medir(fn () => $this->varrerUma($vigilancia));
                    if ($vigilancia->tribunal === '8.11') {
                        ProgressoVigilanciaTjmt::atualizar($vigilancia->id,
                            $vigilancia->fresh()?->tjmt_coleta['id'] ?? '', $desta);
                    }
                    $chamou = (int) ($desta['chamadas'] ?? 0) > 0;
                    $fonte = $chamou
                        ? $this->fonteDe($vigilancia->tribunal, (int) $vigilancia->grau, $vigilancia->documento())
                        : null;
                    $this->execucoes->parte($vigilancia, $desta, $fonte instanceof Fonte ? $fonte->chave() : null,
                        $chamou ? ['duracao_ms' => RegistroExecucaoMonitoramento::decorridoMs($relogio), 'custo' => $custo] : null);
                    foreach ($desta as $k => $v) {
                        if (is_numeric($v)) {
                            $parcial[$k] = ($parcial[$k] ?? 0) + $v;
                        }
                    }

                    $feitos++;
                    if ($aoVarrer !== null) {
                        $aoVarrer($feitos, $vigilancia, $desta);
                    }
                }

                return $parcial;
            };

            // Mesmo motivo da varredura de processos: no worker não há conta no contexto.
            $r = app(RegistroCustoProvedor::class)->comTitular(
                ProvedorCusto::ORIGEM_VIGILANCIA,
                RegistroCustoProvedor::contaDoUsuario((int) $userId),
                fn () => $this->alertas->agruparEnvios((int) $userId, $varrer),
            );

            foreach ($r as $k => $v) {
                $total[$k] = ($total[$k] ?? 0) + $v;
            }
        }

        return $total;
    }

    /**
     * @return array{chamadas:int,processos:int,novos:int,alertas:int}
     */
    private function varrerUma(VigilanciaParte $vigilancia): array
    {
        if ($vigilancia->tribunal === '8.11') {
            return app(VigilanciaTjmt::class)->executar($vigilancia);
        }
        if ($vigilancia->tribunal === '8.26' && config('monitoramento_processos.vigilancia_parte.tjsp.habilitado', false)) {
            return app(VigilanciaTjsp::class)->executar($vigilancia);
        }

        $resultado = ['chamadas' => 0, 'processos' => 0, 'novos' => 0, 'alertas' => 0];

        $fonte = $this->fonteDe($vigilancia->tribunal, $vigilancia->grau, $vigilancia->documento());

        if ($fonte === null) {
            // Tribunal saiu do ar depois da assinatura: adia sem cobrar e sem alarmar — a fonte
            // volta por env, sem deploy. Mesmo padrão do monitoramento de processo.
            $vigilancia->update([
                'pausada_motivo' => 'cobertura',
                'proxima_varredura_em' => now()->addDay(),
                // Um dia sem conseguir consultar não consome um dia da mensalidade já paga.
                // Ciclo ainda não aberto continua null e será cobrado somente quando a fonte voltar.
                'cobrado_ate' => $vigilancia->cobrado_ate?->isFuture()
                    ? $vigilancia->cobrado_ate->copy()->addDay()
                    : $vigilancia->cobrado_ate,
            ]);

            return $resultado;
        }

        $documento = $vigilancia->documento();

        if ($documento === null) {
            return $resultado;
        }

        // 🔴 GUARD DE DÍGITO VERIFICADOR — a fronteira entre "não temos o dado" e "vamos PAGAR
        // para descobrir que não temos". Origem paga cobra o erro de parâmetro: a InfoSimples
        // devolve `607` **billable** (R$ 0,20 aqui) quando o DV não fecha, e nenhuma retentativa
        // conserta um dígito verificador.
        //
        // Medido: o `98765432000110` do `VideoDemoSeeder` tinha vigilância ATIVA em produção e
        // varria `tribunal/tjsp/segundo-grau` — que valida DV — uma vez por dia, de 23/08 a
        // 04/09 de 2026. Treze chamadas, R$ 2,60, zero resultado possível.
        //
        // PAUSA em vez de adiar: `pausada_motivo` fora de (null, 'cobertura') tira a vigilância
        // da seleção do `VarrerVigilanciasParteCommand`, então ela para de vez até alguém
        // corrigir o cadastro da parte — a única coisa capaz de destravá-la.
        if (! Documento::valido($documento)) {
            $vigilancia->update(['pausada_motivo' => 'documento']);

            return $resultado;
        }

        if ($fonte instanceof FonteCertidaoPorParte) {
            return app(VigilanciaCertidao::class)->executar($vigilancia, $fonte, $this->providerDe($fonte));
        }

        if ($vigilancia->inclusa_plano && ! app(FranquiaPartes::class)->reservarVerificacao($vigilancia)) {
            $vigilancia->update(['proxima_varredura_em' => now()->addDays(7)]);

            return $resultado;
        }

        // Fronteira ANTES da chamada: é o que distingue "processo novo para a vigilância" de
        // "processo que já estava no acervo por outro caminho".
        //
        // Guarda o maior ID, não a lista de números: um escritório com 20 mil processos carregaria
        // 20 mil strings por varredura e mandaria um `whereNotIn` com 20 mil binds — o PDO/pgsql
        // trava em 65.535, então acervo grande com algumas vigilâncias quebraria de vez. O `id` é
        // sequencial, então "criado depois desta marca" é exatamente o mesmo conjunto, em O(1).
        $fronteira = (int) Processo::where('user_id', $vigilancia->user_id)->max('id');

        $pagina = $vigilancia->paginaDaVez();
        $nome = $vigilancia->nomeDaParte();
        $nome = $nome !== $documento && $nome !== '—' ? $nome : null;
        // Fontes que buscam por data de autuação (PJe TJBA) só olham o recente; as demais ignoram.
        $desde = $vigilancia->ultima_varredura_em?->copy()->subDays(7)->toDateString();
        $raw = $this->consultar($fonte, $documento, $pagina, $nome, $desde);
        $resultado['chamadas']++;

        if ($raw === null && $vigilancia->tribunal !== '8.05') {
            $vigilancia->update([
                'ultima_varredura_em' => now(),
                'proxima_varredura_em' => \App\Support\Monitoramento\CalendarioForense::proximoDiaUtil(
                    now()->addDays($vigilancia->frequencia_dias)
                ),
            ]);

            return $resultado;
        }

        $respostas = $raw !== null ? 1 : 0;
        if ($raw !== null) {
            $r = $this->persistencia->gravar($fonte, $raw, $vigilancia->user_id, $vigilancia->participante_id, $vigilancia->cliente_id);
            $resultado['processos'] += $r['processos'];
            $resultado['novos'] += $r['novos'];
        }

        // Os outros acervos do MESMO destino (TJAC/TJMS: e-SAJ e eproc, 2026-10-01). São sistemas
        // diferentes, e ler só o principal escondia metade do processo novo. Página 1 de cada: a
        // paginação da vigilância é a do acervo principal, e o eproc entrega a relação numa só.
        foreach ($this->router->outrosAcervosPorDocumento($fonte, $vigilancia->tribunal, (int) $vigilancia->grau) as $outra) {
            if ($outra instanceof Fonte && ! in_array(strlen($documento) === 11 ? 'PF' : 'PJ', $outra->aceitaPessoa(), true)) {
                continue;
            }
            $extra = $this->consultar($outra, $documento, 1, $nome, $desde);
            $resultado['chamadas']++;

            if ($extra === null) {
                continue;
            }

            $respostas++;

            $r = $this->persistencia->gravar($outra, $extra, $vigilancia->user_id, $vigilancia->participante_id, $vigilancia->cliente_id);
            $resultado['processos'] += $r['processos'];
            $resultado['novos'] += $r['novos'];
        }

        if ($respostas === 0) {
            $vigilancia->update(['ultima_varredura_em' => now(),
                'proxima_varredura_em' => \App\Support\Monitoramento\CalendarioForense::proximoDiaUtil(now()->addDays($vigilancia->frequencia_dias))]);

            return $resultado;
        }

        // Alerta só do que a VIGILÂNCIA descobriu — processo que já estava no acervo não é
        // novidade, mesmo que a persistência o tenha tocado agora.
        $novos = Processo::where('user_id', $vigilancia->user_id)
            ->where('id', '>', $fronteira)
            ->get();

        // Achado só pelo NOME (lista de distribuição do TJSP) não alerta aqui: espera a conferência do
        // documento na ficha (`ConferirProcessoDistribuicaoJob`), senão avisaria de processo de homônimo.
        $novos = $novos->reject(fn (Processo $p) => (((array) $p->extras)['correspondencia'] ?? null) === 'nome')->values();

        if ($novos->isNotEmpty()) {
            $resultado['alertas'] += $this->alertarNovos($vigilancia, $novos);
        }

        $vigilancia->update([
            'ultima_varredura_em' => now(),
            // Dia útil: consultar no sábado devolve a relação de sexta e queima R$ 0,20.
            'proxima_varredura_em' => \App\Support\Monitoramento\CalendarioForense::proximoDiaUtil(
                now()->addDays($vigilancia->frequencia_dias)
            ),
            'paginas_conhecidas' => $raw !== null ? $this->paginasConhecidas($fonte, $raw, $vigilancia) : $vigilancia->paginas_conhecidas,
            'proxima_pagina' => $raw !== null ? $vigilancia->avancarPagina() : $vigilancia->proxima_pagina,
            // Varreu: a pausa por indisponibilidade da origem acabou. Sem isto o selo "tribunal
            // indisponível" ficava na tela para sempre depois de um único tropeço da fonte — e,
            // com a cobrança agora suspensa nesse estado, a vigilância rodaria de graça.
            'pausada_motivo' => $vigilancia->pausada_motivo === 'cobertura' ? null : $vigilancia->pausada_motivo,
            // Conta só a varredura que REALMENTE consultou a fonte — a que saiu cedo por
            // indisponibilidade não é trabalho entregue, e o relatório periódico existe justamente
            // para provar trabalho com número real.
            'varreduras_total' => (int) $vigilancia->varreduras_total + 1,
        ]);

        return $resultado;
    }

    /**
     * @param  Collection<int, Processo>  $novos
     */
    private function alertarNovos(VigilanciaParte $vigilancia, Collection $novos): int
    {
        $nome = $vigilancia->nomeDaParte();

        $lista = $novos->take(10)
            ->map(fn (Processo $p) => ($p->numero_formatado ?: $p->numero_cnj)
                .' — '.($p->classe ?: 'classe não informada'))
            ->implode("\n");

        if ($novos->count() > 10) {
            $lista .= "\n(+".($novos->count() - 10).' outros)';
        }

        $this->alertas->registrarAlertaMonitoramento([
            'user_id' => $vigilancia->user_id,
            'tipo' => 'processo_novo_contra_parte',
            // ALTA sempre: é o evento que a feature existe para entregar, e descobrir tarde é
            // revelia. Nunca degradar para digest.
            'severidade' => 'alta',
            'titulo' => $novos->count() === 1
                ? "Processo novo contra {$nome}"
                : "{$novos->count()} processos novos contra {$nome}",
            'descricao' => $lista."\n\nEncontrado na vigilância de ".$nome
                .'. A relação do tribunal é paginada e não é ordenada por movimentação — '
                .'a vigilância é por amostragem e não garante ver todos os processos.',
            'participante_id' => $vigilancia->participante_id,
            'cliente_id' => $vigilancia->cliente_id,
            // Sem o ID da vigilância e da varredura, a descoberta da semana que vem casaria no
            // hash desta e seria engolida em silêncio.
            'dedup_extra' => 'vigilancia:'.$vigilancia->id.':'.$novos->max('id'),
        ]);

        return $novos->count();
    }

    /**
     * Quantas páginas a relação tem, segundo a própria fonte.
     *
     * Lê `total_paginas` do bloco NORMALIZADO — a chave crua muda por fonte (`chaveTotalPaginas()`
     * é protected e difere entre 1º e 2º grau), então normalizar é o único caminho estável.
     *
     * Serve só ao rodízio de amostragem. **Não é fan-out**: buscar as demais páginas continua
     * sendo ação explícita e cobrada (regra dura da camada de consultas).
     */
    private function paginasConhecidas(FonteProcessual $fonte, array $raw, VigilanciaParte $vigilancia): ?int
    {
        if (! $fonte instanceof Fonte) {
            return $vigilancia->paginas_conhecidas;
        }

        try {
            $total = (int) ($fonte->normalizar($raw)['total_paginas'] ?? 0);
        } catch (\Throwable $e) {
            report($e);

            return $vigilancia->paginas_conhecidas;
        }

        return $total > 0 ? $total : $vigilancia->paginas_conhecidas;
    }

    /** @return array<string,mixed>|null */
    /**
     * Lê o índice da lista de distribuição do TJSP para TODA vigilância ativa do tribunal, logo depois
     * de cada coleta (3× ao dia, 2026-10-02) — sem esperar a cadência da vigilância. É leitura no
     * nosso banco: não chama origem, não cobra, não move a próxima varredura. O processo novo nasce
     * com `correspondencia = nome` e o alerta sai pela conferência do documento
     * (`ConferirProcessoDistribuicaoJob`), nunca daqui.
     *
     * @return int processos novos gravados
     */
    public function varrerIndiceDistribuicao(): int
    {
        if (config('monitoramento_processos.vigilancia_parte.tjsp.habilitado', false)) {
            return VigilanciaParte::query()->with(['participante', 'cliente'])
                ->where('tribunal', '8.26')->where('status', VigilanciaParte::STATUS_ATIVA)->get()
                ->sum(fn (VigilanciaParte $v) => app(VigilanciaTjsp::class)->executarSomenteIndice($v));
        }

        $fonte = app(\App\Services\Consultas\Fontes\Advocacia\TjspEprocDistribuicaoFonte::class);

        if (! $fonte->pronta()) {
            return 0;
        }

        $novos = 0;

        VigilanciaParte::query()
            ->with(['participante', 'cliente'])
            ->where('status', VigilanciaParte::STATUS_ATIVA)
            ->where('tribunal', '8.26')
            ->where(fn ($q) => $q->whereNull('pausada_motivo')->orWhere('pausada_motivo', 'cobertura'))
            ->get()
            // Uma leitura por parte: a mesma parte vigiada no 1º e no 2º grau é o mesmo nome.
            ->unique(fn (VigilanciaParte $v) => $v->user_id.'|'.$v->participante_id.'|'.$v->cliente_id)
            ->each(function (VigilanciaParte $v) use ($fonte, &$novos) {
                $documento = $v->documento();
                $nome = $v->nomeDaParte();

                if ($documento === null || $nome === '' || $nome === '—' || $nome === $documento) {
                    return;
                }

                $raw = $this->consultar($fonte, $documento, 1, $nome);

                if ($raw !== null) {
                    $novos += $this->persistencia->gravar($fonte, $raw, $v->user_id, $v->participante_id, $v->cliente_id)['novos'];
                }
            });

        return $novos;
    }

    private function consultar(FonteProcessual $fonte, string $documento, int $pagina, ?string $nome = null, ?string $autuacaoDesde = null): ?array
    {
        $entrada = array_filter([
            'tipo_pessoa' => strlen($documento) === 11 ? 'PF' : 'PJ',
            'documento' => $documento,
            // O nome vai junto: o eproc identifica qual polo é o alvo por ele, e o índice da lista de
            // distribuição do TJSP (`tjsp_eproc_distribuicao`) só sabe buscar POR NOME.
            'nome' => $nome,
            'cpf' => strlen($documento) === 11 ? $documento : null,
            'cnpj' => strlen($documento) === 14 ? $documento : null,
            'pagina' => $pagina > 1 ? $pagina : null,
            'autuacao_desde' => $autuacaoDesde,
        ], fn ($v) => $v !== null && $v !== '');

        try {
            // Mesmo throttle da varredura de processos: o provedor aceita ~1 req/s e o 606/607 de
            // excesso é cobrado.
            $this->throttle->aguardar($fonte instanceof Fonte ? $fonte->provider() : 'infosimples');

            $resp = $this->providerDe($fonte)->consultar($fonte->slugPara($entrada), $fonte->params($entrada));

            // Só `sucesso` alimenta o acervo. Erro ou indisponibilidade não pode virar "a parte não
            // tem processo" — a ausência precisa ser silenciosa, nunca alerta.
            return $resp->status === 'sucesso' ? $resp->raw : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * A fonte que atende este tribunal/grau **endereçando pela parte**.
     *
     * `fontesPorDocumento()` e não `fontesVendaveis()`: a vigilância só sabe consultar por CPF/CNPJ,
     * e a unificada da Justiça do Trabalho só aceita `grau` + `numero_processo` (documento lá volta
     * `607` cobrado). Assinar TRT aqui cobraria R$ 49/mês por uma varredura incapaz de encontrar
     * qualquer coisa — e o usuário não perceberia, porque o produto se manifesta pelo silêncio.
     */
    public function validarParteDestino(User $user, array $alvo, string $tribunal, int $grau): Participante|Cliente
    {
        $parte = $this->parteDoUsuario($user, $alvo);
        if ($parte === null) {
            throw new \RuntimeException('Parte não encontrada no seu cadastro.');
        }
        $documento = Documento::normalizar((string) $parte->documento);
        if ($documento === '') {
            throw new \RuntimeException('Esta parte não tem CPF/CNPJ cadastrado.');
        }
        if ($this->fonteDe($tribunal, $grau, $documento) === null) {
            throw new \RuntimeException($this->router->cobreDestino($tribunal, $grau)
                ? 'Neste tribunal só conseguimos acompanhar processo pelo número — não dá para vigiar a parte.'
                : 'Ainda não atendemos este tribunal.');
        }

        $fonte = $this->fonteDe($tribunal, $grau, $documento);
        if ($fonte instanceof FonteCertidaoPorParte) {
            if (! \Illuminate\Support\Facades\Schema::hasColumn('vigilancias_parte', 'certidao_estado')) {
                throw new \RuntimeException('Estrutura da vigilância por certidão ainda não instalada.');
            }
            $fonte->paramsParaParte($this->alvoCertidao($parte, $user), $tribunal);
        }

        return $parte;
    }

    /**
     * A Vigilância acompanha, de fato, a parte nesta fonte? Verdadeiro quando a fonte consulta por
     * documento (`fontesPorDocumento()`), está pronta e algum dos seus tribunais (código CNJ, ex.
     * `8.13`, não sigla) × graus é resolvido pela MESMA `fonteDe()` que a varredura usa — uma
     * só régua, para o gate do catálogo e a vigilância não divergirem. Só classifica; nunca consulta.
     *
     * ⚠️ Assimetria medida (2026-10-28): chama `fonteDe()` com `documento = null`, o que PULA o filtro
     * PF/PJ (`aceitaPessoa`) — a varredura real, com o documento da parte, o aplica. Medido: nenhum
     * tribunal × grau é coberto apenas por fontes que recusam PF, então hoje não existe botão sem
     * saída (o gate manda à Vigilância e ela aceita o alvo). Se um dia surgir tribunal só-PJ, esta
     * pergunta passa a dizer "cobre" para um CPF que a Vigilância recusa: repetir a medição antes.
     */
    public function cobreFonte(string $chaveFonte): bool
    {
        if (in_array($chaveFonte, ['ceat_trt_direta', 'ceat_trt_digital_direta'], true)) {
            return $chaveFonte === 'ceat_trt_direta' && $this->fonteDe('TRT15', 1) !== null;
        }
        // Lista resolvida UMA vez: `fontesPorDocumento()` refiltra o catálogo inteiro chamando
        // `pronta()` em cada fonte, e `fonteDe()` a pedia de novo por tribunal × grau.
        $fontes = $this->router->fontesPorDocumento();
        foreach ($fontes as $fonte) {
            if ($fonte->chave() !== $chaveFonte || ($fonte instanceof Fonte && ! $fonte->pronta())) {
                continue;
            }
            foreach ($fonte->tribunaisAtendidos() as $tribunal) {
                foreach ($fonte->grausAtendidos() as $grau) {
                    if ($this->fonteDe((string) $tribunal, (int) $grau, null, $fontes) !== null) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    public function cobreDestinoPorDocumento(string $tribunal, int $grau): bool
    {
        return $this->fonteDe($tribunal, $grau) !== null;
    }

    public function alvoCertidao(Participante|Cliente $parte, User $user): array
    {
        return \App\Support\SolicitanteConta::injetar([
            'documento' => Documento::normalizar((string) $parte->documento),
            'tipo_pessoa' => strlen(Documento::normalizar((string) $parte->documento)) === 11 ? 'PF' : 'PJ',
            'nome' => $parte->nome ?: $parte->razao_social,
            'razao_social' => $parte->razao_social ?: $parte->nome,
            'uf' => $parte->uf,
            'municipio' => $parte->municipio,
        ], $user->id);
    }

    /** @param  list<FonteProcessual>|null  $fontes  lista já resolvida pelo chamador, para não refiltrar o catálogo */
    private function fonteDe(string $tribunal, int $grau, ?string $documento = null, ?array $fontes = null): FonteProcessual|FonteCertidaoPorParte|null
    {
        if (preg_match('/^TRT([1-9]|1[0-9]|2[0-4])$/D', $tribunal) && $grau === 1) {
            // Allowlist fechada: nenhuma revenda ou certidão com emolumento entra no ciclo.
            $ceat = app(\App\Services\Consultas\Fontes\Advocacia\CeatTrtDiretaFonte::class);

            return $ceat->pronta() ? $ceat : null;
        }
        foreach ($fontes ?? $this->router->fontesPorDocumento() as $fonte) {
            if (in_array($tribunal, $fonte->tribunaisAtendidos(), true)
                && in_array($grau, $fonte->grausAtendidos(), true)
                && ($documento === null || ! $fonte instanceof Fonte || in_array(strlen($documento) === 11 ? 'PF' : 'PJ', $fonte->aceitaPessoa(), true))
                && (! $fonte instanceof Fonte || $fonte->pronta())) {
                return $fonte;
            }
        }

        return null;
    }

    /** @param  array{tipo:string,id:int}  $alvo */
    private function parteDoUsuario(User $user, array $alvo): Participante|Cliente|null
    {
        return $alvo['tipo'] === 'participante'
            ? Participante::where('user_id', $user->id)->find($alvo['id'])
            : Cliente::where('user_id', $user->id)->find($alvo['id']);
    }

    /** Nunca acima do teto duro do código, mesmo que o config peça mais. */
    private function paginasPorVarredura(): int
    {
        $config = (int) config('monitoramento_processos.vigilancia_parte.paginas_por_varredura', 1);

        return max(1, min($config, VigilanciaParte::PAGINAS_MAX));
    }

    /**
     * O provider que ESTA fonte declara — não o que foi injetado.
     *
     * Ver `VarreduraProcessos::providerDe()` para o bug que originou isto: o `ConsultaProvider`
     * injetado é fixo em `'infosimples'` pelo binding do `AppServiceProvider`, então toda fonte
     * gratuita que o `TribunalRouter` escolhesse saía pelo provedor pago e voltava `code 602`, em
     * silêncio. A vigilância varre as MESMAS fontes da varredura e tinha o mesmo defeito.
     */
    private function providerDe(FonteProcessual|FonteCertidaoPorParte $fonte): ConsultaProvider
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
