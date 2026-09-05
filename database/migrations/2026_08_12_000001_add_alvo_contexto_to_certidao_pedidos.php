<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contexto do ALVO congelado no momento da etapa 1.
 *
 * A etapa 2 de algumas fontes não devolve o que identifica o objeto pedido. Medido no lote #301
 * (2026-08-11, primeira matrícula entregue): `registradores/matric/download` responde só
 * `informacoes_conta` + `site_receipt` — nenhum campo do imóvel. O resultado ficou com
 * `identificadores: []` e `dados: []`, e o card mostrou um PDF de R$ 44,00 sem dizer de qual imóvel
 * era. Pior: sem matrícula/cartório gravados não há como reconciliar o bloqueio de pedido duplicado
 * do ONR, que é por matrícula+cartório na NOSSA conta PJ.
 *
 * `correlacao` não serve para isto: ela é o que liga a etapa 1 à etapa 2 (e vai nos params do
 * `paramsObter`). Contexto do alvo é outra coisa — dado do usuário, não do provedor —, e misturar
 * os dois mandaria campo do imóvel como parâmetro da chamada paga.
 *
 * Congelado, não derivado: o preço do cartório muda por tabela estadual e o alvo pode ser editado
 * depois. O que o cliente pagou e pediu naquele instante tem que sobreviver a essas duas mudanças.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certidao_pedidos', function (Blueprint $table) {
            $table->json('alvo_contexto')->nullable()->after('correlacao');
        });
    }

    public function down(): void
    {
        Schema::table('certidao_pedidos', function (Blueprint $table) {
            $table->dropColumn('alvo_contexto');
        });
    }
};
