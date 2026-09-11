<?php

namespace App\Services\Alertas;

use App\Models\Alerta;
use App\Models\Certidao;
use App\Models\ConsultaLote;
use App\Models\CteConsulta;
use App\Models\EfdImportacao;
use App\Models\NfeConsulta;
use App\Models\PesquisaPreviaPedido;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Models\XmlImportacao;
use App\Support\Alertas\CatalogoAlertas;
use Carbon\CarbonInterface;

/**
 * Monta o dado do resumo periódico de um usuário. Separado da Notification pra ser testável
 * sem e-mail e reusável se um dia virar tela.
 *
 * **O resumo é da VERTICAL de quem recebe (2026-08-31).** Antes ele era fiscal para todo mundo:
 * contava todo alerta da conta e fechava com um placar de SEFAZ e importações de EFD — dois zeros
 * garantidos para advogado e imobiliária, que recebiam isso toda segunda com o rótulo "Resumo
 * fiscal" por cima dos próprios alertas processuais. Agora o alerta passa pelo mesmo catálogo que
 * decide o e-mail imediato (`CatalogoAlertas::serveAVisao`) e o placar sai de `PLACAR`.
 *
 * **Nada é recontado.** Alerta de monitoramento que já saiu pelo canal próprio (imediato, digest
 * das 18h ou o resumo de monitoramento das 07h de segunda) tem `notificado_em` preenchido e fica
 * de fora — sem isto, o e-mail das 08h de segunda repetia o que o das 07h tinha acabado de
 * entregar. Monitoramento ainda NÃO notificado continua entrando: aqui é o único canal dele.
 */
class ResumoSemanalService
{
    /**
     * Placar de atividade por vertical: rótulo => chave de contagem. A ORDEM é a de exibição.
     *
     * Só se conta o que a vertical usa — o custo de cada linha é uma query, e "Documentos na
     * SEFAZ: 0" num e-mail de advogado é pior que caro: é errado.
     *
     * @var array<string, array<string, string>>
     */
    private const PLACAR = [
        'contador' => [
            'CNPJs consultados' => 'consultas',
            'Documentos na SEFAZ' => 'clearance',
            'Importações' => 'importacoes',
        ],
        'advogado' => [
            'Consultas realizadas' => 'consultas',
            'Movimentações captadas' => 'movimentacoes',
            'Certidões emitidas' => 'certidoes',
        ],
        'imobiliaria' => [
            'Consultas realizadas' => 'consultas',
            'Certidões emitidas' => 'certidoes',
            'Pesquisas de matrícula' => 'pesquisas_previas',
        ],
    ];

    /**
     * @return array{
     *   periodo_inicio: CarbonInterface, periodo_fim: CarbonInterface,
     *   vertical: string,
     *   por_severidade: array{alta:int, media:int, baixa:int},
     *   destaques: array<int, array{titulo:string, severidade:string, valor_risco:float, id:int}>,
     *   placar: array<string, int>,
     *   consultas: int, clearance: int, importacoes: int,
     *   vazio: bool
     * }
     */
    public function montar(User $user, CarbonInterface $inicio, CarbonInterface $fim): array
    {
        $vertical = $user->visaoNavegacao();

        $alertas = Alerta::where('user_id', $user->id)
            ->whereBetween('created_at', [$inicio, $fim])
            // 🔴 `rede` fica FORA de todo canal de e-mail, inclusive deste. O cruzamento com o
            // cadastro é útil e não é urgente: nada vence, nada prescreve, e ele continua
            // verdadeiro na semana que vem. Decisão do usuário em 2026-09-04 — e-mail só para o
            // que é realmente importante. O achado vive no centro de alertas, onde quem procura
            // encontra, sem gastar a atenção de quem não estava procurando.
            ->where('categoria', '!=', 'rede')
            // Monitoramento já entregue por outro canal não volta aqui. A guarda é a MESMA
            // `notificado_em` que o digest e o resumo de monitoramento usam para fechar a fila.
            ->where(fn ($q) => $q
                ->where('categoria', '!=', 'monitoramento')
                ->orWhereNull('notificado_em'))
            ->get()
            // O catálogo decide o que é da área de quem recebe — o mesmo filtro do e-mail imediato.
            ->filter(fn (Alerta $a) => CatalogoAlertas::serveAVisao($a, $vertical))
            ->values();

        $porSeveridade = [
            'alta' => $alertas->where('severidade', 'alta')->count(),
            'media' => $alertas->where('severidade', 'media')->count(),
            'baixa' => $alertas->where('severidade', 'baixa')->count(),
        ];

        $ordemSeveridade = ['alta' => 3, 'media' => 2, 'baixa' => 1];

        $destaques = $alertas
            ->sortByDesc(fn (Alerta $a) => [
                $ordemSeveridade[$a->severidade] ?? 0,
                (float) $a->valor_risco,
            ])
            ->take(5)
            ->map(fn (Alerta $a) => [
                'id' => $a->id,
                'titulo' => $a->titulo,
                'severidade' => $a->severidade,
                'valor_risco' => (float) $a->valor_risco,
            ])
            ->values()
            ->all();

        $placarDaVertical = self::PLACAR[$vertical] ?? self::PLACAR['contador'];
        $contagens = $this->contar($user, $inicio, $fim, array_values($placarDaVertical));

        $placar = [];
        foreach ($placarDaVertical as $rotulo => $chave) {
            $placar[$rotulo] = $contagens[$chave] ?? 0;
        }

        $totalAlertas = array_sum($porSeveridade);

        return [
            'periodo_inicio' => $inicio,
            'periodo_fim' => $fim,
            'vertical' => $vertical,
            'por_severidade' => $porSeveridade,
            'destaques' => $destaques,
            'placar' => $placar,
            // Chaves antigas mantidas para quem já as lê (dry-run do comando, testes de render).
            // Fora do contador elas ficam em 0 porque nem sequer são consultadas.
            'consultas' => $contagens['consultas'] ?? 0,
            'clearance' => $contagens['clearance'] ?? 0,
            'importacoes' => $contagens['importacoes'] ?? 0,
            // Período sem alerta DA ÁREA e sem atividade DA ÁREA não vira e-mail. Antes o teste de
            // vazio olhava clearance e importações mesmo para quem nunca importa nada — o piso era
            // fiscal, então advogado e imobiliária caíam sempre no lado "tem coisa".
            'vazio' => $totalAlertas === 0 && array_sum($placar) === 0,
        ];
    }

    /**
     * Conta só as métricas pedidas — uma query por métrica, nenhuma a mais.
     *
     * @param  string[]  $chaves
     * @return array<string, int>
     */
    private function contar(User $user, CarbonInterface $inicio, CarbonInterface $fim, array $chaves): array
    {
        $janela = [$inicio, $fim];
        $out = [];

        foreach (array_unique($chaves) as $chave) {
            $out[$chave] = match ($chave) {
                'consultas' => (int) ConsultaLote::where('user_id', $user->id)
                    ->whereBetween('created_at', $janela)
                    ->sum('total_participantes'),

                'clearance' => NfeConsulta::where('user_id', $user->id)
                    ->whereBetween('consultado_em', $janela)->count()
                    + CteConsulta::where('user_id', $user->id)
                        ->whereBetween('consultado_em', $janela)->count(),

                'importacoes' => EfdImportacao::where('user_id', $user->id)
                    ->whereBetween('created_at', $janela)->count()
                    + XmlImportacao::where('user_id', $user->id)
                        ->whereBetween('created_at', $janela)->count(),

                // A movimentação não tem `user_id` — ela pende do processo. `detectada_em` é
                // quando NÓS a captamos, não a data do ato: é isso que o resumo da semana conta.
                'movimentacoes' => ProcessoMovimentacao::query()
                    ->whereIn('processo_id', Processo::where('user_id', $user->id)->select('id'))
                    ->whereBetween('detectada_em', $janela)->count(),

                'certidoes' => Certidao::where('user_id', $user->id)
                    ->whereBetween('created_at', $janela)->count(),

                'pesquisas_previas' => PesquisaPreviaPedido::where('user_id', $user->id)
                    ->whereBetween('created_at', $janela)->count(),

                default => 0,
            };
        }

        return $out;
    }
}
