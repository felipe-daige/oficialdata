<?php

namespace App\Services\Rpa;

use App\Models\User;
use App\Notifications\JuntaSessaoCaiuAdmin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Estado das sessões das JUNTAS mantidas vivas pelo navegador, e quem acorda o operador.
 *
 * O keep-alive roda no `rpa-1` (`docker/rpa/ferramentas/govbr-manter.mjs`) e relata a cada ciclo em
 * `POST /api/rpa/juntas/sessao`. Ele não manda aviso nenhum: quem decide avisar é este serviço, pelo
 * mesmo e-mail + Telegram dos outros avisos do RPA, com a mesma lista de admins.
 *
 * 🔴 Contexto medido em 2026-09-23/24: a sessão do gov.br morre em ~90 min e ping não a renova; a da
 * APLICAÇÃO sobrevive se mantida viva. Quando ela cai de vez, só login humano pelo VNC resolve — e
 * sem este aviso ninguém fica sabendo até um cliente pedir certidão e ela não sair.
 *
 * Dois gatilhos:
 * - **queda** (`CAIU`, `SEM_CHROME`): um aviso por episódio. O episódio termina quando a junta volta
 *   a relatar `VIVO`; cair de novo depois disso é aviso novo.
 * - **silêncio**: o keep-alive parou de relatar (processo morto, restart do `rpa-1`). Ver
 *   `rpa:juntas-vigiar`.
 */
class JuntasSessaoVigia
{
    /** Chave do catálogo do `govbr-encadear.mjs` → rótulo para o operador. */
    public const JUNTAS = [
        'jucees' => 'JUCEES (ES)', 'jucetins' => 'JUCETINS (TO)', 'jucern' => 'JUCERN (RN)',
        'jucep' => 'JUCEP (PB)', 'juceg' => 'JUCEG (GO)', 'jucepi' => 'JUCEPI (PI)',
        'jucer' => 'JUCER (RO)', 'juceal' => 'JUCEAL (AL)', 'jucepar' => 'JUCEPAR (PR)',
        'jucema' => 'JUCEMA (MA)', 'jucese' => 'JUCESE (SE)', 'jucemg' => 'JUCEMG (MG)',
        'jucisrs' => 'JUCISRS (RS)', 'jucisdf' => 'JUCIS (DF)', 'jucemat' => 'JUCEMAT (MT)',
        'jucems' => 'JUCEMS (MS)', 'jucec' => 'JUCEC (CE)', 'jucea' => 'JUCEA (AM)', 'jucap' => 'JUCAP (AP)',
        // Não é junta, mas vive do MESMO keep-alive gov.br (`govbr-manter.mjs`) e cai do mesmo jeito:
        // o CCC da SVRS, que atende a fonte `ccc_ie` (IE de qualquer UF). 2026-09-24.
        'ccc' => 'CCC · Inscrição Estadual (SVRS)',
        // Idem: o eProcesso da SIT, que emite a `mte_certidao_debitos` sem fallback. 2026-09-28.
        'mte' => 'MTE · Certidão de Débitos Trabalhistas (eProcesso SIT)',
    ];

    /** Estados que o `govbr-manter.mjs` emite. */
    public const ESTADOS = ['VIVO', 'CAIU', 'SEM_CHROME', 'BLOQUEADO', 'ERRO_REDE', 'TRAVADA', 'INDEFINIDO'];

    /** Só estes pedem humano. WAF, rede e leitura travada são passageiros e não sessão perdida. */
    public const QUEDA = ['CAIU', 'SEM_CHROME'];

    /** Keep-alive roda a cada 5 min; 20 sem relato = ele parou. */
    public const SILENCIO_MINUTOS = 20;

    private const TTL = 7 * 24 * 3600;

    /**
     * @param  array<string, array{estado: string, reentrou?: bool}>  $alvos
     * @return list<string> juntas que acabaram de cair (e foram avisadas)
     */
    public function registrar(array $alvos): array
    {
        $caidas = [];

        foreach ($alvos as $junta => $relato) {
            $estado = $relato['estado'];
            Cache::put("rpa:juntas:estado:{$junta}", [
                'estado' => $estado,
                'reentrou' => (bool) ($relato['reentrou'] ?? false),
                'em' => now()->toIso8601String(),
            ], self::TTL);

            if ($estado === 'VIVO') {
                // Fim do episódio: a próxima queda é aviso novo.
                Cache::forget("rpa:juntas:avisada:{$junta}");
            } elseif (in_array($estado, self::QUEDA, true) && Cache::add("rpa:juntas:avisada:{$junta}", true, self::TTL)) {
                $caidas[] = $junta;
            }
        }

        Cache::put('rpa:juntas:ultimo_relato', now()->timestamp, self::TTL);
        Cache::forget('rpa:juntas:silencio_avisado');

        if ($caidas !== []) {
            $this->avisar($caidas, 'caiu');
        }

        return $caidas;
    }

    /** true se o keep-alive estava ligado e parou de relatar (e o aviso saiu nesta chamada ou antes). */
    public function silencioso(): bool
    {
        $ultimo = Cache::get('rpa:juntas:ultimo_relato');
        if ($ultimo === null) {
            return false; // nunca ligado (ou desligado há mais de uma semana): nada a vigiar
        }

        if (now()->timestamp - (int) $ultimo < self::SILENCIO_MINUTOS * 60) {
            return false;
        }

        if (Cache::add('rpa:juntas:silencio_avisado', true, self::TTL)) {
            $this->avisar(array_keys(array_filter(
                self::JUNTAS,
                fn (string $_, string $junta) => Cache::has("rpa:juntas:estado:{$junta}"),
                ARRAY_FILTER_USE_BOTH,
            )), 'silencio');
        }

        return true;
    }

    /** @param list<string> $juntas */
    private function avisar(array $juntas, string $motivo): void
    {
        try {
            $admins = User::where('is_admin', true)->get();
            if ($admins->isNotEmpty()) {
                Notification::send($admins, new JuntaSessaoCaiuAdmin($juntas, $motivo));
            }
        } catch (\Throwable $e) {
            // Aviso que falha não pode derrubar o relato: o estado já foi gravado.
            Log::warning('Aviso de sessão de junta não saiu', ['juntas' => $juntas, 'motivo' => $motivo, 'erro' => $e->getMessage()]);
        }
    }
}
