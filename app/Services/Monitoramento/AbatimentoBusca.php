<?php

namespace App\Services\Monitoramento;

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\FonteRegistry;
use App\Services\SaldoService;
use Illuminate\Database\Eloquent\Model;

/**
 * Devolve ao saldo o valor da busca processual quando ela vira assinatura.
 *
 * O produto cobra por PROCESSO. A busca por CPF/CNPJ é uma chamada paga ao tribunal, então ela
 * precisa ser cobrada — senão a descoberta fica sem teto (um alvo litigante tem 40 páginas, R$ 10
 * de custo num clique) e a mesma consulta continua sendo vendida a R$ 1,00 no painel à la carte,
 * uma porta ao lado. Mas cobrar a busca E o monitoramento é cobrar duas vezes pela mesma decisão.
 *
 * A saída é tratar a busca como CAUÇÃO: cobra na hora, devolve quando o usuário monitora o
 * primeiro processo daquela parte. Quem converte não paga pela descoberta; quem só olha, paga.
 *
 * **Uma vez por PARTE, não por lote.** A segunda busca do mesmo CNPJ é atualização, não
 * descoberta — abatê-la de novo devolveria dinheiro por uma chamada que custou de verdade, e
 * bastaria repetir a busca para zerar a conta. A trava é a própria transação de crédito
 * (`credit_transactions.source` apontando para a parte), sem coluna nova.
 */
class AbatimentoBusca
{
    /** Tipo da transação de crédito — também é a chave de idempotência por parte. */
    public const TIPO = 'busca_processual_abatida';

    public function __construct(
        private SaldoService $saldo,
        private CatalogoFontesAvulsas $catalogo,
        private FonteRegistry $registry,
    ) {}

    /**
     * Aplica o abatimento da busca desta parte, se houver o que abater.
     *
     * @param  float  $teto  compromisso mensal que a ativação criou — o abatimento nunca devolve
     *                       mais do que o usuário acabou de assumir
     * @return float valor creditado (0 quando não havia busca, ou já foi abatida)
     */
    public function aplicar(User $user, ?int $participanteId, ?int $clienteId, float $teto): float
    {
        $alvo = $this->alvoDe($user, $participanteId, $clienteId);

        if ($alvo === null || $teto <= 0 || $this->jaAbatido($user, $alvo)) {
            return 0.0;
        }

        $lote = $this->loteDaBusca($user, $alvo);

        if ($lote === null) {
            return 0.0;
        }

        $valor = min(
            $this->valorProcessualDe($lote),
            (float) $lote->creditos_cobrados,
            $teto,
        );

        if ($valor <= 0) {
            return 0.0;
        }

        $valor = round($valor, 2);

        $this->saldo->add(
            $user,
            $valor,
            self::TIPO,
            'Busca de processos abatida no monitoramento',
            $alvo,
        );

        return $valor;
    }

    /** Parte associada à ativação. Participante tem precedência: é o vínculo mais específico. */
    private function alvoDe(User $user, ?int $participanteId, ?int $clienteId): ?Model
    {
        if ($participanteId) {
            return Participante::where('user_id', $user->id)->find($participanteId);
        }

        if ($clienteId) {
            return Cliente::where('user_id', $user->id)->find($clienteId);
        }

        return null;
    }

    private function jaAbatido(User $user, Model $alvo): bool
    {
        return SaldoTransacao::where('user_id', $user->accountOwner()->id)
            ->where('type', self::TIPO)
            ->where('source_type', $alvo::class)
            ->where('source_id', $alvo->getKey())
            ->exists();
    }

    /**
     * Busca processual mais recente desta parte.
     *
     * O vínculo vem de `consulta_resultados`, que carrega o alvo de cada linha — e não do que a
     * tela mandar. Aceitar um id de lote vindo do frontend deixaria o usuário apontar para
     * qualquer lote seu; aqui só existe o que a consulta realmente registrou para esta parte.
     */
    private function loteDaBusca(User $user, Model $alvo): ?ConsultaLote
    {
        $coluna = $alvo instanceof Participante ? 'participante_id' : 'cliente_id';

        $loteIds = ConsultaResultado::where($coluna, $alvo->getKey())
            ->orderByDesc('id')
            ->limit(50)
            ->pluck('consulta_lote_id')
            ->unique();

        return ConsultaLote::where('user_id', $user->id)
            ->whereIn('id', $loteIds)
            ->where('creditos_cobrados', '>', 0)
            ->orderByDesc('id')
            ->get()
            ->first(fn (ConsultaLote $l) => $this->valorProcessualDe($l) > 0);
    }

    /**
     * Quanto daquele lote foi gasto em fontes PROCESSUAIS.
     *
     * Um lote pode misturar certidões e relação de processos; devolver o total cobrado abateria
     * também o que não tem nada a ver com descobrir processo.
     */
    private function valorProcessualDe(ConsultaLote $lote, ?int $userId = null): float
    {
        $total = 0.0;

        // Preço único (10/11/2026): os tribunais são UMA busca, com piso por busca — somar os
        // unitários devolveria menos do que se cobrou. `aplicar()` limita a `creditos_cobrados`.
        $busca = array_values(array_filter((array) ($lote->fontes_selecionadas ?? []), \App\Support\Consultas\BuscaProcessual::abrange(...)));
        if ($busca !== []) {
            $total += (float) $this->catalogo->precificar($busca, (int) ($userId ?? $lote->user_id))['total'];
        }

        foreach ((array) ($lote->fontes_selecionadas ?? []) as $chave) {
            if (in_array($chave, $busca, true)) {
                continue;
            }
            if ($this->registry->get($chave) instanceof FonteProcessual) {
                // 🔴 COM o comprador, senão o abatimento devolve mais do que se pagou. Sem
                // `userId`, `precoDe()` cai no preço CHEIO: o Corporativo, que tem as fontes de
                // tribunal inclusas a R$ 0,00, receberia R$ 1,00 de crédito por fonte que lhe saiu
                // de graça. Abatimento é dinheiro nosso — ele tem de espelhar o que foi cobrado.
                $total += $this->catalogo->precoDe($chave, [], $userId ?? $lote->user_id);
            }
        }

        return round($total, 2);
    }
}
