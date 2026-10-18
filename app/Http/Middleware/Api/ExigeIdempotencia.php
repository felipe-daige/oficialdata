<?php

namespace App\Http\Middleware\Api;

use App\Models\Account;
use App\Models\ApiIdempotencia;
use App\Support\Api\RespostaApi;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as RespostaHttp;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Proteção contra repetição em todo endpoint que COBRA — §3.2 de
 * docs/plataforma/api/padrao-de-implementacao.md.
 *
 * CNDT e inteiro teor aceitam ausência do header: HMAC do corpo identifica a repetição na
 * janela, por conta e endpoint. Header explícito continua permitindo um pedido novo.
 * Nas demais APIs a chave é do CLIENTE. A chave natural que o motor já usa
 * ({@see \App\Models\PesquisaPreviaPedido::chaveIdempotencia}) é derivada no servidor e não tem
 * componente de tempo: como guarda de dinheiro dentro de um lote ela está certa e já evitou
 * cobrança dupla, mas como contrato de API ela quebra — o mesmo cliente nunca conseguiria
 * repesquisar o mesmo alvo na mesma UF, nem seis meses depois. Quem sabe se aquilo é retry ou
 * pedido novo é quem chamou.
 *
 * Desenho (o da Stripe, que é o que o mercado copiou):
 *
 * - a linha nasce ANTES da execução, com `corpo` nulo — é o que distingue "em voo" (409) de
 *   "já respondida" (replay);
 * - a resposta é guardada **inclusive quando falha**. Guardar só o sucesso faz o cliente que
 *   tomou `500` retentar e protocolar de novo — o cenário exato que isto existe para impedir;
 * - mesma chave com payload diferente é `422`, nunca pedido novo;
 * - escopo é `(conta, endpoint, chave)`: chave de um cliente nunca alcança pedido de outro;
 * - fora da janela (`api.idempotencia.janela_horas`), é pedido novo.
 *
 * 🔴 Documento pessoal nunca é chave. O caminho natural do cliente é usar o próprio CPF/CNPJ, e
 * aí dado pessoal passa a viajar em header e a ficar em log de acesso — fora do controle dele e
 * do nosso. Recusar é mais barato que documentar.
 */
class ExigeIdempotencia
{
    /** Sem header, estas APIs reaproveitam o mesmo corpo por conta durante a janela. */
    private const CHAVE_AUTOMATICA = ['cndt', 'certidao-inteiro-teor'];

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Account|null $conta */
        $conta = Auth::guard('sanctum')->user();
        if ($conta === null) {
            // Rota mal montada (idempotência sem autenticação antes). Falhar fechado: sem conta
            // não há escopo para a chave, e uma chave global seria a de um cliente barrando a do
            // outro.
            return RespostaApi::erroTransporte(401, 'Não autenticado.', [], $request);
        }

        $header = (string) config('api.idempotencia.header', 'Idempotency-Key');
        $chave = trim((string) $request->header($header, ''));
        $maximo = (int) config('api.idempotencia.maximo_caracteres', 255);
        $hash = $this->hashDoPayload($request);

        if ($chave === '' && in_array($request->route('slug'), self::CHAVE_AUTOMATICA, true)) {
            // HMAC privado: não guarda CPF/CNPJ na chave nem depende de um UUID no cliente.
            // A mesma conta/endpoint/corpo encontra a mesma linha, inclusive após timeout.
            $chave = 'auto:'.hash_hmac('sha256', $hash, (string) config('app.key'));
        }

        if ($chave === '') {
            return RespostaApi::erroTransporte(422, "Cabeçalho `{$header}` obrigatório.", [
                "Este endpoint cobra, e por isso exige `{$header}`.",
                'Use um UUID gerado por você — e o MESMO valor ao repetir a chamada por causa de timeout ou erro.',
                'Nunca use CPF/CNPJ como chave: documento pessoal em header vai parar em log de acesso.',
            ], $request);
        }

        if (mb_strlen($chave) > $maximo) {
            return RespostaApi::erroTransporte(422, "Cabeçalho `{$header}` acima do limite.", [
                "A chave tem no máximo {$maximo} caracteres.",
            ], $request);
        }

        if ($this->pareceDocumento($chave)) {
            return RespostaApi::erroTransporte(422, "Cabeçalho `{$header}` inválido.", [
                'A chave não pode ser um CPF ou CNPJ: documento pessoal em header fica em log de acesso, fora do seu controle e do nosso.',
                'Use um UUID.',
            ], $request);
        }

        $endpoint = $this->endpoint($request);
        $janela = max(1, (int) config('api.idempotencia.janela_horas', 24));

        $registro = ApiIdempotencia::where('account_id', $conta->id)
            ->where('endpoint', $endpoint)
            ->where('chave', $chave)
            ->first();

        // Chave vencida é chave livre: a linha é reaproveitada com o payload novo. Apagar e
        // recriar daria o mesmo resultado com uma corrida a mais.
        if ($registro !== null && $registro->vencida()) {
            $assumiu = ApiIdempotencia::whereKey($registro->id)->where('expira_em', '<', now())->update([
                'payload_hash' => $hash,
                'status_http' => null,
                'corpo' => null,
                'expira_em' => now()->addHours($janela),
            ]);

            if ($assumiu === 1) {
                return $this->executarEGuardar($request, $next, $registro->refresh());
            }
            // Outra requisição renovou primeiro: lê o estado dela, sem executar novamente.
            $registro->refresh();
        }

        if ($registro !== null) {
            if ($registro->payload_hash !== $hash) {
                return RespostaApi::erroTransporte(422, 'Chave de idempotência já usada com outro payload.', [
                    "A chave `{$chave}` já foi usada neste endpoint com um corpo diferente.",
                    'Para um pedido novo, gere uma chave nova. Para repetir o anterior, mande o mesmo corpo.',
                ], $request);
            }

            if (! $registro->respondida()) {
                // A primeira chamada ainda está em voo. Responder qualquer outra coisa faria o
                // cliente achar que pode seguir — e duas execuções da mesma chave é o duplo
                // débito que isto impede.
                return RespostaApi::erroTransporte(409, 'Requisição idêntica em andamento.', [
                    'Uma chamada com esta mesma chave ainda está sendo processada. Tente de novo em alguns segundos.',
                ], $request, ['Retry-After' => '5']);
            }

            return $this->replay($registro);
        }

        try {
            $registro = ApiIdempotencia::create([
                'account_id' => $conta->id,
                'endpoint' => $endpoint,
                'chave' => $chave,
                'payload_hash' => $hash,
                'expira_em' => now()->addHours($janela),
            ]);
        } catch (QueryException) {
            // Duas chamadas simultâneas com a mesma chave: quem perdeu a UNIQUE não executa.
            // É o mesmo desfecho do "em voo" acima — e é por isso que a linha nasce antes.
            return RespostaApi::erroTransporte(409, 'Requisição idêntica em andamento.', [
                'Uma chamada com esta mesma chave chegou ao mesmo tempo. Tente de novo em alguns segundos.',
            ], $request, ['Retry-After' => '5']);
        }

        return $this->executarEGuardar($request, $next, $registro);
    }

    private function executarEGuardar(Request $request, Closure $next, ApiIdempotencia $registro): Response
    {
        /** @var Response $resposta */
        $resposta = $next($request);

        if (! $this->guardavel($resposta)) {
            // Resposta que não é o envelope da API (download, redirect, HTML de erro do
            // framework). Guardar o que não se sabe reproduzir seria pior que não guardar: a
            // chave é liberada e a repetição executa de novo, que é o comportamento honesto.
            $registro->delete();

            return $resposta;
        }

        $registro->forceFill([
            'status_http' => $resposta->getStatusCode(),
            // O CORPO como ele saiu, e não o array decodificado: guardar decodificado e
            // recodificar reordena as chaves e normaliza número (`0.0` vira `0`). O cliente que
            // compara a resposta repetida com a original veria diferença sem execução nenhuma.
            'corpo' => $resposta->getContent(),
        ])->save();

        return $resposta;
    }

    /** Devolve a resposta guardada, byte a byte — inclusive o `request_id` da chamada original. */
    private function replay(ApiIdempotencia $registro): RespostaHttp
    {
        $corpo = (string) $registro->corpo;
        $decodificado = json_decode($corpo, true);

        return new RespostaHttp($corpo, (int) $registro->status_http, [
            'Content-Type' => 'application/json',
            // O id da chamada ORIGINAL, para o chamado de suporte cair na linha certa do log.
            'Request-Id' => is_array($decodificado) ? ($decodificado['header']['request_id'] ?? '') : '',
            // O cliente precisa saber que aquilo é a resposta guardada e não uma execução nova —
            // sem isso, "cobrou de novo?" só se responde olhando o extrato.
            'Idempotent-Replayed' => 'true',
        ]);
    }

    /** Só o envelope da API é reproduzível: ele carrega `code` e nasce do {@see RespostaApi}. */
    private function guardavel(Response $resposta): bool
    {
        if (! $resposta instanceof JsonResponse) {
            return false;
        }

        // 🔴 `429` é "nada aconteceu, tente depois" (teto em andamento, trava de aceitação do ONR).
        // Guardado, ele vira resposta eterna da chave: o cliente obedece o `Retry-After`, repete com
        // a MESMA chave — como manda o contrato — e recebe o 429 de novo até a janela de 24 h vencer.
        if ($resposta->getStatusCode() === 429) {
            return false;
        }

        $dados = $resposta->getData(true);

        return is_array($dados) && array_key_exists('code', $dados);
    }

    /**
     * Impressão do pedido. Entram método, caminho e corpo — o corpo com as chaves ORDENADAS, para
     * que trocar a ordem dos campos não seja lido como payload diferente.
     */
    private function hashDoPayload(Request $request): string
    {
        $corpo = $request->all();
        $this->ordenar($corpo);

        return hash('sha256', implode('|', [
            $request->method(),
            '/'.ltrim($request->path(), '/'),
            json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]));
    }

    /** @param  array<mixed>  $dados */
    private function ordenar(array &$dados): void
    {
        ksort($dados);
        foreach ($dados as &$valor) {
            if (is_array($valor)) {
                $this->ordenar($valor);
            }
        }
    }

    private function endpoint(Request $request): string
    {
        $nome = $request->route()?->getName();

        return mb_substr($nome !== null && $nome !== '' ? $nome : $request->method().' '.$request->path(), 0, 120);
    }

    /** CPF (11) ou CNPJ (14), com ou sem máscara. Só separadores contam como grafia do documento. */
    private function pareceDocumento(string $chave): bool
    {
        $limpo = preg_replace('/[.\-\/\s]/', '', $chave) ?? '';

        return ctype_digit($limpo) && in_array(strlen($limpo), [11, 14], true);
    }
}
