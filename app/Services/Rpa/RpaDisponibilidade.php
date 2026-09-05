<?php

namespace App\Services\Rpa;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Disjuntor da origem: quando o portal do ONR sai do ar, PARAR é a resposta certa.
 *
 * 🔴 Medido em 2026-08-19: o portal caiu duas vezes na mesma noite e serviu
 * `/manutencao/manutencao.htm` para tudo — inclusive para a leitura, porque o token nasce do
 * handoff deles. Sem disjuntor, cada pedido da fila repete o mesmo ciclo caro (subir chromium,
 * carregar 160 KB de ASPX, falhar), e o que era indisponibilidade da origem vira fila entupida e
 * chromium reciclando à toa.
 *
 * 🔴 Medido em 2026-08-22: o portal saiu do ar de um jeito DIFERENTE — não serviu página de
 * manutenção nenhuma, só parou de responder (timeout de 45 s). Como só `FONTE_EM_MANUTENCAO` abria
 * o disjuntor, `disponivel()` seguiu `true` com a origem morta e a Pesquisa Prévia seguiu à venda:
 * o cliente pedia e não recebia. Daí a segunda lista, `CODIGOS_SEM_RESPOSTA`.
 *
 * A diferença entre as duas listas é o que se pode PROVAR. A página de manutenção é declaração da
 * origem — abre na primeira. Timeout pode ser uma chamada azarada, então exige
 * {@see self::FALHAS_PARA_ABRIR} seguidas; qualquer resposta boa no meio zera a contagem.
 *
 * Quem alimenta isto é o {@see RpaClient::chamar()}, ponto único por onde TODA chamada ao container
 * passa — e não o canário, que roda uma vez por dia. Assim a resolução do disjuntor é a frequência
 * do tráfego que já existe (`rpa:sessao-manter` é horário), sem uma única chamada nova e a R$ 0.
 *
 * O estado vive em cache e não em banco de propósito: é uma condição de MINUTOS, compartilhada
 * entre workers, e perdê-la num restart significa no máximo uma tentativa extra.
 */
class RpaDisponibilidade
{
    private const CHAVE = 'rpa:onr:manutencao';

    /** Contagem de falhas seguidas de origem-sem-resposta. Zerada por qualquer resposta boa. */
    private const CHAVE_FALHAS = 'rpa:onr:falhas-seguidas';

    /** Quanto tempo esperar antes de tentar de novo. Manutenção do ONR dura dezenas de minutos. */
    private const MINUTOS = 15;

    /**
     * Por quanto tempo uma falha ainda conta como "seguida". Precisa ser MAIOR que o intervalo do
     * tráfego que alimenta o disjuntor (`rpa:sessao-manter`, horário), senão duas falhas nunca se
     * encontram na janela e o disjuntor nunca abre por timeout.
     */
    private const MINUTOS_STREAK = 180;

    /** Códigos que PROVAM a origem fora — a página de manutenção é declaração deles. Abre na 1ª. */
    public const CODIGOS_INDISPONIVEL = ['FONTE_EM_MANUTENCAO'];

    /** Origem que não respondeu. Uma pode ser azar; duas seguidas é a origem fora. */
    public const CODIGOS_SEM_RESPOSTA = ['TIMEOUT'];

    private const FALHAS_PARA_ABRIR = 2;

    public function disponivel(): bool
    {
        return ! Cache::has(self::CHAVE);
    }

    /** Segundos que faltam para a próxima tentativa (0 quando está disponível). */
    public function esperaSegundos(): int
    {
        $ate = Cache::get(self::CHAVE);

        return $ate === null ? 0 : max(0, now()->diffInSeconds($ate, false));
    }

    /** Falhas de origem-sem-resposta acumuladas. Existe para o operador e para os testes. */
    public function falhasSeguidas(): int
    {
        return (int) Cache::get(self::CHAVE_FALHAS, 0);
    }

    /**
     * Registra o que uma chamada ao container disse sobre a ORIGEM. Devolve `true` quando o
     * disjuntor abriu nesta chamada — quem chamou usa isso para represar em vez de falhar o pedido.
     *
     * 🔴 Códigos que não falam da origem (`SESSAO_EXPIRADA`, `CAPTCHA_VISIVEL`, credencial,
     * container fora) não abrem nem zeram nada: o portal pode estar de pé e o problema ser nosso.
     *
     * @param  array<string, mixed>  $resposta
     */
    public function registrar(array $resposta): bool
    {
        $codigo = (string) ($resposta['codigo'] ?? '');

        if (EstadoLeitura::de($resposta['estado'] ?? null)->respondeu()) {
            // A origem respondeu — é a única prova de que voltou. `VAZIO` conta: "procuramos e não
            // há" só sai de portal de pé.
            $this->fechar();

            return false;
        }

        if (in_array($codigo, self::CODIGOS_INDISPONIVEL, true)) {
            return $this->abrir($codigo, 1);
        }

        if (! in_array($codigo, self::CODIGOS_SEM_RESPOSTA, true)) {
            return false;
        }

        $seguidas = $this->falhasSeguidas() + 1;
        Cache::put(self::CHAVE_FALHAS, $seguidas, self::MINUTOS_STREAK * 60);

        if ($seguidas < self::FALHAS_PARA_ABRIR) {
            return false;
        }

        return $this->abrir($codigo, $seguidas);
    }

    /** Fecha o disjuntor. Usado quando uma chamada volta a dar certo — e pelos testes. */
    public function fechar(): void
    {
        Cache::forget(self::CHAVE);
        Cache::forget(self::CHAVE_FALHAS);
    }

    private function abrir(string $codigo, int $seguidas): bool
    {
        Cache::put(self::CHAVE, now()->addMinutes(self::MINUTOS), self::MINUTOS * 60);
        Log::warning('RPA/ONR indisponível — disjuntor aberto', [
            'minutos' => self::MINUTOS,
            'codigo' => $codigo,
            'falhas_seguidas' => $seguidas,
        ]);

        return true;
    }
}
