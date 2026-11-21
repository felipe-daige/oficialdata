<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\HasApiTokens;

class Account extends Model
{
    /**
     * 🔴 O token da API pertence à CONTA, e é por isso que o trait está AQUI e não no `User`
     * (que é onde a documentação do Sanctum o põe por padrão).
     *
     * Token de pessoa morre quando ela sai da empresa: o `cascadeOnDelete` do membership
     * derrubaria a integração do cliente num dia em que ninguém tocou em código. Quem clicou
     * em emitir fica registrado em `personal_access_tokens.criado_por_user_id` e na trilha da
     * conta — autoria do ato, não posse da credencial.
     *
     * §1.1 de docs/plataforma/api/padrao-de-implementacao.md.
     */
    use HasApiTokens;

    protected $fillable = ['owner_user_id', 'nome', 'webhook_url', 'webhook_segredo'];

    /**
     * 🔴 `api_liberada_em` fica FORA do `$fillable` de propósito. Ela é o gate de maturidade da
     * API (ver `App\Support\AcessoApi`), e um `fill()` de formulário de conta não pode
     * atravessá-lo por engano: quem libera é `AdminAcaoService::definirAcessoApi`, que escreve
     * pelo `forceFill` e deixa motivo na trilha administrativa.
     *
     * 🔴 `fontes_sensiveis_liberadas` fica fora pelo MESMO motivo, e o risco é maior: é o gate que
     * decide se esta conta pode consultar dado pessoal de terceiro (ver `App\Support\FonteSensivel`).
     * Quem escreve é `AdminAcaoService::definirFontesSensiveis`, também por `forceFill` e com
     * motivo na trilha.
     */
    protected $casts = [
        'api_liberada_em' => 'datetime',
        'api_pedida_em' => 'datetime',
        'fontes_sensiveis_liberadas' => 'array',
        // Fora do `$fillable` pelo mesmo motivo: gate da Clara, escrito só pelo AdminAcaoService.
        'assistente_liberado_em' => 'datetime',
    ];

    /**
     * 🔴 O segredo do webhook NUNCA sai numa serialização automática. Ele é gravado em claro (é com
     * ele que assinamos o que enviamos, então hash o tornaria inútil), e por isso a proteção tem de
     * ser aqui: um `toArray()` numa resposta de API ou num log entregaria a chave de assinatura.
     * Quem precisa mostrá-lo ao dono, uma vez, lê a coluna explicitamente.
     */
    protected $hidden = ['webhook_segredo'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(AccountMember::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(AccountInvitation::class);
    }

    public function activeInvitations(): HasMany
    {
        return $this->invitations()
            ->whereNull('aceito_em')
            ->whereNull('revogado_em')
            ->where('expira_em', '>', now());
    }
}
