<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Um token da API pública. Estende o model do Sanctum para acrescentar o que o pacote não
 * tem: a pista visual que permite revogar o token certo e a autoria do ato de emitir.
 *
 * 🔴 O dono é a CONTA (`tokenable` = {@see Account}), não o usuário. Pessoa sai da empresa,
 * a integração continua de pé — §1.1 de docs/plataforma/api/padrao-de-implementacao.md.
 *
 * Registrado como o model do Sanctum em `AppServiceProvider::boot()`; sem aquela linha o
 * `Guard` resolveria o model do vendor e estas colunas ficariam invisíveis para a
 * autenticação.
 */
class ApiToken extends PersonalAccessToken
{
    protected $table = 'personal_access_tokens';

    /**
     * `HasApiTokens::createToken()` grava só os quatro primeiros; os três seguintes são
     * preenchidos pelo {@see \App\Services\Api\TokenApiService}, que é quem conhece o texto
     * em claro do token e quem clicou em emitir.
     */
    protected $fillable = [
        'name',
        'token',
        'abilities',
        'expires_at',
        'prefixo',
        'ultimos4',
        'criado_por_user_id',
    ];

    /** A conta dona do token. Atalho tipado sobre o `tokenable` polimórfico do Sanctum. */
    public function conta(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'tokenable_id');
    }

    public function criadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'criado_por_user_id');
    }

    /**
     * O token como a tela pode mostrá-lo: `od_a1b2c3d4…9f2a`.
     *
     * Token emitido antes destas colunas (ou por caminho que não passou pelo serviço) não tem
     * as pistas — e aí a resposta honesta é dizer que não há como identificá-lo, nunca inventar
     * um pedaço.
     */
    public function mascarado(): string
    {
        if ($this->prefixo === null || $this->ultimos4 === null) {
            return 'não identificado';
        }

        return $this->prefixo.'…'.$this->ultimos4;
    }

    /** Escopos concedidos, já sem o prefixo de namespace: `pesquisa-previa-bens`. */
    public function slugsPermitidos(): array
    {
        $prefixo = (string) config('api.tokens.escopo_prefixo');

        return array_values(array_map(
            fn (string $escopo) => str_starts_with($escopo, $prefixo)
                ? substr($escopo, strlen($prefixo))
                : $escopo,
            array_filter((array) $this->abilities, 'is_string'),
        ));
    }

    public function expirado(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
