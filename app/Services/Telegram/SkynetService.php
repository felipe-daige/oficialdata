<?php

namespace App\Services\Telegram;

use App\Support\Telegram\ComandoSkynet;
use Illuminate\Support\Facades\Log;

/**
 * Consulta ao bot de terceiro `@Skynet07Robot` como se fosse uma API.
 *
 * Ele preenche o que falta na investigação: busca por CPF, nome, telefone, e-mail e placa —
 * caminhos que as fontes oficiais não abrem. A conversa é texto puro: manda `/comando argumento`,
 * lê a resposta.
 *
 * 🔴 **Cada chamada é uma consulta contada no plano do bot.** Argumento malformado não devolve
 * erro: devolve "não encontrado" DEPOIS de gastar. Por isso a validação acontece antes de sair
 * daqui, de graça — `ComandoSkynet::normalizar()` é a peneira, não um zelo.
 *
 * 🔴 **A resposta NÃO é interpretada aqui, de propósito.** Ainda não medimos o formato de saída de
 * cada comando, e parser escrito por adivinhação é pior que texto cru: ele erra em silêncio. Quem
 * chama recebe o texto como veio; o parser entra quando houver resposta real de cada comando para
 * medir.
 *
 * Desenho e invariantes: docs/plataforma/telegram.md
 */
class SkynetService
{
    /** O identificador do provedor no ledger e no catálogo de mensalidades. */
    private const PROVEDOR = 'skynet';

    public function __construct(private readonly PonteClient $ponte) {}

    /**
     * @param  string|null  $finalidade  Por que esta busca está sendo feita. Obrigatória nos
     *                                   comandos que partem de dado pessoal — ver `exigirFinalidade`.
     * @return array{comando: string, argumento: string, respondeu: bool, texto: string, respostas: array}
     */
    public function consultar(
        ComandoSkynet $comando,
        string $argumento,
        ?string $finalidade = null,
        int $timeout = 45,
    ): array {
        if (! $comando->ativo()) {
            throw new PonteIndisponivel(
                'COMANDO_DESLIGADO',
                "O comando {$comando->rotulo()} está desligado (telegram.skynet.comandos.{$comando->value}).",
            );
        }

        $limpo = $comando->normalizar($argumento);

        if ($limpo === null) {
            throw new PonteIndisponivel(
                'ARGUMENTO_INVALIDO',
                "{$comando->rotulo()}: {$comando->exigencia()} Recusado aqui para não gastar consulta do plano.",
            );
        }

        $this->exigirFinalidade($comando, $finalidade);

        // 🔴 Assinatura vencida trava ANTES do envio. Este caminho (canvas da investigação) não
        // passa pelo `SkynetProvider`, então sem a trava aqui o bloqueio valeria só metade: a
        // vitrine parava e o canvas seguia mandando pergunta para ouvir o aviso de plano.
        $mensalidades = app(\App\Services\Provedores\MensalidadeProvedorService::class);

        if ($mensalidades->bloqueado(self::PROVEDOR)) {
            throw new PonteIndisponivel('PLANO_EXPIRADO', $mensalidades->mensagemAoCliente(self::PROVEDOR));
        }

        // 🔴 Captcha pendente trava aqui também, pelo mesmo motivo da trava de mensalidade acima.
        $verificacao = app(VerificacaoSkynet::class);

        if ($verificacao->pendente()) {
            throw new PonteIndisponivel('VERIFICACAO_PENDENTE', $verificacao->mensagemAoCliente());
        }

        $r = $this->ponte->perguntar("{$comando->comando()} {$limpo}", null, $timeout);

        // Trilha: quem buscou o quê e por quê. Vale para o comando pessoal tanto quanto o registro
        // que o safeguard de fonte sensível já grava em `consulta_lotes` — a diferença é que aqui
        // ainda não há lote, então o log é o único lugar onde isto fica.
        Log::info('skynet: consulta', [
            'comando' => $comando->value,
            'argumento' => $this->mascarar($comando, $limpo),
            'ator_id' => auth()->id(),
            'finalidade' => $comando->pessoal() ? $finalidade : null,
            'respondeu' => $r['respondeu'] ?? false,
        ]);

        $texto = $this->textoDasRespostas($r['respostas'] ?? []);

        // O bot responde o vencimento da NOSSA assinatura com a mesma cara de uma ficha. Quem
        // descobre primeiro trava para todos — inclusive para as consultas da vitrine, que passam
        // pelo `SkynetProvider` e leem o mesmo flag.
        if ($texto !== '' && \App\Support\Telegram\RespostaSkynet::planoExpirado($texto)) {
            app(\App\Services\Provedores\MensalidadeProvedorService::class)
                ->registrarExpiracao(self::PROVEDOR, mb_substr($texto, 0, 300));

            throw new PonteIndisponivel(
                'PLANO_EXPIRADO',
                app(\App\Services\Provedores\MensalidadeProvedorService::class)->mensagemAoCliente(self::PROVEDOR),
            );
        }

        if ($texto !== '' && \App\Support\Telegram\RespostaSkynet::pediuVerificacao($comando->comando(), $texto)) {
            $verificacao->registrar($texto, $r['respostas'] ?? []);

            throw new PonteIndisponivel('VERIFICACAO_PENDENTE', $verificacao->mensagemAoCliente());
        }

        return [
            'comando' => $comando->value,
            'argumento' => $limpo,
            'respondeu' => (bool) ($r['respondeu'] ?? false),
            'texto' => $texto,
            'respostas' => $r['respostas'] ?? [],
        ];
    }

    /** Texto da mensagem + conteúdo de eventual `.txt` entregue pelo bot. */
    private function textoDasRespostas(array $respostas): string
    {
        $partes = [];

        foreach ($respostas as $resposta) {
            if (filled($resposta['texto'] ?? null)) {
                $partes[] = trim((string) $resposta['texto']);
            }

            if (filled($resposta['arquivo']['conteudo'] ?? null)) {
                $partes[] = trim((string) $resposta['arquivo']['conteudo']);
            }
        }

        return trim(implode("\n\n", $partes));
    }

    /**
     * Safeguard LGPD, no mesmo formato das fontes sensíveis do vertical advocacia: antes de buscar
     * dado de gente a partir de dado de gente, quem busca declara para quê, e isso fica registrado.
     *
     * Vale para CPF, nome, telefone, e-mail e placa — não para CNPJ, porque pessoa jurídica não é
     * titular de dado pessoal.
     */
    private function exigirFinalidade(ComandoSkynet $comando, ?string $finalidade): void
    {
        if (! $comando->pessoal() || ! config('telegram.skynet.exigir_finalidade', true)) {
            return;
        }

        $minimo = (int) config('advocacia.sensivel.finalidade_min', 10);

        if (mb_strlen(trim((string) $finalidade)) < $minimo) {
            throw new PonteIndisponivel(
                'FINALIDADE_AUSENTE',
                "{$comando->rotulo()} parte de dado pessoal: declare a finalidade (mínimo {$minimo} caracteres) antes de consultar.",
            );
        }
    }

    /** O log não pode virar o banco de dados que a busca foi consultar. */
    private function mascarar(ComandoSkynet $comando, string $valor): string
    {
        return match ($comando) {
            ComandoSkynet::Cpf => substr($valor, 0, 3).'*****'.substr($valor, -2),
            ComandoSkynet::Telefone => substr($valor, 0, 2).'*****'.substr($valor, -2),
            ComandoSkynet::Email => substr($valor, 0, 2).'***@'.(explode('@', $valor, 2)[1] ?? ''),
            ComandoSkynet::Nome => mb_substr($valor, 0, 3).'…',
            default => $valor,
        };
    }
}
