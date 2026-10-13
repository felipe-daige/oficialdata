<?php

namespace App\Http\Requests;

use App\Services\Correcao\AssistenteSentenca;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validação da atualização de débito judicial. Ver docs/produtos/calculos/atualizacao-judicial.md.
 *
 * A prévia ao vivo (`...previa`) usa AS MESMAS regras, com dois relaxamentos:
 * título e o par índice/data de correção são opcionais lá — o usuário vê números
 * antes de terminar de preencher o cabeçalho. Ao salvar, a exigência volta.
 */
class SalvarCalculoAtualizacaoRequest extends FormRequest
{
    /** Índices aceitos — espelha os slugs servidos por RepositorioIndices. */
    private const INDICES = ['inpc', 'ipca', 'igpm', 'igpdi', 'inccdi', 'ipcae', 'selic', 'poupanca', 'tr', 'cdi', 'tjlp'];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    private function ehPrevia(): bool
    {
        return $this->routeIs('app.atualizacao-judicial.previa')
            || $this->routeIs('app.atualizacao-judicial.exportar.*');
    }

    public function rules(): array
    {
        $previa = $this->ehPrevia();

        return [
            'titulo' => [$previa ? 'nullable' : 'required', 'string', 'max:255'],

            // Escopo de conta: impede anexar (e, pela relação, ler) o cliente de
            // outro usuário — o equivalente local do guard anti-IDOR do jusdock.
            'cliente_id' => [
                'nullable', 'integer',
                Rule::exists('clientes', 'id')->where(
                    fn ($q) => $q->where('user_id', $this->user()?->id)
                ),
            ],

            'descricao_causa' => ['nullable', 'string'],
            'parte_autora' => ['nullable', 'string', 'max:255'],
            'parte_re' => ['nullable', 'string', 'max:255'],
            'numero_processo' => ['nullable', 'string', 'max:255'],
            'observacoes' => ['nullable', 'string'],

            'valor_causa_base_cents' => ['nullable', 'integer', 'min:0'],
            'data_base' => ['nullable', 'date'],

            'regime' => ['nullable', Rule::in(['taxa_legal', 'tema810', 'personalizado', 'selic_pura', 'ipca_puro'])],
            'juros_composto' => ['nullable', 'boolean'],
            'juros_taxa_mensal' => ['nullable', 'numeric', 'min:0', 'max:100'],

            // Sem o par `required_with` que o jusdock usava entre estes dois campos:
            // fora do regime personalizado é o PRÓPRIO regime que dita o índice
            // (Taxa Legal→IPCA, Tema 810→IPCA-E, SELIC pura→SELIC), e a tela manda
            // `indice_correcao: null` nesses casos. Com a regra pareada, salvar
            // qualquer regime não-personalizado com "corrigir até" preenchido
            // devolvia 422 — cravado em teste.
            'indice_correcao' => ['nullable', Rule::in(self::INDICES)],
            'data_correcao' => ['nullable', 'date'],

            'multa_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'multa_sobre_juros' => ['nullable', 'boolean'],
            'honorarios_sobre_multa' => ['nullable', 'boolean'],

            'tipo_sucumbenciais' => ['nullable', Rule::in(['percentual', 'fixo'])],
            'pct_sucumbenciais' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'sucumbenciais_fixo_cents' => ['nullable', 'integer', 'min:0'],
            'tipo_contratados' => ['nullable', Rule::in(['percentual', 'fixo'])],
            'pct_contratados' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'contratados_fixo_cents' => ['nullable', 'integer', 'min:0'],
            'pct_cumprimento' => ['nullable', 'numeric', 'min:0', 'max:100'],

            'lancamentos' => ['array'],
            'lancamentos.*.tipo' => ['required', Rule::in(['debito', 'credito', 'custas', 'despesas'])],
            'lancamentos.*.descricao' => ['nullable', 'string', 'max:255'],
            'lancamentos.*.valor_cents' => ['required', 'integer', 'min:0'],
            'lancamentos.*.data' => ['nullable', 'date'],
            'lancamentos.*.data_inicio_juros' => ['nullable', 'date'],

            'fases' => ['nullable', 'array'],
            'fases.*.data_inicio' => ['nullable', 'date'],
            'fases.*.indice' => ['required_with:fases', Rule::in([...self::INDICES, 'nenhum'])],
            'fases.*.juros_taxa_mensal' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'fases.*.juros_composto' => ['nullable', 'boolean'],
            // Série usada como taxa de juros de mora (art. 1º-F da Lei 9.494/97).
            'fases.*.juros_indice' => ['nullable', Rule::in(['poupanca', 'poupanca_juros', 'taxa_legal'])],
            'fases.*.rotulo' => ['nullable', 'string', 'max:255'],
        ] + AssistenteSentenca::regras();
    }

    public function messages(): array
    {
        return AssistenteSentenca::mensagens();
    }

    /**
     * Com respostas do assistente, o payload de cálculo é DERIVADO delas e sobrescreve o que a tela
     * mandou (campo derivado nunca é aceito da tela — docs/produtos/calculos/README.md). Roda depois
     * da validação para o tradutor só receber resposta válida.
     */
    protected function passedValidation(): void
    {
        $respostas = $this->input('respostas_assistente');

        if (AssistenteSentenca::versaoValida($respostas)) {
            $this->merge(AssistenteSentenca::payload($respostas));
        } else {
            // Regra do assistente; o avançado não a liga pela tela.
            $this->merge(['custas_na_base_523' => false]);
        }
    }

    /**
     * Fases (da 2ª em diante) exigem data e devem ser estritamente crescentes.
     * Sem isso, `faseAtiva()` resolveria a fase vigente pela ordem errada e o
     * cálculo aplicaria o índice de um período no outro — silenciosamente.
     */
    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $validator->after(function ($v) {
            $r = $this->input('respostas_assistente.respostas', []);
            if (is_array($r) && ($r['pagamento'] ?? null) === 'parcelado' && ($r['personalizar_vencimentos'] ?? false)) {
                $datasVencimento = $r['vencimentos'] ?? [];
                $chave = 'respostas_assistente.respostas.vencimentos';
                if (is_array($datasVencimento)) {
                    if (count($datasVencimento) !== (int) ($r['quantidade_parcelas'] ?? 0)) {
                        $v->errors()->add($chave, 'Informe exatamente um vencimento por parcela.');
                    }
                    // Não interpretar datas inválidas; as regras acima já as recusam.
                    if (! $v->errors()->has($chave.'.*') && ! $v->errors()->has($chave)) {
                        foreach (array_values($datasVencimento) as $i => $data) {
                            if ($i > 0 && $data <= $datasVencimento[$i - 1]) {
                                $v->errors()->add($chave.'.'.$i, 'Cada vencimento precisa ser posterior ao da parcela anterior.');
                            }
                        }
                    }
                }
            }

            $fases = $this->input('fases', []);
            if (! is_array($fases) || $fases === []) {
                return;
            }

            $datas = [];
            foreach (array_values($fases) as $i => $f) {
                if ($i === 0) {
                    continue; // 1ª fase é aberta (início ignorado).
                }
                $d = $f['data_inicio'] ?? null;
                if (empty($d)) {
                    $v->errors()->add("fases.$i.data_inicio", 'A partir da 2ª fase, a data de início é obrigatória.');

                    continue;
                }
                // Normaliza p/ Y-m-d: a regra `date` aceita formatos não-padronizados
                // (ex.: 2022-9-1) e o sort lexicográfico de strings cruas erraria a ordem.
                $datas[] = \Carbon\Carbon::parse($d)->toDateString();
            }

            $ordenado = $datas;
            sort($ordenado);
            if ($datas !== $ordenado || count($datas) !== count(array_unique($datas))) {
                $v->errors()->add('fases', 'As fases devem ter datas de início estritamente crescentes.');
            }
        });
    }
}
