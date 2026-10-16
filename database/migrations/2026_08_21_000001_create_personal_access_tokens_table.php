<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tokens da API pública (`Authorization: Bearer`), implementados sobre o Sanctum.
 *
 * 🔴 Migration NOSSA, não a do vendor. O Sanctum 4 apenas PUBLICA a dele
 * (`publishesMigrations`, sem `loadMigrationsFrom`), então nada roda sozinho — e as quatro
 * colunas de baixo não existem no schema dele. Manter a definição aqui é o que permite
 * `docs/plataforma/schema.md` descrever a tabela inteira num lugar só.
 *
 * As seis primeiras colunas são o contrato do pacote e não podem mudar de nome: `Guard`,
 * `PersonalAccessToken::findToken()` e `HasApiTokens::createToken()` leem exatamente estes campos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();

            // ---- Contrato do Sanctum (nomes fixos) ----------------------------------------

            // 🔴 O tokenable é a CONTA (`App\Models\Account`), nunca o usuário. Token de pessoa
            // morre junto com a saída dela da empresa, e a integração do cliente cai num dia em
            // que ninguém mexeu em código — ver §1.1 do padrão de implementação.
            $table->morphs('tokenable');

            $table->text('name');

            // SHA-256 do texto do token: é ELE que autentica (`findToken()` casa por hash). Um
            // dump do banco sozinho continua insuficiente para autenticar — a cópia legível só
            // existe cifrada, em `token_cifrado`, com a chave que mora no `.env`.
            $table->string('token', 64)->unique();

            // Escopos concedidos, em JSON. Aqui é sempre a lista fechada `consultas:{slug}`.
            // O curinga `*` do Sanctum NUNCA é gravado — ver App\Services\Api\TokenApiService.
            $table->text('abilities')->nullable();

            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();

            // ---- Nosso, além do pacote -----------------------------------------------------

            // Prefixo e últimos 4 do token em claro: é o que a tela mostra para alguém
            // reconhecer QUAL token está revogando. Sem isso a listagem seria só o nome que a
            // pessoa digitou, e revogar viraria adivinhação — o motivo de o GitHub e a Stripe
            // exibirem exatamente estes dois pedaços.
            $table->string('prefixo', 24)->nullable();
            $table->string('ultimos4', 4)->nullable();

            // Cópia CIFRADA do token (cast `encrypted`, chave `APP_KEY`), para o dono ver e copiar
            // de novo depois de confirmar a senha — decisão de 2026-10-15,
            // docs/plataforma/api/tela-tokens.md. O Guard nunca lê esta coluna. Token emitido
            // antes dela fica NULL e não pode ser mostrado: só existe o hash.
            $table->text('token_cifrado')->nullable();

            // Quem clicou em "emitir". O token é da conta, mas o ato é de uma pessoa, e a
            // trilha da conta precisa responder "quem criou isto". `nullOnDelete` porque a
            // saída da pessoa não pode derrubar o token (é justamente a premissa do tokenable
            // ser a conta).
            $table->foreignId('criado_por_user_id')->nullable()->constrained('users')->nullOnDelete();

            // Revogação é DELETE (o Sanctum não conhece revogado_em, e uma coluna que o Guard
            // não lê seria um token "revogado" que continua autenticando). O registro do ato
            // fica em `account_activity_logs`, que é append-only e já é a trilha da conta.
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }
};
