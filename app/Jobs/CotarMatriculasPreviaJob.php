<?php

namespace App\Jobs;

use App\Models\ConsultaResultado;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Patrimonio\CartorioDaPrevia;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Aquece a cotação de visualização e inteiro teor de cada cartório de uma Pesquisa Prévia, para o
 * resultado exibir o PREÇO REAL de cada matrícula em vez de um piso de vitrine.
 *
 * 🔴 Existe porque o piso mentia (medido em 2026-09-24): o botão dizia "certidão a partir de
 * R$ 96,83" e a mesma certidão custa R$ 72,56 em Dourados/MS e R$ 96,28 na capital de SP. O preço
 * certo sai da tabela pública do RI Digital, mas custa ~1,6 s por cartório e serviço a frio — na
 * renderização da tela isso seria 15 s para uma prévia de 5 cartórios. Então a tela só lê cache, e
 * quem vai à origem é este job.
 *
 * Não custa dinheiro: é leitura da tabela pública de emolumentos, sem login e sem pedido. Cache de
 * 168 h (`consultas.registradores.cotacao_cache_horas`), compartilhado com a cotação do checkout.
 */
class CotarMatriculasPreviaJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    /** A tela redispara a cada render enquanto falta preço; a trava segura a enxurrada. */
    public int $uniqueFor = 600;

    public function __construct(public int $resultadoId)
    {
        // 🔴 Nunca `sync`: é trabalho de REDE (~1,6 s por cartório). Na fila síncrona dos testes ele
        // rodaria dentro de qualquer teste que feche um lote de prévia, batendo no portal real; num
        // request, travaria a tela que ele existe para não travar. Em produção a conexão padrão já
        // é esta.
        $this->onConnection('database');
    }

    public function uniqueId(): string
    {
        return (string) $this->resultadoId;
    }

    public function handle(CartorioDaPrevia $cartorios, CotacaoRiDigital $cotacao): void
    {
        $resultado = ConsultaResultado::find($this->resultadoId);
        $imoveis = (array) data_get($resultado?->resultado_dados, 'pesquisa_previa_bens.imoveis', []);
        $vistos = [];

        foreach ($imoveis as $imovel) {
            $uf = strtoupper(trim((string) ($imovel['uf'] ?? '')));
            $nome = trim((string) ($imovel['cartorio'] ?? ''));

            if ($uf === '' || $nome === '' || isset($vistos[$uf.'|'.$nome])) {
                continue;
            }
            $vistos[$uf.'|'.$nome] = true;

            $local = $cartorios->resolver($uf, $nome, podeBuscar: true);
            if ($local['estado'] !== CartorioDaPrevia::RESOLVIDO) {
                continue;
            }

            foreach (CartorioDaPrevia::servicos() as $s) {
                $cotacao->cotacao($uf, $local['municipio'], $local['numero'], $s['servico'], $s['tipo']);
            }
        }
    }
}
