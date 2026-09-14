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

        $paginaMaxima = min($totalPaginas, $fonte->paginaMaximaConsultavel() ?? $totalPaginas);
        $faltantes = array_values(array_diff(range(1, $paginaMaxima), $coletadas));
        if ($faltantes === []) {
            return null;
        }

        $max = max(1, (int) config('advocacia.paginacao.max_paginas', 20));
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
