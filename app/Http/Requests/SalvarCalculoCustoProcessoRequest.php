<?php

namespace App\Http\Requests;

use App\Models\ItemCustoProcesso;
use App\Services\CustoProcesso\MotorCustoProcesso;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validação do Cálculo de Custo de Processo. Ver docs/produtos/calculos/custo-processo.md.
 *
 * Mesmo relaxamento da calculadora irmã: na prévia ao vivo e nos exports o
 * título é opcional — o usuário vê o total antes de terminar o cabeçalho. Ao
 * salvar, a exigência volta.
 */
class SalvarCalculoCustoProcessoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    private function ehPrevia(): bool
    {
        return $this->routeIs('app.custo-processo.previa')
            || $this->routeIs('app.custo-processo.exportar.*');
    }

    public function rules(): array
    {
        $previa = $this->ehPrevia();

        return [
            'titulo' => [$previa ? 'nullable' : 'required', 'string', 'max:255'],

            // Escopo de conta: impede anexar (e, pela relação, ler) o cliente de
            // outro usuário. Mesmo guard anti-IDOR da atualização judicial.
            'cliente_id' => [
                'nullable', 'integer',
                Rule::exists('clientes', 'id')->where(
                    fn ($q) => $q->where('user_id', $this->user()?->id)
                ),
            ],

            'numero_processo' => ['nullable', 'string', 'max:255'],
            'descricao' => ['nullable', 'string'],
            'observacoes' => ['nullable', 'string'],

            'duracao_meses' => ['required', 'integer', 'min:1', 'max:'.MotorCustoProcesso::DURACAO_MAXIMA_MESES],
            // 31 é o teto físico do mês; passar disso não é "escritório puxado",
            // é digitação errada que multiplicaria o total inteiro.
            'dias_uteis_mes' => ['required', 'integer', 'min:1', 'max:31'],
            'semanas_mes' => ['required', 'numeric', 'min:0.1', 'max:5'],

            'itens' => ['array'],
            'itens.*.categoria' => ['required', Rule::in(ItemCustoProcesso::CATEGORIAS)],
            'itens.*.descricao' => ['required', 'string', 'max:255'],
            'itens.*.tipo' => ['required', Rule::in(ItemCustoProcesso::TIPOS)],
            'itens.*.quantidade' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'itens.*.horas' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            // Obrigatória só no tipo `hora`: é ela que diz em quantas unidades de
            // tempo as horas se repetem. Nos demais tipos a tela manda null.
            'itens.*.frequencia' => ['nullable', 'required_if:itens.*.tipo,hora', Rule::in(ItemCustoProcesso::FREQUENCIAS)],
            'itens.*.valor_unit_cents' => ['required', 'integer', 'min:0'],
            'itens.*.mes_inicio' => ['nullable', 'integer', 'min:1', 'max:'.MotorCustoProcesso::DURACAO_MAXIMA_MESES],
            'itens.*.meses' => ['nullable', 'integer', 'min:1', 'max:'.MotorCustoProcesso::DURACAO_MAXIMA_MESES],
            'itens.*.alocacao_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'itens.*.reembolsavel' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'duracao_meses' => 'duração do processo',
            'dias_uteis_mes' => 'dias úteis por mês',
            'semanas_mes' => 'semanas por mês',
        ];
    }

    public function messages(): array
    {
        return [
            'itens.*.descricao.required' => 'Toda linha de custo precisa de uma descrição.',
            'itens.*.frequencia.required_if' => 'Linha por hora precisa da frequência (por dia, semana, mês ou total).',
        ];
    }
}
