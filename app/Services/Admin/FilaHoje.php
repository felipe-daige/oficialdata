<?php

namespace App\Services\Admin;

use App\Models\SuporteAtendimento;

/**
 * As linhas de "Precisa de você" na tela Hoje do admin novo, e o número do item Hoje no menu.
 *
 * Junta as filas do `FilaOperacionalService` (na ordem dele: custo de deixar parado) com as que só
 * o `ConsoleOperacao` conhece. Fila zerada não vira linha: um "0" na tela ensina a ignorar a tela.
 * `tipo` é o tipo do `ConsoleOperacao` que lista os itens da fila na gaveta; null quando a fila tem
 * gaveta própria (pedidos de trial) ou não passa pelo console (saúde das integrações).
 *
 * Fonte pausada de propósito no env não é ação: fica fora da linha `fontes`, do número do menu e da
 * gaveta. A aba Fontes mostra a pausa ao editar a fonte.
 */
class FilaHoje
{
    /** Tipo do ConsoleOperacao de cada fila de `FilaOperacionalService::filas()`. */
    private const TIPO_DA_FILA = [
        'qualificacoes' => null,
        'pendencias-fontes' => 'consulta',
        'fontes' => null,
        'certidoes-quarentena' => 'documento',
        'pendencias' => 'tarefa',
        'movimentacao-rotulos' => 'rotulo',
    ];

    /**
     * Filas que só o ConsoleOperacao conta, na ordem da tela: [detalhe, bloqueante]. Todas deixam
     * alguém esperando. O tipo `cartorio` fica de fora de propósito: é o registro de todo pedido do
     * RI Digital dos últimos dias, guardado para recusar venda duplicada, e não pede ação. Contado
     * aqui, deixaria uma linha e o número do menu acesos para sempre; ele vai para Consultas.
     */
    private const SO_NO_CONSOLE = [
        'assistido' => ['Certidão paga que a equipe protocola e entrega à mão', true],
        'credito' => ['Pedido pago parado por falta de crédito nosso no provedor', true],
        'lgpd' => ['Sócio pediu para sair da página pública do CNPJ', true],
    ];

    public function __construct(private FilaOperacionalService $filas, private ConsoleOperacao $console) {}

    /**
     * @return list<array{chave: string, rotulo: string, detalhe: string, quantidade: int, bloqueante: bool, tipo: ?string, rota: string}>
     */
    public function linhas(): array
    {
        $linhas = [];
        // Atendimento vem primeiro: tem gente esperando resposta.
        $atendimentos = SuporteAtendimento::where('status', SuporteAtendimento::EM_ANDAMENTO)->count();
        if ($atendimentos > 0) {
            $linhas[] = [
                'chave' => 'atendimentos',
                'rotulo' => $atendimentos.($atendimentos === 1 ? ' atendimento' : ' atendimentos'),
                'detalhe' => 'Clientes esperando resposta da equipe',
                'quantidade' => $atendimentos,
                'bloqueante' => false,
                'tipo' => null,
                'rota' => route('app.admin.index', ['fila' => 'atendimentos']),
            ];
        }
        foreach ($this->filas->filas(ignorarPausaPorEnv: true) as $fila) {
            if ($fila['quantidade'] > 0) {
                $linhas[] = [
                    'chave' => $fila['chave'],
                    'rotulo' => $fila['rotulo'],
                    'detalhe' => $fila['detalhe'],
                    'quantidade' => (int) $fila['quantidade'],
                    'bloqueante' => $fila['bloqueante'],
                    'tipo' => self::TIPO_DA_FILA[$fila['chave']] ?? null,
                    'rota' => $fila['rota'],
                ];
            }
        }

        $contagens = $this->console->contagens();
        foreach (self::SO_NO_CONSOLE as $tipo => [$detalhe, $bloqueante]) {
            $quantidade = (int) ($contagens[$tipo] ?? 0);
            if ($quantidade > 0) {
                $linhas[] = [
                    'chave' => $tipo,
                    'rotulo' => ConsoleOperacao::TIPOS[$tipo][0],
                    'detalhe' => $detalhe,
                    'quantidade' => $quantidade,
                    'bloqueante' => $bloqueante,
                    'tipo' => $tipo,
                    'rota' => url(ConsoleOperacao::TIPOS[$tipo][1]),
                ];
            }
        }

        return $linhas;
    }

    /**
     * O que a gaveta da linha `fontes` lista: o mesmo recorte da contagem, sem a pausa do env.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\IntegracaoStatus>
     */
    public function integracoesComProblema(): \Illuminate\Support\Collection
    {
        return $this->filas->integracoesComProblema(ignorarPausaPorEnv: true);
    }
}
