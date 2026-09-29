<?php

namespace App\Services\Consultas\Saude;

use App\Jobs\EnviarAvisosFonteJob;
use Illuminate\Support\Facades\Cache;

/**
 * Caixa de avisos de fonte (queda e retorno) para o operador — UM e-mail por incidente, não um por
 * fonte.
 *
 * 🔴 Existe por causa de 2026-09-28: o saldo do proxy residencial zerou e ~45 fontes que saem por ele
 * caíram juntas — o operador recebeu ~40 e-mails de "saiu da venda" e, na recarga, mais ~40 de
 * "voltou". O throttle do `FonteSaudeService` é por FONTE, então não enxerga que é um incidente só.
 *
 * O aviso entra aqui em vez de ir direto, e o {@see EnviarAvisosFonteJob} descarrega a caixa depois de
 * uma espera curta (`consultas.saude.aviso_agrupar_segundos`): o que cair junto sai junto. Com uma
 * fonte só, o e-mail é o de sempre. As marcas por fonte (throttle, "alertado") seguem no serviço — a
 * caixa só muda COMO o aviso sai, não SE sai.
 */
class AvisosFonteAgrupados
{
    public const SAIDA = 'saida';

    public const RETORNO = 'retorno';

    /** @param  array<string, mixed>  $item */
    public function enfileirar(string $tipo, array $item): void
    {
        $agendar = Cache::lock("fonte_saude:lote:{$tipo}:lock", 10)->block(5, function () use ($tipo, $item) {
            $caixa = (array) Cache::get($this->chave($tipo), []);
            $caixa[] = $item;
            Cache::put($this->chave($tipo), $caixa, now()->addDay());

            // Um job por janela: quem chega depois só entra na caixa.
            return Cache::add($this->chave($tipo).':agendado', true, now()->addMinutes(30));
        });

        if ($agendar) {
            EnviarAvisosFonteJob::dispatch($tipo)
                ->delay(now()->addSeconds((int) config('consultas.saude.aviso_agrupar_segundos', 120)));
        }
    }

    /** @return list<array<string, mixed>> o que estava na caixa — e a caixa fica vazia e desagendada */
    public function descarregar(string $tipo): array
    {
        return Cache::lock("fonte_saude:lote:{$tipo}:lock", 10)->block(5, function () use ($tipo) {
            $caixa = (array) Cache::pull($this->chave($tipo), []);
            Cache::forget($this->chave($tipo).':agendado');

            return array_values($caixa);
        });
    }

    private function chave(string $tipo): string
    {
        return "fonte_saude:lote:{$tipo}";
    }
}
