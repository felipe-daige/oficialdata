<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fallback durável das séries de índices econômicos (IPCA, IPCA-E, SELIC, TR,
 * poupança, IGP-M...) consumidas por App\Services\Correcao\RepositorioIndices.
 * As séries vêm do IPEADATA e do BCB; esta tabela é o que mantém o cálculo de
 * pé quando a API externa está fora do ar. Sem ela, o cálculo lança
 * IndiceIndisponivelException em vez de degradar.
 *
 * `valor` é NÚMERO-ÍNDICE acumulado (base 100 no 1º mês da série), não variação
 * percentual — só razões entre dois meses entram no cálculo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('indices_economicos_cache', function (Blueprint $table) {
            $table->id();
            $table->string('indice');       // ipca | ipcae | selic | tr | poupanca | igpm | inpc | igpdi | inccdi | cdi | tjlp
            $table->date('mes_referencia'); // sempre o dia 1º do mês
            // decimal(30,6) e não (15,6): a SELIC é acumulada desde 1974 e atravessa
            // a hiperinflação, chegando a ~1,3×10^16 — em (15,6) o teto é < 10^9 e o
            // INSERT estoura (SQLSTATE 22003), abortando a persistência da série
            // moderna e derrubando SELIC pura e os juros da Taxa Legal pro nominal.
            $table->decimal('valor', 30, 6);
            $table->timestamp('coletado_em')->nullable();
            $table->timestamps();
            $table->unique(['indice', 'mes_referencia']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('indices_economicos_cache');
    }
};
