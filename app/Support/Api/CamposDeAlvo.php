<?php

namespace App\Support\Api;

use App\Services\Api\Contracts\EspecificacaoApi;
use App\Support\EscopoConsulta;
use Illuminate\Http\Request;

/**
 * Quais campos do payload endereçam o ALVO de uma chamada da API pública — e a leitura deles.
 *
 * 🔴 **Existe porque os dois montadores de alvo já divergiram.** O `ExecutarConsultaController`
 * ganhou em 2026-08-31 a leitura dos parâmetros que a SPEC publica (o caso do `imovel_finalidade`
 * das duas do RI Digital: declaração jurídica ao cartório, documentada, aceita pela fonte e
 * silenciosamente descartada — todo pedido saía no padrão). O `OrcamentoController` não ganhou, e
 * ficou orçando um alvo com menos campos do que o que é executado. Orçar num formato próprio é
 * orçar outra coisa, e é o defeito que o endpoint de orçamento existe para não ter.
 *
 * Três fontes de nome, unidas aqui:
 *
 * 1. {@see EscopoConsulta::TODOS} — onde consultar (UF, município, comarca), escolha do usuário.
 * 2. Os parâmetros que a `EspecificacaoApi` publica — é a spec que diz ao cliente o que o payload
 *    aceita, então é ela que manda. Inclui o OPCIONAL, que não aparece em `requisitos_alvo`.
 * 3. `advocacia.requisitos_alvo` — o que cada fonte EXIGE para rodar.
 *
 * §1.3 de docs/plataforma/api/padrao-de-implementacao.md.
 */
final class CamposDeAlvo
{
    /**
     * Nomes que os controllers já tratam por nome próprio, e que por isso NÃO viram campo de alvo.
     *
     * A exclusão não é higiene: `cpf_cnpj` já virou o documento normalizado e validado, `nome` e
     * `finalidade` alimentam o cadastro do alvo (LGPD) e `cliente_id` decide o dono. Copiar
     * qualquer um para dentro do alvo criaria um segundo valor para o mesmo conceito, que é como
     * um deles passa a divergir.
     *
     * @var list<string>
     */
    private const PROPRIOS = ['cpf_cnpj', 'nome', 'finalidade', 'cliente_id'];

    /**
     * Lê do payload os campos que endereçam o alvo, já normalizados.
     *
     * @return array<string, string>
     */
    public static function daRequisicao(Request $request, ?EspecificacaoApi $spec = null): array
    {
        $alvo = [];

        foreach (self::nomes($spec) as $campo) {
            $valor = trim((string) $request->input($campo, ''));
            $alvo[$campo] = self::ehUf($campo) ? strtoupper($valor) : $valor;
        }

        // Na API não há cadastro por trás do payload: todo escopo que veio preenchido foi
        // escolhido por quem chamou, e o cadastral da Receita não pode reescrevê-lo no job.
        $alvo[EscopoConsulta::CHAVE_ESCOLHIDOS] = EscopoConsulta::escolhidos($alvo);

        return $alvo;
    }

    /**
     * Todo nome de campo de alvo que esta chamada pode trazer.
     *
     * @return list<string>
     */
    public static function nomes(?EspecificacaoApi $spec = null): array
    {
        return array_values(array_unique(array_merge(
            EscopoConsulta::TODOS,
            self::daSpec($spec),
            ...array_values(array_map(
                fn ($lista) => (array) $lista,
                (array) config('advocacia.requisitos_alvo', []),
            )),
        )));
    }

    /**
     * Nomes de parâmetro publicados pela spec que endereçam o alvo.
     *
     * @return list<string>
     */
    private static function daSpec(?EspecificacaoApi $spec): array
    {
        if ($spec === null) {
            return [];
        }

        $campos = [];

        foreach ($spec->parametros() as $parametro) {
            $nome = (string) ($parametro['nome'] ?? '');

            // Cabeçalho HTTP documentado na mesma tabela (`Idempotency-Key`): tem hífen e
            // maiúscula, nunca é campo de corpo. O formato é o filtro mais honesto aqui.
            if ($nome === '' || in_array($nome, self::PROPRIOS, true) || ! preg_match('/^[a-z][a-z0-9_]*$/', $nome)) {
                continue;
            }

            $campos[] = $nome;
        }

        return $campos;
    }

    /** `uf`, `imovel_uf`, `uf_sede`: todos viajam em maiúscula. */
    private static function ehUf(string $campo): bool
    {
        return str_starts_with($campo, 'uf') || str_ends_with($campo, '_uf');
    }
}
