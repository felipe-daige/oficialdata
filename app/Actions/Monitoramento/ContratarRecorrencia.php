<?php

namespace App\Actions\Monitoramento;

use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Transforma o lote de consulta que ACABOU de ser disparado em assinatura de monitoramento.
 *
 * É a segunda metade da pipeline única de `/app/consultas` (F2 de
 * `docs/produtos/consulta-cnpj/monitoramento-continuo/README.md`): a etapa 3 pergunta "com que
 * frequência", e quando a resposta não é "apenas uma vez" o mesmo POST que cobrou a consulta
 * contrata a repetição. Antes disso, contratar exigia refazer catálogo e alvos numa vitrine
 * separada (`/app/monitoramento/contratar`, morta no mesmo commit).
 *
 * Três invariantes que este código existe para garantir:
 *
 * 1. 🔴 **O lote recém-rodado É o ciclo 1.** Cada assinatura nasce com uma `MonitoramentoConsulta`
 *    apontando para `consulta_lote_id`, e a próxima execução é `agora + N dias`. Sem isso o
 *    scheduler dispararia um ciclo no mesmo dia e o cliente pagaria duas vezes pela mesma
 *    consulta — em tela de compra avulsa, isso é estorno na certa.
 * 2. 🔴 **`creditos_cobrados = 0` no ciclo 1.** O dinheiro já saiu pelo débito do lote; repetir o
 *    valor aqui contaria a mesma cobrança duas vezes em todo relatório de consumo.
 * 3. 🔴 **Merge, não insert.** As uniques de `monitoramento_assinaturas` usam `plano_id`, que é
 *    NULL no à la carte, e em Postgres `NULL != NULL` — nada no banco impede duas assinaturas do
 *    mesmo alvo. Contratar de novo UNE as fontes à assinatura viva e reagenda; criar a segunda
 *    cobraria dois ciclos do mesmo CNPJ para sempre. **Exceção: assinatura LEGADA (por plano) não
 *    é tocada** — escrever `fontes` nela a converteria em à la carte e o ciclo passaria a cobrar
 *    por fonte, o que no monitor cadastral gratuito começaria a debitar quem não paga nada.
 *
 * O que NÃO entra na assinatura entra na resposta, nomeado: fonte sensível SEM declaração de
 * finalidade para viajar junto (com declaração ela entra — o texto é congelado na assinatura e
 * carimbado no lote de cada ciclo), fonte que exige dado do alvo que a assinatura ainda não
 * congela (F3) e fonte fora do ar. Elas rodam no lote de hoje normalmente; silenciar a diferença é
 * o que faz o cliente achar que vigia o que ninguém vigia.
 */
class ContratarRecorrencia
{
    public function __construct(private CatalogoFontesAvulsas $catalogo) {}

    /**
     * @param  array<int, array{tipo: string, id: int, tipo_pessoa?: string, fontes: array<int, string>, nome?: string}>  $alvos
     * @param  string|null  $finalidadeSensivel  declaração LGPD da contratação — congela na
     *                                           assinatura e é o que mantém fonte sensível na
     *                                           repetição (ver `motivoNaoMonitoravel`)
     * @return array{
     *     ciclos: list<int>,
     *     assinaturas: list<int>,
     *     criadas: int,
     *     atualizadas: int,
     *     barradas: array<string, string>,
     *     sem_monitoravel: list<string>,
     *     plano_legado: list<string>,
     *     frequencia_dias: int
     * }
     */
    public function execute(
        User $user,
        int $loteId,
        array $alvos,
        int $frequenciaDias,
        ?string $finalidadeSensivel = null,
    ): array {
        // 🔴 TUDO OU NADA. Sem a transação, um erro no 3º alvo deixava os dois primeiros com
        // assinatura criada e ciclo 1 apontando para um lote que o `catch` do `executarFontes`
        // acabaria estornando e marcando como erro — assinatura órfã, cobrando o ciclo 2 sozinha
        // daqui a N dias por uma consulta que o cliente nunca recebeu.
        return DB::transaction(
            fn () => $this->contratar($user, $loteId, $alvos, $frequenciaDias, $finalidadeSensivel),
        );
    }

    /** @see execute() — o corpo, dentro da transação. */
    private function contratar(
        User $user,
        int $loteId,
        array $alvos,
        int $frequenciaDias,
        ?string $finalidadeSensivel = null,
    ): array {
        $proxima = Carbon::now()->addDays($frequenciaDias)->setTime(8, 0, 0);

        $finalidade = trim((string) $finalidadeSensivel);
        $temFinalidade = mb_strlen($finalidade) >= (int) config('advocacia.sensivel.finalidade_min', 10);

        // Trilha que viaja com a assinatura: texto, base legal e QUANDO foi declarado. O ciclo
        // copia os três para o lote de cada execução — é o que substitui o humano que declararia
        // a finalidade na consulta avulsa.
        $trilhaSensivel = $temFinalidade ? [
            'sensivel_finalidade' => $finalidade,
            'sensivel_base_legal' => config('advocacia.sensivel.base_legal'),
            'sensivel_declarado_em' => now(),
        ] : [];

        $ciclos = [];
        $assinaturas = [];
        $criadas = 0;
        $atualizadas = 0;
        $barradas = [];
        $semMonitoravel = [];
        $planoLegado = [];

        foreach ($alvos as $alvo) {
            $tipo = (string) ($alvo['tipo'] ?? '');
            $id = (int) ($alvo['id'] ?? 0);
            if ($id <= 0 || ! in_array($tipo, ['participante', 'cliente'], true)) {
                continue;
            }

            // Grupo não passa por aqui: a etapa 2 da consulta escolhe participante/cliente, e o
            // grupo continua no `modal-monitorar` do painel até a tela aceitar alvo dinâmico.
            $tipoPessoa = strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ'));
            $daSelecao = array_values(array_unique(array_map('strval', (array) ($alvo['fontes'] ?? []))));

            // O corte é POR ALVO, com o tipo de pessoa dele: a mesma fonte pode ser monitorável
            // num CNPJ e não existir para CPF. Congelar a interseção do lote cobraria de todo
            // ciclo um conjunto menor do que o alvo aceita.
            $naoMonitoraveis = $this->catalogo->fontesNaoMonitoraveis($daSelecao, $tipoPessoa, $temFinalidade);
            $barradas += $naoMonitoraveis;
            $monitoraveis = array_values(array_diff($daSelecao, array_keys($naoMonitoraveis)));

            if ($monitoraveis === []) {
                $semMonitoravel[] = (string) ($alvo['nome'] ?? $alvo['documento'] ?? "#{$id}");

                continue;
            }

            // 🔴 Só funde em assinatura de FREQUÊNCIA. A de renovação é uma fonte só, agendada pela
            // validade da certidão: fundir uma seleção mensal nela renovaria cndt na data da STJ.
            $assinatura = MonitoramentoAssinatura::where('user_id', $user->id)
                ->where($tipo === 'participante' ? 'participante_id' : 'cliente_id', $id)
                ->where('modo', MonitoramentoAssinatura::MODO_FREQUENCIA)
                ->whereIn('status', ['ativo', 'pausado'])
                ->first();

            // 🔴 Assinatura LEGADA (por plano) não é mesclada. Escrever `fontes` nela faria
            // `usaAlaCarte()` virar true e o ciclo passar a cobrar por fonte, ignorando o plano —
            // no caso do monitor cadastral GRATUITO isso começaria a debitar um cliente que hoje
            // não paga nada, sem ele ter pedido. Fica intacta, e a resposta nomeia o alvo para a
            // tela poder dizer que a seleção nova não entrou.
            if ($assinatura && $assinatura->plano_id !== null) {
                $planoLegado[] = (string) ($alvo['nome'] ?? "#{$id}");

                continue;
            }

            if ($assinatura) {
                // Merge. A frequência escolhida agora vence a anterior — é o número que o usuário
                // acabou de ver ao lado do preço.
                $unidas = array_values(array_unique(array_merge($assinatura->fontesSelecionadas(), $monitoraveis)));
                sort($unidas);
                // A declaração nova sobrescreve a anterior: é a mais recente que o titular fez,
                // e reafirmar a finalidade é justamente o que renova o prazo do art. 6º, III.
                // Contratação sem sensível não apaga a que já estava lá — as fontes sensíveis já
                // mescladas continuariam rodando sem base declarada.
                $assinatura->update([
                    'fontes' => $unidas,
                    'frequencia_dias' => $frequenciaDias,
                    'status' => 'ativo',
                    'pausada_motivo' => null,
                    'proxima_execucao_em' => $proxima,
                ] + $trilhaSensivel);
                $atualizadas++;
            } else {
                sort($monitoraveis);
                $assinatura = MonitoramentoAssinatura::create([
                    'user_id' => $user->id,
                    'participante_id' => $tipo === 'participante' ? $id : null,
                    'cliente_id' => $tipo === 'cliente' ? $id : null,
                    'plano_id' => null,
                    'fontes' => $monitoraveis,
                    'frequencia_dias' => $frequenciaDias,
                    'status' => 'ativo',
                    'proxima_execucao_em' => $proxima,
                ] + $trilhaSensivel);
                $criadas++;
            }

            // Ciclo 1 = o lote que acabou de ser disparado. `status` fica pendente e o
            // `FinalizarCicloMonitoramento` (no `then()` do mesmo batch) lê o resultado, deriva a
            // situação geral e alimenta o diff — que é o que dá base de comparação ao ciclo 2.
            $ciclo = MonitoramentoConsulta::create([
                'user_id' => $user->id,
                'participante_id' => $assinatura->participante_id,
                'cliente_id' => $assinatura->cliente_id,
                'grupo_id' => null,
                'plano_id' => $assinatura->plano_id,
                'assinatura_id' => $assinatura->id,
                'consulta_lote_id' => $loteId,
                'tipo' => 'assinatura',
                'status' => 'pendente',
                // Ver invariante 2: quem cobrou foi o lote.
                'creditos_cobrados' => 0,
            ]);

            $assinatura->update(['ultima_execucao_em' => now()]);

            $ciclos[] = (int) $ciclo->id;
            $assinaturas[] = (int) $assinatura->id;
        }

        return [
            'ciclos' => $ciclos,
            'assinaturas' => $assinaturas,
            'criadas' => $criadas,
            'atualizadas' => $atualizadas,
            'barradas' => $barradas,
            'sem_monitoravel' => $semMonitoravel,
            'plano_legado' => $planoLegado,
            'frequencia_dias' => $frequenciaDias,
        ];
    }
}
