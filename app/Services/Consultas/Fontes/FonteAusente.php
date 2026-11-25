<?php

namespace App\Services\Consultas\Fontes;

use App\Services\Consultas\Contracts\Fonte;
use Illuminate\Support\Facades\Log;

/**
 * Lugar de uma fonte cuja CLASSE sumiu do disco com um processo ainda de pé.
 *
 * 🔴 23/11/2026: outra sessão apagou três classes de fonte às 15h33 sem reiniciar os workers. O
 * `FonteRegistry` é uma lista de `new Classe` no `AppServiceProvider`, montada uma vez por processo,
 * então o worker que subiu antes continuou com a lista antiga e o primeiro job depois disso caiu em
 * "Class not found" NA MONTAGEM DO REGISTRO: todas as consultas falharam por 18 minutos, inclusive a
 * pesquisa prévia de um cliente (R$ 69,58 debitados, lote 1167).
 *
 * {@see registrarRede()} põe um autoloader de ÚLTIMO recurso, só para este namespace: a classe que
 * o composer não acha vira uma subclasse desta, que nunca fica pronta. O registro a descarta e guarda
 * o nome ({@see \App\Services\Consultas\FonteRegistry::ausentes()}); a chave dela some do mapa, e o
 * job já sabe tratar chave sem fonte: "falha interna nossa, valor devolvido", sem tocar nas outras.
 * Não substitui reiniciar os workers depois de remover fonte; impede que o esquecimento derrube tudo.
 */
class FonteAusente implements Fonte
{
    public function chave(): string
    {
        return '_ausente:'.static::class;
    }

    public function fornece(): array
    {
        return [];
    }

    public function provider(): string
    {
        return 'ausente';
    }

    public function slug(): string
    {
        return '';
    }

    public function slugPara(array $alvo): string
    {
        return '';
    }

    public function params(array $alvo): array
    {
        return [];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        return [];
    }

    public function custoCreditos(): float
    {
        return 0.0;
    }

    public function aceitaPessoa(): array
    {
        return [];
    }

    public function pronta(): bool
    {
        return false;
    }

    public function aplicavelPara(array $alvo): bool
    {
        return false;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Esta fonte não está disponível no momento.';
    }

    /** Autoloader de último recurso (depois do composer), só para classes deste namespace. */
    public static function registrarRede(): void
    {
        spl_autoload_register(static function (string $classe): void {
            if (! str_starts_with($classe, __NAMESPACE__.'\\') || ! preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\]*$/', $classe)) {
                return;
            }
            $corte = strrpos($classe, '\\');
            $namespace = substr($classe, 0, $corte);
            $nome = substr($classe, $corte + 1);

            eval('namespace '.$namespace.'; class '.$nome.' extends \\'.self::class.' {}');

            Log::critical('Fonte sem classe no disco: virou FonteAusente. Reinicie os workers (queue:restart) depois de remover fonte.', ['classe' => $classe]);
        });
    }
}
