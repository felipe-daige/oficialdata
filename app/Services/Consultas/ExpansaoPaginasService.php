<?php

namespace App\Services\Consultas;

use App\Jobs\ExpandirPaginasJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\Contracts\FontePaginada;
use App\Services\Consultas\Contracts\FonteTetoDeRelacao;
use App\Services\SaldoService;
use Illuminate\Support\Facades\DB;

/**
 * Expansão de páginas sob demanda: busca as páginas 2..N de uma fonte paginada DEPOIS que o
 * usuário viu o preço exato e aceitou. Respeita também o teto próprio declarado pela origem.
 *
 * A ordem é imposta pela origem, não por escolha de produto: `total_paginas` só existe depois da
 * primeira chamada, então nem o formulário de consulta nem um "trazer tudo" automático conseguem
 * precificar honestamente. Spec: docs/plataforma/camada-consultas/paginacao-sob-demanda.md.
 */
class ExpansaoPaginasService
{
    public function __construct(
        private FonteRegistry $registry,
        private SaldoService $saldo,
        private \App\Services\Advocacia\CatalogoFontesAvulsas $catalogo,
    ) {}

    /**
     * Quanto custaria buscar mais páginas deste resultado/fonte, e quais páginas seriam buscadas.
     * Devolve null quando não há o que expandir (fonte não pagina, relação completa, sem dado).
     *
     * `$quantidade` é a escolha do usuário (null = tudo o que couber no teto). O valor é sempre
     * reduzido ao que existe e ao teto por execução — o preço final é decidido AQUI, no servidor;
     * o número que veio da tela é pedido, não autoridade.
     *
     * @return array{paginas: list<int>, paginas_restantes: int, paginas_disponiveis: int, max_por_vez: int, total_paginas: int, preco: float, preco_pagina: float, limitado: bool}|null
     */
    public function orcamento(ConsultaResultado $resultado, string $chaveFonte, ?int $quantidade = null): ?array
    {
        $fonte = $this->registry->get($chaveFonte);
        if (! $fonte instanceof FontePaginada) {
            return null;
        }

        $bloco = (array) (((array) $resultado->resultado_dados)[$chaveFonte] ?? []);
        $totalPaginas = (int) ($bloco['total_paginas'] ?? 0);
        if ($totalPaginas < 2) {
            return null;
        }

        // 🔴 Relação que bateu no TETO da origem não tem página seguinte para vender.
        //
        // Acima do teto o `total_registros` é o CORTE do portal, não o acervo — medido em
        // 2026-09-12: Itaú e INSS, sem nenhuma relação entre si, devolveram o mesmo número
        // redondo no 1º grau de quatro tribunais. E `total_paginas` deriva dele, então oferecer
        // as páginas 2..N (79 no TJAL, 119 no TJCE, a R$ 1,00 cada) é cobrar por um conjunto que
        // a origem já truncou. Ver {@see FonteTetoDeRelacao}.
        if ($fonte instanceof FonteTetoDeRelacao
            && ($teto = $fonte->tetoDaRelacao()) !== null
            && (int) ($bloco['total_registros'] ?? 0) >= $teto) {
            return null;
        }

        // Páginas já em mãos: a 1 sempre veio na consulta, mais o que expansões anteriores
        // trouxeram. É isto que torna a operação idempotente e impede recobrar o que já foi pago.
        $coletadas = array_values(array_unique(array_map(
            'intval',
            array_merge([(int) ($bloco['pagina_atual'] ?? 1)], (array) ($bloco['paginas_coletadas'] ?? [])),
        )));

        // Dois limites de alcance: o da ORIGEM (API que só serve as N primeiras, ex. SIGEF) e o da
        // CONTA (`tetoPaginas`) — o que for menor manda.
        $teto = $this->tetoPaginas($resultado);
        $paginaMaxima = min($totalPaginas, $fonte->paginaMaximaConsultavel() ?? $totalPaginas, $teto ?? $totalPaginas);
        $faltantes = array_values(array_diff(range(1, $paginaMaxima), $coletadas));
        if ($faltantes === []) {
            return null;
        }

        $max = max(1, (int) config('advocacia.paginacao.max_paginas', 50));
        $disponiveis = count($faltantes);
        // Teto por execução: protege contra o clique que custa caro por engano, e mantém a
        // cadeia de jobs curta. Quem quer mais repete a ação sabendo o preço.
        $limite = min($disponiveis, $max);
        $quantidade = $quantidade === null ? $limite : max(1, min($quantidade, $limite));

        $paginas = array_slice($faltantes, 0, $quantidade);
        $precoPagina = $this->precoDaPagina($resultado, $chaveFonte);

        return [
            'paginas' => $paginas,
            'paginas_restantes' => count($paginas),
            // Quanto AINDA falta no total (independente do teto e da escolha) — é o que a tela
            // usa para dizer "faltam 34" enquanto o usuário pede 5.
            'paginas_disponiveis' => $disponiveis,
            'max_por_vez' => $limite,
            'total_paginas' => $totalPaginas,
            'total_paginas_consultaveis' => $paginaMaxima,
            'paginas_fora_limite' => max(0, $totalPaginas - $paginaMaxima),
            // O teto da CONTA é quem corta (e não a origem)? Muda o que a tela diz: limite da
            // origem não tem a quem pedir; o da conta, o suporte libera.
            'teto_da_conta' => $teto !== null && $teto < $totalPaginas && $teto <= ($fonte->paginaMaximaConsultavel() ?? PHP_INT_MAX)
                ? $teto : null,
            'preco_pagina' => $precoPagina,
            'preco' => round(count($paginas) * $precoPagina, 2),
            // true = sobra página além do que esta execução vai buscar.
            'limitado' => count($paginas) < $disponiveis,
        ];
    }

    /**
     * Preço de UMA página adicional: o MESMO que a fonte cobra na página 1, no plano deste usuário.
     *
     * 🔴 Era um número fixo (`advocacia.paginacao.preco_pagina_adicional`), e o fixo mentia nas
     * duas pontas: cobrava de quem tem a fonte inclusa no plano, e cobrava igual por uma origem
     * que nos custa R$ 0,20 e por uma que nos custa R$ 0,00 (as e-SAJ próprias). Página adicional
     * é a mesma chamada da primeira — não existe razão para ter tabela própria.
     *
     * O usuário sai do LOTE, não do chamador: `orcamento()` é lido pela tela (`AcervoAgrupado`),
     * pelo endpoint de orçamento e pelo `iniciar()` que debita. Derivar aqui é o que garante que
     * o número exibido e o número cobrado sejam o mesmo — duas contas para o mesmo débito é
     * exatamente o que este serviço existe para não fazer.
     *
     * O alvo vem de `_alvo_contexto` (gravado pelo motor) e cai para a parte associada quando o
     * bloco não o trouxer: fonte de preço dinâmico cota pelo alvo, e sem ele devolveria só a
     * referência.
     */
    private function precoDaPagina(ConsultaResultado $resultado, string $chaveFonte): float
    {
        $userId = $resultado->lote?->user_id;

        if ($userId === null) {
            return (float) config('advocacia.paginacao.preco_pagina_adicional', 1.00);
        }

        $dados = is_array($resultado->resultado_dados) ? $resultado->resultado_dados : [];
        $contexto = (array) ($dados['_alvo_contexto'] ?? []);
        $parte = $resultado->participante ?? $resultado->cliente;

        $alvo = array_filter([
            'documento' => $contexto['documento'] ?? $parte?->documento,
            'tipo_pessoa' => $contexto['tipo_pessoa'] ?? $parte?->tipo_pessoa,
            'user_id' => $userId,
        ], fn ($v) => $v !== null && $v !== '');

        return round($this->catalogo->precoDe($chaveFonte, $alvo, (int) $userId), 2);
    }

    /**
     * Debita o valor exato e enfileira a busca. Devolve o lote de expansão criado.
     *
     * @throws \RuntimeException quando não há o que expandir, já existe expansão em curso, ou o
     *                           saldo é insuficiente — nenhuma chamada externa acontece nesses casos.
     */
    public function iniciar(User $user, ConsultaResultado $resultado, string $chaveFonte, ?int $quantidade = null): ConsultaLote
    {
        return DB::transaction(function () use ($user, $resultado, $chaveFonte, $quantidade) {
            // Serializar pelo resultado de origem, antes de ler páginas e expansão pendentes.
            // A segunda requisição precisa observar o lote criado pela primeira antes de debitar.
            $atual = ConsultaResultado::whereKey($resultado->getKey())->lockForUpdate()->firstOrFail();

            return $this->iniciarComResultadoTravado($user, $atual, $chaveFonte, $quantidade);
        });
    }

    private function iniciarComResultadoTravado(User $user, ConsultaResultado $resultado, string $chaveFonte, ?int $quantidade): ConsultaLote
    {
        $orcamento = $this->orcamento($resultado, $chaveFonte, $quantidade);
        if ($orcamento === null) {
            throw new \RuntimeException('Não há páginas adicionais para buscar nesta consulta.');
        }

        if ($this->emAndamento($resultado, $chaveFonte)) {
            throw new \RuntimeException('Já existe uma busca de páginas em andamento para esta consulta.');
        }

        if (! $this->saldo->hasEnough($user, $orcamento['preco'])) {
            throw new \RuntimeException('Saldo insuficiente para buscar as páginas restantes.');
        }

        return DB::transaction(function () use ($user, $resultado, $chaveFonte, $orcamento) {
            $quantidade = $orcamento['paginas_restantes'];
            $descricao = "Páginas adicionais — {$this->nomeFonte($chaveFonte)} ({$quantidade} "
                .($quantidade === 1 ? 'página' : 'páginas').')';

            if (($debito = $this->saldo->debitar($user, $orcamento['preco'], 'consulta_lote', $descricao)) === false) {
                throw new \RuntimeException('Falha ao debitar o saldo. Tente novamente.');
            }

            $lote = ConsultaLote::create([
                'user_id' => $user->id,
                'plano_id' => null,
                'status' => 'processando',
                'total_participantes' => 1,
                'creditos_cobrados' => $orcamento['preco'],
                'fontes_selecionadas' => [$chaveFonte],
                'resultado_resumo' => [
                    'modo' => 'expansao_paginas',
                    'engine' => 'laravel',
                    'resultado_origem_id' => $resultado->getKey(),
                    'fonte' => $chaveFonte,
                    'paginas' => $orcamento['paginas'],
                    'paginas_concluidas' => 0,
                    'preco_pagina' => $orcamento['preco_pagina'],
                ],
            ]);

            // Débito órfão: o lote é o comprovante e nasce depois do dinheiro sair. Amarrar aqui
            // é o que deixa a trilha do admin dizer QUAL membro pediu, e o que faz o estorno
            // herdar o ator e devolver cota a quem gastou.
            $this->saldo->vincularOrigem($debito, $lote);

            ExpandirPaginasJob::dispatch(
                loteId: (int) $lote->getKey(),
                resultadoId: (int) $resultado->getKey(),
                chaveFonte: $chaveFonte,
                paginas: $orcamento['paginas'],
                userId: (int) $user->id,
                precoPagina: $orcamento['preco_pagina'],
            );

            return $lote;
        });
    }

    /**
     * A oferta pronta para a tela (`_expansao-paginas-oferta`), ou null quando não há o que vender.
     * Fonte ÚNICA do bloco: o grupo por cliente de `/app/processos` e a tela da busca mostram a
     * mesma conta — duas montagens divergiriam justo no número que o usuário confere antes do débito.
     *
     * @return array<string, mixed>|null
     */
    public function oferta(ConsultaResultado $resultado, string $chaveFonte): ?array
    {
        // `orcamento` é o oráculo: null quando a fonte não pagina, quando a relação já está
        // completa ou quando expansões anteriores fecharam as lacunas.
        $orcamento = $this->orcamento($resultado, $chaveFonte);

        if ($orcamento === null) {
            // Nada a vender — mas se foi o TETO DA CONTA que parou a relação, o cliente precisa
            // saber que ela continua e a quem pedir o resto. Sem isto a tela ficaria muda sobre
            // 7.789 páginas que existem.
            return $this->avisoDeTeto($resultado, $chaveFonte);
        }

        // Expansão viva não pode virar segundo débito pelo mesmo trabalho.
        if ($this->emAndamento($resultado, $chaveFonte)) {
            return ['em_andamento' => true, 'fonte' => $chaveFonte, 'fonte_nome' => $this->nomeFonte($chaveFonte)];
        }

        return [
            'em_andamento' => false,
            'fonte' => $chaveFonte,
            'fonte_nome' => $this->nomeFonte($chaveFonte),
            // Sugestão inicial do seletor = tudo o que cabe numa execução; o usuário reduz.
            'paginas' => count($orcamento['paginas']),
            'disponiveis' => $orcamento['paginas_disponiveis'],
            'max_por_vez' => $orcamento['max_por_vez'],
            'total_paginas' => $orcamento['total_paginas'],
            'total_paginas_origem' => $orcamento['total_paginas'],
            'total_paginas_consultaveis' => $orcamento['total_paginas_consultaveis'],
            'paginas_fora_limite' => $orcamento['paginas_fora_limite'],
            'itens_por_pagina' => ($fonte = $this->registry->get($chaveFonte)) instanceof FontePaginada
                ? $fonte->paginasPorChamada() : null,
            'teto_da_conta' => $orcamento['teto_da_conta'],
            'contato_url' => $orcamento['teto_da_conta'] !== null
                ? $this->contatoRelacaoCompleta($resultado, $chaveFonte, $orcamento['total_paginas'])
                : null,
            'preco_pagina' => $orcamento['preco_pagina'],
            'preco' => $orcamento['preco'],
            'preco_label' => 'R$ '.number_format($orcamento['preco'], 2, ',', '.'),
            'url' => route('app.consulta.paginas.expandir', [
                'resultado' => $resultado->getKey(),
                'fonte' => $chaveFonte,
            ]),
        ];
    }

    /**
     * Quantas páginas UMA consulta pode ter pela tela — `null` = sem teto.
     *
     * Decisão de 2026-09-23: o Estado de Goiás tem 7.989 páginas no TJGO. A ~30 s por página isso
     * é ~65 h de um worker que TODOS os clientes dividem, horas de tráfego contínuo num portal
     * público (o que vira bloqueio de IP) e, nas fontes pagas por página, custo nosso sem fim. Até
     * o teto, a tela vende; acima dele, o suporte decide caso a caso.
     */
    public function tetoPaginas(ConsultaResultado $resultado): ?int
    {
        // Exceção da CONTA, gravada pelo admin no acordo personalizado (`beneficios.teto_paginas`):
        // é o "liberar a relação completa" que o aviso manda pedir ao suporte. 0 = sem teto.
        $acordo = \App\Support\Consultas\AcordoComercial::para($resultado->lote?->user_id);
        $teto = isset($acordo['beneficios']['teto_paginas'])
            ? (int) $acordo['beneficios']['teto_paginas']
            : (int) config('advocacia.paginacao.teto_paginas_por_consulta', 200);

        return $teto > 0 ? $teto : null;
    }

    /**
     * A oferta "sem compra": o teto da conta foi atingido e a origem ainda tem páginas.
     *
     * @return array<string, mixed>|null
     */
    private function avisoDeTeto(ConsultaResultado $resultado, string $chaveFonte): ?array
    {
        $fonte = $this->registry->get($chaveFonte);
        if (! $fonte instanceof FontePaginada) {
            return null;
        }
        $bloco = (array) (((array) $resultado->resultado_dados)[$chaveFonte] ?? []);
        $totalPaginas = (int) ($bloco['total_paginas'] ?? 0);
        if ($totalPaginas < 2) {
            return null;
        }
        $teto = $this->tetoPaginas($resultado);

        if ($teto === null || $totalPaginas <= $teto
            // Limite da ORIGEM menor que o teto: não é o teto que para, e não há a quem pedir.
            || ($fonte->paginaMaximaConsultavel() ?? PHP_INT_MAX) < $teto) {
            return null;
        }

        return [
            'em_andamento' => false,
            'teto_atingido' => true,
            'fonte' => $chaveFonte,
            'fonte_nome' => $this->nomeFonte($chaveFonte),
            'total_paginas' => $totalPaginas,
            'total_paginas_origem' => $totalPaginas,
            'teto_da_conta' => $teto,
            'itens_por_pagina' => $fonte->paginasPorChamada(),
            'contato_url' => $this->contatoRelacaoCompleta($resultado, $chaveFonte, $totalPaginas),
        ];
    }

    /** O formulário de suporte já preenchido com o pedido de liberação da relação completa. */
    private function contatoRelacaoCompleta(ConsultaResultado $resultado, string $chaveFonte, int $totalPaginas): string
    {
        $paginas = number_format($totalPaginas, 0, ',', '.');
        $lote = (int) $resultado->consulta_lote_id;

        return route('app.suporte.index', [
            'contexto' => 'relacao_completa',
            'url' => '/app/consulta/lote/'.$lote,
            'assunto' => 'Relação completa — '.$this->nomeFonte($chaveFonte),
            'texto' => "Quero a relação completa desta consulta (lote #{$lote}): o tribunal informou {$paginas} páginas "
                .'e a tela carrega até '.$this->tetoPaginas($resultado).'.',
        ], false);
    }

    /**
     * As JANELAS de tempo das expansões já fechadas de um lote: `[início, fim]` de cada lote
     * `expansao_paginas` cujo resultado de origem é deste lote. A tela da busca lista o que o lote
     * trouxe pela janela `ultima_vez_visto_em`; sem somar estas, o que o cliente comprou depois
     * nunca aparecia na tela da busca que o fez comprar.
     *
     * @return list<array{0: \Illuminate\Support\Carbon, 1: \Illuminate\Support\Carbon}>
     */
    public function janelasDeExpansao(ConsultaLote $lote): array
    {
        $resultados = ConsultaResultado::where('consulta_lote_id', $lote->getKey())->pluck('id')->all();

        if ($resultados === []) {
            return [];
        }

        return ConsultaLote::query()
            ->where('user_id', $lote->user_id)
            ->whereJsonContains('resultado_resumo->modo', 'expansao_paginas')
            ->where(function ($q) use ($resultados) {
                foreach ($resultados as $id) {
                    $q->orWhereJsonContains('resultado_resumo->resultado_origem_id', $id);
                }
            })
            ->get(['created_at', 'processado_em', 'status'])
            ->map(fn (ConsultaLote $e) => [
                $e->created_at,
                // Expansão ainda rodando: a janela fica aberta até agora, e a página chega à tela
                // assim que é gravada.
                $e->processado_em?->copy()->addMinute() ?? now(),
            ])
            ->values()
            ->all();
    }

    /** Expansão viva para o mesmo resultado/fonte — trava o clique duplo e o débito duplo. */
    public function emAndamento(ConsultaResultado $resultado, string $chaveFonte): bool
    {
        return ConsultaLote::query()
            ->where('status', 'processando')
            ->whereJsonContains('resultado_resumo->modo', 'expansao_paginas')
            ->whereJsonContains('resultado_resumo->resultado_origem_id', $resultado->getKey())
            ->whereJsonContains('resultado_resumo->fonte', $chaveFonte)
            ->exists();
    }

    private function nomeFonte(string $chave): string
    {
        return \App\Support\NomeFonte::de($chave);
    }
}
