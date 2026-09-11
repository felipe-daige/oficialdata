<?php

namespace App\Services\Consultas\Assistido;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use Illuminate\Support\Str;

/**
 * Provider das fontes cuja ETAPA 1 é HUMANA: não existe endpoint para chamar, e quem protocola é a
 * nossa equipe. Ele não sai para a rede — aceita o pedido, devolve um protocolo interno e deixa o
 * resto do motor rodar exatamente como roda para qualquer fonte assíncrona.
 *
 * 🔴 Por que um PROVIDER, e não um ramo especial no job: o `ProcessarConsultaJob` já sabe tratar
 * "etapa 1 aceita, documento vem depois" — cria o `CertidaoPedido`, agenda, cobra, estorna no
 * timeout, notifica quando chega. Um `if` de "fonte manual" no meio dele duplicaria essa máquina e
 * as duas cópias divergiriam no primeiro estorno. Aqui a fonte manual é só mais um provider.
 *
 * **Para o cliente não há diferença nenhuma das demais fontes** — mesma vitrine, mesmo carrinho,
 * mesmo card com previsão de entrega, mesmo aviso quando o documento fica pronto. É a decisão do
 * dono do produto (2026-08-30) e o motivo de o atendimento assistido existir: a praticidade é o
 * que se vende quando a origem não tem porta automática.
 *
 * Caso que o trouxe: Certidão de Regularidade Florestal do IEF/MG, que só sai por requerimento
 * protocolado no SEI com análise humana (Portaria IEF 114/2017, até 30 dias do pagamento do DAE).
 * Reconhecimento e paredes medidas em `docs/verticais/utam.md` §F6b.
 */
class AtendimentoAssistidoProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'assistido';
    }

    /**
     * Aceita o pedido. O `slug` identifica o serviço para a fila do operador.
     *
     * ⚠️ Os `params` NÃO são ecoados aqui de propósito: o `mapearSucesso` de cada fonte monta o
     * bloco do zero e descartaria o eco, deixando código morto com comentário confiante. Quem leva
     * os campos até a fila é o `CertidaoPedidoService`, que os pede à própria FONTE
     * (`camposOperador()` + `params()`) na hora de criar o pedido.
     *
     * O protocolo interno é nosso, não da origem: até o operador protocolar de verdade, é ele que
     * dá nome ao pedido na fila, no card do cliente e no e-mail. Quando o número oficial existir, o
     * operador o registra e ele passa a valer — ver `AtendimentoAssistidoService::protocolar()`.
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        return new RespostaProvider(
            'sucesso',
            200,
            ['data' => [[
                'protocolo_interno' => 'AS-'.strtoupper(Str::ulid()),
                'servico' => $slug,
                'recebido_em' => now()->toIso8601String(),
            ]]],
            'Pedido recebido para atendimento.',
            // 🔴 NÃO é faturável pelo provedor: não houve chamada externa. Marcar `true` poria uma
            // despesa que não existe no consumo e na margem da fonte. O que o cliente paga é o
            // serviço, e isso vive no preço da fonte.
            billable: false,
            price: 0.0,
        );
    }
}
