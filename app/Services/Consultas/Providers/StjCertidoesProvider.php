<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Stj\CertidaoStjDocumento;
use App\Support\Documento;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Certidão de distribuição do STJ direto no formulário público do tribunal — caminho próprio da
 * `certidao_stj`, que a revenda cobrava a R$ 0,187 médio (30 chamadas de 31/08 a 24/09).
 *
 * Medido em 2026-09-28 do IP de produção (doc: `docs/plataforma/camada-consultas/stj-certidao-direta.md`):
 * **não é RPA.** Um `GET` para os cookies e um `POST` do formulário devolvem o PDF direto
 * (`application/pdf`) em ~0,4 s. Sem captcha — o `recaptcha/api.js` é carregado pela página, mas
 * nenhum widget nem campo o usa —, sem login, e a Cloudflare da frente não desafiou.
 *
 * 🔴 **`parteCPF` e `parteNome` vão no corpo mesmo vazios.** Sem eles o servidor devolve o
 * formulário em branco, sem recado nenhum — idêntico a uma recusa muda. Por isso o corpo aqui é o
 * que o navegador manda, campo a campo, e não o mínimo que "deveria" bastar.
 *
 * 🔴 **O nome é o STJ quem resolve, na Receita.** Nunca mandar o do nosso cadastro: CNPJ que a
 * Receita não acha (DV errado ou inexistente) volta o formulário com o recado num
 * `<input id="idMensagem_0">`, e nunca vira certidão — não há como fabricar um "nada consta".
 */
class StjCertidoesProvider implements ConsultaProvider
{
    private const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36';

    public function nome(): string
    {
        return 'stj_certidoes';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if ($slug !== 'stj-certidoes/emitir') {
            return $this->resposta('fatal', "Slug desconhecido no STJ: {$slug}");
        }

        $documento = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';
        $pf = strlen($documento) === 11;

        if (! $pf && strlen($documento) !== 14) {
            return $this->resposta('fatal', 'Pedido ao STJ sem CPF ou CNPJ válido.');
        }

        $url = rtrim((string) config('consultas.providers.stj_certidoes.url', 'https://processo.stj.jus.br'), '/')
            .'/processo/certidao/emitir';
        $cliente = $this->cliente(new CookieJar, $url);

        // ── 1 · a página, pelos cookies que o POST espera ────────────────────────────────────
        if ($this->chamar(fn () => $cliente->get($url)) === null) {
            return $this->resposta('retry', 'O STJ não respondeu à abertura do formulário de certidão.');
        }

        // ── 2 · o formulário, como o navegador manda ──────────────────────────────────────────
        $envio = $this->chamar(fn () => $cliente->asForm()->post($url, [
            'certidaoTipo' => $pf ? 'pessoafisicaconstanadaconsta' : 'pessoajuridicaconstanadaconsta',
            'classe' => '',
            'num_processo' => '',
            'num_registro' => '',
            'certidaoEleitoralPublicaParteCPF' => '',
            'parteNome' => '',
            'parteCPF' => $pf ? $documento : '',
            'parteCNPJ' => $pf ? '' : $documento,
            'advogado.cpf' => '',
            'certidaoProcessosEmTramite' => 'TRUE',
            'aplicacao' => 'certidao',
            'acao' => 'emitir',
        ]));

        if ($envio === null || $envio->serverError()) {
            return $this->resposta('retry', 'O STJ não respondeu ao pedido de certidão.');
        }

        $corpo = $envio->body();

        if (! str_starts_with($corpo, '%PDF')) {
            return $this->semPdf($corpo);
        }

        $doc = CertidaoStjDocumento::dePdf($corpo);

        return $this->resposta('sucesso', null, [
            'veredito' => $doc->veredito(),
            'certidao_codigo' => $doc->numero(),
            'codigo_seguranca' => $doc->codigoSeguranca(),
            'emissao_data' => $doc->emissao(),
            'quantidade_processos' => $doc->quantidadeProcessos(),
            'processos' => $doc->processos(),
            'segredo_justica' => $doc->segredoDeJustica(),
            'documento_certidao' => $doc->documento(),
            'documento_consultado' => $documento,
            'nome_origem' => $doc->nome(),
            // O PDF sai no corpo do POST, sem URL para buscar depois: vão os bytes, e o motor os arquiva.
            'comprovante_bytes_base64' => base64_encode($corpo),
        ], origemRespondeu: true);
    }

    /**
     * O POST voltou HTML em vez de PDF.
     *
     * Com recado em `idMensagem_*` é a origem FALANDO (a Receita não achou o documento): `fatal`,
     * nada cobrado e sem voto no breaker — documento ruim de um cliente não pode tirar a fonte da
     * venda para a base inteira ([[project-cndt-http-api-stateless]]). Sem recado é formulário
     * mudo: mudança deles ou página intermediária, e aí `retry`.
     */
    private function semPdf(string $html): RespostaProvider
    {
        $utf8 = mb_check_encoding($html, 'UTF-8') ? $html : mb_convert_encoding($html, 'UTF-8', 'ISO-8859-1');

        if (preg_match('/id="idMensagem_\d+"\s+value="([^"]+)"/u', $utf8, $m)) {
            $recado = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            return $this->resposta(
                'fatal',
                "O STJ não emitiu a certidão: \"{$recado}\". O documento sequer chegou a ser pesquisado — "
                    .'isso não diz nada sobre existirem processos. Nada foi cobrado.',
                origemRespondeu: true,
            );
        }

        Log::warning('stj: pedido de certidão devolveu HTML sem PDF e sem recado', ['bytes' => strlen($html)]);

        return $this->resposta('retry', 'O STJ devolveu o formulário sem emitir a certidão e sem explicar o motivo.');
    }

    /** @param  callable(): Response  $chamada */
    private function chamar(callable $chamada): ?Response
    {
        try {
            return $chamada();
        } catch (\Throwable) {
            return null;
        } finally {
            // Pausa entre requisições à origem pública gratuita — é o que mantém a porta aberta.
            usleep(max(0, (int) config('consultas.providers.stj_certidoes.pausa_ms', 400)) * 1000);
        }
    }

    private function cliente(CookieJar $jar, string $url): PendingRequest
    {
        return Http::withHeaders([
            'User-Agent' => self::UA,
            'Accept' => 'text/html,application/xhtml+xml,application/pdf;q=0.9,*/*;q=0.8',
            'Accept-Language' => 'pt-BR,pt;q=0.9',
            'Referer' => $url,
        ])->withOptions(['cookies' => $jar])
            ->timeout((int) config('consultas.providers.stj_certidoes.timeout', 60));
    }

    /** @param  array<string, mixed>  $dados */
    private function resposta(string $status, ?string $mensagem, array $dados = [], ?bool $origemRespondeu = null): RespostaProvider
    {
        return new RespostaProvider(
            $status,
            $status === 'sucesso' ? 200 : 0,
            $dados !== [] ? ['data' => [$dados]] : ['errors' => $mensagem !== null ? [$mensagem] : [], 'data' => []],
            $mensagem,
            billable: false,
            price: 0.0,
            origemRespondeu: $origemRespondeu,
        );
    }
}
