<?php

namespace App\Services\Telegram;

use App\Models\User;
use App\Notifications\VerificacaoSkynetAdmin;
use App\Services\Consultas\Saude\FonteSaudeService;
use App\Services\Provedores\MensalidadeProvedorService;
use App\Support\Telegram\RespostaSkynet;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Captcha anti-flood do `@Skynet07Robot`: travar, avisar e liberar.
 *
 * 🔴 **Por que existe (13/11/2026).** Dez perguntas em 56 s (dentro do teto da ponte, 10/min)
 * fizeram o bot responder "Muitas consultas em pouco tempo. Resolva o captcha para continuar" no
 * lugar da ficha. A plataforma leu isso como "fora do formato", estornou e seguiu perguntando, e
 * cada pergunta nova só renovava o desafio. Quem resolve é GENTE, no app do Telegram da conta da
 * ponte. Robô não resolve: decisão do Felipe, e automatizar o captcha de terceiro está fora.
 *
 * Mesma forma da {@see MensalidadeProvedorService}:
 * 1. **Travar** na primeira resposta de captcha. Nenhuma pergunta sai até liberar, e as fontes do
 *    provedor saem da venda com o prefixo {@see FonteSaudeService::MOTIVO_VERIFICACAO}.
 * 2. **Avisar** uma vez, por e-mail e pelo Telegram de plantão (Bot API, caminho independente da
 *    ponte).
 * 3. **Liberar** sozinho quando o chat mostra que o captcha foi resolvido. A leitura do histórico
 *    não envia mensagem nem gasta consulta. Há também liberação manual pelo comando.
 *
 * Sinal de resolvido, medido em 13/11/2026: o bot APAGA a mensagem do desafio quando o captcha é
 * resolvido. O desafio que só expirou continua no chat. Por isso o vigia guarda o id de cada
 * desafio com botões e libera quando um deles some. O segundo sinal é o bot voltar a responder
 * normalmente a uma mensagem nossa (a pessoa consultou pelo app depois de resolver).
 */
class VerificacaoSkynet
{
    public const PROVEDOR = 'skynet';

    private const CHAVE = 'skynet:verificacao-pendente';

    /** Mensagens lidas do histórico a cada volta do vigia. Leitura não conta no teto da ponte. */
    private const JANELA = 30;

    public function __construct(
        private readonly PonteClient $ponte,
        private readonly FonteSaudeService $saude,
        private readonly MensalidadeProvedorService $mensalidades,
    ) {}

    public function pendente(): bool
    {
        return $this->situacao() !== null;
    }

    /** @return array{em: string, evidencia: string, ultimo_id: int, captchas: list<int>}|null */
    public function situacao(): ?array
    {
        $estado = Cache::get(self::CHAVE);

        return is_array($estado) ? $estado : null;
    }

    /**
     * O bot pediu captcha. Trava, tira as fontes da venda e avisa, **uma vez**.
     *
     * @param  list<array<string, mixed>>  $respostas  As mensagens do bot nesta pergunta.
     * @return bool `true` quando este é o bloqueio novo (foi quem avisou).
     */
    public function registrar(string $texto, array $respostas = []): bool
    {
        $captchas = $this->desafios($respostas);
        $ultimo = max([0, ...array_map(fn ($r) => (int) ($r['id'] ?? 0), $respostas)]);
        $estado = [
            'em' => now()->toIso8601String(),
            'evidencia' => mb_substr($texto, 0, 300),
            'ultimo_id' => $ultimo,
            'captchas' => $captchas,
        ];

        // `add` é atômico no store de banco: dois workers que leem o captcha ao mesmo tempo não
        // mandam dois avisos. A validade longa só existe porque o `add` atômico exige uma.
        if (! Cache::add(self::CHAVE, $estado, now()->addDays(30))) {
            $atual = $this->situacao() ?? $estado;
            $atual['captchas'] = array_values(array_unique([...$atual['captchas'], ...$captchas]));
            $atual['ultimo_id'] = max((int) $atual['ultimo_id'], $ultimo);
            Cache::put(self::CHAVE, $atual, now()->addDays(30));

            return false;
        }

        $fontes = $this->mensalidades->fontesDe(self::PROVEDOR);

        foreach ($fontes as $chave) {
            $this->saude->marcarVerificacaoPendente($chave, 'o bot pediu captcha; volta quando alguém resolver no app do Telegram.');
        }

        Log::warning('skynet: captcha pendente, fontes fora da venda', [
            'fontes' => $fontes,
            'evidencia' => mb_substr($texto, 0, 160),
        ]);

        $this->avisar(VerificacaoSkynetAdmin::PENDENTE, $fontes, $texto);

        return true;
    }

    /**
     * Uma volta do vigia: lê o chat (de graça) e libera se o captcha foi resolvido.
     *
     * @return string|null O motivo da liberação, ou `null` quando segue pendente ou nem estava.
     */
    public function vigiar(): ?string
    {
        $estado = $this->situacao();

        if ($estado === null) {
            return null;
        }

        $mensagens = (array) ($this->ponte->historico(null, self::JANELA)['mensagens'] ?? []);
        $porId = [];

        foreach ($mensagens as $m) {
            $porId[(int) ($m['id'] ?? 0)] = $m;
        }

        unset($porId[0]);

        if ($porId === []) {
            return null;
        }

        $menor = min(array_keys($porId));
        $referencia = (int) $estado['ultimo_id'];

        // Desafio que sumiu do chat = resolvido. Só vale dentro da janela lida: um id mais antigo
        // que a janela não aparece por estar longe, não por ter sido apagado.
        foreach ($estado['captchas'] as $id) {
            if ($id >= $menor && ! isset($porId[$id])) {
                return $this->liberarSePendente('o desafio sumiu do chat (captcha resolvido no app).');
            }
        }

        // O bot voltou a responder normalmente a uma mensagem nossa posterior ao bloqueio.
        $minhas = array_filter($porId, fn ($m, $id) => $id > $referencia && ($m['minha'] ?? false), ARRAY_FILTER_USE_BOTH);

        if ($minhas !== []) {
            $ultimaMinha = max(array_keys($minhas));

            foreach ($porId as $id => $m) {
                $texto = trim((string) ($m['texto'] ?? ''));

                if ($id > $ultimaMinha && ! ($m['minha'] ?? false) && $texto !== ''
                    && ! RespostaSkynet::verificacaoPendente($texto)) {
                    return $this->liberarSePendente('o bot voltou a responder normalmente.');
                }
            }
        }

        // Desafio novo (a pessoa pediu outro pelo app): guarda para ver quando some.
        $novos = $this->desafios(array_values(array_filter($porId, fn ($m, $id) => $id > $referencia, ARRAY_FILTER_USE_BOTH)));

        if (array_diff($novos, $estado['captchas']) !== []) {
            $estado['captchas'] = array_values(array_unique([...$estado['captchas'], ...$novos]));
            Cache::put(self::CHAVE, $estado, now()->addDays(30));
        }

        return null;
    }

    /** Libera e reabre só o que o captcha derrubou. `false` quando não havia trava. */
    public function liberar(string $motivo): bool
    {
        return $this->liberarSePendente($motivo) !== null;
    }

    /** O que o CLIENTE lê quando a consulta esbarra no captcha: sem cobrança, e quando voltar. */
    public function mensagemAoCliente(): string
    {
        return 'A origem pediu uma verificação de segurança e está pausada até a nossa equipe '
            .'resolver. Nenhum valor foi cobrado. Tente novamente mais tarde.';
    }

    private function liberarSePendente(string $motivo): ?string
    {
        if (! $this->pendente()) {
            return null;
        }

        Cache::forget(self::CHAVE);
        $fontes = $this->mensalidades->fontesDe(self::PROVEDOR);

        foreach ($fontes as $chave) {
            $this->saude->reabrirSeDerrubadaPelaVerificacao($chave);
        }

        Log::info('skynet: captcha liberado', ['motivo' => $motivo]);
        $this->avisar(VerificacaoSkynetAdmin::LIBERADA, $fontes, $motivo);

        return $motivo;
    }

    /**
     * Ids das mensagens do bot que são desafio com botões (as que somem quando resolvidas).
     *
     * @param  iterable<array<string, mixed>>  $mensagens
     * @return list<int>
     */
    private function desafios(iterable $mensagens): array
    {
        $ids = [];

        foreach ($mensagens as $m) {
            if (! ($m['minha'] ?? false) && ($m['botoes'] ?? []) !== []
                && RespostaSkynet::verificacaoPendente((string) ($m['texto'] ?? ''))) {
                $ids[] = (int) ($m['id'] ?? 0);
            }
        }

        return array_values(array_filter(array_unique($ids)));
    }

    /** @param list<string> $fontes */
    private function avisar(string $estado, array $fontes, string $detalhe): void
    {
        try {
            $admins = User::where('is_admin', true)->get();

            if ($admins->isNotEmpty()) {
                Notification::send($admins, new VerificacaoSkynetAdmin(
                    estado: $estado,
                    peer: (string) config('telegram.ponte.peer_padrao', '@Skynet07Robot'),
                    fontes: $fontes,
                    detalhe: mb_substr($detalhe, 0, 300),
                ));
            }
        } catch (\Throwable $e) {
            Log::warning('skynet: falha ao avisar admin sobre o captcha', ['erro' => $e->getMessage()]);
        }
    }
}
