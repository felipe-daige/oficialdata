<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Whitelist do formulário do bônus. Opções saem de config/bonus_qualificacao.php. */
class EnviarBonusQualificacaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // gate de dono: EnforceAccountAccess (rota app.saldo.*)
    }

    public function rules(): array
    {
        $op = fn (string $campo) => array_keys(config("bonus_qualificacao.opcoes.$campo"));
        $slots = collect($op('dias'))->crossJoin($op('turnos'))->map(fn ($p) => $p[0].'_'.$p[1])->all();

        return [
            'ferramenta_atual' => ['required', Rule::in($op('ferramenta_atual'))],
            'gasto_mensal' => ['required', Rule::in($op('gasto_mensal'))],
            'tamanho_operacao' => ['required', Rule::in($op('tamanho_operacao'))],
            'usuarios' => ['required', Rule::in($op('usuarios'))],
            'consultas_prioritarias' => ['required', 'array', 'min:1'],
            'consultas_prioritarias.*' => ['string', Rule::in($op('consultas_prioritarias'))],
            'decisor' => ['required', Rule::in($op('decisor'))],
            'prazo_decisao' => ['required', Rule::in($op('prazo_decisao'))],
            'como_conheceu' => ['required', Rule::in($op('como_conheceu'))],
            'site_ou_instagram' => ['nullable', 'string', 'max:200'],
            'resolver_agora' => ['required', 'string', 'max:1000'],
            'disponibilidade' => ['required', 'array', 'min:1'],
            'disponibilidade.*' => ['string', Rule::in($slots)],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'Responda esta pergunta.',
            'min' => 'Escolha pelo menos uma opção.',
            'in' => 'Escolha uma das opções.',
        ];
    }
}
