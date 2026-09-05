<?php

namespace App\Services\Consultas\Inbox;

use Illuminate\Support\Facades\Log;
use Webklex\PHPIMAP\ClientManager;

/**
 * Espera o código de verificação que o TJMG manda por e-mail, no meio da criação da certidão.
 *
 * Existe porque o RUPE valida o e-mail do solicitante ANTES de gravar a solicitação: manda um
 * código de 5 grupos de 4 dígitos (`2608-2720-4123-0529-8944`) e só o aceita na MESMA sessão JSF —
 * ou seja, dentro do teto da aba que o contêiner deixou aberta.
 *
 * 🔴 **Não usa `ImapInboxReader::naoLidos()`, e não é duplicação.** Aquele leitor MARCA COMO LIDO
 * ao ler o corpo, o que é certo para a ingestão de certidões (cada mensagem é processada uma vez).
 * Aqui seria um bug: um poll consumiria o e-mail na primeira passagem e as seguintes achariam a
 * caixa vazia — foi exatamente o que aconteceu em 2026-08-27 e fez um pedido bem-sucedido parecer
 * perdido. Este leitor varre SEM consumir e sem marcar nada.
 *
 * ⚠️ **Casa pelo código mais recente, não pelo pedido.** O e-mail do TJMG não cita o alvo nem o
 * número da solicitação — só o nome do solicitante, que é sempre o nosso. Com pedidos simultâneos
 * os códigos se confundiriam, e é por isso que a fila do contêiner é serial por conta (`tjmg`) e
 * este método guarda os códigos já usados.
 */
class CodigoVerificacaoTjmg
{
    /** 5 grupos de 4 dígitos, a forma medida em 2026-08-27. */
    private const PADRAO = '/\b\d{4}-\d{4}-\d{4}-\d{4}-\d{4}\b/';

    /** Códigos já entregues nesta execução — nunca devolver o mesmo duas vezes. */
    private array $usados = [];

    /**
     * Devolve o código novo, ou `null` se não chegar dentro do teto.
     *
     * O teto padrão é menor que o da sessão no contêiner (5 min): esperar além disso é esperar por
     * uma aba que já morreu.
     */
    public function esperar(
        ?int $tetoSegundos = null,
        int $intervaloSegundos = 15,
        ?array $anteriores = null,
    ): ?string {
        $teto = $tetoSegundos ?? (int) config('consultas.inbox.tjmg.espera_segundos', 240);
        $limite = microtime(true) + $teto;

        // A fotografia ideal é tirada pelo chamador ANTES de pedir o código. O fallback mantém
        // compatibilidade com usos manuais, mas não protege contra entrega instantânea do TJMG.
        $anteriores ??= $this->codigos();

        while (microtime(true) < $limite) {
            sleep($intervaloSegundos);

            foreach (array_reverse($this->codigos()) as $codigo) {
                if (! in_array($codigo, $anteriores, true) && ! in_array($codigo, $this->usados, true)) {
                    $this->usados[] = $codigo;

                    return $codigo;
                }
            }
        }

        Log::warning('tjmg: código de verificação não chegou', ['teto_s' => $teto]);

        return null;
    }

    /**
     * Todos os códigos presentes na caixa, na ordem em que estão. Leitura pura — não marca, não
     * apaga, não move.
     *
     * @return list<string>
     */
    public function codigos(): array
    {
        $cfg = (array) config('consultas.inbox.imap', []);

        if (blank($cfg['host'] ?? null) || blank($cfg['username'] ?? null)) {
            return [];
        }

        try {
            $cliente = (new ClientManager)->make([
                'host' => $cfg['host'],
                'port' => (int) ($cfg['port'] ?? 993),
                'encryption' => $cfg['encryption'] ?? 'ssl',
                'validate_cert' => true,
                'username' => $cfg['username'],
                'password' => $cfg['password'] ?? '',
                'protocol' => 'imap',
            ]);

            $cliente->connect();

            $codigos = [];

            foreach ($cliente->getFolder($cfg['pasta'] ?? 'INBOX')->messages()->all()->get() as $msg) {
                $remetente = strtolower((string) ($msg->getFrom()[0]->mail ?? ''));

                if (! str_contains($remetente, 'tjmg.jus.br')) {
                    continue;
                }

                $corpo = strip_tags((string) ($msg->getTextBody() ?: $msg->getHTMLBody()));

                if (preg_match(self::PADRAO, $corpo, $m)) {
                    $codigos[] = $m[0];
                }
            }

            $cliente->disconnect();

            return $codigos;
        } catch (\Throwable $e) {
            Log::warning('tjmg: falha ao ler a caixa do código', ['erro' => $e->getMessage()]);

            return [];
        }
    }
}
