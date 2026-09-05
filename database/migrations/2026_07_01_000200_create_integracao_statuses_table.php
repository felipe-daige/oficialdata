<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integracao_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('chave')->unique();
            $table->string('nome');
            // `grupo` = split grosso da tela (consultas | plataforma). `familia` = subgrupo do
            // catálogo (judicial, ambiental, imoveis...) — com ~85 fontes, listar tudo num bloco só
            // vira parede; a família é o que deixa /app/status digerível.
            $table->string('grupo', 20);
            $table->string('familia', 40)->nullable()->index();
            $table->smallInteger('ordem')->default(0);
            $table->string('status', 20)->default('operacional');
            $table->text('mensagem')->nullable();
            $table->foreignId('atualizado_por')->nullable()->constrained('users')->nullOnDelete();

            // Saúde automática (docs/plataforma/camada-consultas/saude-fontes.md). Quem escreveu o status atual:
            // 'manual' (admin na tela), 'auto' (breaker) ou 'env' (CONSULTAS_FONTES_PAUSADAS).
            // Sem isto o admin vê um status vermelho sem saber se foi ele, a máquina ou o .env —
            // e o breaker sobrescreveria decisão humana no tick seguinte.
            //
            // Default 'auto': linha recém-semeada não foi decidida por ninguém, então o breaker
            // pode geri-la. Com default 'manual' o automático nasceria inerte no catálogo inteiro.
            $table->string('origem', 10)->default('auto');
            // Evidência que abriu o breaker (ex.: "3 alvos distintos em 10 min, códigos 615/615/600").
            $table->text('motivo_auto')->nullable();
            $table->timestamp('detectado_em')->nullable();
            // Pin do admin CONTRA o automático. Enquanto no futuro, o breaker não escreve nesta
            // linha (o admin já sabe que está fora e não quer a máquina brigando com ele).
            $table->timestamp('fixado_ate')->nullable();
            // Estimativa editorial exibida ao usuário para fonte em desenvolvimento/manutenção.
            // Null = não exibe prazo; data vencida também é ocultada pela view até o admin revisar.
            $table->date('previsao_disponibilidade_em')->nullable();
            // Limiares SÓ desta fonte, sobrepondo `config('consultas.saude.*')`. Origem sabidamente
            // instável merece limiar próprio sem afrouxar o catálogo inteiro. Null/ausente = usa o
            // global — nenhum limiar é constante de código (regra dura da spec).
            $table->jsonb('limiares')->nullable();

            $table->timestamps();
            $table->index('grupo');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integracao_statuses');
    }
};
