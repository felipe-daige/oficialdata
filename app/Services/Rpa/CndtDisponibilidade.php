<?php

namespace App\Services\Rpa;

use App\Services\Consultas\Cndt\CndtOrigem;
use App\Support\ProxyResidencial;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Disjuntor PRÓPRIO da fonte `cndt` — separado do {@see RpaDisponibilidade} (que é do ONR).
 *
 * 🔴 Por que não reusar o do ONR: aquele tem chave `rpa:onr:manutencao`, é alimentado por TODA
 * chamada ao contêiner, mas só o fluxo da Pesquisa Prévia chama `disponivel()`. Um `TIMEOUT` da CNDT
 * abriria um disjuntor que a CNDT não observa, e um sucesso da CNDT chamaria `fechar()` no disjuntor
 * do ONR — fechando-o cedo demais. Cada alvo precisa do seu.
 *
 * 🔴 Por que SEM fallback automático para a revenda InfoSimples: a repasse custa ~R$ 0,24/call
 * (~16× o custo do RPA próprio) e o InfoSimples fatura inclusive em alguns códigos de falha. Ligar
 * o fallback automaticamente dispara esse custo justamente no PICO (uma queda do TST no horário de
 * maior volume de API). O disjuntor aqui PARA a fonte — marca INDISPONÍVEL sem cobrar, o canário
 * alerta, e volta sozinho. Virar para o InfoSimples continua sendo decisão HUMANA
 * (`CONSULTAS_CNDT_PROVIDER=infosimples`), pesando o custo.
 *
 * Alimentado pelo {@see \App\Services\Consultas\Providers\RpaCndtProvider} a cada desfecho, e pelo
 * `rpa:canario --alvo=cndt` quando a forma da tela pública reprova. Sucesso zera tudo.
 *
 * Estado em cache, não em banco: é condição de MINUTOS, compartilhada entre workers; perdê-la num
 * restart custa no máximo uma tentativa extra.
 */
class CndtDisponibilidade
{
    private const CHAVE = 'rpa:cndt:degradada';

    /** Falhas conclusivas seguidas. Zerada por qualquer sucesso. */
    private const CHAVE_FALHAS = 'rpa:cndt:falhas-seguidas';

    /** Último código que abriu o disjuntor — só para o operador e os testes. */
    private const CHAVE_MOTIVO = 'rpa:cndt:motivo';

    /**
     * Layout JSF / parser do PDF quebrado: abre na 1ª. Insistir queima OCR nosso e bate num sistema
     * de tribunal à toa — e o conserto é MÃO HUMANA (seletor novo), não espera.
     */
    public const CODIGOS_LAYOUT = ['FORMA_INESPERADA', 'SELETOR_AUSENTE', 'CLASSE_ILEGIVEL'];

    /**
     * Degradação que pode ser transitória: origem em contingência de reCAPTCHA, TST fora do ar,
     * contêiner inalcançável, OCR esgotado. Uma pode ser azar; {@see self::falhasParaAbrir()}
     * seguidas é a fonte fora.
     *
     * 🔴 `CODIGOS_ACESSO` entra AQUI, e não em {@see self::CODIGOS_LAYOUT}: o desafio já repete
     * trocando de nó antes de desistir, e o que sobra ainda pode ser um azar da volta. Enquanto
     * `ORIGEM_INALCANCAVEL` não constava de lista nenhuma, ele não contava streak — mas o canário
     * chamava `registrarCanarioReprovado()` e abria o disjuntor na PRIMEIRA, tirando a fonte do
     * catálogo por 10 min a cada nó ruim do proxy (2026-09-06).
     */
    public const CODIGOS_TRANSITORIOS = [
        'CAPTCHA_VISIVEL', 'FONTE_EM_MANUTENCAO', 'RPA_INALCANCAVEL', 'RPA_NAO_CONFIGURADO', 'OCR_ESGOTADO',
        ...CndtOrigem::CODIGOS_ACESSO,
    ];

    /**
     * Por quanto tempo uma falha ainda conta como "seguida". Maior que o intervalo do tráfego que
     * alimenta o disjuntor, senão duas falhas nunca se encontram na janela.
     */
    private const MINUTOS_STREAK = 180;

    public function degradada(): bool
    {
        return Cache::has(self::CHAVE);
    }

    /** Segundos até a próxima tentativa (0 quando disponível). */
    public function esperaSegundos(): int
    {
        $ate = Cache::get(self::CHAVE);

        return $ate === null ? 0 : max(0, (int) now()->diffInSeconds($ate, false));
    }

    /** Código que abriu o disjuntor, ou `null`. */
    public function motivo(): ?string
    {
        return $this->degradada() ? (string) Cache::get(self::CHAVE_MOTIVO) : null;
    }

    public function falhasSeguidas(): int
    {
        return (int) Cache::get(self::CHAVE_FALHAS, 0);
    }

    /** Sucesso na fonte: fecha o disjuntor e zera o streak. */
    public function registrarSucesso(): void
    {
        $this->fechar();
    }

    /**
     * Um desfecho de falha do provider. Devolve `true` se o disjuntor abriu NESTA chamada.
     *
     * Códigos por-request (documento inválido, captcha recusado numa tentativa, sessão JSF expirada
     * no meio) NÃO entram — são recuperados no próprio laço do provider e não dizem nada sobre a
     * saúde da fonte. A trava de ato (`CNDT_EMISSAO_TRAVADA`/`CREDENCIAL_RECUSADA`) também não: é
     * estado de config deliberado, e abrir o disjuntor tiraria a fonte do catálogo (o oposto da
     * escolha de `CndtFonte::pronta()`).
     */
    public function registrarFalha(string $codigo): bool
    {
        // 🔴 Conclusivo na primeira, junto com a forma quebrada — mas por motivo OPOSTO. A forma
        // não melhora sozinha porque exige mão humana no código; a saída sem saldo não melhora
        // sozinha porque exige recarga. As duas têm em comum o que importa aqui: a volta seguinte
        // devolve exatamente a mesma resposta, então streak só adiaria a saída da venda.
        if (in_array($codigo, self::CODIGOS_LAYOUT, true) || $codigo === ProxyResidencial::RECUSA_SEM_SALDO) {
            return $this->abrir($codigo, 1);
        }

        if (! in_array($codigo, self::CODIGOS_TRANSITORIOS, true)) {
            return false;
        }

        $seguidas = $this->falhasSeguidas() + 1;
        Cache::put(self::CHAVE_FALHAS, $seguidas, self::MINUTOS_STREAK * 60);

        if ($seguidas < $this->falhasParaAbrir()) {
            return false;
        }

        return $this->abrir($codigo, $seguidas);
    }

    /** O canário reprovou a forma da tela pública → degrada direto (é sinal conclusivo). */
    public function registrarCanarioReprovado(string $codigo = 'CANARIO_REPROVADO'): bool
    {
        return $this->abrir($codigo, 1);
    }

    public function fechar(): void
    {
        Cache::forget(self::CHAVE);
        Cache::forget(self::CHAVE_FALHAS);
        Cache::forget(self::CHAVE_MOTIVO);
    }

    private function abrir(string $codigo, int $seguidas): bool
    {
        $minutos = $this->janelaReabrirMin();
        Cache::put(self::CHAVE, now()->addMinutes($minutos), $minutos * 60);
        Cache::put(self::CHAVE_MOTIVO, $codigo, $minutos * 60);

        Log::warning('RPA/CNDT degradada — disjuntor aberto (sem fallback automático)', [
            'minutos' => $minutos,
            'codigo' => $codigo,
            'falhas_seguidas' => $seguidas,
        ]);

        return true;
    }

    private function falhasParaAbrir(): int
    {
        return max(1, (int) config('rpa.cndt.falhas_para_abrir', 3));
    }

    private function janelaReabrirMin(): int
    {
        return max(1, (int) config('rpa.cndt.janela_reabrir_min', 10));
    }
}
