<?php

namespace App\Services\Rpa;

use App\Services\Rpa\Contracts\PesquisaPreviaProvider;
use App\Services\Rpa\Dto\OcorrenciaPesquisaPrevia;
use App\Services\Rpa\Dto\PesquisaPreviaConsulta;
use App\Services\Rpa\Dto\PesquisaPreviaResultado;
use Illuminate\Support\Facades\Log;

/**
 * F2 — a Pesquisa Prévia pela API do PNB, atrás do contrato do Web Service oficial.
 *
 * É **uma** implementação de {@see PesquisaPreviaProvider}. Quando o convênio do Web Service sair, a
 * outra implementação chama `ConsultaPesquisaPrevia_v4` direto e devolve o MESMO DTO — por isso
 * nenhum JSON do PNB atravessa daqui para cima.
 *
 * O contrato da API foi medido pago em 2026-08-19 (docs/provedores/onr/onr-ridigital.md §2.5). Os
 * dois pontos que este adapter existe para blindar:
 *
 * 🔴 **Três estados, nunca dois.** `status_pesquisa` + `gerou_ocorrencia` decidem SUCESSO/VAZIO, e
 * qualquer outra coisa é FALHA. Um cartório `indisponivel` que devolve zero é FALHA daquele
 * cartório — nunca "nada consta".
 *
 * 🔴 **Campo não lido é `null`, nunca `0`.** Os monetários não vêm no payload do resultado (vêm do
 * pedido/checkout); aqui ficam `null`, e um `0.00` inventado fecharia a conta do cliente errada.
 */
class RpaPesquisaPreviaAdapter implements PesquisaPreviaProvider
{
    public const CODIGO_BLOQUEADO = 'PROTOCOLO_BLOQUEADO';

    public function __construct(private RpaClient $rpa) {}

    public function origem(): string
    {
        return 'rpa';
    }

    public function disponivel(): bool
    {
        if (! config('rpa.ativo', false) || ! $this->rpa->configurado()) {
            return false;
        }

        return EstadoLeitura::de($this->rpa->saude()['estado'] ?? 'SUCESSO') !== EstadoLeitura::FALHA;
    }

    /**
     * 🔴 PROTOCOLA E PAGA. Só roda com a trava de dinheiro liberada.
     *
     * A criação e o pagamento acontecem no container (que tem a sessão forte); aqui só se despacha
     * e se traduz o retorno. Enquanto `rpa.onr.permitir_protocolo` for `false` — o default — nem
     * chega a chamar o container.
     */
    public function pesquisaPrevia(PesquisaPreviaConsulta $consulta): PesquisaPreviaResultado
    {
        if (! config('rpa.onr.permitir_protocolo', false)) {
            Log::warning('Pesquisa Prévia bloqueada pela trava de dinheiro', ['uf' => $consulta->uf]);

            return PesquisaPreviaResultado::falha(
                self::CODIGO_BLOQUEADO,
                'Protocolar debita emolumento e não tem estorno depois do ato. '
                    .'`rpa.onr.permitir_protocolo` está desligado.',
            );
        }

        if (! $consulta->ufSuportada()) {
            return PesquisaPreviaResultado::falha('UF_SEM_COBERTURA', "A Pesquisa Prévia não alcança {$consulta->uf}.");
        }

        // Sem autorização da produção o robô recusa — ver AutorizacaoAtoPago (20/10/2026). O lote é o
        // que o job marcou no ledger: quem chama aqui sem lote não é pedido de usuário.
        $chave = (string) \Illuminate\Support\Str::uuid();
        $lote = app(\App\Services\Provedores\RegistroCustoProvedor::class)->loteAtual();
        if (! app(AutorizacaoAtoPago::class)->autorizar('pnb-pesquisa', $chave, $lote, null)) {
            return PesquisaPreviaResultado::falha('NAO_AUTORIZADO', 'A pesquisa não tem autorização de um usuário. Nada foi protocolado.');
        }

        return $this->mapearResultado((array) $this->rpa->protocolarPesquisaPrevia($consulta, $chave));
    }

    /**
     * 🔴 O coração do adapter: traduz o payload do PNB no DTO do contrato oficial.
     *
     * Recebe o envelope do container (`{estado, resultado: {...PNB...}}`) OU o `result` do PNB
     * direto — os dois caminhos existem em teste e em produção.
     *
     * @param  array<string, mixed>  $envelope
     */
    public function mapearResultado(array $envelope): PesquisaPreviaResultado
    {
        // Falha declarada pelo container (sessão caiu, captcha, bloqueio): não há o que traduzir.
        if (($envelope['estado'] ?? null) === EstadoLeitura::FALHA->value) {
            return PesquisaPreviaResultado::falha(
                (string) ($envelope['codigo'] ?? 'DESCONHECIDO'),
                $envelope['mensagem'] ?? null,
            );
        }

        $pnb = $envelope['resultado'] ?? $envelope['result'] ?? $envelope;

        $status = (string) ($pnb['status_pesquisa'] ?? '');
        $gerouOcorrencia = $pnb['gerou_ocorrencia'] ?? null;

        // TRÊS ESTADOS: "Respondido" é a única resposta boa da origem; o resto é FALHA (ainda
        // processando, cancelado, erro). E "Respondido" só vira VAZIO com o marcador explícito de
        // que NÃO gerou ocorrência — presumir vazio no silêncio é o defeito caro.
        $estado = match (true) {
            $status !== 'Respondido' => EstadoLeitura::FALHA,
            $gerouOcorrencia === true => EstadoLeitura::SUCESSO,
            $gerouOcorrencia === false => EstadoLeitura::VAZIO,
            default => EstadoLeitura::FALHA,
        };

        $ocorrencias = array_map(
            fn (array $item) => $this->mapearItem($item),
            array_values((array) ($pnb['itens'] ?? [])),
        );

        return new PesquisaPreviaResultado(
            estado: $estado,
            retorno: $status === 'Respondido',
            codigoErro: null,
            erroDescricao: null,
            idPesquisa: $this->texto($pnb['pesquisa_slug'] ?? null),
            protocolo: $this->texto($pnb['protocolo'] ?? null),
            // 🔴 monetários NÃO vêm no resultado — ficam null, jamais 0. Vêm do pedido/checkout.
            vlPesquisa: null,
            vlTaxaAdmin: null,
            vlTaxaIss: null,
            vlTotal: null,
            ocorrencias: $ocorrencias,
            origem: $this->origem(),
        );
    }

    /**
     * Um item do PNB → uma `OcorrenciaPesquisaPrevia`.
     *
     * 🔴 `indisponivel: true` é o cartório fora do ar. O zero dele NÃO é "não tem" — é "não deu para
     * olhar". Vira `qtdeOcorrencias = null`, que o DTO lê como FALHA. É exatamente a cobertura
     * medida por cartório substituindo a promessa no vazio.
     *
     * @param  array<string, mixed>  $item
     */
    private function mapearItem(array $item): OcorrenciaPesquisaPrevia
    {
        $indisponivel = (bool) ($item['indisponivel'] ?? false);
        $temOcorrencia = $item['gerou_ocorrencias'] ?? null;

        $qtde = match (true) {
            $indisponivel => null,              // cartório fora do ar → FALHA, nunca zero
            $temOcorrencia === true => 1,
            $temOcorrencia === false => 0,
            default => null,
        };

        return new OcorrenciaPesquisaPrevia(
            // O CNS é o identificador canônico da serventia — é o que o `matric/pedido` consome
            // depois para puxar a matrícula. Guardar como idCartorio mantém o DTO alinhado ao WS.
            idCartorio: isset($item['cns']) && $item['cns'] !== '' ? (int) $item['cns'] : null,
            nomeCartorio: $this->texto($item['cartorio'] ?? null),
            matricula: $this->texto($item['matricula'] ?? null),
            // `acervo_incompleto` é a medida de cobertura daquele cartório — o análogo do
            // `UltimaAtualizacao` do WS. Não é data, mas é a mesma informação: quão confiável é o zero.
            ultimaAtualizacao: ($item['acervo_incompleto'] ?? false) ? 'acervo_incompleto' : null,
            qtdeOcorrencias: $qtde,
        );
    }

    private function texto(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }

        $limpo = trim((string) $v);

        return $limpo === '' ? null : $limpo;
    }
}
