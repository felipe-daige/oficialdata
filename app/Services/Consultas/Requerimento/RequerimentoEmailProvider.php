<?php

namespace App\Services\Consultas\Requerimento;

use App\Mail\RequerimentoCertidao;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Provider das fontes cuja ETAPA 1 é um **requerimento enviado por e-mail** a uma origem que não
 * tem porta automática nenhuma — nem API, nem portal, nem revenda.
 *
 * 🔴 **É o meio-termo entre o `InfoSimplesProvider` e o `AtendimentoAssistidoProvider`.** O
 * assistido aceita o pedido e espera um HUMANO protocolar; este protocola sozinho, porque o
 * protocolo é literalmente "mandar um e-mail com um anexo". A entrega continua sendo por e-mail e
 * continua sendo o `CertidaoEmailIngestor` quem a reconhece — o que muda é que ninguém precisa
 * abrir a fila para o pedido sair.
 *
 * Caso que o trouxe: **Certidão de Distribuição Criminal de 2ª Instância do TJSP** (A50/A116). O
 * tribunal publica um `.doc`, pede que se envie preenchido a `certidao2instancia@tjsp.jus.br` e
 * responde em 5 dias úteis, **sem custas**.
 *
 * 🔴 **Falha de envio é `retry`, nunca `sucesso`.** Um "sucesso" sem e-mail enviado faz o motor
 * abrir um `CertidaoPedido` de uma certidão que ninguém requereu: o cliente paga, espera o prazo
 * inteiro e é estornado no fim — o pior desfecho possível, porque consome o tempo dele antes de
 * devolver o dinheiro. Falhar na hora é de graça e o job tenta de novo.
 *
 * ⚠️ **Não é faturável.** Não houve chamada a provedor: marcar `billable` poria uma despesa
 * inexistente no consumo e na margem da fonte. O que o cliente paga é o serviço de requerer,
 * acompanhar e arquivar — e isso vive no preço da fonte.
 */
class RequerimentoEmailProvider implements ConsultaProvider
{
    /**
     * Slug → como aquele requerimento é montado e para onde vai.
     *
     * 🔴 O destino mora AQUI, e não no payload: e-mail de origem lido de parâmetro é um pedido em
     * nome do cliente saindo para um endereço que alguém digitou. Slug desconhecido é `fatal`.
     */
    private const REQUERIMENTOS = [
        'tribunal/tjsp/certidao-criminal-2grau-requerimento' => [
            'destino' => 'certidao2instancia@tjsp.jus.br',
            'montador' => RequerimentoTjspCriminal2g::class,
            'assunto' => 'Requerimento de Certidão de Distribuição Criminal de Segunda Instância',
            'corpo' => "Excelentíssimo(a) Senhor(a),\n\n"
                .'Segue em anexo requerimento de Certidão de Distribuição Criminal de Segunda '
                .'Instância, para expedição gratuita na forma das Normas de Serviço da Corregedoria '
                .'Geral da Justiça (TOMO I, Capítulo V, Seção V, art. 935) e do Provimento nº '
                ."2356/2016 do Conselho Superior da Magistratura.\n\n"
                .'O endereço para entrega da certidão consta do próprio requerimento e é o mesmo '
                ."deste Responder.\n\n"
                .'Respeitosamente.',
        ],
    ];

    public function nome(): string
    {
        return 'requerimento_email';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $receita = self::REQUERIMENTOS[$slug] ?? null;
        if ($receita === null) {
            return new RespostaProvider(
                'fatal', 0, [], "Requerimento não configurado para o serviço {$slug}.",
                billable: false, price: 0.0,
            );
        }

        $responderPara = trim((string) ($params['email_envio'] ?? ''));

        try {
            /** @var RequerimentoTjspCriminal2g $montador */
            $montador = app($receita['montador']);

            Mail::to($receita['destino'])->send(new RequerimentoCertidao(
                assunto: $receita['assunto'],
                corpo: $receita['corpo'],
                pdf: $montador->pdf($params),
                arquivo: $montador::ARQUIVO,
                responderPara: $responderPara,
            ));
        } catch (\Throwable $e) {
            report($e);

            // Origem indisponível do nosso lado (SMTP fora, PDF que não renderiza): o job repete.
            return new RespostaProvider(
                'retry', 0, [], 'Não foi possível enviar o requerimento agora: '.$e->getMessage(),
                billable: false, price: 0.0,
            );
        }

        return new RespostaProvider(
            'sucesso',
            200,
            ['data' => [[
                // Nosso, não do tribunal: o DEPRO não devolve protocolo na aceitação. Serve de nome
                // do pedido na fila, no card e no e-mail até a certidão chegar.
                'protocolo_interno' => 'RQ-'.strtoupper(Str::ulid()),
                'servico' => $slug,
                'destino' => $receita['destino'],
                // Ecoado para a fonte não depender do memo em processo ao gravar a correlação.
                'email_envio' => $responderPara,
                'enviado_em' => now()->toIso8601String(),
            ]]],
            'Requerimento enviado à origem.',
            billable: false,
            price: 0.0,
        );
    }
}
