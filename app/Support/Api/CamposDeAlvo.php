<?php

namespace App\Support\Api;

use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Api\EspecificacaoApiBase;
use App\Services\Consultas\Cartorio\CatalogoServentias;
use App\Services\Consultas\Cartorio\CoberturaOnr;
use App\Services\Consultas\Cartorio\ResolvedorEnderecoImovel;
use App\Support\Consultas\Cnm;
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
     * A exclusão não é higiene: `cpf_cnpj` já virou o documento normalizado e validado, `nome`
     * alimenta o cadastro do alvo e `cliente_id` decide o dono. Copiar qualquer um para dentro do
     * alvo criaria um segundo valor para o mesmo conceito, que é como um deles passa a divergir.
     *
     * 🔴 **`finalidade` FICA nesta lista mesmo tendo saído da API em 2026-11-09.** Nenhuma spec a
     * publica e o controller não a valida mais, mas esta leitura é feita do REQUEST cru: integração
     * antiga que ainda mande o campo encontraria nele um nome não reservado, e ele viraria campo de
     * alvo — exatamente o que a lista existe para impedir. Sai daqui só quando ninguém mais mandar.
     *
     * @var list<string>
     */
    private const PROPRIOS = ['cpf_cnpj', 'nome', 'finalidade', 'cliente_id'];

    /** Quantos candidatos cabem no motivo antes de ele deixar de caber numa linha de `errors[]`. */
    private const CANDIDATOS_NO_MOTIVO = 10;

    /**
     * Lê do payload os campos que endereçam o alvo, já normalizados.
     *
     * 🔴 `array<string, mixed>`, não `array<string, string>`: a recusa de endereçamento do RI
     * Digital acrescenta `_serventia_indefinida`, que é array.
     *
     * @return array<string, mixed>
     */
    public static function daRequisicao(Request $request, ?EspecificacaoApi $spec = null): array
    {
        $alvo = [];

        foreach (self::nomes($spec) as $campo) {
            $valor = trim((string) $request->input($campo, ''));
            $alvo[$campo] = self::ehUf($campo) ? strtoupper($valor) : $valor;
        }

        // 🔴 O que a SPEC fixa vence o payload, e por isso vem DEPOIS do laço acima
        // ({@see EspecificacaoApiBase::alvoFixo()}). É a mesma ordem — e o mesmo motivo — de
        // `canal` e `user_id` no `montarAlvo()`: em `/v1/consultas/cnd-estadual-sp` quem decide a
        // UF é a rota, e um `uf` no corpo não pode desviar a execução para outro estado.
        //
        // Antes de `escolhidos()` de propósito: a UF da rota é escolha deliberada, então o
        // cadastral da Receita não pode reescrevê-la no job — exatamente como a que o cliente manda.
        foreach (($spec instanceof EspecificacaoApiBase ? $spec->alvoFixo() : []) as $campo => $valor) {
            $texto = trim((string) $valor);
            $alvo[$campo] = self::ehUf($campo) ? strtoupper($texto) : $texto;
        }

        // Na API não há cadastro por trás do payload: todo escopo que veio preenchido foi
        // escolhido por quem chamou, e o cadastral da Receita não pode reescrevê-lo no job.
        $alvo[EscopoConsulta::CHAVE_ESCOLHIDOS] = EscopoConsulta::escolhidos($alvo);

        return self::enderecarImovel($alvo, $spec);
    }

    /**
     * Resolve a SERVENTIA do pedido registral, e é no fim do montador COMUM por um motivo de
     * dinheiro: `OrcamentoController` e `ExecutarConsultaController` leem o alvo por
     * `daRequisicao()`, então resolver aqui — num lugar só — é o que faz o orçamento e a cobrança
     * falarem do mesmo imóvel. Resolvido dentro do endpoint que cobra, o orçamento responderia
     * sobre outro endereço, que é exatamente o defeito que esta classe existe para não ter.
     *
     * Só as duas do RI Digital, e quem decide é a `chaveFonte()` da spec contra
     * {@see CoberturaOnr::FONTE_SERVICO} — nunca uma lista de slugs escrita à mão, que ficaria
     * calada na terceira fonte de cartório.
     *
     * `advocacia.requisitos_alvo` segue INTACTO de propósito: `imovel_cartorio`,
     * `imovel_municipio` e `imovel_uf` ficam materializados aqui, antes de a `AplicabilidadeMatriz`
     * ler o alvo, então o pedido por CNS/CNM passa pela mesma exigência de sempre em vez de pedir
     * uma validação condicional paralela.
     *
     * @param  array<string, mixed>  $alvo
     * @return array<string, mixed>
     */
    private static function enderecarImovel(array $alvo, ?EspecificacaoApi $spec): array
    {
        $servico = CoberturaOnr::FONTE_SERVICO[(string) $spec?->chaveFonte()] ?? null;

        if ($servico === null) {
            return $alvo;
        }

        $cnm = Cnm::de(self::conteudo($alvo, 'imovel_matricula'));
        $cns = self::conteudo($alvo, 'imovel_cns');
        $cartorio = self::conteudo($alvo, 'imovel_cartorio');

        // 🔴 CNM e CNS apontando para serventias diferentes é CONTRADIÇÃO, não preferência. O
        // resolvedor decidiria pelo CNS (é a precedência dele) e a matrícula curta do CNM seguiria
        // para a OUTRA serventia: número de cara verdadeira, ato pago, cartório errado, sem
        // estorno. Normalizar às cegas é o erro caro aqui; recusar de graça é o desfecho honesto.
        if ($cnm !== null && $cns !== '' && $cnm['cns'] !== $cns) {
            return self::serventiaIndefinida($alvo, sprintf(
                'O CNM enviado em imovel_matricula pertence à serventia de CNS %s, e o imovel_cns '
                    .'enviado é %s: os dois endereçam serventias diferentes, e um ato registral pedido '
                    .'na errada não estorna. Envie só um dos dois, o CNM, que já carrega a serventia, '
                    .'ou o imovel_cns com o número local da matrícula.',
                $cnm['cns'],
                $cns,
            ));
        }

        // 🔴 CNS com `imovel_cartorio` explícito: a precedência 1 vence e o CNS é IGNORADO em
        // silêncio — o ato sai pago na serventia do trio enquanto quem chamou mandou outra, e pode
        // muito bem acreditar que o CNS decidiu. Não é preferência, é contradição, igual à de
        // CNM × CNS. E a doc publica os dois formatos no mesmo bloco de exemplo, então o payload
        // ruim é fácil de produzir copiando a página.
        if ($cns !== '' && $cartorio !== '' && ! self::cnsConfereComOCartorio($cns, $alvo, $servico)) {
            return self::serventiaIndefinida($alvo, sprintf(
                'O imovel_cns enviado (%s) e o imovel_cartorio enviado (%s) não são a mesma serventia no '
                    .'catálogo medido, ou a serventia do trio ainda não tem o CNS lido. Endereçar por dois '
                    .'caminhos ao mesmo tempo faria o ato sair pago num cartório que você não escolheu, e '
                    .'emolumento não estorna. Envie SÓ o imovel_cns, ou SÓ imovel_cartorio com '
                    .'imovel_municipio e imovel_uf.',
                $cns,
                $cartorio,
            ));
        }

        // 🔴 CNM com `imovel_cartorio` explícito: quem endereça é o cliente (precedência 1), e os
        // 16 dígitos do CNM NÃO podem seguir como número de matrícula (a origem recusa, FATURADO)
        // nem ser encurtados no escuro — a matrícula local do CNM plausivelmente EXISTE na
        // serventia vizinha, e aí o ato sairia pago no cartório errado com um número de cara
        // verdadeira. Só encurtamos quando o catálogo medido confirma que o CNS do CNM é
        // exatamente aquela serventia; sem confirmação, recusa de graça.
        if ($cnm !== null && $cartorio !== '' && ! self::cnsConfereComOCartorio($cnm['cns'], $alvo, $servico)) {
            return self::serventiaIndefinida($alvo, sprintf(
                'O imovel_matricula enviado é um CNM da serventia de CNS %s, e o imovel_cartorio enviado '
                    .'(%s) não é essa serventia no catálogo medido, ou ela ainda não tem o CNS lido. Como o '
                    .'número local do CNM pode existir também no cartório vizinho, pedir assim arriscaria um '
                    .'ato pago na serventia errada, que não estorna. Envie o CNM SOZINHO, que já carrega a '
                    .'serventia, ou o número simples da matrícula junto com imovel_cartorio, imovel_municipio '
                    .'e imovel_uf.',
                $cnm['cns'],
                $cartorio,
            ));
        }

        $alvo = app(ResolvedorEnderecoImovel::class)->resolver($alvo, $servico);

        if (isset($alvo[ResolvedorEnderecoImovel::CHAVE_INDEFINIDA])) {
            $alvo[ResolvedorEnderecoImovel::CHAVE_INDEFINIDA]['motivo'] = self::motivoComCandidatos(
                (array) $alvo[ResolvedorEnderecoImovel::CHAVE_INDEFINIDA],
            );

            // Recusa não reescreve nada: o alvo volta como veio, com o CNM inteiro no campo. Um
            // pedido que não vai sair não ganha matrícula pela metade.
            return $alvo;
        }

        // A matrícula só é REESCRITA quando a serventia do CNM está confirmada — nunca por o valor
        // "parecer" um CNM:
        //
        // - CNM sozinho: foi ele que endereçou (precedência 3) e o próprio resolvedor já encurtou;
        // - CNM + `imovel_cns` IGUAL: mesma serventia por construção (diferente já foi recusado);
        // - CNM + `imovel_cartorio`: só chega aqui se o catálogo confirmou a serventia acima.
        //
        // 🔴 Fora desses casos não se toca no campo. Reescrever porque o valor tem 16 dígitos foi o
        // defeito que esta linha já teve: `21916` preenchido com zeros à esquerda — payload legítimo
        // pelo contrato publicado — virava matrícula `219`, e o emolumento saía pago por OUTRO
        // documento na serventia certa, sem nada a jusante perceber. Hoje `Cnm::de()` recusa CNS
        // zerado, e esta condição é a segunda tranca.
        if ($cnm !== null && ($cartorio !== '' || $cns !== '')) {
            $alvo['imovel_matricula'] = $cnm['matricula'];
        }

        return $alvo;
    }

    /**
     * O CNS enviado (ou o do CNM) é a MESMA serventia que o cliente endereçou à mão?
     *
     * Uma comparação para os DOIS casos — `imovel_cns` + `imovel_cartorio` e CNM +
     * `imovel_cartorio` —, porque a pergunta é a mesma e duas cópias dela divergiriam no primeiro
     * ajuste.
     *
     * Identidade, não aptidão: compara o `ordinal` com o `imovel_cartorio` enviado e, quando o
     * `imovel_municipio` vem preenchido, a grafia dele contra `opcao_cidade` **ou** `municipio` (o
     * mesmo OU de `CatalogoServentias::porCidade()`, porque o cliente pode ter copiado qualquer das
     * duas). Não exige `atende`/`enderecavel`: a precedência do `imovel_cartorio` existe para não
     * vetar integração que já funciona com medição velha, e aqui a pergunta é só "é este cartório?".
     *
     * `false` quando o CNS não está no catálogo — e isso inclui hoje TODA serventia cujo `cns`
     * ainda não foi lido (nenhuma das 7.121 linhas de produção tem CNS, então hoje este caminho
     * SEMPRE recusa). É de propósito e é o lado certo do erro: a recusa não custa nada, o motivo
     * diz o que enviar no lugar, e a alternativa — seguir no escuro — é um ato pago que não
     * estorna. Conforme os CNS forem lidos, o mesmo payload passa a ser confirmado e aceito.
     *
     * @param  array<string, mixed>  $alvo
     */
    private static function cnsConfereComOCartorio(string $cns, array $alvo, string $servico): bool
    {
        $ordinalPedido = (int) ltrim((string) preg_replace('/\D/', '', self::conteudo($alvo, 'imovel_cartorio')), '0');
        $municipioPedido = CatalogoServentias::slug(self::conteudo($alvo, 'imovel_municipio'));

        foreach (app(CatalogoServentias::class)->porCns($cns, $servico) as $serventia) {
            if ((int) $serventia->ordinal !== $ordinalPedido) {
                continue;
            }

            if ($municipioPedido === ''
                || $municipioPedido === CatalogoServentias::slug((string) $serventia->opcao_cidade)
                || $municipioPedido === CatalogoServentias::slug((string) $serventia->municipio)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A MESMA forma que o resolvedor acrescenta, para quem lê a recusa não precisar saber qual dos
     * dois a escreveu. E o alvo não é tocado em mais nada: a matrícula do CNM recusado fica como
     * veio, porque reescrevê-la entregaria ao cliente um campo pela metade sem endereçamento algum.
     *
     * @param  array<string, mixed>  $alvo
     * @return array<string, mixed>
     */
    private static function serventiaIndefinida(array $alvo, string $motivo): array
    {
        $alvo[ResolvedorEnderecoImovel::CHAVE_INDEFINIDA] = ['motivo' => $motivo, 'candidatos' => []];

        return $alvo;
    }

    /**
     * 🔴 Os candidatos viajam DENTRO do motivo porque o motivo é tudo o que sobrevive: o
     * `ProcessarConsultaJob` persiste só `_motivo` do `motivoIndisponivel()`, e a resposta da API
     * leva essa mesma string em `errors[]`. Um `candidatos[]` estruturado seria descartado antes de
     * o cliente ver — e sem ele a recusa por ambiguidade não diz o que copiar.
     *
     * Cada linha traz a grafia EXATA de `imovel_municipio` e o `imovel_cartorio`: é o par que o
     * cliente cola no próximo pedido, e em Niterói é a única coisa que separa dois "2º RI".
     *
     * @param  array{motivo?: string, candidatos?: array<int, mixed>}  $indefinida
     */
    private static function motivoComCandidatos(array $indefinida): string
    {
        $motivo = trim((string) ($indefinida['motivo'] ?? ''));
        $candidatos = array_values((array) ($indefinida['candidatos'] ?? []));

        if ($candidatos === []) {
            return $motivo;
        }

        $linhas = array_map(
            fn ($candidato) => '- '.self::linhaCandidato((array) $candidato),
            array_slice($candidatos, 0, self::CANDIDATOS_NO_MOTIVO),
        );

        if (($sobra = count($candidatos) - count($linhas)) > 0) {
            $linhas[] = "- e mais {$sobra}: veja a lista inteira em GET /v1/cartorios.";
        }

        return $motivo."\nCandidatos medidos:\n".implode("\n", $linhas);
    }

    /**
     * Candidato sem `params_pedido` não é endereçável, e dizer QUAL dos dois impedimentos é poupa
     * o cliente de tentar o mesmo endereço outra vez.
     *
     * @param  array<string, mixed>  $candidato
     */
    private static function linhaCandidato(array $candidato): string
    {
        $nome = trim((string) ($candidato['nome'] ?? ''));
        $params = $candidato['params_pedido'] ?? null;

        if (! is_array($params)) {
            return sprintf('%s: %s, não há pedido a montar.', $nome, ($candidato['atende'] ?? false)
                ? 'não publica número de ordem no portal'
                : 'foi medida como quem não atende este serviço');
        }

        return sprintf(
            'imovel_cartorio=%s · imovel_municipio="%s" · imovel_uf=%s: %s',
            (string) ($params['imovel_cartorio'] ?? ''),
            (string) ($params['imovel_municipio'] ?? ''),
            (string) ($params['imovel_uf'] ?? ''),
            $nome,
        );
    }

    /**
     * Campo publicado chega sempre como string, vazia quando ausente — `isset()` seria verdadeiro
     * em todos. O teste é de CONTEÚDO, aparado.
     *
     * @param  array<string, mixed>  $alvo
     */
    private static function conteudo(array $alvo, string $campo): string
    {
        return trim((string) ($alvo[$campo] ?? ''));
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
            $spec?->chaveFonte() === 'ambiental_documento' ? ['cnpj_abrangencia'] : [],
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
