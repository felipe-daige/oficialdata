<?php

namespace App\Models;

use App\Support\TelefoneBr;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsappConversa extends Model
{
    protected $table = 'whatsapp_conversas';

    protected $guarded = [];

    protected $casts = [
        'ultima_mensagem_em' => 'datetime',
    ];

    /**
     * Como o contato aparece na tela, em ordem de confiança: o apelido que o agente escreveu vence
     * tudo (é a única identificação possível de um `@lid` puro), depois o nome do próprio WhatsApp,
     * depois o telefone formatado. Fonte ÚNICA — lista, thread e modal liam isso de três jeitos
     * diferentes e o apelido teria de ser somado nos três.
     */
    public function rotulo(): string
    {
        return match (true) {
            filled($this->apelido) => $this->apelido,
            filled($this->nome_perfil) => $this->nome_perfil,
            filled($this->telefone_e164) => TelefoneBr::formatar($this->telefone_e164),
            default => 'Contato sem nome',
        };
    }

    /**
     * Link para a ficha do cadastro vinculado — **só quando quem olha consegue abrir**.
     *
     * 🔴 O inbox cruza TODOS os tenants (é interno da OficialData) mas a ficha de
     * `clientes`/`participantes` filtra por `user_id`: o vínculo pode apontar para o cadastro de
     * outro usuário, e aí o botão levava a um 404. Devolver `null` nesse caso é o que faz o botão
     * sumir em vez de quebrar.
     *
     * ⚠️ As URIs são SINGULARES (`/app/cliente/{id}`, `/app/participante/{id}`) — `/app/clientes/{id}`
     * não existe, e era o que o botão usava.
     *
     * @return array{url: string, nome: string}|null
     */
    public function cadastroVisivelPara(?int $userId): ?array
    {
        if ($userId === null) {
            return null;
        }

        if ($this->cliente_id !== null) {
            $cliente = Cliente::where('id', $this->cliente_id)->where('user_id', $userId)->first();

            if ($cliente !== null) {
                return [
                    'url' => route('app.cliente.detalhes', ['id' => $cliente->id], false),
                    'nome' => (string) ($cliente->razao_social ?: $cliente->nome_fantasia ?: $cliente->documento),
                ];
            }
        }

        if ($this->participante_id !== null) {
            $participante = Participante::where('id', $this->participante_id)->where('user_id', $userId)->first();

            if ($participante !== null) {
                return [
                    'url' => route('app.participante', ['id' => $participante->id], false),
                    'nome' => (string) ($participante->razao_social ?: $participante->nome ?: $participante->documento),
                ];
            }
        }

        return null;
    }

    public function mensagens(): HasMany
    {
        return $this->hasMany(WhatsappMensagem::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function participante(): BelongsTo
    {
        return $this->belongsTo(Participante::class);
    }

    public function atribuidoA(): BelongsTo
    {
        return $this->belongsTo(User::class, 'atribuido_a');
    }
}
