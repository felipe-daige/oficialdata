<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\Concerns\PreflightNascimento;
use App\Services\Consultas\Fontes\FonteCertidaoInfoSimples;
use App\Support\Cpf;

/**
 * Atestado de Antecedentes Criminais da SSP-SP. Dado pessoal SENSÍVEL (LGPD art. 11): a classe só
 * aparece e só roda com `advocacia.fontes_sensiveis.antecedentes_sp` ligado, e o controller ainda
 * exige a declaração de finalidade antes de cobrar.
 *
 * Contrato do painel InfoSimples, colado em 2026-07-29 — nenhuma chamada externa foi feita:
 * - obrigatórios: `nome`, `birthdate` (ISO), `genero` (**`MASCULINO` ou `FEMININO`**, grafia exata);
 * - documento, em UM dos dois ramos: `rg` + `rg_digito` + `rg_expedicao`, **ou** `cin_cpf` (o número
 *   do CPF, que é a Carteira de Identidade Nacional) + `cin_expedicao`;
 * - recomendados: `pai`, `mae`;
 * - `200` em `data[0]`: `atestado_codigo`, `conseguiu_emitir_certidao_negativa`,
 *   `emissao_datahora`, `normalizado_emissao_datahora`, `mensagem`, `site_receipt`;
 * - `611` e `612` são **billable**. Preço R$ 0,24.
 *
 * ⚠️ **A diferença de fundo com a irmã federal:** a `antecedentes-criminais/pf/emit` aceita o CPF
 * puro, esta exige o DOCUMENTO DE IDENTIDADE (RG com data de expedição, ou a data de expedição da
 * CIN). Não é campo que se descubra a partir do CPF — é dado que só quem tem o documento em mão
 * informa. Consequência de PRODUTO: esta fonte serve a caso em que o titular entrega os documentos
 * (admissão, locação, cadastro de inquilino), não à investigação de um terceiro. Está registrado em
 * `docs/verticais/advocacia/expansao-endpoints-sp-brasil.md` §F3.
 *
 * 🔴 **SMOKE 2026-07-30: RG de FORA de São Paulo é rejeitado.** RG `2410267` da SEJUSP/MS, com
 * nascimento/filiação/gênero corretos, devolveu **`607` (billable, R$ 0,24)** com
 * `errors: ["Os parâmetros 'rg' e 'rg_digito' informados são inválidos."]`. **Testados DOIS splits do
 * mesmo número — `241026`+`7` e `2410267`+`0` — com resposta IDÊNTICA (R$ 0,48 no total): não é o
 * dígito, é o RG.** Não insistir em outras combinações; a origem recusa o documento, não a grafia. A SSP-SP valida o RG
 * contra o formato/registro dela (8 dígitos + dígito), então **o atestado exige RG paulista** — ou o
 * ramo CIN, que é documento NACIONAL e usa o número do CPF. Consequência prática: `607` é `fatal`, e
 * `fatal` é estornável (`ResultadoFonte::ehFalhaEstornavel`), então o cliente com RG de outro estado
 * não fica pagando — mas a chamada queima R$ 0,24 nosso. Por isso o card avisa antes.
 *
 * ⚠️ `conseguiu_emitir_certidao_negativa: false` **não é "Positiva"** — no exemplo do painel ele vem
 * com `atestado_codigo`, `emissao_datahora` e `mensagem` todos vazios, ou seja, é falha de emissão.
 * Mesma regra do `pref/sp/sao-paulo/iptu` e do `PgeSpCndtFonte`: sem o atestado, INDETERMINADO. A
 * grafia da resposta POSITIVA (com antecedentes) é desconhecida até o primeiro smoke — e por isso a
 * classe nunca afirma "consta" por conta própria.
 */
class AntecedentesSpFonte extends FonteCertidaoInfoSimples
{
    use PreflightNascimento;

    /** Grafia aceita pela origem. Qualquer coisa fora disso não é chutada — a fonte fica INDISPONÍVEL. */
    private const GENEROS = ['MASCULINO', 'FEMININO'];

    public function chave(): string
    {
        return 'antecedentes_sp';
    }

    public function slug(): string
    {
        return 'antecedentes-criminais/sp';
    }

    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    public function pronta(): bool
    {
        return parent::pronta() && (bool) config('advocacia.fontes_sensiveis.antecedentes_sp', false);
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.antecedentes_sp', 1.00);
    }

    public function params(array $alvo): array
    {
        $params = [
            'nome' => trim((string) ($alvo['nome'] ?? $alvo['razao_social'] ?? '')),
            'birthdate' => trim((string) ($alvo['birthdate'] ?? '')),
            'genero' => $this->genero($alvo),
        ];

        // Só um ramo de documento vai no corpo: mandar RG e CIN juntos deixa a origem escolher, e
        // o que decide aqui é o que o usuário preencheu (RG tem precedência por ser o cadastro
        // histórico da SSP-SP).
        $params += $this->rgCompleto($alvo)
            ? [
                'rg' => $this->digitos($alvo['rg'] ?? ''),
                'rg_digito' => $this->digitos($alvo['rg_digito'] ?? ''),
                'rg_expedicao' => trim((string) ($alvo['rg_expedicao'] ?? '')),
            ]
            : [
                'cin_cpf' => Cpf::digitos($alvo['cpf'] ?? $alvo['documento'] ?? ''),
                'cin_expedicao' => trim((string) ($alvo['cin_expedicao'] ?? '')),
            ];

        // Opcionais, mas o painel recomenda: filiação é o que desambigua homônimo na base da SSP.
        // Grafia da origem é `pai`/`mae` — não `nome_pai`/`nome_mae`, como na federal.
        foreach (['pai' => 'nome_pai', 'mae' => 'nome_mae'] as $param => $campo) {
            $valor = trim((string) ($alvo[$campo] ?? ''));
            if ($valor !== '') {
                $params[$param] = $valor;
            }
        }

        return $params;
    }

    /**
     * A origem tem exatamente dois valores. Aceita o que o usuário digitou em qualquer caixa
     * ("masculino", "M", "Feminino") e devolve a grafia exata; devolve string vazia quando não
     * reconhece — daí `aplicavelPara()` barra sem cobrar, em vez de chutar um gênero.
     */
    private function genero(array $alvo): string
    {
        $bruto = trim((string) ($alvo['genero'] ?? ''));
        if ($bruto === '') {
            return '';
        }

        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $bruto);
        $texto = mb_strtoupper(trim($ascii !== false ? $ascii : $bruto));

        foreach (self::GENEROS as $valido) {
            if ($texto === $valido || $texto === $valido[0]) {
                return $valido;
            }
        }

        return '';
    }

    private function digitos(mixed $valor): string
    {
        return preg_replace('/\D/', '', (string) $valor) ?? '';
    }

    private function rgCompleto(array $alvo): bool
    {
        return $this->digitos($alvo['rg'] ?? '') !== ''
            && $this->digitos($alvo['rg_digito'] ?? '') !== ''
            && $this->dataIso($alvo['rg_expedicao'] ?? null) !== null;
    }

    private function cinCompleta(array $alvo): bool
    {
        return Cpf::valido(Cpf::digitos($alvo['cpf'] ?? $alvo['documento'] ?? ''))
            && $this->dataIso($alvo['cin_expedicao'] ?? null) !== null;
    }

    /**
     * `611` e `612` desta origem são BILLABLE: cada tentativa sem o documento custa R$ 0,24 e não
     * entrega nada. Barrar aqui é o que transforma cobrança em aviso gratuito.
     */
    public function aplicavelPara(array $alvo): bool
    {
        $params = $this->params($alvo);

        return $params['nome'] !== ''
            && $this->dataIso($params['birthdate']) !== null
            && $params['genero'] !== ''
            && ($this->rgCompleto($alvo) || $this->cinCompleta($alvo))
            && ! $this->nascimentoDivergeDaReceita($alvo);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        $aviso = $this->avisoDivergenciaNascimento($alvo);
        if ($aviso !== null) {
            return $aviso;
        }

        if ($this->genero($alvo) === '') {
            return 'O atestado da SSP-SP exige o gênero registrado no documento (masculino ou feminino).';
        }

        if (! $this->rgCompleto($alvo) && ! $this->cinCompleta($alvo)) {
            return 'O atestado da SSP-SP é emitido contra o documento de identidade: informe RG, '
                .'dígito e data de expedição, ou a data de expedição da CIN (Carteira de Identidade '
                .'Nacional, o documento com o número do CPF).';
        }

        return 'Antecedentes SP exigem nome, nascimento, gênero e o documento de identidade.';
    }

    protected function mapearSucesso(array $data): array
    {
        $emitiu = ! empty($data['conseguiu_emitir_certidao_negativa']);
        $codigo = trim((string) ($data['atestado_codigo'] ?? ''));

        return [
            // Atestado emitido é a resposta; sem ele NÃO se afirma nada — nem limpo, nem sujo.
            'status' => $emitiu && $codigo !== '' ? 'Negativa' : 'INDETERMINADO',
            'conseguiu_emitir' => $emitiu,
            'certidao_codigo' => $codigo !== '' ? $codigo : null,
            'emissao_data' => $this->preencherOuNulo($data['normalizado_emissao_datahora'] ?? null)
                ?? $this->preencherOuNulo($data['emissao_datahora'] ?? null),
            'mensagem' => $this->preencherOuNulo($data['mensagem'] ?? null)
                ?? ($emitiu && $codigo === ''
                    ? 'A SSP-SP indicou emissão, mas não devolveu o código do atestado: sem o '
                        .'documento não é possível afirmar que nada consta.'
                    : null),
        ];
    }

    /** String vazia da origem (o exemplo do painel vem cheio delas) não é valor — é ausência. */
    private function preencherOuNulo(mixed $valor): ?string
    {
        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }
}
