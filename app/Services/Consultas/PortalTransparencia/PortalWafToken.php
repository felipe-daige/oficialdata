<?php

namespace App\Services\Consultas\PortalTransparencia;

use App\Services\Captcha\CapSolver;
use App\Support\Egresso\Egresso;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * O cookie `aws-waf-token` que abre as PÁGINAS do Portal da Transparência.
 *
 * 🔴 **Nada a ver com a API de dados abertos.** Aquela responde a `chave-api-dados` e é por onde o
 * `PortalTransparenciaProvider` traz o dado. Isto aqui é o portal HTML — o mesmo domínio, outra
 * porta — onde vive a página de detalhe da sanção que serve de comprovante. Ela está atrás do
 * **AWS WAF**: `curl` leva `202`/`405` de corpo vazio, e um navegador leva um puzzle visual de
 * imagens. Quem vence é o CapSolver (`AntiAwsWafTask`, ~3-4 s, ~US$ 0,002).
 *
 * O cookie é CARO o bastante para ser reaproveitado e CURTO o bastante para não se confiar nele:
 * dura poucos minutos e tem orçamento de requisições. Por isso o contrato tem duas pontas —
 * `token()` devolve o cache, `renovar()` força um novo — e quem consome trata `202`/`405` como
 * "pegue outro", nunca como resposta da origem.
 *
 * ⚠️ **O proxy é o mesmo dos dois lados.** O token nasce amarrado ao endereço que o resolveu
 * (mesma regra do hCaptcha da JUCER e do Turnstile do TJSP, ver `config/rpa.php`), então quem
 * resolve e quem navega deveriam sair pela mesma saída (ponto `portal_transparencia_waf` em
 * `App\Support\Egresso`). Endereços diferentes dão token bem formado
 * que a origem recusa em silêncio.
 */
class PortalWafToken
{
    private const CHAVE_CACHE = 'portal-transparencia:waf-token';

    /** Página usada como referência do desafio — qualquer uma do domínio serve, o cookie é do host. */
    private const PAGINA = 'https://portaldatransparencia.gov.br/sancoes/consulta';

    public function __construct(private ?CapSolver $solver = null) {}

    /** O cookie em cache, resolvendo um novo se não houver. `null` = não deu para resolver. */
    public function token(): ?string
    {
        $guardado = Cache::get(self::CHAVE_CACHE);

        return is_string($guardado) && $guardado !== '' ? $guardado : $this->renovar();
    }

    /**
     * Descarta o cookie atual e resolve outro. É o caminho do `202`/`405`: o token venceu ou
     * gastou o orçamento, e insistir com ele não muda nada.
     */
    public function renovar(): ?string
    {
        Cache::forget(self::CHAVE_CACHE);

        if (! config('consultas.providers.portal_transparencia.comprovante_oficial', false)) {
            return null;
        }

        $token = $this->solver()->resolverAwsWaf(self::PAGINA, Egresso::para('portal_transparencia_waf')->campos() ?? []);

        if (! is_string($token) || $token === '') {
            Log::warning('portal da transparência: AWS WAF não resolvido');

            return null;
        }

        // Só o SUCESSO entra no cache. Guardar a falha economizaria uma chamada e custaria a
        // janela inteira em que a fonte fica sem comprovante — e `Cache::remember` nem guardaria
        // `null` de qualquer forma.
        Cache::put(
            self::CHAVE_CACHE,
            $token,
            now()->addSeconds(max(60, (int) config('consultas.providers.portal_transparencia.waf_token_ttl', 300))),
        );

        return $token;
    }

    private function solver(): CapSolver
    {
        return $this->solver ??= app(CapSolver::class);
    }
}
