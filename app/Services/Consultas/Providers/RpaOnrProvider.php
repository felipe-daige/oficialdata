<?php

namespace App\Services\Consultas\Providers;

use App\Models\PesquisaPreviaPedido;
use App\Models\User;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Contracts\ProviderReconferivel;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Rpa\Dto\PesquisaPreviaConsulta;
use App\Services\Rpa\PesquisaPreviaService;
use App\Support\Documento;

/**
 * A Pesquisa Prévia do ONR entrando pelo MESMO caminho das outras fontes: job, progresso, estorno,
 * comprovante e saúde já existem e são de graça para quem respeita o contrato `ConsultaProvider`.
 *
 * 🔴 **Esta é a única fonte do catálogo que gasta dinheiro NOSSO no ato** (emolumento do saldo
 * pré-pago no portal, sem estorno depois do fato). Por isso ela é a única com três freios:
 *
 * 1. `rpa.onr.permitir_protocolo` — enquanto estiver `false`, nada é protocolado e a resposta sai
 *    como `erro_participante` (não cobra o cliente, não conta como falha da origem);
 * 2. dois passos no container: criar (grátis) → pagar (debita), com os ids gravados no meio;
 * 3. `billable` reflete o DÉBITO REAL — a queda de saldo —, não o status que o portal devolveu.
 *    Em 2026-08-19 o portal devolveu 422 COM o dinheiro debitado; quem confia no status paga duas
 *    vezes.
 *
 * O que sai daqui é o payload cru do PNB; a tradução para o DTO oficial é do
 * `RpaPesquisaPreviaAdapter`, e a projeção em `bens_encontrados` é da camada de cima — parser não
 * sobe para regra de negócio.
 */
class RpaOnrProvider implements ConsultaProvider, ProviderReconferivel
{
    public function __construct(private readonly PesquisaPreviaService $servico) {}

    public function nome(): string
    {
        return 'rpa_onr';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $uf = strtoupper((string) ($params['uf'] ?? ''));
        $documento = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        $user = User::find($params['user_id'] ?? null);

        // 🔴 `fatal`, não `erro_participante`. Pré-condição faltando aqui é defeito NOSSO — o alvo
        // chegou ao motor sem `user_id` porque o job não o injetava —, e `erro_participante` é a
        // única classe de falha que NÃO estorna: o cliente fica sem consulta e sem dinheiro. Foi
        // exatamente o lote 339 (2026-08-20): R$ 27,04 debitados, nenhum pedido criado, nenhum
        // estorno, lote fechado como `concluido`. `fatal` devolve o valor.
        if ($user === null || $documento === '' || $uf === '') {
            $faltando = implode(', ', array_keys(array_filter([
                'usuário' => $user === null,
                'documento' => $documento === '',
                'UF' => $uf === '',
            ])));

            return new RespostaProvider('fatal', 422, ['_faltando' => $faltando],
                "A Pesquisa Prévia não chegou a ser pedida ao ONR: faltou {$faltando}. "
                .'Nenhum emolumento foi gasto e o valor volta para o seu saldo.',
                billable: false, price: 0.0);
        }

        $consulta = new PesquisaPreviaConsulta(
            cpfCnpj: $documento,
            uf: $uf,
            nomePessoa: $params['nome'] ?? null,
            nomeRequerente: $params['nome_requerente'] ?? null,
            // 🔴 A finalidade vem do ALVO e atravessa até o cartório. Enquanto esta linha não
            // existia, o DTO caía no default 2 e as opções 1 e 3 publicadas pela API eram trocadas
            // em silêncio — o cliente declarava uma coisa ao cartório e outra saía no protocolo.
            // A fonte já normaliza (fora de 1..3 vira padrão, e o 3 só passa explícito).
            finalidade: (int) ($params['finalidade'] ?? 2),
        );

        // 🔴 ENFILEIRA e devolve. Não protocola aqui, e isso não é preguiça: a sessão do portal é
        // única por conta e um pedido leva ~1 min. Segurar o worker do motor até o ONR responder
        // seria trocar throughput por nada — e, com dois clientes ao mesmo tempo, atropelar a
        // sessão no meio de um ato pago. A idempotência do serviço garante que reenfileirar não
        // vira segundo emolumento.
        $pedido = $this->servico->enfileirar(
            $user, $consulta,
            $params['referencia_tipo'] ?? null,
            $params['referencia_id'] ?? null,
            // O lote que está rodando esta fonte: o débito acontece em outro job, sem contexto.
            app(\App\Services\Provedores\RegistroCustoProvedor::class)->loteAtual(),
        );

        // Já resolvido (idempotência devolveu uma linha antiga): responde o que ela sabe.
        return $this->respostaDoPedido($pedido);
    }

    /**
     * Repergunta o desfecho SEM tocar na origem: lê a linha que a fila do RPA mantém.
     *
     * 🔴 É o que sustenta a espera de tela de `FonteEsperaCurta`. Nenhuma chamada ao PNB acontece
     * aqui — reconferir protocolando transformaria uma espera de 3 minutos em dezenas de
     * emolumentos.
     */
    public function reconferir(array $raw): ?RespostaProvider
    {
        $pedido = PesquisaPreviaPedido::find($raw['pedido_id'] ?? null);

        return $pedido === null ? null : $this->respostaDoPedido($pedido->refresh());
    }

    public function desistir(array $raw): ?RespostaProvider
    {
        $pedido = PesquisaPreviaPedido::find($raw['pedido_id'] ?? null);

        return $pedido === null || $this->servico->desistir($pedido) ? null : $this->respostaDoPedido($pedido->refresh());
    }

    private function respostaDoPedido(PesquisaPreviaPedido $pedido): RespostaProvider
    {
        return match ($pedido->estado) {
            PesquisaPreviaPedido::RESPONDIDO, PesquisaPreviaPedido::VAZIO => new RespostaProvider(
                'sucesso', 200, (array) ($pedido->resultado ?? []), null,
                billable: true, price: (float) ($pedido->valor_pago ?? 0),
            ),

            // 🔴 Dinheiro fora sem serviço: `fatal` porque retry paga de novo. O cliente é estornado
            // (`fatal` é falha estornável) e o caso vai para a reconciliação e o chamado.
            PesquisaPreviaPedido::DIVERGENTE => new RespostaProvider(
                'fatal', 502, ['pedido_id' => $pedido->id, 'protocolo' => $pedido->protocolo],
                'O ONR debitou o emolumento e não confirmou o pedido. Registrado para reconciliação, não repita.',
                billable: true, price: (float) ($pedido->valor_orcado ?? 0),
            ),

            // Encerrado sem ir ao portal (duplicata, desistência): responde NA HORA, com o motivo.
            // Até 07/12/2026 caía no `default` como `retry`, e a tela esperava os 180 s inteiros
            // para devolver com a mensagem genérica "refaça a busca" (Caio, lotes 1262-1264).
            PesquisaPreviaPedido::FALHA => $this->falha($pedido),

            // Aceito e em processamento. `retry` faz o motor conferir de novo em vez de encerrar —
            // e o cliente não é cobrado por resposta que ainda não chegou.
            //
            // `tocou_origem` é o que separa os dois desfechos quando a espera de tela estoura:
            // pedido PAGO no ONR vira acompanhamento (o emolumento já saiu, entregamos depois);
            // pedido ainda na fila interna vira falha estornável (nada foi comprado).
            default => new RespostaProvider(
                'retry', 202,
                [
                    'pedido_id' => $pedido->id,
                    'protocolo' => $pedido->protocolo,
                    'estado' => $pedido->estado,
                    'tocou_origem' => $pedido->tocouOPortal(),
                    // 🔴 Só ESPERANDO A VEZ na fila da conta (nunca rodou, nada recusou). A espera de
                    // tela não devolve este: ele sai quando os pedidos à frente terminarem, e o card
                    // vira acompanhamento. Sem isto, quatro UFs pedidas juntas faziam a última
                    // estourar os 180 s só por esperar as outras, e voltar como erro.
                    // Esperando crédito NOSSO no ONR também é só esperar a vez (EsperaCaixaOnr, 11/12/2026):
                    // o card vira acompanhamento e a entrega tardia devolve no prazo de 24 h. Pedido de
                    // relatório (`consulta_lote`) fica de fora: o relatório monta o PDF sem esperar a prévia.
                    'na_fila' => $pedido->estado === PesquisaPreviaPedido::ENFILEIRADO
                        && ((int) $pedido->tentativas === 0 || self::esperandoCaixa($pedido)),
                    'pago_em' => $pedido->pago_em?->toIso8601String(),
                    'criado_em' => $pedido->created_at?->toIso8601String(),
                    'valor_orcado' => (float) ($pedido->valor_orcado ?? 0),
                ],
                'Pedido aceito e na fila do ONR. O resultado sai em cerca de um minuto após o protocolo.',
                billable: false, price: 0.0,
            ),
        };
    }

    /**
     * Pedido que acabou sem tocar o portal: nenhum emolumento saiu, o valor volta ao cliente.
     *
     * A mensagem é do CLIENTE e não leva o protocolo que bloqueou: ele pode ser de outra conta, e
     * dizer o número contaria a um cliente que outro pesquisou o mesmo documento.
     */
    public static function esperandoCaixa(PesquisaPreviaPedido $pedido): bool
    {
        return $pedido->estado === PesquisaPreviaPedido::ENFILEIRADO && $pedido->protocolo === null
            && in_array((((array) ($pedido->erro ?? []))['codigo'] ?? null), ['SEM_SALDO', 'SALDO_ILEGIVEL'], true)
            && $pedido->referencia_tipo !== 'consulta_lote'
            && \App\Services\Consultas\Cartorio\EsperaCaixaOnr::horas() > 0;
    }

    private function falha(PesquisaPreviaPedido $pedido): RespostaProvider
    {
        $codigo = (string) (((array) ($pedido->erro ?? []))['codigo'] ?? '');

        return new RespostaProvider(
            'fatal', 409,
            ['pedido_id' => $pedido->id, 'codigo' => $codigo, 'tocou_origem' => false],
            self::mensagemFalha($codigo),
            billable: false, price: 0.0,
            // Quem recusou fomos nós, lendo a origem: não é queda da fonte e não vota no breaker.
            origemRespondeu: true,
            semRetentativa: true,
        );
    }

    /** Texto lido na tela, na API e no e-mail: por isso mora num lugar só. */
    public static function mensagemFalha(?string $codigo): string
    {
        return $codigo === 'DUPLICATA_NA_ORIGEM'
            ? 'Já existe uma Pesquisa Prévia deste documento neste estado, feita nos últimos dias. '
                .'Para não pagar o emolumento do cartório duas vezes, o pedido não foi refeito, e o '
                .'valor volta integralmente para o seu saldo.'
            : 'A Pesquisa Prévia não chegou a ser pedida ao serviço de registro de imóveis, e o valor '
                .'volta integralmente para o seu saldo. Pode refazer a busca.';
    }
}
