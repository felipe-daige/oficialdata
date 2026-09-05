<?php

use App\Support\Telegram\ComandoSkynet;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Placa vira chave canônica em `bens_encontrados.identificador`: caixa alta, sem hífen.
 *
 * 🔴 **Sem isto a confirmação por placa criaria uma linha nova em vez de promover a existente.** A
 * `historico_veicular` gravava a placa como a Direct Data manda (`OOU-3291`) e a consulta por placa
 * devolve a forma sem pontuação (`OOU3291`). `PatrimonioService::persistir()` casa o bem por
 * (usuário, alvo, tipo, identificador) — duas grafias, dois carros, e o veredito de propriedade
 * ficaria pendurado numa linha órfã ao lado do indício que ele deveria substituir.
 *
 * Sem hífen também é o padrão Mercosul (`ABC1D23`), então a forma canônica é a que já vale hoje.
 *
 * Linha cuja placa não é placa (o extrator cai no chassi quando a origem omite) fica como está:
 * `ComandoSkynet::Placa->normalizar()` devolve `null` e a linha é pulada. Colisão com uma linha já
 * canônica também é pulada — fundir duas linhas é decisão de produto, não de migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->aRenomear() as [$id, $canonico]) {
            DB::table('bens_encontrados')->where('id', $id)->update(['identificador' => $canonico]);
        }
    }

    /**
     * Reversível de verdade: devolve o hífen na posição do padrão antigo (`AAA-9999`). Placa
     * Mercosul nunca teve hífen, então ela não é tocada na volta.
     */
    public function down(): void
    {
        $linhas = DB::table('bens_encontrados')->where('tipo', 'veiculo')->get(['id', 'identificador']);

        foreach ($linhas as $linha) {
            $placa = (string) $linha->identificador;

            if (preg_match('/^([A-Z]{3})([0-9]{4})$/', $placa, $m) !== 1) {
                continue;
            }

            DB::table('bens_encontrados')
                ->where('id', $linha->id)
                ->update(['identificador' => $m[1].'-'.$m[2]]);
        }
    }

    /** @return list<array{0: int, 1: string}> */
    private function aRenomear(): array
    {
        $linhas = DB::table('bens_encontrados')->where('tipo', 'veiculo')->get();
        $plano = [];

        foreach ($linhas as $linha) {
            $canonico = ComandoSkynet::Placa->normalizar((string) $linha->identificador);

            if ($canonico === null || $canonico === $linha->identificador) {
                continue;
            }

            $colide = DB::table('bens_encontrados')
                ->where('user_id', $linha->user_id)
                ->where('alvo_tipo', $linha->alvo_tipo)
                ->where('alvo_documento', $linha->alvo_documento)
                ->where('tipo', 'veiculo')
                ->where('identificador', $canonico)
                ->exists();

            if (! $colide) {
                $plano[] = [(int) $linha->id, $canonico];
            }
        }

        return $plano;
    }
};
