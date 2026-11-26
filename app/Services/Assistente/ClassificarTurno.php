<?php

namespace App\Services\Assistente;

/**
 * Transforma o desfecho de um turno nos `$dados` do corpus (`RegistrarPedido`), sem chamar modelo nenhum:
 * a classificação deriva do que o turno FEZ (quais ferramentas rodaram), não de adivinhar o que a pessoa quis.
 *
 * - intenção = a ferramenta mais "de ação" que rodou; sem ferramenta é `conversa_livre`, e isso já é lacuna.
 * - lacuna = onde o assistente não resolveu sozinho: `sem_ferramenta`, `encaminhou_tela:{rótulo}` (mandou a
 *   pessoa para uma tela), `turno_incompleto` (orçamento esgotado), `erro_ferramenta` (uma ferramenta devolveu
 *   `erro`) e `falha`.
 * - converteu = devolveu dado de uma ferramenta (conta, processos, cálculo). Encaminhar para tela NÃO conta, e
 *   ferramenta que devolveu `erro` também não: na conversa 46 o roteiro errado saiu como conversão.
 * - desistiu = o turno não entregou (falha ou incompleto): a pessoa ficou sem resposta.
 */
class ClassificarTurno
{
    /** Por prioridade: a primeira que rodou dá a intenção. */
    private const INTENCAO_POR_FERRAMENTA = [
        'preparar_consulta' => 'consulta_no_chat',
        'preparar_calculo' => 'calculo_custo',
        'calcular_custo' => 'calculo_custo',
        'organizar_pastas' => 'organizacao_pastas',
        'pastas_processos' => 'processos',
        'buscar_processos' => 'processos',
        'processos_movimentados' => 'processos',
        'pedir_acesso_api' => 'api',
        'catalogo_apis' => 'api',
        'roteiro_consulta' => 'catalogo_fontes',
        'catalogo_fontes' => 'catalogo_fontes',
        'buscar_alvo' => 'alvos',
        'abrir_tela' => 'navegacao',
        'contexto_conta' => 'conta',
    ];

    /**
     * @param  array{resultados?: array, incompleta?: bool}|null  $resultado  null = o turno falhou
     * @return array{intencao: string, produto: ?string, lacunas: array, converteu: bool, desistiu: bool, custo_centavos: null, duracao_ms: int}
     */
    public static function dados(?array $resultado, int $duracaoMs): array
    {
        $falhou = $resultado === null;
        $incompleto = (bool) ($resultado['incompleta'] ?? false);
        $resultados = (array) ($resultado['resultados'] ?? []);
        $usadas = array_column($resultados, 'ferramenta');

        $intencao = 'conversa_livre';
        foreach (self::INTENCAO_POR_FERRAMENTA as $ferramenta => $nome) {
            if (in_array($ferramenta, $usadas, true)) {
                $intencao = $nome;
                break;
            }
        }

        $produto = null;
        $lacunas = [];
        foreach ($resultados as $r) {
            if (($r['ferramenta'] ?? null) === 'abrir_tela') {
                $rotulo = (string) ($r['resultado']['rotulo'] ?? 'tela');
                $produto ??= $rotulo;
                $lacunas[] = 'encaminhou_tela:'.$rotulo;
            }
        }
        if ($usadas === [] && ! $falhou) {
            $lacunas[] = 'sem_ferramenta';
        }
        if ($incompleto) {
            $lacunas[] = 'turno_incompleto';
        }
        if ($falhou) {
            $lacunas[] = 'falha';
        }
        $comErro = array_filter($resultados, fn ($r) => ! empty($r['resultado']['erro'] ?? null));
        if ($comErro !== []) {
            $lacunas[] = 'erro_ferramenta';
        }
        $entregaram = array_column(array_diff_key($resultados, $comErro), 'ferramenta');

        $entregouDado = array_intersect($entregaram, ['preparar_calculo', 'calcular_custo', 'buscar_processos', 'contexto_conta',
            'processos_movimentados', 'catalogo_fontes', 'catalogo_apis', 'roteiro_consulta', 'buscar_alvo', 'preparar_consulta', 'pastas_processos', 'organizar_pastas']) !== [];

        return [
            'intencao' => $intencao,
            'produto' => $produto,
            'lacunas' => array_values(array_unique($lacunas)),
            'converteu' => $entregouDado && ! $falhou && ! $incompleto,
            'desistiu' => $falhou || $incompleto,
            'custo_centavos' => null,
            'duracao_ms' => $duracaoMs,
        ];
    }
}
