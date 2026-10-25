<?php

namespace App\Services\Investigacao;

use App\Models\Cliente;
use App\Models\Investigacao;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\ConfirmacaoVeicularFonte;
use App\Services\Patrimonio\PatrimonioService;
use App\Support\Documento;
use App\Support\Telegram\RespostaSkynet;
use Illuminate\Support\Facades\Cache;

/**
 * O carro que a PLACA da semente revelou vira bem do dono escolhido.
 *
 * A resolução por placa (`ResolverAlvoPorSemente`) é paga fora do lote, antes de o alvo existir,
 * e até 2026-10-24 a resposta só vivia no cache de idempotência (10 min): a investigação #99
 * achou a dona da placa e `/app/bens` não sabia do carro nem dela. A busca já trouxe tudo o que a
 * fonte `confirmacao_veicular` traria num lote — chassi, RENAVAM, CRV, restrições —, e pagar de
 * novo para o acervo saber o mesmo seria cobrar duas vezes pela mesma pergunta.
 *
 * Duas etapas, porque a resolução e a escolha do alvo podem ser cliques diferentes (proprietário
 * ≠ possuidor devolve dois candidatos e quem escolhe é o usuário):
 *
 * 1. {@see guardar()} — na resolução, o bloco da fonte no formato do `consulta_resultados`;
 * 2. {@see registrar()} — na promoção, grava no cadastro do alvo pelo extrator canônico
 *    (`PatrimonioService`), que decide proprietário/detentor comparando o documento.
 *
 * 🔴 **Só o alvo ESCOLHIDO ganha a linha.** O proprietário que não foi escolhido (o banco do
 * leasing, a locadora) não vira cadastro nem bem: o acervo é de quem o usuário investiga.
 */
class VeiculoDaSemente
{
    /** Folga para a escolha manual; a escolha costuma vir minutos depois da resolução. */
    private const TTL_HORAS = 24;

    public function __construct(
        private readonly ConfirmacaoVeicularFonte $fonte,
        private readonly PatrimonioService $patrimonio,
    ) {}

    /** Guarda a resposta da placa, no mesmo formato que a fonte gravaria num lote. */
    public function guardar(Investigacao $investigacao, string $texto): void
    {
        $dados = $this->fonte->normalizar(['estruturado' => RespostaSkynet::placa($texto)]);
        $chave = ConfirmacaoVeicularFonte::CHAVE;

        if (! is_array($dados[$chave] ?? null) || ($dados[$chave]['placa'] ?? null) === null) {
            return;
        }

        $dados[$chave]['consultado_em'] = now()->toDateTimeString();

        Cache::put($this->chave($investigacao), $dados, now()->addHours(self::TTL_HORAS));
    }

    /**
     * Grava o carro no cadastro do alvo promovido. Devolve quantos bens foram gravados.
     *
     * Sem resolução guardada (quadro promovido à mão, cache vencido) não grava nada: carro
     * inventado a partir da semente seria bem sem fonte.
     */
    public function registrar(User $user, Investigacao $investigacao): int
    {
        $dados = Cache::get($this->chave($investigacao));

        if (! is_array($dados)) {
            return 0;
        }

        $alvo = $this->cadastroDoAlvo($user, $investigacao);

        if ($alvo === null) {
            return 0;
        }

        $gravados = $this->patrimonio->persistirNoCadastro(
            $alvo,
            $dados,
            $dados[ConfirmacaoVeicularFonte::CHAVE]['consultado_em'] ?? null,
        );

        if ($gravados > 0) {
            Cache::forget($this->chave($investigacao));
        }

        return $gravados;
    }

    /**
     * Cliente ligado pela promoção; senão o participante com o mesmo documento (a promoção
     * recusa cadastrar quem já é participante, mas o carro continua sendo dele).
     */
    private function cadastroDoAlvo(User $user, Investigacao $investigacao): Cliente|Participante|null
    {
        $documento = Documento::normalizar((string) $investigacao->alvo_documento) ?? '';

        if ($documento === '') {
            return null;
        }

        if ($investigacao->alvo_cliente_id) {
            $cliente = Cliente::where('user_id', $user->id)->whereKey($investigacao->alvo_cliente_id)->first();

            if ($cliente && Documento::normalizar((string) $cliente->documento) === $documento) {
                return $cliente;
            }
        }

        return Participante::where('user_id', $user->id)->where('documento', $documento)->first();
    }

    private function chave(Investigacao $investigacao): string
    {
        return 'investigacao:veiculo-da-semente:'.$investigacao->id;
    }
}
