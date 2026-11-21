<?php

namespace App\Services\Telegram;

use RuntimeException;

/**
 * Recusa da ponte MTProto.
 *
 * `retentavel()` é a única pergunta que importa do lado de fora, e a resposta padrão é NÃO: a
 * maioria das recusas daqui é o Telegram dizendo que o comportamento passou do ponto, e repetir
 * uma dessas é literalmente o que transforma limitação em banimento.
 */
class PonteIndisponivel extends RuntimeException
{
    public function __construct(
        public readonly string $codigo,
        string $mensagem,
        public readonly array $detalhes = [],
    ) {
        parent::__construct($mensagem);
    }

    public function retentavel(): bool
    {
        // 🔴 Erro de transporte não é recusa no portão. `HTTP_*` é o que a ponte devolve quando ela
        // própria quebrou, e ela pode ter quebrado DEPOIS de entregar a mensagem ao MTProto — a
        // mesma ambiguidade de um timeout. Só o código que a ponte escolheu escrever (`EM_PAUSA`,
        // `TETO_ATINGIDO`, `FLOOD_WAIT`) prova que nada saiu.
        if (str_starts_with($this->codigo, 'HTTP_')) {
            return false;
        }

        // Ritmo se retenta DEPOIS da janela; comportamento não se retenta nunca.
        return ! in_array($this->codigo, [
            ...PonteClient::CODIGOS_HUMANOS,
            'PEER_AUSENTE',
            'PONTE_DESLIGADA',
            // Assinatura vencida do provedor: não melhora com tentativa, melhora com pagamento.
            // Retentar aqui mandaria a mesma pergunta para ouvir o mesmo aviso de plano.
            'PLANO_EXPIRADO',
            // Captcha do bot: quem resolve é gente no app do Telegram. Retentar só renova o desafio.
            'VERIFICACAO_PENDENTE',
        ], true);
    }

    /** Quanto esperar antes de tentar de novo, quando a própria ponte disse o prazo. */
    public function esperarSegundos(): int
    {
        return (int) ($this->detalhes['segundos_restantes'] ?? $this->detalhes['segundos'] ?? 0);
    }
}
