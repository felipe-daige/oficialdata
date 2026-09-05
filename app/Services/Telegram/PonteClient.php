<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Http;

/**
 * Cliente do container `oficialdata-telegram` — a ponte MTProto.
 *
 * Do outro lado desta porta há uma **conta de usuário real** logada, não um bot. É por isso que
 * esta classe é a única porta do Laravel para lá, e é por isso que ela não retenta nada sozinha.
 *
 * 🔴 **Envio é at-most-once.** Um `sendMessage` que estourou o timeout PODE ter chegado — o
 * Telegram já entregou e a resposta é que se perdeu. Retentar duplica a mensagem, e mensagem
 * duplicada é exatamente o sinal de spam que faz uma conta ser limitada. Quem quiser retentar
 * precisa antes RECONCILIAR contra `historico()`: o histórico do próprio Telegram é o livro-razão
 * verdadeiro do que saiu, e vale mais que qualquer tabela nossa, que derrapa.
 *
 * 🔴 **Ritmo não mora aqui.** São 3 workers no Laravel: teto aplicado por quem chama é teto que 3
 * chamadores furam ao mesmo tempo. A fila serial, o espaçamento e os tetos vivem DENTRO da ponte,
 * que é o último portão antes do MTProto. Esta classe só traduz a recusa.
 *
 * Desenho e invariantes: docs/plataforma/telegram.md
 */
class PonteClient
{
    /** Recusas que NÃO se retentam: nenhuma delas melhora tentando de novo, e insistir piora. */
    public const CODIGOS_HUMANOS = [
        'CONGELADA',
        'SESSAO_AUSENTE',
        'SESSAO_INVALIDA',
        'PEER_NAO_PERMITIDO',
    ];

    public function ativa(): bool
    {
        return (bool) config('telegram.ponte.ativa')
            && is_string(config('telegram.ponte.token'))
            && config('telegram.ponte.token') !== '';
    }

    /** @return array<string, mixed> */
    public function saude(): array
    {
        return $this->chamar('get', '/saude');
    }

    /**
     * Manda e segue. Use quando a resposta não importa — aviso, confirmação, "recebi".
     *
     * @return array<string, mixed>
     */
    public function enviar(string $texto, ?string $para = null): array
    {
        return $this->chamar('post', '/enviar', ['para' => $this->peer($para), 'texto' => $texto]);
    }

    /**
     * Manda e espera a resposta — é isto que transforma o bot do outro lado numa API.
     *
     * `respondeu = false` NÃO é erro: comando ignorado, bot mudo ou fora do ar também são
     * respostas. Tratar silêncio como falha faria o chamador retentar um envio que já chegou.
     *
     * @return array<string, mixed>
     */
    public function perguntar(string $texto, ?string $para = null, int $timeout = 30): array
    {
        return $this->chamar('post', '/perguntar', [
            'para' => $this->peer($para),
            'texto' => $texto,
            'timeout' => $timeout,
        ]);
    }

    /** O livro-razão de verdade: o que o Telegram diz que saiu e entrou. */
    public function historico(?string $para = null, int $limite = 20): array
    {
        return $this->chamar('post', '/historico', ['para' => $this->peer($para), 'limite' => $limite]);
    }

    /**
     * Tira do congelamento — ato humano, nunca automático.
     *
     * Congelamento vem de `PEER_FLOOD`, sessão revogada ou flood wait longo: casos em que o
     * Telegram já disse que o problema é o comportamento. Descongelar por temporizador deixaria a
     * trava virar atraso, e o padrão que causou o congelamento voltaria intacto.
     */
    public function descongelar(): array
    {
        return $this->chamar('post', '/descongelar');
    }

    /** Só destino que passou pelas DUAS listas brancas — a daqui e a do container. */
    private function peer(?string $para): string
    {
        $peer = trim((string) ($para ?? config('telegram.ponte.peer_padrao') ?? ''));

        if ($peer === '') {
            throw new PonteIndisponivel('PEER_AUSENTE', 'Nenhum peer informado e PONTE_TELEGRAM_PEER_PADRAO está vazio.');
        }

        $permitidos = array_map(
            fn ($p) => strtolower(ltrim((string) $p, '@')),
            (array) config('telegram.ponte.peers', []),
        );

        if (! in_array(strtolower(ltrim($peer, '@')), $permitidos, true)) {
            throw new PonteIndisponivel('PEER_NAO_PERMITIDO', "\"{$peer}\" não está em PONTE_TELEGRAM_PEERS.");
        }

        return $peer;
    }

    /** @return array<string, mixed> */
    private function chamar(string $metodo, string $rota, array $corpo = []): array
    {
        if (! $this->ativa()) {
            throw new PonteIndisponivel('PONTE_DESLIGADA', 'A ponte MTProto está desligada (PONTE_TELEGRAM_ATIVA).');
        }

        $resposta = Http::withToken((string) config('telegram.ponte.token'))
            ->timeout((int) config('telegram.ponte.timeout', 150))
            ->acceptJson()
            ->{$metodo}(rtrim((string) config('telegram.ponte.base_url'), '/').$rota, $corpo);

        if ($resposta->successful()) {
            return (array) $resposta->json();
        }

        throw new PonteIndisponivel(
            (string) ($resposta->json('erro') ?? 'HTTP_'.$resposta->status()),
            (string) ($resposta->json('mensagem') ?? "A ponte respondeu {$resposta->status()}."),
            (array) $resposta->json(),
        );
    }
}
