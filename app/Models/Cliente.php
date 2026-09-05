<?php

namespace App\Models;

use App\Support\Documento;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Cliente extends Model
{
    use HasFactory;

    protected $table = 'clientes';

    protected $fillable = [
        'user_id',
        'tipo_pessoa',
        'documento',
        'nome',
        'razao_social',
        'nome_fantasia',
        'inscricao_estadual',
        'inscricao_municipal',
        'crt',
        'telefone',
        'email',
        'uf',
        'cep',
        'municipio',
        'endereco',
        'numero',
        'complemento',
        'bairro',
        'situacao_cadastral',
        'regime_tributario',
        'regime_tributario_nota',
        'regime_tributario_origem',
        'cnpj_matriz',
        'suframa',
        'codigo_municipal',
        'capital_social',
        'natureza_juridica',
        'porte',
        'data_inicio_atividade',
        'cnae_principal',
        'cnae_principal_descricao',
        'cnaes_secundarios',
        'qsa',
        'origem_tipo',
        'origem_ref',
        'ativo',
        'is_empresa_propria',
    ];

    protected $casts = [
        'ativo' => 'boolean',
        'is_empresa_propria' => 'boolean',
        'crt' => 'integer',
        'capital_social' => 'decimal:2',
        'data_inicio_atividade' => 'date',
        'cnaes_secundarios' => 'array',
        'qsa' => 'array',
        'origem_ref' => 'array',
    ];

    protected function documento(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => $value ? Documento::normalizar($value) : null,
        );
    }

    // Relacionamentos
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function score()
    {
        return $this->hasOne(ParticipanteScore::class, 'cliente_id');
    }

    public function participantes()
    {
        return $this->hasMany(Participante::class);
    }

    // Helpers

    /**
     * PF pelo DOCUMENTO (11 dígitos), não pela coluna `tipo_pessoa`.
     *
     * Espelha `Participante::is_cpf` e a regra que `PerfilCnpjViewData::cadastro` já aplicava
     * internamente: sem isso, as duas metades da mesma ficha discordavam quando a coluna
     * divergia do documento — título de PJ sobre campos de PF.
     */
    public function getIsCpfAttribute(): bool
    {
        return strlen(Documento::normalizar((string) $this->documento)) === 11;
    }

    public function isPessoaFisica(): bool
    {
        return $this->tipo_pessoa === 'PF';
    }

    public function isPessoaJuridica(): bool
    {
        return $this->tipo_pessoa === 'PJ';
    }

    /**
     * Nome canônico para exibição do cliente, respeitando o tipo de pessoa.
     *
     * Pessoa física é cadastrada em `nome` e não possui razão social. Para pessoa jurídica, a
     * razão social continua sendo a identidade principal, com os demais campos apenas como
     * fallback para cadastros legados ou incompletos.
     */
    public function nomeExibicao(): string
    {
        return trim((string) ($this->isPessoaFisica()
            ? ($this->nome ?: $this->razao_social)
            : ($this->razao_social ?: ($this->nome_fantasia ?: $this->nome))));
    }

    /**
     * Scope para filtrar empresas proprias do usuario.
     */
    public function scopeEmpresaPropria($query)
    {
        return $query->where('is_empresa_propria', true);
    }

    public function getDocumentoFormatadoAttribute(): string
    {
        $documento = Documento::normalizar($this->documento);

        if ($this->tipo_pessoa === 'PF') {
            // Formato CPF: 000.000.000-00
            return preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $documento);
        }

        // Formato CNPJ: 00.000.000/0000-00
        return preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $documento);
    }
}
