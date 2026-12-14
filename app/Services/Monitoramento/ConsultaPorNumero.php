<?php

namespace App\Services\Monitoramento;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\ThrottleProvider;

/**
 * Uma chamada à origem de um processo, pelo número (ou pelo documento), sem tocar no acervo. Saiu de
 * `VarreduraProcessos` em 14/12/2026 sem mudar comportamento, para o relatório do imóvel ler o processo
 * da penhora pelo mesmo caminho (throttle, provider por fonte, custo no ledger) sem monitorar nem cobrar.
 */
final class ConsultaPorNumero
{
    public function __construct(
        private ConsultaProvider $provider,
        private ThrottleProvider $throttle,
        // Resolve o provider POR FONTE. Ver `providerDe()`: sem isto a varredura chama o
        // InfoSimples para toda fonte, inclusive as gratuitas que o roteador escolheu.
        private ProviderResolver $providers = new ProviderResolver,
    ) {}

    /** @param array{documento: ?string, processo: ?string, grau?: ?int, eproc_chave?: ?string, sistema?: ?string} $alvo */
    public function consultar(FonteProcessual $fonte, array $alvo, ?string &$status = null): ?array
    {
        // Uma exceção não pode herdar o "não encontrado" da tentativa anterior.
        $status = null;
        $entrada = array_filter([
            'tipo_pessoa' => strlen((string) $alvo['documento']) === 11 ? 'PF' : 'PJ',
            'documento' => $alvo['documento'],
            'cpf' => strlen((string) $alvo['documento']) === 11 ? $alvo['documento'] : null,
            'cnpj' => strlen((string) $alvo['documento']) === 14 ? $alvo['documento'] : null,
            'processo' => $alvo['processo'],
            'grau' => $alvo['grau'] ?? null,
            'eproc_chave' => $alvo['eproc_chave'] ?? null,
            'sistema' => $alvo['sistema'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        try {
            // Throttle do provedor (~1 req/s no InfoSimples). Uma varredura horária dispara uma
            // chamada por GRUPO em sequência; sem esperar, uma carteira com dezenas de partes bate
            // rajada na origem e leva 606/607 — que são BILLABLE (docs/provedores/infosimples/README.md).
            // Todo outro consumidor do provider já faz isso; este era o único que não fazia.
            $this->throttle->aguardar($fonte instanceof Fonte ? $fonte->provider() : 'infosimples');

            $resp = $this->providerDe($fonte)->consultar($fonte->slugPara($entrada), $fonte->params($entrada));

            // Só `sucesso` alimenta o acervo. Erro/indisponível não pode virar "processo sumiu" —
            // a ausência precisa ser silenciosa, nunca alerta.
            $status = $resp->status;

            return $resp->status === 'sucesso' ? $resp->raw : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * O provider que ESTA fonte declara — não o que foi injetado.
     *
     * 🔴 Bug medido em produção em 2026-09-01, na primeira varredura real depois de o e-SAJ
     * gratuito ser ligado. O `ConsultaProvider` injetado vem do binding do `AppServiceProvider`,
     * que é fixo em `'infosimples'`. O `TribunalRouter` escolhia corretamente a fonte gratuita, e
     * o slug dela (`esaj/tjsp/primeiro-grau`) saía pelo provedor PAGO, que respondia
     * `code 602 — O serviço informado na URL não é válido`.
     *
     * O desfecho era `fatal`, `consultar()` devolvia `null`, e a varredura terminava com
     * "0 movimentações novas | 0 alertas". **Falha silenciosa completa**: o processo do cliente
     * ficava parado no acervo enquanto o tribunal andava, e nada na tela nem no comando dizia que
     * a origem nunca tinha sido perguntada.
     *
     * O provider injetado continua servindo à InfoSimples — é por ele que os testes injetam o
     * fake. Fonte de qualquer outro provider é resolvida na hora, pelo `ProviderResolver`, que já
     * devolve tudo envolvido em `ProviderObservado` (breaker, custo e saúde seguem valendo).
     */
    private function providerDe(FonteProcessual $fonte): ConsultaProvider
    {
        $nome = $fonte instanceof Fonte ? $fonte->provider() : 'infosimples';

        // ⚠️ Provider injetado que NÃO se chama `infosimples` é injeção DELIBERADA — o fake dos
        // testes, ou um consumidor que já escolheu. Respeitá-lo é o que impede este desvio de
        // arrastar a suíte para a rede: os testes registram o fake em `ConsultaProvider::class`,
        // e resolver por cima dele faria uma varredura de teste consultar o tribunal DE VERDADE.
        if ($this->provider->nome() !== 'infosimples') {
            return $this->provider;
        }

        return $nome === 'infosimples' ? $this->provider : $this->providers->resolver($nome);
    }
}
