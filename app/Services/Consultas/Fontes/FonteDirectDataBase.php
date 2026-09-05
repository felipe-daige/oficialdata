<?php

namespace App\Services\Consultas\Fontes;

use App\Services\Consultas\Contracts\Fonte;
use App\Support\Documento;

/**
 * Base das fontes servidas pela **Direct Data v3** — espelha a `FonteInfoSimplesBase`, mas para o
 * envelope e o gate do outro provedor.
 *
 * Contrato: docs/provedores/directdata/README.md.
 *
 * Três diferenças que a subclasse herda de graça:
 *
 * 1. **Envelope `{ metaDados, retorno }`.** O payload útil é `retorno`, não `data[0]`.
 * 2. **Sem comprovante.** Nenhuma das fontes candidatas aceita `GERARCOMPROVANTE` (58 de 146
 *    aceitam; nenhuma das nossas). São fontes de **descoberta**, não de prova — não alimentam
 *    `certidoes` nem viram documento anexável. Quem tem fé pública é a certidão, outro produto.
 * 3. **Gate próprio**: `consultas.directdata_ativo` + token, na mesma forma do gate InfoSimples.
 *    Fonte nova continua também atrás de `advocacia.fontes_publicas_liberadas`.
 *
 * 🔴 **`status_consulta` é obrigatório, não enfeite** (corrigido em 2026-08-27). É por ele que o
 * `ProcessarConsultaJob` decide gerar o comprovante NOSSO para quem implementa
 * `FonteSemComprovanteDaOrigem` — e a Direct Data é toda ela sem comprovante da origem
 * (`urlComprovante: null`, §5 do contrato). Enquanto esta base não gravava o campo, a consulta que
 * ACHAVA saía sem documento nenhum e a que não achava ganhava PDF pela evidência de "nada consta":
 * o sinal invertido que o lote 372 já tinha custado uma vez. Vocabulário idêntico ao da
 * `FonteDadosInfoSimples` — SUCESSO · NAO_ENCONTRADO · INDISPONIVEL.
 */
abstract class FonteDirectDataBase implements Fonte
{
    abstract public function chave(): string;

    abstract public function slug(): string;

    abstract public function custoCreditos(): float;

    /** Recebe o `retorno` já desembrulhado. */
    abstract protected function mapearSucesso(array $retorno): array;

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'directdata';
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.directdata_ativo', false)
            && filled(config('consultas.providers.directdata.token'))
            && $this->validadaParaPublico();
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function aplicavelPara(array $alvo): bool
    {
        return true;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Cobertura indisponível para este alvo no provedor.';
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    /**
     * Params da Direct Data são MAIÚSCULOS (`CPF`, `CNPJ`, `PLACA`) — não é estilo, é o nome do
     * parâmetro no OpenAPI. Minúsculo devolve `400`.
     */
    public function params(array $alvo): array
    {
        $documento = Documento::normalizar((string) ($alvo['documento'] ?? '')) ?? '';

        // Normaliza os DOIS ramos, como a FonteInfoSimplesBase que esta espelha. Máscara passando
        // adiante volta HTTP 400 do provedor — erro que parece do alvo e é nosso.
        $so = fn (mixed $v) => preg_replace('/\D/', '', (string) $v) ?? '';

        return strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) === 'PF'
            ? ['CPF' => $so($alvo['cpf'] ?? $documento)]
            : ['CNPJ' => $so($alvo['cnpj'] ?? $documento)];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'indisponivel' || isset($raw['_motivo'])) {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->mensagem($raw) ?? 'Não consultado.',
            ]);
        }

        // 503 = "Consulta em Manutenção" declarada pela origem. Diferente da InfoSimples, aqui o
        // provedor AVISA — então a fonte fica INDISPONÍVEL sozinha, sem gate por env.
        if ($status === 'indeterminado') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $this->mensagem($raw) ?? 'A consulta está em manutenção na origem.',
            ]);
        }

        // 404 = nada consta. Numa busca de bens é o retorno mais comum, e tratá-lo como falha
        // faria alvo sem patrimônio parecer consulta quebrada.
        if ($status === 'nao_encontrado') {
            return $this->bloco([
                'status' => 'Negativa',
                'status_consulta' => 'NAO_ENCONTRADO',
                'nada_consta' => true,
                'mensagem' => $this->mensagem($raw) ?? 'Nada consta para este documento.',
            ]);
        }

        if ($status !== 'sucesso') {
            return $this->bloco([
                'status' => 'NAO_CONSULTADA',
                'mensagem' => $this->mensagem($raw) ?? 'A consulta não pôde ser concluída.',
            ]);
        }

        $retorno = is_array($raw['retorno'] ?? null) ? $raw['retorno'] : [];
        $bloco = $this->mapearSucesso($retorno);

        // 🔴 `200` da origem NÃO é o mesmo que resposta à pergunta. `mapearSucesso()` devolve
        // INDETERMINADO quando o corpo vem sem o campo que decide o veredito (`constaObito`,
        // `constamProtestos`), e carimbar SUCESSO ali fazia a não-resposta virar afirmação: a fita
        // do detalhe pinta "Nenhum registro" em teal (`ResultadoDetalhePresenter::CONTAGEM_STRIP`
        // dispara em SUCESSO/NAO_ENCONTRADO) e o job emite comprovante sintético
        // (`ProcessarConsultaJob`, mesmo par de valores) — papel e chip afirmando "não consta óbito"
        // sobre uma origem que não disse. O `status_consulta` acompanha o veredito do bloco.
        return $this->bloco($bloco + [
            'status_consulta' => ($bloco['status'] ?? null) === 'INDETERMINADO'
                ? 'INDETERMINADO'
                : 'SUCESSO',
        ]);
    }

    protected function validadaParaPublico(): bool
    {
        return in_array(
            $this->chave(),
            (array) config('advocacia.fontes_publicas_liberadas', []),
            true,
        );
    }

    protected function bloco(array $dados): array
    {
        return [
            $this->chave() => $dados,
            'consultas_realizadas' => [$this->chave()],
        ];
    }

    /** A mensagem da Direct Data vive em `metaDados.mensagem` — não há `errors[]`. */
    protected function mensagem(array $raw): ?string
    {
        $mensagem = trim((string) ($raw['metaDados']['mensagem'] ?? ''));

        return $mensagem === '' ? null : $mensagem;
    }

    protected function texto(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto;
    }
}
