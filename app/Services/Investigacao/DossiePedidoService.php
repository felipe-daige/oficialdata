<?php

namespace App\Services\Investigacao;

use App\Jobs\GerarDossieInvestigacaoJob;
use App\Models\DossiePedido;
use App\Models\Investigacao;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\SaldoService;

/**
 * Quem pode pedir um dossiê, quanto custa, e o que impede um segundo pedido igual.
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

    public function ultimoPronto(Investigacao $investigacao): ?DossiePedido
    {
        return DossiePedido::where('investigacao_id', $investigacao->id)
            ->where('status', DossiePedido::STATUS_PRONTO)
            ->latest('id')
            ->first();
    }

    /**
     * Abre o pedido, cobra e despacha.
     *
     * @param  array<string,bool>  $opcoes
     * @return array{pedido:?DossiePedido,erro:?string}
     */
    public function abrir(User $user, Investigacao $investigacao, array $opcoes): array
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
            'opcoes' => [
                'imagens' => (bool) ($opcoes['imagens'] ?? false),
                'leitura' => (bool) ($opcoes['leitura'] ?? false),
                'zip' => (bool) ($opcoes['zip'] ?? true),
            ],
            'custo_reais' => $preco,
        ]);

        // 🔴 Cobra ANTES de despachar, e no controller — não dentro do job. Job que cobra e é
        // reexecutado cobra duas vezes; aqui, se o débito não passa, ninguém trabalha e o pedido
        // já nasce fechado com o motivo.
        if ($preco > 0 && ! $this->saldo->deduct(
            $user,
            $preco,
            self::TIPO_LANCAMENTO,
            'Dossiê da investigação '.($investigacao->nome ?: $investigacao->alvo_documento),
            $pedido,
        )) {
            $pedido->update([
                'status' => DossiePedido::STATUS_ERRO,
                'erro' => 'Saldo insuficiente para gerar o dossiê.',
                'concluido_em' => now(),
            ]);

            return ['pedido' => $pedido, 'erro' => 'sem_saldo'];
        }

        GerarDossieInvestigacaoJob::dispatch($pedido->id);

        return ['pedido' => $pedido, 'erro' => null];
    }

    /**
     * O que a tela mostra sobre um pedido — sem expor caminho de arquivo.
     *
     * @return array<string,mixed>
     */
    public function paraTela(?DossiePedido $pedido): ?array
    {
        if ($pedido === null) {
            return null;
        }

        return [
            'id' => $pedido->id,
            'status' => $pedido->status,
            'rotulo' => $pedido->rotuloStatus(),
            'pronto' => $pedido->pronto(),
            'aberto' => $pedido->aberto(),
            'paginas' => $pedido->paginas,
            'bytes' => $pedido->bytes,
            'hash' => $pedido->hash_doc,
            'custo' => (float) $pedido->custo_reais,
            'erro' => $pedido->erro,
            'opcoes' => $pedido->opcoes,
            'pedido_em' => $pedido->created_at?->format('d/m/Y H:i'),
            'concluido_em' => $pedido->concluido_em?->format('d/m/Y H:i'),
        ];
    }
}
