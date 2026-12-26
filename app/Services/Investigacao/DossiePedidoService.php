<?php

namespace App\Services\Investigacao;

use App\Jobs\GerarDossieInvestigacaoJob;
use App\Models\DossiePedido;
use App\Models\Investigacao;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\SaldoService;
use App\Support\HoraBr;
use App\Support\TrilhaConta;

/**
 * Quem pode pedir o Dossiê do Caso, quanto custa, e o que impede um segundo pedido igual.
 * A única opção é a leitura com IA, desmarcada por padrão.
 *
 * 🔴 **Custo marginal de gerar é ZERO** — é `select` no acervo mais render. O preço existe porque
 * este é o momento de maior disposição a pagar do produto: o dossiê é o que o cliente mostra ao
 * cliente dele. E é por isso mesmo que ele é INCLUSO no plano de topo: quem já paga o teto não
 * deve encontrar um pedágio no fim do funil, logo depois de ter pago as fontes.
 */
final class DossiePedidoService
{
    /**
     * ⚠️ **Armadilha de nome, e ela morde.** O `codigo` do plano de topo é `enterprise`; o RÓTULO
     * dele é "Corporativo". Existe também um `codigo = corporativo`, cujo rótulo é "Escritório".
     * Escolher pelo rótulo daria o dossiê de graça ao plano errado.
     */
    public const PLANOS_COM_DOSSIE_INCLUSO = ['enterprise'];

    public const PRECO = 30.00;

    public const TIPO_LANCAMENTO = 'dossie_investigacao';

    public function __construct(
        private EntitlementService $entitlements,
        private SaldoService $saldo,
    ) {}

    public function precoPara(User $user): float
    {
        if ($this->entitlements->consumoGratuito($user)) {
            return 0.0;
        }

        $codigo = $this->entitlements->planFor($user)->codigo;

        return in_array($codigo, self::PLANOS_COM_DOSSIE_INCLUSO, true) ? 0.0 : self::PRECO;
    }

    /** O pedido em aberto desta investigação, se houver — é ele que a tela acompanha. */
    public function emAberto(Investigacao $investigacao): ?DossiePedido
    {
        return DossiePedido::where('investigacao_id', $investigacao->id)
            ->whereIn('status', DossiePedido::ABERTOS)
            ->latest('id')
            ->first();
    }

    /**
     * Abre o pedido, cobra e despacha.
     *
     * @return array{pedido:?DossiePedido,erro:?string}
     */
    public function abrir(User $user, Investigacao $investigacao, bool $comLeitura): array
    {
        // 🔴 Um pedido em aberto por investigação. Dois cliques no botão gerariam dois arquivos
        // idênticos e DUAS cobranças — e a segunda seria indefensável, porque o usuário não pediu
        // nada diferente.
        if (($aberto = $this->emAberto($investigacao)) !== null) {
            return ['pedido' => $aberto, 'erro' => null];
        }

        $preco = $this->precoPara($user);

        $pedido = DossiePedido::create([
            'user_id' => $user->id,
            'investigacao_id' => $investigacao->id,
            'status' => DossiePedido::STATUS_FILA,
            'opcoes' => ['leitura' => $comLeitura],
            'custo_reais' => $preco,
        ]);

        // 🔴 Cobra ANTES de despachar, e no controller — não dentro do job. Job que cobra e é
        // reexecutado cobra duas vezes; aqui, se o débito não passa, ninguém trabalha e o pedido
        // já nasce fechado com o motivo.
        if ($preco > 0 && ! $this->saldo->deduct(
            $user,
            $preco,
            self::TIPO_LANCAMENTO,
            'Dossiê do Caso '.($investigacao->nome ?: $investigacao->alvo_documento),
            $pedido,
        )) {
            $pedido->update([
                'status' => DossiePedido::STATUS_ERRO,
                'erro' => 'Saldo insuficiente para gerar o dossiê.',
                'concluido_em' => now(),
            ]);

            return ['pedido' => $pedido, 'erro' => 'sem_saldo'];
        }

        TrilhaConta::registrarCaso($user->id, $investigacao->id, TrilhaConta::CASO_DOSSIE_PEDIDO, ['pedido_id' => $pedido->id]);
        GerarDossieInvestigacaoJob::dispatch($pedido->id);

        return ['pedido' => $pedido, 'erro' => null];
    }

    /**
     * Grava a revisão do texto da IA e devolve o pedido à fila. Número que não está nos fatos
     * volta como erro para quem revisa, em vez de sumir em silêncio.
     *
     * @param  array{sintese?:array, hipoteses?:array, passos?:array}  $texto
     * @return list<string> números recusados; vazio quando o pedido seguiu para a fila
     */
    public function revisar(DossiePedido $pedido, User $revisor, array $texto, bool $revisado): array
    {
        $opcoes = $pedido->opcoes ?? [];
        $ia = $opcoes['ia'] ?? [];
        $fatos = $opcoes['fatos'] ?? [];
        $estranhos = [];
        foreach (['sintese' => ['texto'], 'hipoteses' => ['hipotese', 'base', 'nao_afirma'], 'passos' => ['passo', 'motivo']] as $campo => $partes) {
            $itens = [];
            foreach ($ia[$campo] ?? [] as $i => $item) {
                $novo = array_map(fn ($p) => LeituraAssistida::limpar((string) ($texto[$campo][$i][$p] ?? $item[$p])), array_combine($partes, $partes));
                if (in_array('', $novo, true)) {
                    continue;
                }
                array_push($estranhos, ...LeituraAssistida::estranhos(implode(' ', $novo), $fatos));
                $itens[] = $novo + ['refs' => $item['refs'] ?? []];
            }
            $ia[$campo] = $itens;
        }
        if ($estranhos !== []) {
            return array_values(array_unique($estranhos));
        }
        $ia['conferidos'] = LeituraAssistida::contar($ia['sintese']);
        $ia['revisada'] = $revisado ? ['por' => trim($revisor->name.' '.$revisor->sobrenome), 'em' => now(HoraBr::FUSO)->format('d/m/Y')] : null;
        $pedido->update(['status' => DossiePedido::STATUS_FILA, 'opcoes' => ['ia' => $ia] + $opcoes]);
        GerarDossieInvestigacaoJob::dispatch($pedido->id);

        return [];
    }
}
