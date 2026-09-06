<?php

namespace App\Services\Consultas\PortalTransparencia;

use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Log;

/**
 * O comprovante OFICIAL das fontes de sanção da CGU: a página de detalhe do portal, impressa.
 *
 * 🔴 **Por que existe.** Quando estas fontes rodavam pela revenda, o cliente recebia o
 * `site_receipt` da InfoSimples — a página do Portal da Transparência. Ao migrar para a API oficial
 * o dado melhorou e o PAPEL piorou: o comprovante virou um PDF autorado por nós. Aqui a peça do
 * órgão volta, agora pela nossa própria mão e sem pagar a revenda.
 *
 * 🔴 **Só no desfecho POSITIVO, e é decisão, não limitação.** A página de detalhe existe porque a
 * sanção existe; não há, no portal, tela que afirme "este CPF não está no CEAF" — o cadastro
 * publica o CPF MASCARADO, então nem a busca por documento é possível ali. Imprimir uma busca por
 * NOME que voltou vazia afirmaria sobre o alvo uma coisa que a origem não afirmou. No negativo
 * continua valendo o comprovante sintético, que traz a URL e o SHA-256 da chamada de API — essa,
 * sim, feita pelo CPF inteiro.
 *
 * 🔴 **Best-effort do começo ao fim.** A consulta já foi respondida e paga; WAF, portal fora do ar
 * ou contêiner de RPA ocupado devolvem `null` e a fonte fica com o comprovante sintético. Nunca
 * lança, nunca muda veredito.
 */
class ComprovanteOficialCgu
{
    public function __construct(
        private ?PortalSancaoLocalizador $localizador = null,
        private ?PortalWafToken $waf = null,
        private ?RpaClient $rpa = null,
    ) {}

    /**
     * Caminho do PDF no volume compartilhado (relativo a `storage/app`, começando em `rpa/`), ou
     * `null` quando não deu para trazer a peça.
     *
     * @param  string  $cadastro  chave de `PortalSancaoLocalizador::CADASTRO` (ex.: `ceaf`)
     * @param  list<string>  $nomes  nomes dos sancionados, como a API os publicou
     * @param  string  $documento  CPF/CNPJ INTEIRO do alvo (só dígitos)
     */
    public function paraSancao(string $cadastro, array $nomes, string $documento, string $rotulo): ?string
    {
        if (! config('consultas.providers.portal_transparencia.comprovante_oficial', false)) {
            return null;
        }

        $nomes = array_values(array_unique(array_filter(array_map('trim', $nomes))));

        if ($nomes === [] || $documento === '') {
            return null;
        }

        try {
            // Um alvo pode ter mais de uma punição, e cada uma tem sua página. O comprovante traz a
            // PRIMEIRA que o portal confirma — a tabela do resultado (e o comprovante sintético,
            // quando sai) continua listando todas. Imprimir N páginas seria N navegações pagas em
            // tempo de worker por um ganho marginal.
            foreach (array_slice($nomes, 0, 3) as $nome) {
                $url = $this->localizador()->detalhe($cadastro, $nome, $documento);

                if ($url === null) {
                    continue;
                }

                $token = $this->waf()->token();

                if ($token === null) {
                    return null;
                }

                $resposta = $this->rpa()->portalTransparenciaImprimir($url, $token, $rotulo);
                $arquivo = trim((string) ($resposta['arquivo'] ?? ''));

                if ($arquivo !== '') {
                    return $arquivo;
                }

                // `409 CAPTCHA_VISIVEL` = o token venceu entre a busca e a impressão. Uma segunda
                // rodada com token novo; mais que isso vira insistência contra um WAF.
                if (($resposta['codigo'] ?? null) === 'CAPTCHA_VISIVEL') {
                    $novo = $this->waf()->renovar();

                    if ($novo !== null) {
                        $arquivo = trim((string) ($this->rpa()->portalTransparenciaImprimir($url, $novo, $rotulo)['arquivo'] ?? ''));

                        if ($arquivo !== '') {
                            return $arquivo;
                        }
                    }
                }

                Log::warning('portal da transparência: impressão não devolveu arquivo', [
                    'cadastro' => $cadastro,
                    'codigo' => $resposta['codigo'] ?? null,
                ]);

                return null;
            }
        } catch (\Throwable $e) {
            Log::warning('portal da transparência: comprovante oficial falhou', [
                'cadastro' => $cadastro,
                'erro' => $e->getMessage(),
            ]);
        }

        return null;
    }

    private function localizador(): PortalSancaoLocalizador
    {
        return $this->localizador ??= app(PortalSancaoLocalizador::class);
    }

    private function waf(): PortalWafToken
    {
        return $this->waf ??= app(PortalWafToken::class);
    }

    private function rpa(): RpaClient
    {
        return $this->rpa ??= app(RpaClient::class);
    }
}
