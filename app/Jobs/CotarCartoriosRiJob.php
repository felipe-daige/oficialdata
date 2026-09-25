<?php

namespace App\Jobs;

use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Patrimonio\CartorioDaPrevia;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Aquece a cotação de visualização e inteiro teor dos cartórios pedidos, para as telas que vendem
 * esses documentos (resultado da prévia, dossiê de `/app/bens`, canvas de investigação) mostrarem o
 * PREÇO REAL daquele cartório em vez do piso nacional.
 *
 * Cada local é `['uf', 'municipio', 'numero']` já conferido, ou `['uf', 'nome']` — o nome da
 * serventia, que `CartorioDaPrevia` resolve aqui, onde ir à origem é permitido.
 *
 * Não custa dinheiro: tabela pública de taxas do RI Digital, sem login e sem pedido. ~1,6 s por
 * cartório e serviço a frio (medido em 2026-09-24), e por isso fila, nunca request. Cache de 168 h,
 * o mesmo que o checkout lê.
 */
class CotarCartoriosRiJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    /** A tela redispara a cada render enquanto falta preço; a trava segura a enxurrada. */
    public int $uniqueFor = 600;

    /** @param  list<array{uf: string, nome?: string, municipio?: string, numero?: int}>  $locais */
    public function __construct(public array $locais)
    {
        // 🔴 Nunca `sync`: é trabalho de REDE. Na fila síncrona dos testes rodaria dentro de
        // qualquer teste que abrisse o dossiê, batendo no portal real; num request, travaria a tela
        // que ele existe para não travar. Em produção a conexão padrão já é esta.
        $this->onConnection('database');
    }

    public function uniqueId(): string
    {
        return md5(json_encode($this->locais));
    }

    public function handle(CartorioDaPrevia $cartorios, CotacaoRiDigital $cotacao): void
    {
        foreach ($this->locais as $local) {
            $uf = strtoupper(trim((string) ($local['uf'] ?? '')));
            $municipio = $local['municipio'] ?? null;
            $numero = $local['numero'] ?? null;

            if (($municipio === null || $numero === null) && ! empty($local['nome'])) {
                $resolvido = $cartorios->resolver($uf, (string) $local['nome'], podeBuscar: true);
                if ($resolvido['estado'] !== CartorioDaPrevia::RESOLVIDO) {
                    continue;
                }
                [$municipio, $numero] = [$resolvido['municipio'], $resolvido['numero']];
            }

            if ($uf === '' || $municipio === null || $numero === null) {
                continue;
            }

            foreach (CartorioDaPrevia::servicos() as $s) {
                $cotacao->cotacao($uf, (string) $municipio, (int) $numero, $s['servico'], $s['tipo']);
            }
        }
    }
}
