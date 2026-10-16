<?php

namespace App\Services\Consultas\Saude;

use App\Jobs\EnviarAvisosFonteJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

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
        Cache::lock("fonte_saude:lote:{$tipo}:lock", 120)->block(5, function () use ($tipo, $item) {
            $caixa = (array) Cache::get($this->chave($tipo), []);
            // Um lembrete/retry atualiza a fonte no lote, sem multiplicar o mesmo aviso.
            $caixa = array_values(array_filter($caixa, fn ($anterior) => $anterior['chave'] !== $item['chave']));
            $caixa[] = $item;
            Cache::forever($this->chave($tipo), $caixa);
        });

        $this->agendar($tipo);
    }

    private function agendar(string $tipo): bool
    {
        $reserva = (string) Str::uuid();
        $marcador = $this->chave($tipo).':agendado';
        if (! Cache::add($marcador, $reserva, now()->addMinutes(30))) {
            return false;
        }

        try {
            EnviarAvisosFonteJob::dispatch($tipo)
                ->delay(now()->addSeconds((int) config('consultas.saude.aviso_agrupar_segundos', 120)));
        } catch (\Throwable $e) {
            if (Cache::get($marcador) === $reserva) {
                Cache::forget($marcador);
            }
            throw $e;
        }

        return true;
    }

    /** Confirma a remoção só DEPOIS de enfileirar as notificações; exceção mantém o lote. */
    public function processar(string $tipo, callable $enviar): void
    {
        Cache::lock("fonte_saude:lote:{$tipo}:lock", 120)->block(5, function () use ($tipo, $enviar) {
            $itens = array_values((array) Cache::get($this->chave($tipo), []));
            if ($itens !== []) {
                $enviar($itens);
            }
            Cache::forget($this->chave($tipo));
            $this->desagendar($tipo);
        });
    }

    public function desagendar(string $tipo): void
    {
        Cache::forget($this->chave($tipo).':agendado');
    }

    /** Recupera falha de dispatch/job sem depender de outra queda de fonte. Sem chamada à origem. */
    public function reagendarPendentes(): void
    {
        foreach ([self::SAIDA, self::RETORNO] as $tipo) {
            if (Cache::get($this->chave($tipo), []) !== []) {
                try {
                    $this->agendar($tipo);
                } catch (\Throwable $e) {
                    Log::warning('Falha ao reagendar avisos de fontes; lote preservado.', ['tipo' => $tipo, 'erro' => $e->getMessage()]);
                }
            }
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
